import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData, { formatDate } from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

const PRIORITY_CLASS = { 1: 'text-bg-danger', 2: 'text-bg-warning', 3: 'text-bg-secondary' };

/** MyTasksWidget — tâches de la GTD attribuées à l'utilisateur, non terminées. */
export default function MyTasksWidget({ endpoint, urls = {}, locale }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const tasks = data?.tasks ?? [];

    return (
        <WidgetCard
            title={L.widget_my_tasks ?? 'Mes tâches'}
            icon="fa-tasks"
            theme="primary"
            loading={loading}
            error={error}
            empty={!loading && !error && data && data.total === 0}
            emptyText={L.my_tasks_none ?? 'Aucune tâche en cours'}
            footer={urls.gtd && (
                <div className="d-flex justify-content-between align-items-center small">
                    <span className="text-body-secondary">{data?.total > tasks.length ? `${tasks.length} / ${data.total}` : ''}</span>
                    <a href={urls.gtd} className="btn btn-sm btn-outline-secondary">{L.open_gtd ?? 'Ouvrir la GTD'}</a>
                </div>
            )}
        >
            <ul className="list-group list-group-flush" style={{ margin: '0 -0.75rem' }}>
                {tasks.map(t => (
                    <li key={t.id} className="list-group-item d-flex align-items-center py-1 px-3 small">
                        {t.priority && (
                            <span className={`badge ${PRIORITY_CLASS[t.priority] ?? 'text-bg-secondary'} me-2`}>
                                {data.priorities?.[t.priority] ?? t.priority}
                            </span>
                        )}
                        <span className="flex-grow-1 text-truncate">
                            {t.label}
                            {t.status && <span className="text-body-secondary ms-1" style={{ fontSize: '0.72rem' }}>· {t.status}</span>}
                        </span>
                        <span className={`text-nowrap ms-2 ${t.late ? 'text-danger fw-bold' : 'text-body-secondary'}`}>
                            {t.due_date ? formatDate(t.due_date, locale) : ''}
                        </span>
                    </li>
                ))}
            </ul>
        </WidgetCard>
    );
}
