import React, { useState, useEffect, useRef, Suspense, lazy } from 'react';
import { getTimeUnit, hoursToUnit, unitLabel } from '../lib/duration.js';
import GuideHelp from './GuideHelp';
import { fmt } from '../lib/i18n.js';
import { csrfToken } from '../lib/http';

// Textes de l'écran (resources/lang/*/production_ui.php), posés par le composant principal
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};

// Le viewer embarque three.js / OCCT-WASM : chargé à la demande uniquement,
// pour ne pas alourdir l'écran quand la tâche n'a aucun plan lié.
const FileViewer = lazy(() => import('./files/FileViewer.jsx'));
// Onglet Contrôle (plan bullé + grille de mesures) : pdf.js chargé à la demande.
const TaskInspection = lazy(() => import('./inspection/TaskInspection.jsx'));

// ---------------------------------------------------------------------------
// API helpers
// ---------------------------------------------------------------------------
function apiFetch(url, method = 'GET', body = null) {
    const opts = {
        method,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
    };
    if (body) opts.body = JSON.stringify(body);
    return fetch(url, opts).then((r) => {
        if (!r.ok) return r.json().then((e) => Promise.reject(e));
        return r.json();
    });
}

// Activity types mirrored from App\Models\TaskActivities
const ACT_START = 1;
const ACT_END = 2;
const ACT_FINISH = 3;

// ---------------------------------------------------------------------------
// Primitives
// ---------------------------------------------------------------------------
function Card({ title, action, children, tight }) {
    return (
        <section className="ts-card">
            {(title || action) && (
                <header className="ts-card__head">
                    <h2 className="ts-card__title">{title}</h2>
                    {action}
                </header>
            )}
            <div className={`ts-card__body${tight ? ' ts-card__body--tight' : ''}`}>{children}</div>
        </section>
    );
}

// Temps opératoires prévus : stockés en heures, affichés dans l'unité du réglage.
function timeValue(hours) {
    if (hours === null || hours === undefined) return hours;
    return getTimeUnit() === 'minutes' ? hoursToUnit(hours) : hours;
}
const timeUnitSuffix = () => ` ${unitLabel()}`;

function Spec({ label, value, unit }) {
    return (
        <div className="ts-specs__item">
            <span className="ts-label">{label}</span>
            <span className="ts-value">
                {value ?? '—'}
                {unit && value !== null && value !== undefined && <span className="ts-metric__unit">{unit}</span>}
            </span>
        </div>
    );
}

function Metric({ label, value, unit, tone }) {
    return (
        <div className={`ts-metric${tone ? ` ts-metric--${tone}` : ''}`}>
            <div className="ts-metric__value">
                {value ?? 0}
                {unit && <span className="ts-metric__unit">{unit}</span>}
            </div>
            <div className="ts-metric__label">{label}</div>
        </div>
    );
}

function Pill({ tone = 'neutral', dot, children }) {
    return (
        <span className={`ts-pill ts-pill--${tone}`}>
            {dot && <span className="ts-pill__dot" />}
            {children}
        </span>
    );
}

// Maps the AdminLTE `bg-*` class the API sends with each timeline entry
// onto the local tone palette, and isolates the FontAwesome part.
function splitIconClass(iconClass) {
    const parts = (iconClass ?? '').split(/\s+/).filter(Boolean);
    const bg = parts.find((c) => c.startsWith('bg-'));
    const icon = parts.filter((c) => !c.startsWith('bg-')).join(' ');
    const tone = {
        'bg-success': 'ok',
        'bg-primary': 'accent',
        'bg-info': 'accent',
        'bg-warning': 'warn',
        'bg-danger': 'danger',
    }[bg];
    return { icon, tone };
}

