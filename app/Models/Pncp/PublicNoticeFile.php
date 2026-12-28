<?php

namespace App\Models\Pncp;

use Illuminate\Database\Eloquent\Model;

/** Link de arquivo de uma licitação do PNCP. Só o link; o conteúdo nunca é copiado (ADR-0023). */
class PublicNoticeFile extends Model
{
    protected $connection = 'pncp';

    protected $table = 'public_notice_files';

    protected $guarded = [];
}
