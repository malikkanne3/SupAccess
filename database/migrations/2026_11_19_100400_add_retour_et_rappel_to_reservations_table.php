<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// État du matériel au retour (BON, ABIME, EN_PANNE) + date du rappel automatique envoyé avant l'échéance.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('etat_retour', 12)->nullable()->after('rendu_at');
            $table->string('note_retour', 250)->nullable()->after('etat_retour');
            $table->timestamp('rappel_veille_at')->nullable()->after('alerte_admin_at');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['etat_retour', 'note_retour', 'rappel_veille_at']);
        });
    }
};
