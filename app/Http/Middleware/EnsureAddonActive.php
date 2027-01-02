<?php

namespace App\Http\Middleware;

use App\Services\Addons\ModuleActivation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rotas de um módulo adicional ("addon:chave" de config/addons.php): sem ativação para a empresa, 404.
 */
class EnsureAddonActive
{
    public function __construct(private readonly ModuleActivation $addons) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless($this->addons->isActive($request->user()?->company, $module), 404);

        return $next($request);
    }
}
