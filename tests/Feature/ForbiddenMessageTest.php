<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Un refus 403 doit dire à l'utilisateur ce qui lui manque : un `abort(403)` sans
 * texte arrivait vide à l'écran, qui affichait alors son message générique
 * (« Erreur lors de la création de la commande »).
 */
class ForbiddenMessageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        app()->setLocale('fr');

        Route::middleware('web')->post('/_test/forbidden/bare', fn () => abort(403));
        Route::middleware('web')->post('/_test/forbidden/custom', fn () => abort(403, 'Devis verrouillé.'));
    }

    public function test_a_bare_403_gets_an_explicit_message_in_both_keys(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->postJson('/_test/forbidden/bare')->assertForbidden();

        $this->assertSame(__('forbidden.generic'), $response->json('message'));
        $this->assertSame(__('forbidden.generic'), $response->json('error'));
    }

    public function test_a_message_written_by_our_code_is_kept(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson('/_test/forbidden/custom')
            ->assertForbidden()
            ->assertJsonPath('error', 'Devis verrouillé.')
            ->assertJsonPath('message', 'Devis verrouillé.');
    }

    public function test_a_missing_permission_is_named(): void
    {
        Permission::findOrCreate('quotes-menu', 'web');
        $this->actingAs(User::factory()->create());
        $quote = Quotes::factory()->create(['statu' => 1]);

        $response = $this->postJson(route('quotes.lines.json.store-order', ['quoteId' => $quote->id]), ['line_ids' => [1]])
            ->assertForbidden();

        $this->assertStringContainsString('quotes-menu', $response->json('error'));
        $this->assertSame($response->json('error'), $response->json('message'));
    }

    public function test_the_403_page_names_the_missing_permission(): void
    {
        Permission::findOrCreate('quotes-menu', 'web');
        $this->actingAs(User::factory()->create());
        $quote = Quotes::factory()->create(['statu' => 1]);

        $this->get(route('quotes.show', ['id' => $quote->id]))
            ->assertForbidden()
            ->assertSee('quotes-menu');
    }
}
