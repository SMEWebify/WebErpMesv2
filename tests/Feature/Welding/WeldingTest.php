<?php

namespace Tests\Feature\Welding;

use App\Models\Accounting\AccountingVat;
use App\Models\Admin\Factory;
use App\Models\Companies\Companies;
use App\Models\Methods\MethodsFamilies;
use App\Models\Methods\MethodsServices;
use App\Models\Methods\MethodsUnits;
use App\Models\Planning\Status;
use App\Models\Planning\Task;
use App\Models\Planning\TaskActivities;
use App\Models\Products\Products;
use App\Models\User;
use App\Models\Welding\WelderQualification;
use App\Models\Welding\WeldingProcedure;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Services\Documents\ProductionSheetBuilder;
use App\Services\Files\FileableRegistry;
use App\Services\TaskService;
use App\Services\Welding\WelderQualifications;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Soudage : état des qualifications (fin de validité, confirmation tous les
 * 6 mois), couverture d'un DMOS, mode opératoire sur la gamme, figé au
 * pointage, imprimé sur la fiche suiveuse ; avertissement seul à l'écran
 * tâche, jamais de blocage.
 */
class WeldingTest extends TestCase
{
    use \Tests\Support\GrantsModulePermissions;

    private User $user;
    private WelderQualifications $service;
    private MethodsServices $welding;
    private array $statuses = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckUserRole::class,
            \App\Http\Middleware\CheckFactory::class,
            \App\Http\Middleware\CheckTaskStatus::class,
        ]);

        Carbon::setTestNow('2026-11-28 10:00:00');

        $this->user = User::factory()->create(['name' => 'Jean Soudeur']);
        $this->actingAs($this->user);
        Permission::firstOrCreate(['name' => WelderQualifications::PERMISSION, 'guard_name' => 'web']);

        app()->forgetInstance('Factory');
        app()->instance('Factory', Factory::create([
            'name' => 'Chaudronnerie', 'address' => '1 rue', 'zipcode' => '35000', 'city' => 'Rennes',
            'phone_number' => '0', 'mail' => 'a@b.test', 'curency' => 'EUR', 'pdf_header_font_color' => '#dddddd',
        ]));
        AccountingVat::factory()->create(['rate' => 20, 'default' => 1]);
        MethodsUnits::factory()->create(['code' => 'U', 'label' => 'Unité', 'default' => 1]);
        MethodsFamilies::factory()->create();
        foreach (['Open', 'Started', 'In progress', 'Finished'] as $order => $title) {
            $this->statuses[$title] = Status::create(['title' => $title, 'order' => $order])->id;
        }

        $this->welding = MethodsServices::factory()->create([
            'code' => 'SOUD', 'label' => 'Soudage', 'type' => MethodsServices::TYPE_PRODUCTIVE,
        ]);
        $this->service = app(WelderQualifications::class);
        app()->setLocale('fr');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Fabriques
    // ------------------------------------------------------------------

    private function procedure(array $attributes = []): WeldingProcedure
    {
        return WeldingProcedure::create($attributes + [
            'code' => 'DMOS-135-01', 'revision' => 'B', 'label' => 'Soudure MAG acier', 'wpqr_reference' => 'QMOS-12',
            'process' => '135', 'joint_type' => 'FW', 'material_group' => 'FM1',
            'thickness_min' => 3, 'thickness_max' => 10, 'positions' => 'PA PB', 'active' => true,
        ]);
    }

    private function qualification(array $attributes = []): WelderQualification
    {
        return WelderQualification::create($attributes + [
            'user_id' => $this->user->id, 'standard' => 'ISO 9606-1', 'process' => '135', 'product_form' => 'P',
            'joint_type' => 'BW', 'material_group' => 'FM1', 'thickness_min' => 3, 'thickness_max' => 20,
            'positions' => 'PA PB PF', 'qualified_at' => '2026-09-01', 'active' => true,
        ]);
    }

    private function task(array $attributes = []): Task
    {
        $order = Orders::factory()->create(['companies_id' => Companies::factory()->create(['statu_customer' => 2])->id, 'type' => 1, 'statu' => 1]);
        $line = OrderLines::factory()->create([
            'orders_id' => $order->id, 'product_id' => Products::factory()->create()->id, 'qty' => 2,
            'delivered_qty' => 0, 'invoiced_qty' => 0, 'delivery_status' => 1, 'invoice_status' => 1,
            'line_type' => 'article', 'ind' => 'A',
        ]);

        return Task::factory()->create($attributes + [
            'order_lines_id' => $line->id, 'quote_lines_id' => null, 'products_id' => null, 'sub_assembly_id' => null,
            'methods_services_id' => $this->welding->id, 'type' => 1, 'ordre' => 10,
            'label' => 'Soudage', 'status_id' => $this->statuses['Open'],
        ]);
    }

    // ------------------------------------------------------------------
    // État d'une qualification
    // ------------------------------------------------------------------

    public function test_a_recent_qualification_is_valid_then_needs_its_six_monthly_confirmation(): void
    {
        $qualification = $this->qualification(['qualified_at' => '2026-09-01']);

        $this->assertSame(WelderQualifications::STATE_VALID, $this->service->state($qualification)['state']);
        $this->assertSame('2027-03-01', $this->service->state($qualification)['next_confirmation']->toDateString());

        // 30 jours avant l'échéance : à confirmer, toujours utilisable.
        $due = $this->service->state($qualification, Carbon::parse('2027-02-10'))['state'];
        $this->assertSame(WelderQualifications::STATE_CONFIRMATION_DUE, $due);
        $this->assertTrue($this->service->isUsable($due));

        // Échéance dépassée : plus utilisable.
        $overdue = $this->service->state($qualification, Carbon::parse('2027-03-02'))['state'];
        $this->assertSame(WelderQualifications::STATE_CONFIRMATION_OVERDUE, $overdue);
        $this->assertFalse($this->service->isUsable($overdue));
    }

    public function test_a_confirmation_restarts_the_six_month_period(): void
    {
        $qualification = $this->qualification(['qualified_at' => '2026-03-01']);
        $this->assertSame(WelderQualifications::STATE_CONFIRMATION_OVERDUE, $this->service->state($qualification)['state']);

        $this->service->confirm($qualification, $this->user, Carbon::parse('2026-11-20'), 'Soudé sur OF 123');

        $state = $this->service->state($qualification->fresh());
        $this->assertSame(WelderQualifications::STATE_VALID, $state['state']);
        $this->assertSame('2027-05-20', $state['next_confirmation']->toDateString());
        $this->assertSame($this->user->id, (int) $qualification->confirmations()->first()->confirmed_by);
    }

    public function test_end_of_validity_and_withdrawal_take_precedence(): void
    {
        $this->assertSame(WelderQualifications::STATE_EXPIRED,
            $this->service->state($this->qualification(['expires_at' => '2026-11-27']))['state']);
        $this->assertSame(WelderQualifications::STATE_EXPIRING,
            $this->service->state($this->qualification(['expires_at' => '2026-12-10']))['state']);
        $this->assertSame(WelderQualifications::STATE_WITHDRAWN,
            $this->service->state($this->qualification(['active' => false]))['state']);
    }

    public function test_a_confirmation_cannot_be_in_the_future_nor_before_the_qualification(): void
    {
        $qualification = $this->qualification();

        foreach (['2026-11-29', '2026-08-31'] as $date) {
            try {
                $this->service->confirm($qualification, $this->user, Carbon::parse($date));
                $this->fail('Confirmation acceptée le ' . $date);
            } catch (InvalidArgumentException) {
            }
        }
        $this->assertSame(0, $qualification->confirmations()->count());
    }

    // ------------------------------------------------------------------
    // Couverture d'un mode opératoire
    // ------------------------------------------------------------------

    public function test_a_qualification_covers_a_procedure_within_its_range(): void
    {
        // BW couvre FW ; épaisseurs 3-10 dans 3-20 ; PA PB dans PA PB PF.
        $this->assertSame([], $this->service->gaps($this->qualification(), $this->procedure()));
    }

    public function test_gaps_are_listed_field_by_field(): void
    {
        $qualification = $this->qualification(['joint_type' => 'FW', 'thickness_max' => 8, 'positions' => 'PA']);
        $procedure = $this->procedure(['process' => '141', 'joint_type' => 'BW']);

        $this->assertSame(['process', 'joint_type', 'thickness', 'positions'], $this->service->gaps($qualification, $procedure));
    }

    public function test_an_empty_field_is_not_compared(): void
    {
        $qualification = $this->qualification(['material_group' => null, 'thickness_min' => null, 'thickness_max' => null, 'positions' => null]);

        $this->assertSame([], $this->service->gaps($qualification, $this->procedure(['material_group' => 'FM5'])));
    }

    // ------------------------------------------------------------------
    // Gamme, pointage, écran tâche
    // ------------------------------------------------------------------

    public function test_the_routing_api_sets_the_procedure_and_leaves_it_when_absent(): void
    {
        $procedure = $this->procedure();
        $task = $this->task();
        $url = route('task.manage.json.task.update', ['id_type' => 'order_lines_id', 'id_page' => $task->OrderLines->orders_id, 'id' => $task->id]);
        $payload = [
            'label' => 'Soudage', 'ordre' => 10, 'methods_services_id' => $this->welding->id, 'type' => 1,
            'unit_cost' => 10, 'unit_price' => 12,
        ];

        $this->putJson($url, $payload + ['welding_procedure_id' => $procedure->id])
            ->assertOk()
            ->assertJsonPath('task.welding_procedure_id', $procedure->id);

        $this->putJson($url, $payload)->assertOk();
        $this->assertSame($procedure->id, (int) $task->fresh()->welding_procedure_id, 'Champ absent = inchangé.');

        $this->putJson($url, $payload + ['welding_procedure_id' => null])->assertOk();
        $this->assertNull($task->fresh()->welding_procedure_id);
    }

    public function test_a_copied_operation_keeps_its_procedure(): void
    {
        $task = $this->task(['welding_procedure_id' => $this->procedure()->id]);

        $copy = $task->replicate();
        $copy->save();

        $this->assertSame($task->welding_procedure_id, $copy->welding_procedure_id);
    }

    public function test_the_procedure_is_recorded_with_the_welder_on_each_activity(): void
    {
        $procedure = $this->procedure();
        $task = $this->task(['welding_procedure_id' => $procedure->id]);

        app(TaskService::class)->recordTaskActivity($task->id, TaskActivities::TYPE_START);
        $task->update(['welding_procedure_id' => null]);
        app(TaskService::class)->recordTaskActivity($task->id, TaskActivities::TYPE_END);

        $activities = TaskActivities::where('task_id', $task->id)->orderBy('id')->get();
        $this->assertSame($procedure->id, (int) $activities[0]->welding_procedure_id);
        $this->assertSame($this->user->id, (int) $activities[0]->user_id);
        $this->assertNull($activities[1]->welding_procedure_id, 'Changer la gamme ne réécrit pas les pointages passés.');
    }

    public function test_the_task_screen_warns_an_unqualified_welder_but_never_blocks_the_start(): void
    {
        $task = $this->task(['welding_procedure_id' => $this->procedure()->id]);

        $this->getJson(route('production.task.statu.api.show', $task->id))
            ->assertOk()
            ->assertJsonPath('welding.procedure.reference', 'DMOS-135-01 ind. B')
            ->assertJsonPath('welding.warning', 'Aucune qualification de Jean Soudeur ne couvre le mode opératoire DMOS-135-01 ind. B.');

        $this->postJson(route('production.task.statu.api.start', $task->id))->assertOk();
        $this->assertSame(1, TaskActivities::where('task_id', $task->id)->where('type', TaskActivities::TYPE_START)->count());
    }

    public function test_a_covering_qualification_in_a_lapsed_state_is_named_in_the_warning(): void
    {
        $task = $this->task(['welding_procedure_id' => $this->procedure()->id]);
        $this->qualification(['qualified_at' => '2026-01-10']);

        $this->getJson(route('production.task.statu.api.show', $task->id))
            ->assertJsonPath('welding.warning', 'La qualification de Jean Soudeur qui couvre le mode opératoire DMOS-135-01 ind. B est : Confirmation en retard.');
    }

    public function test_a_qualified_welder_gets_no_warning_and_a_task_without_procedure_no_block(): void
    {
        $task = $this->task(['welding_procedure_id' => $this->procedure()->id]);
        $this->qualification();

        $this->getJson(route('production.task.statu.api.show', $task->id))->assertJsonPath('welding.warning', null);
        $this->getJson(route('production.task.statu.api.show', $this->task()->id))->assertJsonPath('welding', null);
    }

    public function test_the_production_sheet_prints_the_procedure_only_when_set(): void
    {
        $task = $this->task(['welding_procedure_id' => $this->procedure()->id, 'label' => 'Soudage platine']);
        $order = $task->OrderLines->order;

        $data = app(ProductionSheetBuilder::class)->build($order->fresh());
        $this->assertSame('DMOS-135-01 ind. B Soudure MAG acier', $data['sheets'][0]['operations'][0]['welding']);

        $html = view('print/production-sheet', $data)->render();
        $this->assertSame(1, substr_count($html, 'class="op-welding"'));
        $this->assertStringContainsString('DMOS-135-01 ind. B Soudure MAG acier', $html);

        $task->update(['welding_procedure_id' => null]);
        $html = view('print/production-sheet', app(ProductionSheetBuilder::class)->build($order->fresh()))->render();
        $this->assertStringNotContainsString('op-welding', $html);
    }

    // ------------------------------------------------------------------
    // Écrans et droits
    // ------------------------------------------------------------------

    public function test_screens_are_readable_without_the_permission_but_not_writable(): void
    {
        $procedure = $this->procedure();
        $qualification = $this->qualification();

        $this->get(route('welding.procedures'))->assertOk()->assertSee('DMOS-135-01');
        $this->get(route('welding.procedures.show', $procedure))->assertOk()->assertSee('Jean Soudeur');
        $this->get(route('welding.welders'))->assertOk()->assertSee('Jean Soudeur');
        $this->get(route('welding.qualifications.show', $qualification))->assertOk()->assertSee('DMOS-135-01');

        $this->post(route('welding.procedures.store'), ['code' => 'X', 'label' => 'X'])->assertForbidden();
        $this->post(route('welding.qualifications.confirm', $qualification), ['confirmed_on' => '2026-11-28'])->assertForbidden();
        $this->post(route('welding.welders.stamp', $this->user->id), ['welder_stamp' => 'JS'])->assertForbidden();
        $this->assertSame(0, $qualification->confirmations()->count());
    }

    public function test_a_holder_creates_a_procedure_a_qualification_and_a_stamp(): void
    {
        $this->user->givePermissionTo(WelderQualifications::PERMISSION);

        $this->post(route('welding.procedures.store'), ['code' => 'DMOS-141-02', 'label' => 'TIG inox', 'process' => '141'])
            ->assertRedirect();
        $procedure = WeldingProcedure::where('code', 'DMOS-141-02')->firstOrFail();
        $this->assertTrue($procedure->active);

        // Le code ne change pas à la modification ; la désactivation passe par la case.
        $this->post(route('welding.procedures.update', $procedure), ['code' => 'AUTRE', 'label' => 'TIG inox 304', 'active' => '0'])
            ->assertRedirect();
        $procedure->refresh();
        $this->assertSame('DMOS-141-02', $procedure->code);
        $this->assertFalse($procedure->active);

        $this->post(route('welding.qualifications.store'), [
            'user_id' => $this->user->id, 'standard' => 'ISO 9606-1', 'process' => '141', 'qualified_at' => '2026-10-01',
        ])->assertRedirect();
        $qualification = WelderQualification::where('process', '141')->firstOrFail();

        $this->post(route('welding.qualifications.confirm', $qualification), ['confirmed_on' => '2026-11-28'])->assertRedirect();
        $this->assertSame(1, $qualification->confirmations()->count());

        $this->post(route('welding.welders.stamp', $this->user->id), ['welder_stamp' => ' JS1 '])->assertRedirect();
        $this->assertSame('JS1', $this->user->fresh()->welder_stamp);

        $other = User::factory()->create();
        $this->post(route('welding.welders.stamp', $other->id), ['welder_stamp' => 'JS1'])->assertSessionHasErrors('welder_stamp');
    }

    public function test_documents_are_readable_by_all_and_written_under_the_permission(): void
    {
        foreach (['welding-procedure', 'welder-qualification'] as $alias) {
            $this->assertNotNull(FileableRegistry::classFor($alias));
            $this->assertNull(FileableRegistry::permissionFor($alias));
            $this->assertSame(WelderQualifications::PERMISSION, FileableRegistry::writePermissionFor($alias));
            $this->assertFalse(FileableRegistry::isConfidential($alias));
        }
    }
}
