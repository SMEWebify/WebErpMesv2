<?php

namespace App\Models\Companies;

use Illuminate\Database\Eloquent\Model;

/**
 * Code sous lequel un fournisseur connaît un de nos clients, un par couple
 * (client, fournisseur). Imprimé sur les commandes d'achat passées pour ce client.
 */
class CustomerSupplierCode extends Model
{
    protected $fillable = ['customer_id', 'supplier_id', 'code'];

    public function customer()
    {
        return $this->belongsTo(Companies::class, 'customer_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Companies::class, 'supplier_id');
    }
}
