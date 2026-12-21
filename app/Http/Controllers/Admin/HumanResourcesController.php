<?php

namespace App\Http\Controllers\Admin;

use App\Models\File;
use App\Models\User;
use App\Models\UserExpense;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use App\Services\HumanResources\ExpenseReceiptReader;
use Illuminate\Http\Request;
use App\Models\Workflow\Orders;
use App\Models\UserExpenseReport;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use App\Models\UserExpenseCategory;
use App\Services\SelectDataService;
use App\Services\Files\FileConfidentiality;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\Admin\UserEmploymentContracts;
use App\Models\HumanResources\LeaveType;
use App\Services\HumanResources\AttendanceAggregator;
use App\Services\HumanResources\LeaveBalanceService;
use App\Http\Requests\Admin\StoreUserExpenseRequest;
use App\Http\Requests\Admin\UpdateUserExpenseRequest;
use App\Http\Requests\Admin\StoreUserExpenseReportRequest;
use App\Http\Requests\Admin\UpdateUserExpenseReportRequest;
use App\Http\Requests\Admin\StoreUserExpenseCategorieRequest;
use App\Http\Requests\Admin\UpdateUserExpenseCategorieRequest;
use App\Http\Requests\Admin\StoreUserEmploymentContractRequest;
use App\Http\Requests\Admin\UpdateUserEmploymentContractRequest;

class HumanResourcesController extends Controller
{
    protected $SelectDataService;

