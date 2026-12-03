<?php

namespace App\Babel;

/**
 * Sortie de F5 : « valide » avec le niveau de l'adresse, sinon la liste de toutes les erreurs.
 * readonly : un résultat ne se modifie pas après coup.
 *
 * Exemple : pour « 0-w9-s1-v1:1 » (le mur 9 n'existe pas), $valide = false, $niveau = null et $erreurs contient
 * une entrée [code => 'ERR_OUT_OF_BOUNDS', champ => 'mur', message => '…'].
 */
final readonly class ResultatValidation
{
    /**
     * Le docblock ci-dessous précise les types plus finement que PHP ne sait le faire (lu par PHPStan) :
     * - $niveau ne peut valoir que 'page', 'livre' ou null ;
     * - $erreurs est une liste de tableaux qui ont chacun les clés code, champ et message.
     *
     * @param  'page'|'livre'|null  $niveau  null quand l'adresse n'est pas valide
     * @param  list<array{code: string, champ: string, message: string}>  $erreurs  même forme que ErreurMoteur::versTableau()
     */
    public function __construct(
        public bool $valide,     // true si l'adresse est bien écrite ET existe
        public ?string $niveau,  // « page » (avec :<page>) ou « livre » (sans), null si invalide
        public array $erreurs,   // toutes les erreurs trouvées, vide si valide
    ) {}
}
