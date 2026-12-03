<?php

namespace App\Http\Controllers;

use App\Http\Requests\Products\SegmentRequest;
use App\Models\Segment;
use App\Services\DeletionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Segmentos (módulo de permissão "products"). A lista fica na tela de produtos.
 */
class SegmentController extends Controller
{
    public function create(): View
    {
        $this->authorize('create', Segment::class);

        return view('segments.form', ['segment' => new Segment, 'canSave' => true]);
    }

    public function store(SegmentRequest $request): RedirectResponse|JsonResponse
    {
        $this->authorize('create', Segment::class);

        $segment = $this->createOrFail(fn () => Segment::query()->create($request->validated()));

        // A01: cadastro rápido dentro do modal de produto do edital.
        if ($request->expectsJson()) {
            return response()->json(['uuid' => $segment->uuid, 'name' => $segment->name], 201);
        }

        return redirect()->route('products.index', ['segment' => $segment->uuid])->with('status', __('products.segments.flash.created'));
    }

    public function edit(Segment $segment): View
    {
        $this->authorize('view', $segment);

        return view('segments.form', [
            'segment' => $segment,
            'canSave' => request()->user()->can('update', $segment),
        ]);
    }

    public function update(SegmentRequest $request, Segment $segment): RedirectResponse
    {
        $this->authorize('update', $segment);

        $segment->update($request->validated());

        return redirect()->route('products.index', ['segment' => $segment->uuid])->with('status', __('products.segments.flash.updated'));
    }

    public function destroy(Segment $segment, DeletionGuard $guard): RedirectResponse
    {
        $this->authorize('delete', $segment);

        $guard->delete($segment);

        return redirect()->route('products.index')->with('status', __('products.segments.flash.deleted'));
    }
}
