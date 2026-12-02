<?php

namespace App\Reseau;

use App\Babel\Contrat;
use App\Babel\PageDesignee;
use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;

/**
 * Lire des pages d'ici ou d'ailleurs, en un minimum d'appels : nos pages avec le moteur, celles d'un pair avec
 * POST /lectures chez lui, 50 adresses par appel (B1). Sans ce regroupement, vérifier une collection de 300 pages
 * coûterait 300 requêtes au quota du pair.
 *
 * Sert à filtrer ce qu'on montre d'un pair (textes bannis, V21) et à convertir les adresses importées (M12).
 * Une page qu'on n'a pas pu lire (pair injoignable, occupé, adresse refusée, bibliothèque inconnue) vaut null :
 * à l'appelant de décider quoi en faire.
 */
final class LecteurPages
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly ClientPair $client,
    ) {}

    /**
     * @param  array<int|string, PageDesignee>  $pages
     * @return array<int|string, string|null> le texte de chaque page, avec les mêmes clés
     */
    public function lire(array $pages): array
    {
        $textes = array_fill_keys(array_keys($pages), null);
        $locale = Bibliotheque::locale();

        $parBibliotheque = [];
        foreach ($pages as $cle => $page) {
            $parBibliotheque[$page->bibliotheque][$cle] = $page->adresse;
        }

        foreach ($parBibliotheque as $identifiant => $adresses) {
            if ($identifiant === $locale->identifiant) {
                foreach ($adresses as $cle => $adresse) {
                    $textes[$cle] = rescue(fn () => $this->moteur->lire($adresse), report: false);
                }

                continue;
            }

            $pair = Bibliotheque::query()->connues()->where('identifiant', $identifiant)->first();
            if ($pair === null) {
                continue;
            }

            foreach (array_chunk($adresses, Contrat::LECTURES_MAX, preserve_keys: true) as $lot) {
                try {
                    $reponse = $this->client->envoyer($pair, '/lectures', 'ResultatLectures', ['adresses' => array_values($lot)]);
                } catch (ErreurApi) {
                    continue; // injoignable ou occupé : ces pages restent à null
                }

                // Le contrat garde l'ordre de la demande ; on vérifie quand même que chaque réponse est la bonne.
                $elements = array_values((array) ($reponse['elements'] ?? []));
                foreach (array_keys($lot) as $i => $cle) {
                    $element = $elements[$i] ?? null;
                    if (is_array($element) && ($element['adresse'] ?? null) === $lot[$cle] && is_string($element['texte'] ?? null)) {
                        $textes[$cle] = $element['texte'];
                    }
                }
            }
        }

        return $textes;
    }
}
