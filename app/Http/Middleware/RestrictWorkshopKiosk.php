<?php

namespace App\Http\Middleware;

use App\Services\Production\ScanStation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compte de poste atelier partagé (permission workshop-kiosk) : il n'ouvre que
 * l'écran de scan. Toute autre page renvoie vers lui ; un appel AJAX reçoit 403.
 * Sans la permission (tous les autres comptes), rien ne change.
 */
class RestrictWorkshopKiosk
{
    /** Routes ouvertes au compte de poste : l'écran de scan, la badgeuse d'entrée et la déconnexion. */
    private const ALLOWED = ['workshop.scan', 'workshop.scan.store', 'attendance.index', 'attendance.store', 'logout', 'login'];

    /**
     * Pages vers lesquelles l'écran de scan renvoie lui-même (installation non
     * terminée, compte sans rôle, e-mail non vérifié) : les rediriger à leur
     * tour vers le scan bouclerait (issue #1251).
     */
    private const ALLOWED_PREFIXES = ['setup.', 'pending.role', 'verification.'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! ScanStation::isKiosk($user)) {
            return $next($request);
        }

        $name = $request->route()?->getName();
        if (in_array($name, self::ALLOWED, true)) {
            return $next($request);
        }
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if ($name !== null && str_starts_with($name, $prefix)) {
                return $next($request);
            }
        }

        if ($request->expectsJson() || ! $request->isMethod('GET')) {
            abort(403);
        }

        return redirect()->route('workshop.scan');
    }
}
