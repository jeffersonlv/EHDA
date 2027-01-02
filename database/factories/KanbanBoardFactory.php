<?php

namespace Database\Factories;

use App\Enums\KanbanTone;
use App\Models\Company;
use App\Models\KanbanBoard;
use App\Models\KanbanColumn;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Quadro com as colunas "A fazer" e "Concluído".
 *
 * @extends Factory<KanbanBoard>
 */
class KanbanBoardFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Quadro '.fake()->unique()->numerify('####'),
            'is_private' => false,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (KanbanBoard $board) {
            foreach (['A fazer', 'Concluído'] as $i => $name) {
                $column = new KanbanColumn(['name' => $name, 'tone' => KanbanTone::Neutral, 'is_done' => $i === 1]);
                $column->forceFill(['company_id' => $board->company_id, 'kanban_board_id' => $board->getKey(), 'position' => $i + 1])->save();
            }
        });
    }
}
