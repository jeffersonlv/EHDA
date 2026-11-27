<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Rules\Cnpj;
use App\Services\Permissions\DefaultRoles;
use App\Support\Cnpj as CnpjValue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Cria uma empresa com os perfis padrão (Admin, Gestor, Operador) e o primeiro
 * usuário (perfil Admin). O usuário define a senha pelo link de redefinição enviado
 * pela fila; a senha aleatória inicial é descartada.
 */
class CreateCompany extends Command
{
    protected $signature = 'ehda:create-company
        {--name= : Nome fantasia}
        {--legal-name= : Razão social}
        {--cnpj= : CNPJ (com ou sem máscara; aceita alfanumérico)}
        {--admin-email= : E-mail do primeiro usuário (perfil Admin)}
        {--admin-name= : Nome do primeiro usuário}';

    protected $description = 'Cria uma empresa, os perfis padrão e o primeiro usuário Admin';

    public function handle(DefaultRoles $defaultRoles): int
    {
        $data = [
            'name' => $this->option('name') ?? $this->ask('Nome fantasia'),
            'legal_name' => $this->option('legal-name') ?? $this->ask('Razão social'),
            'cnpj' => CnpjValue::normalize($this->option('cnpj') ?? $this->ask('CNPJ')),
            'admin_email' => mb_strtolower(trim((string) ($this->option('admin-email') ?? $this->ask('E-mail do primeiro usuário')))),
            'admin_name' => $this->option('admin-name') ?? $this->ask('Nome do primeiro usuário'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['required', 'string', 'max:190'],
            'cnpj' => ['required', 'string', new Cnpj, 'unique:companies,cnpj'],
            'admin_email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'admin_name' => ['required', 'string', 'max:120'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        [$company, $user] = DB::transaction(function () use ($data, $defaultRoles) {
            $company = Company::query()->create([
                'name' => $data['name'],
                'legal_name' => $data['legal_name'],
                'cnpj' => $data['cnpj'],
            ]);
            $company->updateSettings(['timezone' => config('ehda.default_timezone')]);

            $admin = $defaultRoles->ensureFor($company);

            $user = new User([
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => Str::password(40),
            ]);
            $user->company_id = $company->getKey();
            $user->role_id = $admin->getKey();
            $user->active = true;
            $user->email_verified_at = now();
            $user->save();

            AuditLog::record('platform.company_created', $company, ['first_user_id' => $user->getKey()]);

            return [$company, $user];
        });

        Password::sendResetLink(['email' => $user->email]);

        $this->info("Empresa criada: {$company->name} ({$company->formattedCnpj()}).");
        $this->info("Link para definir a senha enviado a {$user->email} (fila).");

        return self::SUCCESS;
    }
}
