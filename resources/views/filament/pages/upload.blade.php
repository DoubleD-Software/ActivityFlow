<x-filament::page>
    <div x-data="uploadManager($wire, { codePattern: @js(app(\App\Settings\GeneralSettings::class)->code_pattern) })" x-init="init()" class="space-y-8">
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Code generation</h2>
            <p class="text-sm">
                Code pattern:
                <span class="font-mono">{{ app(\App\Settings\GeneralSettings::class)->code_pattern }}</span>
            </p>
            <p class="text-sm text-danger-600" x-show="!codePatternValid" x-text="codePatternError"></p>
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
                Upload & validate codes
            </button>
            <p x-show="checking" class="text-warning-600">Checking with server…</p>
            <p x-show="done" class="text-success-600">Codes accepted, mappings auto-downloaded. KEEP THEM SAFE!</p>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Load mappings</h2>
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
                    @click="downloadCurrentMappings"
                    x-show="localCount > 0"
                >
                    Download current mappings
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
        <section class="space-y-4">
            <h2 class="font-bold text-xl">Import bank export</h2>
            <input
                type="file"
                accept=".csv,.txt"
                @change="loadBankExport"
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
                            <template x-for="(item, index) in bankImportMismatches" :key="index">
                                <li x-text="formatBankMismatch(item)"></li>
                            </template>
                        </ul>
                    </div>
                </template>
                <template x-if="bankImportDuplicates.length">
                    <div>
                        <p class="font-semibold text-warning-600">Duplicate codes in this import:</p>
                        <ul class="list-disc list-inside text-xs">
                            <template x-for="(code, index) in bankImportDuplicates" :key="index">
                                <li x-text="code"></li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>
        </section>
    </div>
</x-filament::page>
