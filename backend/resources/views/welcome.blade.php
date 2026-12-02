{{--
    Page d'accueil du serveur. L'application web de Babel est en Angular (R5.05) : ce serveur sert l'API
    et le back-office. Cette page dit seulement où aller. Pas de Vite : elle s'affiche même sans npm run build.
--}}
@php($identite = app(\App\Babel\IdentiteLocale::class)->lire())
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $identite->nom }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root { color-scheme: light dark; --fond: #faf8f3; --texte: #1f1d1a; --doux: #6b665d; --trait: #ddd6c8; }
        @media (prefers-color-scheme: dark) { :root { --fond: #17161a; --texte: #ece8df; --doux: #a29d92; --trait: #34323a; } }
        body { margin: 0; background: var(--fond); color: var(--texte); font: 16px/1.6 Georgia, "Times New Roman", serif; }
        main { max-width: 40rem; margin: 0 auto; padding: 4rem 1rem; }
        h1 { font-weight: normal; font-size: 2rem; margin: 0 0 .25rem; }
        p { margin: 0 0 1rem; }
        .doux { color: var(--doux); }
        ul { list-style: none; padding: 0; margin: 2rem 0; border-top: 1px solid var(--trait); }
        li { border-bottom: 1px solid var(--trait); padding: .75rem 0; }
        a { color: inherit; }
        code { font: .85em ui-monospace, Consolas, monospace; overflow-wrap: anywhere; }
    </style>
</head>
<body>
<main>
    <h1>{{ $identite->nom }}</h1>
    <p class="doux">Une bibliothèque de Babel du réseau, identifiant <code>{{ $identite->identifiant }}</code>.</p>
    @if ($identite->description !== '')
        <p>{{ $identite->description }}</p>
    @endif

    <ul>
        <li><a href="/api/v1/identite">Identité</a> <span class="doux">: la porte réseau de l'API commune</span></li>
        <li><a href="/docs/api">Documentation de l'API</a> <span class="doux">: générée par Scramble</span></li>
        <li><a href="/admin">Back-office</a> <span class="doux">: réservé à l'administrateur</span></li>
    </ul>

    <p class="doux">Empreinte de la clé du moteur : <code>{{ $identite->empreinte }}</code></p>
</main>
</body>
</html>
