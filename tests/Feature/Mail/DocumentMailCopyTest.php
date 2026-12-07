<?php

namespace Tests\Feature\Mail;

use App\Mail\DocumentMail;
use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\EmailLog;
use App\Models\User;
use App\Models\Workflow\Leads;
use App\Services\Mail\MailRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Copie (Cc) et copie cachée (Cci) de l'écran d'envoi des documents.
 */
class DocumentMailCopyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Companies $company;
    private CompaniesContacts $contact;
    private CompaniesAddresses $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        Permission::findOrCreate('leads-menu');
        $this->user = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@usine.test']);
        $this->user->givePermissionTo('leads-menu');
        $this->actingAs($this->user);

        app()->forgetInstance('Factory');
        app()->instance('Factory', Factory::create(['name' => 'Métallerie', 'curency' => 'EUR', 'pdf_header_font_color' => '#ddd']));

        $this->company = Companies::factory()->create(['label' => 'Tricatel']);
        $this->contact = CompaniesContacts::factory()->create(['companies_id' => $this->company->id, 'mail' => 'achat@tricatel.test']);
        $this->address = CompaniesAddresses::factory()->create(['companies_id' => $this->company->id]);
    }

    private function lead(): Leads
    {
        return Leads::create([
            'companies_id' => $this->company->id, 'companies_contacts_id' => $this->contact->id,
            'companies_addresses_id' => $this->address->id, 'source' => 'E-mail', 'subject' => 'Matrices LVD',
        ]);
    }

    private function send(Leads $lead, array $data)
    {
        return $this->post(route('email.send', ['type' => 'lead', 'id' => $lead->id]), $data + [
            'to' => 'achat@tricatel.test', 'subject' => 'Matrices LVD', 'message' => '<p>Bonjour</p>',
        ]);
    }

    public function test_cc_and_bcc_are_sent_and_logged(): void
    {
        Mail::fake();
        $lead = $this->lead();

        $this->send($lead, ['cc' => 'bob@usine.test; carole@usine.test, bob@usine.test', 'bcc' => 'alice@usine.test'])
            ->assertRedirect()->assertSessionHasNoErrors();

        Mail::assertSent(DocumentMail::class, fn (DocumentMail $mail) => $mail->hasTo('achat@tricatel.test')
            && $mail->hasCc('bob@usine.test') && $mail->hasCc('carole@usine.test')
            && $mail->hasBcc('alice@usine.test'));

        $log = $lead->emailLogs()->first();
        $this->assertSame(['bob@usine.test', 'carole@usine.test'], $log->cc);
        $this->assertSame(['alice@usine.test'], $log->bcc);
    }

    public function test_without_copy_the_mail_is_sent_as_before(): void
    {
        Mail::fake();
        $lead = $this->lead();

        $this->send($lead, [])->assertRedirect()->assertSessionHasNoErrors();

        Mail::assertSent(DocumentMail::class, fn (DocumentMail $mail) => $mail->cc === [] && $mail->bcc === []);
        $log = $lead->emailLogs()->first();
        $this->assertNull($log->cc);
        $this->assertNull($log->bcc);
    }

    public function test_recipient_is_not_copied_twice(): void
    {
        Mail::fake();
        $lead = $this->lead();

        $this->send($lead, ['cc' => 'ACHAT@tricatel.test, bob@usine.test', 'bcc' => 'bob@usine.test'])
            ->assertSessionHasNoErrors();

        $log = $lead->emailLogs()->first();
        $this->assertSame(['bob@usine.test'], $log->cc);
        $this->assertNull($log->bcc);
    }

    public function test_invalid_copy_address_is_refused_and_nothing_sent(): void
    {
        Mail::fake();
        $lead = $this->lead();

        $this->send($lead, ['cc' => 'bob@usine.test, pas-une-adresse'])->assertSessionHasErrors('cc');

        Mail::assertNothingSent();
        $this->assertSame(0, EmailLog::count());
    }

    public function test_too_many_copies_are_refused(): void
    {
        Mail::fake();
        $addresses = implode(',', array_map(fn ($i) => "u{$i}@usine.test", range(1, MailRecipients::MAX_PER_FIELD + 1)));

        $this->send($this->lead(), ['bcc' => $addresses])->assertSessionHasErrors('bcc');
        Mail::assertNothingSent();
    }

    public function test_screen_suggests_me_colleagues_and_company_contacts(): void
    {
        User::factory()->create(['name' => 'Bob Durand', 'email' => 'bob@usine.test']);
        CompaniesContacts::factory()->create(['companies_id' => $this->company->id, 'first_name' => 'Jean', 'name' => 'Compta', 'mail' => 'compta@tricatel.test']);

        $this->get(route('email.create', ['type' => 'lead', 'id' => $this->lead()->id]))
            ->assertOk()
            ->assertSee('name="cc"', false)
            ->assertSee('name="bcc"', false)
            ->assertSee('alice@usine.test')
            ->assertSee('bob@usine.test')
            ->assertSee('compta@tricatel.test');
    }

    public function test_resend_keeps_the_copies(): void
    {
        Mail::fake();
        $lead = $this->lead();
        $this->send($lead, ['cc' => 'bob@usine.test', 'bcc' => 'carole@usine.test']);
        Mail::fake();
        $this->user->givePermissionTo(Permission::findOrCreate('your-company-menu'));

        $this->post(route('admin.email-logs.resend', $lead->emailLogs()->first()))
            ->assertRedirect()->assertSessionHasNoErrors();

        Mail::assertSent(DocumentMail::class, fn (DocumentMail $mail) => $mail->hasCc('bob@usine.test') && $mail->hasBcc('carole@usine.test'));
        $this->assertSame(['bob@usine.test'], $lead->emailLogs()->latest('id')->first()->cc);
    }

    public function test_parse_splits_on_commas_semicolons_and_spaces(): void
    {
        $this->assertSame(['a@x.fr', 'b@y.fr', 'c@z.fr'], MailRecipients::parse(" a@x.fr;b@y.fr ,\n c@z.fr A@X.FR "));
        $this->assertSame([], MailRecipients::parse(null));
    }
}
