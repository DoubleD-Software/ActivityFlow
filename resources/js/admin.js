import { $typst } from '@myriaddreamin/typst.ts/dist/esm/contrib/snippet.mjs';
import compilerWasmUrl from '@myriaddreamin/typst-ts-web-compiler/pkg/typst_ts_web_compiler_bg.wasm?url';
import rendererWasmUrl from '@myriaddreamin/typst-ts-renderer/pkg/typst_ts_renderer_bg.wasm?url';
import { PDFDocument } from 'pdf-lib';
import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';
import {loadFonts} from "@myriaddreamin/typst.ts";
import {disableDefaultFontAssets} from "@myriaddreamin/typst.ts/options.init";

const STORAGE_KEY = 'votersExport';

window.excelUpload = function ($wire) {
    return {
        localVoters: [], localCount: 0,

        classOptions: [], selectedClass: '__all', pdfError: '', // for PDF export

        activities: [], // Activity export
        distributionStatus: '', distributionError: '', distributionFailedCodes: [], fallbackActivityId: null, // distribution
        debugActivitySelection: '__phase1', debugExportSource: false, debugStatus: '', debugError: '', // debug pdf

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
                if (list.length && !this.fallbackActivityId) {
                    this.fallbackActivityId = list[0].id;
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
            if (!this.classOptions.length) {
                this.selectedClass = '__all';
            } else if (
                this.selectedClass !== '__all' &&
                !this.classOptions.includes(this.selectedClass)
            ) {
                this.selectedClass = '__all';
            }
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
