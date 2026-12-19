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
        Schema::create('kontakte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->enum('typ', ['kunde', 'lieferant', 'beides'])->default('kunde');
            $table->string('kontaktnummer');
            $table->string('firmenname')->nullable();
            $table->string('ansprechpartner')->nullable();
            $table->string('strasse');
            $table->string('plz');
            $table->string('ort');
            $table->string('land')->default('DE');
            $table->string('email')->nullable();
            $table->string('telefon')->nullable();
            $table->text('notizen')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'kontaktnummer']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('kontakte');
    }
};
