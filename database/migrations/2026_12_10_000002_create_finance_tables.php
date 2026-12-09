<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A06a: histórico de assinaturas (somente inclusão), pagamentos recebidos, saídas, regras de imposto
 * e fotografias mensais. Nenhuma dessas tabelas é editada depois de gravada (RF6, RF13).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('plan', 16)->nullable();
            $table->string('cycle', 16)->nullable();
            $table->unsignedInteger('amount_cents')->nullable();
            // MRR que a assinatura passa a contribuir depois deste evento (0 se não conta: teste, suspensa, cancelada, sem cobrança).
            $table->unsignedInteger('mrr_cents')->default(0);
            $table->string('source', 16);
            $table->string('stripe_event_id', 255)->nullable()->unique();
            $table->dateTime('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['subscription_id', 'occurred_at', 'id']);
            $table->index(['occurred_at']);
        });

        Schema::create('platform_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('fee_cents')->default(0);
            $table->unsignedInteger('net_cents');
            $table->dateTime('paid_at');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->string('source', 16)->default('manual');
            $table->string('stripe_invoice_id', 255)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['paid_at']);
        });

        Schema::create('platform_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('category', 16);
            $table->string('description', 255);
            $table->unsignedInteger('amount_cents');
            $table->date('incurred_on');
            $table->string('recurrence', 16)->default('once');
            $table->date('recurs_until')->nullable();
            $table->foreignId('adjusts_expense_id')->nullable()->constrained('platform_expenses')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['incurred_on']);
        });

        Schema::create('platform_tax_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('rate_bp');
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['effective_from']);
        });

        Schema::create('finance_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('month')->unique();
            $table->json('data');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_snapshots');
        Schema::dropIfExists('platform_tax_rules');
        Schema::dropIfExists('platform_expenses');
        Schema::dropIfExists('platform_payments');
        Schema::dropIfExists('subscription_events');
    }
};
