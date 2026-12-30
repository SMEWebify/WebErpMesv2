<?php

namespace App\Services\Files;

use App\Models\Admin\UserEmploymentContracts;
use App\Models\Companies\Companies;
use App\Models\Planning\SubAssembly;
use App\Models\Products\Batch;
use App\Models\Products\Inventory;
use App\Models\Products\Products;
use App\Models\Products\StockMove;
use App\Models\Purchases\PurchaseReceipt;
use App\Models\Purchases\SubcontractShipment;
use App\Models\Purchases\Purchases;
use App\Models\Purchases\PurchasesQuotation;
use App\Models\Quality\QualityDerogation;
use App\Models\Quality\QualityNonConformity;
use App\Models\Quality\QualityTest;
use App\Models\User;
use App\Models\UserExpenseReport;
use App\Models\Welding\WelderQualification;
use App\Models\Welding\WeldingProcedure;
use App\Models\Workflow\CreditNotes;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Leads;
use App\Models\Workflow\Opportunities;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use Illuminate\Database\Eloquent\Model;

/**
 * Whitelist of the entities a file can be attached to.
 *
 * The front-end sends a short alias rather than a class name, so a crafted
 * request cannot make the controller resolve an arbitrary model.
 */
class FileableRegistry
{
    /**
     * @var array<string, class-string<Model>>
     */
    private const MAP = [
        'company' => Companies::class,
        // Piste : e-mail d'origine d'une demande entrante et ses pièces jointes.
        'lead' => Leads::class,
        'opportunity' => Opportunities::class,
        'quote' => Quotes::class,
        'quote-line' => QuoteLines::class,
        'order' => Orders::class,
        'order-line' => OrderLines::class,
        // Sous-ensemble multi-niveau : plans, STEP, DXF propres à l'assemblage
        // de cette commande / devis (ne touchent pas la base article).
        'sub-assembly' => SubAssembly::class,
        'delivery' => Deliverys::class,
        'invoice' => Invoices::class,
        'credit-note' => CreditNotes::class,
        'product' => Products::class,
        'purchase' => Purchases::class,
        // Demande de prix : offre PDF du fournisseur (rôle offre_fournisseur).
        'purchase-quotation' => PurchasesQuotation::class,
        'purchase-receipt' => PurchaseReceipt::class,
        // Bon d'envoi au sous-traitant : bon émargé par le transporteur ou le sous-traitant.
        'subcontract-shipment' => SubcontractShipment::class,
        'stock-move' => StockMove::class,
        // Lot / coulée : certificat matière.
        'batch' => Batch::class,
        'non-conformity' => QualityNonConformity::class,
        'derogation' => QualityDerogation::class,
        // Soudage : PV de QMOS, DMOS, certificats de qualification des soudeurs.
        'welding-procedure' => WeldingProcedure::class,
        'welder-qualification' => WelderQualification::class,
        // Essai / CND : films, photos, rapports du sous-traitant ; le PV visé y est aussi.
        'quality-test' => QualityTest::class,
        // Counting XLSX archived at inventory validation.
        'inventory' => Inventory::class,
        // Employee folder: confidential, see FilePolicy / self::CONFIDENTIAL.
        'user' => User::class,
        'employment-contract' => UserEmploymentContracts::class,
        // Expense receipts: confidential as well.
        'expense-report' => UserExpenseReport::class,
    ];

    /**
     * Aliases whose documents hold personal data. They are never readable by
     * the whole factory: FilePolicy narrows them down to the employee
     * concerned and to HR.
     *
     * @var array<int, string>
     */
    private const CONFIDENTIAL = [
        'user',
        'employment-contract',
        'expense-report',
    ];

    /**
     * Permission required to list or attach documents on an alias, when the
     * entity screen itself is permission-gated. Without it the GED was a side
     * door: a role kept off the catalogue could still upload to any product
     * through /files/json/store (GHSA-rqxq-q992-xj2h).
     *
     * @var array<string, string>
     */
    private const PERMISSIONS = [
        'product' => 'products-menu',
        'batch' => 'stock-lot-serial-management',
    ];

