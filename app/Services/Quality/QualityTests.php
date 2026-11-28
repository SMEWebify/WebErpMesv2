<?php

namespace App\Services\Quality;

use App\Models\Admin\Factory;
use App\Models\File;
use App\Models\Planning\Task;
use App\Models\Quality\QualityControlDevice;
use App\Models\Quality\QualityNonConformity;
use App\Models\Quality\QualityTest;
use App\Models\User;
use App\Models\Workflow\OrderLines;
use App\Notifications\NonConformityNotification;
use App\Services\Files\FileRole;
use App\Services\Files\FileStorageService;
use App\Services\NotificationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Essais et contrôles non destructifs d'une ligne de commande (épreuve
 * hydraulique, pneumatique, étanchéité, VT, PT, MT, RT, UT).
 *
 * Seule porte d'écriture de `quality_tests`. Un essai visé est **figé** : toute
 * écriture est refusée (409) et son PV est rangé dans la GED de la ligne de
 * commande (rôle `controle`). Un essai non conforme peut ouvrir une NC du
 * module qualité, une seule par essai. Rien n'est jamais bloqué ailleurs :
 * BL, facture et dossier de fin de fabrication ne lisent pas encore les essais.
 */
class QualityTests
{
    public const PERMISSION_EDIT = 'quality-tests-edit';
    public const PERMISSION_APPROVE = 'quality-tests-approve';

    public function __construct(private FileStorageService $files)
    {
    }

    /** @return array<int, string> */
    public static function types(): array
    {
        return array_keys(config('quality_tests.types', []));
    }

    /**
     * @param  array<string, mixed>  $data  champs de QualityTest::EDITABLE
     *
     * @throws QualityTestException tâche d'une autre ligne, ligne de présentation
     */
    public function create(OrderLines $line, array $data, User $by): QualityTest
    {
        if (! $line->isArticle()) {
            throw new QualityTestException(__('quality_tests.refused.not_article'), 422);
        }
        $this->assertTaskOfLine($data['task_id'] ?? null, $line);

        return DB::transaction(function () use ($line, $data, $by) {
            $test = new QualityTest(['order_lines_id' => $line->id, 'result' => QualityTest::RESULT_PENDING]);
            $test->fill($this->clean($data));
            $test->created_by = $by->id;
            $this->snapshotDevice($test);
            $test->save();

            $test->forceFill(['code' => 'ESS-' . str_pad((string) $test->id, 5, '0', STR_PAD_LEFT)])->save();

            return $test;
        });
    }

    /**
     * @throws QualityTestException essai visé (409), tâche d'une autre ligne
     */
    public function update(QualityTest $test, array $data): QualityTest
    {
        $this->assertEditable($test);
        $this->assertTaskOfLine($data['task_id'] ?? null, $test->orderLine);

        $test->fill($this->clean($data));
        if ($test->isDirty('quality_control_device_id')) {
            $this->snapshotDevice($test);
        }
        $test->save();

        return $test;
    }

    /**
     * Visa : l'essai est figé, son PV généré et rangé dans la GED de la ligne
     * de commande.
     *
     * @throws QualityTestException déjà visé, résultat non rendu, date ou opérateur manquant
     */
    public function approve(QualityTest $test, User $by): QualityTest
    {
        $this->assertEditable($test);

        $missing = $this->missingForApproval($test);
        if ($missing !== []) {
            throw new QualityTestException(__('quality_tests.refused.incomplete', [
                'fields' => implode(', ', array_map(fn ($f) => __('quality_tests.fields.' . $f), $missing)),
            ]), 422);
        }

        return DB::transaction(function () use ($test, $by) {
            $test->forceFill(['approved_by' => $by->id, 'approved_at' => Carbon::now()])->save();
            $this->generateReport($test->fresh());

            return $test->fresh();
        });
    }

    /**
     * Champs exigés pour viser : résultat rendu, date, opérateur.
     *
     * @return array<int, string>
     */
    public function missingForApproval(QualityTest $test): array
    {
        return array_values(array_filter([
            $test->result === QualityTest::RESULT_PENDING ? 'result' : null,
            $test->performed_at === null ? 'performed_at' : null,
            blank($test->operatorLabel()) ? 'operator' : null,
        ]));
    }

    /**
     * Avertissements de la fiche, jamais bloquants.
     *
     * @return array<int, string>
     */
    public function warnings(QualityTest $test): array
    {
        $warnings = [];

        $due = $test->device_calibration_due_at;
        $on = $test->performed_at ?? Carbon::now();
        if ($test->quality_control_device_id && $due !== null && Carbon::parse($due)->endOfDay()->lt($on)) {
            $warnings[] = __('quality_tests.warnings.device_overdue', ['date' => Carbon::parse($due)->format('d/m/Y')]);
        }
        if ($test->operator_user_id === null && filled($test->operator_name) && blank($test->operator_certification)) {
            $warnings[] = __('quality_tests.warnings.external_without_certification');
        }
        if ($test->result === QualityTest::RESULT_REJECTED && $test->quality_non_conformity_id === null) {
            $warnings[] = __('quality_tests.warnings.rejected_without_nc');
        }

        return $warnings;
    }

