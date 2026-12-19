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
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('firmenname');
            $table->string('inhaber_name');
            $table->string('strasse');
            $table->string('plz');
            $table->string('ort');
            $table->string('land')->default('DE');
            $table->string('email');
            $table->string('telefon')->nullable();
            $table->string('website')->nullable();
            $table->string('steuernummer')->nullable();
            $table->string('ustid')->nullable();
            $table->boolean('kleinunternehmer')->default(false);
            $table->string('bank_name');
            $table->string('iban');
            $table->string('bic');
            $table->string('rechnungsnummer_praefix')->default('RE-');
            $table->unsignedInteger('naechste_rechnungsnummer')->default(1);
            $table->unsignedSmallInteger('zahlungsziel_tage')->default(14);
            $table->text('standard_zahlungsbedingungen')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
