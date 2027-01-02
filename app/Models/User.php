<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\DigestType;
use App\Exceptions\LastAdminException;
use App\Models\Concerns\HasPublicUuid;
use App\Notifications\QueuedResetPassword;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use LogicException;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * Usuário do EHDA.
 *
 * - Administrador da plataforma: is_platform_admin = true, company_id e role_id nulos.
 * - Usuário de empresa: company_id e role_id (perfil da mesma empresa, ADR-0012).
 *
 * Não usa BelongsToCompany (como no Photo Party): o provider de autenticação carrega
 * o usuário antes de existir escopo. Listagens de usuários por empresa (M6) usam
 * filtro explícito por company_id.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPublicUuid, HasPushSubscriptions, Notifiable;

    /**
     * company_id, role_id, is_platform_admin e active nunca são mass-assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $attributes = [
        'is_platform_admin' => false,
        'active' => true,
        'digest_enabled' => true,
        'digest_types' => null,
        'finance_alerts_mail' => false,
        'digest_sent_on' => null,
        'must_change_password' => false,
        'temporary_password_expires_at' => null,
        'password_changed_at' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'remember_issued_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'active' => 'boolean',
            'digest_enabled' => 'boolean',
            'phone_is_whatsapp' => 'boolean',
            'digest_types' => 'array',
            'digest_sent_on' => 'date',
            'finance_alerts_mail' => 'boolean',
            'must_change_password' => 'boolean',
            'temporary_password_expires_at' => 'datetime',
            'password_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            $user->assertConsistentTenancy();
            $user->guardLastAdmin();
        });

        static::deleting(function (User $user) {
            if ($user->wasActiveSystemAdmin() && ! $user->companyHasAnotherActiveAdmin()) {
                throw LastAdminException::make();
            }
        });
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function role(): BelongsTo
    {
        // O perfil é carregado junto do usuário (antes de existir escopo); a consistência
        // role.company_id = user.company_id é garantida em assertConsistentTenancy().
        return $this->belongsTo(Role::class)->withoutGlobalScope('company');
    }

    public function permissionOverrides(): HasMany
    {
        return $this->hasMany(UserPermissionOverride::class);
    }

    /**
     * Login em duas etapas ativo (ADR-0029): só para saber se existe; o segredo não sai do serviço.
     */
    public function activeTwoFactor(): HasOne
    {
        return $this->hasOne(TwoFactorCredential::class)->whereNotNull('confirmed_at');
    }

    /**
     * SEC-02: a cada login com "Manter conectado" o token é trocado e a data de emissão gravada;
     * o guard grava os dois ao gerar o novo token.
     */
    public function renewRememberToken(): void
    {
        $this->forceFill(['remember_token' => null, 'remember_issued_at' => now()]);
    }

    /**
     * Redefinição de senha pela fila (mesmo tempo de resposta exista o e-mail ou não).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    /**
     * Resumo diário (A03b): o usuário quer receber este tipo? Preferência nula = todos os tipos.
     */
    public function wantsDigestType(DigestType $type): bool
    {
        return $this->digest_types === null || in_array($type->value, $this->digest_types, true);
    }

    /**
     * Página inicial depois do login: o admin da plataforma vai para /admin
     * (não tem empresa, então /dashboard responderia 404); os demais, para o painel.
     */
    public function homeRoute(): string
    {
        return $this->isPlatformAdmin() ? route('admin.dashboard', absolute: false) : route('dashboard', absolute: false);
    }

    public function isPlatformAdmin(): bool
    {
        return (bool) $this->is_platform_admin;
    }

    /**
     * Perfil Admin do sistema da empresa (acesso total; único que gerencia perfis e usuários).
     */
    public function isCompanyAdmin(): bool
    {
        if ($this->isPlatformAdmin() || $this->company_id === null || $this->role_id === null) {
            return false;
        }

        $role = $this->role;

        // QA-03: o perfil precisa ser da própria empresa (como no PermissionResolver).
        return $role !== null
            && (int) $role->company_id === (int) $this->company_id
            && $role->isSystemAdmin();
    }

    /**
     * Pode gerenciar perfis, usuários e permissões da empresa (Configurações, ADR-0012):
     * perfil Admin do sistema da própria empresa e conta apta a entrar. Usado pelo Gate
     * "manage-company" e pelas policies de Configurações (S-01: regra num lugar só).
     */
    public function canManageCompany(): bool
    {
        return $this->isCompanyAdmin() && $this->canSignIn();
    }

    /**
     * {user} nas rotas (M6) resolve só usuários da empresa de quem está logado (SEC-04).
     * Sem usuário de empresa autenticado nada é resolvido (404).
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        $actor = Auth::user();

        if (! $actor instanceof self || $actor->company_id === null) {
            return null;
        }

        return static::query()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->where('company_id', $actor->company_id)
            ->first();
    }

    /**
     * Senha provisória (M6b, 5.3) vencida: só o administrador pode emitir outra.
     */
    public function temporaryPasswordExpired(): bool
    {
        return (bool) $this->must_change_password
            && $this->temporary_password_expires_at !== null
            && $this->temporary_password_expires_at->isPast();
    }

    /**
     * Pode entrar e continuar logado: ativo e, se for de empresa, com a empresa existente e ativa (P4).
     */
    public function canSignIn(): bool
    {
        if (! $this->active) {
            return false;
        }

        if ($this->isPlatformAdmin()) {
            return true;
        }

        return $this->company !== null && $this->company->isActive();
    }

    public function belongsToCompanyId(?int $companyId): bool
    {
        return $companyId !== null && $this->company_id !== null && (int) $this->company_id === (int) $companyId;
    }

    public function roleLabel(): string
    {
        return $this->isPlatformAdmin() ? __('app.roles.platform_admin') : (string) $this->role?->name;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $first = $parts[0] ?? '';
        $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';

        return Str::upper(mb_substr($first, 0, 1).mb_substr($last, 0, 1));
    }

    /**
     * Invariantes: platform admin ⇔ sem empresa e sem perfil; usuário de empresa
     * tem perfil da própria empresa.
     */
    private function assertConsistentTenancy(): void
    {
        if ($this->is_platform_admin) {
            if ($this->company_id !== null || $this->role_id !== null) {
                throw new LogicException('O administrador da plataforma não pertence a uma empresa nem tem perfil.');
            }

            return;
        }

        if ($this->company_id === null || $this->role_id === null) {
            throw new LogicException('Usuário de empresa precisa de empresa e perfil.');
        }

        if ($this->isDirty(['company_id', 'role_id'])) {
            $roleCompany = Role::withoutGlobalScope('company')->whereKey($this->role_id)->value('company_id');

            if ($roleCompany === null || (int) $roleCompany !== (int) $this->company_id) {
                throw new LogicException('O perfil precisa ser da mesma empresa do usuário.');
            }
        }
    }

    /**
     * O último Admin ativo da empresa não pode ser desativado nem rebaixado (ADR-0012).
     */
    private function guardLastAdmin(): void
    {
        if (! $this->exists || ! $this->isDirty(['active', 'role_id', 'company_id'])) {
            return;
        }

        if (! $this->wasActiveSystemAdmin()) {
            return;
        }

        $stillAdmin = $this->active
            && (int) $this->company_id === (int) $this->getOriginal('company_id')
            && Role::withoutGlobalScope('company')->whereKey($this->role_id)->value('is_system_admin');

        if (! $stillAdmin && ! $this->companyHasAnotherActiveAdmin()) {
            throw LastAdminException::make();
        }
    }

    private function wasActiveSystemAdmin(): bool
    {
        $roleId = $this->getOriginal('role_id');

        return $this->exists
            && $this->getOriginal('active')
            && $roleId !== null
            && (bool) Role::withoutGlobalScope('company')->whereKey($roleId)->value('is_system_admin');
    }

    private function companyHasAnotherActiveAdmin(): bool
    {
        return static::loginCapableAdmins((int) $this->getOriginal('company_id'))
            ->whereKeyNot($this->getKey())
            ->lockForUpdate() // MySQL: serializa dois Admins saindo ao mesmo tempo (repetir o teste de concorrência na homologação)
            ->exists();
    }

    /**
     * Admins da empresa que de fato conseguem entrar: ativos, empresa ativa e sem provisória vencida (REV8-02).
     *
     * @return Builder<static>
     */
    public static function loginCapableAdmins(int $companyId): Builder
    {
        return static::query()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->whereHas('company', fn ($query) => $query->where('status', CompanyStatus::Active->value))
            ->whereHas('role', fn ($query) => $query->where('is_system_admin', true))
            ->where(fn ($query) => $query
                ->where('must_change_password', false)
                ->orWhereNull('temporary_password_expires_at')
                ->orWhere('temporary_password_expires_at', '>=', now()));
    }
}
