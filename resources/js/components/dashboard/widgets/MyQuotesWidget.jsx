import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData, { formatDate } from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

function validityClass(daysLeft) {
    if (daysLeft === null || daysLeft === undefined) return 'text-body-secondary';
    if (daysLeft < 0) return 'text-danger fw-bold';
    if (daysLeft <= 7) return 'text-warning fw-bold';
    return 'text-body-secondary';
}

/** MyQuotesWidget — devis envoyés dont l'utilisateur est responsable, en attente de réponse. */
export default function MyQuotesWidget({ endpoint, urls = {}, locale }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const quotes = data?.quotes ?? [];

    return (
        <WidgetCard
            title={L.widget_my_quotes ?? 'Mes devis sans réponse'}
            icon="fa-hourglass-half"
            theme="info"
            loading={loading}
            error={error}
            empty={!loading && !error && data && data.total === 0}
            emptyText={L.my_quotes_none ?? 'Aucun devis envoyé en attente'}
            footer={data?.total > quotes.length && (
                <div className="small text-body-secondary">{`${quotes.length} / ${data.total}`}</div>
            )}
        >
            <ul className="list-group list-group-flush" style={{ margin: '0 -0.75rem' }}>
                {quotes.map(q => (
                    <li key={q.id} className="list-group-item d-flex align-items-center py-1 px-3 small">
                        <div className="flex-grow-1 text-truncate">
                            <a href={`${urls.quotes_show ?? ''}${q.id}`}>{q.code}</a>
                            <span className="text-body-secondary ms-1">{q.companie_label}</span>
                        </div>
                        <span className={`text-nowrap ms-2 ${validityClass(q.days_left)}`}
                            title={L.my_quotes_validity ?? 'Fin de validité'}>
                            {q.days_left !== null && q.days_left < 0
                                ? (L.my_quotes_expired ?? 'expiré')
                                : formatDate(q.validity_date, locale)}
                        </span>
                    </li>
                ))}
            </ul>
        </WidgetCard>
    );
}
