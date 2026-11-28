<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\Company;
use App\Models\Document;
use Database\Seeders\DemoPdf;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documento geral com um PDF mínimo gravado no disco "local" (use Storage::fake nos testes).
 *
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'tender_id' => null,
            'type' => DocumentType::TaxCertificate,
            'name' => 'Certidão '.fake()->unique()->numerify('####'),
            'valid_until' => now()->addDays(120)->toDateString(),
            'original_name' => 'certidao.pdf',
            'path' => function (array $attributes) {
                $company = Company::query()->findOrFail($attributes['company_id']);
                $path = $company->storagePath().'/documents/'.Str::uuid().'.pdf';
                Storage::disk('local')->put($path, DemoPdf::make($attributes['name']));

                return $path;
            },
            'size' => fn (array $attributes) => (int) Storage::disk('local')->size($attributes['path']),
        ];
    }

    public function expired(): static
    {
        return $this->state(['valid_until' => now()->subDays(10)->toDateString()]);
    }

    public function expiring(): static
    {
        return $this->state(['valid_until' => now()->addDays(10)->toDateString()]);
    }

    public function indefinite(): static
    {
        return $this->state(['valid_until' => null]);
    }
}
