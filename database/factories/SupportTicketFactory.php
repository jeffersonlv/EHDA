<?php

namespace Database\Factories;

use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    public function definition(): array
    {
        return [
            'subject' => 'Chamado '.fake()->unique()->numerify('####'),
            'status' => SupportTicketStatus::Open,
            'last_message_at' => now(),
        ];
    }

    public function by(User $user): static
    {
        return $this->state(['company_id' => $user->company_id, 'user_id' => $user->getKey()]);
    }
}
