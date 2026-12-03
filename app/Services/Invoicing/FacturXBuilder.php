<?php

namespace App\Services\Invoicing;

use App\Models\Workflow\Invoices;
use App\Support\CountryCodes;
use App\Services\InvoiceCalculatorService;
use App\Services\PdfThemeResolver;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Support\Number;
use horstoeko\zugferd\ZugferdDocumentBuilder;
use horstoeko\zugferd\ZugferdDocumentPdfBuilder;
use horstoeko\zugferd\ZugferdProfiles;

/**
 * Génère le Factur-X (profil EN 16931) d'une facture WEM et le **retourne en
 * mémoire**, sans écrire sur disque ni produire de réponse HTTP.
 *
 * C'est la source unique du document électronique : PrintController s'en sert
 * pour le téléchargement, les drivers PDP (cf. App\Services\Integrations\Pdp)
 * pour le dépôt sur la plateforme. Les deux envoient donc rigoureusement le
 * même document, ce qui est la condition pour que le PDF archivé par le client
 * et celui reçu par son acheteur soient identiques.
 *
 * Deux représentations du même contenu :
 *   - buildPdf() : PDF/A-3 avec le XML CII en pièce jointe (Factur-X complet)
 *   - buildXml() : le XML CII seul, suffisant pour la pré-validation
 */
class FacturXBuilder
{
    public function __construct(private PdfThemeResolver $themeResolver) {}

    /** Factur-X complet : PDF/A-3 lisible + XML CII embarqué. */
    public function buildPdf(Invoices $invoice): string
    {
        $document = $this->documentBuilder($invoice);

        // Le PDF lisible doit être rendu après la construction des données : le
        // rendu de la vue déplace les lignes sur $invoice->Lines (cf. renderReadablePdf).
        $pdfBuilder = new ZugferdDocumentPdfBuilder($document, $this->renderReadablePdf($invoice));

        // La spécification Factur-X impose que le XML embarqué soit déclaré
        // /AFRelationship /Alternative : il est une représentation *alternative*
        // du PDF, pas une donnée annexe. La bibliothèque écrit /Data par défaut,
        // et une plateforme conforme cherchant l'attachement sur ce critère
        // reçoit alors un PDF dont elle n'extrait aucune facture — sans erreur,
        // puisque le fichier est par ailleurs valide.
        $pdfBuilder->setAttachmentRelationshipTypeToAlternative();

        $pdfBuilder->generateDocument();

        return $pdfBuilder->downloadString();
    }

    /** XML CII seul (EN 16931), sans le PDF lisible. */
    public function buildXml(Invoices $invoice): string
    {
        return $this->documentBuilder($invoice)->getContent();
    }

