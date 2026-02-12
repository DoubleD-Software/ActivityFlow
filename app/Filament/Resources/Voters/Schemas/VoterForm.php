<?php

namespace App\Filament\Resources\Voters\Schemas;

use App\Enums\ActivityFieldType;
use App\Models\Activity;
use App\Models\ActivityField;
use App\Models\VoterPriority;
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
        return $schema
            ->components([
                TextInput::make('code')->required(),
                DateTimePicker::make('voted_at')->native(false),
                DateTimePicker::make('paid_at')->native(false),
                DateTimePicker::make('consent_received_at')->native(false),
                TextInput::make('amount_paid')->numeric()->suffix(' €'),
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
                                    ->get();
                                foreach ($activityFields as $field) {
                                    if (isset($fieldsById[$field->id])) {
                                        $mergedFields[] = $fieldsById[$field->id];
                                    } else {
                                        $mergedFields[] = [
                                            'activity_field_id' => $field->id,
                                            'value' => null,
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
                                        $field = ActivityField::find($fieldId);
                                        if (!$field || $field->type !== ActivityFieldType::Select->value) {
                                            return [];
                                        }
                                        $parts = explode(';', (string) $field->options);
                                        $options = [];
                                        for ($i = 0; $i < count($parts); $i += 2) {
                                            $label = $parts[$i] ?? null;
                                            if ($label === null) {
                                                continue;
                                            }
                                            $modifier = isset($parts[$i + 1]) ? (float) $parts[$i + 1] : 0;
                                            $labelWithPrice = $label;
                                            if ($modifier != 0.0) {
                                                $sign = $modifier > 0 ? '+' : '';
                                                $labelWithPrice .= ' (' . $sign . number_format($modifier) . ' €)';
                                            }
                                            $options[$i / 2] = $labelWithPrice;
                                        }
                                        return $options;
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
                                        if (is_array($state)) {
                                            return $state['index'] ?? null;
                                        }
                                        $decoded = json_decode($state, true);
                                        if (!is_array($decoded)) {
                                            return null;
                                        }
                                        return $decoded['index'] ?? null;
                                    })
                                    ->dehydrateStateUsing(function ($state, Get $get) {
                                        if ($state === null || $state === '') {
                                            return null;
                                        }
                                        $fieldId = $get('activity_field_id');
                                        if (!$fieldId) {
                                            return null;
                                        }
                                        $field = ActivityField::find($fieldId);
                                        if (!$field || $field->type !== ActivityFieldType::Select->value) {
                                            return null;
                                        }
                                        // Trim wrapping quotes from options string like "Hello;0;No Hello;5"
                                        $optionsRaw = trim((string) $field->options, " \t\n\r\0\x0B\"'");
                                        $parts = explode(';', $optionsRaw);
                                        $idx = (int) $state;
                                        $label = $parts[$idx * 2] ?? null;
                                        $modifier = $parts[$idx * 2 + 1] ?? null;
                                        $label = $label !== null ? trim((string) $label, " \t\n\r\0\x0B\"'") : null;
                                        $modifier = $modifier !== null ? trim((string) $modifier, " \t\n\r\0\x0B\"'") : null;
                                        return json_encode([
                                            'index' => $idx,
                                            'label' => $label,
                                            'price_modifier' => $modifier !== null ? (float) $modifier : 0,
                                        ]);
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
                    ->suffix(' €')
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
            ->get()
            ->map(fn (ActivityField $field) => [
                'activity_field_id' => $field->id,
                'value' => null,
            ])
            ->values()
            ->all();
    }
}
