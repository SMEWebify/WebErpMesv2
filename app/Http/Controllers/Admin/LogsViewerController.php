<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Products\Products;
use App\Models\User;
use App\Models\Workflow\CreditNotes;
use App\Models\Workflow\Deliverys;
use App\Models\Workflow\Invoices;
use App\Models\Workflow\Opportunities;
use App\Models\Workflow\Orders;
use App\Models\Workflow\Quotes;
use App\Services\Audit\AccessLogger;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/**
 * Historique des modifications. L'écran complet (Votre société → Logs) exige
 * `your-company-menu` ; les fiches qui montent le composant (`logs-viewer-mount`)
 * ne lisent que l'historique de leur document, avec le droit de la fiche.
 */
class LogsViewerController extends Controller
{
    /** Documents dont la fiche affiche l'historique => permission de la fiche (null = aucune). */
    private const SUBJECTS = [
        Quotes::class        => null,
        Orders::class        => null,
        Deliverys::class     => null,
        Invoices::class      => null,
        CreditNotes::class   => null,
        Opportunities::class => null,
        Products::class      => 'products-menu',
    ];

    public function meta(Request $request)
    {
        if ($request->user()->can('your-company-menu')) {
            return response()->json([
                'available_models' => Activity::select('subject_type')->distinct()->pluck('subject_type'),
                'available_users'  => User::select('id', 'name')->get(),
            ]);
        }

        [$type, $id] = $this->authorizedSubject($request);

        // Seuls les auteurs des modifications de ce document.
        $causerIds = Activity::query()
            ->where('subject_type', $type)
            ->where('subject_id', $id)
            ->where('causer_type', (new User)->getMorphClass())
            ->distinct()
            ->pluck('causer_id');

        return response()->json([
            'available_models' => [],
            'available_users'  => User::whereIn('id', $causerIds)->select('id', 'name')->get(),
        ]);
    }

    public function list(Request $request)
    {
        $validated = $request->validate([
            'startDate'   => 'required|date',
            'endDate'     => 'required|date|after_or_equal:startDate',
            'userId'      => 'nullable|integer',
            'subjectType' => 'nullable|string',
            'subjectId'   => 'nullable|integer',
            'model'       => 'nullable|string',
        ]);

        if (! $request->user()->can('your-company-menu')) {
            $this->authorizedSubject($request);
            $validated['model'] = null;
        }

        // Les consultations (log_name `access`) ne sont lisibles que par l'Admin, sur
        // l'écran Journal des consultations : elles n'apparaissent jamais ici.
        $query = Activity::query()->where(function ($q) {
            $q->whereNull('log_name')->orWhere('log_name', '!=', AccessLogger::logName());
        });

        if (!empty($validated['subjectType']) && !empty($validated['subjectId'])) {
            $query->where('subject_type', $validated['subjectType'])
                  ->where('subject_id', $validated['subjectId']);
        } elseif (!empty($validated['model'])) {
            $query->where('subject_type', $validated['model']);
        }

        $query->whereDate('created_at', '>=', $validated['startDate'])
              ->whereDate('created_at', '<=', $validated['endDate']);

        if (!empty($validated['userId'])) {
            $query->where('causer_id', $validated['userId']);
        }

        $logs = $query->latest()->get()->map(function ($log) {
            $props = $log->properties;
            $propsArray = is_string($props) ? json_decode($props, true) : $props->toArray();

            return [
                'id'           => $log->id,
                'description'  => $log->description,
                'subject_type' => $log->subject_type,
                'causer_type'  => $log->causer_type,
                'properties'   => $propsArray,
                'created_at'   => $log->created_at?->format('d/m/Y H:i'),
            ];
        });

        return response()->json(['logs' => $logs]);
    }

    /**
     * Document visé par une fiche, lisible par l'utilisateur, sinon 403.
     *
     * @return array{0: string, 1: int}
     */
    private function authorizedSubject(Request $request): array
    {
        $type = (string) $request->query('subjectType', '');
        $id = (int) $request->query('subjectId', 0);

        abort_unless($id > 0 && array_key_exists($type, self::SUBJECTS), 403);

        $permission = self::SUBJECTS[$type];
        abort_if($permission !== null && ! $request->user()->can($permission), 403);

        return [$type, $id];
    }
}
