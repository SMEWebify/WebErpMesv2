<?php

namespace App\Http\Controllers\Quality;

use App\Http\Controllers\Controller;
use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Welding\WelderQualification;
use App\Models\Welding\WeldingProcedure;
use App\Services\Files\FileRole;
use App\Services\Welding\WelderQualifications;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Soudage : modes opératoires (DMOS / QMOS) et qualifications des soudeurs.
 * Lecture pour tous ; écriture sous `welding-manage` (middleware des routes).
 * Rien n'est jamais supprimé : un mode opératoire ou une qualification se
 * désactive.
 */
class WeldingController extends Controller
{
    public function __construct(private WelderQualifications $qualifications)
    {
    }

    // ------------------------------------------------------------------
    // Modes opératoires
    // ------------------------------------------------------------------

    public function procedures()
    {
        return view('quality/welding-procedures', [
            'procedures' => WeldingProcedure::withCount('tasks')->orderByDesc('active')->orderBy('code')->get(),
            'options'    => $this->options(),
            'canManage'  => $this->canManage(),
        ]);
    }

    public function storeProcedure(Request $request)
    {
        $procedure = WeldingProcedure::create($this->validateProcedure($request) + ['active' => true]);

        return redirect()->route('welding.procedures.show', $procedure)->with('success', __('welding.procedure_created'));
    }

    public function showProcedure(WeldingProcedure $procedure)
    {
        // Soudeurs dont une qualification active couvre ce mode opératoire.
        $welders = WelderQualification::with(['user:id,name,welder_stamp', 'latestConfirmation'])
            ->where('active', true)
            ->get()
            ->filter(fn (WelderQualification $q) => $q->user !== null && $this->qualifications->gaps($q, $procedure) === [])
            ->map(fn (WelderQualification $q) => ['qualification' => $q, 'state' => $this->qualifications->state($q)])
            ->sortBy(fn (array $row) => $row['qualification']->user->name)
            ->values();

        return view('quality/welding-procedure-show', [
            'procedure' => $procedure,
            'welders'   => $welders,
            'openTasks' => Task::with('OrderLines.order:id,code')
                ->where('welding_procedure_id', $procedure->id)
                ->whereNotNull('order_lines_id')
                ->latest('id')
                ->limit(20)
                ->get(),
            'options'   => $this->options(),
            'canManage' => $this->canManage(),
            'fileRoles' => FileRole::forWelding(),
        ]);
    }

    public function updateProcedure(Request $request, WeldingProcedure $procedure)
    {
        $procedure->update($this->validateProcedure($request, $procedure) + ['active' => $request->boolean('active')]);

        return redirect()->route('welding.procedures.show', $procedure)->with('success', __('welding.procedure_updated'));
    }

    // ------------------------------------------------------------------
    // Soudeurs et qualifications
    // ------------------------------------------------------------------

    public function welders()
    {
        $rows = WelderQualification::with(['user:id,name,welder_stamp', 'latestConfirmation'])
            ->orderByDesc('active')
            ->orderByDesc('qualified_at')
            ->get()
            ->filter(fn (WelderQualification $q) => $q->user !== null)
            ->map(fn (WelderQualification $q) => ['qualification' => $q, 'state' => $this->qualifications->state($q)])
            ->groupBy(fn (array $row) => $row['qualification']->user_id)
            ->sortBy(fn ($group) => $group->first()['qualification']->user->name);

        return view('quality/welders', [
            'groups'    => $rows,
            'users'     => User::orderBy('name')->get(['id', 'name']),
            'options'   => $this->options(),
            'canManage' => $this->canManage(),
        ]);
    }

    public function storeQualification(Request $request)
    {
        $qualification = WelderQualification::create($this->validateQualification($request, true) + ['active' => true]);

        return redirect()->route('welding.qualifications.show', $qualification)->with('success', __('welding.qualification_created'));
    }

    public function showQualification(WelderQualification $qualification)
    {
        $qualification->load(['user:id,name,welder_stamp', 'confirmations.confirmedBy:id,name', 'latestConfirmation']);

        $procedures = WeldingProcedure::active()->orderBy('code')->get()
            ->filter(fn (WeldingProcedure $p) => $this->qualifications->gaps($qualification, $p) === [])
            ->values();

        return view('quality/welder-qualification-show', [
            'qualification' => $qualification,
            'state'         => $this->qualifications->state($qualification),
            'procedures'    => $procedures,
            'options'       => $this->options(),
            'canManage'     => $this->canManage(),
            'fileRoles'     => FileRole::forWelding(),
        ]);
    }

