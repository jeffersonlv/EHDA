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
     */
    public function delete(Model&GuardsDeletion $model, ?callable $afterDelete = null): void
    {
        $blockers = DB::transaction(function () use ($model, $afterDelete) {
            $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->first();

            $blockers = $model->deletionBlockers();

            if ($blockers === []) {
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
