<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ app(\App\Settings\GeneralSettings::class)->event_name . " | " . config("app.name") }}</title>
    <link rel="icon" type="image/png" href="/favicon.png" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
    <link rel="shortcut icon" href="/favicon.ico" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen font-sans antialiased bg-base-200 flex flex-col">
    <x-nav sticky>
        <x-slot:brand>
            <a href="/" class="text-2xl font-bold">
                {{ app(\App\Settings\GeneralSettings::class)->event_name }}
            </a>
        </x-slot:brand>
        <x-slot:actions>
            @if(session()->has('code'))
                <form method="POST" action="{{ route('logout') }}" class="me-3">
                    @csrf
                    <x-button icon="o-arrow-left-start-on-rectangle" class="btn-circle btn-ghost" type="submit" />
                </form>
            @endif
            <label for="main-drawer" class="me-3">
                <x-theme-toggle />
            </label>
        </x-slot:actions>
    </x-nav>

    <x-main>
        <x-slot:content class="min-h-[calc(100vh-140px)] w-full md:w-[50vw] l:w-[40vw] xl:w-[30vw]">
            {{ $slot }}
        </x-slot:content>
    </x-main>

    <x-toast />

    <footer class="py-4 text-center mt-auto text-sm">
        <p>{{ \App\Support\Translations::get('layout.powered_by', ['app' => 'ActivityFlow']) }}</p>
        <a class="underline" href="/privacy">{{ \App\Support\Translations::get('layout.privacy_link') }}</a>
    </footer>
</body>
</html>
