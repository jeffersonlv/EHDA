<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;

/**
 * Aviso marcado como lido por um usuário (só afeta esse usuário). O escopo por empresa vem de BelongsToCompany.
 */
class NotificationRead extends Model
{
    use BelongsToCompany, HasPublicUuid;

    protected $fillable = ['company_id', 'user_id', 'alert_key', 'read_at'];

    public $timestamps = false;

    protected $casts = ['read_at' => 'datetime'];
}