    /**
     * Construit les données structurées EN 16931 de la facture.
     *
     * Toutes les valeurs monétaires proviennent du snapshot figé sur
     * invoice_lines (InvoiceCalculatorService), la même source que le PDF :
     * un changement de tarif après émission ne peut donc pas modifier
     * rétroactivement un document déjà déposé.
     */
    private function documentBuilder(Invoices $invoice): ZugferdDocumentBuilder
    {
        $this->assertIssuable($invoice);

        $factory    = app('Factory');
        $currency   = $factory->curency ?? 'EUR';
        $calculator = new InvoiceCalculatorService($invoice);

        $client = $invoice->companie;
        // Adresse de facturation : celle liée à la facture en priorité, sinon
        // l'adresse par défaut du client, sinon la première disponible.
        $clientAddress = $invoice->adresse
            ?? $client->Addresses()->where('default', 1)->first()
            ?? $client->Addresses()->first();

        $this->assertPartiesAreIdentifiable($invoice, $factory, $client, $clientAddress);

        $issueDate = $invoice->created_at instanceof \DateTimeInterface
            ? $invoice->created_at
            : \Carbon\Carbon::parse($invoice->created_at);

        $vatBreakdown = $calculator->getVatBreakdown();
        $lines        = $calculator->getNormalizedLines();
        $totalVAT     = round(array_sum(array_column($vatBreakdown, 'vat')), 2);
        $totalPrice   = $calculator->getTotalPrice();
        $subPrice     = $calculator->getSubTotal();

        // Factures d'acompte déduites par des lignes négatives (BT-25, cadre « 4 »).
        $deductedInvoices = app(DownPayments::class)->deductedInvoices($invoice);

        $zugferddatas = ZugferdDocumentBuilder::CreateNew(ZugferdProfiles::PROFILE_EN16931);
        $zugferddatas
        ->setDocumentInformation($invoice->code, $this->documentTypeCode($invoice), $issueDate, $currency)

        // Mode de facturation (BT-23, règle française BR-FR-08). M1 = facture
        // unitaire sans commande ni décompte, le cas courant en facturation
        // commerciale ; c'est aussi la valeur des factures de référence des
        // plateformes. Absent, le document part en avertissement.
        ->setDocumentBusinessProcess($this->businessProcess($deductedInvoices))

        ->addDocumentNote(((int) $invoice->invoice_type === 4 ? "Facture d'acompte " : 'Facture ') . $invoice->code . ' du ' . $issueDate->format('d/m/Y'))

        // Référence acheteur (BT-10) : référence commande/marché côté client.
        ->setDocumentBuyerReference($invoice->customer_reference ?: $invoice->code)

        // Ajout des informations du vendeur (Factory)
        ->setDocumentSeller($factory->name)
        ->setDocumentSellerLegalOrganisation($factory->siren, '0002', $factory->name)
        ->addDocumentSellerTaxRegistration('VA', $factory->vat_num)
        ->setDocumentSellerAddress(
            $factory->address,
            null,
            null,
            $factory->zipcode,
            $factory->city,
            $this->countryCode($factory->country)
        )
        ->setDocumentSellerContact(
            $factory->name,
            null,
            $factory->phone_number,
            null,
            $factory->mail
        )

        // Ajout des informations du client.
        //
        // Le code client interne de WEM n'est volontairement pas émis comme
        // identifiant acheteur (BT-46) : la règle française BR-FR-CO-10 impose
        // un schéma d'identification (BT-46-1) dès que cet identifiant est
        // présent, et un code propre à l'ERP n'appartient à aucun référentiel
        // ISO 6523. L'acheteur reste identifié par son SIREN (schéma 0002), sa
        // TVA et son adresse électronique de facturation.
        ->setDocumentBuyer($client->label)
        ->setDocumentBuyerAddress(
            $clientAddress->adress ?? 'N/A',
            null,
            null,
            $clientAddress->zipcode ?? '00000',
            $clientAddress->city ?? 'N/A',
            $this->countryCode($clientAddress->country ?? null)
        );

        if ($client->siren) {
            $zugferddatas->setDocumentBuyerLegalOrganisation($client->siren, '0002', $client->label);
        }
        if ($client->intra_community_vat) {
            $zugferddatas->addDocumentBuyerTaxRegistration('VA', $client->intra_community_vat);
        }

        // Lieu de livraison (BG-13). Ce bloc doit être renseigné : la
        // bibliothèque émet toujours le conteneur ApplicableHeaderTradeDelivery,
        // et un conteneur vide viole PEPPOL-EN16931-R008. La règle porte le
        // libellé « still status warning », mais la plateforme rejette le
        // document dessus (fr:213, motif REJ_SEMAN) — un avertissement à la
        // lecture, un refus dans les faits.
        //
        // On n'invente pas de date de livraison : seule l'adresse de la facture
        // est reprise, ce qui est factuel et suffit à rendre le bloc valide.
        //
        // L'ordre compte : setDocumentShipToAddress() n'écrit rien tant que la
        // partie destinataire n'existe pas, et celle-ci n'est créée que si au
        // moins un de ses champs est fourni.
        $zugferddatas->setDocumentShipTo($client->label);
        $zugferddatas->setDocumentShipToAddress(
            $clientAddress->adress ?? null,
            null,
            null,
            $clientAddress->zipcode ?? null,
            $clientAddress->city ?? null,
            $this->countryCode($clientAddress->country ?? null)
        );

        // Mentions légales françaises obligatoires (BT-22, règle BR-FR-05) :
        // pénalités de retard, indemnité de recouvrement et escompte doivent
        // figurer dans les notes, chacune sous son code sujet.
        foreach ($this->legalNotices() as $subjectCode => $content) {
            $zugferddatas->addDocumentNote($content, null, $subjectCode);
        }

        // Adresses électroniques de facturation (BT-34 vendeur, BT-49 acheteur).
        // C'est sur elles que la plateforme route le document : sans BT-49, elle
        // ne sait pas à qui remettre la facture et refuse le dépôt.
        if ($sellerAddress = $this->electronicAddress($factory)) {
            $zugferddatas->setDocumentSellerCommunication($sellerAddress['scheme'], $sellerAddress['value']);
        }
        if ($buyerAddress = $this->electronicAddress($client)) {
            $zugferddatas->setDocumentBuyerCommunication($buyerAddress['scheme'], $buyerAddress['value']);
        }

        // Facture définitive après acompte : référence des factures d'acompte déduites (BG-3).
        foreach ($deductedInvoices as $deducted) {
            $zugferddatas->addDocumentInvoiceReferencedDocument(
                $deducted->code,
                '386',
                \Carbon\Carbon::parse($deducted->created_at)
            );
        }

        // Moyen et conditions de paiement
        if ($factory->iban) {
            $zugferddatas->addDocumentPaymentMeanToCreditTransfer(
                $factory->iban,
                $factory->name,
                null,
                $factory->bic ?: null
            );
        }
        if ($invoice->due_date) {
            $dueDate = \Carbon\Carbon::parse($invoice->due_date);
            $zugferddatas->addDocumentPaymentTerm('Échéance le ' . $dueDate->format('d/m/Y'), $dueDate);
        }

        // Ventilation de la TVA (BG-23) : un groupe par (catégorie + taux), base
        // + montant. La catégorie et le motif d'exonération proviennent du code
        // de TVA de chaque ligne (InvoiceCalculatorService::getVatBreakdown) ;
        // obligatoire dès que la catégorie n'est ni S ni Z (BT-120/BT-121).
        foreach ($vatBreakdown as $vat) {
            $zugferddatas->addDocumentTax(
                $vat['category'],
                'VAT',
                round($vat['base'], 2),
                round($vat['vat'], 2),
                $vat['rate'],
                $vat['exemption_reason_text'] ?: null,
                $vat['exemption_reason_code'] ?: null
            );
        }

        // Totaux : grand total, dû, total lignes, charges, remises, base TVA, TVA, arrondi, payé.
        $zugferddatas->setDocumentSummation(
            round($totalPrice, 2),
            round($invoice->remaining_amount ?? $totalPrice, 2),
            round($subPrice, 2),
            0.0,
            0.0,
            round($subPrice, 2),
            $totalVAT,
            0.0,
            round($invoice->paid_amount ?? 0, 2)
        );

        // Lignes de facture (snapshot des prix, remise et TVA figés)
        foreach ($lines as $key => $line) {
            $zugferddatas->addNewPosition($key + 1)
                ->setDocumentPositionProductDetails($line['label'] ?: $line['code'], null, $line['code'])
                ->setDocumentPositionGrossPrice(round($line['unit_price'], 2));

            // Indice du plan : attribut d'article (BT-160 / BT-161), seulement s'il existe.
            if (!empty($line['ind'])) {
                $zugferddatas->addDocumentPositionProductCharacteristic('Indice', (string) $line['ind']);
            }

            if ($line['discount'] > 0) {
                $zugferddatas->addDocumentPositionGrossPriceAllowanceCharge(
                    round($line['unit_price'] * $line['discount'] / 100, 2),
                    false, // remise (allowance), pas une charge
                    $line['discount'],
                    round($line['unit_price'], 2),
                    'Remise'
                );
            }

            $zugferddatas->setDocumentPositionNetPrice(round($line['net_unit_price'], 2))
                ->setDocumentPositionQuantity($line['qty'], $this->unitCode($line['unit_code']))
                ->addDocumentPositionTax(
                    $line['vat_category'],
                    'VAT',
                    $line['vat_rate'],
                    null,
                    $line['exemption_reason_text'] ?: null,
                    $line['exemption_reason_code'] ?: null
                )
                ->setDocumentPositionLineSummation(round($line['line_total'], 2));
        }

        return $zugferddatas;
    }

