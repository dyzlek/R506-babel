<?php

namespace App\Reseau;

/**
 * L'état d'une recherche réseau (schéma EtatRechercheReseau), tel qu'on le garde dans le cache. Un objet plutôt
 * qu'un tableau : ses champs sont typés, et le cache le range et le relit tel quel (sérialisé).
 */
final class EtatRechercheReseau
{
    /**
     * @param  list<string>  $interroges  les pairs en ligne, à qui une tâche a été confiée
     * @param  list<string>  $absents  les pairs hors ligne, non interrogés
     * @param  list<array{bibliotheque: string, statut: string, adresse: ?string, texte_normalise: ?string, recu_le: string}>  $resultats  dans l'ordre d'arrivée
     */
    public function __construct(
        public readonly string $identifiant,
        public readonly string $texteNormalise,
        public readonly string $mode,
        public readonly string $bibliothequeLocale,
        public readonly string $adresseLocale,
        public readonly array $interroges,
        public readonly array $absents,
        public readonly string $lanceeLe,
        public array $resultats = [],
    ) {}

    public function estTerminee(): bool
    {
        return count($this->resultats) >= count($this->interroges);
    }

    public function aDejaRepondu(string $pair): bool
    {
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
        return [...array_values(array_diff(array_column($this->resultats, 'bibliotheque'), $this->ontRepondu())), ...$this->absents];
    }

    /** @return array<string, mixed> le schéma EtatRechercheReseau du contrat */
    public function versTableau(): array
    {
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
