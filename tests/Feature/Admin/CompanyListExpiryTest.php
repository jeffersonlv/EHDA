<?php

use App\Models\Company;
use App\Models\Subscription;
use Carbon\CarbonImmutable;

/*
| Lista de empresas na área da plataforma: CNPJ abaixo do nome e contador de vencimento do plano.
*/

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function companyWithTrialEnding(string $name, string $cnpj, string $endsOn): Company
{
    $company = Company::factory()->create(['name' => $name, 'cnpj' => $cnpj]);

    (new Subscription)->forceFill([
        'company_id' => $company->getKey(),
        'plan' => 'silver',
        'status' => 'trialing',
        'source' => 'manual',
        'trial_ends_on' => $endsOn,
    ])->save();

    return $company;
}

it('shows the CNPJ under the company name and a colored countdown to the plan expiry', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-01 12:00:00', 'America/Sao_Paulo'));

    $platform = platformAdmin();
    $plenty = companyWithTrialEnding('Alfa Folga', '45723174000110', '2027-03-11');
    $soon = companyWithTrialEnding('Beta Quase', '11222333000181', '2027-03-04');
    $expired = companyWithTrialEnding('Gama Vencida', '04252011000110', '2027-02-28');
    $legacy = Company::factory()->create(['name' => 'Delta Sem Prazo', 'cnpj' => '60701190000104']);

    $this->actingAs($platform)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Expira em')
        ->assertDontSee('Criada em')
        ->assertSee($plenty->formattedCnpj())
        ->assertSee($soon->formattedCnpj())
        ->assertSee('Faltam 10 dias')
        ->assertSee('Faltam 3 dias')
        ->assertSee('Expirou 1 dia')
        ->assertSee('Sem vencimento');
});
