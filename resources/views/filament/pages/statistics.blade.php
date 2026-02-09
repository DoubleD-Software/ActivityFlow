<x-filament::page>
    <div x-data="statisticsManager($wire, {{ app(\App\Settings\GeneralSettings::class)->priority_count }})" x-init="init()" class="space-y-8">
        <section class="space-y-4 border-b pb-4">
            <h2 class="font-bold text-lg">Class statistics</h2>
            <template x-if="!localCount">
                <p class="text-sm">
                    No local mappings found. Please generate or load mappings first.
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
        <section class="space-y-4">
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
    </div>
</x-filament::page>
