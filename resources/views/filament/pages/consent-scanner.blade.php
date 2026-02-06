<x-filament::page>
    <div x-data="consentScanner($wire)" x-init="init()" class="space-y-6">
        <section class="space-y-4">
            <div class="rounded-xl border p-6" :class="statusClass">
                <div class="space-y-1">
                    <p class="text-2xl font-bold" x-text="statusTitle"></p>
                    <p class="text-lg" x-text="statusMessage"></p>
                </div>
                <div class="mt-4 space-y-1 text-sm">
                    <p x-show="statusActivity">
                        <span class="font-semibold">Activity:</span>
                        <span x-text="statusActivity"></span>
                    </p>
                    <p x-show="statusCode">
                        <span class="font-semibold">Code:</span>
                        <span x-text="statusCode"></span>
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button
                    type="button"
                    class="fi-btn fi-btn-primary"
                    @click="syncFromServer"
                    :disabled="syncing || pushing"
                >
                    Sync from server
                </button>
                <p class="text-sm text-gray-600" x-show="syncing">Syncing...</p>
                <p class="text-sm text-gray-600" x-show="pushing">Pushing updates...</p>
                <p class="text-sm text-danger-600" x-show="syncError" x-text="syncError"></p>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <div class="rounded-lg border p-4">
                    <p class="text-xs uppercase text-gray-500">Total</p>
                    <p class="text-2xl font-semibold" x-text="totalCount"></p>
                </div>
                <div class="rounded-lg border p-4">
                    <p class="text-xs uppercase text-gray-500">Received</p>
                    <p class="text-2xl font-semibold">
                        <span x-text="receivedCount"></span>
                        <span class="text-gray-500">/</span>
                        <span x-text="totalCount"></span>
                    </p>
                </div>
                <div class="rounded-lg border p-4">
                    <p class="text-xs uppercase text-gray-500">Synced</p>
                    <p class="text-2xl font-semibold">
                        <span x-text="syncSessionSent"></span>
                        <span class="text-gray-500">/</span>
                        <span x-text="syncSessionTotal"></span>
                    </p>
                </div>
            </div>

            <div class="space-y-2">
                <label class="block text-sm font-medium" for="consent-code">Scan code</label>
                <input
                    id="consent-code"
                    x-ref="scanInput"
                    x-model="scanInput"
                    @keydown.enter.prevent="handleScan"
                    type="text"
                    class="fi-input w-full md:max-w-sm"
                    autocomplete="off"
                    placeholder="Scan barcode and press Enter"
                />
                <p class="text-xs text-gray-500">The scanner should send Enter to submit.</p>
            </div>
        </section>
    </div>
</x-filament::page>
