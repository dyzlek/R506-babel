<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * BIBLIOTHEQUE (règles 5 et 6) : notre bibliothèque est une ligne comme les autres (est_locale),
 * une bibliothèque a un identifiant stable et une URL qui change. Aucune date de création au MLD.
 * Ni liste blanche ni liste noire : le réseau est ouvert.
 */
/*
 * Une migration décrit un changement du schéma de la base, en PHP. « php artisan migrate » lance up() pour
 * chaque migration pas encore passée, dans l'ordre des noms de fichiers (d'où la date au début) ;
 * « migrate:rollback » lance down(), qui défait up(). « return new class » : une classe sans nom, il n'en
 * faut qu'une par fichier.
 *
 * Dans Schema::create, chaque ligne $table->… est une colonne : id() la clé primaire auto-incrémentée,
 * string(nom, taille) un texte court, text un texte long, boolean, timestamp une date. nullable() : peut
 * rester vide ; default(x) : valeur si on n'en donne pas ; unique() : deux lignes ne peuvent pas avoir la
 * même valeur. Dans les autres migrations, foreignId('x_id')->constrained('xs') est une clé étrangère.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bibliotheques', function (Blueprint $table) {
            $table->id();
            $table->string('identifiant', 40)->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->string('url_actuelle');
            $table->boolean('est_locale')->default(false);
            $table->enum('etat', ['en_ligne', 'hors_ligne', 'inconnu'])->default('inconnu');
            $table->unsignedInteger('echecs_consecutifs')->default(0);
            $table->timestamp('dernier_contact_le')->nullable();
            $table->timestamp('vue_annuaire_le')->nullable();
            $table->char('empreinte_cle', 64)->nullable(); // seulement l'empreinte publiée (B6), jamais la clé
            $table->timestamp('cle_changee_le')->nullable();
        });

        // Règle 5 : une seule ligne est_locale à vrai. Index unique « partiel » : il ne porte que sur
        // les lignes où est_locale est vrai, donc deux lignes vraies se heurtent, les fausses jamais.
        // Le schema builder de Laravel ne sait pas écrire le WHERE d'un index : SQL à la main
        // (accepté par SQLite et PostgreSQL ; MySQL n'a pas d'index partiel).
        DB::statement('CREATE UNIQUE INDEX bibliotheques_une_seule_locale ON bibliotheques (est_locale) WHERE est_locale');
    }

    public function down(): void
    {
        Schema::dropIfExists('bibliotheques');
    }
};
