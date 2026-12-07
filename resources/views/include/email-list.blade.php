{{-- E-mails envoyés depuis le document : liste + lecture du message dans une fenêtre.
     PDF du document gardé à l'envoi depuis le 01/12/2026 (EmailLog::archivePdf), pas avant. --}}
@php($mailsList = $mailsList->loadMissing('sender')->sortByDesc('created_at'))
<x-adminlte-card title="{{ __('general_content.attached_mail_trans_key') }}{{ $mailsList->isNotEmpty() ? ' ('.$mailsList->count().')' : '' }}" theme="secondary" theme-mode="outline" collapsible="collapsed" maximizable>
    @if($mailsList->isEmpty())
        <p class="mb-0">{{ __('general_content.no_data_trans_key') }}</p>
    @else
        {{-- Liste et non tableau : la carte vit souvent dans une colonne étroite. --}}
        <div class="list-group list-group-flush mx-n3 my-n2">
            @foreach($mailsList as $email)
                <button type="button" class="list-group-item list-group-item-action px-3 py-2"
                        data-bs-toggle="modal" data-bs-target="#email-log-{{ $email->id }}"
                        title="{{ __('general_content.view_trans_key') }}">
                    <div class="d-flex align-items-start gap-2">
                        <i class="fas fa-envelope mt-1 flex-shrink-0
                            {{ $email->status === 'sent' ? 'text-success' : ($email->status === 'failed' ? 'text-danger' : 'text-secondary') }}"
                           title="{{ $email->status === 'sent' ? __('general_content.email_status_sent_trans_key') : ($email->status === 'failed' ? __('general_content.email_status_failed_trans_key') : __('general_content.email_status_pending_trans_key')) }}"></i>
                        <div class="flex-grow-1" style="min-width: 0;">
                            <div class="d-flex justify-content-between gap-2">
                                <span class="fw-semibold text-truncate">{{ $email->subject }}</span>
                                <small class="text-body-secondary text-nowrap">
                                    @if($email->pdf_path || $email->attachment)<i class="fas fa-paperclip me-1"></i>@endif{{ $email->created_at?->format('d/m/Y') }}
                                </small>
                            </div>
                            <small class="d-block text-body-secondary text-truncate">
                                {{ $email->to }}@if($email->sender) · {{ $email->sender->name }}@endif
                            </small>
                            @if($email->status === 'failed')
                                <span class="badge text-bg-danger mt-1">{{ __('general_content.email_status_failed_trans_key') }}</span>
                            @endif
                        </div>
                    </div>
                </button>
            @endforeach
        </div>
    @endif
</x-adminlte-card>

{{-- Fenêtres hors de la carte : une carte agrandie ou repliée ne doit pas les enfermer. --}}
@foreach($mailsList as $email)
    <div class="modal fade" id="email-log-{{ $email->id }}" tabindex="-1" aria-labelledby="email-log-{{ $email->id }}-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="email-log-{{ $email->id }}-title">
                        <i class="fas fa-envelope-open-text me-1"></i> {{ $email->subject }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('general_content.close_trans_key') }}"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-3">{{ __('general_content.to_trans_key') }}</dt>
                        <dd class="col-sm-9">{{ $email->to }}</dd>
                        @if($email->cc)
                            <dt class="col-sm-3">{{ __('email_copy.cc') }}</dt>
                            <dd class="col-sm-9">{{ implode(', ', $email->cc) }}</dd>
                        @endif
                        @if($email->bcc)
                            <dt class="col-sm-3">{{ __('email_copy.bcc') }}</dt>
                            <dd class="col-sm-9">{{ implode(', ', $email->bcc) }}</dd>
                        @endif
                        <dt class="col-sm-3">{{ __('general_content.date_trans_key') }}</dt>
                        <dd class="col-sm-9">{{ ($email->sent_at ?? $email->created_at)?->format('d/m/Y H:i') }}</dd>
                        <dt class="col-sm-3">{{ __('general_content.by_trans_key') }}</dt>
                        <dd class="col-sm-9">{{ $email->sender->name ?? '—' }}</dd>
                        <dt class="col-sm-3">{{ __('general_content.email_attachments_trans_key') }}</dt>
                        <dd class="col-sm-9">
                            @include('include.email-attachments', ['log' => $email])
                        </dd>
                    </dl>
                    <hr>
                    <div class="border rounded p-3 bg-body-tertiary">
                        {!! \App\Support\SafeHtml::clean((string) $email->message) !!}
                    </div>
                    @if($email->status === 'failed' && $email->error)
                        <div class="alert alert-danger mt-3 mb-0" style="white-space: pre-wrap;">{{ $email->error }}</div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('general_content.close_trans_key') }}</button>
                </div>
            </div>
        </div>
    </div>
@endforeach
