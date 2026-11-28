<?php

namespace App\Services\Welding;

use App\Models\Planning\Task;
use App\Models\User;
use App\Models\Welding\WelderQualification;
use App\Models\Welding\WelderQualificationConfirmation;
use App\Models\Welding\WeldingProcedure;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * État des qualifications de soudeurs (EN ISO 9606) et couverture d'un mode
 * opératoire (DMOS) par une qualification.
 *
 * **Informatif, jamais bloquant** : comme la matrice de polyvalence, aucun
 * chemin de démarrage, de pointage ni d'affectation n'est refusé. L'écran
 * tâche affiche un avertissement et demande confirmation au Play, rien de plus.
 *
 * Couverture simplifiée : procédé, type de joint (BW couvre FW), groupe de
 * matériau identique, plages d'épaisseur et de diamètre, positions (chaque
 * position du DMOS doit figurer sur la qualification). Les tables
 * d'équivalence de la norme (groupes de matériaux, positions qui en couvrent
 * d'autres, métal d'apport) ne sont pas déroulées : l'écart est signalé, la
 * personne qualifiée tranche.
 */
class WelderQualifications
{
    public const PERMISSION = 'welding-manage';

    public const STATE_VALID = 'valid';
    public const STATE_EXPIRING = 'expiring';
    public const STATE_CONFIRMATION_DUE = 'confirmation_due';
    public const STATE_CONFIRMATION_OVERDUE = 'confirmation_overdue';
    public const STATE_EXPIRED = 'expired';
    public const STATE_WITHDRAWN = 'withdrawn';

    /** États où le soudeur peut souder dans le domaine de la qualification. */
    public const USABLE_STATES = [self::STATE_VALID, self::STATE_EXPIRING, self::STATE_CONFIRMATION_DUE];

    /**
     * État d'une qualification à une date (aujourd'hui par défaut).
     *
     * @return array{state:string, expires_at:?Carbon, next_confirmation:Carbon, last_confirmation:?Carbon}
     */
    public function state(WelderQualification $qualification, ?CarbonInterface $today = null): array
    {
        $today = Carbon::parse($today ?? Carbon::today())->startOfDay();
        $warning = $today->copy()->addDays((int) config('welding.warning_days', 30));

        $last = $qualification->relationLoaded('latestConfirmation')
            ? $qualification->latestConfirmation?->confirmed_on
            : $qualification->latestConfirmation()->value('confirmed_on');
        $last = $last ? Carbon::parse($last)->startOfDay() : null;

        $base = $last ?? Carbon::parse($qualification->qualified_at)->startOfDay();
        $next = $base->copy()->addMonthsNoOverflow((int) config('welding.confirmation_months', 6));
        $expires = $qualification->expires_at ? Carbon::parse($qualification->expires_at)->startOfDay() : null;

        $state = match (true) {
            ! $qualification->active                     => self::STATE_WITHDRAWN,
            $expires !== null && $expires->lt($today)    => self::STATE_EXPIRED,
            $next->lt($today)                            => self::STATE_CONFIRMATION_OVERDUE,
            $expires !== null && $expires->lte($warning) => self::STATE_EXPIRING,
            $next->lte($warning)                         => self::STATE_CONFIRMATION_DUE,
            default                                      => self::STATE_VALID,
        };

        return ['state' => $state, 'expires_at' => $expires, 'next_confirmation' => $next, 'last_confirmation' => $last];
    }

    public function isUsable(string $state): bool
    {
        return in_array($state, self::USABLE_STATES, true);
    }

    /**
     * Écarts entre le domaine d'une qualification et un mode opératoire.
     * Liste vide = la qualification couvre le mode opératoire. Un champ vide
     * d'un côté ou de l'autre n'est pas comparé.
     *
     * @return array<int, string>  process | joint_type | material_group | thickness | diameter | positions
     */
    public function gaps(WelderQualification $qualification, WeldingProcedure $procedure): array
    {
        $gaps = [];

        if (filled($procedure->process) && $this->norm($procedure->process) !== $this->norm($qualification->process)) {
            $gaps[] = 'process';
        }

        if (filled($procedure->joint_type) && filled($qualification->joint_type)) {
            $q = $this->norm($qualification->joint_type);
            $p = $this->norm($procedure->joint_type);
            if ($q !== $p && ! ($q === 'BW' && $p === 'FW')) {
                $gaps[] = 'joint_type';
            }
        }

        if (filled($procedure->material_group) && filled($qualification->material_group)
            && $this->norm($procedure->material_group) !== $this->norm($qualification->material_group)) {
            $gaps[] = 'material_group';
        }

        $belowMin = $procedure->thickness_min !== null && $qualification->thickness_min !== null
            && $procedure->thickness_min < $qualification->thickness_min;
        $aboveMax = $procedure->thickness_max !== null && $qualification->thickness_max !== null
            && $procedure->thickness_max > $qualification->thickness_max;
        if ($belowMin || $aboveMax) {
            $gaps[] = 'thickness';
        }

        if ($procedure->diameter_min !== null && $qualification->diameter_min !== null
            && $procedure->diameter_min < $qualification->diameter_min) {
            $gaps[] = 'diameter';
        }

        $required = $this->positions($procedure->positions);
        $held = $this->positions($qualification->positions);
        if ($required !== [] && $held !== [] && array_diff($required, $held) !== []) {
            $gaps[] = 'positions';
        }

        return $gaps;
    }

