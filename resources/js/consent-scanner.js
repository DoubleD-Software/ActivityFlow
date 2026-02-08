window.consentScanner = function ($wire) {
    const normalizeCode = (value) => (value ?? '').toString().trim().toUpperCase();

    return {
        records: {},
        totalCount: 0,
        receivedCount: 0,
        pendingSync: [],
        syncSessionSent: 0,
        syncSessionTotal: 0,
        scanInput: '',
        syncing: false,
        pushing: false,
        syncError: '',
        isSynced: false,
        statusMessage: '',
        statusCode: '',
        statusActivity: '',
        statusClass: '',

        init() {
            this.setNeedsSyncStatus();
            this.startAutoSync();
            this.focusInput();
        },

        setStatus(mode, message, code = '', activity = '') {
            this.statusMessage = message;
            this.statusCode = code;
            this.statusActivity = activity;
            this.statusClass = this.statusClassFor(mode);
        },

        statusClassFor(mode) {
            if (mode === 'success') {
                return 'bg-emerald-600 text-white';
            }
            if (mode === 'warning') {
                return 'bg-amber-300 text-amber-950';
            }
            return 'bg-rose-600 text-white';
        },

        setNeedsSyncStatus() {
            this.isSynced = false;
            this.setStatus(
                'error',
                'Not synchronized. Sync before scanning.',
            );
        },

        focusInput() {
            this.$nextTick(() => this.$refs.scanInput?.focus());
        },

        startAutoSync() {
            setInterval(() => this.pushPending(), 5000);
        },

        async syncFromServer() {
            if (this.syncing) {
                return;
            }

            this.syncing = true;
            this.syncError = '';

            try {
                const res = await $wire.getConsentSyncData();
                if (!res || res.status !== 'ok') {
                    this.syncError = 'Failed to sync from server.';
                    this.syncing = false;
                    return;
                }

                const records = {};
                let receivedCount = 0;
                for (const row of res.rows || []) {
                    const code = normalizeCode(row.code);
                    if (!code) {
                        continue;
                    }
                    const consentAt = row.consent_received_at || null;
                    const received = Boolean(consentAt);
                    if (received) {
                        receivedCount += 1;
                    }
                    records[code] = {
                        code,
                        activity: row.activity || '',
                        received,
                    };
                }

                const pendingUnique = [...new Set(this.pendingSync)];
                for (const code of pendingUnique) {
                    const record = records[code];
                    if (record && !record.received) {
                        record.received = true;
                        receivedCount += 1;
                    }
                }

                this.records = records;
                this.totalCount = Object.keys(records).length;
                this.receivedCount = receivedCount;
                this.isSynced = true;
                this.syncSessionSent = 0;
                this.syncSessionTotal = this.pendingSync.length;
                this.setStatus('warning', 'Waiting for barcode input.');
                this.focusInput();
            } catch (err) {
                this.syncError = 'Failed to sync from server.';
            } finally {
                this.syncing = false;
            }
        },

        handleScan() {
            const code = normalizeCode(this.scanInput);
            this.scanInput = '';

            if (!code) {
                this.focusInput();
                return;
            }

            if (!this.isSynced || !this.totalCount) {
                this.setNeedsSyncStatus();
                this.focusInput();
                return;
            }

            const record = this.records[code];
            if (!record) {
                this.setStatus('error', 'Code not found on server.', code);
                this.focusInput();
                return;
            }

            const wasReceived = record.received;
            record.received = true;
            this.records[code] = record;

            if (!wasReceived) {
                this.receivedCount += 1;
            }

            const activityName = record.activity || 'Unassigned';
            if (wasReceived) {
                this.setStatus('warning', 'Code already scanned. Updating timestamp.', code, activityName);
            } else {
                this.setStatus('success', '', code, activityName);
            }

            this.pendingSync.push(code);
            this.syncSessionTotal += 1;
            this.focusInput();
        },

        async pushPending() {
            if (this.pushing || this.syncing) {
                return;
            }

            if (!this.pendingSync.length) {
                return;
            }

            this.pushing = true;
            const pending = this.pendingSync.slice();
            this.pendingSync = [];

            const uniqueCodes = [...new Set(pending)];
            const res = await $wire.syncConsentCodes(uniqueCodes);
            if (!res || res.status !== 'ok') {
                this.pendingSync = pending.concat(this.pendingSync);
                this.syncError = 'Sync failed, will retry.';
                this.pushing = false;
                return;
            }

            for (const code of uniqueCodes) {
                if (this.records[code]) {
                    this.records[code].received = true;
                }
            }

            this.syncSessionSent += pending.length;
            this.syncError = '';
            this.pushing = false;
        },
    }
}
