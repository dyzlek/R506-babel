<?php

namespace App\Rules;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * DateHeure du contrat : ISO 8601 avec fuseau, par exemple 2026-11-20T14:05:00+01:00. Les fractions de
 * seconde et « Z » sont acceptés : c'est ce qu'écrit toISOString() en JavaScript.
 *
 * La règle « date » de Laravel ne suffit pas : elle accepte aussi « tomorrow » ou une date sans fuseau.
 */
// Une règle de validation à nous : s'utilise dans une FormRequest comme new DateHeure. « implements
// ValidationRule » : elle promet une méthode validate(), que Laravel appelle pour chaque valeur.
final class DateHeure implements ValidationRule
{
    /** Toujours vérifiée, même sur un texte vide (voir App\Rules\Texte). */
    public bool $implicit = true;

    private const MOTIF = '/\A(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d:[0-5]\d(\.\d{1,9})?(Z|[+-]([01]\d|2[0-3]):[0-5]\d)\z/';

    // $attribute : le nom du champ ; $value : la valeur reçue (mixed = n'importe quel type) ;
    // $fail : la fonction à appeler avec un message pour refuser.
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && ! self::estValide($value)) {
            $fail('La date doit être au format ISO 8601 avec fuseau, par exemple 2026-11-20T14:05:00+01:00.');
        }
    }

    public static function estValide(mixed $valeur): bool
    {
        return is_string($valeur)
            && preg_match(self::MOTIF, $valeur, $m) === 1
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]); // refuse le 30 février
    }

    /**
     * La date, ramenée au fuseau de l'application. Sans cela, Eloquent enregistrerait l'heure écrite en
     * oubliant son fuseau : 14:05+01:00 deviendrait 14:05 UTC, une heure trop tard.
     */
    public static function lire(string $valeur): CarbonImmutable
    {
        return CarbonImmutable::parse($valeur)->setTimezone(config()->string('app.timezone'));
    }
}
