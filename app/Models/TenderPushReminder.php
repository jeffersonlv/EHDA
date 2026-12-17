<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aviso de sessão já enviado a um usuário sobre um edital (ADR-0021). Um por par edital × usuário.
 */
class TenderPushReminder extends Model
{
    use BelongsToCompany, HasPublicUuid;

    public $timestamps = false;

    protected $fillable = ['tender_id', 'user_id', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime'];
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
