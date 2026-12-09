<?php

namespace App\Console\Commands;

use App\Services\Trash\TrashService;
use Illuminate\Console\Command;

class PurgeTrash extends Command
{
    protected $signature = 'ehda:purge-trash';

    protected $description = 'Apaga de vez os cadastros apagados há mais de 60 s (desfazer expirado).';

    public function handle(TrashService $trash): int
    {
        $this->info('Apagados de vez: '.$trash->purgeExpired());

        return self::SUCCESS;
    }
}
