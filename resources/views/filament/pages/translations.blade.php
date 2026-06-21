<x-filament::page>
    <form wire:submit="save" class="space-y-6">
        <section class="flex flex-wrap items-end gap-3">
            <label class="space-y-1">
                <span class="block text-sm font-medium">Default language</span>
                <select wire:model="defaultLanguage" class="fi-select min-w-48 border rounded px-2 py-1">
                    @foreach($languages as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>

            <button type="button" wire:click="resetAll" class="fi-btn fi-btn-secondary">
                Reset all to default language
            </button>

            <button type="submit" class="fi-btn fi-btn-primary">
                Save translations
            </button>
        </section>

        @foreach(collect($rows)->groupBy('group') as $group => $groupRows)
            <section class="space-y-3">
                <h2 class="text-lg font-bold">{{ $group }}</h2>

                <div class="overflow-x-auto border rounded-lg">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b text-left">
                                <th class="p-3 w-56">Key</th>
                                <th class="p-3">Text</th>
                                <th class="p-3 w-72">Description</th>
                                <th class="p-3 w-32"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groupRows as $row)
                                @php($index = collect($rows)->search(fn ($candidate) => $candidate['key'] === $row['key']))
                                <tr class="border-b last:border-b-0 align-top">
                                    <td class="p-3">
                                        <p class="font-mono text-xs">{{ $row['key'] }}</p>
                                        @if($row['is_override'] ?? false)
                                            <span class="mt-2 inline-block rounded bg-primary-100 px-2 py-0.5 text-xs text-primary-700">
                                                Custom
                                            </span>
                                        @endif
                                    </td>
                                    <td class="p-3">
                                        <textarea
                                            wire:model="rows.{{ $index }}.value"
                                            wire:change="$set('rows.{{ $index }}.is_override', true)"
                                            rows="2"
                                            class="w-full rounded border px-2 py-1"
                                        ></textarea>
                                        <p class="mt-1 text-xs text-gray-500">
                                            Default: {{ $row['default'] }}
                                        </p>
                                    </td>
                                    <td class="p-3 text-gray-600">{{ $row['description'] }}</td>
                                    <td class="p-3">
                                        <button
                                            type="button"
                                            wire:click="resetRow({{ $index }})"
                                            class="fi-btn fi-btn-secondary"
                                        >
                                            Reset
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    </form>
</x-filament::page>
