<?php

namespace App\Services\Quality;

use RuntimeException;

/**
 * Refus d'écriture sur un essai (QualityTests) : le code est le statut HTTP
 * à rendre (409 essai figé, 422 donnée refusée).
 */
class QualityTestException extends RuntimeException
{
    public function status(): int
    {
        return in_array($this->getCode(), [409, 422], true) ? $this->getCode() : 422;
    }
}
