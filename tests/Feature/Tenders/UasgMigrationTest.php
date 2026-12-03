<?php

use App\Models\Company;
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
