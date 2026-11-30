<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\User;
use App\Models\Workflow\Orders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Carte « Email attachés » des fiches document : le message envoyé se relit
 * dans une fenêtre, nettoyé (aucun script ne passe).
 */
class DocumentEmailListTest extends TestCase
{
    use RefreshDatabase;

    public function test_sent_message_is_readable_and_cleaned(): void
    {
        $user  = User::factory()->create(['name' => 'Jeanne Envoi']);
        $order = Orders::factory()->create();
        $log   = $order->emailLogs()->create([
            'to'              => 'client@example.test',
            'subject'         => 'Votre commande',
            'message'         => '<p>Bonjour, voici la commande.</p><script>alert(1)</script>',
            'status'          => EmailLog::STATUS_SENT,
            'sent_at'         => now(),
            'sent_by_user_id' => $user->id,
        ]);

        $html = view('include.email-list', ['mailsList' => $order->emailLogs])->render();

        $this->assertStringContainsString('id="email-log-'.$log->id.'"', $html);
        $this->assertStringContainsString('Bonjour, voici la commande.', $html);
        $this->assertStringContainsString('Jeanne Envoi', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_empty_list_renders_without_modal(): void
    {
        $order = Orders::factory()->create();

        $html = view('include.email-list', ['mailsList' => $order->emailLogs])->render();

        $this->assertStringNotContainsString('modal fade', $html);
    }
}
