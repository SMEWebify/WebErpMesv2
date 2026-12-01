import React, { useState, useEffect, useRef, useCallback } from 'react';
import { DataTable, Pagination, StatusBadge, StatusFilter, MobileFilters, useIndexTab, IndexCard, IndexCardGrid, todayIso, daysPast } from './table';
import { apiFetchOrThrow as apiFetch } from '../lib/http';
import { formatDate, formatCurrencyRounded as formatCurrency } from '../utils';
import { affairCategoryColumn, AffairCategoryFilter, AffairCategoryField } from './affairs/affairCategory.jsx';
import { sendWithLossReason } from '../lib/lossReason.jsx';
import GuideHelp from './GuideHelp';

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

const STATUS_CONFIG = {
    1: { badge: 'text-bg-info',      label: 'new' },
    2: { badge: 'text-bg-primary',   label: 'quote_made' },
    3: { badge: 'text-bg-warning',   label: 'negotiation' },
    4: { badge: 'text-bg-success',   label: 'closed_won' },
    5: { badge: 'text-bg-danger',    label: 'closed_lost' },
    6: { badge: 'text-bg-secondary', label: 'informational' },
};

const LS_COL_ORDER   = 'opportunities_table_col_order';
const LS_HIDDEN_COLS = 'opportunities_table_hidden_cols';
const LS_FILTERS     = 'opportunities_list_filters';


// ---------------------------------------------------------------------------
// DonutChart — pure SVG
// ---------------------------------------------------------------------------

const STATUS_COLORS = {
    1: 'rgba(23, 162, 184, 1)',
    2: 'rgba(0, 123, 255, 1)',
    3: 'rgba(255, 193, 7, 1)',
    4: 'rgba(40, 167, 69, 1)',
    5: 'rgba(220, 53, 69, 1)',
    6: 'rgba(108, 117, 125, 1)',
};

