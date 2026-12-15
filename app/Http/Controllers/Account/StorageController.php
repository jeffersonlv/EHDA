<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Documents\StorageUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Armazenamento da PRÓPRIA empresa, na área "Minha conta". Qualquer usuário da empresa vê o uso;
 * só o Admin da empresa pede mais cota, e só quando a cota está em 100%. A empresa vem da sessão, nunca da requisição.
 */
class StorageController extends Controller
{
    public function show(Request $request, StorageUsage $usage): View
    {
        $user = $request->user();
        $summary = $usage->summary($user->company);

        return view('account.storage', [
            'summary' => $summary,
            'canRequest' => $user->canManageCompany(),
            'usedMb' => self::toMb($summary['used']),
            'quotaMb' => self::toMb($summary['quota']),
        ]);
    }

    public function requestQuota(Request $request, StorageUsage $usage, AuditLogger $audit): RedirectResponse
    {
        $company = $request->user()->company;
        $summary = $usage->summary($company);

        if ($summary['level'] !== 'full') {
            return redirect()->route('account.storage')->withErrors(['quota' => __('storage.request.not_full')]);
        }

        // Compra de cota ainda manual: o pedido fica registrado na auditoria até o módulo de pagamentos (A04b).
        $audit->log('storage.quota_requested', $company, [
            'plan' => $summary['plan'],
            'used_bytes' => $summary['used'],
            'quota_bytes' => $summary['quota'],
        ], $request->user());

        return redirect()->route('account.storage')->with('status', __('storage.request.saved'));
    }

    private static function toMb(int $bytes): string
    {
        return number_format($bytes / 1048576, 0, ',', '.');
    }
}
