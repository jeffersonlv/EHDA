<?php

namespace App\Mcp\Tools;

use App\Models\CommitmentNote;
use App\Models\Company;
use App\Models\User;
use App\Services\PostSale\InvoiceService;
use App\Support\BrazilianNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Nota fiscal de uma nota de empenho: cria ou corrige (número, data de emissão e valor). Mesma regra da tela
 * (InvoiceService). Escrita em duas etapas.
 */
class SaveInvoiceTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'save_invoice';
    }

    public function description(): string
    {
        return 'Prévia da nota fiscal de uma nota de empenho (uuid da nota): cria ou corrige número, data de emissão e valor. '
            .'Data AAAA-MM-DD; valor com ponto decimal, ex.: "1500.00". Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'commitment_note' => ['type' => 'string', 'description' => 'uuid da nota de empenho.'],
                'number' => ['type' => 'string', 'maxLength' => 40],
                'issued_at' => ['type' => 'string', 'description' => 'Data de emissão, AAAA-MM-DD.'],
                'amount' => ['type' => 'string', 'description' => 'Valor, ex.: "1500.00".'],
            ],
            'required' => ['commitment_note', 'number', 'issued_at', 'amount'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.update', 'post_sale.create'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        if (is_string($args['amount'] ?? null)) {
            $args['amount'] = BrazilianNumber::parse($args['amount']);
        }

        $data = Validator::make($args, [
            'commitment_note' => ['required', 'uuid'],
            'number' => ['required', 'string', 'max:40'],
            'issued_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
        ])->validate();

        return [
            'commitment_note' => $this->note($data['commitment_note'])->uuid,
            'number' => trim($data['number']),
            'issued_at' => $data['issued_at'],
            'amount' => (string) $data['amount'],
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $note = $this->note($prepared['commitment_note']);
        $invoice = app(InvoiceService::class)->save($note, [
            'number' => $prepared['number'],
            'issued_at' => $prepared['issued_at'],
            'amount' => $prepared['amount'],
        ], $user);

        return ['data' => ['uuid' => $invoice->uuid, 'number' => $invoice->number], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Nota de empenho da empresa do token; outra retorna "não encontrada". */
    private function note(string $uuid): CommitmentNote
    {
        return CommitmentNote::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['commitment_note' => 'Nota de empenho não encontrada.']);
    }
}
