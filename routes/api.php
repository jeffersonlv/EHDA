<?php

use App\Http\Controllers\Mcp\McpController;
use App\Http\Middleware\AuthenticateMcpToken;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Servidor MCP (A04c). Sem sessão nem CSRF: a credencial é o token pessoal no cabeçalho Authorization.
|--------------------------------------------------------------------------
*/

Route::post('/mcp', McpController::class)->middleware(AuthenticateMcpToken::class)->name('mcp');