    /**
     * Avertissement de l'écran tâche pour un soudeur, null s'il n'y a rien à
     * dire (tâche sans mode opératoire, ou qualification en état de souder).
     */
    public function warningFor(Task $task, ?User $welder): ?string
    {
        $procedure = $task->weldingProcedure;

        if ($procedure === null || $welder === null) {
            return null;
        }

        $covering = $this->qualificationsOf($welder)
            ->filter(fn (WelderQualification $q) => $this->gaps($q, $procedure) === []);

        if ($covering->contains(fn (WelderQualification $q) => $this->isUsable($this->state($q)['state']))) {
            return null;
        }

        $replace = ['user' => $welder->name, 'procedure' => $procedure->reference()];

        if ($covering->isNotEmpty()) {
            $state = $this->state($covering->first())['state'];

            return __('welding.task.warning_state', $replace + ['state' => __('welding.states.' . $state)]);
        }

        return __('welding.task.warning_none', $replace);
    }

    /**
     * Bloc « soudage » de l'écran tâche, null quand l'opération n'a pas de
     * mode opératoire (écran inchangé).
     */
    public function payload(Task $task, ?User $viewer): ?array
    {
        $procedure = $task->weldingProcedure;

        if ($procedure === null) {
            return null;
        }

        return [
            'procedure' => [
                'id'             => $procedure->id,
                'reference'      => $procedure->reference(),
                'label'          => $procedure->label,
                'wpqr_reference' => $procedure->wpqr_reference,
                'process'        => $procedure->process,
                'positions'      => $procedure->positions,
                'filler_material'=> $procedure->filler_material,
                'active'         => $procedure->active,
            ],
            'warning' => $this->warningFor($task, $viewer),
            'labels'  => __('welding.task'),
        ];
    }

    /**
     * Enregistre la confirmation semestrielle d'une qualification.
     *
     * @throws InvalidArgumentException date future, antérieure à la qualification, ou qualification retirée
     */
    public function confirm(WelderQualification $qualification, User $by, CarbonInterface $on, ?string $comment = null): WelderQualificationConfirmation
    {
        if (! $qualification->active) {
            throw new InvalidArgumentException(__('welding.confirm_refused.withdrawn'));
        }
        if (Carbon::parse($on)->startOfDay()->gt(Carbon::today())) {
            throw new InvalidArgumentException(__('welding.confirm_refused.future'));
        }
        if (Carbon::parse($on)->startOfDay()->lt(Carbon::parse($qualification->qualified_at)->startOfDay())) {
            throw new InvalidArgumentException(__('welding.confirm_refused.before_qualification'));
        }

        return $qualification->confirmations()->create([
            'confirmed_on' => Carbon::parse($on)->toDateString(),
            'confirmed_by' => $by->id,
            'comment'      => filled($comment) ? trim($comment) : null,
        ]);
    }

    /**
     * Qualifications actives d'un soudeur, avec leur dernière confirmation.
     *
     * @return Collection<int, WelderQualification>
     */
    public function qualificationsOf(User $welder): Collection
    {
        return WelderQualification::with('latestConfirmation')
            ->where('user_id', $welder->id)
            ->where('active', true)
            ->orderByDesc('qualified_at')
            ->get();
    }

    private function norm(?string $value): string
    {
        return mb_strtoupper(trim((string) $value));
    }

    /** @return array<int, string> */
    private function positions(?string $value): array
    {
        return array_values(array_unique(array_filter(
            preg_split('/[\s,;\/]+/', $this->norm($value)) ?: [],
            fn ($p) => $p !== ''
        )));
    }
}
