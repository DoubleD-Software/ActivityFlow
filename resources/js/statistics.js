import * as XLSX from 'xlsx';

const STORAGE_KEY = 'votersExport';

function autoFitCols(aoa, min = 8, max = 60) {
    const colCount = Math.max(0, ...aoa.map(r => (r ? r.length : 0)));
    return Array.from({ length: colCount }, (_, i) => {
        const w = Math.max(0, ...aoa.map(r => (r?.[i] ?? '').toString().length));
        return { wch: Math.min(max, Math.max(min, w + 2)) };
    });
}

window.statisticsManager = function ($wire, maxPriorities = 2) {
    return {
        localVoters: [],
        localCount: 0,
        classOptions: [],
        selectedClasses: [],
        maxPriorities,
        activities: [],
        selectedActivityId: null,

        async init() {
            const raw = window.localStorage.getItem(STORAGE_KEY);
            if (raw) {
                try {
                    const arr = JSON.parse(raw);
                    if (Array.isArray(arr)) {
                        this.localVoters = arr;
                        this.localCount = arr.length;
                    }
                } catch (_) {
                    // ignore parse error
                }
            }

            this.updateClassOptions();

            try {
                const acts = await $wire.getActivitiesList();
                const list = Array.isArray(acts?.activities) ? acts.activities : [];
                this.activities = list;
                if (list.length && !this.selectedActivityId) {
                    this.selectedActivityId = list[0].id;
                }
            } catch (_) {}
        },

        updateClassOptions() {
            const set = new Set();
            for (const v of this.localVoters) {
                if (v.class && v.class.trim()) {
                    set.add(v.class.trim());
                }
            }
            this.classOptions = Array.from(set).sort((a, b) => a.localeCompare(b));
        },

        codesForClass(cls) {
            const normalized = cls || 'Unknown';
            return this.localVoters
                .filter(v => (v.class || 'Unknown') === normalized)
                .map(v => v.code);
        },

        async exportAggregatedExcel() {
            if (!this.localVoters.length) {
                alert('No voters in local storage. Import or generate first.');
                return;
            }

            const classes = (Array.isArray(this.selectedClasses) && this.selectedClasses.length)
                ? this.selectedClasses
                : this.classOptions;

            if (!classes.length) {
                alert('No classes to export.');
                return;
            }

            const buckets = classes.map((cls, idx) => ({
                classId: String(idx),
                codes: this.codesForClass(cls),
            })).filter(b => b.codes && b.codes.length);

            if (!buckets.length) {
                alert('No voters found for the selected classes.');
                return;
            }

            const res = await $wire.getExportData(buckets, this.maxPriorities);
            if (!res || res.status !== 'ok') {
                alert('Unexpected response from server while preparing export.');
                return;
            }

            const activities = res.activities || [];
            const priCount = res.maxPriorities || this.maxPriorities || 2;
            const votersByCode = res.votersByCode || {};
            const classIdToName = new Map(classes.map((cls, idx) => [String(idx), cls]));
            const headerTop = ['', '', '', '', ''];
            const headerBottom = ['Name', 'Total', 'Voted', 'Paid', 'Consent'];

            if (activities.length > 0) {
                headerTop.push('Final activity', ...Array(activities.length - 1));
                headerBottom.push(...activities);
            }

            for (let p = 1; p <= priCount; p++) {
                if (activities.length > 0) {
                    headerTop.push(`Priority ${p}`, ...Array(activities.length - 1));
                    headerBottom.push(...activities);
                }
            }

            const classesRows = [headerTop, headerBottom];
            for (const row of res.classesRows || []) {
                const displayName = classIdToName.get(String(row.classId)) ?? String(row.classId);
                const line = [displayName, row.total, row.voted, row.paid, row.consent ?? 0];
                for (const act of activities) line.push((row.final && row.final[act]) ?? 0);
                for (let p = 0; p < priCount; p++) {
                    const grp = (row.priorities && row.priorities[p]) || {};
                    for (const act of activities) line.push(grp[act] ?? 0);
                }
                classesRows.push(line);
            }

            classesRows.push([]);
            const t = res.totalRow;
            if (t) {
                const totalLine = ['Total', t.total, t.voted, t.paid, t.consent];
                for (const act of activities) totalLine.push((t.final && t.final[act]) ?? 0);
                for (let p = 0; p < priCount; p++) {
                    const grp = (t.priorities && t.priorities[p]) || {};
                    for (const act of activities) totalLine.push(grp[act] ?? 0);
                }
                classesRows.push(totalLine);
            }

            const votersHeader = ['Code', 'Name', 'Class', 'Voted', 'Paid', 'Consent', 'Final activity'];
            for (let p = 1; p <= priCount; p++) votersHeader.push(`Priority ${p}`);
            const votersRows = [votersHeader];
            const classesSet = new Set(classes);
            const targetVoters = this.localVoters.filter(v => classesSet.has(v.class || '') && votersByCode[v.code]);
            const sortedVoters = [...targetVoters].sort((a, b) => {
                const aInfo = votersByCode[a.code] || {};
                const bInfo = votersByCode[b.code] || {};
                const aVoted = aInfo.voted ? 1 : 0;
                const bVoted = bInfo.voted ? 1 : 0;
                if (aVoted !== bVoted) return bVoted - aVoted;
                const cCmp = (a.class || '').localeCompare(b.class || '');
                if (cCmp !== 0) return cCmp;
                const nCmp = (a.name || '').localeCompare(b.name || '');
                if (nCmp !== 0) return nCmp;
                return (a.code || '').localeCompare(b.code || '');
            });

            for (const v of sortedVoters) {
                const info = votersByCode[v.code] || {};
                const line = [
                    v.code ?? '',
                    v.name ?? '',
                    v.class ?? '',
                    info.voted ? 'Yes' : 'No',
                    info.paid ? 'Yes' : 'No',
                    info.consent ? 'Yes' : 'No',
                    info.final ?? '',
                ];
                const ps = Array.isArray(info.priorities) ? info.priorities : [];
                for (let p = 0; p < priCount; p++) line.push(ps[p] ?? '');
                votersRows.push(line);
            }

            const worksheetClasses = XLSX.utils.aoa_to_sheet(classesRows);
            worksheetClasses['!cols'] = autoFitCols(classesRows);
            const worksheetVoters = XLSX.utils.aoa_to_sheet(votersRows);
            worksheetVoters['!cols'] = autoFitCols(votersRows);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheetClasses, 'Classes');
            XLSX.utils.book_append_sheet(workbook, worksheetVoters, 'Voters');
            const now = new Date();
            const pad = (n) => n.toString().padStart(2, '0');
            const formatted = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}`;
            const className = classes.length === 1 ? classes[0] : 'all';
            XLSX.writeFile(workbook, `class_export_${formatted}_${className}.xlsx`);
        },

        async exportActivityExcel() {
            const activityId = this.selectedActivityId ? parseInt(this.selectedActivityId) : null;
            if (!activityId || Number.isNaN(activityId)) {
                alert('Please select an activity.');
                return;
            }

            const res = await $wire.getActivityExportData(activityId);
            if (!res || res.status !== 'ok' || !res.activity) {
                alert('Unexpected response from server while preparing activity export.');
                return;
            }

            const activity = res.activity;
            const fields = Array.isArray(res.fields) ? res.fields : [];
            const overview = res.overview || { totalFinal: 0, paid: 0, consent: 0, fieldCounts: {} };
            const fieldCounts = overview.fieldCounts || {};
            const votersByCode = res.votersByCode || {};

            const headerTop = ['', '', '', ''];
            const headerBottom = ['Activity', 'Total', 'Paid', 'Consent'];
            for (const f of fields) {
                const opts = Array.isArray(f.options) ? f.options : [];
                if (opts.length > 0) {
                    headerTop.push(f.label, ...Array(opts.length - 1).fill(''));
                    headerBottom.push(...opts.map(o => o.label ?? ''));
                    if (!f.required) {
                        headerTop.push('');
                        headerBottom.push('None selected');
                    }
                }
            }
            const overviewRows = [headerTop, headerBottom];
            const line = [activity.name ?? '', overview.totalFinal ?? 0, overview.paid ?? 0, overview.consent ?? 0];
            for (const f of fields) {
                const fc = fieldCounts[f.id] || { options: {}, unset: 0 };
                const opts = Array.isArray(f.options) ? f.options : [];
                for (const o of opts) {
                    const idx = typeof o.index === 'number' ? o.index : parseInt(o.index);
                    line.push((fc.options && fc.options[idx]) ? fc.options[idx] : 0);
                }
                if (!f.required) {
                    line.push(fc.unset ?? 0);
                }
            }
            overviewRows.push(line);

            const localByCode = new Map(this.localVoters.map(v => [v.code, v]));
            const codes = Object.keys(votersByCode);
            const students = codes.map(code => {
                const info = votersByCode[code] || {};
                const local = localByCode.get(code) || {};
                return {
                    code,
                    name: local.name || '',
                    class: local.class || '',
                    paid: !!info.paid,
                    consent: !!info.consent,
                    answers: info.answers || {},
                };
            });

            students.sort((a, b) => {
                if (a.paid !== b.paid) return a.paid ? -1 : 1;
                const cCmp = (a.class || '').localeCompare(b.class || '');
                if (cCmp !== 0) return cCmp;
                const nCmp = (a.name || '').localeCompare(b.name || '');
                if (nCmp !== 0) return nCmp;
                return (a.code || '').localeCompare(b.code || '');
            });

            const voterHeader = ['Code', 'Name', 'Class', 'Paid', 'Consent'];
            for (const f of fields) voterHeader.push(f.label);
            const voterRows = [voterHeader];
            for (const s of students) {
                const row = [s.code, s.name, s.class, s.paid ? 'Yes' : 'No', s.consent ? 'Yes' : 'No'];
                for (const f of fields) {
                    const ans = s.answers ? s.answers[f.id] : null;
                    row.push(ans && ans.label ? ans.label : '');
                }
                voterRows.push(row);
            }

            const wsOverview = XLSX.utils.aoa_to_sheet(overviewRows);
            wsOverview['!cols'] = autoFitCols(overviewRows);
            const wsVoters = XLSX.utils.aoa_to_sheet(voterRows);
            wsVoters['!cols'] = autoFitCols(voterRows);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, wsOverview, 'Activity');
            XLSX.utils.book_append_sheet(wb, wsVoters, 'Voters');

            const now = new Date();
            const pad = (n) => n.toString().padStart(2, '0');
            const formatted = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}`;
            const safeName = (activity.name || 'activity').replace(/[^A-Za-z0-9_-]+/g, '_');
            XLSX.writeFile(wb, `activity_export_${safeName}_${formatted}.xlsx`);
        },
    };
};
