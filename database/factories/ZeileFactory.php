<?php

namespace Database\Factories;

use App\Models\Ausgangsrechnung;
use App\Models\Zeile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Zeile>
 */
class ZeileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ausgangsrechnung_id' => Ausgangsrechnung::factory(),
            'titel' => fake()->words(3, true),
            'menge' => 1,
            'einzelpreis' => 100,
        ];
    }
}
