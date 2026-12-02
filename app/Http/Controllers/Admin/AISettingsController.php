<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Integrations\AISetting;
use App\Services\AI\AISettingsResolver;
use App\Services\AI\Providers\ToolAwareOpenAICompatibleProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Throwable;

/**
 * Configuration de l'assistant IA — écran d'admin unique.
 *
 * Volontairement sans multi-tenant : une instance = une clé. Deux familles
 * de providers sont câblées : Claude (API Messages) et OVHcloud AI Endpoints
 * (API compatible OpenAI, hébergée en France).
 */
class AISettingsController extends Controller
{
    /**
     * Providers connus. Seuls ceux marqués enabled=true sont sélectionnables.
     * Modèle et URL par défaut : lus dans config/ai.php (`providers()`), sauf
     * ceux écrits ici (Claude : racine de l'API ; OpenAI : pas encore en config).
     * key : `required` (clé obligatoire), `anonymous` (sans clé, débit limité),
     * `none` (serveur installé chez le client, pas de clé).
     */
    private const PROVIDERS = [
        'claude'  => ['label' => 'Anthropic Claude', 'enabled' => true, 'key' => 'required', 'key_placeholder' => 'sk-ant-...', 'base_url' => 'https://api.anthropic.com'],
        'ovh'     => ['label' => 'OVHcloud AI Endpoints (hébergé en France)', 'enabled' => true, 'key' => 'anonymous', 'key_placeholder' => 'Jeton AI Endpoints (facultatif)'],
        'openai'  => ['label' => 'OpenAI (GPT-4o…)', 'enabled' => false, 'key' => 'required', 'key_placeholder' => 'sk-...', 'default_model' => 'gpt-4o-mini', 'base_url' => ''],
        'mistral' => ['label' => 'Mistral AI (La Plateforme, Union européenne)', 'enabled' => true, 'key' => 'required', 'key_placeholder' => 'Clé La Plateforme'],
        'ollama'  => ['label' => 'Ollama (installé chez vous, rien ne sort du réseau)', 'enabled' => true, 'key' => 'none', 'key_placeholder' => 'Aucune (sauf serveur protégé)'],
    ];

    public function __construct(private readonly AISettingsResolver $resolver) {}

    public function index(): View
    {
        $setting  = AISetting::current();
        $envKey   = (string) config('ai.providers.claude.api_key', '');
        $resolved = $this->resolver->active();

        return view('integrations.ai', [
            'setting'       => $setting,
            'providers'     => $this->providers(),
            'source'        => $resolved['source'],           // 'db' | 'env'
            'active'        => $resolved['provider'],
            'env_key_set'   => $resolved['provider'] === 'claude' && $envKey !== '',
            'has_key'       => ! empty($resolved['api_key']),
            'default_model' => $resolved['model'],
            'personal_data_by' => $setting?->personal_data_allowed_by
                ? \App\Models\User::withTrashed()->whereKey($setting->personal_data_allowed_by)->value('name')
                : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'provider'        => 'required|string|in:' . implode(',', array_keys(self::PROVIDERS)),
            // Optionnel : on autorise à ne pas retaper la clé pour ne changer que le modèle.
            'api_key'         => 'nullable|string|max:512',
            'model'           => 'nullable|string|max:120',
            'max_tokens'      => 'required|integer|min:256|max:8192',
            'timeout_seconds' => 'required|integer|min:5|max:300',
            'base_url'        => 'nullable|url|max:255',
            'is_active'       => 'nullable|boolean',
            'allow_personal_data' => 'nullable|boolean',
        ]);

        // Provider grisé côté UI mais quelqu'un pourrait POSTer directement : refuser proprement.
        if (! self::PROVIDERS[$validated['provider']]['enabled']) {
            return back()->withErrors(['provider' => 'Ce provider n\'est pas encore branché.'])->withInput();
        }

        $setting = AISetting::current() ?? new AISetting();

        // Changer de provider sans saisir de clé : l'ancienne clé appartient à
        // l'autre plateforme, on ne l'envoie pas chez le nouveau (fuite + 401).
        $providerChanged = $setting->exists && $setting->provider !== $validated['provider'];
        if ($providerChanged && empty($validated['api_key'])) {
            $setting->api_key = null;
        }

        // Provider compatible OpenAI à clé obligatoire (Mistral) : ni saisie, ni clé
        // gardée, ni clé du .env → refus, plutôt qu'un 401 à la première question.
        $provider = $validated['provider'];
        if ($provider !== 'claude' && self::PROVIDERS[$provider]['key'] === 'required'
            && empty($validated['api_key']) && empty($setting->api_key)
            && empty(config("ai.providers.{$provider}.api_key"))) {
            return back()->withErrors(['api_key' => 'Ce provider exige une clé API.'])->withInput();
        }

        $setting->provider        = $validated['provider'];
        $setting->model           = ($validated['model'] ?? null) ?: null;
        $setting->max_tokens      = $validated['max_tokens'];
        $setting->timeout_seconds = $validated['timeout_seconds'];
        $setting->base_url        = ($validated['base_url'] ?? null) ?: null;
        $setting->is_active       = (bool) ($validated['is_active'] ?? true);

        // On ne remplace la clé que si l'utilisateur en a saisi une nouvelle.
        if (! empty($validated['api_key'])) {
            $setting->api_key = $validated['api_key'];
        }

        // Données personnelles : l'autorisation vaut pour un provider. En changer
        // la retire, elle se redonne en connaissance du nouveau destinataire.
        $allow = ! $providerChanged && (bool) ($validated['allow_personal_data'] ?? false);
        $withdrawn = $providerChanged && $setting->allow_personal_data;
        if ($allow !== (bool) $setting->allow_personal_data) {
            $setting->allow_personal_data      = $allow;
            $setting->personal_data_allowed_at = $allow ? now() : null;
            $setting->personal_data_allowed_by = $allow ? $request->user()?->id : null;
        }

        $setting->save();
        $this->resolver->forget();

        return redirect()
            ->route('admin.integrations.ai.index')
            ->with('success', $withdrawn
                ? 'Configuration IA enregistrée. L\'autorisation d\'envoyer des données personnelles a été retirée avec le changement de provider : redonnez-la si le nouveau provider convient.'
                : 'Configuration IA enregistrée.');
    }

