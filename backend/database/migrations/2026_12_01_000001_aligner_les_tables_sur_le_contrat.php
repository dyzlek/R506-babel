<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ce que le contrat d'API commun (v1.1.0) demande à la base en plus du MLD.
 *
 * Une nouvelle migration, et pas une retouche des anciennes : celles-ci ont déjà tourné chez nous, Laravel
 * ne les rejouerait pas.
 */
return new class extends Migration
{
    /** Les trois contenus que l'import recrée (M12, règle 20). */
    private const IMPORTES = ['marque_pages', 'collection_pages', 'annotations'];

    public function up(): void
    {
        // « a_convertir » : l'adresse vient d'un import et désigne encore l'ancienne bibliothèque. La marque est
        // sur le contenu et pas sur ADRESSE, que tous les membres partagent : l'un a pu importer cette page, un
        // autre la garder exprès chez un pair (M13), et celle-là ne doit jamais être convertie.
        foreach (self::IMPORTES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('a_convertir')->default(false);
            });
        }

        // L'adresse publique de l'application web d'un pair, s'il en a une (V16, V21).
        Schema::table('bibliotheques', function (Blueprint $table) {
            $table->string('application_web')->nullable();
        });

        // Le contrat garde aussi les recherches en mode « page » (le MLD n'avait que exact et bruit).
        // Sous SQLite, change() reconstruit la table et oublie les CHECK des autres colonnes : on redéclare
        // aussi portee, sinon elle accepterait n'importe quelle valeur.
        Schema::table('recherches', function (Blueprint $table) {
            $table->enum('mode', ['exact', 'bruit', 'page'])->change();
            $table->enum('portee', ['locale', 'reseau'])->change();
        });
    }

    public function down(): void
    {
        // Les recherches en mode « page » n'ont pas de place dans l'ancienne table : on les retire d'abord.
        DB::table('recherches')->where('mode', 'page')->delete();

        Schema::table('recherches', function (Blueprint $table) {
            $table->enum('mode', ['exact', 'bruit'])->change();
            $table->enum('portee', ['locale', 'reseau'])->change();
        });

        Schema::table('bibliotheques', function (Blueprint $table) {
            $table->dropColumn('application_web');
        });

        foreach (self::IMPORTES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('a_convertir');
            });
        }
    }
};