    /**
     * Permission required, on top of the read one, to attach, edit or detach
     * documents on an alias: the item master is read by sales (products-menu)
     * but only the technical department writes to it (products-edit).
     *
     * @var array<string, string>
     */
    private const WRITE_PERMISSIONS = [
        'product' => 'products-edit',
        // Documents des fiches dont le module a un droit : sans lui, tout rôle
        // déposait, remplaçait ou détachait un fichier d'un devis, d'une
        // commande, d'une facture… (le dépôt est l'écriture du module). La
        // lecture reste ouverte à l'usine (FilePolicy::view).
        'company' => 'companies-menu',
        'lead' => 'leads-menu',
        'opportunity' => 'opportunities-menu',
        'quote' => 'quotes-menu',
        'quote-line' => 'quotes-menu',
        'order' => 'orders-menu',
        'order-line' => 'orders-menu',
        // Sous-ensemble d'une ligne de devis, de commande ou d'une gamme d'article.
        'sub-assembly' => 'quotes-menu|orders-menu|products-edit',
        'delivery' => 'deliverys-menu',
        'invoice' => 'invoices-menu',
        'credit-note' => 'invoices-menu',
        'purchase' => 'purchases-menu',
        'purchase-quotation' => 'purchases-menu',
        'purchase-receipt' => 'purchases-menu',
        'subcontract-shipment' => 'purchases-menu',
        'non-conformity' => 'quality-menu',
        'derogation' => 'quality-menu',
        'welding-procedure' => 'welding-manage',
        'welder-qualification' => 'welding-manage',
        'quality-test' => 'quality-tests-edit',
    ];

    public static function permissionFor(string $alias): ?string
    {
        return self::PERMISSIONS[$alias] ?? null;
    }

    public static function writePermissionFor(string $alias): ?string
    {
        return self::WRITE_PERMISSIONS[$alias] ?? null;
    }

    /**
     * Le droit d'un alias, « a|b » = l'un des deux suffit (même écriture que le
     * middleware permission:). Pas de droit = permis.
     */
    public static function userCan(?\App\Models\User $user, ?string $permission): bool
    {
        if ($permission === null) {
            return true;
        }

        return $user !== null && $user->canAny(explode('|', $permission));
    }

    /**
     * Model classes guarded by a write permission, keyed by class.
     *
     * @return array<class-string<Model>, string>
     */
    public static function writePermissionsByClass(): array
    {
        $byClass = [];

        foreach (self::WRITE_PERMISSIONS as $alias => $permission) {
            $byClass[self::MAP[$alias]] = $permission;
        }

        return $byClass;
    }

    /**
     * Does this alias carry personal data?
     */
    public static function isConfidential(string $alias): bool
    {
        return in_array($alias, self::CONFIDENTIAL, true);
    }

    /**
     * Model classes holding personal data.
     *
     * @return array<int, class-string<Model>>
     */
    public static function confidentialClasses(): array
    {
        return array_values(array_map(
            static fn (string $alias) => self::MAP[$alias],
            self::CONFIDENTIAL
        ));
    }

    /**
     * @return array<int, string>
     */
    public static function aliases(): array
    {
        return array_keys(self::MAP);
    }

    /**
     * Resolve an alias to its model class.
     *
     * @return class-string<Model>|null
     */
    public static function classFor(string $alias): ?string
    {
        return self::MAP[$alias] ?? null;
    }

    /**
     * Reverse lookup, used when rendering a Blade mount from a model instance.
     */
    public static function aliasFor(Model|string $model): ?string
    {
        $class = $model instanceof Model ? $model::class : $model;

        $alias = array_search($class, self::MAP, true);

        return $alias === false ? null : $alias;
    }

    /**
     * Find the entity behind an alias/id pair.
     */
    public static function find(string $alias, int|string $id): ?Model
    {
        $class = self::classFor($alias);

        if ($class === null) {
            return null;
        }

        // Les documents d'une trame de devis restent accessibles depuis la trame.
        if (method_exists($class, 'withTemplates')) {
            return $class::withTemplates()->find($id);
        }

        return $class::find($id);
    }
}