    /** PROVIDERS complétés du modèle et de l'URL par défaut de config/ai.php. */
    private function providers(): array
    {
        return collect(self::PROVIDERS)->map(fn (array $info, string $key) => $info + [
            'default_model' => (string) config("ai.providers.{$key}.default_model", ''),
            'base_url'      => (string) config("ai.providers.{$key}.base_url", ''),
        ])->all();
    }

    /**
     * Import 1-clic : recopie ANTHROPIC_API_KEY du .env vers la base et
     * l'y chiffre. Permet de dépeupler le .env sans double saisie.
     */
    public function importFromEnv(): RedirectResponse
    {
        $envKey = (string) config('ai.providers.claude.api_key', '');

        if ($envKey === '') {
            return back()->withErrors(['api_key' => 'Aucune ANTHROPIC_API_KEY trouvée dans le .env.']);
        }

        $setting = AISetting::current() ?? new AISetting();
        $setting->fill([
            'provider'        => 'claude',
            'api_key'         => $envKey,
            'model'           => $setting->model ?: config('ai.providers.claude.default_model'),
            'max_tokens'      => $setting->max_tokens ?: (int) config('ai.providers.claude.max_tokens', 2048),
            'timeout_seconds' => $setting->timeout_seconds ?: (int) config('ai.providers.claude.timeout', 60),
            'is_active'       => true,
        ]);
        $setting->save();
        $this->resolver->forget();

        return redirect()
            ->route('admin.integrations.ai.index')
            ->with('success', 'Clé importée depuis le .env — vous pouvez maintenant la retirer du fichier.');
    }

    /**
     * Appel réel à l'API Claude avec un prompt minimal pour valider la clé.
     * Renvoie du JSON pour un test asynchrone côté page.
     */
    public function test(): JsonResponse
    {
        if ($this->resolver->activeProvider() !== 'claude') {
            return $this->testOpenAICompatible($this->resolver->active());
        }

        $config = $this->resolver->claude();

        if (empty($config['api_key'])) {
            return response()->json([
                'ok'      => false,
                'message' => 'Aucune clé API configurée.',
            ]);
        }

        try {
            $response = Http::withHeaders([
                'x-api-key'         => $config['api_key'],
                'anthropic-version' => $this->resolver->claudeApiVersion(),
                'content-type'      => 'application/json',
            ])
                ->timeout(10)
                ->post($this->resolver->claudeEndpoint(), [
                    'model'      => $config['model'] ?? 'claude-haiku-4-5-20251001',
                    'max_tokens' => 20,
                    'messages'   => [['role' => 'user', 'content' => 'Réponds uniquement par : OK']],
                ]);

            if ($response->failed()) {
                return response()->json([
                    'ok'      => false,
                    'status'  => $response->status(),
                    'message' => $response->json('error.message') ?? 'Erreur API.',
                ]);
            }

            $data  = $response->json();
            $reply = $data['content'][0]['text'] ?? '';

            return response()->json([
                'ok'      => true,
                'message' => 'Connexion réussie.',
                'model'   => $data['model']  ?? null,
                'reply'   => mb_substr($reply, 0, 80),
                'source'  => $config['source'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok'      => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Test d'un endpoint compatible OpenAI. En cas d'échec, on liste les
     * modèles exposés : un identifiant mal orthographié est l'erreur la plus
     * fréquente (le catalogue OVH évolue et la casse compte).
     */
    private function testOpenAICompatible(array $config): JsonResponse
    {
        $http = fn () => Http::acceptJson()->timeout(15)
            ->when(! empty($config['api_key']), fn ($h) => $h->withToken($config['api_key']));

        try {
            $response = $http()->post($config['base_url'] . '/chat/completions', [
                'model'      => $config['model'],
                'max_tokens' => 20,
                'messages'   => [['role' => 'user', 'content' => 'Réponds uniquement par : OK']],
            ]);

            if ($response->failed()) {
                $message = ToolAwareOpenAICompatibleProvider::errorMessage($response->json(), $response->body());

                $models = [];
                try {
                    $models = collect($http()->get($config['base_url'] . '/models')->json('data') ?? [])
                        ->pluck('id')->filter()->sort()->values()->all();
                } catch (Throwable) {
                    // La liste n'est qu'une aide au diagnostic.
                }

                return response()->json([
                    'ok'      => false,
                    'status'  => $response->status(),
                    'message' => $message,
                    'models'  => $models,
                ]);
            }

            $data = $response->json();

            return response()->json([
                'ok'      => true,
                'message' => empty($config['api_key']) && self::PROVIDERS[$config['provider']]['key'] === 'anonymous'
                    ? 'Connexion réussie (accès anonyme, débit limité).'
                    : 'Connexion réussie.',
                'model'   => $data['model'] ?? $config['model'],
                'reply'   => mb_substr((string) ($data['choices'][0]['message']['content'] ?? ''), 0, 80),
                'source'  => $config['source'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok'      => false,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
