@props([
    'payment',
])

@php
    $qrModule = Vite::asset('resources/js/sepa-qr.js');
    $qrPayload = [
        'iban' => $payment['iban'],
        'bic' => $payment['bic'],
        'recipient' => $payment['recipient'],
        'amount' => $payment['amount'],
        'reference' => $payment['reference'],
    ];
@endphp

<x-card shadow class="mt-3 border {{ $payment['paid'] ? 'border-primary' : 'border-error' }}">
    <div
        x-data="{
            open: false,
            qrSvg: '',
            async toggleQr() {
                this.open = !this.open;

                if (!this.open || this.qrSvg) {
                    return;
                }

                const sepaQrModule = await import(@js($qrModule));
                const generateSepaQrSvg = sepaQrModule.generateSepaQrSvg ?? sepaQrModule.default ?? window.generateSepaQrSvg;
                this.qrSvg = await generateSepaQrSvg(
                    @js($qrPayload['iban']),
                    @js($qrPayload['bic']),
                    @js($qrPayload['recipient']),
                    @js($qrPayload['amount']),
                    @js($qrPayload['reference']),
                );
            },
        }"
    >
        <div class="{{ $payment['paid'] ? '' : 'mb-3' }}">
            <div class="flex flex-row items-center justify-between gap-4 text-lg font-semibold">
                <p>{{ \App\Support\Translations::get('common.event_price') }}</p>
                <p class="shrink-0 text-right">{{ $payment['amount_display'] }}</p>
            </div>
            <p class="mt-1 text-sm">
                {{ \App\Support\Translations::get($payment['paid'] ? 'view.payment_paid_title' : 'view.payment_unpaid_title') }}
            </p>
        </div>

        @unless($payment['paid'])
            <div class="divide-y divide-base-content/10 text-sm">
                <div class="flex flex-row items-center justify-between gap-4 py-2">
                    <p class="shrink-0 text-base-content/70">{{ \App\Support\Translations::get('view.payment_recipient') }}</p>
                    <p class="min-w-0 text-right wrap-break-word">{{ $payment['recipient'] }}</p>
                </div>
                <div class="flex flex-row items-center justify-between gap-4 py-2">
                    <p class="shrink-0 text-base-content/70">{{ \App\Support\Translations::get('view.payment_iban') }}</p>
                    <p class="min-w-0 text-right font-mono wrap-break-word">{{ $payment['iban'] }}</p>
                </div>
                <div class="flex flex-row items-center justify-between gap-4 py-2">
                    <p class="shrink-0 text-base-content/70">{{ \App\Support\Translations::get('view.payment_bic') }}</p>
                    <p class="min-w-0 text-right font-mono wrap-break-word">{{ $payment['bic'] }}</p>
                </div>
                <div class="flex flex-row items-center justify-between gap-4 py-2">
                    <p class="shrink-0 text-base-content/70">{{ \App\Support\Translations::get('view.payment_reference') }}</p>
                    <p class="min-w-0 text-right font-mono wrap-break-word">{{ $payment['reference'] }}</p>
                </div>
            </div>

            <button
                type="button"
                class="mt-3 text-sm font-medium underline"
                @click="toggleQr"
            >
                <span x-text="open ? @js(\App\Support\Translations::get('view.payment_hide_qr')) : @js(\App\Support\Translations::get('view.payment_show_qr'))">
                    {{ \App\Support\Translations::get('view.payment_show_qr') }}
                </span>
            </button>

            <div x-cloak x-show="open" class="mt-3 flex justify-center">
                <div x-html="qrSvg" class="[&>svg]:h-70 [&>svg]:w-70"></div>
            </div>
        @endunless
    </div>
</x-card>
