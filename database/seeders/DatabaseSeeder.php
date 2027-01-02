<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use App\Services\Permissions\DefaultRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Dados de demonstração (só local): empresas A e B (ADR-0003), com os perfis padrão,
 * usuários de cada perfil, um usuário inativo, o administrador da plataforma e os
 * cadastros do M1 (CadastrosSeeder), os editais do M2 (TendersSeeder) os orçamentos do M3 (QuotesSeeder) e as simulações do M4 (PriceSimulationsSeeder) e o pós-venda do M5a (PostSaleSeeder).
 *
 * Idempotente (updateOrCreate por CNPJ/e-mail). Só roda em local/testing: produção usa
 * ehda:create-admin e ehda:create-company. Senha: SEED_PASSWORD ou, se vazio, uma senha
 * aleatória mostrada no console (SEC-12).
 */
class DatabaseSeeder extends Seeder
{
    public const COMPANY_A_CNPJ = '11222333000181';

    public const COMPANY_B_CNPJ = '45723174000110';

    public function run(DefaultRoles $defaultRoles): void
    {
        $password = (string) config('ehda.seed_password');

        // SEC-12: só local e testes. Exceção: homologação de demonstração (APP_ENV=staging + DEMO_SEED=true)
        // com SEED_PASSWORD forte (>= 16), para nunca haver usuário com senha conhecida num endereço público.
        $demoStaging = app()->environment('staging') && config('ehda.demo_seed') === true && strlen($password) >= 16;

        if (! app()->environment(['local', 'testing']) && ! $demoStaging) {
            throw new RuntimeException('O seeder de demonstração não roda em produção nem fora de local/testing (homologação exige DEMO_SEED=true e SEED_PASSWORD com 16+ caracteres). Use ehda:create-admin e ehda:create-company.');
        }

        if ($password === '') {
            // Sem SEED_PASSWORD: senha aleatória, mostrada uma vez no console.
            $password = Str::password(20);
            $this->command?->warn("SEED_PASSWORD vazio: senha gerada para os usuários de demonstração: {$password}");
        }

        $a = $this->company(self::COMPANY_A_CNPJ, 'Alvorada Comércio e Serviços', 'Alvorada Comércio e Serviços Ltda', $defaultRoles);
        $b = $this->company(self::COMPANY_B_CNPJ, 'Boa Vista Suprimentos', 'Boa Vista Suprimentos Ltda', $defaultRoles);

        $this->user('a1@empresa-a.test', 'Marina Souza', $a, 'admin', $password);
        $this->user('a2@empresa-a.test', 'Carlos Lima', $a, 'operator', $password);
        $this->user('inativo@empresa-a.test', 'Paulo Inativo', $a, 'operator', $password, active: false);
        $this->user('b1@empresa-b.test', 'Beatriz Rocha', $b, 'admin', $password);
        $this->user('b2@empresa-b.test', 'Diego Martins', $b, 'manager', $password);

        // M1: órgãos, segmentos, produtos, fornecedores + contatos e documentos gerais.
        (new CadastrosSeeder)->run($a, $b);

        // M2: editais (A: 3 pendentes, 3 agendados, 5 com resultado; B: 1 futuro e 1 pendente).
        (new TendersSeeder)->run(
            $a, $b,
            User::query()->where('email', 'a1@empresa-a.test')->firstOrFail(),
            User::query()->where('email', 'b1@empresa-b.test')->firstOrFail(),
        );

        // M3: orçamentos (A: ORC-0231…0241 com o caso do protótipo; B: 2).
        (new QuotesSeeder)->run(
            $a, $b,
            User::query()->where('email', 'a1@empresa-a.test')->firstOrFail(),
            User::query()->where('email', 'b1@empresa-b.test')->firstOrFail(),
        );

        // M4: simulações (A: as 4 do protótipo; B: 1), com os resultados calculados pelo servidor.
        app(PriceSimulationsSeeder::class)->run(
            $a, $b,
            User::query()->where('email', 'a1@empresa-a.test')->firstOrFail(),
            User::query()->where('email', 'b1@empresa-b.test')->firstOrFail(),
        );

        // M5a: preço adjudicado dos itens vencidos e notas de empenho (A: PE 112 do protótipo; B: 1 edital vencido).
        (new PostSaleSeeder)->run(
            $a, $b,
            User::query()->where('email', 'a1@empresa-a.test')->firstOrFail(),
            User::query()->where('email', 'b1@empresa-b.test')->firstOrFail(),
        );

        $admin = User::query()->firstOrNew(['email' => 'admin@ehda.test']);
        $admin->forceFill([
            'name' => 'Equipe EHDA',
            'password' => $password,
            'is_platform_admin' => true,
            'company_id' => null,
            'role_id' => null,
            'active' => true,
            'email_verified_at' => $admin->email_verified_at ?? now(),
        ])->save();

        // Kanban (ADR-0030): módulo ligado e um quadro em cada empresa.
        app(KanbanSeeder::class)->run(
            $a, $b,
            User::query()->where('email', 'a1@empresa-a.test')->firstOrFail(),
            User::query()->where('email', 'b1@empresa-b.test')->firstOrFail(),
            $admin,
        );
    }

    private function company(string $cnpj, string $name, string $legalName, DefaultRoles $defaultRoles): Company
    {
        $company = Company::query()->updateOrCreate(['cnpj' => $cnpj], ['name' => $name, 'legal_name' => $legalName]);

        if (($company->settings['timezone'] ?? null) === null) {
            $company->updateSettings(['timezone' => config('ehda.default_timezone')]);
        }

        $defaultRoles->ensureFor($company);

        return $company;
    }

    private function user(string $email, string $name, Company $company, string $roleKey, string $password, bool $active = true): void
    {
        $role = DefaultRoles::find($company, $roleKey) ?? throw new RuntimeException("Perfil padrão {$roleKey} ausente.");

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => $password,
            'company_id' => $company->getKey(),
            'role_id' => $role->getKey(),
            'active' => $active,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();
    }
}
