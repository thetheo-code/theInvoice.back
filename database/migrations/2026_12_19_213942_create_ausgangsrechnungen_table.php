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
        Schema::create('ausgangsrechnungen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('kontakt_id')->constrained('kontakte')->restrictOnDelete();
            $table->string('rechnungsnummer');
            $table->date('rechnungsdatum');
            $table->date('leistungsdatum_von');
            $table->date('leistungsdatum_bis')->nullable();
            $table->date('faelligkeitsdatum');
            $table->decimal('netto_betrag', 10, 2)->default(0);
            $table->decimal('steuersatz', 5, 2)->default(19);
            $table->decimal('steuer_betrag', 10, 2)->default(0);
            $table->decimal('brutto_betrag', 10, 2)->default(0);
            $table->string('steuer_hinweis')->nullable();
            $table->string('waehrung', 3)->default('EUR');
            $table->enum('status', ['entwurf', 'versendet', 'bezahlt', 'ueberfaellig', 'storniert'])->default('entwurf');
            $table->date('bezahlt_am')->nullable();
            $table->string('pdf_pfad')->nullable();
            $table->text('notizen')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'rechnungsnummer']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ausgangsrechnungen');
    }
};
