<?php

use App\Models\Company;
use App\Models\DashboardLayoutVersion;
use App\Models\DashboardWidget;
use App\Models\KanbanBoard;
use App\Models\KanbanCard;
use App\Models\KanbanColumn;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\User;
use App\Services\Dashboard\Widgets\DashboardPeriod;
use App\Services\Dashboard\Widgets\LayoutService;
use App\Services\Dashboard\Widgets\WidgetData;
use Carbon\CarbonImmutable;

/*
| Dashboard modular do usuário (ADR-0031): layout por pessoa, permissões, isolamento A × B, período, histórico,
| modelos prontos e exportação CSV. Hoje fixo em 15/01/2027 (quinta), 12:00 em São Paulo.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00', 'America/Sao_Paulo'));
});

/**
 * Cartão do Kanban com prazo e, opcionalmente, conclusão. Coluna = a primeira do quadro.
 */
function dashCard(KanbanBoard $board, string $title, ?string $due = null, ?string $doneAt = null): KanbanCard
{
    $column = KanbanColumn::withoutGlobalScopes()->where('kanban_board_id', $board->id)->orderBy('position')->firstOrFail();
    $card = new KanbanCard(['title' => $title, 'due_date' => $due]);
    $card->forceFill([
        'company_id' => $board->company_id,
        'kanban_board_id' => $board->id,
        'kanban_column_id' => $column->id,
        'position' => KanbanCard::withoutGlobalScopes()->where('kanban_board_id', $board->id)->count() + 1,
        'done_at' => $doneAt,
        'created_by' => null,
    ])->save();

    return $card;
}

/**
 * Widgets do layout de um usuário, na ordem, sem a tela (para checar o banco).
 *
 * @return list<string>
 */
function layoutKeys(User $user): array
{
    return DashboardWidget::query()->where('user_id', $user->id)->orderBy('position')->pluck('widget')->all();
}

it('gives a first visit the default layout of the profile and renders it', function () {
    $company = Company::factory()->create();
    $admin = companyAdminFor($company);
    kanbanBoardFor($company, ['Um']);

    $this->actingAs($admin)->get(route('widgets.index'))->assertOk()->assertSee('Meu painel');

    expect(layoutKeys($admin))->toBe(['alerts', 'tenders_sessions_week', 'tenders_pending', 'post_sale_commitments', 'activities_summary'])
        ->and(layoutKeys($admin))->not->toBeEmpty();
});

it('gives a member only the default widgets of the modules they can see', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);

    $this->actingAs($member)->get(route('widgets.index'))->assertOk();

    expect(layoutKeys($member))->toBe(['alerts', 'activities_overdue', 'activities_recent'])
        ->and(layoutKeys($member))->not->toContain('tenders_pending');
});

it('adds a widget the user can see and refuses one from a module they cannot see', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));

    $this->post(route('widgets.store'), ['widget' => 'team_ranking'])->assertRedirect();
    expect(layoutKeys($member))->toContain('team_ranking');

    $this->post(route('widgets.store'), ['widget' => 'quotes_awaiting'])->assertForbidden();
    $this->post(route('widgets.store'), ['widget' => 'nao_existe'])->assertNotFound();
});

it('changes width and visibility, reorders and removes widgets', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));

    $this->patch(route('widgets.update', 'activities_recent'), ['width' => 12])->assertRedirect();
    expect(DashboardWidget::query()->where('widget', 'activities_recent')->value('width'))->toBe(12);

    $this->patch(route('widgets.update', 'activities_recent'), ['hidden' => true])->assertRedirect();
    expect(DashboardWidget::query()->where('widget', 'activities_recent')->value('hidden'))->toBeTrue();

    $this->patch(route('widgets.update', 'activities_recent'), ['width' => 5])->assertSessionHasErrors('width');

    $this->post(route('widgets.reorder'), ['keys' => ['alerts', 'activities_overdue']])->assertRedirect();
    expect(layoutKeys($member))->toBe(['alerts', 'activities_overdue', 'activities_recent']);

    $this->delete(route('widgets.destroy', 'alerts'))->assertRedirect();
    expect(layoutKeys($member))->not->toContain('alerts');
});

