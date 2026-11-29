import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

/** MyLeadsWidget — pistes nouvelles attribuées à l'utilisateur, les plus anciennes d'abord. */
export default function MyLeadsWidget({ endpoint, urls = {} }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const leads = data?.leads ?? [];

    return (
        <WidgetCard
            title={L.widget_my_leads ?? 'Mes pistes à traiter'}
            icon="fa-funnel-dollar"
            theme="violet"
            loading={loading}
            error={error}
            empty={!loading && !error && data && data.total === 0}
            emptyText={L.my_leads_none ?? 'Aucune piste à traiter'}
            footer={data?.total > leads.length && (
                <div className="small text-body-secondary">{`${leads.length} / ${data.total}`}</div>
            )}
        >
            <ul className="list-group list-group-flush" style={{ margin: '0 -0.75rem' }}>
                {leads.map(l => (
                    <li key={l.id} className="list-group-item d-flex align-items-center py-1 px-3 small">
                        <div className="flex-grow-1 text-truncate">
                            <a href={`${urls.leads_show ?? ''}${l.id}`}>{l.subject || `#${l.id}`}</a>
                            <div className="text-body-secondary text-truncate" style={{ fontSize: '0.72rem' }}>{l.companie_label}</div>
                        </div>
                        {l.age_days !== null && (
                            <span className={`text-nowrap ms-2 ${l.age_days > 2 ? 'text-danger fw-bold' : 'text-body-secondary'}`}>
                                {(L.days_ago ?? ':days j').replace(':days', l.age_days)}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
        </WidgetCard>
    );
}
