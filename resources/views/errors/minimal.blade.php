{{--
    Páginas de erro genéricas (OWASP A02/A10): só código + mensagem curta, sem detalhes técnicos.
    Substitui o errors::minimal do Laravel, que usa <style> inline (bloqueado pela CSP "style-src 'self'").
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('code') · {{ __('app.name') }}</title>
    @vite(['resources/css/fonts.css', 'resources/css/app.css'])
</head>
<body class="min-h-screen bg-canvas text-ink antialiased">
    <main class="mx-auto flex min-h-screen max-w-xl flex-col items-center justify-center gap-4 px-4 text-center sm:px-6">
        <x-logo />
        <p class="font-display text-6xl font-bold text-brand-700">@yield('code')</p>
        <h1 class="text-xl font-semibold">@yield('message')</h1>
        <a class="link inline-flex min-h-touch items-center" href="{{ url('/') }}">{{ __('app.errors.home') }}</a>
    </main>
</body>
</html>
