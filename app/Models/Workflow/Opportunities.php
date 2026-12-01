<?php

namespace App\Models\Workflow;

use Carbon\Carbon;
use App\Models\File;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use App\Notifications\OpportunityAssignedNotification;
use App\Models\Workflow\Leads;
use App\Models\Workflow\Quotes;
use Spatie\Activitylog\LogOptions;
use App\Models\Companies\Companies;
use Illuminate\Database\Eloquent\Model;
use App\Models\Companies\CompaniesContacts;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Workflow\OpportunitiesEventsLogs;
use App\Models\Workflow\OpportunitiesActivitiesLogs;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Opportunities extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    // Fillable attributes for mass assignment
    protected $fillable= [
        'uuid',
        'companies_id',
        'companies_contacts_id',
        'companies_addresses_id',
        'user_id',
        'leads_id',
        'label',
        'budget',
        'close_date',
        'statu',
        'probality',
        'comment',
        'affair_category_id',
        'loss_reason_id',
        'loss_comment',
    ];

    // Only log changes
    protected static $logOnlyDirty = true;

    // Add a contextual log
    protected static $logName = 'opportunity';

    // Do not store empty values
    protected static $submitEmptyLogs = false;

    // Customize the log description
    public function getDescriptionForEvent(string $eventName): string
    {
        return "Opportunity has been {$eventName}";
    }

    // Relationship with the company associated with the Opportunities
    public function companie()
    {
        return $this->belongsTo(Companies::class, 'companies_id');
    }

   // Relationship with the contact associated with the Opportunities
    public function contact()
    {
        return $this->belongsTo(CompaniesContacts::class, 'companies_contacts_id');
    }

    // E-mails envoyés depuis la fiche
    public function emailLogs()
    {
        return $this->morphMany(\App\Models\EmailLog::class, 'emailable');
    }

    // Relationship with the adresse associated with the Opportunities
    public function adresse()
    {
        return $this->belongsTo(CompaniesAddresses::class, 'companies_addresses_id');
    }

    // Relationship with the user associated with the Opportunities
    public function UserManagement()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function affairCategory()
    {
        return $this->belongsTo(AffairCategory::class, 'affair_category_id');
    }

    public function lossReason()
    {
        return $this->belongsTo(LossReason::class, 'loss_reason_id');
    }

    // Relationship with the lead associated with the Opportunities
    public function lead()
    {
        return $this->belongsTo(Leads::class, 'leads_id');
    }

    // Relationship with the files associated with the Opportunities
    public function files()
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    // Relationship with the quotes associated with the Opportunities
    public function quotes()
    {
        return $this->hasMany(Quotes::class);
    }

    // Relationship with the activities associated with the Opportunities
    public function activities()
    {
        return $this->hasMany(OpportunitiesActivitiesLogs::class);
    }

    // Relationship with the events associated with the Opportunities
    public function events()
    {
        return $this->hasMany(OpportunitiesEventsLogs::class);
    }

    // On-site visits captured from a phone (measurements, voice memo, report)
    public function visits()
    {
        return $this->hasMany(OpportunityVisits::class);
    }

    /**
     * Get the formatted creation date of the line.
     *
     * This accessor method returns the creation date of line
     * formatted as 'day month year' (e.g., '01 January 2023').
     *
     * @return string The formatted creation date.
     */
    public function GetPrettyCreatedAttribute()
    {
        return Carbon::parse($this->created_at)->diffForHumans();
    }

    protected static function booted(): void
    {
        // Prévient le responsable d'une opportunité qui lui est affectée, quel que soit le
        // chemin (fenêtre de création, fiche société, piste, fiche opportunité). Pas celui
        // qui s'affecte lui-même. Une notification en échec (SMTP) ne bloque pas l'enregistrement.
        static::created(fn (self $opportunity) => $opportunity->notifyAssignee());
        static::updated(function (self $opportunity) {
            if ($opportunity->wasChanged('user_id')) {
                $opportunity->notifyAssignee();
            }
        });
    }

    private function notifyAssignee(): void
    {
        $actorId = Auth::id();
        if (! $this->user_id || (int) $this->user_id === (int) $actorId) {
            return;
        }

        $assignee = User::find($this->user_id);
        if (! $assignee) {
            return;
        }

        try {
            $assignee->notify(new OpportunityAssignedNotification($this, $actorId));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly([
                                                'companies_id',
                                                'companies_contacts_id',
                                                'companies_addresses_id',
                                                'user_id',
                                                'leads_id',
                                                'label',
                                                'budget',
                                                'close_date',
                                                'statu',
                                                'probality',
                                                'comment',
                                                'affair_category_id',
                                                'loss_reason_id',
                                                'loss_comment',]);
        // Chain fluent methods for configuration options
    }
}
