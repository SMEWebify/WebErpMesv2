import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData, { formatMoney } from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

/**
 * InvoiceRemindersWidget — clients à relancer aujourd'hui (factures échues dont un
 * niveau de relance est proposé). Lecture seule : l'envoi se fait sur l'écran des relances.
 */
export default function InvoiceRemindersWidget({ endpoint, urls = {}, currency, locale }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const companies = data?.companies ?? [];

    return (
        <WidgetCard
            title={L.widget_invoice_reminders ?? 'À relancer aujourd\'hui'}
            icon="fa-bell"
            theme="warning"
            loading={loading}
            error={error}
            empty={!loading && !error && data && data.invoices === 0}
            emptyText={L.reminders_none ?? 'Aucune facture à relancer'}
            footer={urls.reminders && (
                <div className="text-end">
                    <a href={urls.reminders} className="btn btn-sm btn-outline-secondary">{L.reminders_open ?? 'Ouvrir les relances'}</a>
                </div>
            )}
        >
            {data && (
                <>
                    <div className="d-flex justify-content-between mb-2 small">
                        <span>
                            <strong className="fs-5">{formatMoney(data.to_remind_total, currency, locale)}</strong>
                            <span className="text-body-secondary ms-1">
                                {(L.reminders_summary ?? ':invoices facture(s), :companies client(s)')
                                    .replace(':invoices', data.invoices)
                                    .replace(':companies', data.companies_count)}
                            </span>
                        </span>
                        <span className="text-body-secondary text-end">
                            {L.reminders_overdue_total ?? 'Total échu'}<br />
                            {formatMoney(data.overdue_total, currency, locale)}
                        </span>
                    </div>
                    <ul className="list-group list-group-flush" style={{ margin: '0 -0.75rem' }}>
                        {companies.map(c => (
                            <li key={c.companies_id} className="list-group-item d-flex align-items-center py-1 px-3 small">
                                <div className="flex-grow-1 text-truncate">
                                    <a href={`${urls.companies_show ?? ''}${c.companies_id}`}>{c.company_label}</a>
                                    <div className="text-body-secondary" style={{ fontSize: '0.72rem' }}>
                                        {(L.reminders_line ?? ':invoices facture(s) · :days j de retard')
                                            .replace(':invoices', c.invoices)
                                            .replace(':days', c.days_late)}
                                    </div>
                                </div>
                                <span className={`badge text-bg-${c.proposed_color || 'secondary'} me-2`}>
                                    {c.proposed_label}
                                </span>
                                <strong className="text-nowrap">{formatMoney(c.balance, currency, locale)}</strong>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </WidgetCard>
    );
}
