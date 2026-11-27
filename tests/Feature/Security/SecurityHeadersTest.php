<?php

it('sends the security headers', function (string $uri, bool $authenticated) {
    if ($authenticated) {
        $this->actingAs(memberFor());
    }

    $response = $this->get($uri);

    $response->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeaderMissing('X-Powered-By');

    $csp = $response->headers->get('Content-Security-Policy');
    $permissions = $response->headers->get('Permissions-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->and($csp)->toContain("script-src 'self'")
        ->and($csp)->toContain("style-src 'self'")
        ->and($csp)->toContain("frame-ancestors 'none'")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->toContain("form-action 'self'")
        ->and($csp)->not->toContain('unsafe-inline')
        ->and($csp)->not->toContain('unsafe-eval')
        ->and($csp)->not->toContain('blob:')
        ->and($permissions)->toContain('camera=()')
        ->and($permissions)->toContain('geolocation=()')
        ->and($permissions)->toContain('microphone=()');
})->with([
    'login page' => ['/login', false],
    'dashboard' => ['/dashboard', true],
    'not found page' => ['/esta-pagina-nao-existe', false],
]);
