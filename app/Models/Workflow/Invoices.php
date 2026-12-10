<?php

namespace App\Models\Workflow;

use Carbon\Carbon;
use App\Models\File;
use App\Models\Concerns\HasLockedParty;
use App\Models\User;
use App\Models\EmailLog;
use Illuminate\Support\Number;
use Spatie\Activitylog\LogOptions;
use App\Models\Companies\Companies;
use App\Models\Workflow\InvoiceLines;
use App\Models\Workflow\InvoicePayment;
use App\Models\Workflow\Orders;
use Illuminate\Database\Eloquent\Model;
use App\Services\InvoiceCalculatorService;
use App\Models\Companies\CompaniesContacts;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Models\Companies\CompaniesAddresses;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoices extends Model
{
    use HasFactory, SoftDeletes, LogsActivity, HasLockedParty;

    // Fillable attributes for mass assignment
    protected $fillable= ['uuid',
                            'code', 
                            'label', 
                            'companies_id', 
                            'companies_contacts_id',   
                            'companies_addresses_id',  
                            'statu',
                            'invoice_type',
                            'accounting_status',
                            'user_id',
                            'bank_id',
                            'comment',
                            'internal_comment',
                            'order_id',
                            'payment_date',
                            'due_date',
                            'export_date',
                            'incoterm',
                            'customer_reference',
                            ];

    // Only log changes
    protected static $logOnlyDirty = true;

    // Add a contextual log
    protected static $logName = 'invoice';

    // Do not store empty values
    protected static $submitEmptyLogs = false;

    // Customize the log description
    public function getDescriptionForEvent(string $eventName): string
    {
        return "Invoice has been {$eventName}";
    }

    public function companie()
    {
        return $this->belongsTo(Companies::class, 'companies_id');
    }

    public function contact()
    {
        return $this->belongsTo(CompaniesContacts::class, 'companies_contacts_id');
    }

    public function adresse()
    {
        return $this->belongsTo(CompaniesAddresses::class, 'companies_addresses_id');
    }

    public function UserManagement()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function order()
    {
        return $this->belongsTo(Orders::class, 'order_id');
    }

    public function invoiceLines()
    {
        return $this->hasMany(InvoiceLines::class)->orderBy('ordre');
    }

    /**
     * Client, adresse et contact figés une fois la facture émise : le PDF et le
     * Factur-X sont refaits à chaque impression depuis ces identifiants.
     */
    public function partyLocked(): bool
    {
        return (int) $this->statu !== 1;
    }

    /**
     * Vrai si la saisie change la référence de l'acheteur (BT-10) ou l'échéance, figées
     * avec le client une fois la facture émise (#1243). Champ absent = inchangé.
     */
    public function issuedTermsChangedBy(array $input): bool
    {
        if (array_key_exists('customer_reference', $input)
            && trim((string) $input['customer_reference']) !== trim((string) $this->customer_reference)) {
            return true;
        }

        $day = fn ($value) => filled($value) ? Carbon::parse($value)->toDateString() : null;

        return array_key_exists('due_date', $input) && $day($input['due_date']) !== $day($this->due_date);
    }

    public function reminders()
    {
        return $this->hasMany(InvoiceReminder::class, 'invoice_id')->latest('reminded_at');
    }

    public function reminderLevel()
    {
        return $this->belongsTo(InvoiceReminderLevel::class, 'reminder_level_id');
    }

    public function payments()
    {
        return $this->hasMany(InvoicePayment::class, 'invoice_id')->orderBy('payment_date');
    }

    public function getPaidAmountAttribute(): float
    {
        return (float) $this->payments()->sum('amount');
    }

    public function getRemainingAmountAttribute(): float
    {
        return round($this->getTotalPriceAttribute() - $this->getPaidAmountAttribute(), 2);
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
        $InvoiceCalculatorService = new InvoiceCalculatorService($this);
        return $InvoiceCalculatorService->getTotalPrice();
        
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
        $factory = app('Factory'); 
        $currency = $factory->curency ?? 'EUR';
        return Number::currency($this->getTotalPriceAttribute(), $currency, config('app.locale'));

    }

    // Relationship with the files associated with the Invoices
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

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly([
                                                'code', 
                                                'label', 
                                                'companies_id', 
                                                'companies_contacts_id',   
                                                'companies_addresses_id',  
                                                'statu',
                                                'invoice_type',
                                                'accounting_status',
                                                'user_id',
                                                'bank_id',
                                                'comment',
                                                'internal_comment',
                                                'order_id',
                                                'payment_date',
                                                'due_date',
                                                'export_date',
                                                'incoterm',]);
        // Chain fluent methods for configuration options
    }
}
