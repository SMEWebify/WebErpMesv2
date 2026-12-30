<?php

namespace App\Http\Middleware;

use App\Models\Planning\SubAssembly;
use App\Models\Planning\Task;
use App\Services\Planning\RoutingAccess;
use Closure;
use Illuminate\Http\Request;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gamme (préfixe `task`) : le droit du document de la ligne de l'URL, et celui
 * du document de la tâche ou du sous-ensemble visé quand la route en nomme un
 * (une tâche d'une commande ne se modifie pas en annonçant une ligne de devis).
 * Voir RoutingAccess.
 */
class EnsureRoutingAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $user = $request->user();
        $idType = (string) $route->parameter('id_type');

        $permissions = [RoutingAccess::forContext($idType, $route->parameter('id_line'))];

        // Les trames de nomenclature ont leurs propres tâches (methods_standard_tasks).
        if ($idType !== 'nomenclature_lines_id' && ($id = $route->parameter('id')) !== null) {
            $uri = $route->uri();
            if (str_contains($uri, '/json/task/')) {
                $permissions[] = RoutingAccess::forTask(Task::find($id));
            } elseif (str_contains($uri, '/json/sub-assembly/')) {
                $permissions[] = RoutingAccess::forSubAssembly(SubAssembly::find($id));
            }
        }

        foreach (array_filter($permissions) as $permission) {
            $names = explode('|', $permission);
            if ($user === null || ! $user->canAny($names)) {
                // Même exception que le middleware permission: (message 403 explicite).
                throw UnauthorizedException::forPermissions($names);
            }
        }

        return $next($request);
    }
}
