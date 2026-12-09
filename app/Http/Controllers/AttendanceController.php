<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\User;
use App\Services\Production\ScanStation;
use Illuminate\Http\Request;
use App\Services\SelectDataService;

class AttendanceController extends Controller
{
    protected $SelectDataService;

    public function __construct(SelectDataService $SelectDataService)
    {
        $this->SelectDataService = $SelectDataService;
    }

    /**
     * Badgeuse d'entrée : le poste partagé (compte workshop-kiosk) ou les RH
     * pointent pour n'importe quel salarié ; tout autre compte pour lui-même.
     */
    public static function punchesForEveryone(?User $user): bool
    {
        return $user !== null
            && (ScanStation::isKiosk($user) || $user->can('human-resources-menu'));
    }

    /**
     * Display the attendance form.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $userSelect = self::punchesForEveryone($user)
            ? $this->SelectDataService->getUsers()
            : collect([$user->only(['id', 'name'])])->map(fn ($u) => (object) $u);

        return view('attendance.index', [
            'userSelect' => $userSelect,
        ]);
    }

    /**
     * Store a new attendance entry.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'direction' => ['required', 'in:in,out'],
        ]);

        abort_unless(
            self::punchesForEveryone($request->user()) || (int) $validated['user_id'] === (int) $request->user()->id,
            403
        );

        Attendance::create([
            'user_id' => $validated['user_id'],
            'punched_at' => now(),
            'direction' => $validated['direction'],
            'source' => 'public',
        ]);

        return redirect()
            ->route('attendance.index')
            ->with('status', __('general_content.attendance_success_trans_key'));
    }
}
