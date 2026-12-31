<?php

namespace App\Http\Controllers;

use App\Models\PublicBody;
use App\Models\Supplier;
use App\Models\Tender;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Busca global (topbar): procura editais, órgãos e fornecedores da empresa do usuário.
 * O escopo por empresa vem do BelongsToCompany dos models; a permissão de cada módulo
 * vem da policy (viewAny). Módulo sem permissão não aparece no resultado.
 */
class GlobalSearchController extends Controller
{
    private const LIMIT = 10;

    public function __invoke(Request $request)
    {
        $term = trim((string) $request->query('q', ''));
        $user = $request->user();
        $groups = [];

        if (mb_strlen($term) >= 2) {
            if (Gate::forUser($user)->allows('viewAny', Tender::class)) {
                $groups['tenders'] = Search::apply(Tender::query(), ['number', 'uasg', 'object'], $term)
                    ->latest('id')->limit(self::LIMIT)->get()
                    ->map(fn (Tender $tender) => ['label' => $tender->number, 'detail' => $tender->object, 'url' => route('tenders.show', $tender)])
                    ->all();
            }

            if (Gate::forUser($user)->allows('viewAny', PublicBody::class)) {
                $groups['public_bodies'] = Search::apply(PublicBody::query(), ['name'], $term)
                    ->orderBy('name')->limit(self::LIMIT)->get()
                    ->map(fn (PublicBody $body) => ['label' => $body->name, 'detail' => null, 'url' => route('public-bodies.index')])
                    ->all();
            }

            if (Gate::forUser($user)->allows('viewAny', Supplier::class)) {
                $groups['suppliers'] = Search::apply(Supplier::query(), ['name', 'legal_name'], $term)
                    ->orderBy('name')->limit(self::LIMIT)->get()
                    ->map(fn (Supplier $supplier) => ['label' => $supplier->name, 'detail' => $supplier->legal_name, 'url' => route('suppliers.show', $supplier)])
                    ->all();
            }
        }

        return view('search.index', [
            'term' => $term,
            'groups' => array_filter($groups, fn (array $items) => $items !== []),
            'tooShort' => $term !== '' && mb_strlen($term) < 2,
        ]);
    }
}
