<?php

namespace App\Models\Workflow;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Companies\Companies;
use App\Models\Workflow\Opportunities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class OpportunitiesActivitiesLogs extends Model
{
    use HasFactory;

    // Fillable attributes for mass assignment
    protected $fillable= [
        'opportunities_id',
        'companies_id',
        'user_id',
        'label',
        'type',
        'statu',
        'priority',
        'due_date',
        'comment',
    ];

    public const STATU_CLOSED = 3;

    /**
     * Société concernée : reprise de l'opportunité quand elle n'est pas donnée, pour que
     * la fiche société liste aussi ce qui a été saisi depuis une opportunité.
     */
    protected static function booted(): void
    {
        static::saving(function (self $line) {
            if (! $line->companies_id && $line->opportunities_id) {
                $line->companies_id = Opportunities::whereKey($line->opportunities_id)->value('companies_id');
            }
        });
    }

    // Opportunité facultative : une relance peut viser le client seul
    public function opportunity()
    {
        return $this->belongsTo(Opportunities::class, 'opportunities_id');
    }

    public function companie()
    {
        return $this->belongsTo(Companies::class, 'companies_id');
    }

    // Responsible user (falls back to the opportunity owner when null)
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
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
}
