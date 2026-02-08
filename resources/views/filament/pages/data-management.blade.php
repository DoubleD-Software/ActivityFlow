<x-filament::page>
    <div x-data="excelUpload($wire)" x-init="init()" class="space-y-8">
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
