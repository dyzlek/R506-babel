# 04 · Le format des erreurs (issue #7)

## Ce qui est fait

Toutes nos erreurs d'API ont la même forme :

```json
{ "erreurs": [ { "code": "ERR_OUT_OF_BOUNDS", "champ": "mur", "message": "Le mur va de 1 à 4." } ] }
```

- `App\Exceptions\ErreurApi` : une exception « rendable ». Un contrôleur fait `throw ErreurApi::une($code, $champ, $message)`, `ErreurApi::introuvable('id')` ou `ErreurApi::depuisValidation($resultat)`, et Laravel appelle `render()` tout seul.
- Elle connaît les **21 codes du contrat** et leur statut. Le **statut HTTP** se déduit des codes : 422 dès qu'il y a une erreur de forme, 404 s'il ne reste que `ERR_OUT_OF_BOUNDS`, 401, 403, 409 pour un doublon, 410 pour un lien expiré, 429 pour le quota, 502 pour un pair injoignable.
- `bootstrap/app.php` traduit au même endroit, pour toutes les routes de l'API, ce que Laravel et le moteur lancent :

| Ce qui arrive | Réponse |
|---|---|
| règle d'une FormRequest non respectée | 422 `ERR_INVALID_PARAMETER`, **une erreur par champ**, écrit `pages[3].adresse` |
| pas de jeton, ou jeton faux | 401 `ERR_UNAUTHENTICATED` et l'en-tête `WWW-Authenticate: Bearer` |
| ressource inconnue, **ou à quelqu'un d'autre** | 404 `ERR_NOT_FOUND`, champ `id` ou `slug` |
| route inconnue, ou mauvaise méthode | 404 `ERR_NOT_FOUND`, champ `null` |
| quota dépassé | 429 `ERR_TOO_MANY_REQUESTS` et l'en-tête `Retry-After` |
| corps trop gros pour PHP | 422 (`ERR_INVALID_IMPORT` sur l'import, sinon `ERR_INVALID_PARAMETER`) |
| erreur du moteur | son code, et son champ |

## Pourquoi

- **Dix bibliothèques, une seule forme d'erreur** : une bibliothèque qui interroge la nôtre sait toujours lire la réponse.
- **Le message ne recopie jamais l'entrée** : pas de texte de l'utilisateur renvoyé tel quel (risque d'injection dans une page qui l'afficherait).
- `CleInvalide` (clé du moteur absente ou mal formée) **n'est pas traduite** : c'est une erreur d'installation, elle doit faire un 500 et finir dans les logs. Même chose pour `ERR_INVALID_ALPHABET`, qui voudrait dire un bug chez nous (texte non normalisé envoyé au moteur).
- Les erreurs du client ne vont **pas dans les logs** (`dontReport`) : sinon le journal se remplit de fautes de frappe.

- **404 et non 403 pour ce qui est à quelqu'un d'autre** (contrat) : un 403 avouerait que le contenu existe. Les Policies répondent donc `denyAsNotFound()`, et des tests vérifient que les deux réponses sont **exactement** les mêmes.
- **Une seule erreur si un objet manque** : `cible` absente ne donne pas aussi « `cible.type` absent ».
- **L'API ne corrige pas ce qu'elle reçoit** : `TrimStrings` et `ConvertEmptyStringsToNull` sont coupés sur `/api`. Sinon, Laravel enlèverait les espaces au bord d'une page de 3 200 caractères (elle changerait d'adresse), et un mot de passe « ` secret ` » deviendrait « `secret` ». Contrepartie : les règles de Laravel ne se lancent pas sur un texte vide ou fait d'espaces. D'où nos règles `App\Rules\Texte` et `DateHeure` (`$implicit = true`), qui se lancent toujours.
- Les pages Blade et l'écran d'administration gardent le format habituel de Laravel.

## Tests

`tests/Feature/ErreursApiTest.php` : forme commune, statuts, champ des 404, réponse en JSON même si le client ne le demande pas, espaces gardés. De plus, **chaque** réponse de toute la suite de tests est comparée au contrat ([27](27-contrat-api-commun.md)).
