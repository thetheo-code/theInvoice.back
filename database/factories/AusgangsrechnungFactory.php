<?php

namespace Database\Factories;

use App\Models\Ausgangsrechnung;
use App\Models\Company;
use App\Models\Kontakt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ausgangsrechnung>
 */
class AusgangsrechnungFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'kontakt_id' => fn (array $attributes) => Kontakt::factory()->create(['company_id' => $attributes['company_id']])->id,
            'rechnungsnummer' => 'RE2026-'.fake()->unique()->numberBetween(1000, 99999),
            'rechnungsdatum' => '2026-12-01',
            'leistungsdatum_von' => '2026-12-01',
            'faelligkeitsdatum' => '2026-12-15',
        ];
    }
}
