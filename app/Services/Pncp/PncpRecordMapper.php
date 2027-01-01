<?php

namespace App\Services\Pncp;

use Carbon\CarbonImmutable;

/**
 * Converte um registro da API do PNCP nos campos da nossa tabela. Dados externos e não confiáveis:
 * valida tipos e tamanhos, aceita só links http/https e descarta o que está fora do escopo (ADR-0023, D7).
 */
class PncpRecordMapper
{
    /** Códigos do PNCP para os textos do cadastro de órgão do EHDA (D = distrital e N = não se aplica ficam em branco). */
    public const SPHERES = ['F' => 'federal', 'E' => 'estadual', 'M' => 'municipal'];

    public const POWERS = ['E' => 'executivo', 'L' => 'legislativo', 'J' => 'judiciario'];

    private const TZ = 'America/Sao_Paulo';

    /**
     * Devolve os campos da licitação ou null se ela estiver fora do escopo ou for inválida.
     *
     * @return array<string, mixed>|null
     */
    public function notice(array $row, CarbonImmutable $now): ?array
    {
        $modality = $row['modalidadeId'] ?? null;
        $disputeMode = $row['modoDisputaId'] ?? null;
        $closeAt = $this->saoPauloToUtc($row['dataEncerramentoProposta'] ?? null);

        // Escopo (D7): modalidades 4 a 8; dispensa só com disputa.
        if (! in_array($modality, (array) config('pncp.modalidades'), true)) {
            return null;
        }

        if ($modality === 8 && $disputeMode !== config('pncp.dispensa_modo_disputa')) {
            return null;
        }

        // Só propostas ainda abertas.
        if ($closeAt === null || $closeAt->lessThanOrEqualTo($now)) {
            return null;
        }

        return $this->fields($row);
    }

    /**
     * Campos da licitação a partir de um registro (lista ou consulta de uma compra), sem filtrar por escopo nem prazo.
     * Null se faltar o que identifica a licitação. Usado na comparação com o PNCP (ADR-0025).
     *
     * @return array<string, mixed>|null
     */
    public function fields(array $row): ?array
    {
        $controlNumber = $this->text($row['numeroControlePNCP'] ?? null, 60);
        $cnpj = preg_replace('/\D/', '', (string) ($row['orgaoEntidade']['cnpj'] ?? ''));
        $modality = $row['modalidadeId'] ?? null;
        $disputeMode = $row['modoDisputaId'] ?? null;
        $year = $row['anoCompra'] ?? null;
        $sequence = $row['sequencialCompra'] ?? null;
        $object = $this->text($row['objetoCompra'] ?? null, 10000);
        $closeAt = $this->saoPauloToUtc($row['dataEncerramentoProposta'] ?? null);

        if ($controlNumber === null || strlen($cnpj) !== 14 || $object === null || $closeAt === null
            || ! is_int($modality) || ! is_int($year) || ! is_int($sequence)) {
            return null;
        }

        $situation = $this->text($row['situacaoCompraNome'] ?? null, 60);
        $isValid = ! $this->isInvalidSituation($situation);

        $unit = is_array($row['unidadeOrgao'] ?? null) ? $row['unidadeOrgao'] : [];
        $value = $row['valorTotalEstimado'] ?? null;

        return [
            'pncp_control_number' => $controlNumber,
            'org_cnpj' => $cnpj,
            'org_name' => $this->text($row['orgaoEntidade']['razaoSocial'] ?? null, 255) ?? 'Não informado',
            'org_sphere' => self::SPHERES[$row['orgaoEntidade']['esferaId'] ?? ''] ?? null,
            'org_power' => self::POWERS[$row['orgaoEntidade']['poderId'] ?? ''] ?? null,
            'unit_code' => $this->text($unit['codigoUnidade'] ?? null, 20),
            'unit_name' => $this->text($unit['nomeUnidade'] ?? null, 255),
            'uf' => $this->uf($unit['ufSigla'] ?? null),
            'municipality' => $this->text($unit['municipioNome'] ?? null, 120),
            'modality_code' => $modality,
            'modality_name' => $this->text($row['modalidadeNome'] ?? null, 120) ?? (string) $modality,
            'dispute_mode_code' => is_int($disputeMode) ? $disputeMode : null,
            'dispute_mode_name' => $this->text($row['modoDisputaNome'] ?? null, 120),
            'number' => $this->text($row['numeroCompra'] ?? null, 30),
            'year' => $year,
            'sequence' => $sequence,
            'object' => $object,
            'additional_information' => $this->text($row['informacaoComplementar'] ?? null, 10000),
            // Valor zero ou ausente vira "não informado" (nulo), nunca zero.
            'estimated_value' => is_numeric($value) && (float) $value > 0 ? round((float) $value, 2) : null,
            // A lista não traz indicador de sigilo: fica falso até confirmar com a API completa.
            'budget_secret' => false,
            'proposals_open_at' => $this->saoPauloToUtc($row['dataAberturaProposta'] ?? null),
            'proposals_close_at' => $closeAt,
            'situation' => $situation,
            'is_valid' => $isValid,
            'source_system' => $this->text($row['sistemaOrigem'] ?? null, 120),
            'source_url' => $this->httpUrl($row['linkSistemaOrigem'] ?? null),
            'pncp_url' => "https://pncp.gov.br/app/editais/{$cnpj}/{$year}/{$sequence}",
            'pncp_updated_at' => $this->saoPauloToUtc($row['dataAtualizacao'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function item(array $row): ?array
    {
        $number = $row['numeroItem'] ?? null;
        $description = $this->text($row['descricao'] ?? null, 2000);

        if (! is_int($number) || $number < 1 || $description === null) {
            return null;
        }

        return [
            'number' => $number,
            'description' => $description,
            'quantity' => is_numeric($row['quantidade'] ?? null) && (float) $row['quantidade'] > 0 ? round((float) $row['quantidade'], 3) : null,
            'unit' => $this->text($row['unidadeMedida'] ?? null, 60),
            'estimated_unit_price' => is_numeric($row['valorUnitarioEstimado'] ?? null) && (float) $row['valorUnitarioEstimado'] > 0
                ? round((float) $row['valorUnitarioEstimado'], 4) : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(array $row): ?array
    {
        $url = $this->httpUrl($row['url'] ?? $row['uri'] ?? null);

        if ($url === null) {
            return null;
        }

        return [
            'title' => $this->text($row['titulo'] ?? $row['tipoDocumentoDescricao'] ?? null, 255) ?? 'Documento',
            'kind' => $this->text($row['tipoDocumentoDescricao'] ?? null, 120),
            'url' => $url,
        ];
    }

    private function isInvalidSituation(?string $situation): bool
    {
        if ($situation === null) {
            return false;
        }

        $normalized = mb_strtolower($situation);

        foreach ((array) config('pncp.situacoes_invalidas') as $term) {
            if (str_contains($normalized, $term)) {
                return true;
            }
        }

        return false;
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '');

        if ($clean === '') {
            return null;
        }

        return mb_substr($clean, 0, $max);
    }

    private function uf(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Z]{2}$/', $value) ? $value : null;
    }

    private function httpUrl(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 2048) {
            return null;
        }

        $parts = parse_url($value);

        return in_array($parts['scheme'] ?? null, ['http', 'https'], true) && ! empty($parts['host']) ? $value : null;
    }

    /** A API envia data e hora sem fuso: são de Brasília, convertidas para UTC (ADR-0023). */
    private function saoPauloToUtc(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value)) {
            return null;
        }

        return CarbonImmutable::createFromFormat(strlen($value) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s', $value, self::TZ)->utc();
    }
}
