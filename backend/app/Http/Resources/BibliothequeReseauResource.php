<?php

namespace App\Http\Resources;

use App\Enums\EtatBibliotheque;
use App\Models\Bibliotheque;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Schéma BibliothequeReseau du contrat : la vue publique d'A9. Ni URL ni compteur d'échecs : l'application web
 * passe toujours par notre serveur pour lire chez un pair, elle n'a pas à connaître son adresse.
 *
 * @property-read Bibliotheque $resource
 */
class BibliothequeReseauResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $locale = $this->resource->est_locale;

        // $this->resource : l'objet enveloppé (ici une Bibliotheque), passé à new BibliothequeReseauResource(...).
        return [
            'identifiant' => $this->resource->identifiant,
            'nom' => $this->resource->nom,
            // ?? '' : une chaîne vide si la description est null (le contrat veut toujours un texte).
            'description' => $this->resource->description ?? '',
            'est_locale' => $locale,
            // La nôtre est toujours en ligne : elle répond à cette requête.
            // condition ? a : b choisit l'un ou l'autre ; ->value lit le texte de l'enum (« en_ligne »…).
            'etat' => ($locale ? EtatBibliotheque::EnLigne : $this->resource->etat)->value,
            'dernier_contact_le' => $locale ? null : $this->resource->dernier_contact_le?->toIso8601String(),
            'cle_changee_le' => $this->resource->cle_changee_le?->toIso8601String(),
            'application_web' => $locale ? config('bibliotheque.application_web') : $this->resource->application_web,
        ];
    }
}
