<?php

namespace App\Console\Commands;

use App\Babel\Contrat;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A3 : le premier administrateur, sur un serveur neuf. Les suivants sont promus depuis le back-office (Comptes),
 * mais il faut bien un premier admin pour y entrer ; le seeder en crée un avec le mot de passe « password »,
 * bon pour les tests, jamais pour un serveur ouvert.
 *
 * - email déjà inscrit : le compte est promu (son mot de passe ne change pas) ;
 * - sinon le compte est créé, avec les mêmes règles que l'inscription (pseudo, email, 8 caractères au moins).
 *
 * Le mot de passe est demandé sans écho, deux fois, et jamais passé en argument : un argument reste dans
 * l'historique du terminal et se voit dans la liste des processus.
 */
// {email} : un argument obligatoire ; {--pseudo=} : une option facultative avec une valeur.
// Exemple : php artisan babel:admin moi@exemple.fr --pseudo=moi
#[Signature('babel:admin {email : L\'email du compte} {--pseudo= : Le pseudo, si le compte est à créer}')]
#[Description('Crée le premier administrateur, ou promeut un compte existant')]
class CreerAdministrateur extends Command
{
    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));

        $compte = User::query()->where('email', $email)->first();
        if ($compte !== null) {
            $compte->promouvoir();
            $this->info("« {$compte->pseudo} » est maintenant administrateur.");
            if ($compte->estSuspendu()) {
                $this->warn('Ce compte est suspendu : il n\'entrera pas dans /admin tant qu\'il n\'est pas rétabli.');
            }

            return self::SUCCESS;
        }

        // ?: : la valeur de gauche si elle n'est pas vide, sinon celle de droite (ici, ce qui précède le @).
        $pseudo = (string) ($this->option('pseudo') ?: Str::before($email, '@'));
        // secret() : demande une saisie au clavier sans l'afficher.
        $motDePasse = (string) $this->secret('Mot de passe ('.Contrat::MOT_DE_PASSE_MIN.' caractères au moins)');
        if ($motDePasse !== (string) $this->secret('Le même, une seconde fois')) {
            $this->error('Les deux mots de passe sont différents. Rien n\'a été créé.');

            return self::FAILURE;
        }

        // Validator::make(données, règles) : les mêmes règles qu'une FormRequest, hors d'une requête HTTP.
        $validation = Validator::make(
            ['pseudo' => $pseudo, 'email' => $email, 'mot_de_passe' => $motDePasse],
            [
                'pseudo' => ['required', 'string', 'max:'.Contrat::PSEUDO_MAX, Rule::unique('users', 'pseudo')],
                'email' => ['required', 'string', 'email', 'max:255'],
                'mot_de_passe' => ['required', 'string', 'min:'.Contrat::MOT_DE_PASSE_MIN],
            ],
        );
        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }

        // create : insère la ligne ; le mot de passe est haché par le cast « hashed » de User.
        $admin = User::query()->create(['pseudo' => $pseudo, 'email' => $email, 'password' => $motDePasse]);
        $admin->promouvoir();
        $this->info("Administrateur « {$pseudo} » créé. Le back-office est sur /admin.");

        return self::SUCCESS;
    }
}
