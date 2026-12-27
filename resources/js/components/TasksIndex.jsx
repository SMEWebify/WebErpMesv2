import React, { useState, useMemo, useRef, useEffect } from 'react';
import { formatQty } from '../utils';
import { DataTable, StatusFilter } from './table';
import { formatDuration } from '../lib/duration.js';

// Textes de l'écran (resources/lang/*/production_ui.php), posés par le composant principal
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

const today = new Date().toISOString().split('T')[0];

const STATUS_COLORS = {
    'Open':        'info',
    'In Progress': 'warning',
    'Pending':     'secondary',
    'Supplied':    'primary',
    'Finished':    'success',
};

function statusColor(title) {
    return STATUS_COLORS[title] ?? 'secondary';
}

function endDateClass(task) {
    if (task.type != 1 && task.type != 7) return 'bg-info';
    const date = task.formatted_end_date;
    if (!date || date === 'NULL') return '';
    if (today > date) return 'bg-danger';
    if (today === date) return 'text-bg-orange';
    return 'bg-primary';
}

const LS_COL_ORDER   = 'tasks_table_col_order';
const LS_HIDDEN_COLS = 'tasks_table_hidden_cols';

const orderButton = (id, code) => (
    <a href={`/orders/${id}`} className="btn btn-sm btn-outline-secondary">{code}</a>
);

function orderCode(task) {
    if (task.sub_assembly?.order_lines_id) return task.sub_assembly.order_lines?.order?.code;
    return task.order_lines?.order?.code;
}

function orderLabel(task) {
    return task.sub_assembly?.child?.label ?? task.order_lines?.label ?? '';
}

function endDateText(task) {
    if (task.type != 1 && task.type != 7) return task.service?.label;
    return task.formatted_end_date === 'NULL' ? '' : task.formatted_end_date;
}

// ---------------------------------------------------------------------------
// Column definitions (clés = celles enregistrées dans le navigateur)
// ---------------------------------------------------------------------------

