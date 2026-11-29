import React from 'react';
import WidgetCard from '../WidgetCard.jsx';
import useWidgetData, { formatMoney } from '../useWidgetData.js';
import { dashboardTexts as L } from '../texts.js';

function monthLabel(key, locale) {
    const d = new Date(`${key}-01T00:00:00`);
    return isNaN(d) ? key : d.toLocaleDateString(locale, { month: 'short' });
}

/**
 * NonQualityCostWidget — coût de non-qualité des 12 derniers mois (NC hors annulées) :
 * total, barres par mois (détail interne / externe / rebut au survol), fournisseurs en tête.
 */
export default function NonQualityCostWidget({ endpoint, urls = {}, currency, locale }) {
    const { data, loading, error } = useWidgetData(endpoint);
    const months = data?.months ?? [];
    const max = Math.max(1, ...months.map(m => m.total));
    const count = months.reduce((n, m) => n + m.count, 0);

    return (
        <WidgetCard
            title={L.widget_non_quality_cost ?? 'Coût de non-qualité (12 mois)'}
            icon="fa-euro-sign"
            theme="danger"
            loading={loading}
            error={error}
            empty={!loading && !error && data && count === 0}
            emptyText={L.nqc_none ?? 'Aucune NC sur 12 mois'}
            footer={urls.non_conformities && (
                <div className="text-end">
                    <a href={urls.non_conformities} className="btn btn-sm btn-outline-secondary">{L.view_ncs ?? 'Voir les NC'}</a>
                </div>
            )}
        >
            {data && (
                <>
                    <div className="mb-2">
                        <strong className="fs-5">{formatMoney(data.total, currency, locale)}</strong>
                        <span className="text-body-secondary small ms-1">
                            {(L.nqc_count ?? ':count NC').replace(':count', count)}
                        </span>
                    </div>

                    <div className="d-flex align-items-end" style={{ gap: 3, height: 90 }} role="img" aria-label={L.widget_non_quality_cost ?? 'Coût de non-qualité'}>
                        {months.map(m => (
                            <div key={m.month} className="d-flex flex-column align-items-center" style={{ flex: 1, height: '100%', justifyContent: 'flex-end' }}
                                title={`${monthLabel(m.month, locale)} : ${formatMoney(m.total, currency, locale)}\n`
                                    + `${L.nqc_internal ?? 'Interne'} ${formatMoney(m.internal, currency, locale)} · `
                                    + `${L.nqc_external ?? 'Externe'} ${formatMoney(m.external, currency, locale)} · `
                                    + `${L.nqc_scrap ?? 'Rebut'} ${formatMoney(m.scrap, currency, locale)} · ${m.count} NC`}
                            >
                                <div style={{
                                    width: '100%', maxWidth: 22, minHeight: m.total > 0 ? 2 : 0,
                                    height: `${(m.total / max) * 100}%`,
                                    background: 'var(--bs-danger)', borderRadius: '3px 3px 0 0',
                                }} />
                            </div>
                        ))}
                    </div>
                    <div className="d-flex" style={{ gap: 3, fontSize: '0.62rem' }}>
                        {months.map(m => (
                            <div key={m.month} className="text-center text-body-secondary" style={{ flex: 1, overflow: 'hidden' }}>
                                {monthLabel(m.month, locale).slice(0, 3)}
                            </div>
                        ))}
                    </div>

                    {data.suppliers?.length > 0 && (
                        <div className="mt-2 small">
                            <div className="text-body-secondary mb-1">{L.nqc_suppliers ?? 'Fournisseurs les plus coûteux'}</div>
                            {data.suppliers.map(s => (
                                <div key={s.company_id} className="d-flex justify-content-between">
                                    <span className="text-truncate">{s.label} <span className="text-body-secondary">({s.count})</span></span>
                                    <strong className="text-nowrap ms-2">{formatMoney(s.total, currency, locale)}</strong>
                                </div>
                            ))}
                        </div>
                    )}
                </>
            )}
        </WidgetCard>
    );
}
