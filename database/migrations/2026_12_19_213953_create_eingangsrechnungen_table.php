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
        Schema::create('eingangsrechnungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kontakt_id')->constrained('kontakte')->restrictOnDelete();
            $table->decimal('betrag', 10, 2);
            $table->decimal('steuersatz', 5, 2)->default(19);
            $table->decimal('vorsteuer_betrag', 10, 2)->default(0);
            $table->date('eingangsdatum');
            $table->date('zahldatum')->nullable();
            $table->text('notizen')->nullable();
            $table->string('pdf_pfad');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eingangsrechnungen');
    }
};
