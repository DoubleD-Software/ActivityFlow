import * as XLSX from 'xlsx'
import { $typst } from '@myriaddreamin/typst.ts/dist/esm/contrib/snippet.mjs';
import compilerWasmUrl from '@myriaddreamin/typst-ts-web-compiler/pkg/typst_ts_web_compiler_bg.wasm?url';
import rendererWasmUrl from '@myriaddreamin/typst-ts-renderer/pkg/typst_ts_renderer_bg.wasm?url';
import { PDFDocument } from 'pdf-lib';
import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';
import {loadFonts} from "@myriaddreamin/typst.ts";
import {disableDefaultFontAssets} from "@myriaddreamin/typst.ts/options.init";

const LETTERS = "ACDEFGHJKLMNPQRSTUVWXYZ" // removed I & 1, O & 0, B & 8 to avoid confusion
const DIGITS = "23456779"

const STORAGE_KEY = 'votersExport';

function randomCode() {
    let code = ""
    for (let i = 0; i < 3; i++) {
        code += LETTERS[Math.floor(Math.random() * LETTERS.length)]
    }
    for (let i = 0; i < 3; i++) {
        code += DIGITS[Math.floor(Math.random() * DIGITS.length)]
    }
    return code
}

function generateUniqueCodes(count) {
    const set = new Set()
    while (set.size < count) {
        set.add(randomCode())
    }
    return Array.from(set)
}

function parseExcel(buffer) {
    const workbook = XLSX.read(buffer, { type: 'array' })
    const sheet = workbook.Sheets[workbook.SheetNames[0]]
    const data = XLSX.utils.sheet_to_json(sheet, { header: 1 })

    let entries = []
    let skipped = 0

    for (let i = 1; i < data.length; i++) {
        const row = data[i]

        if (!row || row.length < 2) break

        const name = row[0]?.toString().trim()
        const klass = row[1]?.toString().trim()

        if (!name && !klass) break

        if (!name || !klass) {
            skipped++
            continue
        }

        if (!name || !klass || name.toString().trim().length === 0 || klass.toString().trim().length === 0) {
            skipped++
            continue
        }

        entries.push({ name, class: klass })
    }

    return { entries, skipped }
}

function autoFitCols(aoa, min = 8, max = 60) {
    const colCount = Math.max(0, ...aoa.map(r => (r ? r.length : 0)));
    return Array.from({ length: colCount }, (_, i) => {
        const w = Math.max(0, ...aoa.map(r => (r?.[i] ?? '').toString().length));
        return { wch: Math.min(max, Math.max(min, w + 2)) };
    });
}

