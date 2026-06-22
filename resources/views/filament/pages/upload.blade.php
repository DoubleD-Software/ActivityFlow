<x-filament::page>
    <div x-data="uploadManager($wire, { codePattern: @js(app(\App\Settings\GeneralSettings::class)->code_pattern) })" x-init="init()" class="space-y-8">
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Code generation</h2>
            <p class="text-sm">
                Current code pattern:
                <span class="font-mono">{{ app(\App\Settings\GeneralSettings::class)->code_pattern }}</span>
            </p>
            <p class="text-sm">
                Upload a file that contains two columns: name and class.<br>You will then receive a mapping file which contains
                the only mapping between the voter's code and the name.<br>Upload it to the load mappings section on other devices.
            </p>
            <p class="text-sm text-danger-600" x-show="!codePatternValid" x-text="codePatternError"></p>
            <div class="flex flex-wrap gap-3">
                <input
                    type="file"
                    accept=".xlsx,.xls,.csv"
                    @change="handleFileChange"
                    class="fi-input cursor-pointer"
                />
                <button
                    type="button"
                    class="fi-btn fi-btn-secondary"
                    @click="downloadCodeGenerationTemplate"
                >
                    Download template
                </button>
            </div>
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
            <p class="text-sm">
                Upload the mappings file generated from the generator above. Verify integrity if needed.<br>
                When deleting users here, keep the row in the mapping file and add a deletion note in the 4th column.<br>
                Loading this mapping will then show the note.
            </p>
            <input
                type="file"
                accept=".xlsx,.xls,.csv"
                @change="loadExportFile"
                class="fi-input cursor-pointer"
            />
            <p class="mt-2" x-show="localCount === 0">
                No voters loaded.
            </p>
            <p class="mt-2" x-show="localCount > 0">
                <strong>Locally stored voters:</strong>
                <span x-text="localCount"></span>
            </p>
            <div class="flex gap-3 mt-2" x-show="localCount > 0">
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
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Import bank export</h2>
            <p class="text-sm">
                Upload an exported bank statement to check for payment.<br>It will automatically extract the payment reference,
                the amount, and the time of transaction regardless of order.<br>If, however, issues arise and problems occur
                while reading the data, consider deleting all other rows.
            </p>
            <input
                type="file"
                accept=".csv,.txt"
                @change="loadBankExport"
                class="fi-input cursor-pointer"
            />
            <p class="mt-2" x-show="bankImportCount > 0">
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
        <section class="space-y-4">
            <h2 class="font-bold text-xl">Import activities</h2>
            <p class="text-sm">
                Columns, in order: name, base price, operating cost, max participants, description, terms,
                template description, template terms.<br>
                Existing activities are updated by name. Fields and info files are not imported.
            </p>
            <div class="flex flex-wrap gap-3">
                <input
                    type="file"
                    accept=".xlsx,.xls,.csv"
                    @change="loadActivityImportFile"
                    class="fi-input cursor-pointer"
                />
                <button
                    type="button"
                    class="fi-btn fi-btn-secondary"
                    @click="downloadActivityImportTemplate"
                >
                    Download template
                </button>
                <button
                    type="button"
                    class="fi-btn fi-btn-secondary"
                    @click="downloadCurrentActivities"
                >
                    Download current activities
                </button>
            </div>
            <div x-show="activityImportCount || activityImportSkipped" class="space-y-1">
                <p><strong>Valid rows:</strong> <span x-text="activityImportCount"></span></p>
                <p><strong>Skipped rows:</strong> <span x-text="activityImportSkipped"></span></p>
            </div>
            <button
                type="button"
                class="fi-btn fi-btn-primary"
                @click="importActivities"
                x-show="activityImportCount > 0 && !activityImportImporting"
            >
                Add/update activities
            </button>
            <p x-show="activityImportImporting" class="text-warning-600">Importing activities...</p>
            <p x-show="activityImportStatus" class="text-success-600" x-text="activityImportStatus"></p>
            <p x-show="activityImportError" class="text-danger-600" x-text="activityImportError"></p>
        </section>
    </div>
</x-filament::page>
