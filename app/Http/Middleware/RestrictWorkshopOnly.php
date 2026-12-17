<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opérateur « atelier seulement » (permission workshop-only) : il ne voit que
 * l'interface atelier, quel que soit le mode choisi à la connexion. Une page du
 * bureau ouverte par un lien ou une notification renvoie vers /workshop.
 *
 * Restriction d'affichage, pas barrière de sécurité : seules les pages (GET
 * HTML) sont redirigées. Les appels AJAX et les envois de formulaire passent,
 * les écrans atelier en dépendent et chaque route garde ses propres droits.
 * Sans la permission (tous les autres comptes), rien ne change.
 */
class RestrictWorkshopOnly
{
    public const PERMISSION = 'workshop-only';

    /** Pages ouvertes en plus de l'atelier (préfixe de nom de route). */
    private const ALLOWED_PREFIXES = [
        'workshop', 'files.', 'guides.', 'user.profile', 'notifications.', 'me.rgpd.',
        'login', 'logout', 'password.', 'verification.', 'licence', 'rgpd.policy', 'pending.role',
        // Installation non terminée : l'atelier renvoie vers l'assistant (#1251).
        'setup.',
    ];

    /** Pages du bureau qui ont leur équivalent atelier. */
    private const EQUIVALENTS = [
        'production.task.statu' => 'workshop.task.statu',
        'production.task.statu.id' => 'workshop.task.statu.id',
    ];

    public static function applies(?\App\Models\User $user): bool
    {
        return $user !== null && $user->checkPermissionTo(self::PERMISSION);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isPageRequest($request) || ! self::applies($request->user())) {
            return $next($request);
        }

        $route = $request->route();
        $name = $route?->getName();
        if ($name === null) {
            return $next($request);
        }

        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return $next($request);
            }
        }

        if (isset(self::EQUIVALENTS[$name])) {
            return redirect()->route(self::EQUIVALENTS[$name], $route->parameters());
        }

        return redirect()->route('workshop');
    }

    /**
     * Navigation du navigateur (onglet, iframe) : elle annonce text/html. Un
     * fetch() n'envoie que « *\/* » par défaut et ne doit jamais être redirigé.
     */
    private static function isPageRequest(Request $request): bool
    {
        return $request->isMethod('GET')
            && ! $request->expectsJson()
            && str_contains((string) $request->header('Accept'), 'text/html');
    }
}
