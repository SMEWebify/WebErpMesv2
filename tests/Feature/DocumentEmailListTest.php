<?php

namespace Tests\Feature;

use App\Mail\DocumentMail;
use App\Models\EmailLog;
use App\Models\User;
use App\Models\Workflow\Leads;
use App\Models\Workflow\Orders;
use App\Services\Documents\DocumentPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Carte « Email attachés » des fiches document : le message envoyé se relit
 * dans une fenêtre, nettoyé (aucun script ne passe), avec le PDF parti et la
 * pièce jointe manuelle.
 */
class DocumentEmailListTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        Storage::fake('local');
    }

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
        // Envoi d'avant l'archivage : signalé, pas de lien.
        $this->assertStringContainsString(__('general_content.email_pdf_not_archived_trans_key'), $html);
        $this->assertStringNotContainsString(route('email-logs.file', [$log, 'pdf']), $html);
    }

    public function test_empty_list_renders_without_modal(): void
    {
        $order = Orders::factory()->create();

        $html = view('include.email-list', ['mailsList' => $order->emailLogs])->render();

        $this->assertStringNotContainsString('modal fade', $html);
    }

    public function test_sending_keeps_the_pdf_and_the_attachment_readable(): void
    {
        $this->actingAs(User::factory()->create());
        Mail::fake();
        $this->mock(DocumentPdfService::class, function ($mock) {
            $mock->shouldReceive('render')->andReturn('%PDF-1.4 envoyé');
            $mock->shouldReceive('fileName')->andReturn('Commande-CMD-1.pdf');
        });
        $order = Orders::factory()->create();

        $this->post(route('email.send', ['type' => 'order', 'id' => $order->id]), [
            'to'         => 'client@example.test',
            'subject'    => 'Commande',
            'message'    => '<p>Bonjour</p>',
            'attachment' => UploadedFile::fake()->createWithContent('plan.dxf', 'DXF'),
        ])->assertRedirect();

        Mail::assertSent(DocumentMail::class);
        $log = $order->emailLogs()->sole();
        $this->assertSame('Commande-CMD-1.pdf', $log->pdf_name);
        Storage::disk('local')->assertExists($log->pdf_path);

        $pdf = $this->get(route('email-logs.file', [$log, 'pdf']))->assertOk();
        $this->assertSame('%PDF-1.4 envoyé', $pdf->streamedContent());
        $this->assertStringContainsString('inline', $pdf->headers->get('Content-Disposition'));

        $file = $this->get(route('email-logs.file', [$log, 'attachment']))->assertOk();
        $this->assertStringContainsString('attachment; filename=plan.dxf', $file->headers->get('Content-Disposition'));
        $this->assertSame('application/octet-stream', $file->headers->get('Content-Type'));

        $html = view('include.email-list', ['mailsList' => $order->fresh()->emailLogs])->render();
        $this->assertStringContainsString(route('email-logs.file', [$log, 'pdf']), $html);
        $this->assertStringContainsString('plan.dxf', $html);
    }

    public function test_missing_file_is_404_and_lead_mail_needs_the_module(): void
    {
        $this->actingAs(User::factory()->create());
        Permission::findOrCreate('leads-menu');
        $order = Orders::factory()->create();
        $log   = $order->emailLogs()->create(['to' => 'a@b.test', 'subject' => 'x', 'message' => 'x']);

        $this->get(route('email-logs.file', [$log, 'pdf']))->assertNotFound();

        Storage::disk('local')->put('attachments/x.txt', 'x');
        $leadLog = new EmailLog(['to' => 'a@b.test', 'subject' => 'x', 'message' => 'x', 'attachment' => 'attachments/x.txt']);
        $leadLog->forceFill(['emailable_type' => Leads::class, 'emailable_id' => 1])->save();

        // GrantsModulePermissions donne leads-menu : on le retire pour vérifier le refus.
        auth()->user()->revokePermissionTo('leads-menu');
        $this->get(route('email-logs.file', [$leadLog, 'attachment']))->assertForbidden();

        // Même règle pour un document de vente : le droit de son module (son PDF).
        auth()->user()->revokePermissionTo('orders-menu');
        Storage::disk('local')->put('email-logs/x.pdf', '%PDF');
        $log->forceFill(['pdf_path' => 'email-logs/x.pdf'])->save();
        $this->get(route('email-logs.file', [$log, 'pdf']))->assertForbidden();
    }

    public function test_purge_removes_the_archived_files(): void
    {
        $order = Orders::factory()->create();
        $log   = $order->emailLogs()->create(['to' => 'a@b.test', 'subject' => 'x', 'message' => 'x']);
        $log->archivePdf('%PDF', 'a.pdf');
        $log->forceFill(['created_at' => now()->subYears(2)])->save();
        $path = $log->fresh()->pdf_path;

        $this->artisan('rgpd:purge')->assertSuccessful();

        $this->assertDatabaseMissing('email_logs', ['id' => $log->id]);
        Storage::disk('local')->assertMissing($path);
    }
}