// ---------------------------------------------------------------------------
// KpiDashboard — landing state (no task selected)
// ---------------------------------------------------------------------------
function KpiDashboard({ kpi, userProductivity, resourceHours, trans }) {
    const t = (key) => trans?.[key] ?? key;
    const avgHours = kpi.averageProcessingTime ? (kpi.averageProcessingTime / 3600).toFixed(2) : '0.00';
    // Option « masquer les temps » : ni heures ni TRS (le serveur ne les envoie pas).
    const showTimes = !kpi.timesHidden;

    return (
        <>
            <div className="ts-metrics">
                <Metric tone="accent" value={kpi.tasksInProgress} label={t('current_count_task_trans_key')} />
                {showTimes && (
                    <>
                        <Metric tone="ok" value={kpi.totalProducedHours} unit="h" label={t('total_hours_per_month_trans_key')} />
                        <Metric tone="warn" value={avgHours} unit="h" label={t('average_time_task_trans_key')} />
                        <Metric value={parseFloat(kpi.averageTRS ?? 0).toFixed(2)} unit="%" label={t('trs_per_month_trans_key')} />
                    </>
                )}
            </div>

            <div className="row">
                <div className="col-lg-4">
                    <Card title={t('goal_task_trans_key')}>
                        <div className="ts-specs">
                            <Spec label={t('open_trans_key')} value={kpi.tasksOpen} />
                            <Spec label={t('suspended_trans_key')} value={kpi.tasksPending} />
                            <Spec label={t('supplied_trans_key')} value={kpi.tasksOngoing} />
                            <Spec label={t('finished_trans_key')} value={kpi.tasksCompleted} />
                        </div>
                    </Card>
                </div>

                <div className="col-lg-4">
                    <section className="ts-card">
                        <header className="ts-card__head">
                            <h2 className="ts-card__title">{t('user_productivity_trans_key')}</h2>
                        </header>
                        <table className="ts-table">
                            <thead>
                                <tr>
                                    <th>{t('user_trans_key')}</th>
                                    <th>{t('task_count_trans_key')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {userProductivity.filter((u) => u.tasks_count > 0).map((u, i) => (
                                    <tr key={i}>
                                        <td>{u.name}</td>
                                        <td>{u.tasks_count}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                </div>

                {showTimes && (
                <div className="col-lg-4">
                    <section className="ts-card">
                        <header className="ts-card__head">
                            <h2 className="ts-card__title">{t('total_hours_per_resource_trans_key')}</h2>
                        </header>
                        <table className="ts-table">
                            <thead>
                                <tr>
                                    <th>{t('ressource_trans_key')}</th>
                                    <th>{t('total_time_trans_key')} h</th>
                                </tr>
                            </thead>
                            <tbody>
                                {resourceHours.map((r, i) => (
                                    <tr key={i}>
                                        <td>{r.name}</td>
                                        <td>{parseFloat(r.hours ?? 0).toFixed(2)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>
                </div>
                )}
            </div>
        </>
    );
}

// ---------------------------------------------------------------------------
// TaskHeader — identity, status, navigation, progress
// ---------------------------------------------------------------------------
function TaskHeader({ task, onNavigate, trans, searchSlot }) {
    const t = (key) => trans?.[key] ?? key;
    const ol = task.order_lines;
    // Temps masqués (option de l'usine) : pas de chrono ni de barre de temps, les quantités restent.
    const showTimes = task.service?.type === 1 && !task.times_hidden;
    const running = task.last_activity_type === ACT_START;
    const loggedSeconds = useLiveSeconds(task.total_log_seconds ?? 0, running);
    const plannedSeconds = Math.round(Number(task.total_time ?? 0) * 3600);

    const runTone = { [ACT_START]: 'ok', [ACT_END]: 'warn', [ACT_FINISH]: 'accent' }[task.last_activity_type] ?? 'neutral';

    return (
        <div className="ts-header">
            <div className="ts-header__top">
                <div>
                    <div className="ts-crumb">
                        {ol?.order && <a href={`/orders/${ol.orders_id}`}>{ol.order.code}</a>}
                        {ol && (
                            <>
                                <span>/</span>
                                <span>
                                    {t('line_trans_key')} {ol.label}
                                </span>
                            </>
                        )}
                        {ol?.product && (
                            <>
                                <span>/</span>
                                <span>{ol.product.label}</span>
                            </>
                        )}
                    </div>

                    <h1 className="ts-title">
                        <span className="ts-title__id">#{task.id}</span>
                        {task.service?.label ?? task.label}
                        {task.status?.title && (
                            <Pill tone={runTone} dot>
                                {task.status.title}
                            </Pill>
                        )}
                        {task.resources?.map((r) => (
                            <Pill key={r.id}>{r.label}</Pill>
                        ))}
                    </h1>
                </div>

                <div className="ts-header__nav">
                    {searchSlot}
                    {task.previous_task && (
                        <button type="button" className="ts-btn" onClick={() => onNavigate(task.previous_task.id)}>
                            <i className="fas fa-arrow-left" />
                            {task.previous_task.ordre} · {task.previous_task.label}
                        </button>
                    )}
                    {task.next_task && (
                        <button type="button" className="ts-btn" onClick={() => onNavigate(task.next_task.id)}>
                            {task.next_task.ordre} · {task.next_task.label}
                            <i className="fas fa-arrow-right" />
                        </button>
                    )}
                </div>
            </div>

            {/* Temps et quantités avancent séparément : 70 % du temps pour 10 % des pièces se voit d'un coup d'œil. */}
            {showTimes && (
                <ProgressRow
                    icon="fas fa-stopwatch"
                    title={t('total_time_trans_key')}
                    meta={`${formatDuration(loggedSeconds)} / ${formatDuration(plannedSeconds)}`}
                    done={loggedSeconds}
                    target={plannedSeconds}
                    tone="time"
                />
            )}
            <ProgressRow
                icon="fas fa-cubes"
                title={t('net_production_qty_trans_key')}
                meta={`${task.total_net_good_qt ?? 0} / ${task.order_qty ?? 0}`}
                done={Number(task.total_net_good_qt ?? 0)}
                target={Number(task.order_qty ?? 0)}
                tone="qty"
            />
        </div>
    );
}

/** hh:mm:ss, heures non plafonnées (une tâche peut dépasser 24 h). */
function formatDuration(seconds) {
    const s = Math.max(0, Math.round(seconds));
    const pad = (n) => String(n).padStart(2, '0');
    return `${pad(Math.floor(s / 3600))}:${pad(Math.floor((s % 3600) / 60))}:${pad(s % 60)}`;
}

/** Temps pointé qui continue de défiler à l'écran tant que la tâche est démarrée. */
function useLiveSeconds(base, running) {
    const [extra, setExtra] = useState(0);
    useEffect(() => {
        setExtra(0);
        if (!running) return;
        const from = Date.now();
        const timer = setInterval(() => setExtra(Math.floor((Date.now() - from) / 1000)), 1000);
        return () => clearInterval(timer);
    }, [base, running]);
    return base + extra;
}

/** Une barre d'avancement : le pourcentage réel est affiché, la barre s'arrête à 100 % et vire au rouge au-delà. */
function ProgressRow({ icon, title, meta, done, target, tone }) {
    const realPct = target > 0 ? Math.round((done / target) * 100) : 0;
    const width = Math.min(Math.max(realPct, 0), 100);
    const over = realPct > 100;
    return (
        <div className="ts-header__progress" title={title}>
            <i className={`${icon} ts-progress__icon`} />
            <span className="ts-progress__meta ts-progress__meta--fixed">{meta}</span>
            <div className="ts-progress">
                <div
                    className={`ts-progress__bar ts-progress__bar--${tone}${over ? ' ts-progress__bar--over' : ''}`}
                    style={{ width: `${width}%` }}
                />
            </div>
            <span className={`ts-progress__meta${over ? ' ts-progress__meta--over' : ''}`}>{realPct} %</span>
        </div>
    );
}

// ---------------------------------------------------------------------------
// RunControls — Play / Pause / Fin (or purchase flow for non-internal services)
// ---------------------------------------------------------------------------
function RunControls({ task, apiBase, onReload, trans, purchasesRequestUrl, stack }) {
    const t = (key) => trans?.[key] ?? key;
    const last = task.last_activity_type;
    const [busy, setBusy] = useState(false);
    const [refusal, setRefusal] = useState(null);
    const layout = `ts-run${stack ? ' ts-run--stack' : ''}`;

    // Visa de libération : une précédente non libérée avertit, sans jamais bloquer.
    const releaseWarning = task.phase_release?.warning ?? null;
    // Soudage : qualification du soudeur qui ne couvre pas le DMOS, avertissement seul.
    const weldingWarning = task.welding?.warning ?? null;

    async function action(type) {
        if (type === 'start' && releaseWarning) {
            const confirmText = task.phase_release?.labels?.start_confirm ?? 'Démarrer quand même ?';
            if (!window.confirm(`${releaseWarning}\n\n${confirmText}`)) return;
        }
        if (type === 'start' && weldingWarning) {
            const confirmText = task.welding?.labels?.start_confirm ?? 'Démarrer quand même ?';
            if (!window.confirm(`${weldingWarning}\n\n${confirmText}`)) return;
        }
        setBusy(true);
        setRefusal(null);
        try {
            await apiFetch(`${apiBase}/${task.id}/${type}`, 'POST');
            onReload();
        } catch (e) {
            // Refus métier (bon pour fabrication manquant…) : message du serveur.
            setRefusal(e?.message ?? String(e));
        } finally {
            setBusy(false);
        }
    }

    const warningBanner = releaseWarning && (
        <div className="ts-alert ts-alert--warn" role="status">
            <i className="fas fa-exclamation-triangle me-1" />
            {releaseWarning}
        </div>
    );

    if (task.service?.type !== 1) {
        return (
            <>
            {warningBanner}
            <div className={`${layout} ts-run--duo`}>
                <a className="ts-run__btn ts-run__btn--start" href={purchasesRequestUrl}>
                    <i className="fas fa-cash-register" />
                    {t('new_purchase_document_trans_key')}
                </a>
                <button
                    type="button"
                    className={`ts-run__btn ts-run__btn--stop${busy ? ' is-disabled' : ''}`}
                    disabled={busy}
                    onClick={() => action('finish')}
                >
                    <i className="fas fa-stop" />
                    {t('end_trans_key')}
                </button>
            </div>
            </>
        );
    }

    const running = last === ACT_START;
    const releaseBlocked = Boolean(task.release_blocked);
    const canStart = !releaseBlocked && (!last || (last !== ACT_START && last !== ACT_FINISH));
    const canPause = !last || (last !== ACT_END && last !== ACT_FINISH);
    const canFinish = last !== ACT_FINISH;

    const btn = (enabled, variant, icon, label, type, extra = '') => (
        <button
            type="button"
            className={`ts-run__btn ts-run__btn--${variant}${extra}${!enabled || busy ? ' is-disabled' : ''}`}
            disabled={!enabled || busy}
            onClick={() => enabled && action(type)}
        >
            <i className={icon} />
 {label}
        </button>
    );

    return (
        <>
            {(refusal || releaseBlocked) && (
                <div className="ts-alert ts-alert--warn" role="alert">
                    <i className="fas fa-lock me-1" />
                    {refusal ?? task.release_blocked}
                    {releaseBlocked && <GuideHelp guide="bon-pour-fabrication" section="ce-que-voit-loperateur" />}
                </div>
            )}
            {warningBanner}
            <div className={layout}>
 {btn(canStart, 'start', 'fas fa-play', t('play_trans_key'), 'start', running ? ' ts-run__btn--is-active' : '')}
                {btn(canPause, 'pause', 'fas fa-pause', t('pause_trans_key'), 'pause')}
                {btn(canFinish, 'stop', 'fas fa-stop', t('end_trans_key'), 'finish')}
            </div>
            {!releaseBlocked && <AddTime task={task} apiBase={apiBase} onReload={onReload} />}
        </>
    );
}

// ---------------------------------------------------------------------------
// AddTime — « + du temps » : durée oubliée, placée par le serveur juste avant
// maintenant sans chevaucher les autres pointages (ManualTimeEntry).
// ---------------------------------------------------------------------------
const ADD_TIME_PRESETS = [15, 30, 60, 120];

function formatMinutes(minutes) {
    if (minutes < 60) return `${minutes} min`;
    const rest = minutes % 60;
    return rest === 0 ? `${minutes / 60} h` : `${Math.floor(minutes / 60)} h ${String(rest).padStart(2, '0')}`;
}

function AddTime({ task, apiBase, onReload }) {
    const [open, setOpen] = useState(false);
    const [other, setOther] = useState('');
    const [busy, setBusy] = useState(false);
    const [result, setResult] = useState(null); // { ok: bool, text: string }

    async function add(minutes) {
        if (!minutes || minutes < 1) return;
        setBusy(true);
        setResult(null);
        try {
            const res = await apiFetch(`${apiBase}/${task.id}/add-time`, 'POST', { minutes });
            setResult({ ok: true, text: res.message });
            setOpen(false);
            setOther('');
            onReload();
        } catch (e) {
            setResult({ ok: false, text: e?.message ?? String(e) });
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="mt-2">
            {result && (
                <div className={`ts-alert ${result.ok ? 'ts-alert--ok' : 'ts-alert--warn'} mb-2`} role="status">
                    {result.text}
                </div>
            )}
            <button
                type="button"
                className="ts-btn ts-btn--sm w-100"
                aria-expanded={open}
                onClick={() => { setOpen(!open); setResult(null); }}
            >
                <i className="fas fa-clock me-1" />
                {L.add_time ?? 'Ajouter du temps'}
            </button>
            {open && (
                <div className="mt-2">
                    <div className="small text-body-secondary mb-2">
                        {L.add_time_help ?? 'Temps oublié : placé juste avant maintenant, sans chevaucher vos autres pointages.'}
                    </div>
                    <div className="ts-quick mb-2">
                        {ADD_TIME_PRESETS.map((m) => (
                            <button
                                key={m}
                                type="button"
                                className="ts-quick__btn ts-quick__btn--ok"
                                disabled={busy}
                                onClick={() => add(m)}
                            >
                                +{formatMinutes(m)}
                            </button>
                        ))}
                    </div>
                    <form
                        className="d-flex gap-2"
                        onSubmit={(e) => { e.preventDefault(); add(parseInt(other, 10)); }}
                    >
                        <input
                            type="number"
                            className="form-control"
                            min={1}
                            max={720}
                            step={1}
                            inputMode="numeric"
                            placeholder={L.add_time_other ?? 'Autre (min)'}
                            aria-label={L.add_time_other ?? 'Autre (min)'}
                            value={other}
                            onChange={(e) => setOther(e.target.value)}
                        />
                        <button type="submit" className="ts-btn ts-btn--primary" disabled={busy || !(parseInt(other, 10) > 0)}>
                            {L.add_time_submit ?? 'Ajouter'}
                        </button>
                    </form>
                </div>
            )}
        </div>
    );
}

// ---------------------------------------------------------------------------
// WeldingCard — mode opératoire de soudage (DMOS) de l'opération
// ---------------------------------------------------------------------------
function WeldingCard({ task }) {
    const welding = task.welding;
    if (!welding?.procedure) return null;
    const l = (key, fallback) => welding.labels?.[key] ?? fallback;
    const p = welding.procedure;

    return (
        <Card title={l('title', 'Soudage')} tight>
            <div className="mb-1">
                <i className="fas fa-fire me-1" />
                <strong>{p.reference}</strong> — {p.label}
            </div>
            <div className="small text-body-secondary">
                {p.wpqr_reference && <div>{l('wpqr', 'QMOS')} : {p.wpqr_reference}</div>}
                {p.process && <div>{l('process', 'Procédé')} : {p.process}</div>}
                {p.positions && <div>{l('positions', 'Positions')} : {p.positions}</div>}
                {p.filler_material && <div>{l('filler', "Métal d'apport")} : {p.filler_material}</div>}
            </div>
            {welding.warning && (
                <div className="ts-alert ts-alert--warn mt-2" role="status">
                    <i className="fas fa-exclamation-triangle me-1" />
                    {welding.warning}
                </div>
            )}
        </Card>
    );
}

// ---------------------------------------------------------------------------
// PhaseReleaseCard — visa de libération de la phase (postes qui le demandent)
// ---------------------------------------------------------------------------
function PhaseReleaseCard({ task, apiBase, onReload }) {
    const release = task.phase_release;
    const [comment, setComment] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    if (!release?.state) return null;
    const l = (key, fallback) => release.labels?.[key] ?? fallback;

    async function send(method) {
        if (method === 'DELETE' && !window.confirm(l('revoke_confirm', 'Annuler le visa ?'))) return;
        setBusy(true);
        setError(null);
        try {
            await apiFetch(`${apiBase}/${task.id}/release`, method, method === 'POST' ? { comment } : null);
            setComment('');
            onReload();
        } catch (e) {
            setError(e?.message ?? String(e));
        } finally {
            setBusy(false);
        }
    }

    const tone = release.state === 'released' ? ' ts-alert--ok' : release.state === 'awaiting' ? ' ts-alert--warn' : '';

    return (
        <Card title={<>{l('title', 'Visa de libération')}<GuideHelp guide="atelier" section="le-visa-de-liberation-dune-phase" /></>} tight>
            <div className={`ts-alert${tone} mb-2`}>
                <i className="fas fa-stamp me-1" />
                {l(`state_${release.state}`, release.state)}
                {release.state === 'released' && release.released_at && (
                    <div className="small mt-1">
                        {l('released_on', 'Libérée le :date par :user')
                            .replace(':date', release.released_at)
                            .replace(':user', release.released_by ?? '—')}
                    </div>
                )}
                {release.state === 'released' && release.comment && (
                    <div className="small mt-1 fst-italic">{release.comment}</div>
                )}
            </div>

            {error && <div className="ts-alert ts-alert--warn mb-2" role="alert">{error}</div>}

            {release.can_release && release.state === 'awaiting' && (
                <>
                    <textarea
                        className="form-control mb-2"
                        rows={2}
                        maxLength={2000}
                        placeholder={l('comment', 'Commentaire (facultatif)')}
                        aria-label={l('comment', 'Commentaire (facultatif)')}
                        value={comment}
                        onChange={(e) => setComment(e.target.value)}
                    />
                    <button type="button" className="ts-btn ts-btn--primary w-100" disabled={busy} onClick={() => send('POST')}>
                        <i className="fas fa-stamp me-1" />
                        {l('release', 'Viser et libérer')}
                    </button>
                </>
            )}

            {release.can_release && release.state === 'released' && (
                <button type="button" className="ts-btn ts-btn--sm" disabled={busy} onClick={() => send('DELETE')}>
                    <i className="fas fa-undo me-1" />
                    {l('revoke', 'Annuler le visa')}
                </button>
            )}

            {!release.can_release && release.state === 'awaiting' && (
                <div className="small text-body-secondary">{l('no_permission', '')}</div>
            )}
        </Card>
    );
}

// ---------------------------------------------------------------------------
// QtyDeclare — one column of the declaration panel (good or rejected)
// ---------------------------------------------------------------------------
function QtyDeclare({ label, endpoint, tone, sign, task, apiBase, onReload, confirmMessage }) {
    const [qty, setQty] = useState(0);
    const [busy, setBusy] = useState(false);

    async function declare(amount) {
        // Avertit sans bloquer (premier article pas encore mesuré, par exemple).
        if (confirmMessage && !window.confirm(confirmMessage)) return;
        setBusy(true);
        try {
            await apiFetch(`${apiBase}/${task.id}/${endpoint}`, 'POST', { qty: amount });
            setQty(0);
            onReload();
        } finally {
            setBusy(false);
        }
    }

    function handleSubmit(e) {
        e.preventDefault();
        if (qty > 0) declare(qty);
    }

    return (
        <div className="ts-declare__col">
            <span className="ts-label">{label}</span>
            <div className="ts-quick">
                {[1, 10, 100].map((n) => (
                    <button
                        key={n}
                        type="button"
                        className={`ts-quick__btn ts-quick__btn--${tone}`}
                        disabled={busy}
                        onClick={() => declare(n)}
                    >
                        {sign}
                        {n}
                    </button>
                ))}
            </div>
            <form onSubmit={handleSubmit}>
                <div className="ts-field">
                    <input
                        type="number"
                        className="ts-input"
                        min="0"
                        value={qty}
                        onChange={(e) => setQty(Number(e.target.value))}
                    />
                    <button type="submit" className="ts-btn ts-btn--primary" disabled={busy || qty <= 0}>
                        Set
                    </button>
                </div>
            </form>
        </div>
    );
}

// ---------------------------------------------------------------------------
// ActivityFeed
// ---------------------------------------------------------------------------
function ActivityFeed({ timeline, trans }) {
    const t = (key) => trans?.[key] ?? key;

    if (!timeline.length) {
        return <div className="ts-empty">{t('logs_activity_trans_key')} — 0</div>;
    }

    let prevDate = null;

    return (
        <div className="ts-feed">
            {timeline.map((item, i) => {
                const showDate = item.date_label !== prevDate;
                prevDate = item.date_label;
                const { icon, tone } = splitIconClass(item.icon_class);

                return (
                    <React.Fragment key={i}>
                        {showDate && <div className="ts-feed__day">{item.date_label}</div>}
                        <div className={`ts-feed__item${tone ? ` ts-feed__item--${tone}` : ''}`}>
                            <div className="ts-feed__text">
                                {icon && <i className={`${icon} ts-muted me-2`} />}
                                {item.content}
                            </div>
                            <div className="ts-feed__meta">{item.details}</div>
                        </div>
                    </React.Fragment>
                );
            })}
        </div>
    );
}

// ---------------------------------------------------------------------------
// DocumentStage — le plan en grand, au centre de l'écran opérateur
//
// L'API renvoie déjà `documents` trié par pertinence (STEP > PDF > DXF > SVG >
// GEO), donc le premier élément est celui qu'on ouvre par défaut.
// ---------------------------------------------------------------------------
function DocumentStage({ documents, fileTrans, trans }) {
    const t = (key) => trans?.[key] ?? key;
    const ft = (key) => fileTrans?.[key] ?? key;

    const [activeId, setActiveId] = useState(documents[0]?.id ?? null);
    const stageRef = useRef(null);
    const [isFullscreen, setIsFullscreen] = useState(false);
    const canFullscreen = typeof document !== 'undefined' && !!document.fullscreenEnabled;

    useEffect(() => {
        const onChange = () => setIsFullscreen(document.fullscreenElement === stageRef.current);
        document.addEventListener('fullscreenchange', onChange);
        return () => document.removeEventListener('fullscreenchange', onChange);
    }, []);

    function toggleFullscreen() {
        if (document.fullscreenElement) {
            document.exitFullscreen?.();
        } else {
            stageRef.current?.requestFullscreen?.().catch(() => {});
        }
    }

    useEffect(() => {
        setActiveId(documents[0]?.id ?? null);
    }, [documents]);

    const active = documents.find((d) => d.id === activeId) ?? null;

    if (!documents.length) {
        return (
            <div className="ts-stage">
                <div className="ts-stage__empty">
                    <i className="fas fa-drafting-compass" />
                    <p>{t('no_data_trans_key')}</p>
                    <span className="ts-muted">{ft('select_a_file')}</span>
                </div>
            </div>
        );
    }

    return (
        <div className="ts-stage" ref={stageRef}>
            {/* Un seul document : rien à choisir, donc pas de barre du tout. */}
            {documents.length > 1 && (
                <div className="ts-stage__bar">
                    <div className="ts-stage__tabs">
                        {documents.map((doc) => (
                            <button
                                key={doc.id}
                                type="button"
                                title={doc.name}
                                className={`ts-doctab${doc.id === activeId ? ' is-active' : ''}`}
                                onClick={() => setActiveId(doc.id)}
                            >
                                <i className={doc.icon} />
 <span className="ts-doctab__ext">{doc.extension?.toUpperCase()}</span>
                                <span className="ts-doctab__name">{doc.name}</span>
                            </button>
                        ))}
                    </div>
                </div>
            )}

            <div className="ts-stage__canvas">
                {canFullscreen && (
                    <button
                        type="button"
                        className="ts-btn ts-btn--sm ts-stage__fullscreen"
                        onClick={toggleFullscreen}
                        title={L.full_screen ?? 'Plein écran'}
                    >
                        <i className={`fas ${isFullscreen ? 'fa-compress' : 'fa-expand'}`} />
                        {L.full_screen ?? 'Plein écran'}
                    </button>
                )}
                <Suspense
                    fallback={
                        <div className="ts-stage__empty">
                            <i className="fas fa-spinner fa-spin" />
                            <p>{ft('loading')}</p>
                        </div>
                    }
                >
                    <FileViewer file={active} t={ft} />
                </Suspense>
            </div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// PartCard — part identity, drawing, photo, component
// ---------------------------------------------------------------------------
function PartCard({ task, trans, productionSheetUrl, workshop }) {
    const t = (key) => trans?.[key] ?? key;
    const ol = task.order_lines;
    const product = ol?.product;

    const thumb = ol?.picture
        ? `/images/order-lines/${ol.picture}`
        : task.service?.picture
          ? `/storage/images/methods/${task.service.picture}`
          : null;

    return (
        <Card title={t('informations_trans_key')}>
            <div className="ts-part">
                <div className="ts-part__thumb">
                    {thumb ? (
                        <img src={thumb} alt={product?.label ?? t('informations_trans_key')} />
                    ) : (
                        <i className="fas fa-cube" />
                    )}
                </div>
                <div className="ts-part__body">
                    <p className="ts-part__name">{product?.label ?? task.label}</p>
                    <span className="ts-muted" style={{ fontSize: 12 }}>
                        {ol?.order?.code} · {t('line_trans_key')} {ol?.label}
                    </span>

                    <div className="ts-part__actions">
                        {/* À l'atelier, la fiche commande du bureau n'est pas ouverte : la fiche suiveuse la remplace. */}
                        {ol && !workshop && (
                            <a className="ts-btn ts-btn--sm" href={`/orders/${ol.orders_id}`}>
                                <i className="fas fa-file-invoice" />
                                {ol.order?.code}
                            </a>
                        )}
                        {ol && productionSheetUrl && (
                            <a
                                className="ts-btn ts-btn--sm"
                                href={productionSheetUrl.replace('__ID__', ol.orders_id)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <i className="fas fa-clipboard-list" />
                                {L.production_sheet ?? 'Fiche suiveuse'}
                                {workshop && ol.order?.code ? ` ${ol.order.code}` : ''}
                            </a>
                        )}
                        {ol?.picture && (
                            <a
                                className="ts-btn ts-btn--sm ts-btn--icon"
                                href={`/images/order-lines/${ol.picture}`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <i className="fa fa-eye" />
                            </a>
                        )}
                        {product?.drawing_file && (
                            <a
                                className="ts-btn ts-btn--sm"
                                href={`/drawing/${product.drawing_file}`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <i className="fas fa-drafting-compass" />
                                {t('drawing_trans_key')}
                            </a>
                        )}
                    </div>
                </div>
            </div>

            {task.component_id && task.component && (
                <div style={{ marginTop: 14, paddingTop: 14, borderTop: '1px solid var(--ts-border)' }}>
                    <span className="ts-label">{t('component_trans_key')}</span>
                    <div className="ts-part__actions" style={{ marginTop: 4 }}>
                        <span className="ts-value">{task.component.code}</span>
                        <a
                            className="ts-btn ts-btn--sm ts-btn--icon"
                            href={`/products/${task.component_id}`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <i className="fa fa-eye" />
                        </a>
                        {task.component.drawing_file && (
                            <a
                                className="ts-btn ts-btn--sm ts-btn--icon"
                                href={`/drawing/${task.component.drawing_file}`}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <i className="fa fa-file" />
                            </a>
                        )}
                    </div>
                </div>
            )}
        </Card>
    );
}

// ---------------------------------------------------------------------------
// ConsumedBatches — lots (coulées) sortis du stock pour cette tâche
// ---------------------------------------------------------------------------
export function ConsumedBatches({ batches, trans }) {
    const t = (key) => trans?.[key] ?? key;
    if (!batches || batches.length === 0) return null;

    return (
        <div className="mt-2">
            <div className="small fw-semibold text-body-secondary mb-1">{t('consumed_batches_trans_key')}</div>
            <ul className="list-unstyled small mb-0">
                {batches.map((b) => (
                    <li key={b.id} className="d-flex flex-wrap align-items-center gap-1 mb-1">
                        {b.url ? <a href={b.url}>{b.code}</a> : <span>{b.code}</span>}
                        {b.heat_number && (
                            <span className="badge text-bg-secondary">{t('heat_trans_key')} {b.heat_number}</span>
                        )}
                        {b.certificate_type && <span className="badge text-bg-info">{b.certificate_type}</span>}
                        <span className="text-body-secondary ms-auto">× {b.qty}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

// ---------------------------------------------------------------------------
// StockWithdrawalCard — only when the task consumes a component
// ---------------------------------------------------------------------------
function StockWithdrawalCard({ task, apiBase, onReload, trans, cutDeclarationUrl = '' }) {
    const t = (key) => trans?.[key] ?? key;
    const [qty, setQty] = useState(0);
    const [busy, setBusy] = useState(false);
    const [remnant, setRemnant] = useState({ x_size: '', y_size: '' });
    const [error, setError] = useState(null);
    // Résultat de la dernière sortie : tout sorti (vert) ou stock insuffisant (orange).
    const [notice, setNotice] = useState(null);
    const r = task.reservation;
    // Composant au format tôle : la chute peut être remise en stock.
    const isSheet = task.component?.x_size > 0 && task.component?.y_size > 0;
    // Barre / tube : longueur seule, le serveur reprend le profil de l'article.
    const isBar = !!task.component?.is_bar;

    async function handleSubmit(e) {
        e.preventDefault();
        if (qty <= 0) return;
        setBusy(true);
        setError(null);
        setNotice(null);
        try {
            const body = { qty, component_id: task.component_id };
            if (isSheet && (remnant.x_size !== '' || remnant.y_size !== '')) {
                body.remnants = [remnant];
            }
            const res = await apiFetch(`${apiBase}/${task.id}/good-qty-stock`, 'POST', body);
            if (res?.message) {
                setNotice({ text: res.message, tone: res.negative_stock ? 'warning' : 'success' });
            }
            setQty(0);
            setRemnant({ x_size: '', y_size: '' });
            onReload();
        } catch (err) {
            setError(err?.message ?? 'Error');
        } finally {
            setBusy(false);
        }
    }

    return (
        <Card title={<>{t('remove_from_stock_trans_key')}<GuideHelp guide="atelier" section="sortir-la-matiere-du-stock" /></>}>
            {r && (
                <div className="ts-badges">
                    <Pill>{L.requested ?? 'Demandé'} {r.requested}</Pill>
                    <Pill tone="accent">{L.reserved ?? 'Réservé'} {r.reserved}</Pill>
                    {r.missing > 0 && <Pill tone="danger">{L.missing ?? 'Manque'} {r.missing}</Pill>}
                </div>
            )}
            <form onSubmit={handleSubmit}>
                <div className="ts-field">
                    <input
                        type="number"
                        className="ts-input"
                        min="0"
                        value={qty}
                        onChange={(e) => setQty(Number(e.target.value))}
                    />
                    <button type="submit" className="ts-btn ts-btn--primary" disabled={busy || qty <= 0}>
                        Set
                    </button>
                </div>
                {isSheet && (
                    <div className="mt-2">
                        <div className="small text-body-secondary mb-1">{t('task_remnant_trans_key')}</div>
                        {isBar ? (
                            <div className="ts-field">
                                <input
                                    type="number"
                                    className="ts-input"
                                    min="0"
                                    step="any"
                                    placeholder={t('task_remnant_length_trans_key')}
                                    aria-label={t('task_remnant_length_trans_key')}
                                    title={t('task_remnant_hint_bar_trans_key')}
                                    value={remnant.x_size}
                                    onChange={(e) => setRemnant({ ...remnant, x_size: e.target.value })}
                                />
                                <span className="align-self-center">mm</span>
                            </div>
                        ) : (
                            <div className="ts-field">
                                <input
                                    type="number"
                                    className="ts-input"
                                    min="0"
                                    step="any"
                                    placeholder="X"
                                    aria-label="X"
                                    title={t('task_remnant_hint_trans_key')}
                                    value={remnant.x_size}
                                    onChange={(e) => setRemnant({ ...remnant, x_size: e.target.value })}
                                />
                                <span className="align-self-center">×</span>
                                <input
                                    type="number"
                                    className="ts-input"
                                    min="0"
                                    step="any"
                                    placeholder="Y"
                                    aria-label="Y"
                                    title={t('task_remnant_hint_trans_key')}
                                    value={remnant.y_size}
                                    onChange={(e) => setRemnant({ ...remnant, y_size: e.target.value })}
                                />
                            </div>
                        )}
                    </div>
                )}
                {isSheet && cutDeclarationUrl && (
                    <a className="ts-btn mt-2 d-inline-block text-decoration-none" href={`${cutDeclarationUrl}?task=${task.id}`}>
                        <i className="fas fa-cut me-1" />{t('cut_declaration_link_trans_key')}
                    </a>
                )}
                {error && <div className="text-danger small mt-1" role="alert">{error}</div>}
                {notice && (
                    <div className={`text-${notice.tone === 'warning' ? 'warning-emphasis' : 'success'} small mt-1`} role="status">
                        {notice.text}
                    </div>
                )}
            </form>
            <ConsumedBatches batches={task.consumed_batches} trans={trans} />
        </Card>
    );
}

// ---------------------------------------------------------------------------
// PlanningCard — end date + resource, merged into one panel
// ---------------------------------------------------------------------------
function PlanningCard({ task, apiBase, onReload, trans }) {
    const t = (key) => trans?.[key] ?? key;
    const [endDate, setEndDate] = useState(task.end_date ?? '');
    const [notRecalculate, setNotRecalculate] = useState(task.not_recalculate ?? false);
    const [dateBusy, setDateBusy] = useState(false);

    const [resourceId, setResourceId] = useState(task.selected_resource_id ?? '');
    const [laborResourceId, setLaborResourceId] = useState(task.selected_labor_resource_id ?? '');
    const [userforcedResource, setUserforcedResource] = useState(task.userforced_resource ?? false);
    const [resBusy, setResBusy] = useState(false);
    const [laborBusy, setLaborBusy] = useState(false);

    async function submitDate(e) {
        e.preventDefault();
        if (!endDate) return;
        setDateBusy(true);
        try {
            await apiFetch(`${apiBase}/${task.id}/date`, 'PUT', {
                end_date: endDate,
                not_recalculate: notRecalculate,
            });
            onReload();
        } finally {
            setDateBusy(false);
        }
    }

    async function submitResource(e) {
        e.preventDefault();
        if (!resourceId) return;
        setResBusy(true);
        try {
            await apiFetch(`${apiBase}/${task.id}/resource`, 'PUT', { resource_id: resourceId });
            setUserforcedResource(true);
            onReload();
        } finally {
            setResBusy(false);
        }
    }

    // Même endpoint : le rôle (machine / main-d'œuvre) est déduit côté serveur
    // de la nature de la ressource, l'affectation machine reste en place.
    async function submitLaborResource(e) {
        e.preventDefault();
        if (!laborResourceId) return;
        setLaborBusy(true);
        try {
            await apiFetch(`${apiBase}/${task.id}/resource`, 'PUT', { resource_id: laborResourceId });
            onReload();
        } finally {
            setLaborBusy(false);
        }
    }

    return (
        <Card title={t('scheduling_trans_key')}>
            <div className="ts-stack">
                <div>
                    <span className="ts-label">{t('end_date_trans_key')}</span>
                    <span className="ts-value">
                        {task.formatted_end_date !== 'NULL' ? task.formatted_end_date : '—'}
                    </span>
                </div>

                <form onSubmit={submitDate}>
                    <div className="ts-field">
                        <input
                            type="datetime-local"
                            className="ts-input"
                            value={endDate}
                            onChange={(e) => setEndDate(e.target.value)}
                        />
                        <button type="submit" className="ts-btn" disabled={dateBusy || !endDate}>
                            Set
                        </button>
                    </div>
                    <label className="ts-check" style={{ marginTop: 8 }}>
                        <input
                            type="checkbox"
                            checked={notRecalculate}
                            onChange={(e) => setNotRecalculate(e.target.checked)}
                        />
                        {L.do_not_recompute ?? 'Ne pas recalculer'}
                    </label>
                </form>

                <form onSubmit={submitResource} style={{ borderTop: '1px solid var(--ts-border)', paddingTop: 12 }}>
                    <span className="ts-label">{t('ressource_trans_key')}</span>
                    <div className="ts-field">
                        <select
                            className="ts-select"
                            value={resourceId}
                            onChange={(e) => setResourceId(e.target.value)}
                        >
                            <option value="">— {t('select_ressource_trans_key')} —</option>
                            {task.service_resources?.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.label}
                                </option>
                            ))}
                        </select>
                        <button type="submit" className="ts-btn" disabled={resBusy || !resourceId}>
                            Set
                        </button>
                    </div>
                    {userforcedResource && (
                        <span className="ts-muted" style={{ fontSize: 12, display: 'block', marginTop: 6 }}>
                            <i className="fas fa-user-lock me-1" />
                            {t('user_choise_trans_key')}
                        </span>
                    )}
                </form>

                {task.service_labor_resources?.length > 0 && (
                    <form onSubmit={submitLaborResource} style={{ borderTop: '1px solid var(--ts-border)', paddingTop: 12 }}>
                        <span className="ts-label">{t('labor_resource_trans_key')}</span>
                        <div className="ts-field">
                            <select
                                className="ts-select"
                                value={laborResourceId}
                                onChange={(e) => setLaborResourceId(e.target.value)}
                            >
                                <option value="">— {t('select_ressource_trans_key')} —</option>
                                {task.service_labor_resources.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.label}
                                    </option>
                                ))}
                            </select>
                            <button type="submit" className="ts-btn" disabled={laborBusy || !laborResourceId}>
                                Set
                            </button>
                        </div>
                    </form>
                )}
            </div>
        </Card>
    );
}

// ---------------------------------------------------------------------------
// QualityCard — non conformity + Andon alert
// ---------------------------------------------------------------------------
function QualityCard({ task, apiBase, andonStoreUrl, ncCreateUrl, trans }) {
    const t = (key) => trans?.[key] ?? key;
    const [showAndon, setShowAndon] = useState(false);
    const [andonType, setAndonType] = useState('');
    const [andonMessage, setAndonMessage] = useState('');

    async function handleCreateNc() {
        const result = await apiFetch(`${apiBase}/${task.id}/nc`, 'POST');
        if (result.redirect_url) window.location.href = result.redirect_url;
    }

    return (
        <Card title={t('quality_trans_key')}>
            <div className="ts-part__actions" style={{ marginTop: 0 }}>
                {/* Atelier : formulaire de déclaration (quantité, défaut, photos) ; bureau : NC vide puis liste qualité. */}
                {ncCreateUrl ? (
                    <a className="ts-btn ts-btn--sm" href={ncCreateUrl.replace('__ID__', task.id)}>
                        <i className="fas fa-exclamation-triangle" />
                        {t('new_non_conformitie_trans_key')}
                    </a>
                ) : (
                    <button type="button" className="ts-btn ts-btn--sm" onClick={handleCreateNc}>
                        <i className="fas fa-exclamation-triangle" />
                        {t('new_non_conformitie_trans_key')}
                    </button>
                )}
                <button type="button" className="ts-btn ts-btn--sm" onClick={() => setShowAndon(!showAndon)}>
                    <i className="fas fa-bell" />
                    {L.andon_alert ?? 'Alerte Andon'}
                </button>
            </div>

            {showAndon && (
                <form action={andonStoreUrl} method="POST" style={{ marginTop: 12 }}>
                    <input type="hidden" name="_token" value={csrfToken()} />
                    <input type="hidden" name="task_id" value={task.id} />
                    <input type="hidden" name="resource_id" value={task.selected_resource_id ?? ''} />
                    <div className="ts-stack">
                        <div>
                            <span className="ts-label">{L.alert_type ?? 'Type d\'alerte'}</span>
                            <input
                                type="text"
                                className="ts-input"
                                name="type"
                                value={andonType}
                                onChange={(e) => setAndonType(e.target.value)}
                                required
                            />
                        </div>
                        <div>
                            <span className="ts-label">{L.description ?? 'Description'}</span>
                            <textarea
                                className="ts-input"
                                name="description"
                                rows={2}
                                value={andonMessage}
                                onChange={(e) => setAndonMessage(e.target.value)}
                                required
                            />
                        </div>
                        <button type="submit" className="ts-btn ts-btn--primary">
                            {L.add_alert ?? 'Ajouter l\'alerte'}
                        </button>
                    </div>
                </form>
            )}
        </Card>
    );
}

// ---------------------------------------------------------------------------
// TaskDetail — two-column layout: work area + context rail
// ---------------------------------------------------------------------------
function TaskDetail({
    task,
    apiBase,
    andonStoreUrl,
    purchasesRequestUrl,
    productionSheetUrl,
    ncCreateUrl,
    cutDeclarationUrl,
    workshop,
    onNavigate,
    onRefresh,
    onInspectionSummary,
    trans,
    fileTrans,
    searchSlot,
}) {
    const t = (key) => trans?.[key] ?? key;
    const [tab, setTab] = useState('activity');
    const reload = () => onRefresh(task.id);
    const showTimes = task.service?.type === 1 && !task.times_hidden;
    // Article avec plan de contrôle validé : les cotes restent sous les yeux, onglet Contrôle d'abord.
    const inspection = task.inspection;
    const [stage, setStage] = useState(inspection ? 'control' : 'drawing');
    const faiWarning = inspection && inspection.is_fai && inspection.fai_pending && !inspection.closed
        ? inspection.labels?.fai_warning
        : null;

    // Tâche de devis (ou de gamme d'article) : ni ligne de commande directe, ni
    // ligne racine remontée par les sous-ensembles.
    if (!task.order_lines_id && !task.root_order_line_id) {
        return (
            <>
                <div className="ts-topbar">{searchSlot}</div>
                <div className="ts-alert">{t('quote_task_trans_key')}</div>
            </>
        );
    }

    return (
        <>
            <TaskHeader task={task} onNavigate={onNavigate} trans={trans} searchSlot={searchSlot} />

            <div className="ts-metrics">
                {showTimes && (
                    <Metric tone="accent" value={task.total_log_time} unit="h" label={t('total_time_trans_key')} />
                )}
                <Metric tone="ok" value={task.total_log_good_qt} label={t('finish_part_qty_trans_key')} />
                <Metric tone="danger" value={task.total_log_bad_qt} label={t('bad_part_qty_trans_key')} />
                <Metric value={task.total_net_good_qt} label={t('net_production_qty_trans_key')} />
                {showTimes && <Metric tone="warn" value={task.trs} unit="%" label={t('trs_trans_key')} />}
            </div>

            <div className="ts-shop">
                {/* Rail gauche — actions opérateur, reste visible au scroll */}
                <aside className="ts-shop__rail ts-shop__rail--actions">
                    <Card title={t('task_detail_trans_key')} tight>
                        <RunControls
                            task={task}
                            apiBase={apiBase}
                            onReload={reload}
                            trans={trans}
                            purchasesRequestUrl={purchasesRequestUrl}
                            stack
                        />
                    </Card>

                    <PhaseReleaseCard task={task} apiBase={apiBase} onReload={reload} />

                    <WeldingCard task={task} />

                    <Card title={t('qty_trans_key')} tight>
                        <div className="ts-declare ts-declare--stack">
                            <QtyDeclare
                                label={t('good_rejected_trans_key')}
                                endpoint="good-qty"
                                tone="ok"
                                sign="+"
                                task={task}
                                apiBase={apiBase}
                                onReload={reload}
                                confirmMessage={faiWarning}
                            />
                            <QtyDeclare
                                label={t('quantity_rejected_trans_key')}
                                endpoint="bad-qty"
                                tone="danger"
                                sign="−"
                                task={task}
                                apiBase={apiBase}
                                onReload={reload}
                            />
                        </div>
                    </Card>

                    <QualityCard task={task} apiBase={apiBase} andonStoreUrl={andonStoreUrl} ncCreateUrl={ncCreateUrl} trans={trans} />
                </aside>

                {/* Centre — le plan */}
                <div className="ts-shop__stage">
                    {inspection && (
                        <div className="ts-tabs mb-2">
                            <button type="button" className={`ts-tab${stage === 'drawing' ? ' is-active' : ''}`} onClick={() => setStage('drawing')}>
                                <i className="fas fa-drafting-compass me-1" />{t('drawing_trans_key')}
                            </button>
                            <button type="button" className={`ts-tab${stage === 'control' ? ' is-active' : ''}`} onClick={() => setStage('control')}>
                                <i className="fas fa-ruler-combined me-1" />{inspection.labels?.tab ?? 'Contrôle'}
                                {inspection.required != null && (
                                    <span className={`badge ms-2 ${inspection.nok > 0 ? 'text-bg-danger' : inspection.done >= inspection.required ? 'text-bg-success' : 'text-bg-secondary'}`}>
                                        {inspection.done}/{inspection.required}
                                    </span>
                                )}
                                {faiWarning && <span className="badge text-bg-warning ms-1">FAI</span>}
                            </button>
                        </div>
                    )}
                    {stage === 'control' && inspection ? (
                        <section className="ts-card">
                            <Suspense fallback={<div className="ts-stage__empty"><i className="fas fa-spinner fa-spin" /></div>}>
                                <TaskInspection key={task.id} baseUrl={`${apiBase}/${task.id}/inspection`} onSummary={onInspectionSummary} />
                            </Suspense>
                        </section>
                    ) : (
                        <DocumentStage documents={task.documents ?? []} fileTrans={fileTrans} trans={trans} />
                    )}
                </div>

                {/* Rail droit — contexte */}
                <aside className="ts-shop__rail ts-shop__rail--info">
                    <PartCard task={task} trans={trans} productionSheetUrl={productionSheetUrl} workshop={workshop} />

                    {task.component_id && (
                        <StockWithdrawalCard task={task} apiBase={apiBase} onReload={reload} trans={trans} cutDeclarationUrl={cutDeclarationUrl} />
                    )}

                    <PlanningCard task={task} apiBase={apiBase} onReload={reload} trans={trans} />

                    <section className="ts-card">
                        <header className="ts-card__head">
                            <div className="ts-tabs">
                                <button
                                    type="button"
                                    className={`ts-tab${tab === 'activity' ? ' is-active' : ''}`}
                                    onClick={() => setTab('activity')}
                                >
                                    {t('logs_activity_trans_key')}
                                </button>
                                <button
                                    type="button"
                                    className={`ts-tab${tab === 'specs' ? ' is-active' : ''}`}
                                    onClick={() => setTab('specs')}
                                >
                                    {t('informations_trans_key')}
                                </button>
                            </div>
                        </header>
                        <div className="ts-card__body">
                            {tab === 'activity' ? (
                                <ActivityFeed timeline={task.timeline ?? []} trans={trans} />
                            ) : (
                                <div className="ts-specs">
                                    <Spec label={t('statu_trans_key')} value={task.status?.title} />
                                    <Spec label={t('qty_trans_key')} value={task.order_qty} />
                                    {/* Ni coût, ni prix, ni marge à l'atelier. */}
                                    {showTimes && (
                                        <>
                                            <Spec label={t('setting_time_trans_key')} value={timeValue(task.seting_time)} unit={timeUnitSuffix()} />
                                            <Spec label={t('unit_time_trans_key')} value={timeValue(task.unit_time)} unit={timeUnitSuffix()} />
                                            <Spec label={t('total_time_trans_key')} value={timeValue(task.total_time)} unit={timeUnitSuffix()} />
                                            <Spec label={t('trs_trans_key')} value={task.trs} unit=" %" />
                                        </>
                                    )}
                                    {!task.times_hidden && <Spec label={t('progress_trans_key')} value={task.progress} unit=" %" />}
                                </div>
                            )}
                        </div>
                    </section>
                </aside>
            </div>
        </>
    );
}

// ---------------------------------------------------------------------------
// Root component
// ---------------------------------------------------------------------------
export default function TaskStatuApp({
    kpi,
    userProductivity,
    resourceHours,
    initialTaskId,
    pageTitle,
    baseStatuUrl,
    apiBaseUrl,
    andonStoreUrl,
    purchasesRequestUrl,
    productionSheetUrl = '',
    ncCreateUrl = '',
    cutDeclarationUrl = '',
    workshop = false,
    trans,
    fileTrans,
}) {
    L = trans?.ui ?? {};
    const [search, setSearch] = useState(initialTaskId ? String(initialTaskId) : '');
    const [task, setTask] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const t = (key) => trans?.[key] ?? key;

    function loadTask(id) {
        if (!id) return;
        setLoading(true);
        setError(null);
        apiFetch(`${apiBaseUrl}/${id}`)
            .then((data) => {
                setTask(data);
                setSearch(String(id));
            })
            .catch(() => setError(fmt(L.task_not_found ?? 'Tâche #:id introuvable.', { id })))
            .finally(() => setLoading(false));
    }

    useEffect(() => {
        if (initialTaskId) loadTask(initialTaskId);
    }, []);

    function handleSearch(e) {
        e.preventDefault();
        const value = search.trim();
        if (!value) return;

        // N° de tâche saisi au clavier ou ancien code-barres : ouverture directe.
        if (/^\d+$/.test(value)) {
            const id = parseInt(value, 10);
            window.history.pushState({}, '', `${baseStatuUrl}/${id}`);
            loadTask(id);
            return;
        }

        // Code de scan N2P:{of}*{ligne}*{op}*{seq} (fiche suiveuse) : le serveur
        // retrouve la tâche, l'écran l'ouvre comme une saisie de n°.
        setLoading(true);
        setError(null);
        apiFetch(`${apiBaseUrl}/resolve?code=${encodeURIComponent(value)}`)
            .then(({ id }) => {
                window.history.pushState({}, '', `${baseStatuUrl}/${id}`);
                loadTask(id);
            })
            .catch((err) => {
                setError(err?.message ?? value);
                setLoading(false);
            });
    }

    function handleNavigate(id) {
        window.history.pushState({}, '', `${baseStatuUrl}/${id}`);
        loadTask(id);
    }

    // Après une déclaration (quantités, play/pause, date…) : relit la tâche sans
    // repasser par le spinner, pour ne pas démonter l'écran (plan, onglet, défilement).
    function refreshTask(id) {
        return apiFetch(`${apiBaseUrl}/${id}`)
            .then((data) => setTask(data))
            .catch(() => {});
    }

    // Rendu une seule fois puis placé soit dans l'en-tête de tâche (mode compact),
    // soit en pleine largeur sur l'écran d'accueil KPI.
    const searchForm = (inline) => (
        <form className={`ts-search${inline ? ' ts-search--inline' : ''}`} onSubmit={handleSearch}>
            <input
                type="text"
                autoComplete="off"
                className="ts-input"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder={t('search_task_trans_key')}
            />
            <button type="submit" className="ts-btn ts-btn--primary" disabled={!search.trim()}>
                <i className="fas fa-search" />
            </button>
        </form>
    );

    const detailReady = !loading && task && !error;

    return (
        <div>
            {!detailReady && (
                <div className="ts-topbar">
                    {pageTitle && <h1 className="ts-title">{pageTitle}</h1>}
                    {searchForm(true)}
                </div>
            )}

            {loading && (
                <div className="ts-spinner">
                    <i className="fas fa-spinner fa-spin fa-2x" />
                </div>
            )}

            {error && <div className="ts-alert ts-alert--warn">{error}</div>}

            {!loading && !task && !error && (
                <KpiDashboard
                    kpi={kpi}
                    userProductivity={userProductivity}
                    resourceHours={resourceHours}
                    trans={trans}
                />
            )}

            {detailReady && (
                <TaskDetail
                    task={task}
                    apiBase={apiBaseUrl}
                    andonStoreUrl={andonStoreUrl}
                    purchasesRequestUrl={purchasesRequestUrl}
                    productionSheetUrl={productionSheetUrl}
                    ncCreateUrl={ncCreateUrl}
                    cutDeclarationUrl={cutDeclarationUrl}
                    workshop={workshop}
                    onNavigate={handleNavigate}
                    onRefresh={refreshTask}
                    onInspectionSummary={(summary) => summary && setTask((current) => ({ ...current, inspection: { ...current.inspection, ...summary } }))}
                    trans={trans}
                    fileTrans={fileTrans}
                    searchSlot={searchForm(true)}
                />
            )}
        </div>
    );
}