window.excelUpload = function ($wire) {
    return {
        rows: 0, skipped: 0, processed: [], checking: false, done: false, // for export

        localVoters: [], localCount: 0, validityStatus: '', missingOnServer: [], extraOnServer: [], // for import

        bankImportRows: [], bankImportCount: 0, bankImportStatus: '', bankImportError: '',
        bankImportImported: 0, bankImportMatched: 0, bankImportPaidCorrect: 0, bankImportMismatches: [], // bank import

        classOptions: [], selectedClass: '__all', pdfError: '', // for PDF export

        selectedClasses: [], maxPriorities: 2, // TODO priorities; for aggregated export

        activities: [], selectedActivityId: null, // Activity export
        distributionStatus: '', distributionError: '', distributionFailedCodes: [], fallbackActivityId: null, // distribution
        debugActivitySelection: '__phase1', debugExportSource: false, debugStatus: '', debugError: '', // debug pdf

        async handleFileChange(e) {
            const file = e.target.files?.[0]
            if (!file) return

            const buffer = await file.arrayBuffer()
            const { entries, skipped } = parseExcel(buffer)

            this.rows = entries.length
            this.skipped = skipped

            const codes = generateUniqueCodes(entries.length)

            this.processed = entries.map((e, i) => ({
                ...e,
                code: codes[i]
            }))

            this.done = false
        },

        async upload() {
            this.checking = true

            while (true) {
                const codes = this.processed.map(p => p.code)

                const res = await $wire.checkCodes(codes)

                if (res.status === 'ok') {
                    this.done = true
                    this.checking = false
                    // merge new entries
                    const existingByCode = new Map(
                        this.localVoters.map(v => [v.code, v])
                    )
                    for (const p of this.processed) {
                        existingByCode.set(p.code, {
                            code: p.code,
                            name: p.name,
                            class: p.class,
                        })
                    }
                    this.localVoters = Array.from(existingByCode.values())
                    this.updateLocalStorage();
                    await this.exportExcel()
                    return
                }

                if (res.status === 'error' && res.duplicates) {
                    res.duplicates.forEach(dup => {
                        const idx = this.processed.findIndex(p => p.code === dup)
                        if (idx >= 0) {
                            let newCode
                            do newCode = randomCode()
                            while (this.processed.some(p => p.code === newCode))
                            this.processed[idx].code = newCode
                        }
                    })
                }
            }
        },

        codesForClass(cls) {
            const normalized = cls || 'Unknown';
            return this.localVoters
                .filter(v => (v.class || 'Unknown') === normalized)
                .map(v => v.code);
        },

        async exportExcel() {
            const data = [
                ["Code", "Name", "Class"],
                ...this.localVoters.map(item => [
                    item.code,
                    item.name,
                    item.class,
                ])
            ];

            const worksheet = XLSX.utils.aoa_to_sheet(data);
            worksheet['!cols'] = autoFitCols(data);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, "Export");

            const now = new Date()
            const pad = (n) => n.toString().padStart(2, '0')
            const formatted = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}`

            XLSX.writeFile(workbook, `voters_${formatted}.xlsx`)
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

            const buckets = classes.map((cls, idx) => ({ // anonymize classes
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
            const headerTop = ['', '', '', ''];
            const headerBottom = ['Name', 'Total', 'Voted', 'Paid'];

            if (activities.length > 0) {
                headerTop.push('Final Activity', ...Array(activities.length - 1));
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
                const line = [displayName, row.total, row.voted, row.paid];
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
                const totalLine = ['Total', t.total, t.voted, t.paid];
                for (const act of activities) totalLine.push((t.final && t.final[act]) ?? 0);
                for (let p = 0; p < priCount; p++) {
                    const grp = (t.priorities && t.priorities[p]) || {};
                    for (const act of activities) totalLine.push(grp[act] ?? 0);
                }
                classesRows.push(totalLine);
            }

            const votersHeader = ['Code', 'Name', 'Class', 'Voted', 'Paid', 'Final Activity'];
            for (let p = 1; p <= priCount; p++) votersHeader.push(`Priority ${p}`);
            const votersRows = [votersHeader];
            const classesSet = new Set(classes);
            const targetVoters = this.localVoters.filter(v => classesSet.has(v.class || ''));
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

            XLSX.writeFile(workbook, `export_${formatted}.xlsx`);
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
            const overview = res.overview || { totalFinal: 0, paid: 0, fieldCounts: {} };
            const fieldCounts = overview.fieldCounts || {};
            const votersByCode = res.votersByCode || {};

            const headerTop = ['', '', ''];
            const headerBottom = ['Activity', 'Total', 'Paid'];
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
            const line = [activity.name ?? '', overview.totalFinal ?? 0, overview.paid ?? 0];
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
                    answers: info.answers || {},
                };
            });

            students.sort((a, b) => {
                if (a.paid !== b.paid) return a.paid ? -1 : 1; // paid first
                const cCmp = (a.class || '').localeCompare(b.class || '');
                if (cCmp !== 0) return cCmp;
                const nCmp = (a.name || '').localeCompare(b.name || '');
                if (nCmp !== 0) return nCmp;
                return (a.code || '').localeCompare(b.code || '');
            });

            const voterHeader = ['Code', 'Name', 'Class', 'Paid'];
            for (const f of fields) voterHeader.push(f.label);
            const voterRows = [voterHeader];
            for (const s of students) {
                const row = [s.code, s.name, s.class, s.paid ? 'Yes' : 'No'];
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

        async distributePriorities() {
            const activityId = this.fallbackActivityId ? parseInt(this.fallbackActivityId) : null;
            if (!activityId || Number.isNaN(activityId)) {
                this.distributionStatus = '';
                this.distributionFailedCodes = [];
                this.distributionError = 'Please select a fallback activity.';
                return;
            }

            const res = await $wire.distributePriorities(activityId);
            if (!res || res.status !== 'ok') {
                const msg = res?.message ? ` ${res.message}` : '';
                this.distributionStatus = '';
                this.distributionFailedCodes = [];
                this.distributionError = `Unexpected response from server while distributing priorities.${msg}`;
                return;
            }

            const assigned = res.assigned ?? 0;
            const skipped = res.skipped ?? 0;
            const failed = res.failed ?? 0;
            const failedCodes = Array.isArray(res.failedCodes) ? res.failedCodes : [];
            const skippedPart = skipped ? ` Skipped (already assigned): ${skipped}.` : '';
            this.distributionStatus = `Assigned ${assigned} voters. Failed: ${failed}.${skippedPart}`;
            this.distributionFailedCodes = failedCodes;
            this.distributionError = '';
        },

        async init() {
            $typst.setCompilerInitOptions({
                getModule: () => compilerWasmUrl,
                beforeBuild: [
                    disableDefaultFontAssets(),
                    loadFonts([
                        '/typst_fonts/Inter-Black.otf',
                        '/typst_fonts/Inter-BlackItalic.otf',
                        '/typst_fonts/Inter-Bold.otf',
                        '/typst_fonts/Inter-BoldItalic.otf',
                        '/typst_fonts/Inter-ExtraBold.otf',
                        '/typst_fonts/Inter-ExtraBoldItalic.otf',
                        '/typst_fonts/Inter-Italic.otf',
                        '/typst_fonts/Inter-Medium.otf',
                        '/typst_fonts/Inter-MediumItalic.otf',
                        '/typst_fonts/Inter-Regular.otf',
                        '/typst_fonts/Inter-SemiBold.otf',
                        '/typst_fonts/Inter-SemiBoldItalic.otf',
                    ]),
                ],
            });

            $typst.setRendererInitOptions({
                getModule: () => rendererWasmUrl,
            });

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

            // Load activities list for per-activity export
            try {
                const acts = await $wire.getActivitiesList();
                const list = Array.isArray(acts?.activities) ? acts.activities : [];
                this.activities = list;
                if (list.length) {
                    if (!this.selectedActivityId) this.selectedActivityId = list[0].id;
                    if (!this.fallbackActivityId) this.fallbackActivityId = list[0].id;
                }
            } catch (_) {}
        },

        updateLocalStorage() {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(this.localVoters));
            this.localCount = this.localVoters.length;
            this.updateClassOptions();
        },

        updateClassOptions() {
            const set = new Set();
            for (const v of this.localVoters) {
                if (v.class && v.class.trim()) {
                    set.add(v.class.trim());
                }
            }
            this.classOptions = Array.from(set).sort((a, b) => a.localeCompare(b));
            if (!this.classOptions.length) {
                this.selectedClass = '__all';
            } else if (
                this.selectedClass !== '__all' &&
                !this.classOptions.includes(this.selectedClass)
            ) {
                this.selectedClass = '__all';
            }
        },

        async loadExportFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            const buffer = await file.arrayBuffer();
            const workbook = XLSX.read(buffer, { type: 'array' });
            const sheet = workbook.Sheets[workbook.SheetNames[0]];
            const rows = XLSX.utils.sheet_to_json(sheet, { header: 1 });

            const entries = [];

            for (let i = 1; i < rows.length; i++) {
                const row = rows[i];
                if (!row || row.length < 1) break;

                const code = row[0]?.toString().trim();
                const name = row[1]?.toString().trim() ?? '';
                const klass = row[2]?.toString().trim() ?? '';
                const reason = row[3]?.toString().trim() ?? '';

                if (!code) break;

                entries.push({ code, name, class: klass, reason });
            }

            this.localVoters = entries;
            this.updateLocalStorage();
            this.validityStatus = '';
            this.missingOnServer = [];
            this.extraOnServer = [];
        },

        parseSsv(text) {
            const rows = [];
            let row = [];
            let field = '';
            let inQuotes = false;

            for (let i = 0; i < text.length; i++) {
                const ch = text[i];

                if (inQuotes) {
                    if (ch === '"') {
                        const next = text[i + 1];
                        if (next === '"') {
                            field += '"';
                            i++;
                        } else {
                            inQuotes = false;
                        }
                    } else {
                        field += ch;
                    }
                    continue;
                }

                if (ch === '"') {
                    inQuotes = true;
                    continue;
                }

                if (ch === ';') {
                    row.push(field);
                    field = '';
                    continue;
                }

                if (ch === '\n' || ch === '\r') {
                    if (ch === '\r' && text[i + 1] === '\n') i++;
                    row.push(field);
                    rows.push(row);
                    row = [];
                    field = '';
                    continue;
                }

                field += ch;
            }

            if (field.length > 0 || row.length) {
                row.push(field);
                rows.push(row);
            }

            return rows;
        },

        async loadBankSsv(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            const text = await file.text();
            const rows = this.parseSsv(text);
            if (!rows.length) {
                this.bankImportRows = [];
                this.bankImportCount = 0;
                this.bankImportError = 'No rows found in file.';
                this.bankImportStatus = '';
                this.bankImportImported = 0;
                this.bankImportMatched = 0;
                this.bankImportPaidCorrect = 0;
                this.bankImportMismatches = [];
                return;
            }

            const header = rows[0].map(cell => (cell ?? '').toString().trim());
            const headerMap = new Map();
            header.forEach((cell, idx) => {
                const key = cell.toLowerCase();
                if (!headerMap.has(key)) headerMap.set(key, idx);
            });

            const purposeIdx = headerMap.get('verwendungszweck');
            const amountIdx = headerMap.get('betrag');
            const bookingIdx = headerMap.get('buchungstag');

            if (purposeIdx === undefined || amountIdx === undefined || bookingIdx === undefined) {
                this.bankImportRows = [];
                this.bankImportCount = 0;
                this.bankImportError = 'Missing Verwendungszweck, Betrag, or Buchungstag column.';
                this.bankImportStatus = '';
                this.bankImportImported = 0;
                this.bankImportMatched = 0;
                this.bankImportPaidCorrect = 0;
                this.bankImportMismatches = [];
                return;
            }

            const entries = [];
            for (let i = 1; i < rows.length; i++) {
                const row = rows[i];
                if (!row || !row.length) continue;
                const purpose = row[purposeIdx]?.toString().trim() ?? '';
                const amount = row[amountIdx]?.toString().trim() ?? '';
                const bookingDate = row[bookingIdx]?.toString().trim() ?? '';
                if (!purpose && !amount) continue;
                entries.push({ purpose, amount, bookingDate });
            }

            this.bankImportRows = entries;
            this.bankImportCount = entries.length;
            this.bankImportError = '';
            this.bankImportStatus = '';
            this.bankImportImported = 0;
            this.bankImportMatched = 0;
            this.bankImportPaidCorrect = 0;
            this.bankImportMismatches = [];
        },

        formatBankAmount(value) {
            if (value === null || value === undefined || value === '') return '';
            const num = typeof value === 'number' ? value : parseFloat(value);
            if (!Number.isFinite(num)) return String(value);
            return num.toFixed(2);
        },

        async verifyBankPayments() {
            if (!this.bankImportRows.length) {
                this.bankImportStatus = 'No bank rows loaded.';
                return;
            }

            this.bankImportError = '';
            this.bankImportStatus = '';
            this.bankImportImported = 0;
            this.bankImportMatched = 0;
            this.bankImportPaidCorrect = 0;
            this.bankImportMismatches = [];

            const res = await $wire.verifyBankPayments(this.bankImportRows);
            if (!res || res.status !== 'ok') {
                this.bankImportError = res?.message ?? 'Unexpected response from server.';
                return;
            }

            this.bankImportImported = res.importedRows ?? 0;
            this.bankImportMatched = res.matchedCodes ?? 0;
            this.bankImportPaidCorrect = res.paidCorrect ?? 0;
            this.bankImportMismatches = Array.isArray(res.mismatches) ? res.mismatches : [];
            this.bankImportStatus = `Imported ${this.bankImportImported} rows. Matched ${this.bankImportMatched} codes. Correctly paid ${this.bankImportPaidCorrect}.`;
        },

        formatMissingCode(code) {
            const item = this.localVoters.find(v => v.code === code);
            const name = item?.name ? String(item.name).trim() : '';
            const reason = item?.reason ? String(item.reason).trim() : '';
            const label = name ? `${code} (${name})` : code;
            return reason ? `${label}: ${reason}` : label;
        },

        async verifyLocalCodes() {
            if (!this.localVoters.length) {
                this.validityStatus = 'No local voters loaded.';
                return;
            }

            const codes = this.localVoters.map(v => v.code);

            const res = await $wire.verifyCodes(codes);

            if (res.status === 'ok') {
                this.validityStatus = 'All codes match server state exactly.';
                this.missingOnServer = [];
                this.extraOnServer = [];
            } else if (res.status === 'mismatch') {
                this.validityStatus = 'Differences found between local and server.';
                this.missingOnServer = res.missingOnServer ?? [];
                this.extraOnServer = res.extraOnServer ?? [];
            } else {
                this.validityStatus = 'Unexpected response from server.';
            }
        },

        clearLocal() {
            this.localVoters = [];
            this.updateLocalStorage();
            this.validityStatus = '';
            this.missingOnServer = [];
            this.extraOnServer = [];
        },

        async generatePhasePdfs(isPhase2) {
            if (!this.localVoters.length) {
                alert('No voters in local storage. Import or generate first.');
                return;
            }

            this.pdfError = '';

            const template = isPhase2
                ? await $wire.getPhase2Template()
                : await $wire.getPhase1Template();
            const qrPath = await $wire.getQRPath();
            const phase1End = await $wire.getPhase1End();
            const phase2End = isPhase2 ? await $wire.getPhase2End() : '';
            const representativeEmail = await $wire.getRepresentativeEmail();
            const bank = isPhase2 ? await $wire.getBankDetails() : { iban: '', bic: '', account_holder: '' };

            if (!template) {
                const label = isPhase2 ? 'Phase 2' : 'Phase 1';
                alert(`${label} template not configured on server.`);
                return;
            }

            const byClass = {};
            for (const voter of this.localVoters) {
                const cls = voter.class || 'Unknown';
                if (!byClass[cls]) byClass[cls] = [];
                byClass[cls].push(voter);
            }

            let targetClasses;
            if (this.selectedClass === '__all') {
                targetClasses = Object.keys(byClass);
            } else {
                targetClasses = byClass[this.selectedClass] ? [this.selectedClass] : [];
            }

            if (!targetClasses.length) {
                alert('No voters found for the selected class.');
                return;
            }

            let phase2Data = {};
            if (isPhase2) {
                const targetCodes = targetClasses.flatMap(cls => (byClass[cls] ?? []).map(v => v.code));
                const res = await $wire.getPhase2PdfData(targetCodes);
                if (!res || res.status !== 'ok') {
                    this.pdfError = 'Unexpected response from server while preparing phase 2 PDFs.';
                    return;
                }
                phase2Data = res.data ?? {};
                if (!Object.keys(phase2Data).length) {
                    this.pdfError = 'No final priorities found for the selected class(es). Please run distribution first.';
                    return;
                }
            }

            for (const cls of targetClasses) {
                const people = byClass[cls];
                const targetPeople = isPhase2
                    ? people.filter(p => phase2Data[p.code])
                    : people;
                const pdfBuffers = [];

                for (const person of targetPeople) {
                    const code = person.code ?? '';
                    const activityInfo = isPhase2 ? phase2Data[code]?.activity ?? {} : {};
                    const price = isPhase2 ? (phase2Data[code]?.price ?? '') : '';
                    const typstSource = await this.buildTypstSourceForPerson({
                        template,
                        person,
                        isPhase2,
                        qrPath,
                        phaseEnd: isPhase2 ? (phase2End ?? '') : (phase1End ?? ''),
                        representativeEmail,
                        bank,
                        activityInfo,
                        price,
                    });

                    const pdfData = await $typst.pdf({ mainContent: typstSource });
                    pdfBuffers.push(pdfData);
                }

                const merged = await PDFDocument.create();

                for (const buf of pdfBuffers) {
                    const src = await PDFDocument.load(buf);
                    const pages = await merged.copyPages(src, src.getPageIndices());
                    pages.forEach(p => merged.addPage(p));
                }

                const finalBytes = await merged.save();
                const blob = new Blob([finalBytes], { type: 'application/pdf' });
                const safeClass = (cls || 'Unknown').replace(/[^A-Za-z0-9_-]+/g, '_');
                this.downloadBlob(blob, `${isPhase2 ? 'phase2' : 'phase1'}_${safeClass}.pdf`);
            }
        },

        async generateDebugPdf() {
            this.debugStatus = '';
            this.debugError = '';

            const isPhase1 = this.debugActivitySelection === '__phase1';
            const activityId = isPhase1 ? null : parseInt(this.debugActivitySelection);
            if (!isPhase1 && (!activityId || Number.isNaN(activityId))) {
                this.debugError = 'Please select an activity for Phase 2.';
                return;
            }

            const template = isPhase1
                ? await $wire.getPhase1Template()
                : await $wire.getPhase2Template();

            if (!template) {
                const label = isPhase1 ? 'Phase 1' : 'Phase 2';
                this.debugError = `${label} template not configured on server.`;
                return;
            }

            const qrPath = await $wire.getQRPath();
            const representativeEmail = await $wire.getRepresentativeEmail();
            const phase1End = await $wire.getPhase1End();
            const phase2End = isPhase1 ? '' : await $wire.getPhase2End();
            const bank = isPhase1 ? { iban: '', bic: '', account_holder: '' } : await $wire.getBankDetails();

            let activityInfo = { name: '', description: '', terms: '', base_price: null };
            if (!isPhase1) {
                const res = await $wire.getActivityDebugInfo(activityId);
                if (!res || res.status !== 'ok' || !res.activity) {
                    this.debugError = res?.message ?? 'Unexpected response while loading activity details.';
                    return;
                }
                activityInfo = res.activity;
            }

            const example = {
                name: 'Example Voter',
                class: 'Example Class',
                code: 'ABC123',
            };

            const price = !isPhase1 ? (activityInfo.base_price ?? '') : '';
            const typstSource = await this.buildTypstSourceForPerson({
                template,
                person: example,
                isPhase2: !isPhase1,
                qrPath,
                phaseEnd: isPhase1 ? (phase1End ?? '') : (phase2End ?? ''),
                representativeEmail,
                bank,
                activityInfo,
                price,
            });

            const safeName = (activityInfo.name || 'activity').replace(/[^A-Za-z0-9_-]+/g, '_');
            if (this.debugExportSource) {
                const filename = isPhase1 ? 'debug_phase1.typ' : `debug_phase2_${safeName}.typ`;
                this.downloadTypstSource(typstSource, filename);
            }

            const pdfData = await $typst.pdf({ mainContent: typstSource });
            const blob = new Blob([pdfData], { type: 'application/pdf' });
            const filename = isPhase1 ? 'debug_phase1.pdf' : `debug_phase2_${safeName}.pdf`;
            this.downloadBlob(blob, filename);
            this.debugStatus = this.debugExportSource ? 'PDF & Typst source exported.' : 'PDF generated.';
        },

        async buildTypstSourceForPerson({
            template,
            person,
            isPhase2,
            qrPath,
            phaseEnd,
            representativeEmail,
            bank,
            activityInfo,
            price,
        }) {
            const code = person.code ?? '';
            const svg = await QRCode.toString(qrPath + code, { type: 'svg', errorCorrectionLevel: 'M' });
            const barcodeSvg = this.generateBarcodeSvg(code);
            const payQrSvg = isPhase2 ? await this.generateSepaQrSvg(bank.iban, bank.bic, bank.account_holder, price, code) : '';

            let typstSource = template
                .replace(/{{\s*qr\s*}}/g, this.svgToTypstBytes(svg))
                .replace(/{{\s*id_barcode\s*}}/g, this.svgToTypstBytes(barcodeSvg))
                .replace(/{{\s*end\s*}}/g, phaseEnd ?? '')
                .replace(/{{\s*email\s*}}/g, representativeEmail.toString().trim().replace(/@/g, '\\@') ?? '')
                .replace(/{{\s*name\s*}}/g, person.name ?? '')
                .replace(/{{\s*class\s*}}/g, person.class ?? '')
                .replace(/{{\s*code\s*}}/g, code);
            if (isPhase2) {
                typstSource = typstSource
                    .replace(/{{\s*iban\s*}}/g, bank.iban ?? '')
                    .replace(/{{\s*bic\s*}}/g, bank.bic ?? '')
                    .replace(/{{\s*account_holder\s*}}/g, bank.account_holder ?? '')
                    .replace(/{{\s*description\s*}}/g, activityInfo.description ?? '')
                    .replace(/{{\s*terms\s*}}/g, activityInfo.terms ?? '')
                    .replace(/{{\s*price\s*}}/g, price !== '' ? String(price) : '')
                    .replace(/{{\s*pay_qr\s*}}/g, this.svgToTypstBytes(payQrSvg));
            }

            return typstSource;
        },

        async generateSepaQrSvg(iban, bic, holder, amount, remittance) {
            const cleanIban = (iban ?? '').replace(/\s+/g, '');
            const cleanBic = (bic ?? '').replace(/\s+/g, '');
            const cleanHolder = (holder ?? '').trim();
            const cleanRef = (remittance ?? '').toString().trim().slice(0, 140);
            const amountNum = typeof amount === 'number' ? amount : parseFloat(amount);
            const amountText = Number.isFinite(amountNum) ? amountNum.toFixed(2) : '';
            const payload = [
                'BCD',
                '001',
                '1',
                'SCT',
                cleanBic,
                cleanHolder,
                cleanIban,
                amountText ? `EUR${amountText}` : '',
                '',
                '',
                cleanRef,
                '',
            ].join('\n');
            return QRCode.toString(payload, { type: 'svg', errorCorrectionLevel: 'M' });
        },

        generateBarcodeSvg(code) {
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            JsBarcode(svg, code ?? '', {
                format: 'CODE128',
                displayValue: false,
                margin: 0,
            });
            return svg.outerHTML;
        },

        svgToTypstBytes(svg) {
            const raw = svg ? svg.toString() : '';
            return "bytes(\"" + raw.replace(/"/g, '\\"').replace(/(\r\n|\n|\r)/gm, "") + "\")";
        },

        downloadBlob(blob, filename) {
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = filename;
            a.click();
            URL.revokeObjectURL(a.href);
        },

        downloadTypstSource(source, filename) {
            const blob = new Blob([source], { type: 'text/plain' });
            this.downloadBlob(blob, filename);
        },
    }
}

window.consentScanner = function ($wire) {
    const normalizeCode = (value) => (value ?? '').toString().trim().toUpperCase();

    return {
        records: {},
        totalCount: 0,
        receivedCount: 0,
        pendingSync: [],
        syncSessionSent: 0,
        syncSessionTotal: 0,
        scanInput: '',
        syncing: false,
        pushing: false,
        syncError: '',
        isSynced: false,
        statusMessage: '',
        statusCode: '',
        statusActivity: '',
        statusClass: '',

        init() {
            this.setNeedsSyncStatus();
            this.startAutoSync();
            this.focusInput();
        },

        setStatus(mode, message, code = '', activity = '') {
            this.statusMessage = message;
            this.statusCode = code;
            this.statusActivity = activity;
            this.statusClass = this.statusClassFor(mode);
        },

        statusClassFor(mode) {
            if (mode === 'success') {
                return 'bg-emerald-600 text-white';
            }
            if (mode === 'warning') {
                return 'bg-amber-300 text-amber-950';
            }
            return 'bg-rose-600 text-white';
        },

        setNeedsSyncStatus() {
            this.isSynced = false;
            this.setStatus(
                'error',
                'Not synchronized. Sync before scanning.',
            );
        },

        focusInput() {
            this.$nextTick(() => this.$refs.scanInput?.focus());
        },

        startAutoSync() {
            setInterval(() => this.pushPending(), 5000);
        },

        async syncFromServer() {
            if (this.syncing) {
                return;
            }

            this.syncing = true;
            this.syncError = '';

            try {
                const res = await $wire.getConsentSyncData();
                if (!res || res.status !== 'ok') {
                    this.syncError = 'Failed to sync from server.';
                    this.syncing = false;
                    return;
                }

                const records = {};
                let receivedCount = 0;
                for (const row of res.rows || []) {
                    const code = normalizeCode(row.code);
                    if (!code) {
                        continue;
                    }
                    const consentAt = row.consent_received_at || null;
                    const received = Boolean(consentAt);
                    if (received) {
                        receivedCount += 1;
                    }
                    records[code] = {
                        code,
                        activity: row.activity || '',
                        received,
                    };
                }

                const pendingUnique = [...new Set(this.pendingSync)];
                for (const code of pendingUnique) {
                    const record = records[code];
                    if (record && !record.received) {
                        record.received = true;
                        receivedCount += 1;
                    }
                }

                this.records = records;
                this.totalCount = Object.keys(records).length;
                this.receivedCount = receivedCount;
                this.isSynced = true;
                this.syncSessionSent = 0;
                this.syncSessionTotal = this.pendingSync.length;
                this.setStatus('warning', 'Waiting for barcode input.');
                this.focusInput();
            } catch (err) {
                this.syncError = 'Failed to sync from server.';
            } finally {
                this.syncing = false;
            }
        },

        handleScan() {
            const code = normalizeCode(this.scanInput);
            this.scanInput = '';

            if (!code) {
                this.focusInput();
                return;
            }

            if (!this.isSynced || !this.totalCount) {
                this.setNeedsSyncStatus();
                this.focusInput();
                return;
            }

            const record = this.records[code];
            if (!record) {
                this.setStatus('error', 'Code not found on server.', code);
                this.focusInput();
                return;
            }

            const wasReceived = record.received;
            record.received = true;
            this.records[code] = record;

            if (!wasReceived) {
                this.receivedCount += 1;
            }

            const activityName = record.activity || 'Unassigned';
            if (wasReceived) {
                this.setStatus('warning', 'Code already scanned. Updating timestamp.', code, activityName);
            } else {
                this.setStatus('success', '', code, activityName);
            }

            this.pendingSync.push(code);
            this.syncSessionTotal += 1;
            this.focusInput();
        },

        async pushPending() {
            if (this.pushing || this.syncing) {
                return;
            }

            if (!this.pendingSync.length) {
                return;
            }

            this.pushing = true;
            const pending = this.pendingSync.slice();
            this.pendingSync = [];

            const uniqueCodes = [...new Set(pending)];
            const res = await $wire.syncConsentCodes(uniqueCodes);
            if (!res || res.status !== 'ok') {
                this.pendingSync = pending.concat(this.pendingSync);
                this.syncError = 'Sync failed, will retry.';
                this.pushing = false;
                return;
            }

            for (const code of uniqueCodes) {
                if (this.records[code]) {
                    this.records[code].received = true;
                }
            }

            this.syncSessionSent += pending.length;
            this.syncError = '';
            this.pushing = false;
        },
    }
}
