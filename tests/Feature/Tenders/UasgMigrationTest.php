<?php

use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A01: a migration copia a UASG do órgão para cada edital antes de remover a coluna, e reverte.
 */
function uasgMigration()
{
    return require database_path('migrations/2026_12_07_000001_move_uasg_from_public_bodies_to_tenders.php');
}

it('copies the body UASG into each tender before dropping it and restores it on down()', function () {
    $company = Company::factory()->create();
    $migration = uasgMigration();

    $migration->down();
    expect(Schema::hasColumn('public_bodies', 'uasg'))->toBeTrue()->and(Schema::hasColumn('tenders', 'uasg'))->toBeFalse();

    $now = now();
    $bodyId = DB::table('public_bodies')->insertGetId(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Órgão', 'buying_unit' => 'U', 'uasg' => '123456', 'created_at' => $now, 'updated_at' => $now]);
    DB::table('tenders')->insert(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'public_body_id' => $bodyId, 'number' => 'PE 1/2026', 'session_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

    $migration->up();

    expect(Schema::hasColumn('public_bodies', 'uasg'))->toBeFalse()->and(Schema::hasColumn('public_bodies', 'buying_unit'))->toBeFalse()
        ->and(DB::table('tenders')->value('uasg'))->toBe('123456');

    $migration->down();
    expect(DB::table('public_bodies')->value('uasg'))->toBe('123456');

    $migration->up();
    expect(DB::table('tenders')->value('uasg'))->toBe('123456');
});

/**
 * Esquema antigo (como estava antes da migration), com duas UASGs para o mesmo órgão e um edital em cada.
 */
function oldSchemaWithTwoUasgs(): array
{
    $company = Company::factory()->create();
    $other = Company::factory()->create();
    uasgMigration()->down();

    $now = now();
    $body = fn (Company $c, string $name, string $uasg) => DB::table('public_bodies')->insertGetId(['uuid' => (string) Str::uuid(), 'company_id' => $c->id, 'name' => $name, 'buying_unit' => 'U', 'uasg' => $uasg, 'created_at' => $now, 'updated_at' => $now]);
    $tender = fn (Company $c, int $bodyId, string $number) => DB::table('tenders')->insert(['uuid' => (string) Str::uuid(), 'company_id' => $c->id, 'public_body_id' => $bodyId, 'number' => $number, 'session_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

    $a = $body($company, 'Prefeitura de Alfa', '111111');
    $b = $body($company, ' prefeitura de alfa ', '222222');
    $c = $body($company, 'Prefeitura de Beta', '333333');
    $d = $body($other, 'Prefeitura de Alfa', '111111');
    $tender($company, $a, 'PE 1/2026');
    $tender($company, $b, 'PE 2/2026');
    $tender($other, $d, 'PE 3/2026');

    return [$company, $other, $a, $b, $c, $d];
}

it('renames same-name bodies of one company with the UASG before dropping it, and makes the name unique (REV10-04)', function () {
    [$company, $other, $a, $b, $c, $d] = oldSchemaWithTwoUasgs();

    uasgMigration()->up();

    $names = DB::table('public_bodies')->pluck('name', 'id');
    expect($names[$a])->toBe('Prefeitura de Alfa (UASG 111111)')->and($names[$b])->toBe('prefeitura de alfa (UASG 222222)')
        ->and($names[$c])->toBe('Prefeitura de Beta')->and($names[$d])->toBe('Prefeitura de Alfa')
        ->and(DB::table('tenders')->orderBy('number')->pluck('uasg')->all())->toBe(['111111', '222222', '111111']);

    $unique = collect(Schema::getIndexes('public_bodies'))->first(fn ($i) => $i['columns'] === ['company_id', 'name']);
    expect($unique['unique'])->toBeTrue();
    expect(fn () => DB::table('public_bodies')->insert(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Prefeitura de Beta', 'created_at' => now(), 'updated_at' => now()]))->toThrow(QueryException::class);
});

it('can run again after a partial failure and twice in a row without error (REV10-03)', function () {
    [, , , , , $d] = oldSchemaWithTwoUasgs();

    // Falha no meio (MySQL não desfaz DDL): a coluna nova já existe e o órgão ainda tem as dele.
    Schema::table('tenders', fn ($table) => $table->char('uasg', 6)->nullable());

    uasgMigration()->up();
    uasgMigration()->up();

    expect(Schema::hasColumn('public_bodies', 'uasg'))->toBeFalse()->and(DB::table('tenders')->whereNull('uasg')->count())->toBe(0)
        ->and(DB::table('tenders')->orderBy('number')->pluck('uasg')->all())->toBe(['111111', '222222', '111111']);

    uasgMigration()->down();
    uasgMigration()->down();
    uasgMigration()->up();

    expect(Schema::hasColumn('tenders', 'uasg'))->toBeTrue()->and(Schema::hasColumn('public_bodies', 'uasg'))->toBeFalse();
});
