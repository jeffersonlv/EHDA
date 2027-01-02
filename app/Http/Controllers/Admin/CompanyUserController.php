<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UserRequest;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\PasswordManager;
use App\Services\Permissions\PermissionManager;
use App\Services\SessionTerminator;
use App\Services\Settings\UserService;
use App\Support\OneTimeCredential;
use App\Support\Search;
use App\Support\SettingsRoutes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Usuários de uma empresa pela plataforma (ADR-0016): as mesmas ações e serviços do Admin da empresa (M6b),
 * na empresa da URL. {user} já vem resolvido dentro dela (scopeBindings); a autorização é a do grupo de rotas
 * (admin da plataforma + CompanyPolicy@update). Auditoria com meta.via = "platform".
 */
class CompanyUserController extends Controller
{
    public function index(Request $request, Company $company): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,inactive'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = User::query()
            ->where('company_id', $company->getKey())
            ->with('role')
            ->withCount('permissionOverrides')
            ->withExists('activeTwoFactor')
            ->when(($filters['status'] ?? null) !== null, fn ($q) => $q->where('active', $filters['status'] === 'active'))
            ->orderBy('name');

        Search::apply($query, ['name', 'email'], $filters['q'] ?? null);

        return view('settings.users.index', [
            'routes' => new SettingsRoutes($company),
            'users' => $query->paginate(20)->withQueryString(),
            'filters' => array_filter(['q' => $filters['q'] ?? null, 'status' => $filters['status'] ?? null]),
            'onlyAdminId' => $this->onlyActiveAdminId($company),
        ]);
    }

    public function create(Company $company): View
    {
        return view('settings.users.form', ['routes' => new SettingsRoutes($company), 'target' => new User, 'roles' => $this->roles(), 'onlyAdmin' => false, 'isSelf' => false, 'overridesCount' => 0]);
    }

    public function store(UserRequest $request, Company $company, UserService $users): RedirectResponse
    {
        $role = Role::query()->where('uuid', $request->validated('role'))->firstOrFail();

        [$user, $password] = $users->create($request->user(), $request->validated('name'), $request->validated('email'), $role);

        OneTimeCredential::flash($request, $user->email, $password, $user->temporary_password_expires_at, route('admin.companies.users.index', $company));

        return redirect()->route('admin.companies.users.credentials', $company);
    }

    public function credentials(Request $request, Company $company): Response|RedirectResponse
    {
        $credential = OneTimeCredential::pull($request);

        if ($credential === null) {
            return redirect()->route('admin.companies.users.index', $company);
        }

        return response()
            ->view('settings.users.credentials', ['routes' => new SettingsRoutes($company), 'credential' => $credential])
            ->header('Cache-Control', 'no-store, private');
    }

    public function edit(Company $company, User $user): View
    {
        return view('settings.users.form', [
            'routes' => new SettingsRoutes($company),
            'target' => $user->load('role'),
            'roles' => $this->roles(),
            'onlyAdmin' => $this->onlyActiveAdminId($company) === $user->getKey(),
            'isSelf' => false,
            'overridesCount' => $user->permissionOverrides()->count(),
        ]);
    }

    public function update(UserRequest $request, Company $company, User $user, UserService $users): RedirectResponse
    {
        $role = Role::query()->where('uuid', $request->validated('role'))->firstOrFail();

        $users->update($user, $request->validated('name'), $role);

        return redirect()->route('admin.companies.users.index', $company)->with('status', __('settings.users.flash.updated'));
    }

    public function active(Request $request, Company $company, User $user, PermissionManager $permissions, SessionTerminator $sessions): RedirectResponse
    {
        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];

        $permissions->setActive($user, $active);

        if (! $active) {
            $sessions->terminateAll($user);
        }

        return back()->with('status', __($active ? 'settings.users.flash.activated' : 'settings.users.flash.deactivated'));
    }

    public function resetPassword(Request $request, Company $company, User $user, PasswordManager $passwords): RedirectResponse
    {
        $password = $passwords->resetByAdmin($user);

        OneTimeCredential::flash($request, $user->email, $password, $user->temporary_password_expires_at, route('admin.companies.users.index', $company));

        return redirect()->route('admin.companies.users.credentials', $company);
    }

    /**
     * @return Collection<int, Role>
     */
    private function roles()
    {
        return Role::query()->orderByDesc('is_system_admin')->orderBy('name')->get();
    }

    private function onlyActiveAdminId(Company $company): ?int
    {
        $admins = User::loginCapableAdmins($company->getKey())->limit(2)->pluck('id');

        return $admins->count() === 1 ? $admins->first() : null;
    }
}
