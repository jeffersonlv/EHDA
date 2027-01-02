<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kanban da empresa (ADR-0030): quadros, colunas, cartões, subtarefas, membros, responsáveis e histórico.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kanban_boards', function (Blueprint $table) {
            $this->companyKeys($table);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->boolean('is_private')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'name']);
        });

        Schema::create('kanban_board_members', function (Blueprint $table) {
            $table->foreignId('kanban_board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['kanban_board_id', 'user_id']);
        });

        Schema::create('kanban_columns', function (Blueprint $table) {
            $this->companyKeys($table);
            $table->foreignId('kanban_board_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('tone', 20);
            $table->unsignedSmallInteger('card_limit')->nullable();
            // Cartão que entra aqui fica concluído; ao sair, volta a ficar em aberto.
            $table->boolean('is_done')->default(false);
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->index(['kanban_board_id', 'position']);
        });

        Schema::create('kanban_cards', function (Blueprint $table) {
            $this->companyKeys($table);
            $table->foreignId('kanban_board_id')->constrained()->cascadeOnDelete();
            // Coluna com cartões não é excluída (KanbanColumn::deletionBlockers). O cascade só serve à exclusão do quadro.
            $table->foreignId('kanban_column_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('priority', 20);
            $table->date('due_date')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->index(['kanban_column_id', 'position']);
        });

        Schema::create('kanban_card_assignees', function (Blueprint $table) {
            $table->foreignId('kanban_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['kanban_card_id', 'user_id']);
        });

        Schema::create('kanban_subtasks', function (Blueprint $table) {
            $this->companyKeys($table);
            $table->foreignId('kanban_card_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('kanban_activities', function (Blueprint $table) {
            $this->companyKeys($table);
            $table->foreignId('kanban_board_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->json('meta');
            $table->timestamp('created_at');
            $table->index(['kanban_board_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['kanban_activities', 'kanban_subtasks', 'kanban_card_assignees', 'kanban_cards', 'kanban_columns', 'kanban_board_members', 'kanban_boards'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function companyKeys(Blueprint $table): void
    {
        $table->id();
        $table->uuid('uuid')->unique();
        $table->foreignId('company_id')->constrained()->cascadeOnDelete();
    }
};
