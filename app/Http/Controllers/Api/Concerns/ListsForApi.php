<?php

namespace App\Http\Controllers\Api\Concerns;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Liste d'une ressource de l'API au jeton : pagination par curseur (stable même si
 * des lignes s'ajoutent pendant la lecture), tri par id, filtre `updated_since`
 * (synchronisation incrémentale) et filtres d'égalité déclarés par la route.
 *
 * Réponse : `data`, `links.next` (null à la dernière page), `meta.next_cursor`.
 */
trait ListsForApi
{
    /**
     * @param  array<string, string>  $filters  paramètre de requête => colonne (égalité)
     */
    protected function listForApi(Builder $query, Request $request, array $filters = []): CursorPaginator
    {
        $rules = [
            'per_page'      => 'nullable|integer|min:1|max:100',
            'updated_since' => 'nullable|date',
            'cursor'        => 'nullable|string|max:500',
        ];
        foreach (array_keys($filters) as $param) {
            $rules[$param] = 'nullable|string|max:255';
        }
        $params = $request->validate($rules);

        foreach ($filters as $param => $column) {
            if (isset($params[$param]) && $params[$param] !== '') {
                $query->where($column, $params[$param]);
            }
        }

        if (! empty($params['updated_since'])) {
            $query->where($query->getModel()->qualifyColumn('updated_at'), '>=', Carbon::parse($params['updated_since']));
        }

        return $query
            ->orderBy($query->getModel()->getQualifiedKeyName())
            ->cursorPaginate((int) ($params['per_page'] ?? 50))
            ->withQueryString();
    }
}
