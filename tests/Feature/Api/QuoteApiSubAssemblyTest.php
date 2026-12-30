<?php

namespace Tests\Feature\Api;

use App\Models\Companies\Companies;
use App\Models\Companies\CompaniesAddresses;
use App\Models\Companies\CompaniesContacts;
use App\Models\Planning\SubAssembly;
use App\Models\Planning\SubAssemblyDetail;
use App\Models\User;
use App\Models\Workflow\QuoteLines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * API devis : réponse enrichie des sous-ensembles (ids + chemin d'ordres) et
 * vignette base64 des sous-ensembles — même traitement qu'une vignette de
 * ligne. Permet à un logiciel de chiffrage (Nest4Quote) de retrouver chaque
 * sous-ensemble après POST / PUT pour y déposer un fichier via
 * /api/files/json/store (fileable_type=sub-assembly, fileable_id=<id>).
 */
class QuoteApiSubAssemblyTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    use RefreshDatabase;

    private Companies $company;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(), ['*']);
        $this->company = Companies::factory()->create();
        CompaniesContacts::factory()->create(['companies_id' => $this->company->id]);
        CompaniesAddresses::factory()->create(['companies_id' => $this->company->id]);
    }

    /** Payload minimal avec une ligne et un arbre de sous-ensembles sur 2 niveaux. */
    private function payloadWithSubAssemblies(array $innerSa = [], array $detail = []): array
    {
        $vat = \App\Models\Accounting\AccountingVat::value('id');
        $unit = \App\Models\Methods\MethodsUnits::value('id');

        return [
            'label'        => 'Ensemble soudé',
            'companies_id' => $this->company->id,
            'accounting_payment_conditions_id' => \App\Models\Accounting\AccountingPaymentConditions::value('id'),
            'accounting_payment_methods_id'    => \App\Models\Accounting\AccountingPaymentMethod::value('id'),
            'accounting_deliveries_id'         => \App\Models\Accounting\AccountingDelivery::value('id'),
            'lines' => [[
                'ordre' => 1, 'label' => 'Ensemble', 'qty' => 1, 'selling_price' => 500,
                'accounting_vats_id' => $vat, 'methods_units_id' => $unit,
                'sub_assemblies' => [
                    [
                        'ordre' => 10, 'code' => 'SA-ROOT', 'label' => 'Châssis',
                        'qty' => 1, 'unit_price' => 250,
                        'sub_assemblies' => [
                            array_merge([
                                'ordre' => 5, 'code' => 'SA-PIECE', 'label' => 'Patte',
                                'qty' => 2, 'unit_price' => 15,
                            ], $innerSa, $detail === [] ? [] : ['detail' => $detail]),
                        ],
                    ],
                ],
            ]],
        ];
    }

    // ------------------------------------------------------------------
    // 1) La réponse renvoie l'arborescence des sous-ensembles avec leurs ids
    // ------------------------------------------------------------------

    public function test_the_store_response_exposes_sub_assembly_ids_recursively(): void
    {
        $response = $this->postJson(route('api.quote.store'), $this->payloadWithSubAssemblies())
            ->assertCreated();

        $line = $response->json('data.quote_lines.0');
        $this->assertNotNull($line['id']);
        $this->assertCount(1, $line['sub_assemblies'], 'La ligne doit porter 1 SA racine');

        $saRoot = $line['sub_assemblies'][0];
        $this->assertSame('SA-ROOT', $saRoot['code']);
        $this->assertSame(10, (int) $saRoot['ordre']);
        $this->assertNotNull($saRoot['id']);

        $this->assertCount(1, $saRoot['sub_assemblies'], 'Le SA racine doit porter 1 SA enfant');
        $saChild = $saRoot['sub_assemblies'][0];
        $this->assertSame('SA-PIECE', $saChild['code']);
        $this->assertSame(5, (int) $saChild['ordre']);
        $this->assertNotNull($saChild['id']);
        $this->assertNotSame($saRoot['id'], $saChild['id']);

        // Enregistrés en base avec les bonnes clés (racine sur quote_lines_id,
        // enfant sur sub_assembly_id seul — convention du chantier multi-niveau).
        $root = SubAssembly::findOrFail($saRoot['id']);
        $child = SubAssembly::findOrFail($saChild['id']);
        $this->assertSame((int) $line['id'], (int) $root->quote_lines_id);
        $this->assertNull($root->sub_assembly_id);
        $this->assertNull($child->quote_lines_id);
        $this->assertSame($root->id, $child->sub_assembly_id);
    }

    public function test_the_update_response_also_exposes_sub_assembly_ids(): void
    {
        $created = $this->postJson(route('api.quote.store'), $this->payloadWithSubAssemblies())
            ->assertCreated();
        $quoteId = $created->json('data.id');

        // Même envoi : PUT doit retourner la même structure (les ids peuvent bouger si
        // la ligne est recréée, ce qui est ok tant que la forme est présente).
        $updated = $this->putJson(route('api.quote.update', ['quote' => $quoteId]), $this->payloadWithSubAssemblies())
            ->assertOk();

        $saRoot = $updated->json('data.quote_lines.0.sub_assemblies.0');
        $this->assertSame('SA-ROOT', $saRoot['code']);
        $this->assertNotNull($saRoot['id']);
        $this->assertNotNull($saRoot['sub_assemblies'][0]['id']);
    }

    // ------------------------------------------------------------------
    // 2) picture_base64 au niveau 2 d'imbrication est enregistré
    // ------------------------------------------------------------------

    public function test_a_picture_base64_on_a_nested_sub_assembly_is_stored(): void
    {
        // Petit PNG 1x1 valide, encodé en base64.
        $png = base64_encode(
            "\x89PNG\r\n\x1a\n" .
            "\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01\x08\x02\x00\x00\x00\x90wS\xde" .
            "\x00\x00\x00\x0cIDATx\x9cc\xf8\xcf\xc0\x00\x00\x00\x03\x00\x01\x5c\xcd\xff\x69" .
            "\x00\x00\x00\x00IEND\xaeB`\x82"
        );

        $response = $this->postJson(route('api.quote.store'), $this->payloadWithSubAssemblies([], [
            'material'       => 'S235',
            'thickness'      => 3,
            'x_size'         => 100,
            'y_size'         => 50,
            'picture_base64' => $png,
        ]))->assertCreated();

        $saChild = $response->json('data.quote_lines.0.sub_assemblies.0.sub_assemblies.0');
        $this->assertNotNull($saChild['id']);

        $detail = SubAssemblyDetail::where('sub_assemblies_id', $saChild['id'])->firstOrFail();
        $this->assertSame('S235', $detail->material);
        $this->assertNotNull($detail->picture, 'picture_base64 n\'a pas été enregistrée');
        // Fichier déposé dans public/images/quote-lines par savePictureFromBase64.
        $this->assertStringEndsWith('.png', $detail->picture);
    }

    // ------------------------------------------------------------------
    // 3) GED : fileable_type=sub-assembly est accepté pour un SA de devis
    // ------------------------------------------------------------------

    public function test_a_token_can_attach_a_file_to_a_sub_assembly(): void
    {
        $response = $this->postJson(route('api.quote.store'), $this->payloadWithSubAssemblies())
            ->assertCreated();
        $saId = (int) $response->json('data.quote_lines.0.sub_assemblies.0.id');
        $this->assertGreaterThan(0, $saId);

        $file = \Illuminate\Http\UploadedFile::fake()->create('plan.dxf', 2, 'image/vnd.dxf');
        $this->postJson(route('api.files.store'), [
            'fileable_type' => 'sub-assembly',
            'fileable_id'   => $saId,
            'files'         => [$file],
        ])->assertStatus(201)
          ->assertJsonStructure(['files' => [['id']]]);
    }
}
