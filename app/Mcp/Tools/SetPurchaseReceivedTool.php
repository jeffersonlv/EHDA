<?php

namespace App\Mcp\Tools;

use App\Models\Company;
use App\Models\Purchase;
use App\Models\User;
use App\Services\PostSale\PurchaseService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * "Marcar como recebida" ou desfazer, por MCP. Mesma regra da tela (PurchaseService). Escrita em duas etapas.
 */
class SetPurchaseReceivedTool extends BaseTool implements McpWriteTool
{
    public function name(): string
    {
        return 'set_purchase_received';
    }

    public function description(): string
    {
        return 'Prévia de marcar (received=true) ou desfazer (received=false) o recebimento de uma compra, pelo uuid da compra. '
            .'Não grava: mostre a prévia e, se confirmado, chame confirm_action.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'purchase' => ['type' => 'string', 'description' => 'uuid da compra.'],
                'received' => ['type' => 'boolean'],
            ],
            'required' => ['purchase', 'received'],
            'additionalProperties' => false,
        ];
    }

    public function permissions(): array
    {
        return ['post_sale.update', 'tenders.view'];
    }

    public function prepare(array $args, User $user, Company $company): array
    {
        $uuid = Validator::make($args, ['purchase' => ['required', 'uuid'], 'received' => ['required', 'boolean']])->validate()['purchase'];

        return ['purchase' => $this->purchase($uuid)->uuid, 'received' => (bool) $args['received']];
    }

    public function execute(array $prepared, User $user, Company $company): array
    {
        $purchase = $this->purchase($prepared['purchase']);
        $service = app(PurchaseService::class);

        $prepared['received']
            ? $service->markReceived($purchase, $user)
            : $service->unmarkReceived($purchase);

        return ['data' => ['uuid' => $purchase->uuid, 'received' => $prepared['received']], 'rows' => 1];
    }

    public function run(array $args, User $user, Company $company): array
    {
        throw new \LogicException('Ferramenta de escrita: use prepare() e confirm_action.');
    }

    /** Compra da empresa do token; outra retorna "não encontrada". */
    private function purchase(string $uuid): Purchase
    {
        return Purchase::query()->where('uuid', $uuid)->first()
            ?? throw ValidationException::withMessages(['purchase' => 'Compra não encontrada.']);
    }
}
