<x-filament::page>
    <div x-data="pdfManager($wire)" x-init="init()" class="space-y-8">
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
                    :disabled="generationActive"
                >
                    Generate Phase 1 PDFs
                </button>
                <button
                    type="button"
                    class="fi-btn fi-btn-secondary"
                    @click="generatePhasePdfs(true)"
                    x-show="localCount > 0"
                    :disabled="generationActive"
                >
                    Generate Phase 2 PDFs
                </button>
            </div>
            <div
                x-show="generationLabel"
                x-cloak
                class="rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm dark:border-gray-700 dark:bg-gray-900"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold" x-text="generationLabel"></p>
                        <p class="text-gray-600 dark:text-gray-300" x-text="generationStatus"></p>
                    </div>
                    <div class="text-right text-gray-600 dark:text-gray-300">
                        <p x-text="generationActive ? 'Running' : (generationError ? 'Failed' : 'Done')"></p>
                        <p x-text="generationElapsedText()"></p>
                    </div>
                </div>
                <div x-show="generationVoterTotal > 0 || generationClassTotal > 0" class="mt-3">
                    <div class="mb-1 flex flex-wrap justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
                        <span x-show="generationVoterTotal > 0" x-text="`${generationVoterCurrent} / ${generationVoterTotal} voters`"></span>
                        <span x-show="generationClassTotal > 0" x-text="`${generationClassCurrent} / ${generationClassTotal} classes`"></span>
                        <span x-show="generationVoterTotal > 0" x-text="`${generationProgressPercent()}%`"></span>
                    </div>
                    <div class="h-2 overflow-hidden rounded bg-gray-200 dark:bg-gray-700">
                        <div
                            class="h-full bg-primary-600 transition-all"
                            :style="`width: ${generationProgressPercent()}%`"
                        ></div>
                    </div>
                </div>
                <p x-show="generationDetail" class="mt-2 text-gray-600 dark:text-gray-300" x-text="generationDetail"></p>
                <p x-show="generationError" class="mt-2 whitespace-pre-wrap text-danger-600" x-text="generationError"></p>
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
                    :disabled="generationActive"
                >
                    Generate Debug PDF
                </button>
            </div>
            <p x-show="debugStatus" class="text-success-600" x-text="debugStatus"></p>
        </section>
    </div>
</x-filament::page>
