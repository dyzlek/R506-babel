<?php

namespace App\Babel;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ce que NOS membres ont laissé sur une page (la nôtre ou celle d'un pair), vu par un lecteur : un membre,
 * ou null pour un visiteur. Sert à GET /app/pages/{adresse} et aux votes : le score est calculé pareil.
 *
 * Lecture seule : on cherche l'adresse sans l'enregistrer. Une page dont personne n'a rien fait n'a pas de
 * ligne dans ADRESSE : score 0, ni vote, ni marque-page, ni annotation.
 */
final readonly class ContextePage
{
    private ?Adresse $page;

    public function __construct(
        public Bibliotheque $bibliotheque,
        public string $adresse,
        private ?User $lecteur,
    ) {
        $this->page = Adresse::query()->designant($bibliotheque, $adresse)->avecScore()->first();
    }

    public function score(): int
    {
        return $this->page?->score() ?? 0;
    }

    /** +1, −1, ou null : pas de vote, ou un visiteur. */
    public function monVote(): ?int
    {
        return $this->page === null || $this->lecteur === null ? null : Vote::query()
            ->where('user_id', $this->lecteur->id)
            ->where('adresse_id', $this->page->id)
            ->first()?->valeur;
    }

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
        return $this->page === null ? new Collection : Annotation::query()
            ->where('adresse_id', $this->page->id)
            ->visiblesPour($this->lecteur)
            ->with(['user', 'adresse.bibliotheque'])
            ->latest()
            ->latest('id')
            ->get();
    }
}
