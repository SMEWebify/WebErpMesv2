import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData, { formatDate } from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

/**
 * AbsencesToValidateWidget — demandes d'absence en attente : toutes pour les RH,
 * celles de l'équipe directe pour un responsable. Vide pour les autres.
 */
export default function AbsencesToValidateWidget({ endpoint, locale }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const absences = data?.absences ?? [];

    return (
        <WidgetCard
            title={L.widget_absences_to_validate ?? 'Absences à valider'}
            icon="fa-plane-departure"
            theme="sky"
            loading={loading}
            error={error}
            empty={!loading && !error && data && data.total === 0}
            emptyText={L.absences_none ?? 'Aucune demande à valider'}
            footer={data?.url && data.total > 0 && (
                <div className="d-flex justify-content-between align-items-center small">
                    <span className="text-body-secondary">{data.total > absences.length ? `${absences.length} / ${data.total}` : ''}</span>
                    <a href={data.url} className="btn btn-sm btn-outline-secondary">{L.absences_open ?? 'Traiter'}</a>
                </div>
            )}
        >
            <ul className="list-group list-group-flush" style={{ margin: '0 -0.75rem' }}>
                {absences.map(a => (
                    <li key={a.id} className="list-group-item d-flex align-items-center py-1 px-3 small">
                        <div className="flex-grow-1 text-truncate">
                            <strong>{a.user}</strong>
                            {a.type && <span className="text-body-secondary ms-1">{a.type}</span>}
                        </div>
                        <span className="text-nowrap ms-2 text-body-secondary">
                            {formatDate(a.start_date, locale)}
                            {a.end_date && a.end_date !== a.start_date ? ` → ${formatDate(a.end_date, locale)}` : ''}
                            {a.days_count ? ` · ${a.days_count} j` : ''}
                        </span>
                    </li>
                ))}
            </ul>
        </WidgetCard>
    );
}
