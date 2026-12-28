<?php

namespace App\Services\Planning;

use App\Models\Planning\SubAssembly;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Traversée de la nomenclature multi-niveau (Phase 2 du chantier).
 *
 * Convention héritée — à ne JAMAIS enfreindre côté écriture :
 * seule la racine d'une chaîne de sous-ensembles porte `quote_lines_id` /
 * `order_lines_id` / `products_id`. Les enfants ne portent QUE `sub_assembly_id`.
 * Voir `ProductCatalogAccess::subAssemblyIsProduct()` et la section
 * « Trames de devis » du CLAUDE.md.
 *
 * Ce service ne décide rien sur la traversée cross-contexte via `child_id → Product`
 * (une pièce du BOM qui pointe vers un article avec sa propre gamme) : cette
 * extension viendra en Phase 2b. Ici on reste dans le périmètre d'un seul
 * document racine (QuoteLine / OrderLine / Product).
 */
class SubAssemblyTree
{
    /**
     * Profondeur applicative maximum (racine du document = 0, enfant direct = 1…).
     * Garde-fou produit : bloque la création au-delà.
     */
    public const MAX_DEPTH = 5;

    /**
     * Profondeur « coupe-circuit » plus large que MAX_DEPTH, utilisée par les
     * traversées pour se prémunir d'une boucle inattendue en base (donnée
     * corrompue, migration ratée…). Ne limite pas l'usage légitime.
     */
    private const SAFE_DEPTH = 50;

    /**
     * Racine d'une chaîne de sous-ensembles :
     *   ['type' => 'quote_lines_id'|'order_lines_id'|'products_id', 'id' => int]
     * ou null si la chaîne est orpheline (clé document absente partout —
     * ne devrait jamais arriver en base saine).
     */
    public function rootOf(SubAssembly $sa): ?array
    {
        $current = $sa;
        $depth = 0;

        while ($current !== null && $depth++ < self::SAFE_DEPTH) {
            if ($current->quote_lines_id) {
                return ['type' => 'quote_lines_id', 'id' => (int) $current->quote_lines_id];
            }
            if ($current->order_lines_id) {
                return ['type' => 'order_lines_id', 'id' => (int) $current->order_lines_id];
            }
            if ($current->products_id) {
                return ['type' => 'products_id', 'id' => (int) $current->products_id];
            }
            if (! $current->sub_assembly_id) {
                return null;
            }
            $current = SubAssembly::find($current->sub_assembly_id);
        }

        return null;
    }

    /**
     * Profondeur d'un sous-ensemble depuis la racine du document :
     *   1 = enfant direct d'une ligne (ou d'un article),
     *   2 = petit-enfant, etc.
     * Un sous-ensemble porteur d'une clé document est à la profondeur 1.
     * Un sous-ensemble dont la chaîne est cassée renvoie la profondeur
     * atteinte avant la rupture.
     */
    public function depthOf(SubAssembly $sa): int
    {
        if ($sa->quote_lines_id || $sa->order_lines_id || $sa->products_id) {
            return 1;
        }

        $depth = 1;
        $parentId = $sa->sub_assembly_id;

        while ($parentId !== null && $depth < self::SAFE_DEPTH) {
            $parent = SubAssembly::find($parentId);
            if ($parent === null) {
                return $depth;
            }
            $depth++;
            if ($parent->quote_lines_id || $parent->order_lines_id || $parent->products_id) {
                return $depth;
            }
            $parentId = $parent->sub_assembly_id;
        }

        return $depth;
    }

    /**
     * Refuse un reparentage qui créerait un cycle : `$parentId` ne doit pas
     * descendre (direct ou indirect) de `$childId`, et ne doit pas être
     * `$childId` lui-même. Null = pas de parent (racine), toujours valide.
     *
     * Appelée par les endpoints de rattachement en Phase 3 ; un cycle est
     * une faute de saisie, pas une erreur d'intégrité à récupérer.
     */
    public function assertNoCycle(?int $parentId, int $childId): void
    {
        if ($parentId === null) {
            return;
        }

        if ($parentId === $childId) {
            throw new \DomainException("Sub-assembly {$childId} cannot be its own parent.");
        }

        $current = SubAssembly::find($parentId);
        $depth = 0;

        while ($current !== null && $depth++ < self::SAFE_DEPTH) {
            if ((int) $current->id === $childId) {
                throw new \DomainException(
                    "Cycle detected: sub-assembly {$parentId} already descends from {$childId}."
                );
            }
            if (! $current->sub_assembly_id) {
                return;
            }
            $current = SubAssembly::find($current->sub_assembly_id);
        }
    }

