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
            'kontaktnummer' => fake()->unique()->numerify('K-####'),
            'firmenname' => fake()->company(),
            'strasse' => fake()->streetAddress(),
            'plz' => fake()->postcode(),
            'ort' => fake()->city(),
        ];
    }
}
