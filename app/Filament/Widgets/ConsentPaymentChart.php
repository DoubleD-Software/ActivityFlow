<?php

namespace App\Filament\Widgets;

use App\Models\Voter;
use Filament\Widgets\ChartWidget;

class ConsentPaymentChart extends ChartWidget
{
    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Consent and payment';

    protected function getData(): array
    {
        $none = Voter::whereNull('paid_at')
            ->whereNull('consent_received_at')
            ->count();
        $paidOnly = Voter::whereNotNull('paid_at')
            ->whereNull('consent_received_at')
            ->count();
        $consentOnly = Voter::whereNull('paid_at')
            ->whereNotNull('consent_received_at')
            ->count();
        $paidAndConsent = Voter::whereNotNull('paid_at')
            ->whereNotNull('consent_received_at')
            ->count();

        return [
            'datasets' => [
                [
                    'data' => [
                        $none,
                        $paidOnly,
                        $consentOnly,
                        $paidAndConsent,
                    ],
                    'backgroundColor' => [
                        '#94a3b8',
                        '#60a5fa',
                        '#f59e0b',
                        '#34d399',
                    ],
                    'borderWidth' => 0,
                ],
            ],
            'labels' => ['None', 'Paid', 'Consent', 'Paid + Consent'],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
