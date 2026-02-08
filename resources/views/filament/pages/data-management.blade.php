<x-filament::page>
    <div x-data="excelUpload($wire)" x-init="init()" class="space-y-8">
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
    </div>
</x-filament::page>
