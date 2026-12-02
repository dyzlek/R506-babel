<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * email_verified_at venait du starter kit. Le cahier des charges écarte la vérification de l'email : la colonne
 * ne servait à rien. Une base neuve ne la crée plus ; celle-ci la retire d'une base créée avant.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('email_verified_at'));
        }
    }

    public function down(): void
    {
        // Rien à remettre : la colonne ne sert plus.
    }
};
