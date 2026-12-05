import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData, { formatDate } from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

function lateClass(days) {
    if (days > 14) return 'text-bg-danger';
    if (days > 3) return 'text-bg-warning';
    return 'text-bg-secondary';
}

/** LateOrdersWidget — commandes dont une ligne n'est pas livrée à sa date, les plus en retard d'abord. */
export default function LateOrdersWidget({ endpoint, urls = {}, locale }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const orders = data?.orders ?? [];
    const linesText = (n) => (L.late_orders_lines ?? ':count ligne(s) en retard').replace(':count', n);
    const daysText = (n) => (L.days_ago ?? ':days j').replace(':days', n);

    return (
        <WidgetCard
            title={L.widget_late_orders ?? 'Commandes en retard'}
            icon="fa-exclamation-circle"
            theme="danger"
            loading={loading}
            error={error}
            empty={!loading && !error && data && data.total === 0}
            emptyText={L.late_orders_none ?? 'Aucune commande en retard'}
            footer={data?.total > 0 && (
                <div className="d-flex justify-content-between small">
                    <span className="text-body-secondary">
                        {data.total > orders.length ? `${orders.length} / ${data.total}` : data.total}
                    </span>
                    {urls.calendar && <a href={urls.calendar}>{L.view_all ?? 'Voir tout'}</a>}
                </div>
            )}
        >
            <ul className="list-group list-group-flush" style={{ margin: '0 -0.75rem' }}>
                {orders.map(o => (
                    <li key={o.orders_id} className="list-group-item d-flex align-items-center py-1 px-3 small">
                        <div className="flex-grow-1 text-truncate">
                            <a href={`${urls.orders_show ?? ''}${o.orders_id}`}>{o.code}</a>
                            <span className="text-body-secondary ms-1">{o.companie_label}</span>
                            <div className="text-body-secondary">
                                {formatDate(o.delivery_date, locale)} · {linesText(o.late_lines)}
                            </div>
                        </div>
                        <span className={`badge ms-2 ${lateClass(o.days_late)}`}>{daysText(o.days_late)}</span>
                    </li>
                ))}
            </ul>
        </WidgetCard>
    );
}
