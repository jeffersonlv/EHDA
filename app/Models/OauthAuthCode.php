<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Código de autorização OAuth do MCP (A07): uso único, 60 segundos, com PKCE. */
class OauthAuthCode extends Model
{
    protected $fillable = ['code_hash', 'oauth_client_id', 'user_id', 'company_id', 'redirect_uri', 'code_challenge', 'resource', 'ability', 'expires_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
