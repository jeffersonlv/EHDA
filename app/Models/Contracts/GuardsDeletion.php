<?php

namespace App\Models\Contracts;

/**
 * Exclusão segura (plano M1, 2.9): o registro informa por que não pode ser apagado.
 * Cada módulo futuro acrescenta o seu motivo (editais, orçamentos, simulações, compras).
 */
interface GuardsDeletion
{
    /**
     * Mensagens traduzidas; lista vazia = pode excluir.
     *
     * @return list<string>
     */
    public function deletionBlockers(): array;
}
