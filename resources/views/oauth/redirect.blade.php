<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta http-equiv="refresh" content="0;url={{ $url }}">
    <title>{{ __('oauth.redirect.title') }}</title>
</head>
<body>
    <main>
        <p>{{ __('oauth.redirect.message') }}</p>
        <p><a href="{{ $url }}">{{ __('oauth.redirect.continue') }}</a></p>
    </main>
</body>
</html>
