<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * « Cache-Control: no-store », exactement : la réponse ne doit rester dans aucun cache (navigateur, proxy).
 * Sur la liste des textes bannis (le contrat l'impose, avec la valeur fixe « no-store »), la page au hasard
 * (un nouveau tirage à chaque appel), l'export d'un compte (données personnelles) et le retour de GitHub
 * (il porte le jeton).
 *
 * Pourquoi un middleware et pas ->header('Cache-Control', 'no-store') : Symfony complète tout Cache-Control
 * qui ne dit ni public ni private, et envoie « no-store, private ». Un pair qui compare nos en-têtes au contrat
 * (« const: no-store ») le refuserait. On remplace donc le sac d'en-têtes par un qui renvoie la valeur telle
 * quelle, en reprenant les cookies (allPreserveCaseWithoutCookies les laisse de côté).
 */
class PasDeCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        $cookies = $reponse->headers->getCookies();
        $reponse->headers = new class($reponse->headers->allPreserveCaseWithoutCookies()) extends ResponseHeaderBag
        {
            protected function computeCacheControlValue(): string
            {
                return 'no-store';
            }
        };
        $reponse->headers->set('Cache-Control', 'no-store');
        array_walk($cookies, fn (Cookie $cookie) => $reponse->headers->setCookie($cookie));

        return $reponse;
    }
}
