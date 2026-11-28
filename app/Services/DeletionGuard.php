<?php

namespace App\Services;

use App\Exceptions\DeletionBlockedException;
use App\Models\Contracts\GuardsDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Exclusão segura (plano M1, 2.9): em transação, trava a linha, consulta os bloqueios
 * do model e só então apaga. Bloqueada → audita "{tabela}.delete_blocked" e lança
 * DeletionBlockedException (o controller não decide nada).
 */
class DeletionGuard
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  (callable(Model): void)|null  $afterDelete  roda dentro da transação, depois do delete
     * @param  (callable(Model): void)|null  $beforeDelete  roda dentro da transação, já liberado (depois da checagem) e antes do delete:
     *                                                      apagar filhos pelo Eloquent para auditar (M1, S-04) ou filhos com
     *                                                      FK restrict (M2, documentos específicos do edital)
     */
    public function delete(Model&GuardsDeletion $model, ?callable $afterDelete = null, ?callable $beforeDelete = null): void
    {
        $blockers = DB::transaction(function () use ($model, $afterDelete, $beforeDelete) {
            $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->first();

            $blockers = $model->deletionBlockers();

            if ($blockers === []) {
                if ($beforeDelete !== null) {
                    $beforeDelete($model);
                }

                $model->delete();

                if ($afterDelete !== null) {
                    $afterDelete($model);
                }
            }

            return $blockers;
        });

        if ($blockers !== []) {
            $this->audit->log($model->getTable().'.delete_blocked', $model, ['reasons' => $blockers]);

            throw new DeletionBlockedException($blockers);
        }
    }
}
