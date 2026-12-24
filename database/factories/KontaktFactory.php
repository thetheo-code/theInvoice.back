<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Kontakt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Kontakt>
 */
class KontaktFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'kontaktnummer' => (string) fake()->unique()->numberBetween(1, 99999),
            'firmenname' => fake()->company(),
            'strasse' => fake()->streetAddress(),
            'plz' => fake()->postcode(),
            'ort' => fake()->city(),
        ];
    }
}
