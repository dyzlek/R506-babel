<?php

namespace App\Babel;

use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\MarquePage;
use App\Models\Recherche;
use App\Models\User;
use App\Models\Vote;

/**
 * M11 · règle 20 : tout ce que le membre a enregistré, dans un fichier au format commun (schéma ExportCompte
 * du contrat, que FormatExport vérifie à l'import). Le profil sans le mot de passe, même haché, et chaque
 * adresse avec sa bibliothèque : une adresse ne veut rien dire sans elle (chaque clé donne d'autres textes).
 */
final class ExportCompte
{
    /** @return array<string, mixed> */
    public function pour(User $membre): array
    {
        // Tout est chargé en une fois, relations comprises (with) : quelques requêtes, pas une par ligne.
        $membre->load([
            'marquePages.adresse.bibliotheque',
            'collections.pages.bibliotheque',
            'annotations.adresse.bibliotheque',
            'votes.adresse.bibliotheque',
            'recherches',
            'liensCourts.adresse.bibliotheque',
        ]);

        // Un lien court désigne une collection par sa place dans ce fichier : notre id ne voudrait rien dire
        // dans une autre bibliothèque. [id de la collection => sa place, à partir de 0]
        $places = $membre->collections->pluck('id')->flip();

        return [
            'format' => FormatExport::VERSION,
            'exporte_le' => now()->toIso8601String(),
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'profil' => [
                'pseudo' => $membre->pseudo,
                'email' => $membre->email,
                'cree_le' => $membre->created_at?->toIso8601String(),
            ],
            'marque_pages' => $membre->marquePages->map(fn (MarquePage $m) => [
                ...$m->adresse->designation(),
                'titre' => $m->titre,
                'cree_le' => $m->created_at?->toIso8601String(),
            ])->all(),
            'collections' => $membre->collections->map(fn (Collection $c) => [
                'nom' => $c->nom,
                'description' => $c->description ?? '',
                'est_publique' => $c->est_publique,
                'pages' => $c->pages->map(fn (Adresse $a) => [
                    'position' => $a->rangement->position,
                    ...$a->designation(),
                ])->all(),
                'cree_le' => $c->created_at?->toIso8601String(),
            ])->all(),
            'annotations' => $membre->annotations->map(fn (Annotation $a) => [
                ...$a->adresse->designation(),
                'contenu' => $a->contenu,
                'est_publique' => $a->est_publique,
                'cree_le' => $a->created_at?->toIso8601String(),
                'maj_le' => $a->updated_at?->toIso8601String(),
            ])->all(),
            'votes' => $membre->votes->map(fn (Vote $v) => [
                ...$v->adresse->designation(),
                'valeur' => $v->valeur,
                'cree_le' => $v->created_at?->toIso8601String(),
            ])->all(),
            'recherches' => $membre->recherches->map(fn (Recherche $r) => [
                'texte' => $r->texte,
                'mode' => $r->mode->value,
                'portee' => $r->portee->value,
                'cree_le' => $r->created_at?->toIso8601String(),
            ])->all(),
            'liens_courts' => $membre->liensCourts
                // Un lien vers la collection d'un AUTRE membre n'a pas de place dans ce fichier : le format
                // commun ne peut pas le décrire, et cette collection n'est pas une donnée du membre.
                ->filter(fn (LienCourt $l) => $l->adresse !== null || $places->has($l->collection_id))
                ->map(fn (LienCourt $l) => [
                    'slug' => $l->slug,
                    'cible' => $l->adresse !== null
                        ? ['type' => 'adresse', ...$l->adresse->designation()]
                        : ['type' => 'collection', 'collection' => $places->get($l->collection_id)],
                    'passage' => $l->passage,
                    'visites' => $l->visites,
                    'expire_le' => $l->expire_le?->toIso8601String(),
                    'cree_le' => $l->created_at?->toIso8601String(),
                ])->values()->all(), // values : après filter(), les clés ont des trous et le JSON serait un objet
        ];
    }
}
