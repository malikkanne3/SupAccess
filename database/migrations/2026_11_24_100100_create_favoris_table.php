<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Équipements favoris d'un demandeur.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('favoris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipement_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'equipement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favoris');
    }
};
