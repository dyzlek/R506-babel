<?php

namespace App\Babel;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Collection; // une liste de modèles Eloquent (avec des méthodes en plus)

/**
 * Ce que NOS membres ont laissé sur une page (la nôtre ou celle d'un pair), vu par un lecteur : un membre,
 * ou null pour un visiteur. Sert à GET /app/pages/{adresse} et aux votes : le score est calculé pareil.
 *
 * Lecture seule : on cherche l'adresse sans l'enregistrer. Une page dont personne n'a rien fait n'a pas de
 * ligne dans ADRESSE : score 0, ni vote, ni marque-page, ni annotation.
 *
 * Exemple d'utilisation : $contexte = new ContextePage($bibliotheque, '0-w1-s1-v1:1', $membre);
 * puis $contexte->score(), $contexte->monVote(), $contexte->annotations()…
 */
final readonly class ContextePage
{
    // La ligne de la table adresses qui correspond à cette page, ou null si personne ne l'a jamais désignée.
    private ?Adresse $page;

    public function __construct(
        public Bibliotheque $bibliotheque, // la bibliothèque de la page (nous ou un pair)
        public string $adresse,            // l'adresse de la page
        private ?User $lecteur,            // qui regarde : un membre connecté, ou null pour un visiteur
    ) {
        // Une seule requête SQL : on cherche la ligne de cette adresse (scope « designant » du modèle Adresse)
        // et on calcule son score dans la même requête (scope « avecScore »). first() = la première ligne ou null.
        $this->page = Adresse::query()->designant($bibliotheque, $adresse)->avecScore()->first();
    }

    /** Le score de la page : votes + marque-pages. 0 si la page n'est pas en base. */
    public function score(): int
    {
        // « $this->page?->score() » : appelle score() seulement si $this->page n'est pas null ;
        // « ?? 0 » : si le résultat est null, on renvoie 0.
        return $this->page?->score() ?? 0;
    }

    /** +1, −1, ou null : pas de vote, ou un visiteur. */
    public function monVote(): ?int
    {
        // Pas de page en base ou pas de lecteur connecté : pas de vote possible, null.
        // Sinon : SELECT * FROM votes WHERE user_id = ? AND adresse_id = ? LIMIT 1, et on prend sa « valeur ».
        return $this->page === null || $this->lecteur === null ? null : Vote::query()
            ->where('user_id', $this->lecteur->id)
            ->where('adresse_id', $this->page->id)
            ->first()?->valeur;
    }

    /** Le marque-page que le lecteur a posé sur cette page, s'il en a posé un. */
    public function marquePage(): ?MarquePage
    {
        return $this->page === null || $this->lecteur === null ? null : MarquePage::query()
            ->where('user_id', $this->lecteur->id)
            ->where('adresse_id', $this->page->id)
            ->first();
    }

    /**
     * V14 : les annotations que ce lecteur peut voir, la plus récente d'abord.
     *
     * @return Collection<int, Annotation>
     */
    public function annotations(): Collection
    {
        // Pas de page en base : une liste vide (« new Collection »).
        return $this->page === null ? new Collection : Annotation::query()
            ->where('adresse_id', $this->page->id)
            ->visiblesPour($this->lecteur)            // scope du modèle : publiques et non masquées, ou les siennes
            ->with(['user', 'adresse.bibliotheque'])  // charge l'auteur et la bibliothèque en même temps (pas de N+1)
            ->latest()                                // ORDER BY created_at DESC : la plus récente d'abord
            ->latest('id')                            // à date égale, la plus grande id d'abord (ordre stable)
            ->get();                                  // exécute la requête et renvoie la liste
    }
}
