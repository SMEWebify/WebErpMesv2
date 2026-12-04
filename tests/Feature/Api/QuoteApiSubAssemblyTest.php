<?php

namespace Tests\Feature\Api;

use App\Models\Accounting\AccountingDelivery;
use App\Models\Accounting\AccountingPaymentConditions;
use App\Models\Accounting\AccountingPaymentMethod;
use App\Models\Accounting\AccountingVat;
use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\SubAssemblyDetail;
use App\Models\Products\Products;
use App\Models\User;
use App\Models\Workflow\QuoteLines;
use App\Models\Workflow\Quotes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase 5 du chantier multi-niveau — API Nest4Quote / Radquote.
 *
 * Teste l'acceptation de `lines[].sub_assemblies[]` récursifs, avec respect
 * de la convention : seule la racine porte `quote_lines_id`, les niveaux
 * inférieurs ne portent que `sub_assembly_id`.
 */
class QuoteApiSubAssemblyTest extends TestCase
{
    use RefreshDatabase;

    private Companies $company;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(), ['*']);
        // Référentiel minimal exigé par ProductsFactory (methods_families_id non null)
        \App\Models\Methods\MethodsFamilies::factory()->create();

        $this->company = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $this->company->id]);
        CompaniesAddresses::factory()->create(['companies_id' => $this->company->id]);
    }

    private function send(array $subAssemblies): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('api.quote.store'), [
            'label'        => 'Assemblage test',
            'companies_id' => $this->company->id,
            'accounting_payment_conditions_id' => AccountingPaymentConditions::value('id'),
            'accounting_payment_methods_id'    => AccountingPaymentMethod::value('id'),
            'accounting_deliveries_id'         => AccountingDelivery::value('id'),
            'lines'        => [[
                'ordre' => 1, 'label' => 'Platine assemblée', 'qty' => 10, 'selling_price' => 150,
                'accounting_vats_id' => AccountingVat::value('id'),
                'methods_units_id'   => MethodsUnits::value('id'),
                'sub_assemblies'     => $subAssemblies,
            ]],
        ]);
    }

    public function test_an_ad_hoc_sub_assembly_is_stored_on_the_line(): void
    {
        $this->send([
            [
                'ordre' => 10,
                'code'  => 'EXT-0001',
                'label' => 'Sous-ensemble importé',
                'qty'   => 1,
                'unit_price' => 20,
            ],
        ])->assertCreated();

        $line = QuoteLines::latest('id')->firstOrFail();
        $sa   = SubAssembly::where('quote_lines_id', $line->id)->firstOrFail();

        $this->assertSame('EXT-0001', $sa->code);
        $this->assertSame('Sous-ensemble importé', $sa->label);
        $this->assertNull($sa->child_id);
        $this->assertNull($sa->sub_assembly_id);
        $this->assertSame('8', $sa->origin);
    }

    public function test_child_code_is_resolved_to_a_catalog_product(): void
    {
        $product = Products::factory()->create(['code' => 'CAT-001', 'label' => 'Article catalogue']);

        $this->send([
            [
                'ordre'      => 10,
                'child_code' => 'CAT-001',
                'qty'        => 2,
                'unit_price' => 30,
            ],
        ])->assertCreated();

        $sa = SubAssembly::whereNotNull('quote_lines_id')->firstOrFail();
        $this->assertSame($product->id, $sa->child_id);
    }

    public function test_an_unknown_child_code_falls_back_to_ad_hoc_and_keeps_the_code(): void
    {
        // Pas de Product dans le catalogue : la ligne devient ad hoc et conserve
        // le code externe dans `code` pour un rattachement a posteriori.
        $this->send([
            [
                'ordre'      => 10,
                'child_code' => 'INCONNU-42',
                'label'      => 'Pièce sans article',
                'qty'        => 1,
                'unit_price' => 5,
            ],
        ])->assertCreated();

        $sa = SubAssembly::whereNotNull('quote_lines_id')->firstOrFail();
        $this->assertNull($sa->child_id);
        $this->assertSame('INCONNU-42', $sa->code);
    }

    public function test_nested_sub_assemblies_follow_the_root_convention(): void
    {
        // Arbre : A → B → C (3 niveaux). Seul A porte quote_lines_id,
        // B et C ne portent que sub_assembly_id.
        $this->send([
            [
                'ordre' => 10, 'label' => 'A (racine)', 'qty' => 1, 'unit_price' => 100,
                'sub_assemblies' => [
                    [
                        'ordre' => 10, 'label' => 'B (niveau 2)', 'qty' => 2, 'unit_price' => 50,
                        'sub_assemblies' => [
                            ['ordre' => 10, 'label' => 'C (niveau 3)', 'qty' => 3, 'unit_price' => 20],
                        ],
                    ],
                ],
            ],
        ])->assertCreated();

        $line = QuoteLines::latest('id')->firstOrFail();
        $a = SubAssembly::where('quote_lines_id', $line->id)->firstOrFail();
        $b = SubAssembly::where('sub_assembly_id', $a->id)->firstOrFail();
        $c = SubAssembly::where('sub_assembly_id', $b->id)->firstOrFail();

        // Convention : B et C ne portent PAS quote_lines_id
        $this->assertNull($b->quote_lines_id);
        $this->assertNull($c->quote_lines_id);
        $this->assertSame('A (racine)', $a->label);
        $this->assertSame('C (niveau 3)', $c->label);
    }

    public function test_a_sub_assembly_without_identity_is_skipped_but_siblings_are_kept(): void
    {
        // Payload avec une ligne sans aucun identifiant (ni child_id, ni code, ni label) :
        // elle est ignorée, les voisines passent.
        $this->send([
            ['ordre' => 10, 'label' => 'A', 'qty' => 1, 'unit_price' => 10],
            ['ordre' => 20, 'qty' => 1, 'unit_price' => 0], // sans identité → ignoré
            ['ordre' => 30, 'label' => 'C', 'qty' => 1, 'unit_price' => 30],
        ])->assertCreated();

        $saLabels = SubAssembly::whereNotNull('quote_lines_id')->orderBy('ordre')->pluck('label')->all();
        $this->assertSame(['A', 'C'], $saLabels);
    }

    public function test_a_task_inside_a_sub_assembly_survives_an_unknown_operation_code(): void
    {
        // Régression Nest4Quote : avant correction, le log de syncTasks référait
        // encore $line->id (devenu $parent), ce qui transformait toute tâche avec
        // un operation_code inconnu en erreur 500 au lieu d'un warning silencieux.
        $this->send([
            [
                'ordre' => 10, 'label' => 'Assemblage', 'qty' => 1, 'unit_price' => 100,
                'tasks' => [
                    [
                        'label'          => 'Opération au code inconnu',
                        'operation_code' => 'POSTE-INEXISTANT',
                        'unit_cost'      => 10,
                        'unit_price'     => 15,
                    ],
                ],
            ],
        ])->assertCreated();

        $sa = SubAssembly::whereNotNull('quote_lines_id')->firstOrFail();
        $task = \App\Models\Planning\Task::where('sub_assembly_id', $sa->id)->firstOrFail();
        $this->assertNull($task->methods_services_id);
        $this->assertSame('Opération au code inconnu', $task->label);
    }

    public function test_technical_detail_is_persisted_for_nested_sub_assemblies(): void
    {
        // Détail présent à la racine et sur un enfant imbriqué : les deux
        // sous-ensembles reçoivent leur propre SubAssemblyDetail (jamais partagé).
        $this->send([
            [
                'ordre' => 10, 'label' => 'A', 'qty' => 1, 'unit_price' => 100,
                'ind' => 'B',
                'detail' => ['material' => 'S355', 'thickness' => 8, 'x_size' => 500],
                'sub_assemblies' => [
                    [
                        'ordre' => 10, 'label' => 'A1 (fils)', 'qty' => 4, 'unit_price' => 15,
                        'detail' => ['material' => 'Inox 304L', 'thickness' => 3],
                    ],
                ],
            ],
        ])->assertCreated();

        $a  = SubAssembly::whereNotNull('quote_lines_id')->firstOrFail();
        $a1 = SubAssembly::where('sub_assembly_id', $a->id)->firstOrFail();

        $this->assertSame('B', $a->ind);
        $this->assertSame('S355', SubAssemblyDetail::where('sub_assemblies_id', $a->id)->value('material'));
        $this->assertEquals(500, (float) SubAssemblyDetail::where('sub_assemblies_id', $a->id)->value('x_size'));
        $this->assertSame('Inox 304L', SubAssemblyDetail::where('sub_assemblies_id', $a1->id)->value('material'));
        // Deux détails distincts, un par sous-ensemble.
        $this->assertSame(2, SubAssemblyDetail::count());
    }

    public function test_renewed_payload_soft_deletes_orphan_root_sub_assemblies(): void
    {
        // Création initiale avec 2 sous-ensembles racines.
        $this->send([
            ['ordre' => 10, 'label' => 'A', 'qty' => 1, 'unit_price' => 10],
            ['ordre' => 20, 'label' => 'B', 'qty' => 1, 'unit_price' => 20],
        ])->assertCreated();

        $quote = Quotes::latest('id')->firstOrFail();
        $line  = QuoteLines::where('quotes_id', $quote->id)->firstOrFail();
        $this->assertSame(2, SubAssembly::where('quote_lines_id', $line->id)->count());
        $a = SubAssembly::where('quote_lines_id', $line->id)->where('label', 'A')->firstOrFail();

        // Nouveau PUT qui garde A par son id ; B absent → soft-delete.
        $this->putJson(route('api.quote.update', $quote), [
            'label'        => 'Assemblage test',
            'companies_id' => $this->company->id,
            'accounting_payment_conditions_id' => AccountingPaymentConditions::value('id'),
            'accounting_payment_methods_id'    => AccountingPaymentMethod::value('id'),
            'accounting_deliveries_id'         => AccountingDelivery::value('id'),
            'lines' => [[
                'id'    => $line->id,
                'ordre' => 1, 'label' => 'Platine assemblée', 'qty' => 10, 'selling_price' => 150,
                'accounting_vats_id' => AccountingVat::value('id'),
                'methods_units_id'   => MethodsUnits::value('id'),
                'sub_assemblies'     => [
                    ['id' => $a->id, 'ordre' => 10, 'label' => 'A', 'qty' => 1, 'unit_price' => 10],
                ],
            ]],
        ])->assertOk();

        $this->assertSame(1, SubAssembly::where('quote_lines_id', $line->id)->count());
        $this->assertSame(1, SubAssembly::withTrashed()->where('quote_lines_id', $line->id)->whereNotNull('deleted_at')->count());
    }
}