    /**
     * Pour chaque id fourni, nombre d'enfants directs. Une seule requête,
     * conçue pour peupler `has_children` dans `formatSubAssembly` d'une page
     * sans N+1. Les ids absents de la table renvoient 0.
     */
    public function childrenCountFor(iterable $ids): array
    {
        $ids = collect($ids)->map(fn ($x) => (int) $x)->unique()->values()->all();
        if (empty($ids)) {
            return [];
        }

        $counts = SubAssembly::whereIn('sub_assembly_id', $ids)
            ->selectRaw('sub_assembly_id, COUNT(*) as c')
            ->groupBy('sub_assembly_id')
            ->pluck('c', 'sub_assembly_id')
            ->all();

        $result = [];
        foreach ($ids as $id) {
            $result[$id] = (int) ($counts[$id] ?? 0);
        }

        return $result;
    }

    /**
     * Sous-ensembles directement rattachés à un document racine (clé document
     * renseignée, pas de parent sub_assembly). Ordonnés par `ordre`.
     * Point d'entrée naturel de la construction d'arbre en Phase 3.
     */
    public function rootChildren(string $rootType, int $rootId): Collection
    {
        if (! in_array($rootType, ['quote_lines_id', 'order_lines_id', 'products_id'], true)) {
            throw new \InvalidArgumentException("Unsupported root type: {$rootType}");
        }

        return SubAssembly::where($rootType, $rootId)
            ->whereNull('sub_assembly_id')
            ->orderBy('ordre')
            ->get();
    }

    /**
     * Pour chaque sous-ensemble fourni, id de la ligne racine à laquelle il
     * remonte (via la chaîne `sub_assembly_id`). Les ids orphelins ou qui
     * descendent d'une autre racine (type différent) sont absents du résultat.
     *
     * Une seule requête pour charger tous les SA concernés (puis remontée en
     * PHP sur la map clé = id). Utilisé par les agrégateurs pour normaliser
     * une tâche de SA sur sa ligne racine (bilan commande, chart devis…).
     *
     * @param array<int,int> $saIds
     * @return array<int,int>  sa_id => root_line_id
     */
    public function rootMapFor(string $rootType, array $saIds): array
    {
        if (! in_array($rootType, ['quote_lines_id', 'order_lines_id', 'products_id'], true)) {
            throw new \InvalidArgumentException("Unsupported root type: {$rootType}");
        }
        $saIds = array_values(array_unique(array_map('intval', $saIds)));
        if (empty($saIds)) {
            return [];
        }

        // On charge TOUS les SA qui peuvent apparaître sur la chaîne de ceux
        // demandés : au pire SAFE_DEPTH remontées. Plutôt que d'enchaîner les
        // requêtes, on fait un seul chargement défensif par ids + remontée.
        $toLoad = $saIds;
        $saById = collect();
        $iteration = 0;
        while (! empty($toLoad) && $iteration++ < self::SAFE_DEPTH) {
            $chunk = SubAssembly::whereIn('id', $toLoad)
                ->get(['id', 'sub_assembly_id', $rootType])
                ->keyBy('id');
            $toLoad = [];
            foreach ($chunk as $sa) {
                if ($saById->has($sa->id)) continue;
                $saById->put($sa->id, $sa);
                if ($sa->sub_assembly_id && ! $saById->has($sa->sub_assembly_id)) {
                    $toLoad[] = (int) $sa->sub_assembly_id;
                }
            }
        }

        $rootByDescendantId = [];
        foreach ($saIds as $id) {
            $current = $saById->get($id);
            $depth = 0;
            while ($current !== null && $depth++ < self::SAFE_DEPTH) {
                if ($current->{$rootType}) {
                    $rootByDescendantId[$id] = (int) $current->{$rootType};
                    break;
                }
                $current = $saById->get($current->sub_assembly_id);
            }
        }
        return $rootByDescendantId;
    }

