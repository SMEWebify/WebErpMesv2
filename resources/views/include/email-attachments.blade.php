{{-- Fichiers partis avec un e-mail (EmailLog $log) : PDF du document archivé, pièce jointe manuelle.
     Un envoi d'avant l'archivage n'a pas de PDF gardé : il est signalé, pas régénéré
     (le document a pu changer depuis). --}}
<div class="d-flex flex-wrap gap-2">
    @if($log->pdf_path)
        <a href="{{ route('email-logs.file', [$log, 'pdf']) }}" target="_blank" rel="noopener"
           class="btn btn-sm btn-outline-danger">
            <i class="fas fa-file-pdf me-1"></i>{{ $log->pdf_name ?? 'PDF' }}
        </a>
    @endif
    @if($log->attachment)
        <a href="{{ route('email-logs.file', [$log, 'attachment']) }}"
           class="btn btn-sm btn-outline-secondary" title="{{ __('general_content.download_trans_key') }}">
            <i class="fas fa-paperclip me-1"></i>{{ $log->attachment_original_name ?? basename($log->attachment) }}
        </a>
    @endif
    @if(! $log->pdf_path && ! $log->attachment)
        <span class="text-body-secondary">—</span>
    @endif
</div>
@if(! $log->pdf_path && $log->emailable_type && ! in_array($log->emailable_type, [\App\Models\Workflow\Leads::class, \App\Models\Workflow\Opportunities::class], true))
    <small class="d-block text-body-secondary mt-1">
        <i class="fas fa-info-circle"></i> {{ __('general_content.email_pdf_not_archived_trans_key') }}
    </small>
@endif
