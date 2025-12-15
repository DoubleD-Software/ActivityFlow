<x-filament::page>
    <div x-data="excelUpload($wire)" x-init="init()" class="space-y-8">
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-xl">Code Generation</h2>
            <input
                type="file"
                accept=".xlsx,.xls,.csv"
                @change="handleFileChange"
                class="fi-input"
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
                class="fi-input"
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
                                <li x-text="code"></li>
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
                    @click="generatePhase1Pdfs"
                    x-show="localCount > 0"
                >
                    Generate PDFs
                </button>
            </div>
        </section>
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-lg">Class statistics</h2>
            <template x-if="!localCount">
                <p class="text-sm text-gray-600">
                    No local mappings found. Please generate or load mappings first in the sections above.
                </p>
            </template>
            <template x-if="localCount">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="flex items-center gap-2">
                            <span>Select class:</span>
                            <select x-model="statsSelectedClass" class="fi-select min-w-40 border rounded px-2 py-1">
                                <template x-for="cls in classOptions" :key="cls">
                                    <option :value="cls" x-text="cls"></option>
                                </template>
                                <option value="__all">All (Excel)</option>
                            </select>
                        </label>
                        <button type="button" class="fi-btn fi-btn-primary" @click="handleStats">
                            <span x-show="!statsLoading">Show statistics</span>
                            <span x-show="statsLoading">Loading…</span>
                        </button>
                        <button
                            type="button"
                            class="fi-btn fi-btn-secondary"
                            @click="exportExcelWithVoted"
                            x-show="localCount > 0"
                        >
                            Export voted status
                        </button>
                    </div>
                    <div class="text-sm space-y-1" x-show="statsReady && statsSelectedClass !== '__all_excel' && !statsLoading">
                        <p>
                            <strong>Class:</strong>
                            <span x-text="statsSelectedClass"></span>
                        </p>
                        <p>
                            <strong>Total in class:</strong>
                            <span x-text="statsTotal ?? 0"></span>
                        </p>
                        <p>
                            <strong>Voted:</strong>
                            <span x-text="statsVoted ?? 0"></span>
                        </p>
                        <p>
                            <strong>Paid:</strong>
                            <span x-text="statsPaid ?? 0"></span>
                        </p>
                    </div>
                </div>
            </template>
        </section>
    </div>
</x-filament::page>
