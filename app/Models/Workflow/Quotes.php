<?php

namespace App\Models\Workflow;

use Carbon\Carbon;
use App\Models\File;
use App\Models\User;
use App\Models\EmailLog;
use App\Models\GuestVisits;
use Illuminate\Support\Number;
use App\Models\Workflow\Orders;
use Spatie\Activitylog\LogOptions;

use App\Models\Companies\Companies;
use App\Models\Workflow\QuoteLines;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use App\Services\QuoteCalculatorService;
use App\Models\Companies\CompaniesContacts;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Accounting\AccountingDelivery;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Accounting\AccountingPaymentConditions;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Quotes extends Model
{
    use HasFactory, SoftDeletes, LogsActivity;

    // Fillable attributes for mass assignment
    protected $fillable= ['uuid',
                            'code',
                            'label',
                            'customer_reference',
                            'companies_id',
                            'companies_contacts_id',
                            'companies_addresses_id',
                            'validity_date',
                            'statu',
                            'user_id',
                            'opportunities_id',
                            'accounting_payment_conditions_id',
                            'accounting_payment_methods_id',
                            'accounting_deliveries_id',
                            'comment',
                            'internal_comment',
                            'csv_file_name',
                            'reviewed_by',
                            'reviewed_at',
                            'review_decision',
                            'change_requested_by',
                            'change_reason',
                            'change_approved_at',
                            'is_template',
                            'affair_category_id',
                            'loss_reason_id',
                            'loss_comment',
                            'parent_quote_id',
                            'revision',
                            'variant_label',
                        ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'change_approved_at' => 'datetime',
        'is_template' => 'boolean',
    ];

    public const TEMPLATE_SCOPE = 'not_template';

    /**
     * Une trame de devis n'est pas un devis : elle reste hors des listes, des
     * sélecteurs et des indicateurs. Les écrans qui éditent un devis donné
     * passent par withTemplates() pour pouvoir ouvrir aussi une trame.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(self::TEMPLATE_SCOPE, function (Builder $query) {
            $query->where($query->qualifyColumn('is_template'), false);
        });

        // Un devis créé depuis une opportunité reprend sa catégorie d'affaire,
        // quel que soit le chemin de création (fiche opportunité, API, import).
        static::creating(function (self $quote) {
            if ($quote->affair_category_id === null && $quote->opportunities_id) {
                $quote->affair_category_id = Opportunities::whereKey($quote->opportunities_id)->value('affair_category_id');
            }
        });
    }

    public static function withTemplates(): Builder
    {
        return static::withoutGlobalScope(self::TEMPLATE_SCOPE);
    }

    public static function onlyTemplates(): Builder
    {
        return static::withTemplates()->where('is_template', true);
    }

    /**
     * L'URL /quotes/{id} doit ouvrir une trame comme un devis.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return static::withTemplates()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    // Only log changes
    protected static $logOnlyDirty = true;

    // Add a contextual log
    protected static $logName = 'quote';

    // Do not store empty values
    protected static $submitEmptyLogs = false;

    // Customize the log description
    public function getDescriptionForEvent(string $eventName): string
    {
        return "Quote has been {$eventName}";
    }

    // Relationship with the company associated with the quote
    public function companie()
    {
        return $this->belongsTo(Companies::class, 'companies_id');
    }

   // Relationship with the contact associated with the quote
    public function contact()
    {
        return $this->belongsTo(CompaniesContacts::class, 'companies_contacts_id');
    }

    // Relationship with the adresse associated with the quote
    public function adresse()
    {
        return $this->belongsTo(CompaniesAddresses::class, 'companies_addresses_id');
    }

        // Relationship with the user associated with the quote
    public function UserManagement()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function payment_condition()
    {
        return $this->belongsTo(AccountingPaymentConditions::class, 'accounting_payment_conditions_id');
    }

    public function payment_method()
    {
        return $this->belongsTo(AccountingPaymentMethod::class, 'accounting_payment_methods_id');
    }

    public function delevery_method()
    {
        return $this->belongsTo(AccountingDelivery::class, 'accounting_deliveries_id');
    }

    public function QuoteLines()
    {
        return $this->hasMany(QuoteLines::class)->orderBy('ordre');
    }

    public function getTotalWeightAttribute()
    {
        return $this->QuoteLines->loadMissing('QuoteLineDetails')->sum(function ($quoteLine) {
            $weight = optional($quoteLine->QuoteLineDetails)->weight ?? 0;

            return (float) $weight * (float) $quoteLine->qty;
        });
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function changeRequester()
    {
        return $this->belongsTo(User::class, 'change_requested_by');
    }

    // Relationship with the files associated with the Quote
    public function files()
    {
        return $this->morphToMany(File::class, 'fileable')->withPivot(['role', 'is_primary']);
    }

    /**
     * Get all of the email logs for the model.
     *
     * This function defines a polymorphic one-to-many relationship
     * between the model model and the EmailLog model.
     *
     * @return \Illuminate\Database\Eloquent\Relations\MorphMany
     */
    public function emailLogs()
    {
        return $this->morphMany(EmailLog::class, 'emailable');
    }
    
    // Relationship with the opportunities associated with the Quote
    public function opportunities()
    {
        return $this->belongsTo(Opportunities::class, 'opportunities_id');
    }

    public function affairCategory()
    {
        return $this->belongsTo(AffairCategory::class, 'affair_category_id');
    }

    public function lossReason()
    {
        return $this->belongsTo(LossReason::class, 'loss_reason_id');
    }

    // Devis référent d'un indice ou d'une variante (null pour le référent lui-même)
    public function parentQuote()
    {
        return $this->belongsTo(Quotes::class, 'parent_quote_id');
    }

    // Indices et variantes rattachés à ce devis référent
    public function derivedQuotes()
    {
        return $this->hasMany(Quotes::class, 'parent_quote_id');
    }

    /**
     * Indice et variante imprimés sous le numéro du PDF, null s'il n'y a ni l'un
     * ni l'autre : un devis sans indice s'imprime alors comme avant.
     */
    public function printRevisionCaption(): ?string
    {
        $parts = [];
        if (filled($this->revision)) {
            $parts[] = __('quote_revisions.pdf_revision', ['revision' => $this->revision]);
        }
        if (filled($this->variant_label)) {
            $parts[] = __('quote_revisions.pdf_variant', ['label' => $this->variant_label]);
        }

        return $parts ? implode(' · ', $parts) : null;
    }

    // Relationship with the Orders associated with the Quote
    public function Orders()
    {
        return $this->hasMany(Orders::class);
    }

    public function GetshortCreatedAttribute()
    {
        return \Illuminate\Support\Carbon::parse($this->created_at)->locale(app()->getLocale())->translatedFormat('d F Y');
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

    public function getTotalPriceAttribute()
    {
        $QuoteCalculatorService = new QuoteCalculatorService($this);
        return $QuoteCalculatorService->getTotalPrice();
    }

    /**
     * Get the formatted total price attribute.
     *
     * This method retrieves the total price attribute, formats it as a currency
     * using the specified factory currency and application locale, and returns
     * the formatted value.
     *
     * @return string The formatted total price.
     */
    public function getFormattedTotalPriceAttribute()
    {
        $currency = $factory->curency ?? 'EUR';
        return Number::currency($this->getTotalPriceAttribute(), $currency, config('app.locale'));

    }

    // Enveloppes de signature électronique envoyées pour ce devis
    public function signatures()
    {
        return $this->hasMany(QuoteSignature::class, 'quotes_id');
    }

    public function guestVisits()
    {
        return $this->hasMany(GuestVisits::class);
    }

    public function visitsCount()
    {
        return $this->guestVisits()->count();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['code',
                                                'label',
                                                'customer_reference',
                                                'companies_id',
                                                'companies_contacts_id',
                                                'companies_addresses_id',
                                                'validity_date',
                                                'statu',
                                                'user_id',
                                                'opportunities_id',
                                                'accounting_payment_conditions_id',
                                                'accounting_payment_methods_id',
                                                'accounting_deliveries_id',
                                                'comment',
                                                'internal_comment',
                                                'reviewed_by',
                                                'reviewed_at',
                                                'review_decision',
                                                'change_requested_by',
                                                'change_reason',
                                                'change_approved_at',
                                                'affair_category_id',
                                                'loss_reason_id',
                                                'loss_comment',
                                                'parent_quote_id',
                                                'revision',
                                                'variant_label', ]);
        // Chain fluent methods for configuration options
    }
}
