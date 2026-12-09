<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A06: preço de lista por plano e ciclo, editável pelo admin da plataforma. Começa com os valores do A04
 * (config/finance.php). Preço novo vale só para assinaturas criadas depois; as atuais mantêm o valor contratado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_prices', function (Blueprint $table) {
            $table->id();
            $table->string('plan', 16);
            $table->string('cycle', 16);
            $table->unsignedInteger('amount_cents');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['plan', 'cycle']);
        });

        $now = now();

        foreach (config('finance.prices', []) as $plan => $cycles) {
            foreach ($cycles as $cycle => $amount) {
                DB::table('plan_prices')->insert([
                    'plan' => $plan,
                    'cycle' => $cycle,
                    'amount_cents' => (int) $amount,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_prices');
    }
};
