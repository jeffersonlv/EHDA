<?php

namespace App\Http\Controllers\Kanban;

use App\Http\Controllers\Controller;
use App\Models\KanbanBoard;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Histórico de um quadro do Kanban (ADR-0030), do mais recente para o mais antigo.
 */
class ActivityController extends Controller
{
    public function __invoke(Request $request, KanbanBoard $board): View
    {
        return view('kanban.activity', [
            'board' => $board,
            'activities' => $board->activities()->with('user:id,name')->latest('id')->paginate(30),
            'timezone' => $request->user()->company->timezone(),
        ]);
    }
}