    /**
     * Rend le PDF lisible (« human readable view ») qui portera le XML.
     *
     * Effet de bord assumé et hérité du rendu historique : la vue attend les
     * lignes sur $invoice->Lines, pas sur la relation invoiceLines.
     */
    private function renderReadablePdf(Invoices $invoice): string
    {
        $factory    = app('Factory');
        $currency   = $factory->curency ?? 'EUR';
        $calculator = new InvoiceCalculatorService($invoice);

        $typeDocumentName    = (int) $invoice->invoice_type === 4
            ? __('down_payments.document_title')
            : __('general_content.invoice_trans_key');
        $formattedTotalPrice = Number::currency($calculator->getTotalPrice(), $currency, config('app.locale'));
        $formattedSubPrice   = Number::currency($calculator->getSubTotal(), $currency, config('app.locale'));
        $vatPrice            = $calculator->getVatTotal();
        $normalizeCurrency   = fn ($value) => str_replace(["\u{00A0}", "\u{202F}"], ' ', (string) $value);

        $invoice->Lines = $invoice->invoiceLines;
        unset($invoice->invoiceLines);

        $Document  = $invoice;
        $Factory   = $factory;
        $image     = $factory->getImageFactoryPath();
        $customCss = $factory->pdf_custom_css;
        $view      = $this->themeResolver->resolveForDocument($invoice, 'print/pdf-invoice', $factory);

        return PDF::loadView($view, compact(
            'typeDocumentName', 'Document', 'Factory', 'image',
            'formattedTotalPrice', 'formattedSubPrice', 'vatPrice',
            'customCss', 'normalizeCurrency'
        ))->stream();
    }

