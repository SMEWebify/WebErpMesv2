<?php

namespace Tests\Feature\AI;

use App\Models\Integrations\AISetting;
use App\Models\User;
use App\Services\AI\AIGateway;
use App\Services\AI\AISettingsResolver;
use App\Services\AI\DirectTextCompletion;
use App\Services\AI\Modules\ERPAssistantModule;
use App\Services\AI\Tools\ERPToolRegistry;
use App\Services\AI\Tools\QuoteQueryTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

/**
 * Mistral AI (La Plateforme) et Ollama (installé chez le client) : mêmes
 * fonctions que OVH par l'API compatible OpenAI, avec leur URL par défaut.
 */
class MistralOllamaProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function use(string $provider, ?string $key, ?string $model = null): void
    {
        AISetting::create([
            'provider' => $provider, 'api_key' => $key, 'model' => $model,
            'max_tokens' => 1024, 'timeout_seconds' => 30, 'is_active' => true,
        ]);
        app(AISettingsResolver::class)->forget();
        $this->app->forgetInstance(AIGateway::class);
        $this->app->forgetInstance(ERPAssistantModule::class);
    }

    private function admin()
    {
        $this->withoutMiddleware();
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());

        return $this->actingAs(User::factory()->create());
    }

    public function test_mistral_runs_the_assistant_tool_loop_on_its_official_endpoint(): void
    {
        $this->use('mistral', 'mistral-key');

        $registry = Mockery::mock(ERPToolRegistry::class);
        $registry->shouldReceive('definitions')->andReturn([QuoteQueryTool::definition()]);
        $registry->shouldReceive('dispatch')->once()->with('search_quotes', ['client' => 'ACME'])
            ->andReturn(['quotes' => [['code' => 'DV-001']]]);
        $this->app->instance(ERPToolRegistry::class, $registry);

        Http::fakeSequence('https://api.mistral.ai/v1/chat/completions')
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
                'id' => 'abc123XYZ', 'type' => 'function',
                'function' => ['name' => 'search_quotes', 'arguments' => '{"client":"ACME"}'],
            ]]]]]])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Devis DV-001']]]]);

        $response = app(ERPAssistantModule::class)->chat('Devis ACME ?', [], 'fr');

        $this->assertTrue($response->success, (string) $response->error);
        $this->assertSame('Devis DV-001', $response->content);
        $this->assertSame('tool_mistral', $response->provider);

        $first = Http::recorded()->first()[0];
        $this->assertSame('Bearer mistral-key', $first->header('Authorization')[0]);
        $this->assertSame('mistral-small-latest', $first['model']);
    }

    public function test_ollama_answers_from_the_local_server_without_a_key(): void
    {
        $this->use('ollama', null);

        // Ollama peut rendre les arguments d'outil en objet plutôt qu'en chaîne JSON.
        $registry = Mockery::mock(ERPToolRegistry::class);
        $registry->shouldReceive('definitions')->andReturn([QuoteQueryTool::definition()]);
        $registry->shouldReceive('dispatch')->once()->with('search_quotes', ['client' => 'ACME'])
            ->andReturn(['quotes' => []]);
        $this->app->instance(ERPToolRegistry::class, $registry);

        Http::fakeSequence('http://127.0.0.1:11434/v1/chat/completions')
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '', 'tool_calls' => [[
                'id' => 'call_0', 'type' => 'function',
                'function' => ['name' => 'search_quotes', 'arguments' => ['client' => 'ACME']],
            ]]]]]])
            ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Aucun devis.']]]]);

        $response = app(ERPAssistantModule::class)->chat('Devis ACME ?', [], 'fr');

        $this->assertTrue($response->success, (string) $response->error);
        $this->assertSame('tool_ollama', $response->provider);
        Http::assertSent(fn (ClientRequest $r) => ! $r->hasHeader('Authorization') && $r['model'] === 'qwen2.5:7b');
    }

    public function test_direct_text_features_use_the_chosen_provider(): void
    {
        $this->use('ollama', null, 'mistral-nemo');
        Http::fake(['http://127.0.0.1:11434/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => 'Texte corrigé']]],
        ])]);

        $completion = app(DirectTextCompletion::class);

        $this->assertTrue($completion->isAvailable());
        $this->assertSame('ollama', $completion->provider());
    }

    public function test_the_settings_page_offers_both_providers(): void
    {
        $this->use('ollama', null);

        $this->admin()->get(route('admin.integrations.ai.index'))
            ->assertOk()
            ->assertSee('Mistral AI (La Plateforme, Union européenne)')
            ->assertSee('Ollama (installé chez vous, rien ne sort du réseau)')
            ->assertSee('Sans clé');
    }

    public function test_mistral_cannot_be_saved_without_a_key(): void
    {
        config(['ai.providers.mistral.api_key' => null]);

        $this->admin()->put(route('admin.integrations.ai.update'), [
            'provider' => 'mistral', 'max_tokens' => 2048, 'timeout_seconds' => 30, 'is_active' => 1,
        ])->assertSessionHasErrors('api_key');
        $this->assertNull(AISetting::current());

        $this->flushSession();
        $this->admin()->put(route('admin.integrations.ai.update'), [
            'provider' => 'mistral', 'api_key' => 'mistral-key', 'max_tokens' => 2048, 'timeout_seconds' => 30, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('mistral', AISetting::current()->provider);
    }

    public function test_ollama_is_saved_without_a_key_and_tested_on_its_url(): void
    {
        $this->admin()->put(route('admin.integrations.ai.update'), [
            'provider' => 'ollama', 'max_tokens' => 2048, 'timeout_seconds' => 120, 'is_active' => 1,
            'base_url' => 'http://192.168.1.20:11434/v1',
        ])->assertSessionHasNoErrors();
        app(AISettingsResolver::class)->forget();

        Http::fake(['http://192.168.1.20:11434/v1/chat/completions' => Http::response([
            'model' => 'qwen2.5:7b', 'choices' => [['message' => ['content' => 'OK']]],
        ])]);

        $this->admin()->postJson(route('admin.integrations.ai.test'))
            ->assertJson(['ok' => true, 'message' => 'Connexion réussie.']);
    }

    /** Chaque provider a sa destination dans chaque langue des dictées : jamais le texte d'un autre. */
    public function test_every_provider_has_a_privacy_notice_in_every_dictation_language(): void
    {
        $providers = ['claude', ...AISettingsResolver::OPENAI_COMPATIBLE];
        $notices = ['quote_dictation' => ['fr', 'en', 'de', 'it'], 'lead_dictation' => ['fr', 'en']];

        foreach ($notices as $file => $locales) {
            foreach ($locales as $locale) {
                app()->setLocale($locale);
                foreach ($providers as $provider) {
                    $this->assertTrue(trans()->hasForLocale("ai_providers.destination.{$provider}", $locale), "{$locale} : {$provider}");
                    $notice = AISettingsResolver::privacyNotice("{$file}.privacy_text", $provider);
                    $this->assertStringNotContainsString(':destination', $notice);
                }
            }
        }

        app()->setLocale('fr');
        $this->assertStringContainsString('Mistral AI', AISettingsResolver::privacyNotice('quote_dictation.privacy_text', 'mistral'));
    }
}
