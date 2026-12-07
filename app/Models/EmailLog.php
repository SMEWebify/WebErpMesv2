<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class EmailLog extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT    = 'sent';
    public const STATUS_FAILED  = 'failed';

    protected $fillable = [
        'to',
        'cc',
        'bcc',
        'subject',
        'message',
        'attachment',
        'attachment_original_name',
        'status',
        'sent_at',
        'error',
        'sent_by_user_id',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'cc'      => 'array',
        'bcc'     => 'array',
    ];

    public function emailable()
    {
        return $this->morphTo();
    }

    /**
     * Garde une copie du PDF envoyé (stockage privé). Ne lève jamais : l'e-mail
     * est parti, l'archive manquante ne doit pas faire croire à un échec.
     */
    public function archivePdf(?string $bytes, ?string $fileName): void
    {
        if ($bytes === null || $bytes === '') {
            return;
        }

        try {
            $path = 'email-logs/' . now()->format('Y/m') . '/' . $this->id . '-' . Str::random(12) . '.pdf';
            Storage::disk('local')->put($path, $bytes);
            $this->forceFill([
                'pdf_path' => $path,
                'pdf_name' => $fileName ?: basename($path),
            ])->save();
        } catch (Throwable $e) {
            Log::warning('Archive du PDF envoyé impossible', ['email_log' => $this->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Supprime les fichiers gardés pour ces envois (purge RGPD).
     * La pièce jointe manuelle peut être partagée par un renvoi : elle n'est
     * supprimée qu'avec le dernier envoi qui la cite.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $logs  lignes avec id, attachment, pdf_path
     */
    public static function deleteFiles($logs): void
    {
        $disk = Storage::disk('local');
        $ids  = $logs->pluck('id')->all();

        foreach ($logs as $log) {
            if ($log->pdf_path) {
                $disk->delete($log->pdf_path);
            }
            if ($log->attachment
                && ! static::where('attachment', $log->attachment)->whereNotIn('id', $ids)->exists()) {
                $disk->delete($log->attachment);
            }
        }
    }

    public function sender()
    {
        return $this->belongsTo(\App\Models\User::class, 'sent_by_user_id');
    }
}