    public function __construct(SelectDataService $SelectDataService)
    {
        $this->SelectDataService = $SelectDataService;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function index()
    {
        $ExpenseReports = UserExpenseReport::where('status', 3)
                                            ->orWhere('status', 5)
                                            ->get();
        $UserExpenseCategories = UserExpenseCategory::All();
        $LeaveTypes = LeaveType::orderBy('ordre')->orderBy('label')->get();

        return view('admin/human-resources-index', [
            'UserExpenseCategories' =>  $UserExpenseCategories,
            'ExpenseReports' =>  $ExpenseReports,
            'LeaveTypes' =>  $LeaveTypes,
        ]);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Contracts\View\View
     */
    public function indexUsers()
    {
        $Users = User::orderBy('id')->paginate(20);

        return view('admin/human-resources-users-index', [
            'Users' => $Users,
        ]);
    }

    /**
     * Display the specified user.
     *
     * @param int $id
     * @return \Illuminate\Contracts\View\View
     */
    public function ShowUser($id)
    {
        $User = User::findOrFail($id);
        $userSelect = $this->SelectDataService->getUsers();
        $SectionsSelect  = $this->SelectDataService->getSection();
        $UserEmploymentContracts = UserEmploymentContracts::where('user_id', $id)->get();
        $UserExpenseReports = UserExpenseReport::where('user_id', $id)->get();
        $Roles = Role::all();
        $LeaveSummary = app(LeaveBalanceService::class)->summaryFor($User);
        $LeaveTypes = LeaveType::active()->orderBy('ordre')->orderBy('label')->get();

        return view('admin/users-show', [
            'User' => $User,
            'Roles' => $Roles,
            'userSelect' => $userSelect,
            'SectionsSelect' =>  $SectionsSelect,
            'UserEmploymentContracts' =>  $UserEmploymentContracts,
            'UserExpenseReports' =>  $UserExpenseReports,
            'LeaveSummary' =>  $LeaveSummary,
            'LeaveTypes' =>  $LeaveTypes,
        ]);
    }

    /**
     * Update the specified user.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function UpdateUser(Request $request, int $id)
    {
        $UserUpdate = User::findOrFail($id);

        // Badge de l'écran de scan (N2P-B:{code}) : absent de la requête = inchangé
        // (ancien formulaire), vide = plus de badge. « * » et « | » séparent les
        // champs des codes de scan, majuscules pour qu'une douchette en majuscules
        // bloquées lise le même badge.
        if ($request->has('badge_code')) {
            $request->merge(['badge_code' => filled($request->badge_code)
                ? \App\Services\Production\ScanCode::normalizeBadge($request->badge_code)
                : null]);
            $request->validate([
                'badge_code' => ['nullable', 'string', 'max:64', 'not_regex:/[*|\s]/', Rule::unique('users', 'badge_code')->ignore($UserUpdate->id)],
            ]);
            $UserUpdate->badge_code = $request->badge_code;
        }

        $UserUpdate->job_title = $request->job_title;
        $UserUpdate->payroll_number = $request->payroll_number;
        $UserUpdate->pay_grade = $request->pay_grade;
        $UserUpdate->work_station_id = $request->work_station_id; 
        $UserUpdate->joined_date = $request->joined_date;
        $UserUpdate->confirmation_date = $request->confirmation_date;
        $UserUpdate->termination_date = $request->termination_date;
        $UserUpdate->employment_status = $request->employment_status; 
        $UserUpdate->supervisor_id = $request->supervisor_id; 
        $UserUpdate->section_id = $request->section_id;
        $UserUpdate->statu = $request->statu;

        $UserUpdate->save();

        // Roles used to be replaced from the submitted value for any caller,
        // so any account could grant itself Admin. Changing a role now takes
        // the administration permission (the one that already manages roles),
        // never applies to one's own account, and only to an existing role.
        if ($request->filled('role')
            && $request->user()->can('your-company-menu')
            && $request->user()->id !== $UserUpdate->id
            && Role::where('name', $request->role)->exists()) {
            $UserUpdate->syncRoles([$request->role]);
        }

        return redirect()->route('human.resources.show.user', ['id' => $id])->with('success', __('general_content.user_info_updated_success_trans_key'));
    }

    /**
     * Badge opérateur imprimable (écran de scan) : QR et Code128 « N2P-B:{code} ».
     */
    public function printUserBadge(int $id)
    {
        $user = User::findOrFail($id);
        abort_if(blank($user->badge_code), 404);

        $code = \App\Services\Production\ScanCode::forBadge($user->badge_code);

        return view('print/user-badge', [
            'user' => $user,
            'code' => $code,
            'qrSvg' => \DNS2D::getBarcodeSVG($code, 'QRCODE', 6, 6),
            'barcodeSvg' => \DNS1D::getBarcodeSVG($code, 'C128', 2, 60, 'black', false),
        ]);
    }

    /**
     * Lock a user until a specified date.
     *
     * @param \Illuminate\Http\Request $request
     * @param int $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function LockUser(Request $request, int $id)
    {
        $UserUpdate = User::findOrFail($id);
        $UserUpdate->banned_until = $request->banned_until;
        $UserUpdate->save();
        return redirect()->route('human.resources.show.user', ['id' => $id])->with('success', __('general_content.user_locked_success_trans_key'));
    }

    /**
     * Store a new user employment contract.
     *
      * @param \App\Http\Requests\Admin\StoreUserEmploymentContractRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function storeUserEmploymentContract(StoreUserEmploymentContractRequest $request)
    {
        $sectionId = $request->methods_section_id;
        if (!$sectionId) {
            $sectionId = \App\Models\Methods\MethodsSection::query()->inRandomOrder()->value('id')
                ?? \App\Models\Methods\MethodsSection::factory()->create()->id;
        }

        // Create a new user employment contract
        $UserEmploymentContract = UserEmploymentContracts::create([
                                                                    'user_id'=>$request->user_id, 
                                                                    'statu'=>$request->statu,  
                                                                    'methods_section_id'=>$sectionId, 
                                                                    'signature_date'=>$request->signature_date,  
                                                                    'type_of_contract'=>$request->type_of_contract,  
                                                                    'start_date'=>$request->start_date,  
                                                                    'duration_trial_period'=>$request->duration_trial_period ?? 0,  
                                                                    'end_date'=>$request->end_date,  
                                                                    'weekly_duration'=>$request->weekly_duration ?? 0,  
                                                                    'position'=>$request->position,  
                                                                    'coefficient'=>$request->coefficient,  
                                                                    'hourly_gross_salary'=>$request->hourly_gross_salary,  
                                                                    'minimum_monthly_salary'=>$request->minimum_monthly_salary ?? 0,  
                                                                    'annual_gross_salary'=>$request->annual_gross_salary ?? 0,  
                                                                    'end_of_contract_reason'=>$request->end_of_contract_reason,
                                                                ]);

        return redirect()->route('human.resources.show.user', ['id' => $UserEmploymentContract->user_id])->with('success', __('general_content.contract_added_success_trans_key'));
    }

    /**
     * Update the user employment contract.
     *
     * @param \App\Http\Requests\Admin\UpdateUserEmploymentContractRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateUserEmploymentContract(UpdateUserEmploymentContractRequest $request)
    {
        // Find the contract by ID and update it
        $userEmploymentContract = UserEmploymentContracts::findOrFail($request->id);
        $userEmploymentContract->update($request->only([
            'statu',
            'methods_section_id',
            'signature_date',
            'type_of_contract',
            'start_date',
            'duration_trial_period',
            'end_date',
            'weekly_duration',
            'position',
            'coefficient',
            'hourly_gross_salary',
            'minimum_monthly_salary',
            'annual_gross_salary',
            'end_of_contract_reason'
        ]));
        return redirect()->route('human.resources.show.user', ['id' => $userEmploymentContract->user_id])->with('success', 'Successfully update contract');
    }
    
    /**
     * Store a new user expense category.
     *
     * @param \App\Http\Requests\Admin\StoreUserExpenseCategorieRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function storeUserExpenseCategorie(StoreUserExpenseCategorieRequest $request)
    {
        // Create Line
        $UserExpenseCategory = UserExpenseCategory::create([
                                                            'label'=>$request->label,  
                                                            'description'=>$request->description, 
                                                        ]);

        return redirect()->route('human.resources')->with('success', 'Successfully add category');
    }

    /**
     * Update the user expense category.
     *
     * @param \App\Http\Requests\Admin\UpdateUserExpenseCategorieRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateUserExpenseCategorie(UpdateUserExpenseCategorieRequest $request)
    {
        // Find the category by ID and update it
        $userExpenseCategory = UserExpenseCategory::findOrFail($request->id);
        $userExpenseCategory->update($request->only(['label', 'description']));

        return redirect()->route('human.resources')->with('success', 'Successfully update category');
    }

    /**
     * Store a new user expense report.
     *
     * @param \App\Http\Requests\Admin\StoreUserExpenseReportRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function storeUserExpenseReport(StoreUserExpenseReportRequest $request)
    {
        // Create Line
        $UserExpenseReport = UserExpenseReport::create([
                                                            'user_id'=> Auth::id(),
                                                            'date'=>$request->date, 
                                                            'label'=>$request->label,  
                                                        ]);

        return redirect()->route('user.profile', ['id' => Auth::id()])->with('success', 'Successfully add expense report');
    }

    /**
     * Update the user's expense report.
     *
     * @param \App\Http\Requests\Admin\UpdateUserExpenseReportRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateUserExpenseReport(UpdateUserExpenseReportRequest $request)
    {
        // updpate Line
        $userExpenseReport = UserExpenseReport::findOrFail($request->id);
        $this->authorizeExpenseReport($userExpenseReport);

        // The employee edits a report in progress, to submit or returned (1, 2, 4) and
        // may only move it to 1-3: returning (4) or approving (5) stays an HR decision
        // (valideExpenseUser), otherwise anyone could approve their own report.
        if (! FileConfidentiality::isHr(Auth::user())) {
            abort_unless(in_array((int) $userExpenseReport->status, [1, 2, 4], true), 403);
            abort_if($request->filled('status') && ! in_array((int) $request->input('status'), [1, 2, 3], true), 403);
        }

        $userExpenseReport->update($request->only([
            'label',
            'status',
            'date'
        ]));

        return redirect()->route('user.profile', ['id' =>Auth::id()])->with('success', 'Successfully update  expense report');
    }

    /**
     * Display the specified user expense report.
     *
     * @param int $id
     * @return \Illuminate\Contracts\View\View
     */
    public function ShowExpenseUser($id)
    {
        $UserExpenseReports = UserExpenseReport::findOrFail($id);
        $this->authorizeExpenseReport($UserExpenseReports);
        $UserExpenseCategoriesSelect = UserExpenseCategory::All();
        $userSelect = $this->SelectDataService->getUsers();
        $OrderLineList = Orders::orderby('created_at', 'desc')->get();
        return view('admin/expenses', [
            'userSelect' =>  $userSelect,
            'UserExpenseCategoriesSelect' =>  $UserExpenseCategoriesSelect,
            'UserExpenseReports' =>  $UserExpenseReports,
            'OrderLineList' =>  $OrderLineList,
        ]);
    }

    /**
     * Store a new user expense.
     *
     * @param \App\Http\Requests\Admin\StoreUserExpenseRequest $request
     * @param int $report_id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function storeExpenseUser(StoreUserExpenseRequest $request, int $report_id)
    {
        $report = UserExpenseReport::findOrFail($report_id);
        $this->authorizeExpenseReport($report);

        // Only a receipt of this very report can be linked to the line.
        $fileId = $request->filled('file_id') && $report->files()->whereKey($request->integer('file_id'))->exists()
            ? $request->integer('file_id')
            : null;

        // Create Line
        $UserExpense = UserExpense::create([
                                                'report_id'=>$report_id, 
                                                'user_id'=> Auth::id(),
                                                'category_id'=>$request->category_id,  
                                                'expense_date'=>$request->expense_date, 
                                                'location'=>$request->location, 
                                                'description'=>$request->description, 
                                                'amount'=>$request->amount, 
                                                'payer_id'=>$request->payer_id, 
                                                'tax'=>$request->tax, 
                                                'order_id'=>$request->order_id,
                                                'file_id'=>$fileId,
                                            ]);

        if ($request->hasFile('scan_file')) {
            $file = $request->file('scan_file');
            $extension = $file->guessExtension() ?? 'bin';
            $filename = Str::uuid() . '.' . $extension;
            Storage::disk('local')->putFileAs('expenses', $file, $filename);
            $UserExpense->update(['scan_file' => $filename]);
        }

        return redirect()->route('human.resources.show.expense', ['id' => $report_id])->with('success', 'Successfully add expense report');
    }

    public function serveExpenseFile(string $filename)
    {
        $filename = basename($filename);
        $path = 'expenses/' . $filename;

        // The scan is only readable by the employee of the report and by HR.
        $expense = UserExpense::with('report')->where('scan_file', $filename)->first();
        abort_if($expense === null || $expense->report === null, 404);
        $this->authorizeExpenseReport($expense->report);

        if (!Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path);
    }

    /**
     * Update the user's expense.
     *
     * @param \App\Http\Requests\Admin\UpdateUserExpenseRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateExpenseUser(UpdateUserExpenseRequest $request)
    {
        $userExpense = UserExpense::findOrFail($request->id);
        $this->authorizeExpenseReport($userExpense->report);
        $userExpense->update($request->only([
            'category_id',
            'expense_date',
            'location',
            'description',
            'amount',
            'payer_id',
            'tax',
            'order_id'
        ]));

        return redirect()->route('human.resources.show.expense', ['id' => $userExpense->report_id])->with('success', 'Successfully add expense report');
    }

    /**
     * Receipts of a report that no expense line has been entered from yet.
     */
    public function expenseReceiptsJson(int $report_id): JsonResponse
    {
        $report = UserExpenseReport::findOrFail($report_id);
        $this->authorizeExpenseReport($report);

        $used = $report->expenses()->whereNotNull('file_id')->pluck('file_id');

        $receipts = $report->files()
            ->whereNotIn('files.id', $used)
            ->orderBy('files.created_at')
            ->get(['files.id', 'files.original_file_name', 'files.name', 'files.created_at'])
            ->map(fn (File $file) => [
                'id' => $file->id,
                'name' => $file->original_file_name ?: $file->name,
            ])
            ->values();

        return response()->json(['receipts' => $receipts]);
    }

    /**
     * Read a receipt with the AI provider and propose the expense fields.
     * Nothing is saved: the employee reviews the form before submitting it.
     */
    public function readExpenseReceipt(ExpenseReceiptReader $reader, int $report_id, int $file_id): JsonResponse
    {
        $report = UserExpenseReport::findOrFail($report_id);
        $this->authorizeExpenseReport($report);

        $file = $report->files()->whereKey($file_id)->firstOrFail();

        try {
            return response()->json(['expense' => $reader->read($file)]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * An expense report holds personal data: only its employee and HR may
     * open or change it.
     */
    private function authorizeExpenseReport(UserExpenseReport $report): void
    {
        $user = Auth::user();

        abort_unless(
            $user !== null && ((int) $report->user_id === (int) $user->id || FileConfidentiality::isHr($user)),
            403
        );
    }

    /**
     * Validate the user's expense report.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function valideExpenseUser(Request $request)
    {
        // Approving or returning a report is an HR decision, never the employee's.
        abort_unless(FileConfidentiality::isHr(Auth::user()), 403);

        // valide Line
        $UserExpenseReport = UserExpenseReport::findOrFail($request->id);
        $UserExpenseReport->status =$request->status;
        $UserExpenseReport->save();

        return redirect()->route('human.resources')->with('success', 'Successfully valide  expense report');
    }

    /**
     * Display the attendance report.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Contracts\View\View
     */
    public function attendanceReport(Request $request)
    {
        $filterUserId = $request->input('user_id');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $userSelect = $this->SelectDataService->getUsers();

        $aggregator = app(AttendanceAggregator::class);

        $report = $aggregator->fromTaskActivities($filterUserId, $startDate, $endDate);
        $attendanceReport = $aggregator->fromPunches($filterUserId, $startDate, $endDate);

        // Filtering on somebody with no event at all must still show a row.
        if ($filterUserId) {
            $report = $this->withEmptyRowFor($report, (int) $filterUserId);
            $attendanceReport = $this->withEmptyRowFor($attendanceReport, (int) $filterUserId);
        }

        return view('admin/human-resources-attendance', [
            'AttendanceReport' => $report,
            'AttendancePunchReport' => $attendanceReport,
            'userSelect' => $userSelect,
            'filters' => [
                'user_id' => $filterUserId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    /**
     * Guarantee a row for the filtered employee, even with nothing recorded.
     *
     * @param  array<int, array<string, mixed>>  $report
     * @return array<int, array<string, mixed>>
     */
    private function withEmptyRowFor(array $report, int $userId): array
    {
        if (!isset($report[$userId])) {
            $report[$userId] = [
                'user' => User::find($userId),
                'total_seconds' => 0,
                'anomalies' => 0,
                'days' => 0,
            ];
        }

        return $report;
    }
}
