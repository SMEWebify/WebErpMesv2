<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Votre société → Tokens API. Un jeton est créé pour l'utilisateur choisi (de
 * préférence un compte technique dédié à l'intégration) avec les seules capacités
 * cochées (config/api_tokens.php) : il agit avec les droits de cet utilisateur.
 * Plus de jeton « * » : ceux d'avant restent valides et sont signalés.
 */
class ApiTokenController extends Controller
{
    public function index()
    {
        $tokens = PersonalAccessToken::with('tokenable')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (PersonalAccessToken $t) => $this->present($t));

        return view('admin.api-tokens', [
            'tokens'    => $tokens,
            'users'     => $this->users(),
            'abilities' => $this->abilities(),
            'durations' => collect(config('api_tokens.durations'))
                ->keys()
                ->map(fn ($key) => ['key' => $key, 'label' => __("api_tokens.durations.$key")])
                ->values(),
            'defaultDuration' => config('api_tokens.default_duration'),
        ]);
    }

    public function store(Request $request)
    {
        $abilities = array_keys(config('api_tokens.abilities'));

        $validated = $request->validate([
            'name'        => 'required|string|max:100',
            'user_id'     => ['required', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'abilities'   => 'required|array|min:1',
            'abilities.*' => ['string', 'distinct', Rule::in($abilities)],
            'duration'    => ['required', Rule::in(array_keys(config('api_tokens.durations')))],
        ]);

        $owner = User::findOrFail($validated['user_id']);
        $months = config('api_tokens.durations')[$validated['duration']];
        $expiresAt = $months === null ? null : now()->addMonthsNoOverflow($months);

        $token = $owner->createToken($validated['name'], array_values($validated['abilities']), $expiresAt);

        activity()
            ->causedBy($request->user())
            ->performedOn($owner)
            ->withProperties([
                'token_id'   => $token->accessToken->id,
                'name'       => $validated['name'],
                'abilities'  => array_values($validated['abilities']),
                'expires_at' => $expiresAt?->toIso8601String(),
            ])
            ->log('api_token_created');

        return response()->json([
            'plain_token' => $token->plainTextToken,
            'token'       => $this->present($token->accessToken->setRelation('tokenable', $owner)),
            'warnings'    => $this->missingPermissions($owner, $validated['abilities']),
        ]);
    }

    /**
     * Corrige un jeton existant sans en changer le secret : l'intégration qui l'utilise
     * continue de fonctionner. Champ absent = inchangé ; `abilities` remplace la liste
     * (un jeton « * » devient ainsi restreint, jamais l'inverse) ; `duration` repart
     * d'aujourd'hui.
     */
    public function update(Request $request, PersonalAccessToken $token)
    {
        $abilities = array_keys(config('api_tokens.abilities'));

        $validated = $request->validate([
            'name'        => 'sometimes|required|string|max:100',
            'user_id'     => ['sometimes', 'required', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'abilities'   => 'sometimes|required|array|min:1',
            'abilities.*' => ['string', 'distinct', Rule::in($abilities)],
            'duration'    => ['sometimes', 'required', Rule::in(array_keys(config('api_tokens.durations')))],
        ]);

        $before = $this->present($token->loadMissing('tokenable'));

        if (array_key_exists('name', $validated)) {
            $token->name = $validated['name'];
        }
        if (array_key_exists('user_id', $validated)) {
            $token->tokenable_type = User::class;
            $token->tokenable_id = $validated['user_id'];
        }
        if (array_key_exists('abilities', $validated)) {
            $token->abilities = array_values($validated['abilities']);
        }
        if (array_key_exists('duration', $validated)) {
            $months = config('api_tokens.durations')[$validated['duration']];
            $token->expires_at = $months === null ? null : now()->addMonthsNoOverflow($months);
        }
        $token->save();

        $owner = User::findOrFail($token->tokenable_id);
        $token->setRelation('tokenable', $owner);
        $after = $this->present($token);

        $changes = collect(['name', 'user_id', 'abilities', 'expires_at'])
            ->filter(fn ($key) => $before[$key] !== $after[$key])
            ->mapWithKeys(fn ($key) => [$key => ['old' => $before[$key], 'new' => $after[$key]]]);

        if ($changes->isNotEmpty()) {
            activity()
                ->causedBy($request->user())
                ->performedOn($owner)
                ->withProperties(['token_id' => $token->id, 'changes' => $changes->all()])
                ->log('api_token_updated');
        }

        return response()->json([
            'token'    => $after,
            'warnings' => $after['legacy'] ? [] : $this->missingPermissions($owner, $after['abilities']),
        ]);
    }

    public function destroy(Request $request, PersonalAccessToken $token)
    {
        activity()
            ->causedBy($request->user())
            ->performedOn($token->tokenable ?? $request->user())
            ->withProperties(['token_id' => $token->id, 'name' => $token->name])
            ->log('api_token_revoked');

        $token->delete();

        return response()->json(['success' => true]);
    }

    /** @return array<string, mixed> */
    private function present(PersonalAccessToken $t): array
    {
        $abilities = (array) $t->abilities;

        return [
            'id'           => $t->id,
            'name'         => $t->name,
            'abilities'    => $abilities,
            'legacy'       => in_array('*', $abilities, true),
            'expires_at'   => $t->expires_at?->toISOString(),
            'last_used_at' => $t->last_used_at?->toISOString(),
            'created_at'   => $t->created_at->toISOString(),
            'user_id'      => $t->tokenable_id,
            'user'         => $t->tokenable?->name ?? '—',
        ];
    }

    /** Utilisateurs actifs, avec les permissions de capacité qu'ils détiennent (avertissement à l'écran). */
    private function users(): Collection
    {
        $permissions = collect(config('api_tokens.abilities'))->pluck('permission')->filter()->unique()->values();

        return User::with(['roles.permissions', 'permissions'])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u) => [
                'id'          => $u->id,
                'name'        => $u->name,
                'permissions' => $permissions->filter(fn ($p) => $u->can($p))->values(),
            ]);
    }

    private function abilities(): Collection
    {
        return collect(config('api_tokens.abilities'))->map(fn ($def, $key) => [
            'key'        => $key,
            'label'      => __("api_tokens.abilities.$key.label"),
            'hint'       => __("api_tokens.abilities.$key.hint"),
            'permission' => $def['permission'] ?? null,
            'warning'    => isset($def['permission'])
                ? __('api_tokens.missing_permission', ['permission' => $def['permission']])
                : null,
        ])->values();
    }

    /** @return list<string> capacités dont le propriétaire n'a pas la permission */
    private function missingPermissions(User $owner, array $abilities): array
    {
        return collect($abilities)
            ->filter(fn ($a) => ($p = config("api_tokens.abilities.$a.permission")) && ! $owner->can($p))
            ->map(fn ($a) => __('api_tokens.missing_permission', ['permission' => config("api_tokens.abilities.$a.permission")]))
            ->values()
            ->all();
    }
}