it('keeps each layout apart between two users of the same company', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $first = userWithPermissions($company, ['kanban' => ['view']]);
    $second = userWithPermissions($company, ['kanban' => ['view']]);

    $this->actingAs($first)->get(route('widgets.index'));
    $this->actingAs($first)->delete(route('widgets.destroy', 'alerts'));

    $this->actingAs($second)->get(route('widgets.index'))->assertOk();

    expect(layoutKeys($second))->toContain('alerts')
        ->and(layoutKeys($first))->not->toContain('alerts');
});

it('answers 404 to another company\'s version and to another user\'s version of the same company', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $owner = userWithPermissions($company, ['kanban' => ['view']]);
    $other = userWithPermissions($company, ['kanban' => ['view']]);
    $stranger = userWithPermissions(Company::factory()->create(), ['kanban' => ['view']]);
    $this->actingAs($owner)->get(route('widgets.index'));
    $this->actingAs($owner)->delete(route('widgets.destroy', 'alerts'));
    $version = DashboardLayoutVersion::query()->where('user_id', $owner->id)->firstOrFail();

    $this->actingAs($other)->post(route('widgets.restore', $version))->assertNotFound();

    $this->actingAs($stranger)->post(route('widgets.restore', $version))->assertNotFound();

    expect(layoutKeys($owner))->not->toContain('alerts');
});

it('keeps the history and restores a previous layout, undoing the restore too', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));
    $before = layoutKeys($member);

    $this->delete(route('widgets.destroy', 'alerts'));
    $version = DashboardLayoutVersion::query()->where('user_id', $member->id)->latest('id')->firstOrFail();

    $this->post(route('widgets.restore', $version))->assertRedirect();

    expect(layoutKeys($member))->toBe($before)
        ->and(DashboardLayoutVersion::query()->where('user_id', $member->id)->count())->toBeGreaterThanOrEqual(2);
});

it('keeps only the last 20 versions of a user', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));

    for ($i = 0; $i < LayoutService::MAX_VERSIONS + 5; $i++) {
        $this->patch(route('widgets.update', 'activities_recent'), ['width' => $i % 2 === 0 ? 4 : 6]);
    }

    expect(DashboardLayoutVersion::query()->where('user_id', $member->id)->count())->toBe(LayoutService::MAX_VERSIONS);
});

it('applies a template only with the widgets the user can see', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));

    $this->post(route('widgets.template'), ['template' => 'executivo'])->assertRedirect();

    expect(layoutKeys($member))->toBe(['alerts', 'activities_summary'])
        ->and(layoutKeys($member))->not->toContain('tenders_pending');

    $this->post(route('widgets.template'), ['template' => 'nao_existe'])->assertSessionHasErrors('template');
});

it('restores the default layout of the profile', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));
    $default = layoutKeys($member);

    $this->delete(route('widgets.destroy', 'alerts'));
    $this->post(route('widgets.reset'))->assertRedirect();

    expect(layoutKeys($member))->toBe($default);
});

it('counts kanban activities only from boards the user can see, and never another company\'s', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    $board = kanbanBoardFor($company, []);
    $privateBoard = kanbanBoardFor($company, [], ['is_private' => true]);
    kanbanBoardFor($other, []);
    $otherBoard = KanbanBoard::withoutGlobalScopes()->where('company_id', $other->id)->firstOrFail();

    dashCard($board, 'Visível', '2027-01-20');
    dashCard($board, 'Concluída', '2027-01-16', '2027-01-15 09:00:00');
    dashCard($privateBoard, 'Privada', '2027-01-20');
    dashCard($otherBoard, 'Da outra empresa', '2027-01-20');

    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'))->assertOk();

    $summary = (new WidgetTestHelper($member))->data('activities_summary', 'mes');
    $labels = array_column($summary['items'], 'value', 'label');

    expect($labels['Com prazo no período'])->toBe(2)
        ->and($labels['Concluídas'])->toBe(1)
        ->and($labels['Pendentes'])->toBe(1);
});

