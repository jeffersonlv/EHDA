<?php

namespace App\Services\Platform;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Rules\Cnpj;
use App\Services\Addons\ModuleActivation;
use App\Services\Auth\PasswordManager;
use App\Services\Permissions\DefaultRoles;
use App\Services\Plans\PlanManager;
use App\Support\Cnpj as CnpjValue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Cria empresa + perfis padrão + primeiro usuário Admin (M6b, 5.4). Usado pelo comando
 * ehda:create-company (delivery = reset_link, senha definida pelo link por e-mail) e pelo
 * painel da plataforma (delivery = temporary_password, mostrada uma vez).
 */
class CompanyProvisioner
{
    public const DELIVERY_RESET_LINK = 'reset_link';

    public const DELIVERY_TEMPORARY_PASSWORD = 'temporary_password';

    public function __construct(
        private readonly DefaultRoles $defaultRoles,
        private readonly PasswordManager $passwords,
        private readonly ModuleActivation $addons,
    ) {}

    /**
     * Regras dos dados (a mesma validação vale para o comando e para o painel).
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['required', 'string', 'max:190'],
            'cnpj' => ['required', 'string', new Cnpj, 'unique:companies,cnpj'],
            'admin_email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'admin_name' => ['required', 'string', 'max:120'],
            'plan' => ['required', 'string', Rule::in(PlanManager::ORDER)],
        ];
    }

    /**
     * @param  array{name: string, legal_name: string, cnpj: string, admin_email: string, admin_name: string, modules?: list<string>}  $data  já validados com rules(); sem "modules" (comando), valem os padrões do catálogo
     * @param  'reset_link'|'temporary_password'  $delivery
     * @return array{company: Company, user: User, temporaryPassword: ?string}
     */
    public function provision(array $data, string $delivery, ?User $by = null): array
    {
        $temporary = null;

        [$company, $user] = DB::transaction(function () use ($data, $delivery, $by, &$temporary) {
            $company = Company::query()->create([
                'name' => $data['name'],
                'legal_name' => $data['legal_name'],
                'cnpj' => CnpjValue::normalize($data['cnpj']),
            ]);
            $company->updateSettings(['timezone' => config('ehda.default_timezone')]);

            // RA24/RA35: teste grátis de 1 mês no Diamond; o plano escolhido começa a cobrar no fim do teste.
            $manager = app(PlanManager::class);
            $manager->startTrial($company);
            $manager->scheduleAfterTrial($company, $data['plan']);

            if ($by !== null && isset($data['modules'])) {
                $this->addons->release($company, $data['modules'], $by);
            }

            $admin = $this->defaultRoles->ensureFor($company);

            $user = new User([
                'name' => $data['admin_name'],
                'email' => mb_strtolower(trim($data['admin_email'])),
                'password' => Str::password(40),
            ]);
            $user->company_id = $company->getKey();
            $user->role_id = $admin->getKey();
            $user->active = true;
            $user->email_verified_at = now();
            $user->save();

            if ($delivery === self::DELIVERY_TEMPORARY_PASSWORD) {
                $temporary = $this->passwords->issueTemporary($user);
            }

            AuditLog::record('platform.company_created', $company, ['first_user_id' => $user->getKey()]);

            return [$company, $user];
        });

        if ($delivery === self::DELIVERY_RESET_LINK) {
            Password::sendResetLink(['email' => $user->email]);
        }

        return ['company' => $company, 'user' => $user, 'temporaryPassword' => $temporary];
    }
}
