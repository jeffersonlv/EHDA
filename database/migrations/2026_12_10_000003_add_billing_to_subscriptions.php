<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A06a: valor, ciclo e modo de cobrança na assinatura. Assinaturas que já existem (A04a, sem valor) viram
 * "sem cobrança" (legado, decisão 1 do A06) e ganham o primeiro evento de histórico.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedInteger('amount_cents')->default(0)->after('source');
            $table->string('billing_cycle', 16)->default('monthly')->after('amount_cents');
            $table->char('currency', 3)->default('BRL')->after('billing_cycle');
            $table->string('billing_mode', 16)->default('charge')->after('currency');
            $table->string('exempt_reason', 255)->nullable()->after('billing_mode');
        });

        DB::table('subscriptions')->update([
            'billing_mode' => 'exempt',
            'exempt_reason' => 'Legado do A04a, sem cobrança definida',
        ]);

        $now = now();

        DB::table('subscriptions')->orderBy('id')->get()->each(function ($row) use ($now) {
            DB::table('subscription_events')->insert([
                'subscription_id' => $row->id,
                'company_id' => $row->company_id,
                'type' => 'started',
                'plan' => $row->plan,
                'cycle' => 'monthly',
                'amount_cents' => 0,
                'mrr_cents' => 0,
                'source' => $row->source,
                'occurred_at' => $row->created_at ?? $now,
                'created_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['amount_cents', 'billing_cycle', 'currency', 'billing_mode', 'exempt_reason']);
        });
    }
};
