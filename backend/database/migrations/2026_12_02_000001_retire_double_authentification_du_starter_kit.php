<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le starter kit Livewire apportait la double authentification et les passkeys de Fortify, pour ses pages Blade.
 * Babel n'a pas ces pages (le front est en Angular, l'API ne prend que des jetons) : Fortify a été retiré, et ses
 * deux migrations avec. Une base neuve ne crée donc plus ces colonnes ; celle-ci nettoie une base créée avant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('passkeys');

        $colonnes = array_values(array_filter(
            ['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'],
            fn (string $colonne) => Schema::hasColumn('users', $colonne),
        ));
        if ($colonnes !== []) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($colonnes));
        }
    }

    public function down(): void
    {
        // Rien à remettre : ces colonnes et cette table ne servent plus.
    }
};
