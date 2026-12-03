<?php

namespace App\Reseau;

/**
 * L'état d'une recherche réseau (schéma EtatRechercheReseau), tel qu'on le garde dans le cache. Un objet plutôt
 * qu'un tableau : ses champs sont typés, et le cache le range et le relit tel quel (sérialisé).
 *
 * Cycle de vie : RechercheReseau::lancer() le crée (résultats vides), chaque tâche InterrogerPair y ajoute un
 * résultat, et la recherche est « terminée » quand chaque pair interrogé a donné un résultat.
 */
final class EtatRechercheReseau
{
    /**
     * Tous les champs sont « readonly » (figés) sauf $resultats, qui grandit à chaque réponse d'un pair.
     *
     * @param  list<string>  $interroges  les pairs en ligne, à qui une tâche a été confiée
     * @param  list<string>  $absents  les pairs hors ligne, non interrogés
     * @param  list<array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}>  $resultats  dans l'ordre d'arrivée
     */
    public function __construct(
        public readonly string $identifiant,         // l'UUID choisi par le front
        public readonly string $texteNormalise,      // le texte cherché, déjà normalisé
        public readonly string $mode,                // exact, bruit ou page
        public readonly string $bibliothequeLocale,  // notre identifiant
        public readonly string $adresseLocale,       // l'adresse trouvée chez nous
        public readonly array $interroges,
        public readonly array $absents,
        public readonly string $lanceeLe,            // date de lancement, au format ISO 8601
        public array $resultats = [],
    ) {}

    /** Terminée quand il y a autant de résultats que de pairs interrogés. */
    public function estTerminee(): bool
    {
        return count($this->resultats) >= count($this->interroges);
    }

    /** Ce pair a-t-il déjà un résultat ? (évite de le compter deux fois si sa tâche est rejouée) */
    public function aDejaRepondu(string $pair): bool
    {
        // array_column : la liste des valeurs « bibliotheque » de chaque résultat.
        return in_array($pair, array_column($this->resultats, 'bibliotheque'), true);
    }

    /** @return list<string> les pairs au statut « trouve » */
    public function ontRepondu(): array
    {
        return array_column(array_filter($this->resultats, fn (array $r) => $r['statut'] === 'trouve'), 'bibliotheque');
    }

    /** @return list<string> pour le bilan : sans réponse, occupés, puis hors ligne */
    public function sansReponse(): array
    {
        // array_diff : les pairs qui ont un résultat, moins ceux qui ont trouvé ; puis on ajoute les absents.
        return [...array_values(array_diff(array_column($this->resultats, 'bibliotheque'), $this->ontRepondu())), ...$this->absents];
    }

    /** @return array<string, mixed> le schéma EtatRechercheReseau du contrat */
    public function versTableau(): array
    {
        // Les noms des clés sont ceux du contrat (en snake_case), pas ceux des propriétés PHP.
        return [
            'identifiant' => $this->identifiant,
            'texte_normalise' => $this->texteNormalise,
            'mode' => $this->mode,
            'etat' => $this->estTerminee() ? 'terminee' : 'en_cours',
            'locale' => ['bibliotheque' => $this->bibliothequeLocale, 'adresse' => $this->adresseLocale],
            'interroges' => $this->interroges,
            'absents' => $this->absents,
            'resultats' => $this->resultats,
            'lancee_le' => $this->lanceeLe,
        ];
    }
}
