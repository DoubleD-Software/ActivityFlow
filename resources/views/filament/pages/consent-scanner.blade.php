<x-filament::page>
    <div x-data="consentScanner($wire)" x-init="init()" class="space-y-6">
        <section class="space-y-4">
            <div class="rounded-xl p-4 md:p-5" :class="statusClass">
                <div class="space-y-1">
                    <p class="text-3xl font-bold" x-show="statusActivity" x-text="statusActivity"></p>
                    <p class="text-2xl font-semibold" x-show="statusCode" x-text="statusCode"></p>
                </div>
                <p class="text-sm font-medium" x-text="statusMessage"></p>
            </div>
            <div class="grid gap-4 md:grid-cols-3">
                <div class="p-4">
                    <p class="text-xs uppercase text-gray-500">Total</p>
                    <p class="text-2xl font-semibold" x-text="totalCount"></p>
                </div>
                <div class="p-4">
                    <p class="text-xs uppercase text-gray-500">Received</p>
                    <p class="text-2xl font-semibold">
                        <span x-text="receivedCount"></span>
                        <span class="text-gray-500">/</span>
                        <span x-text="totalCount"></span>
                    </p>
                </div>
                <div class="p-4">
                    <p class="text-xs uppercase text-gray-500">Synced</p>
                    <p class="text-2xl font-semibold">
                        <span x-text="syncSessionSent"></span>
                        <span class="text-gray-500">/</span>
                        <span x-text="syncSessionTotal"></span>
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <input
                    id="consent-code"
                    x-ref="scanInput"
                    x-model="scanInput"
                    @keydown.enter.prevent="handleScan"
                    type="text"
                    class="fi-input-wrp fi-input w-full md:max-w-sm"
                    autocomplete="off"
                    placeholder="Scan barcode"
                />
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
        </section>
    </div>
</x-filament::page>
