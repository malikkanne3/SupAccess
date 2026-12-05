<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// equipements.code : identifiant court imprimé dans le QR code de l'étiquette (/scan/<code>).
// reservations.remis_at / remis_par : remise du matériel au demandeur, enregistrée par le gestionnaire.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('equipements', function (Blueprint $table) {
            $table->string('code', 12)->nullable()->unique()->after('nom');
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('remis_at')->nullable()->after('rendu_at');
            $table->unsignedBigInteger('remis_par')->nullable()->after('remis_at');
        });

        // Les équipements existants reçoivent leur code.
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        foreach (DB::table('equipements')->whereNull('code')->pluck('id') as $id) {
            do {
                $code = '';
                for ($i = 0; $i < 8; $i++) {
                    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
            } while (DB::table('equipements')->where('code', $code)->exists());
            DB::table('equipements')->where('id', $id)->update(['code' => $code]);
        }
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['remis_at', 'remis_par']);
        });
        Schema::table('equipements', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
