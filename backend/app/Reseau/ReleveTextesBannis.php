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
 *
 * Lancé toutes les 15 minutes par la commande reseau:relever-textes-bannis (routes/console.php).
 */
final class ReleveTextesBannis
{
    public function __construct(private readonly ClientPair $client) {}

    /**
     * Interroge chaque pair et renvoie un bilan chiffré (affiché par la commande).
     *
     * @return array{pairs: int, nouveaux: int, retires: int, en_echec: int}
     */
    public function relever(): array
    {
        $bilan = ['pairs' => 0, 'nouveaux' => 0, 'retires' => 0, 'en_echec' => 0];
        // Le jeton réseau partagé entre bibliothèques, lu dans la configuration (.env), jamais écrit dans le code.
        $jeton = config('bibliotheque.jeton_reseau');
        if (! is_string($jeton) || $jeton === '') {
            return $bilan; // sans jeton réseau, la route des pairs nous répondrait 401 : on n'essaie pas.
        }

        // Les pairs qu'on peut appeler en ce moment (en ligne, pas en pause après trois échecs).
        $pairs = Bibliotheque::query()->pairs()->get()->filter(fn (Bibliotheque $pair) => $pair->estInterrogeable());
        foreach ($pairs as $pair) {
            $bilan['pairs']++;
            // try { … } catch (Type) { … } : si le code du try lance une ErreurApi, on passe dans le catch.
            try {
                $liste = $this->client->lire($pair, '/textes-bannis', 'ListeTextesBannis', jetonReseau: $jeton);
            } catch (ErreurApi) {
                // Éteint, occupé, hors contrat ou jeton refusé : on réessaiera au prochain passage.
                $bilan['en_echec']++;

                continue;
            }

            // ranger() renvoie deux nombres, qu'on range dans deux variables d'un coup.
            [$nouveaux, $retires] = $this->ranger($pair, $liste['elements']);
            $bilan['nouveaux'] += $nouveaux;
            $bilan['retires'] += $retires;
        }

        return $bilan;
    }

    /**
     * Range chez nous les textes publiés par un pair, et retire ses propositions qui ont disparu.
     *
     * @param  array<mixed>  $elements  schéma TexteBanni du contrat, déjà vérifié
     * @return array{int, int} nouveaux, retirés
     */
    private function ranger(Bibliotheque $pair, array $elements): array
    {
        $publies = [];  // les empreintes que le pair publie encore
        $nouveaux = 0;

        foreach ($elements as $element) {
            $texte = (string) $element['texte'];
            $empreinte = TexteBanni::empreinteDe($texte);
            // Le contrat dit empreinte = SHA-256 du texte. Si le pair se trompe, on ne garde pas une ligne incohérente.
            // hash_equals compare deux textes en temps constant (habitude de sécurité pour les empreintes).
            if (! hash_equals($empreinte, (string) $element['empreinte'])) {
                continue;
            }
            $publies[] = $empreinte;

            // Déjà connu chez nous (quelle que soit sa décision) : on ne le reprend pas.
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
        // DELETE des propositions de ce pair dont l'empreinte n'est plus dans sa liste ; delete() renvoie le nombre de lignes.
        $retires = TexteBanni::query()
            ->where('origine_id', $pair->id)
            ->where('statut', StatutTexteBanni::Propose)
            ->whereNotIn('empreinte', $publies)
            ->delete();

        return [$nouveaux, $retires];
    }
}
