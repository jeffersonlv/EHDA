<?php

namespace App\Services\Pncp;

use Illuminate\Http\Client\ConnectionException as HttpConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da API pública do PNCP (ADR-0014, exceção controlada). Só acessa https://pncp.gov.br,
 * com verificação TLS, sem seguir redirecionamento. Não guarda segredo nem envia dados da empresa.
 */
class PncpClient
{
    public function get(string $path, array $query = []): array
    {
        $base = (string) config('pncp.base_url');
        $url = rtrim($base, '/').'/'.ltrim($path, '/');

        if (! str_starts_with($url, 'https://pncp.gov.br/')) {
            throw new PncpException(PncpException::CLIENT, 'Endereço fora do PNCP recusado.');
        }

        try {
            $response = Http::withOptions(['allow_redirects' => false, 'verify' => true])
                ->timeout((int) config('pncp.http.timeout_seconds', 20))
                ->connectTimeout((int) config('pncp.http.connect_timeout_seconds', 10))
                ->acceptJson()
                ->get($url, $query);
        } catch (HttpConnectionException) {
            throw new PncpException(PncpException::TIMEOUT, 'Sem resposta do PNCP no prazo.');
        }

        if ($response->status() === 204) {
            return [];
        }

        if ($response->status() === 429) {
            throw new PncpException(PncpException::RATE_LIMITED, 'PNCP respondeu 429.');
        }

        if ($response->serverError()) {
            throw new PncpException(PncpException::SERVER, 'PNCP respondeu '.$response->status().'.');
        }

        if (! $response->successful()) {
            throw new PncpException(PncpException::CLIENT, 'PNCP respondeu '.$response->status().'.');
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new PncpException(PncpException::INVALID, 'Resposta do PNCP não é JSON válido.');
        }

        return $body;
    }
}
