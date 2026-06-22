import * as XLSX from 'xlsx';
import { buildRegex, buildRegexBody, generateCode } from './code-pattern';

const STORAGE_KEY = 'votersExport';
const ACTIVITY_COLUMNS = [
    { key: 'name', label: 'Name' },
    { key: 'base_price', label: 'Base price' },
    { key: 'operating_cost', label: 'Operating cost' },
    { key: 'max_participants', label: 'Max participants' },
    { key: 'description', label: 'Description' },
    { key: 'terms', label: 'Terms' },
    { key: 'template_description', label: 'Template description' },
    { key: 'template_terms', label: 'Template terms' },
];

function parseExcel(buffer) {
    const workbook = XLSX.read(buffer, { type: 'array' });
    const sheet = workbook.Sheets[workbook.SheetNames[0]];
    const data = XLSX.utils.sheet_to_json(sheet, { header: 1 });

    let entries = [];
    let skipped = 0;

    for (let i = 1; i < data.length; i++) {
        const row = data[i];

        if (!row || row.length < 2) break;

        const name = row[0]?.toString().trim();
        const klass = row[1]?.toString().trim();

        if (!name && !klass) break;

        if (!name || !klass) {
            skipped++;
            continue;
        }

        if (!name || !klass || name.toString().trim().length === 0 || klass.toString().trim().length === 0) {
            skipped++;
            continue;
        }

        entries.push({ name, class: klass });
    }

    return { entries, skipped };
}

function autoFitCols(aoa, min = 8, max = 60) {
    const colCount = Math.max(0, ...aoa.map(r => (r ? r.length : 0)));
    return Array.from({ length: colCount }, (_, i) => {
        const w = Math.max(0, ...aoa.map(r => (r?.[i] ?? '').toString().length));
        return { wch: Math.min(max, Math.max(min, w + 2)) };
    });
}

function parseActivityExcel(buffer) {
    const workbook = XLSX.read(buffer, { type: 'array' });
    const sheet = workbook.Sheets[workbook.SheetNames[0]];
    const data = XLSX.utils.sheet_to_json(sheet, { header: 1, raw: false });
    const rows = [];
    let skipped = 0;

    for (let i = 1; i < data.length; i++) {
        const row = data[i] ?? [];
        const hasAnyValue = ACTIVITY_COLUMNS.some((_, index) => {
            const value = row[index];
            return value !== null && value !== undefined && String(value).trim() !== '';
        });

        if (!hasAnyValue) {
            continue;
        }

        const activity = {};
        ACTIVITY_COLUMNS.forEach((column, index) => {
            activity[column.key] = row[index] === undefined || row[index] === null
                ? ''
                : String(row[index]).trim();
        });

        if (!activity.name) {
            skipped++;
            continue;
        }

        rows.push(activity);
    }

    return { rows, skipped };
}

function parseBankAmountValue(value) {
    if (value === null || value === undefined) return null;
    let raw = String(value).trim();
    if (raw === '') return null;
    raw = raw.replace(/ /g, '');
    if (!/^[0-9.,-]+$/.test(raw)) return null;
    const patterns = [
        /^-?\d+(?:[.,]\d{1,2})?$/,
        /^-?\d{1,3}(?:\.\d{3})*(?:,\d{1,2})?$/,
        /^-?\d{1,3}(?:,\d{3})*(?:\.\d{1,2})?$/,
    ];
    if (!patterns.some(pattern => pattern.test(raw))) return null;
    if (raw.includes(',') && raw.includes('.')) {
        if (raw.lastIndexOf(',') > raw.lastIndexOf('.')) {
            raw = raw.replace(/\./g, '').replace(/,/g, '.');
        } else {
            raw = raw.replace(/,/g, '');
        }
    } else {
        raw = raw.replace(/,/g, '.');
    }
    const num = Number.parseFloat(raw);
    return Number.isFinite(num) ? num : null;
}

function isValidDateValue(value) {
    if (value === null || value === undefined) return false;
    const raw = String(value).trim();
    if (raw === '') return false;
    const match = raw.match(/^(\d{1,2})\.(\d{1,2})\.(\d{2}|\d{4})$/);
    if (!match) return false;
    const day = Number.parseInt(match[1], 10);
    const month = Number.parseInt(match[2], 10);
    let year = Number.parseInt(match[3], 10);
    if (match[3].length === 2) {
        year += 2000;
    }
    const date = new Date(year, month - 1, day);
    return (
        date.getFullYear() === year &&
        date.getMonth() === month - 1 &&
        date.getDate() === day
    );
}