    /**
     * Ligne de commande de chaque tâche : `OrderLines` directe, sinon ligne
     * racine remontée par la chaîne de sous-ensembles (une opération de
     * sous-ensemble ne porte que `sub_assembly_id`). Tâche de devis ou de
     * gamme d'article : absente du résultat. Les lignes racines sont chargées
     * avec `order` ; une requête par niveau + une pour les lignes, pour toute
     * la liste.
     *
     * @param  iterable<\App\Models\Planning\Task|null>  $tasks
     * @return array<int, \App\Models\Workflow\OrderLines>  task_id => ligne
     */
    public function orderLinesForTasks(iterable $tasks): array
    {
        $result = [];
        $pending = [];
        foreach ($tasks as $task) {
            if ($task === null) {
                continue;
            }
            if ($task->order_lines_id) {
                if ($task->OrderLines) {
                    $result[(int) $task->id] = $task->OrderLines;
                }
            } elseif ($task->sub_assembly_id) {
                $pending[(int) $task->id] = (int) $task->sub_assembly_id;
            }
        }
        if ($pending === []) {
            return $result;
        }

        $rootBySa = $this->rootMapFor('order_lines_id', array_values($pending));
        if ($rootBySa === []) {
            return $result;
        }
        $lines = \App\Models\Workflow\OrderLines::with('order')
            ->whereIn('id', array_values(array_unique($rootBySa)))
            ->get()
            ->keyBy('id');

        foreach ($pending as $taskId => $saId) {
            $line = $lines->get($rootBySa[$saId] ?? 0);
            if ($line !== null) {
                $result[$taskId] = $line;
            }
        }

        return $result;
    }

    /**
     * Vrai si chaque tâche donnée remonte à une ligne racine du type voulu :
     * directement (`order_lines_id` / `quote_lines_id` de la tâche) ou par sa
     * chaîne de sous-ensembles. Vrai pour une liste vide ; un id de tâche
     * absent de la base rend faux. 2 requêtes + une par niveau de sous-ensemble.
     *
     * @param array<int> $taskIds
     */
    public function tasksHaveRoot(string $rootType, array $taskIds): bool
    {
        $taskIds = array_values(array_unique(array_map('intval', $taskIds)));
        if ($taskIds === []) {
            return true;
        }

        $tasks = \App\Models\Planning\Task::whereIn('id', $taskIds)
            ->get(['id', $rootType, 'sub_assembly_id']);

        $saIds = $tasks->pluck('sub_assembly_id')->filter()->unique()->values()->all();
        $rootBySa = $saIds === [] ? [] : $this->rootMapFor($rootType, $saIds);

        foreach ($tasks as $t) {
            if ($t->{$rootType}) {
                continue;
            }
            if ($t->sub_assembly_id && isset($rootBySa[(int) $t->sub_assembly_id])) {
                continue;
            }
            return false;
        }

        return $tasks->count() === count($taskIds);
    }

    /**
     * Pour chaque ligne racine fournie, nombre total de sous-ensembles qui en
     * descendent (toutes profondeurs) et profondeur maximale atteinte.
     * Utilisé par l'index des lignes (devis / commande) pour afficher un
     * badge « cette ligne contient N sous-ensembles sur P niveaux ».
     *
     * Descente par niveau (`walk()`), racine suivie sur chaque descendant.
     * Les ids sans descendant sont renvoyés à 0/0 pour que l'appelant puisse
     * juste piocher dans la map sans fallback.
     *
     * @param array<int,int|string> $rootIds
     * @return array<int, array{count: int, depth: int}>  rootId => counts
     */
    public function descendantSummary(string $rootType, array $rootIds): array
    {
        if (! in_array($rootType, ['quote_lines_id', 'order_lines_id', 'products_id'], true)) {
            throw new \InvalidArgumentException("Unsupported root type: {$rootType}");
        }
        $rootIds = array_values(array_unique(array_map('intval', $rootIds)));
        if (empty($rootIds)) {
            return [];
        }

        $result = [];
        foreach ($rootIds as $id) {
            $result[$id] = ['count' => 0, 'depth' => 0];
        }
        foreach ($this->walk($rootType, $rootIds) as $node) {
            $result[$node['root']]['count']++;
            $result[$node['root']]['depth'] = max($result[$node['root']]['depth'], $node['depth']);
        }
        return $result;
    }

