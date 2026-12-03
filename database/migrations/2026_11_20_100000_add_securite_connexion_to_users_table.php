<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// tentatives_echouees / bloque_at : blocage du compte après 5 échecs (déblocage par réinitialisation du mot de passe).
// session_token / derniere_activite_at : une seule session active par compte.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('tentatives_echouees')->default(0)->after('created_by');
            $table->timestamp('bloque_at')->nullable()->after('tentatives_echouees');
            $table->string('session_token', 64)->nullable()->after('bloque_at');
            $table->timestamp('derniere_activite_at')->nullable()->after('session_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['tentatives_echouees', 'bloque_at', 'session_token', 'derniere_activite_at']);
        });
    }
};