function taskColumns(t) {
    return [
        {
            key: 'order', label: t('order_trans_key'), sortable: 'order_lines_id', sortIconSize: 'sm',
            render: (task) => {
                if (task.sub_assembly?.order_lines_id) {
                    return orderButton(task.sub_assembly.order_lines?.orders_id, task.sub_assembly.order_lines?.order?.code);
                }
                if (task.order_lines) return orderButton(task.order_lines.orders_id, task.order_lines.order?.code);
                return <span className="badge text-bg-secondary">{t('generic_trans_key')}</span>;
            },
            mobile: 'subtitle', mobileOrder: 1,
            mobileRender: (task) => orderCode(task) ?? t('generic_trans_key'),
        },
        {
            key: 'qty', label: t('qty_trans_key'),
            render: (task) => {
                if (task.sub_assembly) return `${formatQty(task.sub_assembly.qty)} ×`;
                if (task.order_lines)  return `${formatQty(task.order_lines.qty)} × ${formatQty(task.qty)}`;
                return '';
            },
        },
        {
            key: 'order_label', label: `${t('order_trans_key')} ${t('label_trans_key')}`,
            render: (task) => {
                if (task.sub_assembly) return <><i className="fas fa-code-branch me-1" />{task.sub_assembly.child?.label}</>;
                if (task.order_lines)  return task.order_lines.label;
                return '';
            },
            filter: 'text', filterValue: orderLabel,
            mobile: 'subtitle', mobileOrder: 2, mobileRender: (task) => orderLabel(task) || null,
        },
        {
            key: 'label', label: t('label_trans_key'), sortable: true, sortIconSize: 'sm',
            render: (task) => (
                <>
                    <span className="text-muted small">#{task.id}</span>
                    {' — '}
                    {task.release_blocked && (
                        <i className="fas fa-lock text-warning me-1" title={t('release_blocked')} aria-label={t('release_blocked')} />
                    )}
                    {task.label}
                    {task.component_id && <span className="text-muted"> — {task.component?.label}</span>}
                </>
            ),
            filter: 'text', filterValue: (task) => task.label,
            mobile: 'title', mobileRender: (task) => `#${task.id} — ${task.label ?? ''}`,
        },
        {
            key: 'product', label: t('product_trans_key'), align: 'center',
            render: (task) =>
                task.component_id
                    ? <a href={`/products/${task.component_id}`} className="btn btn-sm btn-info"><i className="fas fa-eye" /></a>
                    : null,
            cellClass: (task) => (task.component_id ? `bg-${task.component?.stock_color} color-palette` : ''),
        },
        {
            key: 'service', label: t('service_trans_key'), sortable: 'methods_services_id', sortIconSize: 'sm',
            render: (task) => {
                if (!task.service) return null;
                const style = task.service.color ? { backgroundColor: task.service.color } : {};
                return (
                    <span style={style}>
                        {task.service.picture ? (
                            <span
                                data-bs-toggle="tooltip"
                                data-bs-html="true"
                                title={`<img alt='Service' class='profile-user-img img-fluid rounded-circle' src='/storage/images/methods/${task.service.picture}'>`}
                            >
                                {task.service.label}
                            </span>
                        ) : task.service.label}
                    </span>
                );
            },
            cellStyle: (task) => (task.service?.color ? { backgroundColor: task.service.color } : {}),
            mobile: 'subtitle', mobileOrder: 3, mobileRender: (task) => task.service?.label ?? null,
        },
        {
            key: 'resources', label: t('ressource_trans_key'),
            render: (task) => (
                <ul className="list-unstyled mb-0">
                    {task.resources?.map((r) => (
                        <li key={r.id}>
                            {r.picture ? (
                                <span
                                    data-bs-toggle="tooltip"
                                    data-bs-html="true"
                                    title={`<img alt='Ressource' class='profile-user-img' src='/images/ressources/${r.picture}'>`}
                                >
                                    {r.label}
                                </span>
                            ) : r.label}
                        </li>
                    ))}
                </ul>
            ),
        },
        {
            key: 'quality_required', label: t('qty_trans_key'), sortable: true, sortIconSize: 'sm', align: 'right',
            render: (task) => Number(task.quality_required ?? 0).toLocaleString('fr-FR', { maximumFractionDigits: 0 }),
        },
        {
            key: 'seting_time', label: t('setting_time_trans_key'), sortable: true, sortIconSize: 'sm', align: 'right',
            render: (task) => formatDuration(task.seting_time ?? 0, { hoursDecimals: 2 }),
        },
        {
            key: 'unit_time', label: t('unit_time_trans_key'), sortable: true, sortIconSize: 'sm', align: 'right',
            render: (task) => formatDuration(task.unit_time ?? 0, { hoursDecimals: 2 }),
        },
        {
            key: 'total_time', label: t('total_time_trans_key'), sortable: true, sortIconSize: 'sm', align: 'right',
            render: (task) => formatDuration(task.total_time ?? 0, { hoursDecimals: 2 }),
        },
        {
            key: 'progress', label: t('progress_trans_key'), sortable: true, sortIconSize: 'sm',
            render: (task) => <ProgressBar value={task.progress} />,
        },
        {
            key: 'status', label: t('status_trans_key'), sortable: 'status_id', sortIconSize: 'sm',
            render: (task) => (
                <span className={`badge text-bg-${statusColor(task.status?.title ?? '')}`}>
                    {task.status?.title}
                </span>
            ),
            mobile: 'badge',
        },
        {
            key: 'end_date', label: t('end_date_trans_key'), sortable: 'formatted_end_date', sortIconSize: 'sm',
            render: endDateText,
            cellClass: (task) => `${endDateClass(task)} color-palette`,
            filter: 'date', filterValue: (task) => task.formatted_end_date,
            mobile: 'subtitle', mobileOrder: 4, mobileRender: (task) => endDateText(task) || null,
        },
    ];
}

// ---------------------------------------------------------------------------
// Sub-components
// ---------------------------------------------------------------------------

function ProgressBar({ value }) {
    const pct = Math.min(Math.max(value ?? 0, 0), 100);
    return (
        <div className="progress progress-sm" style={{ minWidth: 60 }}>
            <div
                className="progress-bar text-bg-teal progress-bar-striped progress-bar-animated"
                role="progressbar"
                style={{ width: `${pct}%` }}
            >
                <span>{pct}%</span>
            </div>
        </div>
    );
}

// Boutons de statut : les statuts de tâche viennent de la base (id, titre), la couleur
// est déduite du titre.
function statusFilterConfig(statuses) {
    return Object.fromEntries(statuses.map((s) => [s.id, { badge: `text-bg-${statusColor(s.title)}`, label: s.title }]));
}

// ---------------------------------------------------------------------------
// TasksTable — tableau commun (DataTable) + infobulles d'images
// ---------------------------------------------------------------------------

function TasksTable({ tasks, sortField, sortAsc, onSort, t }) {
    const wrapperRef = useRef(null);

    // Bootstrap vient du bundle chargé par AdminLTE (window.bootstrap) : l'importer
    // depuis npm embarquerait un second exemplaire et ses écouteurs globaux.
    // Infobulle déléguée : couvre aussi les lignes affichées après un filtre de colonne.
    useEffect(() => {
        const Tooltip = window.bootstrap?.Tooltip;
        if (!wrapperRef.current || !Tooltip) return undefined;
        const tip = new Tooltip(wrapperRef.current, { selector: '[data-bs-toggle="tooltip"]' });
        return () => tip.dispose();
    }, []);

    return (
        <div ref={wrapperRef}>
            <DataTable
                rows={tasks}
                columns={taskColumns(t)}
                trans={{ sort_by: L.sort_by, sort_asc: L.sort_asc, sort_desc: L.sort_desc }}
                sortField={sortField}
                sortAsc={sortAsc}
                onSort={onSort}
                storage={{ order: LS_COL_ORDER, hidden: LS_HIDDEN_COLS }}
                unsortableIcon={false}
                unsortableCursor="grab"
                actionsColumn={false}
                chipsClassName="mb-2 d-flex flex-wrap px-3"
                emptyText={t('no_data_trans_key')}
                rowHref={(task) => `/production/Task/Statu/Id/${task.id}`}
            />
        </div>
    );
}