    /**
     * Dépendances implicites induites par la hiérarchie des sous-ensembles.
     *
     * Dans une nomenclature multi-niveau, l'opération d'assemblage au niveau
     * parent (ligne de commande ou SA englobant) ne peut commencer qu'une fois
     * terminées les opérations qui produisent les pièces, rangées dans les
     * sous-ensembles. Sans cette règle, l'ordonnanceur ou le Gantt placeraient
     * une Soudure MIG/TIG avant les Découpes qu'elle consomme.
     *
     * Règle (par sous-ensemble représenté dans `$tasks`) :
     *   - puits(SA) = dernière tâche directe du SA (ordre max) ; si le SA n'a
     *     que des SAs enfants, puits = puits(enfant d'ordre max), récursif ;
     *   - consommateur(SA) = première tâche du scope parent (ligne ou SA
     *     englobant) dont l'ordre > SA.ordre ;
     *   - un lien implicite fin-début puits → consommateur quand les deux sont
     *     trouvés.
     *
     * Un sous-ensemble sans successeur au scope parent (dernier élément) ne
     * produit pas de lien : son puits est le point de sortie de la branche.
     * Les tâches de scopes différents ne sont jamais comparées par leur ordre
     * (il est local à chaque scope).
     *
     * Les liens retournés sont exploités par `DependencyGraph::fromTasks()`
     * (second paramètre) : ils comptent comme les liens saisis pour empêcher
     * le repli « opération précédente » de les ignorer ou de les doubler.
     *
     * @param  iterable<\App\Models\Planning\Task>  $tasks
     * @return array<int, array{from:int,to:int}>
     */
    public function virtualAssemblyEdges(iterable $tasks): array
    {
        $taskList = [];
        foreach ($tasks as $t) {
            if ($t === null || (int) $t->id === 0) {
                continue;
            }
            $taskList[] = $t;
        }
        if ($taskList === []) {
            return [];
        }

        // Scope de chaque tâche : 'sa:{id}' si rangée sous un sous-ensemble,
        // sinon 'ol:{id}'. Les autres (orphelines) sortent du graphe.
        $tasksByScope = [];
        $directSaIds = [];
        foreach ($taskList as $t) {
            if ($t->sub_assembly_id) {
                $key = 'sa:' . (int) $t->sub_assembly_id;
                $directSaIds[(int) $t->sub_assembly_id] = true;
            } elseif ($t->order_lines_id) {
                $key = 'ol:' . (int) $t->order_lines_id;
            } else {
                continue;
            }
            $tasksByScope[$key][] = $t;
        }

        // Toute la chaîne de SAs à partir des SAs qui portent une tâche : il
        // peut y avoir des SAs intermédiaires sans tâche directe dont il faut
        // connaître l'ordre et le parent pour positionner les liens.
        $saById = [];
        $toLoad = array_keys($directSaIds);
        $iteration = 0;
        while ($toLoad !== [] && $iteration++ < self::SAFE_DEPTH) {
            $chunk = SubAssembly::whereIn('id', $toLoad)
                ->get(['id', 'sub_assembly_id', 'order_lines_id', 'quote_lines_id', 'products_id', 'ordre'])
                ->keyBy('id');
            $toLoad = [];
            foreach ($chunk as $sa) {
                $id = (int) $sa->id;
                if (isset($saById[$id])) {
                    continue;
                }
                $saById[$id] = $sa;
                if ($sa->sub_assembly_id && ! isset($saById[(int) $sa->sub_assembly_id])) {
                    $toLoad[] = (int) $sa->sub_assembly_id;
                }
            }
        }

        // Enfants directs : indispensable pour calculer le puits d'un SA qui
        // n'a pas de tâche directe mais contient un sous-ensemble.
        $childrenOf = [];
        foreach ($saById as $sa) {
            if ($sa->sub_assembly_id) {
                $childrenOf[(int) $sa->sub_assembly_id][] = (int) $sa->id;
            }
        }

        // Puits d'un SA : dernière tâche directe (ordre max) ; sinon le puits
        // du dernier enfant SA au même scope (par ordre). Mémoïsé par id.
        $sinkCache = [];
        $sinkOf = function (int $saId) use (&$sinkOf, &$sinkCache, $tasksByScope, $childrenOf, $saById): ?int {
            if (array_key_exists($saId, $sinkCache)) {
                return $sinkCache[$saId];
            }
            // On empile les items du scope de ce SA : tâches directes + SAs enfants.
            $items = [];
            foreach ($tasksByScope['sa:' . $saId] ?? [] as $t) {
                $items[] = ['kind' => 'task', 'ordre' => (float) $t->ordre, 'id' => (int) $t->id];
            }
            foreach ($childrenOf[$saId] ?? [] as $childId) {
                $child = $saById[$childId] ?? null;
                if ($child === null) {
                    continue;
                }
                $items[] = ['kind' => 'sa', 'ordre' => (float) $child->ordre, 'id' => $childId];
            }
            if ($items === []) {
                return $sinkCache[$saId] = null;
            }
            usort($items, fn ($a, $b) => [$b['ordre'], $b['id']] <=> [$a['ordre'], $a['id']]);
            foreach ($items as $it) {
                if ($it['kind'] === 'task') {
                    return $sinkCache[$saId] = $it['id'];
                }
                $childSink = $sinkOf($it['id']);
                if ($childSink !== null) {
                    return $sinkCache[$saId] = $childSink;
                }
                // SA enfant sans tâche nulle part : on essaie le suivant.
            }
            return $sinkCache[$saId] = null;
        };

        $edges = [];
        $seen = [];
        foreach ($saById as $sa) {
            $saId = (int) $sa->id;
            $sink = $sinkOf($saId);
            if ($sink === null) {
                continue;
            }

            if ($sa->sub_assembly_id) {
                $parentScope = 'sa:' . (int) $sa->sub_assembly_id;
            } elseif ($sa->order_lines_id) {
                $parentScope = 'ol:' . (int) $sa->order_lines_id;
            } else {
                // SA racine devis / article (quote_lines_id / products_id) :
                // pas de scope « ligne de commande » ici, on ignore.
                continue;
            }

            $peers = $tasksByScope[$parentScope] ?? [];
            if ($peers === []) {
                continue;
            }

            $candidates = array_filter($peers, fn ($t) => (float) $t->ordre > (float) $sa->ordre);
            if ($candidates === []) {
                continue;
            }
            usort($candidates, fn ($a, $b) => [(float) $a->ordre, (int) $a->id] <=> [(float) $b->ordre, (int) $b->id]);
            $consumer = (int) $candidates[0]->id;

            if ($consumer === $sink) {
                continue; // garde-fou : pas de boucle trivial sur soi-même
            }
            $key = $sink . '->' . $consumer;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $edges[] = ['from' => $sink, 'to' => $consumer];
        }

        return $edges;
    }

