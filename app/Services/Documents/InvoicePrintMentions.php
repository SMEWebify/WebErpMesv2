<?php

namespace App\Services\Documents;

use App\Models\Accounting\AccountingVat;
use App\Models\Workflow\CreditNotes;
use App\Models\Workflow\Invoices;
use Carbon\Carbon;

/**
 * Mentions imprimées sur le PDF d'une facture ou d'un avoir (#1243, point 3) :
 * identifiants des parties, échéance, mention d'exonération du code de TVA,
 * pénalités de retard (mêmes textes que le Factur-X), coordonnées bancaires et,
 * sur un avoir, la facture corrigée. Rien n'est imprimé de ce qui n'est pas renseigné.
 */
class InvoicePrintMentions
{
    private static function documentDate(Invoices|CreditNotes $document): string
    {
        return $document->created_at
            ? Carbon::parse($document->created_at)->format('Y-m-d')
            : now()->format('Y-m-d');
    }

    public static function dueDate(Invoices|CreditNotes $document): ?string
    {
        return $document instanceof Invoices && filled($document->due_date)
            ? Carbon::parse($document->due_date)->format('Y-m-d')
            : null;
    }

    /**
     * @return array{seller: array<string, string>, buyer: array<string, string>, exemptions: list<string>,
     *               notices: list<string>, bank: array<string, string>, corrected: ?array{code: string, date: string}, reason: ?string}
     */
    public static function for(Invoices|CreditNotes $document, object $factory): array
    {
        $isInvoice  = $document instanceof Invoices;
        $isProforma = $isInvoice && (int) $document->invoice_type === 3;
        $client     = $document->companie;

        $corrected = null;
        if (! $isInvoice && $document->invoice) {
            $corrected = ['code' => (string) $document->invoice->code, 'date' => self::documentDate($document->invoice)];
        }

        return [
            'seller' => array_filter([
                'siren' => trim((string) $factory->siren),
                'vat'   => trim((string) $factory->vat_num),
            ]),
            'buyer' => array_filter([
                'siren' => trim((string) ($client?->siren ?? '')),
                'vat'   => trim((string) ($client?->intra_community_vat ?? '')),
            ]),
            'exemptions' => self::exemptions($document),
            // Pénalités, indemnité de recouvrement, escompte : dus sur une facture, pas sur
            // une proforma (pas une créance) ni sur un avoir.
            'notices' => $isInvoice && ! $isProforma ? array_values(array_filter(config('invoicing.legal_notices', []))) : [],
            'bank'    => $isInvoice && ! $isProforma ? array_filter([
                'iban' => trim((string) $factory->iban),
                'bic'  => trim((string) $factory->bic),
            ]) : [],
            'corrected' => $corrected,
            'reason'    => ! $isInvoice && filled($document->reason) ? (string) $document->reason : null,
        ];
    }

    /** Mentions légales (art. 242 nonies A, annexe II CGI) des codes de TVA des lignes, sans doublon. */
    private static function exemptions(Invoices|CreditNotes $document): array
    {
        $ids = collect($document->Lines ?? [])->map(fn ($line) => $line->resolved_vat_id)->filter()->unique();

        if ($ids->isEmpty()) {
            return [];
        }

        return AccountingVat::whereIn('id', $ids)->pluck('legal_mention')
            ->map(fn ($mention) => trim((string) $mention))
            ->filter()->unique()->values()->all();
    }
}
