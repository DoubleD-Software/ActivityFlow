import { $typst } from '@myriaddreamin/typst.ts/dist/esm/contrib/snippet.mjs';
import compilerWasmUrl from '@myriaddreamin/typst-ts-web-compiler/pkg/typst_ts_web_compiler_bg.wasm?url';
import rendererWasmUrl from '@myriaddreamin/typst-ts-renderer/pkg/typst_ts_renderer_bg.wasm?url';
import { PDFDocument } from 'pdf-lib';
import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';
import { loadFonts } from '@myriaddreamin/typst.ts';
import { disableDefaultFontAssets } from '@myriaddreamin/typst.ts/options.init';
import { generateSepaQrSvg } from './sepa-qr';

const STORAGE_KEY = 'votersExport';
let crcTable = null;

window.pdfManager = function ($wire) {
    return {
        localVoters: [],
        localCount: 0,
        classOptions: [],
        selectedClass: '__all',
        pdfError: '',
        generationActive: false,
        generationLabel: '',
        generationStatus: '',
        generationDetail: '',
        generationError: '',
        generationStartedAt: null,
        generationElapsedMs: 0,
        generationVoterCurrent: 0,
        generationVoterTotal: 0,
        generationClassCurrent: 0,
        generationClassTotal: 0,
        generationTimer: null,
        activities: [],
        debugActivitySelection: '__phase1',
        debugExportSource: false,
        debugStatus: '',
        debugError: '',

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

            try {
                const acts = await $wire.getActivitiesList();
                const list = Array.isArray(acts?.activities) ? acts.activities : [];
                this.activities = list;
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
            this.beginGeneration(`${isPhase2 ? 'Phase 2' : 'Phase 1'} PDF generation`);

            try {
                this.updateGeneration('Loading template and settings...');
                const template = isPhase2
                    ? await $wire.getPhase2Template()
                    : await $wire.getPhase1Template();
                const qrPath = await $wire.getQRPath();
                const phase1End = await $wire.getPhase1End();
                const phase2End = await $wire.getPhase2End();
                const representativeEmail = await $wire.getRepresentativeEmail();
                const bank = await $wire.getBankDetails();
                const priceSuffix = await $wire.getPriceSuffix();
                const phase1Price = await $wire.getPhase1Price();

                if (!template) {
                    throw new Error(`${isPhase2 ? 'Phase 2' : 'Phase 1'} template not configured on server.`);
                }

                const byClass = {};
                for (const voter of this.localVoters) {
                    const cls = voter.class || 'Unknown';
                    if (!byClass[cls]) byClass[cls] = [];
                    byClass[cls].push(voter);
                }

                const targetClasses = this.selectedClass === '__all'
                    ? Object.keys(byClass)
                    : (byClass[this.selectedClass] ? [this.selectedClass] : []);

                if (!targetClasses.length) {
                    throw new Error('No voters found for the selected class.');
                }

                let phase2Data = {};
                if (isPhase2) {
                    this.updateGeneration('Loading assigned activities...');
                    const targetCodes = targetClasses.flatMap(cls => (byClass[cls] ?? []).map(v => v.code));
                    const res = await $wire.getPhase2PdfData(targetCodes);
                    if (!res || res.status !== 'ok') {
                        throw new Error('Unexpected response from server while preparing phase 2 PDFs.');
                    }
                    phase2Data = res.data ?? {};
                    if (!Object.keys(phase2Data).length) {
                        throw new Error('No final priorities found for the selected class(es). Please run distribution first.');
                    }
                }

                const classJobs = targetClasses
                    .map(cls => ({
                        cls,
                        people: isPhase2
                            ? (byClass[cls] ?? []).filter(p => phase2Data[p.code])
                            : (byClass[cls] ?? []),
                    }))
                    .filter(job => job.people.length);
                const totalPeople = classJobs.reduce((total, job) => total + job.people.length, 0);

                if (!totalPeople) {
                    throw new Error('No printable voters found for the selected class(es).');
                }

                const zipEntries = [];
                const shouldZip = this.selectedClass === '__all' && classJobs.length > 1;
                let processedPeople = 0;
                this.setGenerationProgress(processedPeople, totalPeople, 0, classJobs.length);

                for (let classIndex = 0; classIndex < classJobs.length; classIndex += 1) {
                    const { cls, people } = classJobs[classIndex];
                    const pdfBuffers = [];
                    this.setGenerationProgress(processedPeople, totalPeople, classIndex + 1, classJobs.length);
                    this.updateGeneration(`Preparing ${cls}...`, `${people.length} voter PDF(s)`);

                    for (const person of people) {
                        const code = person.code ?? '';
                        const label = person.name ? `${person.name} (${code})` : code;
                        this.updateGeneration(`Compiling ${label}...`, `Class ${cls}`);
                        const activityInfo = isPhase2 ? phase2Data[code]?.activity ?? {} : {};
                        const price = isPhase2 ? (phase2Data[code]?.price ?? '') : phase1Price;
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
                            priceSuffix,
                        });

                        const pdfData = await $typst.pdf({ mainContent: typstSource });
                        pdfBuffers.push(pdfData);
                        processedPeople += 1;
                        this.setGenerationProgress(processedPeople, totalPeople, classIndex + 1, classJobs.length);
                    }

                    this.updateGeneration(`Merging ${cls}...`, `${pdfBuffers.length} generated PDF(s)`);
                    const merged = await PDFDocument.create();
                    let pageCount = 0;

                    for (const buf of pdfBuffers) {
                        const src = await PDFDocument.load(buf);
                        const pages = await merged.copyPages(src, src.getPageIndices());
                        pageCount += pages.length;
                        pages.forEach(p => merged.addPage(p));
                    }

                    const finalBytes = await merged.save();
                    const safeClass = (cls || 'Unknown').replace(/[^A-Za-z0-9_-]+/g, '_');
                    const filename = `${isPhase2 ? 'phase2' : 'phase1'}_${safeClass}.pdf`;
                    const detail = `${pageCount} page(s), ${this.formatBytes(finalBytes.byteLength)}`;

                    if (shouldZip) {
                        this.updateGeneration(`Adding ${filename} to ZIP...`, detail);
                        zipEntries.push({ name: filename, data: finalBytes });
                    } else {
                        this.updateGeneration(`Downloading ${filename}...`, detail);
                        this.downloadBlob(new Blob([finalBytes], { type: 'application/octet-stream' }), filename);
                    }
                }

                if (shouldZip) {
                    const zipFilename = `${isPhase2 ? 'phase2' : 'phase1'}_all_classes.zip`;
                    this.updateGeneration(`Creating ${zipFilename}...`, `${zipEntries.length} PDF file(s)`);
                    const zipBlob = this.createZipBlob(zipEntries);
                    this.updateGeneration(`Downloading ${zipFilename}...`, this.formatBytes(zipBlob.size));
                    this.downloadBlob(zipBlob, zipFilename);
                    this.finishGeneration('PDF generation complete.', `${zipEntries.length} class PDF(s) exported as ZIP.`);
                } else {
                    this.finishGeneration('PDF generation complete.', '1 PDF downloaded.');
                }
            } catch (error) {
                const message = this.formatGenerationError(error);
                this.pdfError = message;
                this.failGeneration(message);
            }
        },

        async generateDebugPdf() {
            this.debugStatus = '';
            this.debugError = '';
            this.beginGeneration('Debug PDF generation');

            try {
                const isPhase1 = this.debugActivitySelection === '__phase1';
                const activityId = isPhase1 ? null : parseInt(this.debugActivitySelection);
                if (!isPhase1 && (!activityId || Number.isNaN(activityId))) {
                    throw new Error('Please select an activity for Phase 2.');
                }

                this.updateGeneration('Loading debug template and settings...');
                const template = isPhase1
                    ? await $wire.getPhase1Template()
                    : await $wire.getPhase2Template();

                if (!template) {
                    throw new Error(`${isPhase1 ? 'Phase 1' : 'Phase 2'} template not configured on server.`);
                }

                const qrPath = await $wire.getQRPath();
                const representativeEmail = await $wire.getRepresentativeEmail();
                const phase1End = await $wire.getPhase1End();
                const phase2End = isPhase1 ? '' : await $wire.getPhase2End();
                const bank = await $wire.getBankDetails();
                const priceSuffix = await $wire.getPriceSuffix();
                const phase1Price = await $wire.getPhase1Price();

                let activityInfo = { name: '', description: '', terms: '', base_price: null };
                if (!isPhase1) {
                    this.updateGeneration('Loading activity details...');
                    const res = await $wire.getActivityDebugInfo(activityId);
                    if (!res || res.status !== 'ok' || !res.activity) {
                        throw new Error(res?.message ?? 'Unexpected response while loading activity details.');
                    }
                    activityInfo = res.activity;
                }

                const example = {
                    name: 'Example Voter',
                    class: 'Example Class',
                    code: 'ABC123',
                };

                this.updateGeneration('Building Typst source...');
                const price = isPhase1 ? phase1Price : (activityInfo.base_price ?? '');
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
                    priceSuffix,
                });

                const safeName = (activityInfo.name || 'activity').replace(/[^A-Za-z0-9_-]+/g, '_');
                if (this.debugExportSource) {
                    const sourceFilename = isPhase1 ? 'debug_phase1.typ' : `debug_phase2_${safeName}.typ`;
                    this.updateGeneration(`Downloading ${sourceFilename}...`, `${this.formatBytes(new Blob([typstSource]).size)} Typst source`);
                    this.downloadTypstSource(typstSource, sourceFilename);
                }

                this.updateGeneration('Compiling debug PDF...');
                const pdfData = await $typst.pdf({ mainContent: typstSource });
                const blob = new Blob([pdfData], { type: 'application/octet-stream' });
                const filename = isPhase1 ? 'debug_phase1.pdf' : `debug_phase2_${safeName}.pdf`;
                this.updateGeneration(`Downloading ${filename}...`, this.formatBytes(blob.size));
                this.downloadBlob(blob, filename);
                this.debugStatus = this.debugExportSource ? 'PDF & Typst source exported.' : 'PDF generated.';
                this.finishGeneration(this.debugStatus);
            } catch (error) {
                const message = this.formatGenerationError(error);
                this.debugError = message;
                this.failGeneration(message);
            }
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
            priceSuffix,
        }) {
            const code = person.code ?? '';
            const svg = await QRCode.toString(qrPath + code, { type: 'svg', errorCorrectionLevel: 'M' });
            const barcodeSvg = this.generateBarcodeSvg(code);
            const hasPaymentPrice = price !== '' && price !== null && price !== undefined;
            const payQrSvg = hasPaymentPrice
                ? await generateSepaQrSvg(bank.iban, bank.bic, bank.account_holder, price, code)
                : '';

            const replacements = {
                qr: this.svgToTypstBytes(svg),
                id_barcode: this.svgToTypstBytes(barcodeSvg),
                end: this.escapeTypstText(phaseEnd ?? ''),
                email: this.escapeTypstText(representativeEmail?.toString().trim() ?? ''),
                name: this.escapeTypstText(person.name ?? ''),
                class: this.escapeTypstText(person.class ?? ''),
                code: this.escapeTypstText(code),
                iban: this.escapeTypstText(bank.iban ?? ''),
                bic: this.escapeTypstText(bank.bic ?? ''),
                account_holder: this.escapeTypstText(bank.account_holder ?? ''),
                price: this.escapeTypstText(hasPaymentPrice ? String(price) : ''),
                price_suffix: this.escapeTypstText(priceSuffix ?? ''),
                pay_qr: payQrSvg ? this.svgToTypstBytes(payQrSvg) : '',
            };

            let typstSource = this.replaceTypstPlaceholders(template, replacements);

            if (isPhase2) {
                typstSource = this.replaceTypstPlaceholders(typstSource, {
                    activity: this.escapeTypstText(activityInfo.name ?? ''),
                    description: this.escapeTypstText(activityInfo.description ?? ''),
                    terms: this.escapeTypstText(activityInfo.terms ?? ''),
                });
            }

            return typstSource;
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
            return "bytes(\"" + raw.replace(/\\/g, '\\\\').replace(/"/g, '\\"').replace(/(\r\n|\n|\r)/gm, "") + "\")";
        },

        escapeTypstText(value) {
            return String(value ?? '').replace(/[\\#\[\]$*_`@]/g, '\\$&');
        },

        replaceTypstPlaceholders(source, replacements) {
            let result = source;
            for (const [key, value] of Object.entries(replacements)) {
                result = result.replace(new RegExp(`{{\\s*${key}\\s*}}`, 'g'), () => value);
            }
            return result;
        },

        beginGeneration(label) {
            this.generationActive = true;
            this.generationLabel = label;
            this.generationStatus = 'Starting...';
            this.generationDetail = '';
            this.generationError = '';
            this.generationStartedAt = Date.now();
            this.generationElapsedMs = 0;
            this.generationVoterCurrent = 0;
            this.generationVoterTotal = 0;
            this.generationClassCurrent = 0;
            this.generationClassTotal = 0;
            window.clearInterval(this.generationTimer);
            this.generationTimer = window.setInterval(() => this.refreshGenerationElapsed(), 250);
        },

        updateGeneration(status, detail = '') {
            this.generationStatus = status;
            this.generationDetail = detail;
            this.refreshGenerationElapsed();
        },

        setGenerationProgress(voterCurrent, voterTotal, classCurrent, classTotal) {
            this.generationVoterCurrent = voterCurrent;
            this.generationVoterTotal = voterTotal;
            this.generationClassCurrent = classCurrent;
            this.generationClassTotal = classTotal;
            this.refreshGenerationElapsed();
        },

        finishGeneration(status, detail = '') {
            this.updateGeneration(status, detail);
            this.generationActive = false;
            window.clearInterval(this.generationTimer);
        },

        failGeneration(message) {
            this.generationError = message;
            this.updateGeneration('PDF generation failed.');
            this.generationActive = false;
            window.clearInterval(this.generationTimer);
        },

        refreshGenerationElapsed() {
            this.generationElapsedMs = this.generationStartedAt ? Date.now() - this.generationStartedAt : 0;
        },

        generationProgressPercent() {
            if (!this.generationVoterTotal) return 0;
            return Math.round((this.generationVoterCurrent / this.generationVoterTotal) * 100);
        },

        generationElapsedText() {
            const totalSeconds = Math.max(0, Math.floor(this.generationElapsedMs / 1000));
            const minutes = Math.floor(totalSeconds / 60);
            const seconds = totalSeconds % 60;
            return minutes ? `${minutes}m ${seconds.toString().padStart(2, '0')}s` : `${seconds}s`;
        },

        formatBytes(bytes) {
            if (!Number.isFinite(bytes) || bytes <= 0) return '0 B';
            const units = ['B', 'KB', 'MB'];
            let value = bytes;
            let index = 0;
            while (value >= 1024 && index < units.length - 1) {
                value /= 1024;
                index += 1;
            }
            return `${value.toFixed(index === 0 ? 0 : 1)} ${units[index]}`;
        },

        formatGenerationError(error) {
            if (Array.isArray(error)) return error.map(item => item?.message ?? String(item)).join('\n');
            if (error?.message) return error.message;
            return String(error || 'Unknown PDF generation error.');
        },

        createZipBlob(entries) {
            const encoder = new TextEncoder();
            const localParts = [];
            const centralParts = [];
            let offset = 0;

            for (const entry of entries) {
                const nameBytes = encoder.encode(entry.name);
                const data = entry.data instanceof Uint8Array ? entry.data : new Uint8Array(entry.data);
                const crc = this.crc32(data);
                const localHeader = this.zipHeader(30);
                localHeader.setUint32(0, 0x04034b50, true);
                localHeader.setUint16(4, 20, true);
                localHeader.setUint16(6, 0x0800, true);
                localHeader.setUint16(8, 0, true);
                localHeader.setUint16(10, 0, true);
                localHeader.setUint16(12, 0, true);
                localHeader.setUint32(14, crc, true);
                localHeader.setUint32(18, data.byteLength, true);
                localHeader.setUint32(22, data.byteLength, true);
                localHeader.setUint16(26, nameBytes.byteLength, true);
                localHeader.setUint16(28, 0, true);
                localParts.push(localHeader, nameBytes, data);

                const centralHeader = this.zipHeader(46);
                centralHeader.setUint32(0, 0x02014b50, true);
                centralHeader.setUint16(4, 20, true);
                centralHeader.setUint16(6, 20, true);
                centralHeader.setUint16(8, 0x0800, true);
                centralHeader.setUint16(10, 0, true);
                centralHeader.setUint16(12, 0, true);
                centralHeader.setUint16(14, 0, true);
                centralHeader.setUint32(16, crc, true);
                centralHeader.setUint32(20, data.byteLength, true);
                centralHeader.setUint32(24, data.byteLength, true);
                centralHeader.setUint16(28, nameBytes.byteLength, true);
                centralHeader.setUint16(30, 0, true);
                centralHeader.setUint16(32, 0, true);
                centralHeader.setUint16(34, 0, true);
                centralHeader.setUint16(36, 0, true);
                centralHeader.setUint32(38, 0, true);
                centralHeader.setUint32(42, offset, true);
                centralParts.push(centralHeader, nameBytes);

                offset += localHeader.byteLength + nameBytes.byteLength + data.byteLength;
            }

            const centralSize = centralParts.reduce((total, part) => total + part.byteLength, 0);
            const endHeader = this.zipHeader(22);
            endHeader.setUint32(0, 0x06054b50, true);
            endHeader.setUint16(8, entries.length, true);
            endHeader.setUint16(10, entries.length, true);
            endHeader.setUint32(12, centralSize, true);
            endHeader.setUint32(16, offset, true);
            endHeader.setUint16(20, 0, true);

            return new Blob([...localParts, ...centralParts, endHeader], { type: 'application/zip' });
        },

        zipHeader(size) {
            return new DataView(new ArrayBuffer(size));
        },

        crc32(data) {
            if (!crcTable) {
                crcTable = new Uint32Array(256);
                for (let i = 0; i < 256; i += 1) {
                    let c = i;
                    for (let j = 0; j < 8; j += 1) {
                        c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
                    }
                    crcTable[i] = c >>> 0;
                }
            }

            let crc = 0xffffffff;
            for (let i = 0; i < data.length; i += 1) {
                crc = crcTable[(crc ^ data[i]) & 0xff] ^ (crc >>> 8);
            }
            return (crc ^ 0xffffffff) >>> 0;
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
    };
};