    /**
     * Refuse de produire un document électronique pour une facture qui n'est
     * pas émise. Un Factur-X porte un type UNTDID 380 et un numéro : le sortir
     * d'un brouillon (encore renumérotable, encore supprimable) ou d'une
     * proforma (document commercial, sans valeur comptable) fabrique une
     * facture qui n'existe pas.
     *
     * La garde est ici et non dans le contrôleur parce que le dépôt PDP
     * (SuperPdpGateway::submit) appelle buildPdf() sans passer par HTTP.
     */
    private function assertIssuable(Invoices $invoice): void
    {
        if ((int) $invoice->statu === 1) {
            throw new \RuntimeException(__('general_content.invoice_draft_no_facturx_trans_key'));
        }

        if ((int) $invoice->invoice_type === 3) {
            throw new \RuntimeException(__('general_content.invoice_proforma_no_facturx_trans_key'));
        }
    }

    /**
     * Vérifie que les deux parties sont identifiables avant de construire le
     * document.
     *
     * Sans ce contrôle, une facture adressée à une société de démonstration
     * part jusqu'à la plateforme et revient sous forme de règle schematron
     * («\u{00A0}[BR-CO-09] The Seller VAT identifier shall have a prefix…\u{00A0}»),
     * message exact mais illisible pour l'utilisateur, et qui ne dit ni quelle
     * société ni quel champ corriger. On préfère échouer ici, en français, en
     * énumérant tout ce qui manque d'un coup plutôt qu'un problème par essai.
     *
     * @throws \RuntimeException si une donnée obligatoire manque ou est invalide
     */
    private function assertPartiesAreIdentifiable(Invoices $invoice, object $factory, ?object $client, ?object $clientAddress): void
    {
        $problems = [];

        // Vendeur — paramètres de la société (Administration → Société).
        if (blank($factory->siren)) {
            $problems[] = 'Votre société n\'a pas de SIREN (BT-30).';
        } elseif (! $this->looksLikeSiren($factory->siren)) {
            $problems[] = "Le SIREN de votre société («\u{00A0}{$factory->siren}\u{00A0}») doit comporter 9 chiffres (BT-30).";
        }
        if (blank($factory->vat_num)) {
            $problems[] = 'Votre société n\'a pas de numéro de TVA intracommunautaire (BT-31).';
        } elseif (! $this->looksLikeVatNumber($factory->vat_num)) {
            $problems[] = "Le numéro de TVA de votre société («\u{00A0}{$factory->vat_num}\u{00A0}») doit commencer par le code pays, par exemple FR12345678901 (BT-31).";
        }
        if (blank($factory->address) || blank($factory->zipcode) || blank($factory->city)) {
            $problems[] = 'L\'adresse postale de votre société est incomplète : rue, code postal et ville sont obligatoires (BG-5).';
        }
        if ($this->countryCode($factory->country) === null) {
            $problems[] = "Le pays de votre société («\u{00A0}{$factory->country}\u{00A0}») n'est pas reconnu : choisissez-le dans la liste de l'écran Société (BT-40).";
        }

        // Acheteur — fiche société du client.
        if (! $client) {
            $problems[] = 'La facture n\'est rattachée à aucun client.';
        } else {
            $name = $client->label ?: "#{$client->id}";

            if (! $clientAddress) {
                $problems[] = "Le client «\u{00A0}{$name}\u{00A0}» n'a aucune adresse postale (BG-8).";
            } elseif ($this->countryCode($clientAddress->country ?? null) === null) {
                $problems[] = "Le pays de l'adresse du client «\u{00A0}{$name}\u{00A0}» («\u{00A0}{$clientAddress->country}\u{00A0}») n'est pas reconnu : saisissez-le en toutes lettres ou par son code ISO à deux lettres, par exemple AT (BT-55).";
            }
            if (filled($client->intra_community_vat) && ! $this->looksLikeVatNumber($client->intra_community_vat)) {
                $problems[] = "Le numéro de TVA du client «\u{00A0}{$name}\u{00A0}» («\u{00A0}{$client->intra_community_vat}\u{00A0}») doit commencer par le code pays, par exemple FR12345678901 (BT-48).";
            }
            if (filled($client->siren) && ! $this->looksLikeSiren($client->siren)) {
                $problems[] = "Le SIREN du client «\u{00A0}{$name}\u{00A0}» («\u{00A0}{$client->siren}\u{00A0}») doit comporter 9 chiffres (BT-47).";
            }
            if (! $this->electronicAddress($client)) {
                $problems[] = "Le client «\u{00A0}{$name}\u{00A0}» n'a ni adresse électronique de facturation ni SIREN : la plateforme ne saurait pas à qui remettre la facture (BT-49).";
            }
        }

        if ($problems !== []) {
            throw new \RuntimeException(
                "La facture {$invoice->code} ne peut pas être émise en facturation électronique :\n"
                . '— ' . implode("\n— ", $problems)
            );
        }
    }

