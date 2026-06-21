<?php

namespace App\Filament\Pages;

use App\Enums\PhaseEnum;
use App\Models\Voter;
use App\Settings\BankSettings;
use App\Settings\ContentSettings;
use App\Settings\GeneralSettings;
use App\Settings\RepresentativeSettings;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use stdClass;

class PdfGeneration extends Page
{
    protected static string|null|\BackedEnum $navigationIcon = Heroicon::OutlinedDocumentText;
    protected static string|null|\UnitEnum $navigationGroup = 'Management';
    protected static ?string $navigationLabel = 'PDF Generation';
    protected static ?string $title = 'PDF Generation';
    protected string $view = 'filament.pages.pdf';

    public function getPhase1Template(): string
    {
        /** @var ContentSettings $settings */
        $settings = app(ContentSettings::class);
        return $settings->phase_1_generator ?? '';
    }

    public function getPhase2Template(): string
    {
        /** @var ContentSettings $settings */
        $settings = app(ContentSettings::class);
        return $settings->phase_2_generator ?? '';
    }

    public function getQRPath(): string
    {
        return config('app.url') . '/?code=';
    }

    public function getRepresentativeEmail(): string
    {
        return app(RepresentativeSettings::class)->email;
    }

    public function getBankDetails(): array
    {
        $settings = app(BankSettings::class);
        return [
            'iban' => $settings->iban ?? '',
            'bic' => $settings->bic ?? '',
            'account_holder' => $settings->account_holder ?? '',
        ];
    }

    public function getPhase1End(): string
    {
        return app(GeneralSettings::class)->phase_1_end->format('d.m.Y');
    }

    public function getPhase2End(): string
    {
        return app(GeneralSettings::class)->phase_2_end->format('d.m.Y');
    }

    public function getPriceSuffix(): string
    {
        return app(GeneralSettings::class)->price_suffix;
    }

    public function getPhase1Price(): float
    {
        return (float) app(GeneralSettings::class)->phase_1_price;
    }

    public function getPhase2PdfData(array $codes): array
    {
        $cleanCodes = collect($codes)
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->map(fn ($c) => trim((string) $c))
            ->unique()
            ->values()
            ->all();

        if (empty($cleanCodes)) {
            return ['status' => 'ok', 'data' => new stdClass()];
        }

        $voters = Voter::query()
            ->whereIn('code', $cleanCodes)
            ->whereNotNull('priority_id')
            ->with([
                'finalPriority.activity:id,name,template_description,template_terms,base_price',
                'finalPriority.fields.field',
            ])
            ->get();

        $data = [];
        foreach ($voters as $voter) {
            $priority = $voter->finalPriority;
            $activity = $priority?->activity;
            if (!$priority || !$activity) {
                continue;
            }
            $data[$voter->code] = [
                'activity' => [
                    'name' => (string) $activity->name,
                    'description' => (string) ($activity->template_description ?? ''),
                    'terms' => (string) ($activity->template_terms ?? ''),
                ],
                'price' => $priority->calculatePrice(PhaseEnum::Phase2),
            ];
        }

        return ['status' => 'ok', 'data' => (object) $data];
    }

    public function getActivitiesList(): array
    {
        $rows = DB::table('activities')
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->values()
            ->all();
        return ['status' => 'ok', 'activities' => $rows,];
    }

    public function getActivityDebugInfo(int $activityId): array
    {
        $activity = DB::table('activities')
            ->select('id', 'name', 'template_description', 'template_terms', 'base_price')
            ->where('id', $activityId)
            ->first();

        if (!$activity) {
            return [
                'status' => 'error',
                'message' => 'Activity not found.',
                'activity' => null,
            ];
        }

        return [
            'status' => 'ok',
            'activity' => [
                'id' => (int) $activity->id,
                'name' => (string) $activity->name,
                'description' => (string) ($activity->template_description ?? ''),
                'terms' => (string) ($activity->template_terms ?? ''),
                'base_price' => is_null($activity->base_price) ? null : (float) $activity->base_price,
            ],
        ];
    }
}
