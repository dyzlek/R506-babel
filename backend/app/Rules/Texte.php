<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Un texte facultatif, avec ses longueurs (en caractères, pas en octets : « é » compte pour un).
 *
 * Pourquoi pas « string|max:100 » ? Laravel saute les règles ordinaires quand la valeur est vide ou faite
 * d'espaces : un titre d'un million d'espaces passerait. $implicit = true : celle-ci est toujours vérifiée.
 * Pour un champ obligatoire, « required » refuse déjà ces valeurs : « required|string|max:100 » suffit.
 */
final class Texte implements ValidationRule
{
    public bool $implicit = true;

    public function __construct(
        private readonly int $max,
        private readonly int $min = 0,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return; // absent, ou null : à « nullable » et « present » de dire si c'est permis
        }

        if (! is_string($value)) {
            $fail('Ce champ doit être un texte.');
        } elseif (mb_strlen($value) < $this->min || mb_strlen($value) > $this->max) {
            // mb_strlen compte les caractères (strlen compterait les octets : 2 pour « é »).
            // Entre guillemets doubles, {$this->min} est remplacé par la valeur.
            $fail("Ce champ doit faire de {$this->min} à {$this->max} caractères.");
        }
    }
}
