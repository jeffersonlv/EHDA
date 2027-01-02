<?php

use App\Models\Company;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Services\Addons\ModuleActivation;
use App\Support\Navigation;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Kanban (ADR-0030): módulo desligado, isolamento A x B, quadro privado e permissões por perfil.
*/

it('answers 404 and hides the menu item while the module is off', function () {
    $company = Company::factory()->create();
    $board = kanbanBoardFor($company);
    $admin = companyAdminFor($company);
    $inMenu = fn () => collect(app(Navigation::class)->items($admin))->pluck('route')->contains('kanban.index');

    expect($inMenu())->toBeTrue();
    $this->actingAs($admin)->get(route('kanban.show', $board))->assertOk();

    app(ModuleActivation::class)->set($company, 'kanban', false, platformAdmin());

    expect($inMenu())->toBeFalse();
    $this->get(route('kanban.index'))->assertNotFound();
    $this->get(route('kanban.show', $board))->assertNotFound();
    $this->post(route('kanban.store'), ['name' => 'X', 'is_private' => 0])->assertNotFound();
});

it('isolates boards, columns and cards between companies', function () {
    [$a, $b] = Company::factory()->count(2)->create();
    $own = kanbanBoardFor($a, ['Cartão A']);
    $other = kanbanBoardFor($b, ['Cartão B']);
    $card = KanbanCard::query()->forCompany($b)->firstOrFail();
    $column = $other->columns()->forCompany($b)->firstOrFail();
    $stranger = memberFor($b);

    $this->actingAs(companyAdminFor($a));

    $this->get(route('kanban.index'))->assertOk()->assertSee($own->name)->assertDontSee($other->name);
    $this->get(route('kanban.show', $other))->assertNotFound();
    $this->get(route('kanban.activity', $other))->assertNotFound();
    $this->delete(route('kanban.destroy', $other))->assertNotFound();
    $this->get(route('kanban.cards.show', [$other, $card]))->assertNotFound();
    // Cartão e coluna de B por dentro do quadro de A.
    $this->get(route('kanban.cards.show', [$own, $card]))->assertNotFound();
    $this->post(route('kanban.cards.move', [$own, $card]), ['column' => $column->uuid])->assertNotFound();
    $this->post(route('kanban.cards.store', $own), ['title' => 'X', 'column' => $column->uuid])->assertNotFound();
    $this->post(route('kanban.store'), ['name' => 'X', 'is_private' => 1, 'members' => [$stranger->uuid]])->assertSessionHasErrors('members.0');
});

it('does not reach a card through another board of the same company', function () {
    $company = Company::factory()->create();
    $board = kanbanBoardFor($company, ['Cartão']);
    $sibling = kanbanBoardFor($company);
    $this->actingAs(companyAdminFor($company));

    $this->get(route('kanban.cards.show', [$sibling, $board->cards()->firstOrFail()]))->assertNotFound();
});

it('shows a private board only to its creator, members and the company admin', function () {
    $company = Company::factory()->create();
    [$creator, $member, $outsider] = [memberFor($company), memberFor($company), memberFor($company, 'manager')];
    $board = kanbanBoardFor($company, ['Sigiloso'], ['is_private' => true, 'created_by' => $creator->id]);
    $board->members()->attach($member);

    foreach ([$creator, $member, companyAdminFor($company)] as $user) {
        $this->actingAs($user)->get(route('kanban.show', $board))->assertOk();
        $this->get(route('kanban.index'))->assertSee($board->name);
    }

    $this->actingAs($outsider)->get(route('kanban.show', $board))->assertNotFound();
    $this->get(route('kanban.index'))->assertDontSee($board->name);
    $this->delete(route('kanban.destroy', $board))->assertNotFound();
});

it('follows the role matrix and keeps board settings to the creator and the admin', function () {
    $company = Company::factory()->create();
    $board = kanbanBoardFor($company, ['Cartão']);
    $card = KanbanCard::query()->forCompany($company)->firstOrFail();
    $viewer = userWithPermissions($company, ['kanban' => ['view']]);
    $nobody = userWithPermissions($company, ['tenders' => ['view']]);
    $operator = memberFor($company);

    $this->actingAs($nobody)->get(route('kanban.index'))->assertForbidden();

    $this->actingAs($viewer)->get(route('kanban.cards.show', [$board, $card]))->assertOk();
    $this->post(route('kanban.cards.store', $board), [])->assertForbidden();
    $this->post(route('kanban.cards.move', [$board, $card]))->assertForbidden();
    $this->get(route('kanban.columns.index', $board))->assertForbidden();

    $this->actingAs($operator)->get(route('kanban.columns.index', $board))->assertOk();
    $this->delete(route('kanban.cards.destroy', [$board, $card]))->assertForbidden();
    $this->get(route('kanban.edit', $board))->assertForbidden();

    expect(KanbanBoard::query()->count())->toBe(1);
});

it('protects every route with auth, company, the addon and a can: middleware', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $r) => str_starts_with((string) $r->getName(), 'kanban.'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $middleware = $route->gatherMiddleware();

        expect($middleware)->toContain('auth', 'company', 'addon:kanban')
            ->and(collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))->toBeTrue($route->getName())
            ->and($route->enforcesScopedBindings())->toBeTrue($route->getName());
    }
});

it('grants the module to the system roles of existing companies only', function () {
    $company = Company::factory()->create();
    $custom = userWithPermissions($company, ['tenders' => ['view']])->role;
    $actions = fn (int $role) => DB::table('role_permissions')->where(['role_id' => $role, 'module' => 'kanban'])->pluck('action')->sort()->values()->all();
    DB::table('role_permissions')->where('module', 'kanban')->delete();

    (require base_path('database/migrations/2027_01_02_500002_grant_kanban_to_system_roles.php'))->up();

    expect($actions(roleOf($company, 'operator')->id))->toBe(['create', 'update', 'view'])
        ->and($actions(roleOf($company, 'manager')->id))->toBe(['create', 'delete', 'update', 'view'])
        ->and($actions($custom->id))->toBe([]);
});
