<?php

use App\Models\Company;
use Illuminate\Support\Facades\Route;

it('returns 404 on every /admin route for company users', function () {
    $user = companyAdminFor();

    $adminRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'admin') && in_array('GET', $route->methods(), true));

    expect($adminRoutes)->not->toBeEmpty();

    foreach ($adminRoutes as $route) {
        $this->actingAs($user)->get('/'.$route->uri())->assertNotFound();
    }
});

it('lets the platform admin open the admin dashboard', function () {
    $this->actingAs(platformAdmin())->get('/admin')
        ->assertOk()
        ->assertSee('Administração da plataforma')
        ->assertSee('Empresas');
});

it('lists companies with user counts and paginates', function () {
    $company = Company::factory()->create(['name' => 'Alvorada Comércio e Serviços', 'cnpj' => '11222333000181']);
    memberFor($company);
    memberFor($company, 'admin');
    Company::factory()->count(20)->create();

    $this->actingAs(platformAdmin())->get('/admin')
        ->assertOk()
        ->assertSee('Alvorada Comércio e Serviços')
        ->assertSee('11.222.333/0001-81')
        ->assertSee('21 empresas')
        ->assertSee('Página 1 de 2');

    $this->actingAs(platformAdmin())->get('/admin?page=2')->assertOk()->assertSee('Página 2 de 2');

    $row = Company::query()->withCount('users')->where('name', 'Alvorada Comércio e Serviços')->first();
    expect($row->users_count)->toBe(2);
});
