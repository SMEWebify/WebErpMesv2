<?php

namespace App\Notifications;

use App\Models\Workflow\Opportunities;
use App\Notifications\Concerns\HasMailFrom;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Opportunité affectée à un utilisateur (création ou changement de responsable).
 * Cloche et / ou e-mail selon les préférences du profil (`opportunity_notification`,
 * `opportunity_email_notification`). Envoyée par `Opportunities::booted`.
 */
class OpportunityAssignedNotification extends Notification
{
    use Queueable, HasMailFrom;

    public function __construct(private Opportunities $opportunity, private ?int $actorId = null)
    {
    }

    public function via($notifiable): array
    {
        $channels = [];
        if ($notifiable->opportunity_notification) {
            $channels[] = 'database';
        }
        if ($notifiable->opportunity_email_notification && filled($notifiable->email)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toMail($notifiable): MailMessage
    {
        $opportunity = $this->opportunity->loadMissing('companie');
        $code = trim($opportunity->label . ($opportunity->companie ? ' — ' . $opportunity->companie->label : ''));

        return $this->applyFrom(new MailMessage)
            ->subject(__('general_content.opportunity_assigned_mail_subject_trans_key', ['label' => $opportunity->label]))
            ->view('emails.notification', [
                'notifiable'  => $notifiable,
                'subject'     => __('general_content.opportunity_assigned_trans_key'),
                'icon'        => '🎯',
                'accentColor' => '#0ea5e9',
                'entityLabel' => __('general_content.opportunity_trans_key'),
                'line'        => __('general_content.opportunity_assigned_mail_line_trans_key'),
                'code'        => $code,
                'actionUrl'   => route('opportunities.show', ['id' => $opportunity->id]),
                'actionText'  => __('general_content.opportunity_assigned_mail_action_trans_key'),
            ]);
    }

    public function toArray($notifiable): array
    {
        // 'id', 'code' et 'user_id' : clés lues par la cloche et la liste du profil.
        return [
            'id'      => $this->opportunity->id,
            'code'    => $this->opportunity->label,
            'user_id' => $this->actorId,
        ];
    }

    /**
     * Icône, lien et texte dans la cloche et la liste du profil.
     *
     * @return array{icon: string, route: string, text: string}
     */
    public static function present(array $data, ?string $actorName): array
    {
        $id = $data['id'] ?? null;

        return [
            'icon'  => 'fas fa-bullseye',
            'route' => $id ? route('opportunities.show', ['id' => $id]) : url('/'),
            'text'  => __('general_content.opportunity_assigned_bell_trans_key', [
                'label' => $data['code'] ?? '',
                'name'  => $actorName ?? __('general_content.opportunity_assigned_system_trans_key'),
            ]),
        ];
    }
}
