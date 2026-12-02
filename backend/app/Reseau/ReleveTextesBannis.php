<?php

namespace App\Reseau;

use App\Enums\StatutTexteBanni;
use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;

/**
 * A7 · B5 côté client : relever les textes que chaque pair a bannis (GET /textes-bannis, avec le jeton réseau)
 * et les ranger chez nous en « proposé ». L'administrateur les examine dans le back-office et décide de les
 * appliquer ou de les rejeter (A7) : chaque bibliothèque reste maître de sa modération. Rien n'est appliqué tout seul.
 *
 * - Un texte déjà connu (déclaré ici, relevé chez un autre pair, appliqué ou rejeté) n'est pas repris : l'empreinte
 *   est unique (règle 16), et une décision déjà prise n'est pas remise en cause.
 * - On ne fait pas confiance au pair : la réponse est comparée au contrat (ClientPair), et l'empreinte est recalculée.
 * - Un bannissement levé chez le pair disparaît de sa liste : une proposition encore en attente qui venait de lui
 *   n'a plus d'objet, on la retire. Une décision déjà prise chez nous (appliqué, rejeté) reste.
 */
final class ReleveTextesBannis
{
    public function __construct(private readonly ClientPair $client) {}

    /** @return array{pairs: int, nouveaux: int, retires: int, en_echec: int} */
    public function relever(): array
    {
        $bilan = ['pairs' => 0, 'nouveaux' => 0, 'retires' => 0, 'en_echec' => 0];
        $jeton = config('bibliotheque.jeton_reseau');
        if (! is_string($jeton) || $jeton === '') {
            return $bilan; // sans jeton réseau, la route des pairs nous répondrait 401 : on n'essaie pas.
        }

        $pairs = Bibliotheque::query()->connues()->where('est_locale', false)->orderBy('identifiant')->get();
        foreach ($pairs->filter(fn (Bibliotheque $pair) => $pair->estInterrogeable()) as $pair) {
            $bilan['pairs']++;
            try {
                $liste = $this->client->lire($pair, '/textes-bannis', 'ListeTextesBannis', jetonReseau: $jeton);
            } catch (ErreurApi) {
                // Éteint, occupé, hors contrat ou jeton refusé : on réessaiera au prochain passage.
                $bilan['en_echec']++;

                continue;
            }

            [$nouveaux, $retires] = $this->ranger($pair, $liste['elements']);
            $bilan['nouveaux'] += $nouveaux;
            $bilan['retires'] += $retires;
        }

        return $bilan;
    }

    /**
     * @param  array<mixed>  $elements  schéma TexteBanni du contrat, déjà vérifié
     * @return array{int, int} nouveaux, retirés
     */
    private function ranger(Bibliotheque $pair, array $elements): array
    {
        $publies = [];
        $nouveaux = 0;

        foreach ($elements as $element) {
            $texte = (string) $element['texte'];
            $empreinte = TexteBanni::empreinteDe($texte);
            // Le contrat dit empreinte = SHA-256 du texte. Si le pair se trompe, on ne garde pas une ligne incohérente.
            if (! hash_equals($empreinte, (string) $element['empreinte'])) {
                continue;
            }
            $publies[] = $empreinte;

            $texteBanni = TexteBanni::query()->firstOrNew(['empreinte' => $empreinte]);
            if ($texteBanni->exists) {
                continue;
            }

            $texteBanni->fill(['texte' => $texte, 'motif' => $element['motif'] ?? null, 'origine_id' => $pair->id]);
            // statut et decide_le hors de #[Fillable] : un texte relevé attend la décision de l'administrateur.
            $texteBanni->forceFill(['statut' => StatutTexteBanni::Propose, 'decide_le' => null])->save();
            $nouveaux++;
        }

        // Une proposition ne marque aucune page tant qu'elle n'est pas appliquée : la retirer ne touche rien de publié.
        $retires = TexteBanni::query()
            ->where('origine_id', $pair->id)
            ->where('statut', StatutTexteBanni::Propose)
            ->whereNotIn('empreinte', $publies)
            ->delete();

        return [$nouveaux, $retires];
    }
}