    /**
     * NC du module qualité depuis un essai non conforme ; la redemander rend
     * celle qui existe.
     *
     * @throws QualityTestException essai non déclaré non conforme
     */
    public function declareNonConformity(QualityTest $test, User $by): QualityNonConformity
    {
        if ($test->quality_non_conformity_id) {
            return QualityNonConformity::findOrFail($test->quality_non_conformity_id);
        }
        if ($test->result !== QualityTest::RESULT_REJECTED) {
            throw new QualityTestException(__('quality_tests.refused.nc_not_rejected'), 422);
        }

        $test->loadMissing(['orderLine.order', 'task', 'operator']);
        $line = $test->orderLine;

        $label = mb_substr(__('quality_tests.nc_label', [
            'type'  => __('quality_tests.types.' . $test->type),
            'code'  => $test->code,
            'where' => $test->weld_reference ?: ($test->part_reference ?: ($line?->code ?? '')),
        ]), 0, 255);

        $details = implode("\n", array_filter([
            __('quality_tests.nc_detail_test', ['code' => $test->code, 'type' => __('quality_tests.types.' . $test->type)]),
            $test->standard ? __('quality_tests.fields.standard') . ' : ' . $test->standard : null,
            $test->acceptance_criteria ? __('quality_tests.fields.acceptance_criteria') . ' : ' . $test->acceptance_criteria : null,
            $test->findings ? __('quality_tests.fields.findings') . ' : ' . $test->findings : null,
            $test->operatorLabel() ? __('quality_tests.fields.operator') . ' : ' . $test->operatorLabel() : null,
            $test->performed_at ? __('quality_tests.fields.performed_at') . ' : ' . $test->performed_at->format('d/m/Y H:i') : null,
        ]));

        return DB::transaction(function () use ($test, $line, $label, $details, $by) {
            $nc = QualityNonConformity::create([
                'code'            => 'NC-ESS-' . $test->id,
                'label'           => $label,
                'statu'           => 1,
                'type'            => 1,
                'user_id'         => $by->id,
                'service_id'      => $test->task?->methods_services_id,
                'failure_comment' => $details,
                'companie_id'     => $line?->order?->companies_id,
                'order_lines_id'  => $line?->id,
                'task_id'         => $test->task_id,
                'ind'             => $line?->ind,
                'qty'             => 1,
            ]);

            $test->forceFill(['quality_non_conformity_id' => $nc->id])->save();

            app(NotificationService::class)->sendNotification(NonConformityNotification::class, $nc, 'non_conformity_notification');

            return $nc;
        });
    }

    /**
     * PV de l'essai (PDF), rangé dans la GED de la ligne de commande et de
     * l'essai. Un PV ne se régénère pas : l'essai visé est figé.
     */
    public function generateReport(QualityTest $test): File
    {
        $test->loadMissing(['orderLine.order.companie', 'task', 'welder', 'operator', 'device', 'approvedBy', 'createdBy', 'nonConformity']);

        $pdf = Pdf::loadView('print/quality-test', [
            'test'    => $test,
            'factory' => Factory::first(),
        ])->setPaper('a4');

        $file = $this->files->storeContents(
            (string) $pdf->output(),
            'PV-' . $test->code . '.pdf',
            'application/pdf',
            ['comment' => __('quality_tests.report_title') . ' ' . $test->code, 'hashtags' => ['essai-' . $test->id]],
        );

        if ($test->orderLine) {
            $this->files->attach($file, $test->orderLine, FileRole::CONTROL);
        }
        $this->files->attach($file, $test, FileRole::CONTROL, true);

        $test->forceFill(['report_file_id' => $file->id])->save();

        return $file;
    }

    // ------------------------------------------------------------------

    private function assertEditable(QualityTest $test): void
    {
        if ($test->isApproved()) {
            throw new QualityTestException(__('quality_tests.refused.approved'), 409);
        }
    }

    private function assertTaskOfLine(mixed $taskId, ?OrderLines $line): void
    {
        if (blank($taskId)) {
            return;
        }
        if ($line === null || (int) Task::whereKey($taskId)->value('order_lines_id') !== (int) $line->id) {
            throw new QualityTestException(__('quality_tests.refused.task_of_other_line'), 422);
        }
    }

    /** Seuls les champs saisissables ; chaîne vide = null. */
    private function clean(array $data): array
    {
        $clean = [];
        foreach (QualityTest::EDITABLE as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $clean[$field] = is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value);
            }
        }
        if (array_key_exists('result', $clean) && $clean['result'] === null) {
            $clean['result'] = QualityTest::RESULT_PENDING;
        }

        return $clean;
    }

    private function snapshotDevice(QualityTest $test): void
    {
        $test->device_calibration_due_at = $test->quality_control_device_id
            ? QualityControlDevice::whereKey($test->quality_control_device_id)->value('calibration_due_at')
            : null;
    }
}
