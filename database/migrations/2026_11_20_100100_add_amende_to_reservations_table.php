<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Amende calculée au retour : jours de retard x tarif journalier + forfait matériel endommagé (FCFA).
return new class extends Migration {
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->unsignedSmallInteger('jours_retard')->default(0)->after('note_retour');
            $table->unsignedInteger('amende')->default(0)->after('jours_retard');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['jours_retard', 'amende']);
        });
    }
};