it('does not show the tenders of another company on the pending and session cards', function () {
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    $publicBody = PublicBody::factory()->create(['company_id' => $company->id]);
    Tender::factory()->forPublicBody($publicBody)->pendingSession(2)->create();
    $otherBody = PublicBody::factory()->create(['company_id' => $other->id]);
    Tender::factory()->forPublicBody($otherBody)->pendingSession(2)->create();

    $member = userWithPermissions($company, ['tenders' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'))->assertOk();

    $pending = (new WidgetTestHelper($member))->data('tenders_pending', 'mes');

    expect($pending['items'][0]['value'])->toBe(1);
});

it('never shows purchase values on the post-sale widget', function () {
    $company = Company::factory()->create();
    $member = userWithPermissions($company, ['post_sale' => ['view'], 'tenders' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));

    $payload = (new WidgetTestHelper($member))->data('post_sale_commitments', 'mes');

    expect(collect($payload['items'])->pluck('label')->all())->not->toContain('Compra', 'Margem', 'Custo');
});

it('resolves the period keys in the company timezone and falls back when invalid', function () {
    $company = Company::factory()->create();

    $month = DashboardPeriod::resolve($company, 'mes');
    expect($month->from->format('Y-m-d'))->toBe('2027-01-01')
        ->and($month->to->format('Y-m-d'))->toBe('2027-01-31');

    $previous = DashboardPeriod::resolve($company, 'mes_anterior');
    expect($previous->from->format('Y-m-d'))->toBe('2026-12-01')
        ->and($previous->to->format('Y-m-d'))->toBe('2026-12-31');

    $seven = DashboardPeriod::resolve($company, '7');
    expect($seven->from->format('Y-m-d'))->toBe('2027-01-09')
        ->and($seven->to->format('Y-m-d'))->toBe('2027-01-15');

    expect(DashboardPeriod::resolve($company, 'lixo')->key)->toBe(DashboardPeriod::DEFAULT);
});

it('swaps an inverted custom period and caps it at a year', function () {
    $company = Company::factory()->create();

    $swapped = DashboardPeriod::resolve($company, 'personalizado', '2027-01-20', '2027-01-10');
    expect($swapped->from->format('Y-m-d'))->toBe('2027-01-10')
        ->and($swapped->to->format('Y-m-d'))->toBe('2027-01-20');

    $capped = DashboardPeriod::resolve($company, 'personalizado', '2020-01-01', '2027-01-10');
    expect((int) $capped->from->diffInDays($capped->to))->toBe(DashboardPeriod::MAX_CUSTOM_DAYS - 1);

    $invalid = DashboardPeriod::resolve($company, 'personalizado', '31/02/2027', '2027-01-10');
    expect($invalid->key)->toBe(DashboardPeriod::DEFAULT);
});

it('exports a widget as csv with the same permission, neutralizing formulas', function () {
    $company = Company::factory()->create();
    $board = kanbanBoardFor($company, []);
    dashCard($board, '=HYPERLINK("x")', '2027-01-01');
    $member = userWithPermissions($company, ['kanban' => ['view']]);
    $this->actingAs($member)->get(route('widgets.index'));

    $response = $this->get(route('widgets.export', ['widget' => 'activities_overdue']));
    $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($response->getContent())
        ->toStartWith("\xEF\xBB\xBF")
        ->toContain('Indicador')
        ->toContain("'=HYPERLINK")
        ->not->toContain(';=HYPERLINK');

    $quotes = $this->get(route('widgets.export', ['widget' => 'quotes_awaiting']));
    $quotes->assertForbidden();

    $this->get(route('widgets.export', ['widget' => 'nao_existe']))->assertNotFound();
});

it('gives a user with no module only the alerts widget', function () {
    $company = Company::factory()->create();
    $bare = userWithPermissions($company, []);

    $this->actingAs($bare)->get(route('widgets.index'))->assertOk();

    expect(layoutKeys($bare))->toBe(['alerts']);
});

it('lists only the catalog widgets in the library, without the ones already in the layout', function () {
    $company = Company::factory()->create();
    kanbanBoardFor($company, ['Um']);
    $member = userWithPermissions($company, ['kanban' => ['view']]);

    $this->actingAs($member)->get(route('widgets.index'))
        ->assertOk()
        ->assertSee('Atividades concluídas por pessoa')
        ->assertDontSee('Editais pendentes');
});

/**
 * Acesso aos dados de um widget sem passar pela tela, com o mesmo usuário e o mesmo período.
 */
class WidgetTestHelper
{
    public function __construct(private readonly User $user) {}

    /**
     * @return array{kind: string, items: list<array<string, mixed>>, note: string|null}
     */
    public function data(string $key, string $period): array
    {
        return app(WidgetData::class)->for(
            $this->user,
            $key,
            DashboardPeriod::resolve($this->user->company, $period),
        );
    }
}
