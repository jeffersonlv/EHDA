<?php

use App\Http\Controllers\ProductController;
use App\Http\Controllers\SegmentController;
use App\Models\Product;
use App\Models\Segment;
use Illuminate\Support\Facades\Route;

/*
| Produtos/serviços e segmentos (M1, módulo de permissão "products").
*/

Route::middleware(['auth', 'company'])->group(function () {
    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [ProductController::class, 'index'])->can('viewAny', Product::class)->name('index');
        Route::get('/export', [ProductController::class, 'export'])->can('export', Product::class)->middleware(['throttle:exports', 'plan.exports'])->name('export');
        Route::get('/create', [ProductController::class, 'create'])->can('create', Product::class)->name('create');
        Route::post('/', [ProductController::class, 'store'])->can('create', Product::class)->middleware('throttle:60,1')->name('store');
        Route::get('/{product}/edit', [ProductController::class, 'edit'])->can('view', 'product')->name('edit');
        Route::put('/{product}', [ProductController::class, 'update'])->can('update', 'product')->name('update');
        Route::delete('/{product}', [ProductController::class, 'destroy'])->can('delete', 'product')->name('destroy');
        Route::post('/{product}/restore', [ProductController::class, 'restore'])->withTrashed()->can('delete', 'product')->name('restore');
    });

    Route::prefix('segments')->name('segments.')->group(function () {
        Route::get('/create', [SegmentController::class, 'create'])->can('create', Segment::class)->name('create');
        Route::post('/', [SegmentController::class, 'store'])->can('create', Segment::class)->middleware('throttle:60,1')->name('store');
        Route::get('/{segment}/edit', [SegmentController::class, 'edit'])->can('view', 'segment')->name('edit');
        Route::put('/{segment}', [SegmentController::class, 'update'])->can('update', 'segment')->name('update');
        Route::delete('/{segment}', [SegmentController::class, 'destroy'])->can('delete', 'segment')->name('destroy');
    });
});