// ---------------------------------------------------------------------------
// TasksIndex — toolbar + table
// ---------------------------------------------------------------------------

export default function TasksIndex({
    tasks: initialTasks,
    services,
    statuses,
    resources,
    defaultStatusIds,
    trans,
}) {
    L = trans?.ui ?? {};
    const [serviceId,        setServiceId]        = useState('');
    const [selectedStatuses, setSelectedStatuses] = useState(defaultStatusIds ?? []);
    const [resourceId,       setResourceId]       = useState('');
    const [showGeneric,      setShowGeneric]       = useState(false);
    const [sortField,        setSortField]         = useState('formatted_end_date');
    const [sortAsc,          setSortAsc]           = useState(true);

    const t = (key) => trans?.[key] ?? key;

    function handleSort(field) {
        if (sortField === field) {
            setSortAsc(!sortAsc);
        } else {
            setSortField(field);
            setSortAsc(true);
        }
    }

    const filtered = useMemo(() => {
        let list = initialTasks;

        // Hide tasks not linked to any order unless "show generic" is on
        if (!showGeneric) {
            list = list.filter(
                (task) =>
                    (task.sub_assembly_id && task.sub_assembly?.order_lines_id) ||
                    task.order_lines_id
            );
        }

        if (serviceId) {
            list = list.filter((task) => String(task.methods_services_id) === String(serviceId));
        }

        if (selectedStatuses.length > 0) {
            list = list.filter((task) => selectedStatuses.includes(task.status_id));
        }

        if (resourceId) {
            list = list.filter((task) =>
                task.resources?.some((r) => String(r.id) === String(resourceId))
            );
        }

        list = [...list].sort((a, b) => {
            const aVal = a[sortField] ?? '';
            const bVal = b[sortField] ?? '';
            if (aVal < bVal) return sortAsc ? -1 : 1;
            if (aVal > bVal) return sortAsc ? 1 : -1;
            return 0;
        });

        return list;
    }, [initialTasks, serviceId, selectedStatuses, resourceId, showGeneric, sortField, sortAsc]);

    return (
        <div className="card mb-3">
            {/* ── Toolbar ── */}
            <div className="card-body pb-2 pt-3">
                <div className="d-flex flex-wrap align-items-center mb-2" style={{ gap: '0.5rem' }}>

                    {/* Service */}
                    <select
                        className="form-select form-select-sm flex-shrink-0"
                        style={{ width: 160 }}
                        value={serviceId}
                        onChange={(e) => setServiceId(e.target.value)}
                    >
                        <option value="">— {t('service_trans_key')} —</option>
                        {services.map((s) => (
                            <option key={s.id} value={s.id}>{s.label}</option>
                        ))}
                    </select>

                    {/* Resource */}
                    <select
                        className="form-select form-select-sm flex-shrink-0"
                        style={{ width: 160 }}
                        value={resourceId}
                        onChange={(e) => setResourceId(e.target.value)}
                    >
                        <option value="">— {t('ressource_trans_key')} —</option>
                        {resources.map((r) => (
                            <option key={r.id} value={r.id}>{r.label}</option>
                        ))}
                    </select>

                    {/* Status buttons */}
                    <StatusFilter
                        config={statusFilterConfig(statuses)}
                        ids={statuses.map((s) => s.id)}
                        selected={selectedStatuses}
                        onChange={setSelectedStatuses}
                        allowEmpty={false}
                        trans={{}}
                        buttonType="button"
                    />

                    {/* Spacer */}
                    <div className="flex-grow-1" />

                    {/* Show generic toggle */}
                    <button
                        type="button"
                        className={`btn btn-sm flex-shrink-0 ${showGeneric ? 'btn-warning' : 'btn-outline-secondary'}`}
                        onClick={() => setShowGeneric(!showGeneric)}
                    >
                        <i className="fas fa-layer-group me-1" />
                        {t('show_generic_task_trans_key')}
                    </button>

                    {/* Result count */}
                    <span className="badge text-bg-secondary flex-shrink-0">{filtered.length}</span>
                </div>
            </div>

            {/* ── Table ── */}
            <TasksTable
                tasks={filtered}
                sortField={sortField}
                sortAsc={sortAsc}
                onSort={handleSort}
                t={t}
            />
        </div>
    );
}
