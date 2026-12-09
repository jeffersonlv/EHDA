<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use App\Services\Quotes\QuoteAnswerService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AnswerQuoteTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'answer_quote';
    }

    public function description(): string
    {
        return 'Prévia da resposta a um pedido de orçamento ainda sem resposta (pelo uuid). Valores com ponto decimal, ex.: "11.80". A data da resposta é hoje. Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'quote' => ['type' => 'string', 'description' => 'uuid do pedido, como vem em list_pending_quotes.'],
                'price' => ['type' => 'string', 'description' => 'Preço unitário, ex.: "11.80".'],
                'lead_time_days' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 3650],
                'freight' => ['type' => 'string', 'description' => 'Frete total, opcional.'],
                'tax_pct' => ['type' => 'string', 'description' => 'Tributo em percentual, opcional, ex.: "6.00".'],
                'valid_until' => ['type' => 'string', 'description' => 'Validade da proposta, AAAA-MM-DD, opcional.'],
            ],
            'required' => ['quote', 'price', 'lead_time_days'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['quotes.update'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $data = Validator::make($args, [
            'quote' => ['required', 'string', 'uuid'],
            'price' => ['required', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'lead_time_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'freight' => ['nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'tax_pct' => ['nullable', 'string', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            'valid_until' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
        ])->validate();

        $quote = $this->quote($data['quote']);

        if ($quote->isAnswered()) {
            throw ValidationException::withMessages(['quote' => 'Este pedido já tem resposta. A troca de resposta é feita na tela do EHDA.']);
        }

        if ((float) $data['price'] <= 0) {
            throw ValidationException::withMessages(['price' => 'O preço precisa ser maior que zero.']);
        }

        return [
            'quote' => $quote->uuid,
            'price' => $data['price'],
            'lead_time_days' => (int) $data['lead_time_days'],
            'freight' => $data['freight'] ?? null,
            'tax_pct' => $data['tax_pct'] ?? null,
            'answered_at' => $company->today()->toDateString(),
            'valid_until' => $data['valid_until'] ?? null,
        ];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $quote = $this->quote($prepared['quote']);

        app(QuoteAnswerService::class)->answer($quote, [
            'price' => $prepared['price'],
            'lead_time_days' => $prepared['lead_time_days'],
            'freight' => $prepared['freight'],
            'tax_pct' => $prepared['tax_pct'],
            'answered_at' => $prepared['answered_at'],
            'valid_until' => $prepared['valid_until'],
        ], null, false, $user);

        return ['data' => ['uuid' => $quote->uuid, 'price' => $prepared['price']], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    private function quote(string $uuid): Quote
    {
        return Quote::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['quote' => 'Pedido de orçamento não encontrado.']);
    }
}
