<div
    x-data="{
        display: window.localStorage.getItem('activityStatsDisplay') || 'chart',
        setDisplay(value) {
            this.display = value;
            window.localStorage.setItem('activityStatsDisplay', value);
            window.dispatchEvent(new CustomEvent('activity-stats-display-changed', { detail: value }));
        },
    }"
    x-init="setDisplay(display)"
    class="flex h-full items-center justify-end"
>
    <div class="inline-flex overflow-hidden rounded-lg border border-gray-200 bg-white text-sm shadow-sm dark:border-white/10 dark:bg-gray-900">
        <button
            type="button"
            @click="setDisplay('chart')"
            class="px-3 py-1.5 font-medium transition"
            :class="display === 'chart'
                ? 'bg-primary-600 text-white'
                : 'text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-white/5'"
        >
            Chart
        </button>
        <button
            type="button"
            @click="setDisplay('list')"
            class="border-l border-gray-200 px-3 py-1.5 font-medium transition dark:border-white/10"
            :class="display === 'list'
                ? 'bg-primary-600 text-white'
                : 'text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-white/5'"
        >
            List
        </button>
    </div>
</div>
