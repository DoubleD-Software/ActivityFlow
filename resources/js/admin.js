window.excelUpload = function ($wire) {
    return {
        activities: [],
        distributionStatus: '', distributionError: '', distributionFailedCodes: [], fallbackActivityId: null, // distribution

        async distributePriorities() {
            const activityId = this.fallbackActivityId ? parseInt(this.fallbackActivityId) : null;
            if (!activityId || Number.isNaN(activityId)) {
                this.distributionStatus = '';
                this.distributionFailedCodes = [];
                this.distributionError = 'Please select a fallback activity.';
                return;
            }

            const res = await $wire.distributePriorities(activityId);
            if (!res || res.status !== 'ok') {
                const msg = res?.message ? ` ${res.message}` : '';
                this.distributionStatus = '';
                this.distributionFailedCodes = [];
                this.distributionError = `Unexpected response from server while distributing priorities.${msg}`;
                return;
            }

            const assigned = res.assigned ?? 0;
            const skipped = res.skipped ?? 0;
            const failed = res.failed ?? 0;
            const failedCodes = Array.isArray(res.failedCodes) ? res.failedCodes : [];
            const skippedPart = skipped ? ` Skipped (already assigned): ${skipped}.` : '';
            this.distributionStatus = `Assigned ${assigned} voters. Failed: ${failed}.${skippedPart}`;
            this.distributionFailedCodes = failedCodes;
            this.distributionError = '';
        },

        async init() {
            try {
                const acts = await $wire.getActivitiesList();
                const list = Array.isArray(acts?.activities) ? acts.activities : [];
                this.activities = list;
                if (list.length && !this.fallbackActivityId) {
                    this.fallbackActivityId = list[0].id;
                }
            } catch (_) {}
        },

    };
};
