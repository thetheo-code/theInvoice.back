<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('zeilen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ausgangsrechnung_id')->constrained('ausgangsrechnungen')->cascadeOnDelete();
            $table->string('titel');
            $table->text('beschreibung')->nullable();
            $table->decimal('menge', 10, 2);
            $table->enum('typ', ['stunden', 'anzahl', 'pauschal', 'tage'])->default('stunden');
            $table->decimal('einzelpreis', 10, 2);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('zeilen');
    }
};
