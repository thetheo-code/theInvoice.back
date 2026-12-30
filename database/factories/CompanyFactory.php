<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'firmenname' => fake()->company(),
            'inhaber_name' => fake()->name(),
            'strasse' => fake()->streetAddress(),
            'plz' => fake()->postcode(),
            'ort' => fake()->city(),
            'email' => fake()->safeEmail(),
            'steuernummer' => '12/345/67890',
            'bank_name' => fake()->company(),
            'iban' => fake()->iban('DE'),
            'bic' => fake()->swiftBicNumber(),
        ];
    }
}
