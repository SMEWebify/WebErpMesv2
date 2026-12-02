<?php

namespace App\Models\Concerns;

/**
 * Document dont le client (société, adresse, contact) se fige à une étape :
 * le modèle dit quand par partyLocked(), ce trait compare une saisie à l'existant.
 */
trait HasLockedParty
{
    public const PARTY_FIELDS = ['companies_id', 'companies_addresses_id', 'companies_contacts_id'];

    abstract public function partyLocked(): bool;

    /** Vrai si la saisie change la société, l'adresse ou le contact (champ absent ou vide = aucun). */
    public function partyChangedBy(array $input): bool
    {
        foreach (self::PARTY_FIELDS as $field) {
            if ((int) ($input[$field] ?? 0) !== (int) $this->{$field}) {
                return true;
            }
        }

        return false;
    }
}
