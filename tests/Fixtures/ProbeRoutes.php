<?php

namespace Tests\Fixtures;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Models\Probe;
use Tests\Fixtures\Policies\ProbePolicy;

/**
 * Tabela, policy e rotas de teste do Probe, no mesmo formato das rotas reais:
 * auth + company + scopeBindings + authorize() em cada ação.
 */
final class ProbeRoutes
{
    public static function register(): void
    {
        Schema::create('probes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained('companies');
            $table->string('name');
            $table->timestamps();
        });

        Gate::policy(Probe::class, ProbePolicy::class);

        Route::middleware(['web', 'auth', 'company'])->scopeBindings()->prefix('_test/probes')->group(function () {
            Route::get('/', function () {
                Gate::authorize('viewAny', Probe::class);

                return response()->json(Probe::query()->orderBy('name')->pluck('name'));
            });

            Route::post('/', function (Request $request) {
                Gate::authorize('create', Probe::class);

                $probe = Probe::query()->create($request->only('name'));

                return response()->json(['uuid' => $probe->uuid, 'company_id' => $probe->company_id], 201);
            });

            Route::get('/{probe}', function (Probe $probe) {
                Gate::authorize('view', $probe);

                return response()->json(['name' => $probe->name]);
            });

            Route::put('/{probe}', function (Request $request, Probe $probe) {
                Gate::authorize('update', $probe);
                $probe->update(['name' => (string) $request->input('name')]);

                return response()->json(['name' => $probe->name]);
            });

            Route::delete('/{probe}', function (Probe $probe) {
                Gate::authorize('delete', $probe);
                $probe->delete();

                return response()->noContent();
            });
        });

        app('router')->getRoutes()->refreshNameLookups();
    }
}
