<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Double authentification de l'administrateur : code à 6 chiffres envoyé par e-mail (stocké haché, valable quelques minutes).
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('code_2fa', 64)->nullable();
            $table->timestamp('code_2fa_expire_at')->nullable();
            $table->timestamp('code_2fa_envoye_at')->nullable();
            $table->unsignedTinyInteger('code_2fa_essais')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['code_2fa', 'code_2fa_expire_at', 'code_2fa_envoye_at', 'code_2fa_essais']);
        });
    }
};
