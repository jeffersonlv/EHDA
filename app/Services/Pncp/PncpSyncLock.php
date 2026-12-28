<?php

namespace App\Services\Pncp;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Trava de execução única do coletor. Expira sozinha se o processo morrer (ADR-0023).
 */
class PncpSyncLock
{
    private const NAME = 'sync';

    private ?string $token = null;

    public function acquire(): bool
    {
        $connection = DB::connection('pncp');
        $now = now();
        $token = Str::random(32);

        $acquired = $connection->transaction(function () use ($connection, $now, $token) {
            $row = $connection->table('pncp_sync_locks')->where('name', self::NAME)->lockForUpdate()->first();

            if ($row !== null && Carbon::parse($row->expires_at)->greaterThan($now)) {
                return false;
            }

            $values = [
                'token' => $token,
                'expires_at' => $now->copy()->addSeconds((int) config('pncp.lock_seconds', 120)),
                'updated_at' => $now,
            ];

            if ($row === null) {
                $connection->table('pncp_sync_locks')->insert(['name' => self::NAME, 'created_at' => $now] + $values);
            } else {
                $connection->table('pncp_sync_locks')->where('name', self::NAME)->update($values);
            }

            return true;
        });

        if ($acquired) {
            $this->token = $token;
        }

        return $acquired;
    }

    public function release(): void
    {
        if ($this->token === null) {
            return;
        }

        DB::connection('pncp')->table('pncp_sync_locks')
            ->where('name', self::NAME)
            ->where('token', $this->token)
            ->delete();

        $this->token = null;
    }
}
