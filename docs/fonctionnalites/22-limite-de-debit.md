# 22 · Limite de débit de l'API publique (issue #26 : A10)

## Ce qui est fait

Les limites sont déclarées dans `AppServiceProvider::configurerLimitesDeDebit()` et utilisées dans `routes/api.php` :

| Nom | Routes | Par défaut | Réglable |
|---|---|---|---|
| `api-publique` | tout ce qui se lit sans compte, avec **un compteur par porte** (réseau, application) | **120 / minute** | oui |
| `publications` | créer un lien court, signaler | **60 / minute** | oui |
| `connexion` | se connecter | 5 / minute par email et IP, **et** 30 / minute par IP | non |
| (inscription) | s'inscrire | 20 / minute | non |

- Les deux premières se changent dans le back-office ([21](21-configurer-la-bibliotheque.md)), **jamais en dessous de 60**, le minimum promis par le contrat. Le formulaire refuse, et `Reglage::quotaApi()` le garantit même si la base contient moins.
- On compte **par membre** s'il envoie un jeton, sinon **par adresse IP**.
- Au-delà : **429 `ERR_TOO_MANY_REQUESTS`**, avec l'en-tête **`Retry-After`**.

## Pourquoi

- **Au moins 60 par minute et par IP** (contrat) : une bibliothèque n'a qu'une IP pour tous ses visiteurs. Une limite plus basse ferait échouer les recherches réseau des autres.
- **Un compteur par porte** : naviguer dans l'application web ne doit pas user les 60 requêtes promises aux autres bibliothèques.
- **Deux quotas, lire et publier** : lire beaucoup de pages ne doit pas empêcher de signaler un contenu choquant.
- **La vraie IP derrière ngrok.** Derrière un tunnel, toutes les requêtes arrivent de `127.0.0.1` : les dix bibliothèques partageraient **un seul** compteur. `trustProxies(at: ['127.0.0.1', '::1'])` fait lire la vraie adresse dans `X-Forwarded-For`, **mais seulement** si la requête vient de notre machine. Sinon, n'importe qui pourrait inventer cet en-tête et contourner la limite. Deux tests vérifient les deux cas.
- **Par membre s'il est connecté** : deux membres derrière la même box ne se gênent pas.
- **Deux compteurs sur la connexion** : le premier protège un compte visé, le second empêche de changer d'email à chaque essai.
- **Un 429 n'est pas une panne** : un pair qui répond 429 est en ligne mais occupé (CDC, choix 7). Son compteur d'échecs ne bouge pas.
- **Les routes `/app/moi`** ne sont pas limitées : elles demandent un compte, et l'administrateur peut suspendre celui qui abuse.

## Tests

`tests/Feature/Api/HistoriqueEtStatistiquesTest.php`, bloc « A10 » ; `LiensCourtsTest` et `SignalementsTest` (quota partagé) ; `ComptesTest` (connexion) ; `BackOfficeTest` (moins de 60 refusé).
