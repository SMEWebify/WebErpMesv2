import React from 'react';
import { formatQty } from '../../utils';
import { formatDuration } from '../../lib/duration.js';

// Tableau de la fenêtre « Tâches » des lignes de devis et de commande :
// résumé pour une pièce, tâches groupées (opérations / matière), total.
// Données : `tasks` et `part_totals` de LineTasksSummary (serveur).

const GROUPS = [
    { key: 'operations', icon: 'fa-gears',        fallback: 'Opérations' },
    { key: 'materials',  icon: 'fa-layer-group',  fallback: 'Matière et fournitures' },
];

function marginClass(margin) {
    if (margin == null) return null;
    if (margin < 0) return 'bg-danger-subtle text-danger-emphasis';
    if (margin === 0) return 'bg-secondary-subtle text-secondary-emphasis';
    return 'bg-success-subtle text-success-emphasis';
}

function SummaryTile({ icon, label, value, sub, highlight = false }) {
    return (
        <div className="col-12 col-sm-4">
            <div className={`h-100 rounded-3 px-3 py-2 border ${highlight ? 'bg-primary-subtle border-primary-subtle' : 'bg-body-tertiary'}`}>
                <div className="small text-body-secondary text-nowrap">
                    <i className={`fas ${icon} me-1`} />{label}
                </div>
                <div className={`fs-5 fw-semibold ${highlight ? 'text-primary-emphasis' : ''}`}>{value ?? '—'}</div>
                {sub && <div className="small text-body-secondary">{sub}</div>}
            </div>
        </div>
    );
}

function ServiceChip({ service }) {
    if (!service) return <span className="text-body-secondary">—</span>;
    return (
        <span className="d-inline-flex align-items-center small text-body-secondary">
            <span className="rounded-1 border me-1 flex-shrink-0"
                style={{ width: 10, height: 10, background: service.color || 'var(--bs-secondary-bg)' }} />
            {service.label}
        </span>
    );
}

export default function LineTasksTable({ tasks, partTotals, L = {} }) {
    const groups = GROUPS
        .map((g) => ({ ...g, rows: tasks.filter((t) => (t.group ?? 'operations') === g.key) }))
        .filter((g) => g.rows.length > 0);

    return (
        <>
            {partTotals && (
                <div className="row g-2 mb-3">
                    <SummaryTile icon="fa-gears" label={L.group_operations ?? 'Opérations'} value={partTotals.operations} />
                    <SummaryTile icon="fa-layer-group" label={L.group_materials ?? 'Matière et fournitures'} value={partTotals.materials} />
                    <SummaryTile icon="fa-tag" highlight
                        label={L.part_price_total ?? "Prix d'une pièce"}
                        value={partTotals.price}
                        sub={partTotals.cost ? `${L.cost_short ?? 'Coût'} : ${partTotals.cost}` : null} />
                </div>
            )}

            <div className="table-responsive border rounded-3">
                <table className="table table-sm align-middle mb-0" style={{ fontVariantNumeric: 'tabular-nums' }}>
                    <thead className="table-light">
                        <tr className="small text-nowrap">
                            <th className="ps-3" style={{ width: 40 }}>#</th>
                            <th>{L.label ?? 'Libellé'}</th>
                            <th className="text-end">{L.time ?? 'Temps'}</th>
                            <th className="text-end">{L.qty ?? 'Qté'}</th>
                            <th className="text-end">{L.unit_cost_short ?? 'Coût unit.'}</th>
                            <th className="text-end">{L.unit_price_short ?? 'Prix unit.'}</th>
                            <th className="text-end">{L.margin ?? 'Marge'}</th>
                            <th className="text-end" title={L.per_part_hint}>{L.part_cost ?? 'Coût / pièce'}</th>
                            <th className="text-end pe-3" title={L.per_part_hint}>{L.part_price ?? 'Prix / pièce'}</th>
                        </tr>
                    </thead>
                    {groups.map((g) => (
                        <tbody key={g.key}>
                            {groups.length > 1 && (
                                <tr>
                                    <td colSpan={9} className="ps-3 py-1 bg-body-tertiary small text-uppercase fw-semibold text-body-secondary">
                                        <i className={`fas ${g.icon} me-1`} />{L[`group_${g.key}`] ?? g.fallback}
                                    </td>
                                </tr>
                            )}
                            {g.rows.map((t) => (
                                <tr key={t.id}>
                                    <td className="ps-3 text-body-secondary small">{t.ordre}</td>
                                    <td>
                                        <div className="fw-medium">{t.label}</div>
                                        <ServiceChip service={t.service} />
                                    </td>
                                    <td className="text-end text-body-secondary text-nowrap">{formatDuration(t.total_time)}</td>
                                    <td className="text-end text-nowrap">{formatQty(t.qty)}</td>
                                    <td className="text-end text-body-secondary text-nowrap">{t.unit_cost}</td>
                                    <td className="text-end text-body-secondary text-nowrap">{t.unit_price}</td>
                                    <td className="text-end">
                                        {t.margin != null
                                            ? <span className={`badge ${marginClass(t.margin)}`}>{t.margin} %</span>
                                            : <span className="text-body-secondary">—</span>}
                                    </td>
                                    <td className="text-end text-nowrap">{t.part_cost ?? '—'}</td>
                                    <td className="text-end text-nowrap fw-semibold pe-3">{t.part_price ?? '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    ))}
                    {partTotals && (
                        <tfoot className="table-group-divider">
                            <tr className="fw-bold">
                                <td colSpan={7} className="ps-3 text-end">{L.tasks_part_total ?? 'Total des tâches pour une pièce'}</td>
                                <td className="text-end text-nowrap">{partTotals.cost}</td>
                                <td className="text-end text-nowrap pe-3 text-primary-emphasis">{partTotals.price}</td>
                            </tr>
                        </tfoot>
                    )}
                </table>
            </div>
        </>
    );
}