    /**
     * Mentions légales obligatoires sur toute facture entre professionnels en
     * France (art. L441-9 et L441-10 du Code de commerce), portées par BT-22
     * sous les codes sujet attendus par le schematron français :
     *   PMD — pénalités de retard
     *   PMT — indemnité forfaitaire pour frais de recouvrement
     *   AAB — escompte pour paiement anticipé, ou son absence
     *
     * Les textes par défaut reprennent le régime légal supplétif. Une société
     * dont les CGV prévoient un taux ou un escompte différent doit les
     * surcharger via config/invoicing.php, sous peine de contradiction entre
     * ses conditions de vente et ses factures.
     *
     * @return array<string, string> code sujet => texte
     */
    private function legalNotices(): array
    {
        return array_filter(config('invoicing.legal_notices', [
            'PMD' => 'En cas de retard de paiement, des pénalités sont exigibles au taux de trois fois le taux d\'intérêt légal, sans qu\'un rappel soit nécessaire.',
            'PMT' => 'Tout retard de paiement donne lieu à une indemnité forfaitaire pour frais de recouvrement de 40 euros (art. L441-10 du Code de commerce).',
            'AAB' => 'Aucun escompte n\'est accordé pour paiement anticipé.',
        ]));
    }

    /**
     * Le SIREN est émis avec le schéma 0002 (SIRENE) : 9 chiffres exactement.
     * Un SIRET (14 chiffres) relèverait du schéma 0009 et serait mal interprété.
     */
    private function looksLikeSiren(?string $value): bool
    {
        return (bool) preg_match('/^\d{9}$/', preg_replace('/\s+/', '', (string) $value));
    }

