<?php

namespace App\Services\Purchases;

use RuntimeException;

/**
 * Refus d'écriture sur un bon d'envoi (SubcontractShipments) : le code est le
 * statut HTTP à rendre (409 bon figé, 422 donnée refusée).
 */
class SubcontractShipmentException extends RuntimeException
{
    public function status(): int
    {
        return in_array($this->getCode(), [409, 422], true) ? $this->getCode() : 422;
    }
}
