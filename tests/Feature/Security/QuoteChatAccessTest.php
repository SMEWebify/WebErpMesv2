<?php

namespace Tests\Feature\Security;

use App\Models\Chat;
use App\Models\User;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * AKAR-2027-139 : le fil de discussion d'un devis avec le client (`chats.index`,
 * `chats.store`) exige le droit des devis, un type de document connu et un document
 * existant. Avant, `has.role` seul : toute l'usine lisait et écrivait au client.
 */
class QuoteChatAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
        ]);
    }

    private function user(array $permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $name) {
            $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }

        return $user;
    }

    private function quoteWithCustomerMessage(): Quotes
    {
        $quote = Quotes::factory()->create(['statu' => 2]);
        Chat::create(['label' => 'Message du client', 'user_id' => null, 'related_id' => $quote->id, 'related_type' => 'Quotes']);

        return $quote;
    }

    public function test_a_user_without_the_quotes_right_can_neither_read_nor_write(): void
    {
        $quote = $this->quoteWithCustomerMessage();
        $this->actingAs($this->user(['products-menu']));

        $this->getJson(route('chats.index', ['related_id' => $quote->id, 'related_type' => 'Quotes']))
            ->assertForbidden();
        $this->postJson(route('chats.store'), ['label' => 'Prix confirmé à -30 %', 'related_id' => $quote->id, 'related_type' => 'Quotes'])
            ->assertForbidden();

        $this->assertSame(1, Chat::count());
    }

    public function test_a_user_with_the_quotes_right_reads_and_writes(): void
    {
        $quote = $this->quoteWithCustomerMessage();
        $this->actingAs($this->user(['quotes-menu']));

        $this->getJson(route('chats.index', ['related_id' => $quote->id, 'related_type' => 'Quotes']))
            ->assertOk()->assertJsonPath('0.label', 'Message du client');
        $this->postJson(route('chats.store'), ['label' => 'Bien reçu', 'related_id' => $quote->id, 'related_type' => 'Quotes'])
            ->assertCreated();
    }

    public function test_unknown_types_and_missing_documents_are_refused(): void
    {
        $this->actingAs($this->user(['quotes-menu']));

        $this->postJson(route('chats.store'), ['label' => 'x', 'related_id' => 1, 'related_type' => 'Orders'])
            ->assertStatus(422);
        $this->postJson(route('chats.store'), ['label' => 'x', 'related_id' => 999999, 'related_type' => 'Quotes'])
            ->assertNotFound();
        $this->getJson(route('chats.index', ['related_id' => 999999, 'related_type' => 'Quotes']))
            ->assertNotFound();

        $this->assertSame(0, Chat::count());
    }
}