    /**
     * Tous les ids de sous-ensembles qui descendent (direct ou indirect) d'une
     * ou plusieurs lignes racines — c'est la primitive dont les agrégations
     * (marge, bilan d'affaire, charts devis…) ont besoin pour voir aussi les
     * tâches rattachées aux sous-ensembles.
     *
     * Une requête par niveau quel que soit le nombre de racines (`walk()`),
     * sans CTE récursive pour rester compatible MySQL 5.7. Garde-fou de
     * profondeur à SAFE_DEPTH pour couper une boucle en cas de donnée corrompue.
     *
     * @param array<int,int|string> $rootIds
     * @return array<int,int> Ids distincts (racines exclues — ce sont des lignes,
     *                        pas des sous-ensembles).
     */
    public function descendantIds(string $rootType, array $rootIds): array
    {
        if (! in_array($rootType, ['quote_lines_id', 'order_lines_id', 'products_id'], true)) {
            throw new \InvalidArgumentException("Unsupported root type: {$rootType}");
        }

        $rootIds = array_values(array_unique(array_map('intval', $rootIds)));
        if (empty($rootIds)) {
            return [];
        }

        return array_keys($this->walk($rootType, $rootIds));
    }

    /**
     * Descente niveau par niveau depuis les lignes racines : une requête par
     * profondeur (5 au plus en usage normal), coupée à SAFE_DEPTH. Pas de CTE
     * récursive : MySQL 5.7 ne la connaît pas. Un sous-ensemble déjà vu n'est
     * pas repris (boucle en base sans effet).
     *
     * @param array<int,int> $rootIds
     * @return array<int, array{root: int, depth: int}>  sa_id => racine, profondeur
     */
    private function walk(string $rootType, array $rootIds): array
    {
        $nodes = [];
        $level = DB::table('sub_assemblies')
            ->whereNull('deleted_at')
            ->whereIn($rootType, $rootIds)
            ->get(['id', $rootType . ' as root']);

        $depth = 1;
        while ($level->isNotEmpty() && $depth <= self::SAFE_DEPTH) {
            $parents = [];
            foreach ($level as $row) {
                $id = (int) $row->id;
                if (isset($nodes[$id])) {
                    continue;
                }
                $nodes[$id] = ['root' => (int) $row->root, 'depth' => $depth];
                $parents[$id] = (int) $row->root;
            }
            if ($parents === []) {
                break;
            }

            $level = DB::table('sub_assemblies')
                ->whereNull('deleted_at')
                ->whereIn('sub_assembly_id', array_keys($parents))
                ->get(['id', 'sub_assembly_id'])
                ->map(fn ($row) => (object) ['id' => $row->id, 'root' => $parents[(int) $row->sub_assembly_id]]);
            $depth++;
        }

        return $nodes;
    }
}
