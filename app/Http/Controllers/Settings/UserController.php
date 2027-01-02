<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UserRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\PasswordManager;
use App\Services\Permissions\PermissionManager;
use App\Services\SessionTerminator;
use App\Services\Settings\UserService;
use App\Support\OneTimeCredential;
use App\Support\Search;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Usuários da empresa (M6b, 5.2/5.3). Toda escrita de perfil/situação passa pelo PermissionManager;
 * o último Admin ativo é protegido no model (LastAdminException => mensagem amigável, nunca 500).
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = User::query()
            ->where('company_id', $request->user()->company_id)
            ->with('role')
            ->withCount('permissionOverrides')
            ->withExists('activeTwoFactor')
            ->when(($filters['status'] ?? null) !== null, fn ($q) => $q->where('active', $filters['status'] === 'active'))
            ->orderBy('name');

        Search::apply($query, ['name', 'email'], $filters['q'] ?? null);

        return view('settings.users.index', [
            'users' => $query->paginate(20)->withQueryString(),
            'filters' => array_filter(['q' => $filters['q'] ?? null, 'status' => $filters['status'] ?? null]),
            'onlyAdminId' => $this->onlyActiveAdminId($request->user()->company_id),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', User::class);

        return view('settings.users.form', ['target' => new User, 'roles' => $this->roles(), 'onlyAdmin' => false, 'isSelf' => false, 'overridesCount' => 0]);
    }

    public function store(UserRequest $request, UserService $users): RedirectResponse
    {
        $this->authorize('create', User::class);

        $role = Role::query()->where('uuid', $request->validated('role'))->firstOrFail();

        [$user, $password] = $users->create(
            $request->user(),
            $request->validated('name'),
            $request->validated('email'),
            $role,
            $request->validated('phone'),
            (bool) $request->validated('phone_is_whatsapp'),
        );

        OneTimeCredential::flash($request, $user->email, $password, $user->temporary_password_expires_at, route('settings.users.index'));

        return redirect()->route('settings.users.credentials');
    }

    /**
     * Tela "Usuário criado" / "Senha redefinida": a senha aparece uma vez (flash); ao recarregar volta à lista.
     */
    public function credentials(Request $request): Response|RedirectResponse
    {
        $this->authorize('viewAny', User::class);

        $credential = OneTimeCredential::pull($request);

        if ($credential === null) {
            return redirect()->route('settings.users.index');
        }

        return response()
            ->view('settings.users.credentials', ['credential' => $credential])
            ->header('Cache-Control', 'no-store, private');
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorize('view', $user);

        return view('settings.users.form', [
            'target' => $user->load('role'),
            'roles' => $this->roles(),
            'onlyAdmin' => $this->onlyActiveAdminId($user->company_id) === $user->getKey(),
            'isSelf' => $user->is($request->user()),
            'overridesCount' => $user->permissionOverrides()->count(),
        ]);
    }

    public function update(UserRequest $request, User $user, UserService $users): RedirectResponse
    {
        $this->authorize('update', $user);

        $role = Role::query()->where('uuid', $request->validated('role'))->firstOrFail();

        // REV8-02: ninguém troca o próprio perfil (como a desativação da própria conta).
        if ($user->is($request->user()) && (int) $user->role_id !== (int) $role->getKey()) {
            return back()->withInput()->with('error', __('settings.users.cannot_change_own_role'));
        }

        $users->update($user, $request->validated('name'), $role, $request->validated('phone'), (bool) $request->validated('phone_is_whatsapp'));

        return redirect()->route('settings.users.index')->with('status', __('settings.users.flash.updated'));
    }

    public function active(Request $request, User $user, PermissionManager $permissions, SessionTerminator $sessions): RedirectResponse
    {
        $this->authorize('update', $user);

        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];

        if (! $active && $user->is($request->user())) {
            return back()->with('error', __('settings.users.cannot_deactivate_self'));
        }

        $permissions->setActive($user, $active);

        if (! $active) {
            $sessions->terminateAll($user);
        }

        return back()->with('status', __($active ? 'settings.users.flash.activated' : 'settings.users.flash.deactivated'));
    }

    public function resetPassword(Request $request, User $user, PasswordManager $passwords): RedirectResponse
    {
        $this->authorize('update', $user);

        if ($user->is($request->user())) {
            return back()->with('error', __('settings.users.cannot_reset_self'));
        }

        $password = $passwords->resetByAdmin($user);

        OneTimeCredential::flash($request, $user->email, $password, $user->temporary_password_expires_at, route('settings.users.index'));

        return redirect()->route('settings.users.credentials');
    }

    /**
     * @return Collection<int, Role>
     */
    private function roles()
    {
        return Role::query()->orderByDesc('is_system_admin')->orderBy('name')->get();
    }

    /**
     * Id do único Admin ativo da empresa (a UI desabilita desativar/trocar perfil); null se há mais de um.
     */
    private function onlyActiveAdminId(int $companyId): ?int
    {
        $admins = User::loginCapableAdmins($companyId)->limit(2)->pluck('id');

        return $admins->count() === 1 ? $admins->first() : null;
    }
}
