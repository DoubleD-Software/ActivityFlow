<?php

namespace App\Filament\Resources\Voters\Schemas;

use App\Enums\ActivityFieldType;
use App\Models\Activity;
use App\Models\ActivityField;
use App\Models\VoterPriority;
use App\Settings\GeneralSettings;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class VoterForm
{
    public static function configure(Schema $schema): Schema
    {
        $priceSuffix = app(GeneralSettings::class)->price_suffix;

        return $schema
            ->components([
                TextInput::make('code')->required(),
                DateTimePicker::make('voted_at')->native(false),
                DateTimePicker::make('paid_at')->native(false),
                DateTimePicker::make('consent_received_at')->native(false),
                TextInput::make('amount_paid')->numeric()->suffix($priceSuffix),
                Select::make('priority_id')
                    ->label('Final activity')
                    ->placeholder('None')
                    ->native(false)
                    ->searchable()
                    ->options(function (Get $get): array {
                        $priorities = $get('priorities') ?? [];
                        if (! is_array($priorities) || empty($priorities)) {
                            return [];
                        }
                        $activityIds = collect($priorities)->pluck('activity_id')->filter()->unique()->all();
                        $activityNames = Activity::whereIn('id', $activityIds)->pluck('name', 'id');
                        $options = [];
                        foreach (array_values($priorities) as $index => $priority) {
                            if (empty($priority['id']) || empty($priority['activity_id'])) {
                                continue;
                            }
                            $activityId   = $priority['activity_id'];
                            $activityName = $activityNames[$activityId] ?? 'None';
                            $options[$priority['id']] = ($index + 1) . ': ' . $activityName;
                        }
                        return $options;
                    })
                    ->disabled(function (Get $get): bool {
                        $priorities = $get('priorities') ?? [];
                        if (!is_array($priorities) || empty($priorities)) {
                            return true;
                        }
                        return !collect($priorities)->contains(fn ($priority) => !empty($priority['id']));
                    }),
                Repeater::make('priorities')
                    ->label('Priorities')
                    ->relationship('priorities')
                    ->orderColumn('priority')
                    ->mutateRelationshipDataBeforeCreateUsing(fn (array $data): array => self::normalizePriorityOrder($data))
                    ->mutateRelationshipDataBeforeSaveUsing(fn (array $data): array => self::normalizePriorityOrder($data))
                    ->defaultItems(0)
                    ->collapsed(true)
                    ->live()
                    ->afterStateHydrated(function (Repeater $component, ?array $state) {
                        if (!is_array($state)) {
                            return;
                        }
                        $newState = [];
                        foreach ($state as $key => $item) {
                            $activityId = $item['activity_id'] ?? null;
                            $fieldsState = $item['fields'] ?? [];
                            $fieldsById = [];
                            foreach ($fieldsState as $fieldRow) {
                                $fieldId = $fieldRow['activity_field_id'] ?? null;
                                if ($fieldId) {
                                    $fieldsById[$fieldId] = $fieldRow;
                                }
                            }
                            $mergedFields = [];
                            if ($activityId) {
                                $activityFields = ActivityField::query()
                                    ->where('activity_id', $activityId)
                                    ->where('type', ActivityFieldType::Select->value)
                                    ->with('options')
                                    ->get();
                                foreach ($activityFields as $field) {
                                    if (isset($fieldsById[$field->id])) {
                                        $mergedFields[] = $fieldsById[$field->id];
                                    } else {
                                        $mergedFields[] = [
                                            'activity_field_id' => $field->id,
                                            'value' => self::defaultOptionValue($field),
                                        ];
                                    }
                                }
                            }
                            $item['fields'] = $mergedFields;
                            $newState[$key] = $item;
                        }
                        $component->state($newState);
                    })
                    ->schema([
                        Hidden::make('id'),
                        Select::make('activity_id')
                            ->label('Activity')
                            ->relationship('activity', 'name')
                            ->required()
                            ->distinct()
                            ->preload()
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function ($state, callable $set) {
                                $set('fields', VoterForm::buildFieldStatesForActivity($state));
                            }),
                        Checkbox::make('fallback')
                            ->label('Fallback')
                            ->default(false),
                        Repeater::make('fields')
                            ->label('Questions')
                            ->relationship('fields')
                            ->defaultItems(0)
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->visible(function (Get $get): bool {
                                $activityId = $get('activity_id');
                                if (!$activityId) {
                                    return false;
                                }
                                return ActivityField::query()
                                    ->where('activity_id', $activityId)
                                    ->where('type', ActivityFieldType::Select->value)
                                    ->exists();
                            })
                            ->schema([
                                Hidden::make('id'),
                                Hidden::make('activity_field_id'),
                                Select::make('value')
                                    ->label(function (Get $get): string {
                                        $fieldId = $get('activity_field_id');
                                        if (! $fieldId) {
                                            return 'Answer';
                                        }
                                        $field = ActivityField::find($fieldId);
                                        if (! $field) {
                                            return 'Answer';
                                        }
                                        return $field->required ? $field->label : $field->label . ' (optional)';
                                    })
                                    ->native(false)
                                    ->options(function (Get $get): array {
                                        $fieldId = $get('activity_field_id');
                                        if (!$fieldId) {
                                            return [];
                                        }
                                        $field = ActivityField::query()
                                            ->with('options')
                                            ->find($fieldId);
                                        if (!$field || $field->type !== ActivityFieldType::Select->value) {
                                            return [];
                                        }
                                        return $field->options
                                            ->mapWithKeys(fn ($option) => [
                                                (string) $option->id => self::formatOptionLabel(
                                                    (string) $option->label,
                                                    (float) $option->price_modifier,
                                                ),
                                            ])
                                            ->all();
                                    })
                                    ->required(function (Get $get): bool {
                                        $fieldId = $get('activity_field_id');
                                        if (! $fieldId) {
                                            return false;
                                        }
                                        return (bool) ActivityField::find($fieldId)?->required;
                                    })
                                    ->formatStateUsing(function ($state) {
                                        if (blank($state)) {
                                            return null;
                                        }
                                        if (is_numeric($state)) {
                                            return (string) $state;
                                        }
                                        if (is_array($state)) {
                                            return $state['option_id'] ?? $state['id'] ?? null;
                                        }
                                        $decoded = json_decode($state, true);
                                        return is_array($decoded)
                                            ? ($decoded['option_id'] ?? $decoded['id'] ?? null)
                                            : null;
                                    })
                                    ->dehydrateStateUsing(function ($state) {
                                        if ($state === null || $state === '') {
                                            return null;
                                        }
                                        return (string) $state;
                                    }),
                            ]),
                    ])
                    ->itemLabel(function (array $state, Get $get, string $key): ?string {
                        $items = $get('priorities') ?? [];
                        $keys = array_keys($items);
                        $index = array_search($key, $keys, true);
                        $number = is_int($index) ? $index + 1 : null;
                        $activityName = null;
                        if (isset($state['activity_id'])) {
                            $activityName = Activity::find($state['activity_id'])?->name;
                        }
                        if ($activityName === null && $number === null) {
                            return null;
                        }
                        if ($activityName === null) {
                            return (string) $number;
                        }
                        if ($number === null) {
                            return $activityName;
                        }
                        return "$number: $activityName";
                    })
                    ->itemNumbers(false)
                    ->collapsible(),
                TextInput::make('final_price')
                    ->label('Final price')
                    ->disabled()
                    ->dehydrated(false)
                    ->suffix($priceSuffix)
                    ->formatStateUsing(function (Get $get): ?string {
                        $priorityId = $get('priority_id');
                        if (!$priorityId) {
                            return null;
                        }
                        $priority = VoterPriority::query()
                            ->with(['activity', 'fields.field'])
                            ->find($priorityId);
                        return $priority?->calculatePrice();
                    }),
            ]);
    }

    protected static function buildFieldStatesForActivity(?int $activityId): array
    {
        if (!$activityId) {
            return [];
        }
        return ActivityField::query()
            ->where('activity_id', $activityId)
            ->where('type', ActivityFieldType::Select->value)
            ->with('options')
            ->get()
            ->map(fn (ActivityField $field) => [
                'activity_field_id' => $field->id,
                'value' => self::defaultOptionValue($field),
            ])
            ->values()
            ->all();
    }

    protected static function defaultOptionValue(ActivityField $field): ?string
    {
        if (blank($field->default_value)) {
            return null;
        }

        $optionId = (int) $field->default_value;

        return $field->options->contains('id', $optionId) ? (string) $optionId : null;
    }

    protected static function normalizePriorityOrder(array $data): array
    {
        if (isset($data['priority'])) {
            $data['priority'] = max(0, (int) $data['priority'] - 1);
        }

        return $data;
    }

    protected static function formatOptionLabel(string $label, float $modifier): string
    {
        if ($modifier == 0.0) {
            return $label;
        }

        $sign = $modifier > 0 ? '+' : '';

        return $label . ' (' . $sign . number_format($modifier) . ' ' . app(GeneralSettings::class)->price_suffix . ')';
    }
}
