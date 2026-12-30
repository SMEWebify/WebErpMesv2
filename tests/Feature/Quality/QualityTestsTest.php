<?php

namespace Tests\Feature\Quality;

use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\File;
use App\Models\Methods\MethodsServices;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Quality\QualityControlDevice;
use App\Models\Quality\QualityTest;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Files\FileableRegistry;
use App\Services\Files\FileRole;
use App\Services\Quality\QualityTestException;
use App\Services\Quality\QualityTests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Essais et CND : saisie sur une ligne de commande, visa qui fige l'essai et
 * range son PV dans la GED de la ligne, NC depuis un essai non conforme,
 * appareil dont l'étalonnage était échu signalé sans bloquer.
 */
class QualityTestsTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    private User $user;
    private QualityTests $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);
        Storage::fake(config('files.disk'));
        Carbon::setTestNow('2026-11-29 09:00:00');

        $this->user = User::factory()->create(['name' => 'Claire Contrôle']);
        $this->actingAs($this->user);
        foreach ([QualityTests::PERMISSION_EDIT, QualityTests::PERMISSION_APPROVE] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        app()->forgetInstance('Factory');
        app()->instance('Factory', Factory::create([
            'name' => 'Chaudronnerie', 'address' => '1 rue', 'zipcode' => '35000', 'city' => 'Rennes',
            'phone_number' => '0', 'mail' => 'a@b.test', 'curency' => 'EUR', 'pdf_header_font_color' => '#dddddd',
        ]));
        \App\Models\Methods\MethodsUnits::factory()->create();
        \App\Models\Methods\MethodsFamilies::factory()->create();

        $this->service = app(QualityTests::class);
        app()->setLocale('fr');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function line(string $code = 'CO-0042'): OrderLines
    {
        $order = Orders::factory()->create([
            'code' => $code, 'companies_id' => Companies::factory()->create(['statu_customer' => 2])->id, 'type' => 1, 'statu' => 2,
        ]);

        return OrderLines::factory()->create([
            'orders_id' => $order->id, 'product_id' => Products::factory()->create()->id, 'qty' => 1, 'ordre' => 1,
            'label' => 'Réservoir 500 L', 'delivered_qty' => 0, 'invoiced_qty' => 0, 'delivery_status' => 1,
            'invoice_status' => 1, 'line_type' => 'article', 'ind' => 'B',
        ]);
    }

    private function test(array $data = []): QualityTest
    {
        return $this->service->create($this->line(), $data + ['type' => 'hydrostatic'], $this->user);
    }

    private function complete(QualityTest $test, array $data = []): QualityTest
    {
        return $this->service->update($test, $data + [
            'type' => $test->type, 'test_pressure' => 15, 'pressure_unit' => 'bar', 'hold_minutes' => 30,
            'test_medium' => 'eau', 'operator_user_id' => $this->user->id,
            'performed_at' => '2026-11-28 14:00', 'result' => QualityTest::RESULT_ACCEPTED,
        ]);
    }

    public function test_a_test_gets_a_code_and_its_author(): void
    {
        $test = $this->test();

        $this->assertSame('ESS-' . str_pad((string) $test->id, 5, '0', STR_PAD_LEFT), $test->code);
        $this->assertSame($this->user->id, (int) $test->created_by);
        $this->assertSame(QualityTest::RESULT_PENDING, $test->result);
    }

    public function test_an_operation_of_another_line_is_refused(): void
    {
        $other = Task::factory()->create([
            'order_lines_id' => $this->line('CO-0043')->id, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'methods_services_id' => MethodsServices::factory()->create()->id,
        ]);

        $this->expectException(QualityTestException::class);
        $this->test(['task_id' => $other->id]);
    }

    public function test_approval_needs_result_date_and_operator(): void
    {
        $test = $this->test();

        $this->assertSame(['result', 'performed_at', 'operator'], $this->service->missingForApproval($test));

        try {
            $this->service->approve($test, $this->user);
            $this->fail('Visa accepté sur un essai incomplet.');
        } catch (QualityTestException $e) {
            $this->assertSame(422, $e->status());
        }

        // Un intervenant extérieur suffit comme opérateur.
        $this->complete($test, ['operator_user_id' => null, 'operator_name' => 'CND Ouest']);
        $this->assertSame([], $this->service->missingForApproval($test->fresh()));
    }

    public function test_approval_locks_the_test_and_files_its_report_on_the_order_line(): void
    {
        $test = $this->complete($this->test());
        $this->user->givePermissionTo(QualityTests::PERMISSION_APPROVE);

        $this->post(route('quality.tests.approve', $test))->assertRedirect();

        $test->refresh();
        $this->assertNotNull($test->approved_at);
        $this->assertSame($this->user->id, (int) $test->approved_by);

        $file = File::findOrFail($test->report_file_id);
        $this->assertSame('PV-' . $test->code . '.pdf', $file->original_file_name);
        $this->assertTrue($test->orderLine->files()->whereKey($file->id)->wherePivot('role', FileRole::CONTROL)->exists());
        $this->assertTrue($test->files()->whereKey($file->id)->exists());

        try {
            $this->service->update($test, ['type' => 'hydrostatic', 'result' => QualityTest::RESULT_REJECTED]);
            $this->fail('Essai visé modifié.');
        } catch (QualityTestException $e) {
            $this->assertSame(409, $e->status());
        }
        $this->assertSame(QualityTest::RESULT_ACCEPTED, $test->fresh()->result);
    }

    public function test_a_rejected_test_opens_one_nc_only(): void
    {
        $test = $this->complete($this->test(['type' => 'rt']), [
            'type' => 'rt', 'weld_reference' => 'S12', 'result' => QualityTest::RESULT_REJECTED, 'findings' => 'Soufflure 3 mm',
        ]);

        $this->assertContains(__('quality_tests.warnings.rejected_without_nc'), $this->service->warnings($test));

        $nc = $this->service->declareNonConformity($test, $this->user);
        $again = $this->service->declareNonConformity($test->fresh(), $this->user);

        $this->assertSame($nc->id, $again->id);
        $this->assertSame('NC-ESS-' . $test->id, $nc->code);
        $this->assertSame($test->order_lines_id, (int) $nc->order_lines_id);
        $this->assertStringContainsString('S12', $nc->label);
        $this->assertStringContainsString('Soufflure 3 mm', $nc->failure_comment);
    }

    public function test_an_accepted_test_does_not_open_a_nc(): void
    {
        $this->expectException(QualityTestException::class);
        $this->service->declareNonConformity($this->complete($this->test()), $this->user);
    }

    public function test_an_overdue_device_is_flagged_but_does_not_block_the_approval(): void
    {
        $device = QualityControlDevice::create([
            'code' => 'MANO-1', 'label' => 'Manomètre 0-25 bar', 'calibration_due_at' => '2026-11-01',
            'service_id' => MethodsServices::factory()->create()->id, 'user_id' => $this->user->id, 'serial_number' => 'SN-1',
        ]);
        $test = $this->complete($this->test(), ['quality_control_device_id' => $device->id]);

        $this->assertSame('2026-11-01', $test->device_calibration_due_at->toDateString(), 'Échéance figée à la saisie.');
        $this->assertContains(__('quality_tests.warnings.device_overdue', ['date' => '01/11/2026']), $this->service->warnings($test));

        $this->service->approve($test, $this->user);
        $this->assertNotNull($test->fresh()->approved_at);
    }

    public function test_screens_are_readable_by_all_and_written_under_the_permissions(): void
    {
        $test = $this->test();

        $this->get(route('quality.tests'))->assertOk()->assertSee($test->code);
        $this->get(route('quality.tests.show', $test))->assertOk()->assertSee('CO-0042');

        $this->post(route('quality.tests.store'), ['order_lines_id' => $test->order_lines_id, 'type' => 'pt'])->assertForbidden();
        $this->post(route('quality.tests.update', $test), ['type' => 'pt', 'result' => 'accepted'])->assertForbidden();
        $this->post(route('quality.tests.approve', $test))->assertForbidden();
        $this->assertSame('hydrostatic', $test->fresh()->type);
    }

    public function test_a_holder_records_a_test_from_the_screen_with_the_type_standard(): void
    {
        $this->user->givePermissionTo(QualityTests::PERMISSION_EDIT);
        $line = $this->line('CO-0044');

        $this->post(route('quality.tests.store'), ['order_lines_id' => $line->id, 'type' => 'pt'])->assertRedirect();
        $test = QualityTest::where('order_lines_id', $line->id)->firstOrFail();
        $this->assertSame('EN ISO 3452-1', $test->standard);

        $this->post(route('quality.tests.update', $test), [
            'type' => 'pt', 'result' => 'accepted', 'weld_reference' => ' S3 ', 'technique' => 'Ressuage coloré, révélateur humide',
            'operator_name' => 'CND Ouest', 'performed_at' => '2026-11-28 10:00',
        ])->assertRedirect();
        $test->refresh();
        $this->assertSame('S3', $test->weld_reference);
        $this->assertContains(__('quality_tests.warnings.external_without_certification'), $this->service->warnings($test));

        // Le PV imprimable se rend sans erreur.
        $html = view('print/quality-test', ['test' => $test->load('orderLine.order'), 'factory' => Factory::first()])->render();
        $this->assertStringContainsString('Ressuage coloré', $html);
    }

    public function test_documents_are_written_under_the_edit_permission(): void
    {
        $this->assertSame(QualityTest::class, FileableRegistry::classFor('quality-test'));
        $this->assertSame(QualityTests::PERMISSION_EDIT, FileableRegistry::writePermissionFor('quality-test'));
        $this->assertFalse(FileableRegistry::isConfidential('quality-test'));
    }
}
