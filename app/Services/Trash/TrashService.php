<?php

namespace App\Services\Trash;

use App\Models\Document;
use App\Models\Product;
use App\Models\PublicBody;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\SupplierCatalogItem;
use App\Models\SupplierContact;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentStorage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Desfazer exclusão (P2 da UX, docs/modulos/UX-padroes-de-estado.md).
 *
 * - Apagar é soft delete: o registro some das telas e pode ser restaurado por UNDO_SECONDS.
 * - Restaurar só vale dentro do prazo e só para quem pode apagar (policy "delete").
 * - Um cadastro novo ou editado com o mesmo valor único (nome, CNPJ, UASG) apaga de vez a
 *   versão na lixeira (purgeTwins), porque o índice único do banco não distingue lixeira de ativo.
 * - O comando ehda:purge-trash apaga de vez o que passou do prazo, inclusive arquivos.
 */
class TrashService
{
    public const UNDO_SECONDS = 60;

    /** @var list<class-string<Model>> */
    private const MODELS = [Product::class, Supplier::class, PublicBody::class, Document::class, Quote::class];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly DocumentStorage $storage,
    ) {}

    /**
     * Restaura um registro na lixeira. Devolve a chave de tradução do erro, ou null se restaurou.
     */
    public function restore(Model $model): ?string
    {
        if (! $model->trashed()) {
            return 'app.trash.not_trashed';
        }

        if ($model->deleted_at->lt(CarbonImmutable::now()->subSeconds(self::UNDO_SECONDS))) {
            return 'app.trash.expired';
        }

        $model->restore();
        $this->audit->log($model->getTable().'.restored', $model);

        return null;
    }

    /**
     * Antes de gravar, apaga de vez a versão na lixeira que tem o mesmo valor único (da empresa do usuário).
     *
     * @param  class-string<Model>  $class
     */
    public function purgeTwins(string $class, string $column, mixed $value, mixed $exceptKey = null): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $query = $class::query()->onlyTrashed()->where($column, $value);

        if ($exceptKey !== null) {
            $query->whereKeyNot($exceptKey);
        }

        $query->get()->each(fn (Model $twin) => $this->purge($twin));
    }

    /**
     * Apaga de vez um registro da lixeira, com o que depende dele (contatos, vínculos, arquivos).
     */
    public function purge(Model $model): void
    {
        DB::transaction(function () use ($model) {
            if ($model instanceof Product) {
                $model->suppliers()->detach();
                $this->clearTrashedQuotes('product_id', $model->getKey());
            } elseif ($model instanceof Supplier) {
                $model->products()->detach();
                $this->clearTrashedQuotes('supplier_id', $model->getKey());
                // Catálogo: os arquivos saem do disco; as linhas vão junto com o fornecedor (FK cascade).
                SupplierCatalogItem::withoutGlobalScopes()->where('supplier_id', $model->getKey())->whereNotNull('path')->pluck('path')
                    ->each(fn (string $path) => $this->storage->discard($path));
                $contactIds = SupplierContact::withoutGlobalScopes()->where('supplier_id', $model->getKey())->pluck('id');
                $this->clearTrashedQuotes('contact_id', $contactIds->all());
                SupplierContact::withoutGlobalScopes()->where('supplier_id', $model->getKey())->get()->each->delete();
            } elseif ($model instanceof Document) {
                $this->storage->discard($model->path);
            } elseif ($model instanceof Quote) {
                $this->storage->discard($model->datasheet_path);
            }

            $model->forceDelete();
        });
    }

    /**
     * Quotes na lixeira seguram chaves restritas (produto, fornecedor, contato, item do edital).
     * Antes de apagar o pai de vez, apaga essas cotações também. Só a lixeira é tocada.
     *
     * @param  int|list<int>  $ids
     */
    public function clearTrashedQuotes(string $column, int|array $ids): void
    {
        Quote::withoutGlobalScopes()
            ->onlyTrashed()
            ->whereIn($column, (array) $ids)
            ->get()
            ->each(fn (Quote $quote) => $this->purge($quote));
    }

    /**
     * Comando ehda:purge-trash: apaga de vez tudo que passou do prazo, em todas as empresas.
     */
    public function purgeExpired(): int
    {
        $limit = CarbonImmutable::now()->subSeconds(self::UNDO_SECONDS);
        $purged = 0;

        foreach (self::MODELS as $class) {
            $class::withoutGlobalScopes()
                ->onlyTrashed()
                ->where('deleted_at', '<', $limit)
                ->get()
                ->each(function (Model $model) use (&$purged) {
                    $this->purge($model);
                    $purged++;
                });
        }

        return $purged;
    }
}
