<?php

use App\Settings\ContentSettings;
use App\Settings\RepresentativeSettings;
use App\Support\Translations;
use Illuminate\Support\Str;
use function Livewire\Volt\{state};

$contentSettings = app(ContentSettings::class);
$representativeSettings = app(RepresentativeSettings::class);

state([
    'name' => $representativeSettings->name,
    'email' => null,
    'address' => $representativeSettings->address,
    'privacyPolicyMarkdown' => $contentSettings->privacy_policy_markdown,
]);

$revealEmail = function () {
    $this->email = app(RepresentativeSettings::class)->email;
};

$renderMarkdown = function (string $markdown): string {
    return Str::markdown($markdown, [
        'html_input' => 'strip',
        'allow_unsafe_links' => false,
    ]);
};

?>

@php
    $policyMarkdown = str_replace(
        ['{{ representative_name }}', '{{ representative_address }}'],
        [e($name), e($address)],
        $privacyPolicyMarkdown,
    );
    $policySegments = explode('{{ representative_email_reveal }}', $policyMarkdown);
@endphp

<div
    class="space-y-4 [&_h1]:text-2xl [&_h1]:font-semibold [&_h1]:mb-4 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:mt-6 [&_h2]:mb-2 [&_p]:mb-3 [&_ul]:list-disc [&_ul]:list-inside [&_ul]:mb-3"
>
    @foreach($policySegments as $segment)
        {!! $this->renderMarkdown($segment) !!}

        @if(! $loop->last)
            <p class="font-medium">
                @if ($this->email)
                    <a class="underline" href="mailto:{{ $this->email }}">
                        {{ $this->email }}
                    </a>
                @else
                    <button type="button" wire:click="revealEmail" class="underline">
                        {{ Translations::get('privacy.show_email') }}
                    </button>
                @endif
            </p>
        @endif
    @endforeach
</div>
