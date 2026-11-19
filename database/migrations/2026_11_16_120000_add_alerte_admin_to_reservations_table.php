<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Date d'envoi de l'alerte « non rendu après 3 jours » à l'administration : une seule alerte par réservation.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('alerte_admin_at')->nullable()->after('rendu_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn('alerte_admin_at');
        });
    }
};
