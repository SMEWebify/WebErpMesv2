<?php

namespace App\Http\Controllers\Quality;

use App\Http\Controllers\Controller;
use App\Models\Planning\Task;
use App\Models\Quality\QualityControlDevice;
use App\Models\Quality\QualityTest;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Services\Files\FileRole;
use App\Services\Quality\QualityTestException;
use App\Services\Quality\QualityTests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Écran Qualité → Essais et CND. Lecture pour tous ; saisie sous
 * `quality-tests-edit`, visa sous `quality-tests-approve` (middleware des
 * routes). Toute écriture passe par App\Services\Quality\QualityTests.
 */
class QualityTestsController extends Controller
{
    public function __construct(private QualityTests $tests)
    {
    }

    public function index(Request $request)
    {
        $type = in_array($request->query('type'), QualityTests::types(), true) ? $request->query('type') : null;
        $result = in_array($request->query('result'), QualityTest::RESULTS, true) ? $request->query('result') : null;
        $search = trim((string) $request->query('search', ''));

        $tests = QualityTest::with(['orderLine:id,orders_id,ordre,code,label', 'orderLine.order:id,code', 'approvedBy:id,name'])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($result, fn ($q) => $q->where('result', $result))
            ->when($request->query('state') === 'to_approve', fn ($q) => $q->whereNull('approved_at'))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search) . '%';
                $q->where(function ($q) use ($like) {
                    $q->whereRaw("code LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("weld_reference LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw("part_reference LIKE ? ESCAPE '!'", [$like])
                        ->orWhereHas('orderLine.order', fn ($o) => $o->whereRaw("code LIKE ? ESCAPE '!'", [$like]));
                });
            })
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('quality/quality-tests', [
            'tests'      => $tests,
            'filters'    => ['type' => $type, 'result' => $result, 'search' => $search, 'state' => $request->query('state')],
            'types'      => QualityTests::types(),
            'orderLines' => $this->canEdit() ? $this->openOrderLines((int) $request->query('order_line')) : collect(),
            'preselect'  => (int) $request->query('order_line') ?: null,
            'canEdit'    => $this->canEdit(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_lines_id' => 'required|exists:order_lines,id',
            'type'           => ['required', Rule::in(QualityTests::types())],
        ]);

        $line = OrderLines::findOrFail($validated['order_lines_id']);
        $defaults = ['type' => $validated['type'], 'standard' => config('quality_tests.types.' . $validated['type'] . '.standard')];

        try {
            $test = $this->tests->create($line, $defaults, $request->user());
        } catch (QualityTestException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('quality.tests.show', $test)->with('success', __('quality_tests.created'));
    }

    public function show(QualityTest $test)
    {
        $test->load(['orderLine.order', 'nonConformity:id,code', 'approvedBy:id,name', 'createdBy:id,name', 'reportFile']);

        return view('quality/quality-test-show', [
            'test'      => $test,
            'tasks'     => Task::where('order_lines_id', $test->order_lines_id)->orderBy('ordre')->get(['id', 'ordre', 'label']),
            'users'     => User::orderBy('name')->get(['id', 'name', 'welder_stamp']),
            'devices'   => QualityControlDevice::orderBy('code')->get(['id', 'code', 'label', 'calibration_due_at']),
            'types'     => QualityTests::types(),
            'warnings'  => $this->tests->warnings($test),
            'missing'   => $this->tests->missingForApproval($test),
            'canEdit'   => $this->canEdit() && ! $test->isApproved(),
            'canApprove'=> (bool) auth()->user()?->can(QualityTests::PERMISSION_APPROVE) && ! $test->isApproved(),
            'canNc'     => $this->canEdit(),
            'fileRoles' => [FileRole::CONTROL, FileRole::PHOTO, FileRole::CERTIFICATE, FileRole::OTHER],
        ]);
    }

    public function update(Request $request, QualityTest $test)
    {
        $validated = $request->validate([
            'type'                      => ['required', Rule::in(QualityTests::types())],
            'task_id'                   => 'nullable|exists:tasks,id',
            'part_reference'            => 'nullable|string|max:80',
            'weld_reference'            => 'nullable|string|max:80',
            'welder_user_id'            => 'nullable|exists:users,id',
            'standard'                  => 'nullable|string|max:120',
            'acceptance_criteria'       => 'nullable|string',
            'extent'                    => 'nullable|string|max:80',
            'design_pressure'           => 'nullable|numeric|min:0',
            'test_pressure'             => 'nullable|numeric|min:0',
            'pressure_unit'             => ['nullable', Rule::in(config('quality_tests.pressure_units', []))],
            'hold_minutes'              => 'nullable|integer|min:0|max:100000',
            'test_medium'               => 'nullable|string|max:60',
            'temperature'               => 'nullable|numeric',
            'technique'                 => 'nullable|string|max:120',
            'operator_user_id'          => 'nullable|exists:users,id',
            'operator_name'             => 'nullable|string|max:120',
            'operator_certification'    => 'nullable|string|max:120',
            'quality_control_device_id' => 'nullable|exists:quality_control_devices,id',
            'witness'                   => 'nullable|string|max:160',
            'performed_at'              => 'nullable|date',
            'result'                    => ['required', Rule::in(QualityTest::RESULTS)],
            'findings'                  => 'nullable|string',
            'comment'                   => 'nullable|string',
        ]);

        try {
            $this->tests->update($test, $validated);
        } catch (QualityTestException $e) {
            return redirect()->route('quality.tests.show', $test)->with('error', $e->getMessage());
        }

        return redirect()->route('quality.tests.show', $test)->with('success', __('quality_tests.updated'));
    }

    public function approve(Request $request, QualityTest $test)
    {
        try {
            $this->tests->approve($test, $request->user());
        } catch (QualityTestException $e) {
            return redirect()->route('quality.tests.show', $test)->with('error', $e->getMessage());
        }

        return redirect()->route('quality.tests.show', $test)->with('success', __('quality_tests.approved'));
    }

    public function nonConformity(Request $request, QualityTest $test)
    {
        try {
            $nc = $this->tests->declareNonConformity($test, $request->user());
        } catch (QualityTestException $e) {
            return redirect()->route('quality.tests.show', $test)->with('error', $e->getMessage());
        }

        return redirect()->route('quality.tests.show', $test)->with('success', __('quality_tests.nc_created', ['code' => $nc->code]));
    }

    // ------------------------------------------------------------------

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->can(QualityTests::PERMISSION_EDIT);
    }

    /**
     * Lignes article des commandes en cours (statut 1 à 3), plus la ligne
     * demandée par l'URL quel que soit son statut.
     */
    private function openOrderLines(int $preselect)
    {
        return OrderLines::query()
            ->with('order:id,code')
            ->articles()
            ->where(function ($q) use ($preselect) {
                $q->whereHas('order', fn ($o) => $o->whereIn('statu', [1, 2, 3]))
                    ->when($preselect > 0, fn ($q) => $q->orWhere('id', $preselect));
            })
            ->orderByDesc('orders_id')
            ->orderBy('ordre')
            ->limit(500)
            ->get(['id', 'orders_id', 'ordre', 'code', 'label']);
    }
}
