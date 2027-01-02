@props(['title' => null, 'bodyClass' => ''])
<!DOCTYPE html>
<html lang="pt-BR" data-picker-empty="{{ __('app.picker.empty') }}" data-picker-more="{{ __('app.picker.more') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="busy-label" content="{{ __('app.ux.busy') }}">
    <meta name="inline-error" content="{{ __('app.ux.inline_error') }}">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/favicon-32.png') }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="theme-color" content="{{ \App\Support\DesignTokens::color('ink') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ __('app.name') }}">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ __('app.name') }}</title>
    <script src="{{ asset('js/theme-init.js') }}"></script>
    @vite(['resources/css/fonts.css', 'resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen overflow-x-hidden bg-canvas text-ink antialiased {{ $bodyClass }}" data-input-formatting="{{ \App\Support\Money::inputFormattingEnabled() ? '1' : '0' }}">
    <x-support-banner />
    {{ $slot }}
</body>
</html>