    /**
     * Un numéro de TVA doit porter un préfixe pays ISO 3166-1 alpha-2 (BR-CO-09),
     * la Grèce pouvant utiliser « EL ». On ne valide pas la clé de contrôle :
     * c'est le rôle du validateur de la plateforme, pas le nôtre.
     */
    private function looksLikeVatNumber(?string $value): bool
    {
        return (bool) preg_match('/^[A-Z]{2}[0-9A-Z]{2,}$/i', preg_replace('/\s+/', '', (string) $value));
    }

    /**
     * Adresse électronique de facturation d'une partie (BT-34 / BT-49).
     *
     * Repli sur le SIREN quand l'adresse n'est pas renseignée : c'est le choix
     * que fait la majorité des entreprises françaises, et la valeur par défaut
     * recommandée pour ouvrir une ligne d'annuaire. Le repli ne s'applique pas
     * hors du référentiel français (scheme 0225), où le SIREN n'a pas de sens.
     *
     * @return array{scheme: string, value: string}|null
     */
    private function electronicAddress(object $party): ?array
    {
        $scheme = trim((string) ($party->electronic_address_scheme ?? '')) ?: '0225';
        $value  = trim((string) ($party->electronic_address ?? ''));

        if ($value === '' && $scheme === '0225') {
            $value = trim((string) ($party->siren ?? ''));
        }

        return $value !== '' ? ['scheme' => $scheme, 'value' => $value] : null;
    }

    /**
     * Cadre de facturation (BT-23). Une facture qui déduit un acompte est une
     * « facture définitive après acompte » : même lettre (B / S / M), chiffre 4
     * (B4, S4, M4). Sinon la valeur configurée, inchangée.
     */
    private function businessProcess($deductedInvoices): string
    {
        $configured = (string) config('invoicing.business_process', 'M1');

        if ($deductedInvoices->isEmpty() || ! preg_match('/^[BSM]\d$/', $configured)) {
            return $configured;
        }

        return $configured[0] . '4';
    }

    /** Type de document (UNTDID 1001) selon le type de facture interne. */
    private function documentTypeCode(Invoices $invoice): string
    {
        return [
            1 => '380', // facture
            2 => '381', // avoir
            3 => '380', // proforma (traité comme facture)
            4 => '386', // facture d'acompte
        ][$invoice->invoice_type] ?? '380';
    }

    /**
     * Normalise un pays en code ISO 3166-1 alpha-2 (requis EN 16931, BT-40/BT-55).
     *
     * Vide = FR (ERP français, adresses souvent saisies sans pays). Un pays non
     * reconnu renvoie null : assertPartiesAreIdentifiable() le signale avant la
     * construction, au lieu de déclarer l'adresse en France (#1243).
     */
    public function countryCode(?string $value): ?string
    {
        return trim((string) $value) === '' ? 'FR' : CountryCodes::resolve($value);
    }

    /**
     * Convertit l'unité interne en code unité UN/ECE Rec. 20 (EN 16931, BT-130).
     * Par défaut 'C62' (unité/pièce), code générique recommandé par la norme.
     */
    public function unitCode(?string $code): string
    {
        $map = [
            'pcs' => 'C62', 'pc' => 'C62', 'u' => 'C62', 'unite' => 'C62', 'piece' => 'C62',
            'kg' => 'KGM', 'g' => 'GRM', 't' => 'TNE',
            'm' => 'MTR', 'ml' => 'MTR', 'm2' => 'MTK', 'm²' => 'MTK', 'm3' => 'MTQ', 'm³' => 'MTQ',
            'l' => 'LTR', 'h' => 'HUR', 'heure' => 'HUR',
        ];

        return $map[mb_strtolower(trim((string) $code))] ?? 'C62';
    }
}
