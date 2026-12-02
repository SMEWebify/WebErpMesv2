<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\McpCall;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Journal du connecteur IA (`mcp_calls`) : qui a interrogé l'ERP par MCP, avec
 * quel jeton, quel outil, combien de lignes. Lecture seule, permission
 * audit-access-log (comme le journal des consultations).
 */
class McpCallLogController extends Controller
{
    private const PER_PAGE = 50;

    public function index(Request $request)
    {
        $filters = $request->validate([
            'user_id' => 'nullable|integer',
            'status'  => ['nullable', Rule::in(McpCall::STATUSES)],
            'tool'    => 'nullable|string|max:64',
            'from'    => 'nullable|date',
            'to'      => 'nullable|date',
        ]);

        $calls = McpCall::query()
            ->with('user:id,name')
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['tool'] ?? null, fn ($q, $tool) => $q->where('tool', $tool))
            // Bornes en datetime : l'index sur created_at reste utilisable.
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<', Carbon::parse($to)->addDay()->startOfDay()))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Nom des jetons de la page en une requête (un jeton révoqué n'en a plus).
        $tokens = PersonalAccessToken::query()
            ->whereIn('id', $calls->getCollection()->pluck('personal_access_token_id')->filter()->unique())
            ->pluck('name', 'id');

        return view('admin.mcp-calls', [
            'calls'   => $calls,
            'tokens'  => $tokens,
            'filters' => $filters,
            'users'   => User::query()->orderBy('name')->get(['id', 'name']),
            'tools'   => McpCall::query()->whereNotNull('tool')->distinct()->orderBy('tool')->pluck('tool'),
            'enabled' => (bool) config('mcp_erp.enabled'),
        ]);
    }
}
