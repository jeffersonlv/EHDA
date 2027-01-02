<?php

namespace App\Http\Requests\Kanban;

use App\Enums\KanbanCardColor;
use App\Enums\KanbanPriority;
use App\Models\KanbanColumn;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Supplier;
use App\Models\Tender;
use App\Services\Kanban\BoardService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edição do cartão. Coluna e responsáveis chegam por UUID e só valem os do próprio quadro.
 */
class CardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(BoardService $boards): array
    {
        $board = $this->route('board');
        // Quem já é responsável continua válido, mesmo desativado ou fora do quadro.
        $allowed = $boards->participants($board)->merge($this->route('card')->assignees)->pluck('uuid')->all();

        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'priority' => ['required', Rule::enum(KanbanPriority::class)],
            'color' => ['nullable', Rule::enum(KanbanCardColor::class)],
            'tender' => ['nullable', 'uuid', Rule::exists('tenders', 'uuid')->where('company_id', $board->company_id)],
            'public_body' => ['nullable', 'uuid', Rule::exists('public_bodies', 'uuid')->where('company_id', $board->company_id)->whereNull('deleted_at')],
            'product' => ['nullable', 'uuid', Rule::exists('products', 'uuid')->where('company_id', $board->company_id)->whereNull('deleted_at')],
            'supplier' => ['nullable', 'uuid', Rule::exists('suppliers', 'uuid')->where('company_id', $board->company_id)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'column' => ['required', 'uuid', Rule::exists('kanban_columns', 'uuid')->where('kanban_board_id', $board->getKey())],
            'assignees' => ['array', 'max:50'],
            'assignees.*' => ['uuid', Rule::in($allowed)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function cardData(): array
    {
        return $this->safe()->only(['title', 'description', 'priority', 'color', 'due_date']);
    }

    /**
     * Edital ligado ao cartão, resolvido pelo UUID dentro da empresa do quadro.
     */
    public function tenderId(): ?int
    {
        return $this->linkId('tender', Tender::class);
    }

    /**
     * Ids dos vínculos do cartão (edital, órgão, produto e fornecedor), resolvidos dentro da empresa.
     *
     * @return array<string, int|null>
     */
    public function links(): array
    {
        return [
            'tender_id' => $this->tenderId(),
            'public_body_id' => $this->linkId('public_body', PublicBody::class),
            'product_id' => $this->linkId('product', Product::class),
            'supplier_id' => $this->linkId('supplier', Supplier::class),
        ];
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function linkId(string $field, string $model): ?int
    {
        $uuid = $this->validated($field);

        return $uuid === null ? null : $model::query()->where('uuid', $uuid)->value('id');
    }

    public function column(): KanbanColumn
    {
        return $this->route('board')->columns()->where('uuid', $this->validated('column'))->firstOrFail();
    }
}
