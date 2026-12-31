<?php

namespace App\Http\Controllers;

use App\Models\NotificationRead;
use App\Services\Dashboard\DashboardData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Central de avisos: a mesma lista de "o que precisa de atenção" do painel, em tela própria,
 * sem o limite de 3 por tipo, filtrável por tipo. Só mostra o que o usuário pode ver (DashboardData
 * já aplica as permissões de cada módulo).
 */
class NotificationsController extends Controller
{
    public const KINDS = ['pending', 'session', 'quote', 'document', 'purchase'];

    public function __invoke(Request $request, DashboardData $data): View
    {
        $kind = in_array($request->query('tipo'), self::KINDS, true) ? $request->query('tipo') : null;
        $alerts = $data->for($request->user(), $kind ? [$kind] : null, null, false)['alerts'];

        $reads = NotificationRead::query()->where('user_id', $request->user()->id)
            ->whereIn('alert_key', collect($alerts)->map(fn (array $alert) => self::key($alert))->all())
            ->pluck('alert_key')->flip();

        $alerts = collect($alerts)->map(fn (array $alert) => $alert + [
            'key' => self::key($alert),
            'read' => $reads->has(self::key($alert)),
        ])->values()->all();

        return view('notifications.index', [
            'alerts' => $alerts,
            'kind' => $kind,
            'kinds' => self::KINDS,
            'unread' => collect($alerts)->where('read', false)->count(),
        ]);
    }

    /**
     * Marca avisos como lidos (ou não lidos) só para o usuário atual. Chaves são hashes de tipo + destino.
     */
    public function mark(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1', 'max:200'],
            'keys.*' => ['required', 'string', 'regex:/^[a-f0-9]{40}$/'],
            'state' => ['required', 'in:read,unread'],
        ]);

        $user = $request->user();
        if ($data['state'] === 'read') {
            foreach (array_unique($data['keys']) as $key) {
                NotificationRead::query()->updateOrCreate(
                    ['user_id' => $user->id, 'alert_key' => $key],
                    ['read_at' => Carbon::now()],
                );
            }

            return back()->with('status', __('app.ux.marked_read', ['count' => count(array_unique($data['keys']))]));
        }

        NotificationRead::query()->where('user_id', $user->id)->whereIn('alert_key', $data['keys'])->delete();

        return back()->with('status', __('app.ux.marked_unread', ['count' => count(array_unique($data['keys']))]));
    }

    /** Chave estável do aviso: tipo + destino (o destino já tem o UUID do registro, sem dados pessoais). */
    public static function key(array $alert): string
    {
        return sha1($alert['kind'].'|'.$alert['href']);
    }
}
