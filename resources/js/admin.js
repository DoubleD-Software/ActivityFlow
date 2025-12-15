import * as XLSX from 'xlsx'
import { $typst } from '@myriaddreamin/typst.ts/dist/esm/contrib/snippet.mjs';
import compilerWasmUrl from '@myriaddreamin/typst-ts-web-compiler/pkg/typst_ts_web_compiler_bg.wasm?url';
import rendererWasmUrl from '@myriaddreamin/typst-ts-renderer/pkg/typst_ts_renderer_bg.wasm?url';
import { PDFDocument } from 'pdf-lib';
import QRCode from 'qrcode';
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

window.excelUpload = function ($wire) {
    return {
        rows: 0, skipped: 0, processed: [], checking: false, done: false, // for export

        localVoters: [], localCount: 0, validityStatus: '', missingOnServer: [], extraOnServer: [], // for import

        classOptions: [], selectedClass: '__all', // for PDF export

        statsSelectedClass: '__all', statsPaid: null, statsVoted: null, statsTotal: null, statsLoading: false, statsReady: false, // for class stats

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

        async handleStats() {
            if (!this.localVoters.length) {
                alert('No voters in local storage. Import or generate first.');
                return;
            }

            this.statsReady = false;

            if (!this.statsSelectedClass) {
                return;
            }

            if (this.statsSelectedClass === '__all') {
                await this.exportClassStatsExcel();
            } else {
                await this.fetchSingleClassStats(this.statsSelectedClass);
            }
        },

        async fetchSingleClassStats(cls) {
            const codes = this.codesForClass(cls);

            this.statsLoading = true;
            this.statsTotal = codes.length;

            if (!codes.length) {
                this.statsPaid = 0;
                this.statsVoted = 0;
                this.statsLoading = false;
                this.statsReady = true;
                return;
            }

            const res = await $wire.getClassStats(codes);

            if (res && res.status === 'ok') {
                this.statsPaid = res.paid ?? 0;
                this.statsVoted = res.voted ?? 0;
            } else {
                this.statsPaid = 0;
                this.statsVoted = 0;
                alert('Unexpected response from server while loading statistics.');
            }

            this.statsLoading = false;
            this.statsReady = true;
        },

        async exportClassStatsExcel() {
            this.statsLoading = true;

            const rows = [['Class', 'Voted', 'Paid', 'Total']];

            for (const cls of this.classOptions) {
                const codes = this.codesForClass(cls);
                if (!codes.length) continue;
                const res = await $wire.getClassStats(codes);
                const voted = res && res.status === 'ok' ? (res.voted ?? 0) : 0;
                const paid = res && res.status === 'ok' ? (res.paid ?? 0) : 0;
                const total = codes.length;
                rows.push([cls, voted, paid, total]);
            }

            const worksheet = XLSX.utils.aoa_to_sheet(rows);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Class stats');

            const now = new Date();
            const pad = (n) => n.toString().padStart(2, '0');
            const formatted = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}`;

            XLSX.writeFile(workbook, `class_stats_${formatted}.xlsx`);

            this.statsLoading = false;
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
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, "Export");

            const now = new Date()
            const pad = (n) => n.toString().padStart(2, '0')
            const formatted = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}`

            XLSX.writeFile(workbook, `voters_${formatted}.xlsx`)
        },

        async exportExcelWithVoted() {
            if (!this.localVoters.length) {
                alert('No voters in local storage. Import or generate first.');
                return;
            }

            let targetVoters;
            if (this.statsSelectedClass === '__all') {
                targetVoters = this.localVoters;
            } else {
                const cls = this.statsSelectedClass || 'Unknown';
                targetVoters = this.localVoters.filter(v => (v.class || 'Unknown') === cls);
            }

            if (!targetVoters.length) {
                alert('No voters found for the selected class.');
                return;
            }

            const codes = targetVoters.map(v => v.code).filter(Boolean);

            const res = await $wire.getVotedStates(codes);
            if (!res || res.status !== 'ok') {
                alert('Unexpected response from server while loading voted states.');
                return;
            }

            const votedByCode = res.votedByCode ?? {};

            const sortedVoters = [...targetVoters].sort((a, b) => {
                const aVoted = votedByCode[a.code] ? 1 : 0;
                const bVoted = votedByCode[b.code] ? 1 : 0;

                // voted first (1), not voted last (0)
                if (aVoted !== bVoted) return bVoted - aVoted;

                // stable-ish tie-breakers (optional but nice)
                const aClass = (a.class ?? '').toString();
                const bClass = (b.class ?? '').toString();
                const classCmp = aClass.localeCompare(bClass);
                if (classCmp !== 0) return classCmp;

                const aName = (a.name ?? '').toString();
                const bName = (b.name ?? '').toString();
                const nameCmp = aName.localeCompare(bName);
                if (nameCmp !== 0) return nameCmp;

                const aCode = (a.code ?? '').toString();
                const bCode = (b.code ?? '').toString();
                return aCode.localeCompare(bCode);
            });

            const rows = [
                ["Code", "Name", "Class", "Voted?"],
                ...sortedVoters.map(v => [
                    v.code ?? '',
                    v.name ?? '',
                    v.class ?? '',
                    votedByCode[v.code] ? 'Yes' : 'No',
                ]),
            ];

            const worksheet = XLSX.utils.aoa_to_sheet(rows);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, "Voted state");

            const now = new Date()
            const pad = (n) => n.toString().padStart(2, '0')
            const formatted = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}`

            const suffix = this.selectedClass === '__all'
                ? 'all'
                : (this.selectedClass || 'Unknown').toString().replace(/[^A-Za-z0-9_-]+/g, '_');

            XLSX.writeFile(workbook, `voters_voted_${suffix}_${formatted}.xlsx`)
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

                if (!code) break;

                entries.push({ code, name, class: klass });
            }

            this.localVoters = entries;
            this.updateLocalStorage();
            this.validityStatus = '';
            this.missingOnServer = [];
            this.extraOnServer = [];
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

        async generatePhase1Pdfs() {
            if (!this.localVoters.length) {
                alert('No voters in local storage. Import or generate first.');
                return;
            }

            const template = await $wire.getPhase1Template();
            const qrPath = await $wire.getQRPath();
            const phase1End = await $wire.getPhase1End();
            const representativeEmail = await $wire.getRepresentativeEmail();

            if (!template) {
                alert('Phase 1 template not configured on server.');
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
                targetClasses = byClass[this.selectedClass]
                    ? [this.selectedClass]
                    : [];
            }

            if (!targetClasses.length) {
                alert('No voters found for the selected class.');
                return;
            }

            for (const cls of targetClasses) {
                const people = byClass[cls];
                const pdfBuffers = [];

                for (const person of people) {
                    const code = person.code ?? '';
                    const svg = await QRCode.toString(qrPath + code, { type: 'svg', errorCorrectionLevel: 'M' });

                    const typstSource = template
                        .replace(/{{\s*qr\s*}}/g, "bytes(\"" + svg.toString().replace(/"/g, '\\"')
                            .replace(/(\r\n|\n|\r)/gm, "") + "\")")
                        .replace(/{{\s*end\s*}}/g, phase1End ?? '')
                        .replace(/{{\s*email\s*}}/g, representativeEmail.toString().trim().replace(/@/g, '\\@')
                            ?? '')
                        .replace(/{{\s*name\s*}}/g, person.name ?? '')
                        .replace(/{{\s*class\s*}}/g, person.class ?? '')
                        .replace(/{{\s*code\s*}}/g, person.code ?? '');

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
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = `phase1_${safeClass}.pdf`;
                a.click();
                URL.revokeObjectURL(a.href);
            }
        },
    }
}
