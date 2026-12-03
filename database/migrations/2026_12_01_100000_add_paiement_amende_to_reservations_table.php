<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Paiement des amendes : une amende (> 0) sans date de paiement est « impayée » et bloque les nouvelles réservations.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('amende_payee_at')->nullable()->after('amende');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('amende_payee_at');
        });
    }
};
