<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <link href="{{ asset('vendor/bladewind/css/animate.min.css') }}" rel="stylesheet">
        <link href="{{ asset('vendor/bladewind/css/bladewind-ui.min.css') }}" rel="stylesheet">
        <script src="{{ asset('vendor/bladewind/js/helpers.js') }}"></script>
        <title>{{ app(\App\Settings\GeneralSettings::class)->event_name . " | " . config("app.name") }}</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body class="dark:bg-dark-900 dark:text-slate-100 text-black bg-slate-100">
        <x-bladewind::theme-switcher  />
        {{ $slot }}
    </body>
</html>
