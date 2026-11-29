import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData, { formatDate } from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

/**
 * SubcontractingWidget — pièces encore chez les sous-traitants (bons d'envoi envoyés
 * moins réceptions), retours en retard d'abord.
 */
export default function SubcontractingWidget({ endpoint, urls = {}, locale }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const rows = data?.rows ?? [];

    return (
        <WidgetCard
            title={L.widget_subcontracting ?? 'Pièces chez les sous-traitants'}
            icon="fa-people-carry"
            theme="teal"
            loading={loading}
            error={error}
            empty={!loading && !error && data && data.pieces === 0}
            emptyText={L.subcontracting_none ?? 'Aucune pièce chez un sous-traitant'}
            footer={urls.subcontracting && (
                <div className="text-end">
                    <a href={urls.subcontracting} className="btn btn-sm btn-outline-secondary">{L.view_all ?? 'Voir tout'}</a>
                </div>
            )}
        >
            {data && (
                <>
                    <div className="d-flex mb-2 small" style={{ gap: '1rem' }}>
                        <span><strong className="fs-5">{data.pieces}</strong> {L.subcontracting_pieces ?? 'pièce(s)'}</span>
                        <span className="align-self-center">{(L.subcontracting_suppliers ?? ':count sous-traitant(s)').replace(':count', data.suppliers)}</span>
                        {data.late > 0 && (
                            <span className="badge text-bg-danger align-self-center">
                                {(L.subcontracting_late ?? ':count en retard').replace(':count', data.late)}
                            </span>
                        )}
                    </div>
                    <ul className="list-group list-group-flush" style={{ margin: '0 -0.75rem' }}>
                        {rows.map((r, i) => (
                            <li key={i} className="list-group-item d-flex align-items-center py-1 px-3 small">
                                <div className="flex-grow-1 text-truncate">
                                    <strong>{r.supplier}</strong>
                                    <div className="text-body-secondary text-truncate" style={{ fontSize: '0.72rem' }}>
                                        {r.orders_id && urls.orders_show
                                            ? <a href={`${urls.orders_show}${r.orders_id}`}>{r.of_code}</a>
                                            : r.of_code}
                                        {r.task_label ? ` · ${r.task_label}` : ''}
                                    </div>
                                </div>
                                <span className="text-nowrap me-2">× {r.at_supplier}</span>
                                <span className={`text-nowrap ${r.late ? 'text-danger fw-bold' : 'text-body-secondary'}`}
                                    title={L.subcontracting_return ?? 'Retour prévu'}>
                                    {r.planned_return_date ? formatDate(r.planned_return_date, locale) : '—'}
                                </span>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </WidgetCard>
    );
}