window.uploadManager = function ($wire, options = {}) {
    const codePattern = (options.codePattern ?? '').trim();
    const codeRegex = buildRegex(codePattern, { anchored: false });
    return {
        codePattern,
        codeRegex,
        codePatternValid: !!codeRegex,
        codePatternError: codeRegex ? '' : 'Invalid code pattern from settings.',
        rows: 0,
        skipped: 0,
        processed: [],
        checking: false,
        done: false,
        localVoters: [],
        localCount: 0,
        validityStatus: '',
        missingOnServer: [],
        extraOnServer: [],

        bankImportRows: [],
        bankImportCount: 0,
        bankImportStatus: '',
        bankImportError: '',
        bankImportImported: 0,
        bankImportMatched: 0,
        bankImportPaidCorrect: 0,
        bankImportDuplicates: [],
        bankImportMismatches: [],

        activityImportRows: [],
        activityImportCount: 0,
        activityImportSkipped: 0,
        activityImportStatus: '',
        activityImportError: '',
        activityImportImporting: false,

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
        },

        async handleFileChange(e) {
            const file = e.target.files?.[0];
            if (!file) return;

            if (!this.codeRegex) {
                this.rows = 0;
                this.skipped = 0;
                this.processed = [];
                this.done = false;
                return;
            }

            const buffer = await file.arrayBuffer();
            const { entries, skipped } = parseExcel(buffer);

            this.rows = entries.length;
            this.skipped = skipped;

            const codes = this.generateUniqueCodes(entries.length);

            this.processed = entries.map((entry, i) => ({
                ...entry,
                code: codes[i],
            }));

            this.done = false;
        },

        downloadCodeGenerationTemplate() {
            const data = [
                ['Name', 'Class'],
                ['Example Voter', 'Example Class'],
            ];

            const worksheet = XLSX.utils.aoa_to_sheet(data);
            worksheet['!cols'] = autoFitCols(data);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Voters');
            XLSX.writeFile(workbook, 'code_generation_template.xlsx');
        },

        async loadActivityImportFile(e) {
            const file = e.target.files?.[0];
            if (!file) return;

            this.activityImportStatus = '';
            this.activityImportError = '';
            this.activityImportRows = [];
            this.activityImportCount = 0;
            this.activityImportSkipped = 0;

            try {
                const buffer = await file.arrayBuffer();
                const { rows, skipped } = parseActivityExcel(buffer);
                this.activityImportRows = rows;
                this.activityImportCount = rows.length;
                this.activityImportSkipped = skipped;
                if (!rows.length) {
                    this.activityImportError = 'No valid activities found. The first column must contain the activity name.';
                }
            } catch (error) {
                this.activityImportError = `Could not read file: ${error?.message ?? error}`;
            }
        },

        async importActivities() {
            if (!this.activityImportRows.length) return;

            this.activityImportImporting = true;
            this.activityImportStatus = '';
            this.activityImportError = '';

            try {
                const res = await $wire.importActivities(this.activityImportRows);
                if (res.status !== 'ok') {
                    this.activityImportError = 'Import failed.';
                    return;
                }

                this.activityImportStatus = `${res.created ?? 0} added, ${res.updated ?? 0} updated, ${res.skipped ?? 0} skipped.`;
            } catch (error) {
                this.activityImportError = `Import failed: ${error?.message ?? error}`;
            } finally {
                this.activityImportImporting = false;
            }
        },

        downloadActivityImportTemplate() {
            const data = [
                ACTIVITY_COLUMNS.map(column => column.label),
                [
                    'Example activity',
                    '20',
                    '12',
                    '30',
                    'Description shown during voting',
                    'Terms shown before submitting',
                    'Description used in phase 2 PDF',
                    'Terms used in phase 2 PDF',
                ],
            ];

            const worksheet = XLSX.utils.aoa_to_sheet(data);
            worksheet['!cols'] = autoFitCols(data);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Activities');
            XLSX.writeFile(workbook, 'activity_import_template.xlsx');
        },

        async downloadCurrentActivities() {
            const rows = await $wire.getActivityExportRows();
            const data = [
                ACTIVITY_COLUMNS.map(column => column.label),
                ...rows.map(row => ACTIVITY_COLUMNS.map(column => row[column.key] ?? '')),
            ];

            const worksheet = XLSX.utils.aoa_to_sheet(data);
            worksheet['!cols'] = autoFitCols(data);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Activities');
            XLSX.writeFile(workbook, 'activities_current.xlsx');
        },

        async upload() {
            this.checking = true;

            while (true) {
                const codes = this.processed.map(p => p.code);

                const res = await $wire.checkCodes(codes);

                if (res.status === 'ok') {
                    this.done = true;
                    this.checking = false;
                    const existingByCode = new Map(
                        this.localVoters.map(v => [v.code, v])
                    );
                    for (const p of this.processed) {
                        const existing = existingByCode.get(p.code);
                        existingByCode.set(p.code, {
                            code: p.code,
                            name: p.name,
                            class: p.class,
                            reason: existing?.reason ?? '',
                        });
                    }
                    this.localVoters = Array.from(existingByCode.values());
                    this.updateLocalStorage();
                    await this.exportExcel();
                    return;
                }

                if (res.status === 'error' && res.duplicates) {
                    res.duplicates.forEach(dup => {
                        const idx = this.processed.findIndex(p => p.code === dup);
                        if (idx >= 0) {
                            let newCode;
                            do newCode = this.generateCode();
                            while (this.processed.some(p => p.code === newCode));
                            this.processed[idx].code = newCode;
                        }
                    });
                }
            }
        },

        async exportExcel() {
            const data = [
                ["Code", "Name", "Class", "Information"],
                ...this.localVoters.map(item => [
                    item.code,
                    item.name,
                    item.class,
                    item.reason ?? '',
                ])
            ];

            const worksheet = XLSX.utils.aoa_to_sheet(data);
            worksheet['!cols'] = autoFitCols(data);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, "Export");

            const now = new Date();
            const pad = (n) => n.toString().padStart(2, '0');
            const formatted = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}`;

            XLSX.writeFile(workbook, `voters_${formatted}.xlsx`);
        },

        async downloadCurrentMappings() {
            if (!this.localVoters.length) {
                this.validityStatus = 'No local voters loaded.';
                return;
            }
            await this.exportExcel();
        },

        updateLocalStorage() {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(this.localVoters));
            this.localCount = this.localVoters.length;
        },

        generateCode() {
            return generateCode(this.codePattern);
        },

        generateUniqueCodes(count) {
            if (!this.codeRegex) {
                return [];
            }
            const set = new Set();
            while (set.size < count) {
                set.add(this.generateCode());
            }
            return Array.from(set);
        },

        hasPurposeCode(value) {
            if (!this.codeRegex || value === null || value === undefined) return false;
            return this.codeRegex.test(String(value));
        },

        extractPurposeCodes(value) {
            if (!this.codePatternValid || value === null || value === undefined) return [];
            const body = buildRegexBody(this.codePattern);
            if (!body) return [];
            const regex = new RegExp(body, 'gi');
            const matches = String(value).match(regex) ?? [];
            return Array.from(new Set(matches));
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

        resetBankImportState(overrides = {}) {
            this.bankImportRows = [];
            this.bankImportCount = 0;
            this.bankImportError = '';
            this.bankImportStatus = '';
            this.bankImportImported = 0;
            this.bankImportMatched = 0;
            this.bankImportPaidCorrect = 0;
            this.bankImportDuplicates = [];
            this.bankImportMismatches = [];
            Object.assign(this, overrides);
        },

        parseBankExport(text) {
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

        async loadBankExport(event) {
            const file = event.target.files?.[0];
            if (!file) return;

            const text = await file.text();
            const rows = this.parseBankExport(text);
            if (!rows.length) {
                this.resetBankImportState({ bankImportError: 'No rows found in file.' });
                return;
            }

            const headerCandidate = rows[0] ?? [];
            const headerLooksLikeData = headerCandidate.some(
                cell => isValidDateValue(cell) || parseBankAmountValue(cell) !== null || this.hasPurposeCode(cell)
            );
            const dataStartIndex = headerLooksLikeData ? 0 : 1;
            const dataRows = rows
                .slice(dataStartIndex)
                .filter(row => Array.isArray(row) && row.some(cell => String(cell ?? '').trim() !== ''));

            if (!dataRows.length) {
                this.resetBankImportState({ bankImportError: 'No data rows found in file.' });
                return;
            }

            const colCount = Math.max(0, ...dataRows.map(r => r.length));
            let bookingIdx;
            let amountIdx;
            let purposeIdx;

            for (let i = 0; i < colCount; i++) {
                if (bookingIdx === undefined && dataRows.every(row => isValidDateValue(row[i]))) {
                    bookingIdx = i;
                }
                if (amountIdx === undefined && dataRows.every(row => parseBankAmountValue(row[i]) !== null
                        && !isValidDateValue(row[i]))) {
                    amountIdx = i;
                }
                if (purposeIdx === undefined && dataRows.some(row => this.hasPurposeCode(row[i]))) {
                    purposeIdx = i;
                }
            }

            if (purposeIdx === undefined || amountIdx === undefined || bookingIdx === undefined) {
                const missing = [];
                if (bookingIdx === undefined) missing.push('date');
                if (amountIdx === undefined) missing.push('amount');
                if (purposeIdx === undefined) missing.push('verwendungszweck');
                this.resetBankImportState({
                    bankImportError: `Missing columns: ${missing.join(', ')}.`,
                });
                return;
            }

            const entries = [];
            for (const row of dataRows) {
                const purpose = row[purposeIdx]?.toString().trim() ?? '';
                const amount = row[amountIdx]?.toString().trim() ?? '';
                const bookingDate = row[bookingIdx]?.toString().trim() ?? '';
                if (!purpose && !amount) continue;
                const codes = this.extractPurposeCodes(purpose);
                if (!codes.length) continue;
                entries.push({ codes, amount, bookingDate });
            }

            this.resetBankImportState({
                bankImportRows: entries,
                bankImportCount: entries.length,
            });
        },

        formatBankAmount(value) {
            if (value === null || value === undefined || value === '') return '';
            const num = typeof value === 'number' ? value : parseFloat(value);
            if (!Number.isFinite(num)) return String(value);
            return num.toFixed(2);
        },

        formatBankMismatch(item) {
            const paid = this.formatBankAmount(item?.paid);
            const expected = item?.expected === null || item?.expected === undefined
                ? '?'
                : this.formatBankAmount(item.expected);
            const codes = Array.isArray(item?.codes) ? item.codes : [];
            const details = codes
                .map(detail => {
                    const code = detail?.code ?? '';
                    const exp = detail?.expected === null || detail?.expected === undefined
                        ? '?'
                        : this.formatBankAmount(detail.expected);
                    return code ? `${code} ${exp}` : '';
                })
                .filter(Boolean)
                .join(', ');
            const base = `got ${paid} vs expected ${expected}`;
            return details ? `${base} (${details})` : base;
        },

        async verifyBankPayments() {
            if (!this.bankImportRows.length) {
                this.bankImportStatus = 'No bank rows loaded.';
                return;
            }

            const existingRows = this.bankImportRows;
            const existingCount = this.bankImportCount;
            this.resetBankImportState({
                bankImportRows: existingRows,
                bankImportCount: existingCount,
            });

            const res = await $wire.verifyBankPayments(this.bankImportRows);
            if (!res || res.status !== 'ok') {
                this.bankImportError = res?.message ?? 'Unexpected response from server.';
                return;
            }

            this.bankImportImported = res.importedRows ?? 0;
            this.bankImportMatched = res.matchedCodes ?? 0;
            this.bankImportPaidCorrect = res.paidCorrect ?? 0;
            this.bankImportDuplicates = Array.isArray(res.duplicateCodes) ? res.duplicateCodes : [];
            this.bankImportMismatches = Array.isArray(res.mismatches) ? res.mismatches : [];
            this.bankImportStatus = `Imported ${this.bankImportImported} rows. Matched ${this.bankImportMatched} codes. Correctly paid ${this.bankImportPaidCorrect}.`;
        },
    };
};
