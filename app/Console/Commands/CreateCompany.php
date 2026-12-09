<?php

namespace App\Console\Commands;

use App\Services\Platform\CompanyProvisioner;
use App\Support\Cnpj as CnpjValue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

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
        {--admin-name= : Nome do primeiro usuário}
        {--plan= : Plano: silver, gold, diamond ou ia}';

    protected $description = 'Cria uma empresa, os perfis padrão e o primeiro usuário Admin';

    public function handle(CompanyProvisioner $provisioner): int
    {
        $data = [
            'name' => $this->option('name') ?? $this->ask('Nome fantasia'),
            'legal_name' => $this->option('legal-name') ?? $this->ask('Razão social'),
            'cnpj' => CnpjValue::normalize($this->option('cnpj') ?? $this->ask('CNPJ')),
            'admin_email' => mb_strtolower(trim((string) ($this->option('admin-email') ?? $this->ask('E-mail do primeiro usuário')))),
            'admin_name' => $this->option('admin-name') ?? $this->ask('Nome do primeiro usuário'),
            'plan' => $this->option('plan') ?? $this->ask('Plano (silver, gold, diamond ou ia)'),
        ];

        $validator = Validator::make($data, CompanyProvisioner::rules());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        ['company' => $company, 'user' => $user] = $provisioner->provision($data, CompanyProvisioner::DELIVERY_RESET_LINK);

        $this->info("Empresa criada: {$company->name} ({$company->formattedCnpj()}).");
        $this->info("Link para definir a senha enviado a {$user->email} (fila).");

        return self::SUCCESS;
    }
}