function DonutChart({ data, trans }) {
    const [hovered, setHovered] = useState(null);
    const size = 180;
    const cx = size / 2, cy = size / 2;
    const outerR = 70, innerR = 42;
    const total = data.reduce((s, v) => s + v.count, 0);

    if (total === 0) {
        return (
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
                <circle cx={cx} cy={cy} r={outerR} fill="#eee" />
                <circle cx={cx} cy={cy} r={innerR} fill="white" />
                <text x={cx} y={cy + 5} textAnchor="middle" fill="#bbb" fontSize="13">—</text>
            </svg>
        );
    }

    let angle = -Math.PI / 2;
    const slices = data.map((item) => {
        const sweep = (item.count / total) * 2 * Math.PI;
        const x1 = cx + outerR * Math.cos(angle);
        const y1 = cy + outerR * Math.sin(angle);
        const x2 = cx + outerR * Math.cos(angle + sweep);
        const y2 = cy + outerR * Math.sin(angle + sweep);
        const xi1 = cx + innerR * Math.cos(angle);
        const yi1 = cy + innerR * Math.sin(angle);
        const xi2 = cx + innerR * Math.cos(angle + sweep);
        const yi2 = cy + innerR * Math.sin(angle + sweep);
        const large = sweep > Math.PI ? 1 : 0;
        const d = [
            `M ${x1} ${y1}`,
            `A ${outerR} ${outerR} 0 ${large} 1 ${x2} ${y2}`,
            `L ${xi2} ${yi2}`,
            `A ${innerR} ${innerR} 0 ${large} 0 ${xi1} ${yi1}`,
            'Z',
        ].join(' ');
        const result = { d, color: STATUS_COLORS[item.statu] ?? '#ccc', statu: item.statu, count: item.count };
        angle += sweep;
        return result;
    });

    const hoveredItem = hovered !== null ? slices[hovered] : null;

    return (
        <div style={{ textAlign: 'center' }}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
                {slices.map((s, i) => (
                    <path key={i} d={s.d} fill={s.color}
                        opacity={hovered === null || hovered === i ? 1 : 0.4}
                        onMouseEnter={() => setHovered(i)}
                        onMouseLeave={() => setHovered(null)}
                        style={{ cursor: 'pointer', transition: 'opacity 0.15s' }}
                    />
                ))}
                <circle cx={cx} cy={cy} r={innerR} fill="white" />
                {hoveredItem ? (
                    <>
                        <text x={cx} y={cy - 4} textAnchor="middle" fill="#333" fontSize="11" fontWeight="600">
                            {trans[STATUS_CONFIG[hoveredItem.statu]?.label] ?? hoveredItem.statu}
                        </text>
                        <text x={cx} y={cy + 13} textAnchor="middle" fill="#666" fontSize="13">
                            {hoveredItem.count}
                        </text>
                    </>
                ) : (
                    <text x={cx} y={cy + 5} textAnchor="middle" fill="#333" fontSize="14" fontWeight="600">
                        {total}
                    </text>
                )}
            </svg>
            <div className="mt-1" style={{ fontSize: '0.72rem' }}>
                {slices.map((s, i) => (
                    <span key={i} className="me-2" style={{ color: s.color, fontWeight: hovered === i ? 700 : 400 }}>
                        ● {trans[STATUS_CONFIG[s.statu]?.label] ?? s.statu}
                    </span>
                ))}
            </div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// DashboardTab
// ---------------------------------------------------------------------------

function DashboardTab({ kpi, chart, activities, byCompany, byAmount, trans, currency, locale }) {
    return (
        <div className="row">
            {/* Donut chart */}
            <div className="col-md-3">
                <div className="card card-teal mb-3">
                    <div className="card-header text-bg-teal">
                        <h3 className="card-title text-white">
                            <i className="fas fa-chart-bar me-1" />{trans.statistics ?? 'Statistics'}
                        </h3>
                    </div>
                    <div className="card-body d-flex justify-content-center">
                        <DonutChart data={chart} trans={trans} />
                    </div>
                </div>
            </div>

            {/* Activities + KPI boxes */}
            <div className="col-md-3">
                <div className="card mb-3">
                    <div className="card-header bg-primary">
                        <h3 className="card-title text-white">
                            <i className="fas fa-history me-1" />{trans.recent_activities ?? 'Recent activities'}
                        </h3>
                    </div>
                    <div className="card-body p-0">
                        <table className="table table-sm mb-0">
                            <tbody>
                                {activities.length === 0 && (
                                    <tr><td colSpan={3} className="text-center text-muted py-2">{trans.no_data ?? '—'}</td></tr>
                                )}
                                {activities.map(a => (
                                    <tr key={a.id}>
                                        <td style={{ fontSize: '0.78rem' }}>{a.label}</td>
                                        <td style={{ fontSize: '0.72rem' }} className="text-muted">{a.created_pretty}</td>
                                        <td>
                                            {a.url && (
                                                <a href={a.url} className="btn btn-sm btn-info">
                                                    <i className="fas fa-eye" />
                                                </a>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <div className="small-box text-bg-danger" style={{ overflow: 'hidden' }}>
                    <div className="inner">
                        <h4 style={{ fontSize: '1rem' }}>{kpi.totalWon}</h4>
                        <p style={{ fontSize: '0.78rem' }}>{trans.total_won ?? 'Total won'}</p>
                    </div>
                    <i className="small-box-icon fas fa-shopping-cart" style={{ fontSize: 40, height: 40 }} aria-hidden="true" />
                </div>

                <div className="small-box text-bg-warning" style={{ overflow: 'hidden' }}>
                    <div className="inner">
                        <h4 style={{ fontSize: '1rem' }}>{kpi.totalLost}</h4>
                        <p style={{ fontSize: '0.78rem' }}>{trans.total_lost ?? 'Total lost'}</p>
                    </div>
                    <i className="small-box-icon fas fa-times-circle" style={{ fontSize: 40, height: 40 }} aria-hidden="true" />
                </div>
            </div>

            {/* By company */}
            <div className="col-md-3">
                <div className="small-box text-bg-teal">
                    <div className="inner">
                        <h3>{kpi.count}</h3>
                        <p>{trans.count ?? 'Opportunities'}</p>
                    </div>
                    <i className="small-box-icon fas fa-chart-bar" aria-hidden="true" />
                </div>

                <div className="card mb-3">
                    <div className="card-header bg-secondary">
                        <h3 className="card-title text-white" style={{ fontSize: '0.82rem' }}>
                            {trans.by_company ?? 'By company'}
                        </h3>
                    </div>
                    <div className="card-body p-0">
                        <table className="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th style={{ fontSize: '0.75rem' }}>{trans.company_name ?? 'Company'}</th>
                                    <th style={{ fontSize: '0.75rem' }}>{trans.opportunities_count ?? '#'}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {byCompany.length === 0 && (
                                    <tr><td colSpan={2} className="text-center text-muted">{trans.no_data ?? '—'}</td></tr>
                                )}
                                {byCompany.map((row, i) => (
                                    <tr key={i}>
                                        <td style={{ fontSize: '0.75rem' }}>
                                            <a href={row.company_url}>{row.company_label}</a>
                                        </td>
                                        <td style={{ fontSize: '0.75rem' }}>{row.count}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {/* By probability/amount */}
            <div className="col-md-3">
                <div className="card mb-3">
                    <div className="card-header bg-dark">
                        <h3 className="card-title text-white" style={{ fontSize: '0.82rem' }}>
                            {trans.by_amount ?? 'By probability'}
                        </h3>
                    </div>
                    <div className="card-body p-0">
                        <table className="table table-sm mb-0">
                            <thead>
                                <tr>
                                    <th style={{ fontSize: '0.75rem' }}>{trans.probability ?? 'Probability'}</th>
                                    <th style={{ fontSize: '0.75rem' }}>{trans.amount ?? 'Amount'}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {byAmount.length === 0 && (
                                    <tr><td colSpan={2} className="text-center text-muted">{trans.no_data ?? '—'}</td></tr>
                                )}
                                {byAmount.map((row, i) => (
                                    <tr key={i}>
                                        <td style={{ fontSize: '0.75rem' }}>{row.probality} %</td>
                                        <td style={{ fontSize: '0.75rem' }}>{formatCurrency(row.total_amount, currency, locale)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// OpportunitiesTable — colonnes déclarées, rendu par le DataTable partagé
// ---------------------------------------------------------------------------

function opportunityColumns(trans, currency, locale) {
    return [
        { key: 'label',      label: trans.label       ?? 'Label',       sortable: true,
          filter: 'text', mobile: 'title' },
        { key: 'companie',   label: trans.company     ?? 'Company',     sortable: true,
          render: o => (o.companie ? <span>{o.companie.label}</span> : '—'), filterValue: o => o.companie?.label,
          filter: 'text', mobile: 'subtitle', mobileRender: o => o.companie?.label },
        { key: 'statu',      label: trans.status      ?? 'Status',      sortable: true, align: 'center',
          render: o => <StatusBadge statu={o.statu} config={STATUS_CONFIG} trans={trans} />, mobile: 'badge' },
        { key: 'probality',  label: trans.probability ?? 'Probability', sortable: true, align: 'right', nowrap: false,
          render: o => <span>{o.probality ?? '—'} %</span>,
          mobile: 'subtitle', mobileRender: o => (o.probality != null ? `${o.probality} %` : null) },
        { key: 'budget',     label: trans.budget      ?? 'Budget',      sortable: true, align: 'right', nowrap: false,
          render: o => <span className="fw-bold">{formatCurrency(o.budget, currency, locale)}</span>,
          total: { value: o => Number(o.budget) || 0, format: sum => formatCurrency(sum, currency, locale) },
          mobile: 'amount', mobileRender: o => (Number(o.budget) > 0 ? formatCurrency(o.budget, currency, locale) : null) },
        { key: 'user',       label: trans.user        ?? 'User',
          render: o => <span>{o.user?.name ?? '—'}</span>, filterValue: o => o.user?.name, filter: 'text' },
        { key: 'created_at', label: trans.created_at  ?? 'Created',     sortable: true, align: 'center',
          render: o => (o.created_at ? formatDate(o.created_at, locale) : '—'), filter: 'date' },
    ];
}

function OpportunitiesTable({ items, loading, trans, onSort, sortField, sortAsc, currency, locale, withCategory }) {
    const columns = opportunityColumns(trans, currency, locale);
    if (withCategory) columns.push(affairCategoryColumn(trans));
    return (
        <DataTable
            rows={items}
            columns={columns}
            loading={loading}
            trans={trans}
            sortField={sortField}
            sortAsc={sortAsc}
            onSort={onSort}
            storage={{ order: LS_COL_ORDER, hidden: LS_HIDDEN_COLS }}
            unsortableIcon={false}
            tableClassName="table table-hover table-sm mb-0"
            emptyText={trans.no_data ?? '—'}
            totalLabel={trans.total ?? 'Total'}
            rowHref={o => o.url}
        />
    );
}

// ---------------------------------------------------------------------------
// OpportunityCards
// ---------------------------------------------------------------------------

function OpportunityCards({ items, loading, trans, currency, locale }) {
    return (
        <IndexCardGrid items={items} loading={loading} emptyText={trans.no_data ?? '—'} renderCard={o => (
            <IndexCard
                href={o.url}
                status={STATUS_CONFIG[o.statu]?.badge}
                badges={<StatusBadge statu={o.statu} config={STATUS_CONFIG} trans={trans} />}
                title={o.label}
                details={[
                    { icon: 'fa-building', text: o.companie?.label ?? '—', title: o.companie?.label },
                    { icon: 'fa-user-tie', text: o.user?.name, title: trans.user },
                ]}
                meta={[
                    { icon: 'fa-percentage', text: o.probality != null ? `${o.probality} %` : null, title: trans.probability },
                    { icon: 'fa-clock',      text: o.created_at, title: trans.created_at },
                ]}
                amount={o.budget > 0 ? formatCurrency(o.budget, currency, locale) : null}
            />
        )} />
    );
}

// ---------------------------------------------------------------------------
// KanbanBoard — with drag-and-drop between columns
// ---------------------------------------------------------------------------

function KanbanBoard({ endpoints, trans, currency, locale }) {
    const [items,    setItems]    = useState([]);
    const [loading,  setLoading]  = useState(true);
    const [dragItem, setDragItem] = useState(null);
    const [dragOver, setDragOver] = useState(null);

    useEffect(() => {
        apiFetch(endpoints.kanban)
            .then(data => setItems(data))
            .catch(() => {})
            .finally(() => setLoading(false));
    }, [endpoints.kanban]);

    const handleDragStart = item => setDragItem(item);
    const handleDragOver  = (e, statusId) => { e.preventDefault(); setDragOver(statusId); };
    const handleDrop      = async (statusId) => {
        if (!dragItem || dragItem.statu === statusId) { setDragItem(null); setDragOver(null); return; }
        setItems(prev => prev.map(i => i.id === dragItem.id ? { ...i, statu: statusId } : i));
        setDragItem(null);
        setDragOver(null);
        const restore = () => setItems(prev => prev.map(i => i.id === dragItem.id ? { ...i, statu: dragItem.statu } : i));
        try {
            // Vers « Perdue » : le serveur demande le motif (422), la fenêtre s'ouvre et la requête repart.
            const url = endpoints.kanbanMove.replace('__ID__', dragItem.id);
            const result = await sendWithLossReason(url, { statu: statusId }, { method: 'PUT' });
            if (!result.ok) restore();
        } catch {
            restore();
        }
    };

    if (loading) return <div className="text-center py-4"><i className="fas fa-spinner fa-spin fa-lg" /></div>;

    return (
        <div className="d-flex" style={{ overflowX: 'auto', gap: '0.75rem', paddingBottom: '0.5rem' }}>
            {Object.entries(STATUS_CONFIG).map(([id, cfg]) => {
                const statusId  = Number(id);
                const bg        = cfg.badge.replace(/^(badge|text-bg)-/, 'bg-');
                const colItems  = items.filter(o => o.statu === statusId);
                const isDropTarget = dragOver === statusId;
                return (
                    <div key={statusId}
                        className="card flex-shrink-0 mb-3"
                        style={{ minWidth: 200, maxWidth: 240, width: '100%', border: isDropTarget ? '2px dashed #007bff' : undefined }}
                        onDragOver={e => handleDragOver(e, statusId)}
                        onDrop={() => handleDrop(statusId)}
                        onDragLeave={() => setDragOver(null)}
                    >
                        <div className={`card-header py-1 d-flex justify-content-between align-items-center ${bg}`}>
                            <span className="text-white fw-bold" style={{ fontSize: '0.82rem' }}>
                                {trans[cfg.label] ?? cfg.label}
                            </span>
                            <span className="badge text-bg-light">{colItems.length}</span>
                        </div>
                        <div className="card-body p-2" style={{ maxHeight: 440, overflowY: 'auto' }}>
                            {colItems.map(o => (
                                <div key={o.id}
                                    className="card mb-2 shadow-sm"
                                    draggable
                                    onDragStart={() => handleDragStart(o)}
                                    style={{ cursor: 'grab', opacity: dragItem?.id === o.id ? 0.4 : 1 }}
                                >
                                    <div className="card-body p-2">
                                        <a href={o.url} className="fw-bold text-primary d-block mb-1"
                                            style={{ fontSize: '0.8rem' }}
                                            onClick={e => e.stopPropagation()}>
                                            {o.label}
                                        </a>
                                        {o.companie && (
                                            <div className="text-muted" style={{ fontSize: '0.7rem' }}>{o.companie.label}</div>
                                        )}
                                        <div className="d-flex justify-content-between mt-1">
                                            <span className="text-muted" style={{ fontSize: '0.68rem' }}>
                                                {o.probality ?? '—'} %
                                            </span>
                                            <span className="fw-bold" style={{ fontSize: '0.68rem' }}>
                                                {formatCurrency(o.budget, currency, locale)}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            ))}
                            {colItems.length === 0 && (
                                <div className="text-muted text-center" style={{ fontSize: '0.75rem', padding: '0.5rem' }}>—</div>
                            )}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

// ---------------------------------------------------------------------------
// CreateModal
// ---------------------------------------------------------------------------

function CreateModal({ endpoints, trans, onClose }) {
    const [form, setForm]         = useState({
        label: '', user_id: '', budget: '0', probality: '50', comment: '',
        companies_id: '', companies_addresses_id: '', companies_contacts_id: '',
        affair_category_id: '',
    });
    const [errors,    setErrors]    = useState({});
    const [saving,    setSaving]    = useState(false);
    const [selectData, setSelectData] = useState(null);
    const [addresses, setAddresses] = useState([]);
    const [contacts,  setContacts]  = useState([]);

    useEffect(() => {
        apiFetch(endpoints.selectData).then(setSelectData).catch(() => {});
    }, [endpoints.selectData]);

    useEffect(() => {
        if (!form.companies_id) { setAddresses([]); setContacts([]); return; }
        apiFetch(endpoints.addresses.replace('__ID__', form.companies_id)).then(setAddresses).catch(() => {});
        apiFetch(endpoints.contacts.replace('__ID__',  form.companies_id)).then(setContacts).catch(() => {});
    }, [form.companies_id, endpoints.addresses, endpoints.contacts]);

    const set  = (k, v) => setForm(f => ({ ...f, [k]: v }));
    const save = async () => {
        setSaving(true); setErrors({});
        try {
            const data = await apiFetch(endpoints.store, {
                method: 'POST',
                body:   JSON.stringify({ ...form, statu: 1 }),
            });
            if (data.redirect) window.location.href = data.redirect;
        } catch (e) { setErrors(e.errors ?? {}); }
        finally { setSaving(false); }
    };

    return (
        <>
            <div className="modal-backdrop fade show" style={{ zIndex: 1040 }} onClick={onClose} />
            <div className="modal show d-block" tabIndex="-1" style={{ zIndex: 1050 }}>
                <div className="modal-dialog modal-lg">
                    <div className="modal-content">
                        <div className="modal-header bg-success">
                            <h5 className="modal-title text-white">{trans.new_opportunity ?? 'New opportunity'}<GuideHelp guide="vente-complete" section="transformer-le-lead-en-opportunite" /></h5>
                            <button onClick={onClose} aria-label="Close" className="btn-close btn-close-white float-end"></button>
                        </div>
                        <div className="modal-body">
                            <div className="row">
                                {/* Label */}
                                <div className="col-md-8 mb-2">
                                    <label className="mb-0 small">{trans.opportunity_name ?? 'Name'} *</label>
                                    <input className={`form-control form-control-sm ${errors.label ? 'is-invalid' : ''}`}
                                        value={form.label} onChange={e => set('label', e.target.value)} />
                                    {errors.label && <div className="invalid-feedback">{errors.label[0]}</div>}
                                </div>
                                {/* User */}
                                <div className="col-md-4 mb-2">
                                    <label className="mb-0 small">{trans.user ?? 'User'} *</label>
                                    <select className={`form-select form-select-sm ${errors.user_id ? 'is-invalid' : ''}`}
                                        value={form.user_id} onChange={e => set('user_id', e.target.value)}>
                                        <option value="">—</option>
                                        {(selectData?.users ?? []).map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                                    </select>
                                    {errors.user_id && <div className="invalid-feedback">{errors.user_id[0]}</div>}
                                </div>
                                {/* Company */}
                                <div className="col-12 mb-2">
                                    <label className="mb-0 small">{trans.company ?? 'Company'} *</label>
                                    <select className={`form-select form-select-sm ${errors.companies_id ? 'is-invalid' : ''}`}
                                        value={form.companies_id} onChange={e => {
                                            set('companies_id', e.target.value);
                                            set('companies_addresses_id', '');
                                            set('companies_contacts_id', '');
                                        }}>
                                        <option value="">—</option>
                                        {(selectData?.companies ?? []).map(c => (
                                            <option key={c.id} value={c.id}>{c.label ?? c.code}</option>
                                        ))}
                                    </select>
                                    {errors.companies_id && <div className="invalid-feedback">{errors.companies_id[0]}</div>}
                                </div>
                                {/* Address */}
                                <div className="col-md-6 mb-2">
                                    <label className="mb-0 small">{trans.address_select ?? 'Address'} *</label>
                                    <select className={`form-select form-select-sm ${errors.companies_addresses_id ? 'is-invalid' : ''}`}
                                        value={form.companies_addresses_id}
                                        onChange={e => set('companies_addresses_id', e.target.value)}
                                        disabled={!form.companies_id}>
                                        <option value="">—</option>
                                        {addresses.map(a => <option key={a.id} value={a.id}>{a.label} — {a.adress}</option>)}
                                    </select>
                                    {errors.companies_addresses_id && <div className="invalid-feedback">{errors.companies_addresses_id[0]}</div>}
                                </div>
                                {/* Contact */}
                                <div className="col-md-6 mb-2">
                                    <label className="mb-0 small">{trans.contact_select ?? 'Contact'} *</label>
                                    <select className={`form-select form-select-sm ${errors.companies_contacts_id ? 'is-invalid' : ''}`}
                                        value={form.companies_contacts_id}
                                        onChange={e => set('companies_contacts_id', e.target.value)}
                                        disabled={!form.companies_id}>
                                        <option value="">—</option>
                                        {contacts.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                    {errors.companies_contacts_id && <div className="invalid-feedback">{errors.companies_contacts_id[0]}</div>}
                                </div>
                                {/* Probability */}
                                <div className="col-md-6 mb-2">
                                    <label className="mb-0 small">{trans.probability ?? 'Probability'} * (%)</label>
                                    <input type="number" min="0" max="100"
                                        className={`form-control form-control-sm ${errors.probality ? 'is-invalid' : ''}`}
                                        value={form.probality} onChange={e => set('probality', e.target.value)} />
                                    {errors.probality && <div className="invalid-feedback">{errors.probality[0]}</div>}
                                </div>
                                {/* Budget */}
                                <div className="col-md-6 mb-2">
                                    <label className="mb-0 small">{trans.budget ?? 'Budget'} *</label>
                                    <input type="number" min="0" step="0.01"
                                        className={`form-control form-control-sm ${errors.budget ? 'is-invalid' : ''}`}
                                        value={form.budget} onChange={e => set('budget', e.target.value)} />
                                    {errors.budget && <div className="invalid-feedback">{errors.budget[0]}</div>}
                                </div>
                                {/* Affair category */}
                                {selectData?.affair_categories?.length > 0 && (
                                    <div className="col-md-6 mb-2">
                                        <AffairCategoryField
                                            categories={selectData.affair_categories}
                                            value={form.affair_category_id}
                                            onChange={v => set('affair_category_id', v)}
                                            trans={trans}
                                            error={errors.affair_category_id?.[0]}
                                            className="form-select form-select-sm"
                                            labelClassName="mb-0 small"
                                        />
                                    </div>
                                )}
                                {/* Comment */}
                                <div className="col-12 mb-2">
                                    <label className="mb-0 small">{trans.comment ?? 'Comment'}</label>
                                    <textarea className="form-control form-control-sm" rows={3}
                                        value={form.comment} onChange={e => set('comment', e.target.value)} />
                                </div>
                            </div>
                        </div>
                        <div className="modal-footer">
                            <button className="btn btn-secondary btn-sm" onClick={onClose}>
                                {trans.close ?? 'Close'}
                            </button>
                            <button className="btn btn-success btn-sm" onClick={save} disabled={saving}>
                                <i className="fas fa-save me-1" />
                                {saving ? '…' : (trans.submit ?? 'Submit')}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

// ---------------------------------------------------------------------------
// ListTab
// ---------------------------------------------------------------------------

function ListTab({ endpoints, trans, currency, locale, companieId }) {
    const [items,      setItems]      = useState([]);
    const [meta,       setMeta]       = useState(null);
    const [loading,    setLoading]    = useState(false);
    const [search,     setSearch]     = useState('');
    const [statuses,   setStatuses]   = useState([]);
    const [sortField,  setSortField]  = useState('created_at');
    const [sortAsc,    setSortAsc]    = useState(false);
    const [page,       setPage]       = useState(1);
    const [viewType,   setViewType]   = useState('table');
    const [showModal,  setShowModal]  = useState(false);
    const [category,   setCategory]   = useState('');
    const [categories, setCategories] = useState([]);
    const debounceRef = useRef(null);

    // Restore filters from localStorage
    useEffect(() => {
        try {
            const saved = localStorage.getItem(LS_FILTERS);
            if (saved) {
                const f = JSON.parse(saved);
                if (f.search    !== undefined) setSearch(f.search);
                if (f.statuses  !== undefined) setStatuses(f.statuses);
                if (f.sortField !== undefined) setSortField(f.sortField);
                if (f.sortAsc   !== undefined) setSortAsc(f.sortAsc);
                if (f.viewType  !== undefined) setViewType(f.viewType);
                if (f.affairCategory !== undefined) setCategory(f.affairCategory);
            }
        } catch {}
    }, []);

    // Persist filters
    useEffect(() => {
        try {
            localStorage.setItem(LS_FILTERS, JSON.stringify({ search, statuses, sortField, sortAsc, viewType, affairCategory: category }));
        } catch {}
    }, [search, statuses, sortField, sortAsc, viewType, category]);

    const fetchItems = useCallback(async (overrides = {}) => {
        setLoading(true);
        const p  = overrides.page      ?? page;
        const q  = overrides.search    ?? search;
        const s  = overrides.statuses  ?? statuses;
        const sf = overrides.sortField ?? sortField;
        const sa = overrides.sortAsc   ?? sortAsc;

        const params = new URLSearchParams({ search: q, sort: sf, asc: sa ? '1' : '0', page: p });
        s.forEach(id => params.append('statuses[]', id));
        if (companieId) params.set('company_id', companieId);
        if (category) params.set('affair_category_id', category);

        try {
            const data = await apiFetch(`${endpoints.list}?${params}`);
            setItems(data.data ?? []);
            setMeta(data.meta ?? null);
            setCategories(data.affair_categories ?? []);
        } catch {}
        finally { setLoading(false); }
    }, [endpoints.list, page, search, statuses, sortField, sortAsc, category, companieId]);

    useEffect(() => {
        if (debounceRef.current) clearTimeout(debounceRef.current);
        debounceRef.current = setTimeout(() => fetchItems(), 200);
        return () => clearTimeout(debounceRef.current);
    }, [fetchItems]);

    const handleSort = field => {
        const newAsc = sortField === field ? !sortAsc : true;
        setSortField(field);
        setSortAsc(newAsc);
        setPage(1);
    };
    const handleStatusToggle = sid => {
        setStatuses(s => s.includes(sid) ? s.filter(x => x !== sid) : [...s, sid]);
        setPage(1);
    };
    const handleSearch = val => { setSearch(val); setPage(1); };
    const handlePage   = p   => setPage(p);

    return (
        <div>
            {/* Toolbar */}
            <div className="d-flex flex-wrap align-items-center mb-2" style={{ gap: '0.5rem' }}>
                {/* Search */}
                <div className="input-group input-group-sm flex-shrink-0" style={{ width: 200 }}>
                    <span className="input-group-text"><i className="fas fa-search" /></span>
                    <input type="text" className="form-control"
                        placeholder={trans.search ?? 'Search…'}
                        value={search}
                        onChange={e => handleSearch(e.target.value)}
                    />
                </div>

                {/* Status filter */}
                <MobileFilters count={statuses.length + (category ? 1 : 0)} trans={trans}>
                    <StatusFilter config={STATUS_CONFIG} selected={statuses} onToggle={handleStatusToggle} trans={trans} />
                    <AffairCategoryFilter categories={categories} value={category}
                        onChange={v => { setCategory(v); setPage(1); }} trans={trans} />
                </MobileFilters>

                <div className="flex-grow-1" />

                {/* View toggle */}
                <div className="btn-group btn-group-sm flex-shrink-0">
                    {[{ key: 'table', icon: 'fa-list' }, { key: 'card', icon: 'fa-th' }, { key: 'kanban', icon: 'fa-columns' }].map(v => (
                        <button key={v.key}
                            className={`btn ${viewType === v.key ? 'btn-primary' : 'btn-secondary'}`}
                            onClick={() => setViewType(v.key)}
                            title={v.key}
                        >
                            <i className={`fas ${v.icon}`} />
                        </button>
                    ))}
                </div>

                {/* New opportunity */}
                <button className="btn btn-sm btn-success flex-shrink-0" onClick={() => setShowModal(true)}>
                    <i className="fas fa-plus me-1" />{trans.new_opportunity ?? 'New opportunity'}
                </button>
            </div>

            {viewType === 'table' && (
                <OpportunitiesTable
                    items={items}
                    loading={loading}
                    trans={trans}
                    onSort={handleSort}
                    sortField={sortField}
                    sortAsc={sortAsc}
                    currency={currency}
                    locale={locale}
                    withCategory={categories.length > 0}
                />
            )}
            {viewType === 'card' && (
                <OpportunityCards items={items} loading={loading} trans={trans} currency={currency} locale={locale} />
            )}
            {viewType === 'kanban' && (
                <KanbanBoard endpoints={endpoints} trans={trans} currency={currency} locale={locale} />
            )}

            {meta && viewType !== 'kanban' && (
                <div className="d-flex justify-content-between align-items-center mt-2">
                    <small className="text-muted">
                        {meta.total} {trans.list ?? 'opportunities'} — {trans.page ?? 'Page'} {meta.current_page}/{meta.last_page}
                    </small>
                    <Pagination meta={meta} around={2} jumpButtons ulClassName="pagination pagination-sm mb-0" onPage={handlePage} />
                </div>
            )}

            {showModal && (
                <CreateModal
                    endpoints={endpoints}
                    trans={trans}
                    onClose={() => setShowModal(false)}
                />
            )}
        </div>
    );
}

// ---------------------------------------------------------------------------
// Main component
// ---------------------------------------------------------------------------

export default function OpportunitiesIndex({ kpi, chart, activities, byCompany, byAmount, endpoints, trans, companieId = null }) {
    const [activeTab, setActiveTab] = useIndexTab('opportunities_index_tab', { forced: companieId ? 'list' : null });
    const currency = trans.currency ?? 'EUR';
    const locale   = trans.locale   ?? 'fr-FR';

    return (
        <div className="card card-outline card-danger mb-3">
            <div className="card-header p-2">
                <ul className="nav nav-pills">
                    <li className="nav-item">
                        <a className={`nav-link ${activeTab === 'dashboard' ? 'active' : ''}`}
                            href="#" onClick={e => { e.preventDefault(); setActiveTab('dashboard'); }}>
                            {trans.dashboard ?? 'Dashboard'}
                        </a>
                    </li>
                    <li className="nav-item">
                        <a className={`nav-link ${activeTab === 'list' ? 'active' : ''}`}
                            href="#" onClick={e => { e.preventDefault(); setActiveTab('list'); }}>
                            {trans.list ?? 'Opportunities list'}
                        </a>
                    </li>
                </ul>
            </div>
            <div className="card-body">
                {activeTab === 'dashboard' && (
                    <DashboardTab
                        kpi={kpi}
                        chart={chart}
                        activities={activities}
                        byCompany={byCompany}
                        byAmount={byAmount}
                        trans={trans}
                        currency={currency}
                        locale={locale}
                    />
                )}
                {activeTab === 'list' && (
                    <ListTab
                        endpoints={endpoints}
                        trans={trans}
                        currency={currency}
                        locale={locale}
                        companieId={companieId}
                    />
                )}
            </div>
        </div>
    );
}
