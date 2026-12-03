<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Liste d'attente : « prévenez-moi quand cet équipement se libère sur cette période ».
return new class extends Migration {
    public function up(): void
    {
        Schema::create('attentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipement_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantite')->default(1);
            $table->dateTime('date_debut');
            $table->dateTime('date_fin');
            $table->timestamp('notifie_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attentes');
    }
};
