<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * UTILISATEUR du MLD (docs/correspondance-mld.md) : table users du starter kit, `pseudo` à la place de `name`.
 *
 * @property int $id
 * @property string $pseudo
 * @property string $email
 * @property string|null $github_id
 * @property string|null $password
 * @property Role $role
 * @property Carbon|null $suspendu_le
 * @property Carbon|null $derniere_connexion_le
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
// role, suspendu_le et github_id hors de #[Fillable] : un formulaire ne doit jamais pouvoir faire d'un membre
// un admin, ni le relier au compte GitHub de quelqu'un d'autre. github_id s'affecte à la main (forceFill).
#[Fillable(['pseudo', 'email', 'password'])]
// #[Hidden] : jamais dans le JSON si on transformait le modèle en tableau (on passe de toute façon par une Resource).
#[Hidden(['password', 'github_id', 'remember_token'])]
// Authenticatable : le modèle de base de Laravel pour un compte qui se connecte. « implements » : User promet
// d'avoir les méthodes que Filament demande (canAccessPanel, getFilamentName).
class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory; // HasApiTokens : createToken() et tokens(), les jetons Sanctum (Bearer)

    /**
     * Valeur par défaut côté modèle aussi (la base pose « membre ») : sans elle, un compte tout juste créé
     * aurait role = null tant qu'on ne relit pas la ligne.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['role' => 'membre'];

    /**
     * Les conversions : « hashed » hache le mot de passe à l'écriture (jamais en clair en base), role devient l'enum.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'suspendu_le' => 'datetime',
            'derniere_connexion_le' => 'datetime',
        ];
    }

    /* ========== Rôle et accès ========== */

    /**
     * La seule définition de l'admin, réutilisée par l'API (Gates, Policies) et par Filament (canAccessPanel).
     */
    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /**
     * Filament (back-office /admin) : réservé à l'admin, avec la même définition que l'API. Un admin
     * suspendu n'entre pas non plus. Sans cette méthode, Filament refuse tout le monde en production.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && ! $this->estSuspendu();
    }

    /** Filament cherche une colonne « name » ; chez nous c'est le pseudo (MLD). */
    public function getFilamentName(): string
    {
        return $this->pseudo;
    }

    public function estSuspendu(): bool
    {
        return $this->suspendu_le !== null;
    }

    /* ========== Actions de l'administrateur (back-office) ========== */

    /**
     * A2 : suspendre. Dater suffit pour refuser les prochaines connexions (VerifierIdentifiants, GitHub) ;
     * on coupe aussi ce qui est déjà ouvert : ses jetons et ses sessions en base (SESSION_DRIVER=database).
     * Sinon un membre déjà connecté continuerait comme si de rien n'était.
     */
    public function suspendre(): void
    {
        // forceFill : remplit même une colonne hors de #[Fillable] (on sait ce qu'on fait ici) ; save : écrit en base.
        $this->forceFill(['suspendu_le' => now()])->save();
        $this->tokens()->delete();
        // DB::table : une requête directe sur une table sans modèle (sessions n'en a pas).
        DB::table('sessions')->where('user_id', $this->id)->delete();
    }

    /** A2 : rétablir. Le membre se reconnecte normalement. */
    public function retablir(): void
    {
        $this->forceFill(['suspendu_le' => null])->save();
    }

    /** A3 : promouvoir administrateur. role n'est pas dans #[Fillable] : on l'affecte à la main. */
    public function promouvoir(): void
    {
        $this->forceFill(['role' => Role::Admin])->save();
    }

    /* ========== Ce que le membre enregistre ==========
     * Supprimer le compte efface tout cela (règle 19) : les clés étrangères sont en cascadeOnDelete dans les
     * migrations, la base s'en charge.
     */

    /** @return HasMany<MarquePage, $this> */
    public function marquePages(): HasMany
    {
        return $this->hasMany(MarquePage::class);
    }

    /** @return HasMany<Collection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(Collection::class);
    }

    /** @return HasMany<Annotation, $this> */
    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class);
    }

    /**
     * Les pages sur lesquelles le membre a voté, par la table pivot votes (clé composée, règle 10).
     * Voter : $user->pagesVotees()->attach($adresse->id, ['valeur' => 1]).
     *
     * created_at n'est pas dans withPivot : s'il y était, Laravel daterait la ligne lui-même avec les
     * colonnes de User (created_at ET updated_at), et votes n'a pas d'updated_at. La base le remplit.
     *
     * @return BelongsToMany<Adresse, $this, Vote, 'vote'>
     */
    public function pagesVotees(): BelongsToMany
    {
        return $this->belongsToMany(Adresse::class, 'votes')
            ->using(Vote::class)
            ->as('vote')
            ->withPivot('valeur');
    }

    /**
     * Les mêmes votes, lus un par un avec leur date (mes votes, export M11) : pagesVotees() ne la charge pas.
     *
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /** @return HasMany<LienCourt, $this> */
    public function liensCourts(): HasMany
    {
        return $this->hasMany(LienCourt::class);
    }

    /** @return HasMany<Recherche, $this> */
    public function recherches(): HasMany
    {
        return $this->hasMany(Recherche::class);
    }

    /**
     * Ses signalements restent si le compte est supprimé, sans auteur (règle 19).
     *
     * @return HasMany<Signalement, $this>
     */
    public function signalements(): HasMany
    {
        // Deuxième argument : le nom de la clé étrangère, car ce n'est pas user_id, celui que Laravel devinerait.
        return $this->hasMany(Signalement::class, 'auteur_id');
    }
}
