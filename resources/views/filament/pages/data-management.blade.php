<x-filament::page>
    <div x-data="excelUpload($wire)" x-init="init()" class="space-y-8">
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Code Generation</h2>
            <input
                type="file"
                accept=".xlsx,.xls,.csv"
                @change="handleFileChange"
                class="fi-input cursor-pointer"
            />
            <div x-show="rows || skipped" class="space-y-1">
                <p><strong>Extracted:</strong> <span x-text="rows"></span></p>
                <p><strong>Skipped rows:</strong> <span x-text="skipped"></span></p>
            </div>
            <button
                class="fi-btn fi-btn-primary"
                @click="upload"
                x-show="rows > 0 && !checking && !done"
            >
                Upload & Validate Codes
            </button>
            <p x-show="checking" class="text-warning-600">Checking with server…</p>
            <p x-show="done" class="text-success-600">Codes accepted, mappings auto-downloaded. KEEP THEM SAFE!</p>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Load Mappings</h2>
            <input
                type="file"
                accept=".xlsx,.xls,.csv"
                @change="loadExportFile"
                class="fi-input cursor-pointer"
            />
            <p class="mt-2">
                <strong>Locally stored voters:</strong>
                <span x-text="localCount"></span>
            </p>
            <div class="flex gap-3 mt-2">
                <button
                    type="button"
                    class="fi-btn fi-btn-primary"
                    @click="verifyLocalCodes"
                >
                    Check validity against server
                </button>
                <button
                    type="button"
                    class="fi-btn fi-btn-secondary"
                    @click="clearLocal"
                >
                    Clear local storage
                </button>
            </div>
            <div class="mt-2 space-y-2" x-show="validityStatus">
                <p class="text-success-600" x-text="validityStatus"></p>
                <template x-if="missingOnServer.length">
                    <div>
                        <p class="font-semibold text-warning-600">Codes present locally but missing on server:</p>
                        <ul class="list-disc list-inside text-xs">
                            <template x-for="code in missingOnServer" :key="code">
                                <li x-text="formatMissingCode(code)"></li>
                            </template>
                        </ul>
                    </div>
                </template>
                <template x-if="extraOnServer.length">
                    <div>
                        <p class="font-semibold text-warning-600">Codes present on server but not locally:</p>
                        <ul class="list-disc list-inside text-xs">
                            <template x-for="code in extraOnServer" :key="code">
                                <li x-text="code"></li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Import bank SSV</h2>
            <input
                type="file"
                accept=".csv,.txt"
                @change="loadBankSsv"
                class="fi-input cursor-pointer"
            />
            <p class="mt-2">
                <strong>Loaded rows:</strong>
                <span x-text="bankImportCount"></span>
            </p>
            <button
                type="button"
                class="fi-btn fi-btn-primary"
                @click="verifyBankPayments"
                x-show="bankImportCount > 0"
            >
                Verify payments
            </button>
            <div class="mt-2 space-y-2" x-show="bankImportStatus || bankImportError">
                <p class="text-success-600" x-show="bankImportStatus" x-text="bankImportStatus"></p>
                <p class="text-danger-600" x-show="bankImportError" x-text="bankImportError"></p>
                <template x-if="bankImportMismatches.length">
                    <div>
                        <p class="font-semibold text-warning-600">Mismatched amounts:</p>
                        <ul class="list-disc list-inside text-xs">
                            <template x-for="item in bankImportMismatches" :key="item.code">
                                <li>
                                    <span x-text="item.code"></span>
                                    <span x-text="` paid ${formatBankAmount(item.paid)} vs expected ${formatBankAmount(item.expected)}`"></span>
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-lg">Generate PDF</h2>
            <p>
                <strong>Locally stored voters:</strong>
                <span x-text="localCount"></span>
            </p>
            <div class="flex flex-wrap items-center gap-3 mt-2">
                <label class="flex items-center gap-2">
                    <span>Select class:</span>
                    <select
                        x-model="selectedClass"
                        class="fi-select min-w-40 border rounded px-2 py-1"
                    >
                        <option value="__all">All</option>
                        <template x-for="cls in classOptions" :key="cls">
                            <option :value="cls" x-text="cls"></option>
                        </template>
                    </select>
                </label>
                <button
                    type="button"
                    class="fi-btn fi-btn-primary"
                    @click="generatePhasePdfs(false)"
                    x-show="localCount > 0"
                >
                    Generate Phase 1 PDFs
                </button>
                <button
                    type="button"
                    class="fi-btn fi-btn-secondary"
                    @click="generatePhasePdfs(true)"
                    x-show="localCount > 0"
                >
                    Generate Phase 2 PDFs
                </button>
            </div>
            <p x-show="pdfError" class="text-warning-600" x-text="pdfError"></p>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-lg">Class statistics</h2>
            <template x-if="!localCount">
                <p class="text-sm">
                    No local mappings found. Please generate or load mappings first in the sections above.
                </p>
            </template>
            <template x-if="localCount">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-3 mt-2">
                        <label class="flex items-center gap-2">
                            <span>Select classes:</span>
                            <select x-model="selectedClasses" multiple class="fi-select min-w-60 border rounded px-2 py-1">
                                <template x-for="cls in classOptions" :key="cls">
                                    <option :value="cls" x-text="cls"></option>
                                </template>
                            </select>
                        </label>
                        <button type="button" class="fi-btn fi-btn-primary" @click="exportAggregatedExcel" x-show="localCount > 0">
                            Export selected
                        </button>
                        <button type="button" class="fi-btn fi-btn-secondary" @click="selectedClasses = [...classOptions]; exportAggregatedExcel()" x-show="localCount > 0">
                            Export all
                        </button>
                    </div>
                </div>
            </template>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-lg">Activity statistics</h2>
            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-3 mt-2">
                    <label class="flex items-center gap-2">
                        <span>Select activity:</span>
                        <select x-model="selectedActivityId" class="fi-select min-w-60 border rounded px-2 py-1">
                            <template x-for="act in activities" :key="act.id">
                                <option :value="act.id" x-text="act.name"></option>
                            </template>
                        </select>
                    </label>
                    <button type="button" class="fi-btn fi-btn-primary" @click="exportActivityExcel">Export</button>
                </div>
            </div>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-lg">Distribution</h2>
            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-3 mt-2">
                    <label class="flex items-center gap-2">
                        <span>Fallback activity:</span>
                        <select
                            x-model="fallbackActivityId"
                            required
                            class="fi-select min-w-60 border rounded px-2 py-1"
                        >
                            <option value="" disabled>Select activity</option>
                            <template x-for="act in activities" :key="act.id">
                                <option :value="act.id" x-text="act.name"></option>
                            </template>
                        </select>
                    </label>
                    <button
                        type="button"
                        class="fi-btn fi-btn-primary"
                        @click="distributePriorities"
                        :disabled="!fallbackActivityId"
                    >
                        Distribute priorities
                    </button>
                </div>
                <div class="space-y-1" x-show="distributionStatus">
                    <p class="text-success-600" x-text="distributionStatus"></p>
                    <template x-if="distributionFailedCodes.length">
                        <div>
                            <p class="font-semibold text-warning-600">Failed codes:</p>
                            <ul class="list-disc list-inside text-xs">
                                <template x-for="code in distributionFailedCodes" :key="code">
                                    <li x-text="code"></li>
                                </template>
                            </ul>
                        </div>
                    </template>
                    <template x-if="distributionError">
                        <p class="text-danger-600" x-text="distributionError"></p>
                    </template>
                </div>
            </div>
        </section>
        <section class="space-y-4">
            <h2 class="font-bold text-lg">Debug PDF</h2>
            <div class="flex flex-wrap items-center gap-3 mt-2">
                <label class="flex items-center gap-2">
                    <span>Template:</span>
                    <select
                        x-model="debugActivitySelection"
                        class="fi-select min-w-60 border rounded px-2 py-1"
                    >
                        <option value="__phase1">Phase 1</option>
                        <template x-for="act in activities" :key="act.id">
                            <option :value="act.id" x-text="`Phase 2 - ${act.name}`"></option>
                        </template>
                    </select>
                </label>
                <label class="flex items-center gap-2">
                    <input type="checkbox" x-model="debugExportSource" class="fi-checkbox" />
                    <span>Export Typst source</span>
                </label>
                <button
                    type="button"
                    class="fi-btn fi-btn-primary"
                    @click="generateDebugPdf"
                >
                    Generate Debug PDF
                </button>
            </div>
            <p x-show="debugStatus" class="text-success-600" x-text="debugStatus"></p>
            <p x-show="debugError" class="text-danger-600" x-text="debugError"></p>
        </section>
    </div>
</x-filament::page>
