{{-- E-mails envoyés depuis le document : liste + lecture du message dans une fenêtre.
     Le PDF joint n'est pas archivé (il est régénéré à l'envoi) : seul le message l'est. --}}
@php($mailsList = $mailsList->loadMissing('sender')->sortByDesc('created_at'))
<x-adminlte-card title="{{ __('general_content.attached_mail_trans_key') }}{{ $mailsList->isNotEmpty() ? ' ('.$mailsList->count().')' : '' }}" theme="secondary" theme-mode="outline" collapsible="collapsed" maximizable>
    @if($mailsList->isEmpty())
        <p class="mb-0">{{ __('general_content.no_data_trans_key') }}</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr>
                        <th>{{ __('general_content.date_trans_key') }}</th>
                        <th>{{ __('general_content.to_trans_key') }}</th>
                        <th>{{ __('general_content.object_trans_key') }}</th>
                        <th>{{ __('general_content.by_trans_key') }}</th>
                        <th>{{ __('general_content.status_trans_key') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($mailsList as $email)
                        <tr>
                            <td class="text-nowrap">{{ $email->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ $email->to }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($email->subject, 60) }}</td>
                            <td>{{ $email->sender->name ?? '—' }}</td>
                            <td>
                                @switch($email->status)
                                    @case('sent')
                                        <span class="badge text-bg-success"><i class="fas fa-check"></i> {{ __('general_content.email_status_sent_trans_key') }}</span>
                                        @break
                                    @case('failed')
                                        <span class="badge text-bg-danger" title="{{ $email->error }}"><i class="fas fa-xmark"></i> {{ __('general_content.email_status_failed_trans_key') }}</span>
                                        @break
                                    @default
                                        <span class="badge text-bg-secondary"><i class="fas fa-clock"></i> {{ __('general_content.email_status_pending_trans_key') }}</span>
                                @endswitch
                            </td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal"
                                        data-bs-target="#email-log-{{ $email->id }}" title="{{ __('general_content.view_trans_key') }}">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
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
                        <dt class="col-sm-3">{{ __('general_content.date_trans_key') }}</dt>
                        <dd class="col-sm-9">{{ ($email->sent_at ?? $email->created_at)?->format('d/m/Y H:i') }}</dd>
                        <dt class="col-sm-3">{{ __('general_content.by_trans_key') }}</dt>
                        <dd class="col-sm-9">{{ $email->sender->name ?? '—' }}</dd>
                        @if($email->attachment)
                            <dt class="col-sm-3">{{ __('general_content.attachment_trans_key') }}</dt>
                            <dd class="col-sm-9">{{ $email->attachment_original_name ?? basename($email->attachment) }}</dd>
                        @endif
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
