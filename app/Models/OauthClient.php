<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cliente de IA registrado por DCR (A07). Global, sem empresa: a empresa vem do consentimento. */
class OauthClient extends Model
{
    protected $fillable = ['client_id', 'name', 'redirect_uris', 'created_ip'];

    protected function casts(): array
    {
        return [
            'redirect_uris' => 'array',
            'last_used_at' => 'datetime',
        ];
    }
}
