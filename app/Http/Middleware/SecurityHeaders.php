<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers de segurança (SPEC 7, OWASP A02). Sem CDN: tudo vem de 'self'.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;

        // Resposta de arquivo que já trouxe a própria CSP (sandbox na visualização) mantém a sua.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->contentSecurityPolicy($request));
        }
        $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('X-Content-Type-Options', 'nosniff');
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        // O PHP (expose_php=On, comum em hospedagem compartilhada) manda "X-Powered-By: PHP/x.y"
        // fora do objeto Response; tira também do buffer de headers do SAPI.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    protected function contentSecurityPolicy(?Request $request = null): string
    {
        $dev = $this->viteDevServer();
        // Origem de retorno de um pedido OAuth já validado contra o cadastro do cliente (A07).
        $returnOrigins = $request?->attributes->get('oauth_return_origins', []) ?? [];

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", $dev],
            'style-src' => ["'self'", $dev],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'"],
            'connect-src' => ["'self'", $dev, $dev ? str_replace('http', 'ws', $dev) : null],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => array_merge(["'self'"], $returnOrigins),
            'frame-ancestors' => ["'none'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $name) => $name.' '.implode(' ', array_filter($sources)))
            ->implode('; ');
    }

    /**
     * Em desenvolvimento local, libera o servidor do Vite (`npm run dev`) na CSP.
     */
    protected function viteDevServer(): ?string
    {
        if (! app()->environment('local')) {
            return null;
        }

        $hotFile = public_path('hot');

        if (! is_file($hotFile)) {
            return null;
        }

        $url = trim((string) file_get_contents($hotFile));

        return preg_match('#^https?://[^\s;\'"]+$#', $url) ? rtrim($url, '/') : null;
    }
}
