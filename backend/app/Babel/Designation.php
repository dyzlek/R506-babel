<?php

namespace App\Babel;

use App\Exceptions\ErreurApi;
use App\Models\Adresse;
use App\Models\Bibliotheque;

/**
 * Trouver ce qu'une requête désigne : une adresse et sa bibliothèque (M13). Une adresse ne veut rien dire
 * sans sa bibliothèque, car chaque clé donne d'autres textes.
 *
 * Toujours dans le même ordre : l'adresse d'abord (F5, les bornes sont les mêmes partout), la bibliothèque
 * ensuite. Les contrôleurs n'ont plus à répéter ces contrôles, et répondent donc tous la même chose.
 */
final class Designation
{
    public function __construct(private readonly Validateur $validateur) {}

    /** Une page (règle 4 : jamais un livre), enregistrée une seule fois dans ADRESSE (règle 2). */
    public function page(string $adresse, mixed $bibliotheque = null): Adresse
    {
        $this->exigerUnePage($adresse);

        return Adresse::enregistrer($this->bibliotheque($bibliotheque), $adresse);
    }

    /** F5 en mode page. À appeler seule pour lire : lire n'enregistre rien. */
    public function exigerUnePage(string $adresse): void
    {
        $this->exiger($this->validateur->validerPage($adresse));
    }

    /** Une page ou un livre entier : seul un lien court peut viser un livre (règle 4). */
    public function pageOuLivre(string $adresse, mixed $bibliotheque = null): Adresse
    {
        $this->exiger($this->validateur->valider($adresse));

        return Adresse::enregistrer($this->bibliotheque($bibliotheque), $adresse);
    }

    /**
     * Une liste de pages. Toutes sont vérifiées avant d'en enregistrer une seule, et les erreurs sont
     * renvoyées d'un coup. « champ » dit laquelle est fausse : pages[3].adresse, comme dans l'import.
     *
     * @param  list<array{adresse: string, bibliotheque?: string|null}>  $demandees
     * @return list<Adresse>
     */
    public function pages(array $demandees): array
    {
        $erreurs = [];
        foreach ($demandees as $i => $demandee) {
            foreach ($this->validateur->validerPage($demandee['adresse'])->erreurs as $erreur) {
                $erreurs[] = [...$erreur, 'champ' => "pages[$i].adresse"];
            }
        }
        if ($erreurs !== []) {
            throw new ErreurApi($erreurs);
        }

        // Une collection vient souvent d'une ou deux bibliothèques : une requête par bibliothèque, pas par page.
        $bibliotheques = [];
        foreach ($demandees as $i => $demandee) {
            $identifiant = $demandee['bibliotheque'] ?? null;
            $bibliotheques[$identifiant ?? ''] ??= $this->bibliotheque($identifiant, "pages[$i].bibliotheque");
        }

        return array_map(
            fn (array $d) => Adresse::enregistrer($bibliotheques[$d['bibliotheque'] ?? ''], $d['adresse']),
            $demandees,
        );
    }

    /**
     * La bibliothèque désignée : la nôtre si rien n'est précisé (ou si c'est notre identifiant). Mal écrite :
     * 422. Absente de l'annuaire : 404 ERR_UNKNOWN_LIBRARY.
     */
    public function bibliotheque(mixed $identifiant = null, string $champ = 'bibliotheque'): Bibliotheque
    {
        $locale = Bibliotheque::locale();
        if ($identifiant === null || $identifiant === $locale->identifiant) {
            return $locale;
        }

        if (! is_string($identifiant) || preg_match(Contrat::IDENTIFIANT, $identifiant) !== 1) {
            throw ErreurApi::parametre($champ, 'L\'identifiant de la bibliothèque est mal écrit.');
        }

        return Bibliotheque::query()->connues()->where('identifiant', $identifiant)->first()
            ?? throw ErreurApi::une('ERR_UNKNOWN_LIBRARY', $champ, 'Cette bibliothèque ne fait pas partie du réseau.');
    }

    /** Adresse refusée par F5 : toutes ses erreurs d'un coup, 422 (ou 404 si elle est seulement hors limites). */
    private function exiger(ResultatValidation $resultat): void
    {
        if (! $resultat->valide) {
            throw ErreurApi::depuisValidation($resultat);
        }
    }
}
