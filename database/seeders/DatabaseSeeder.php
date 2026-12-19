<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'dev'])) {
            return;
        }

        User::updateOrCreate(
            ['email' => 'test@test.de'],
            ['name' => 'Test User', 'password' => 'password'],
        );
    }
}
