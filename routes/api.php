<?php

use App\Http\Controllers\Mcp\McpController;
use App\Http\Controllers\Oauth\OauthMetadataController;
use App\Http\Controllers\Oauth\OauthRegisterController;
use App\Http\Controllers\Oauth\OauthTokenController;
use App\Http\Middleware\AuthenticateMcpToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Servidor MCP (A04c). Sem sessão nem CSRF: a credencial é o token pessoal no cabeçalho Authorization.
|--------------------------------------------------------------------------
*/

Route::post('/mcp', McpController::class)->middleware(AuthenticateMcpToken::class)->name('mcp');

/*
|--------------------------------------------------------------------------
| OAuth do MCP (A07): descoberta (RFC 9728 e 8414) e registro dinâmico (RFC 7591).
|--------------------------------------------------------------------------
*/

Route::get('/.well-known/oauth-protected-resource', [OauthMetadataController::class, 'protectedResource'])->name('oauth.protected-resource');
Route::get('/.well-known/oauth-protected-resource/mcp', [OauthMetadataController::class, 'protectedResource']);
Route::get('/.well-known/oauth-authorization-server', [OauthMetadataController::class, 'authorizationServer'])->name('oauth.authorization-server');
Route::post('/oauth/register', OauthRegisterController::class)->name('oauth.register');
Route::post('/oauth/token', OauthTokenController::class)->name('oauth.token');
