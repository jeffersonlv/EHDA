<?php

namespace Database\Factories;

use App\Enums\TenderStatus;
use App\Models\Company;
use App\Models\PublicBody;
use App\Models\Tender;
use App\Models\TenderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Edital com órgão da mesma empresa. O status é gravado direto (factory), coerente com o
 * estado escolhido; o código de produção só usa o TenderStatusUpdater.
 *
 * @extends Factory<Tender>
 */
class TenderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'public_body_id' => fn (array $attributes) => PublicBody::factory()->create(['company_id' => $attributes['company_id']])->getKey(),
            'number' => 'PE '.fake()->unique()->numerify('###/2026'),
            'uasg' => fake()->numerify('######'),
            'object' => 'Aquisição de '.fake()->words(3, true),
            'portal' => 'Compras públicas (eletrônico)',
            'session_at' => now('UTC')->addDays(10)->startOfHour(),
            'clarification' => null,
            'status' => TenderStatus::Scheduled,
            'status_pending' => false,
            'created_by' => null,
        ];
    }

    public function forPublicBody(PublicBody $publicBody): static
    {
        return $this->state(['company_id' => $publicBody->company_id, 'public_body_id' => $publicBody->getKey()]);
    }

    /**
     * Agendado, sessão daqui a N dias.
     */
    public function scheduled(int $days = 10): static
    {
        return $this->state(['session_at' => now('UTC')->addDays($days)->startOfHour(), 'status' => TenderStatus::Scheduled, 'status_pending' => false]);
    }

    /**
     * Sessão no passado e já marcado como pendente.
     */
    public function pendingSession(int $daysAgo = 3): static
    {
        return $this->state(['session_at' => now('UTC')->subDays($daysAgo)->startOfHour(), 'status' => TenderStatus::Pending, 'status_pending' => true]);
    }

    /**
     * Cria N itens pendentes numerados de 1 a N.
     */
    public function withItems(int $count = 3): static
    {
        return $this->afterCreating(function (Tender $tender) use ($count) {
            for ($i = 1; $i <= $count; $i++) {
                TenderItem::factory()->forTender($tender)->create(['number' => $i]);
            }
        });
    }
}