    public function updateQualification(Request $request, WelderQualification $qualification)
    {
        $qualification->update($this->validateQualification($request, false) + ['active' => $request->boolean('active')]);

        return redirect()->route('welding.qualifications.show', $qualification)->with('success', __('welding.qualification_updated'));
    }

    public function confirm(Request $request, WelderQualification $qualification)
    {
        $validated = $request->validate([
            'confirmed_on' => 'required|date',
            'comment'      => 'nullable|string|max:255',
        ]);

        try {
            $this->qualifications->confirm($qualification, $request->user(), Carbon::parse($validated['confirmed_on']), $validated['comment'] ?? null);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('welding.qualifications.show', $qualification)->with('error', $e->getMessage());
        }

        return redirect()->route('welding.qualifications.show', $qualification)->with('success', __('welding.confirmed'));
    }

    public function updateStamp(Request $request, User $user)
    {
        $validated = $request->validate([
            'welder_stamp' => ['nullable', 'string', 'max:20', Rule::unique('users', 'welder_stamp')->ignore($user->id)],
        ]);

        // Hors $fillable : le poinçon ne s'écrit que d'ici.
        $user->forceFill(['welder_stamp' => filled($validated['welder_stamp'] ?? null) ? trim($validated['welder_stamp']) : null])->save();

        return redirect()->route('welding.welders')->with('success', __('welding.stamp_updated'));
    }

    // ------------------------------------------------------------------

    private function canManage(): bool
    {
        return (bool) auth()->user()?->can(WelderQualifications::PERMISSION);
    }

    /** @return array<string, array<int, string>> */
    private function options(): array
    {
        return [
            'processes'     => config('welding.processes', []),
            'joint_types'   => config('welding.joint_types', []),
            'product_forms' => config('welding.product_forms', []),
            'positions'     => config('welding.positions', []),
        ];
    }

    /** Règles communes au domaine de validité (DMOS et qualification). */
    private function rangeRules(bool $processRequired): array
    {
        return [
            'process'         => [$processRequired ? 'required' : 'nullable', 'string', 'max:20'],
            'joint_type'      => 'nullable|string|max:10',
            'material_group'  => 'nullable|string|max:40',
            'filler_material' => 'nullable|string|max:80',
            'thickness_min'   => 'nullable|numeric|min:0',
            'thickness_max'   => 'nullable|numeric|min:0|gte:thickness_min',
            'diameter_min'    => 'nullable|numeric|min:0',
            'positions'       => 'nullable|string|max:80',
        ];
    }

    private function validateProcedure(Request $request, ?WeldingProcedure $procedure = null): array
    {
        $rules = [
            'revision'       => 'nullable|string|max:10',
            'label'          => 'required|string|max:255',
            'standard'       => 'nullable|string|max:40',
            'wpqr_reference' => 'nullable|string|max:80',
            'comment'        => 'nullable|string',
        ] + $this->rangeRules(false);

        // Le code ne change pas après création : il est cité par les gammes et les pointages.
        if ($procedure === null) {
            $rules['code'] = 'required|string|max:40|unique:welding_procedures,code';
        }

        return $request->validate($rules);
    }

    private function validateQualification(Request $request, bool $creating): array
    {
        $rules = [
            'standard'           => 'required|string|max:40',
            'designation'        => 'nullable|string|max:255',
            'product_form'       => 'nullable|string|max:10',
            'certificate_number' => 'nullable|string|max:80',
            'examiner'           => 'nullable|string|max:120',
            'qualified_at'       => 'required|date',
            'expires_at'         => 'nullable|date|after_or_equal:qualified_at',
            'comment'            => 'nullable|string',
        ] + $this->rangeRules(true);

        // Le soudeur ne change pas : une qualification est délivrée à une personne.
        if ($creating) {
            $rules['user_id'] = 'required|exists:users,id';
        }

        return $request->validate($rules);
    }
}
