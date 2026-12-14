import React, { useState, useEffect, useRef, useCallback } from 'react';
import QuoteRateWidget from './dashboard/widgets/QuoteRateWidget.jsx';
import { DataTable, Pagination, StatusBadge, StatusFilter, MobileFilters, useIndexTab, IndexCard, IndexCardGrid, todayIso, daysPast } from './table';
import { csrfToken, apiFetch } from '../lib/http';
import { formatDate, formatCurrency } from '../utils';
import { CreateAddressSubModal, CreateContactSubModal } from './company/CompanySubModals';
import QuoteLossStats from './quotes/QuoteLossStats.jsx';
import { affairCategoryColumn, AffairCategoryFilter, AffairCategoryField } from './affairs/affairCategory.jsx';
import GuideHelp from './GuideHelp';

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

const STATUS_CONFIG = {
    1: { badge: 'text-bg-info',      label: 'open' },
    2: { badge: 'text-bg-warning',   label: 'send' },
    3: { badge: 'text-bg-success',   label: 'win' },
    4: { badge: 'text-bg-danger',    label: 'lost' },
    5: { badge: 'text-bg-secondary', label: 'closed' },
    6: { badge: 'text-bg-dark',      label: 'obsolete' },
};

// ---------------------------------------------------------------------------
// KPI Cards + top customer below each
// ---------------------------------------------------------------------------

const RANK_STYLES = [
    { bg: '#ffc107', color: '#000' },
    { bg: '#adb5bd', color: '#fff' },
    { bg: '#cd7f32', color: '#fff' },
];

function CustomerMini({ customer, rank, trans }) {
    if (!customer) return null;
    const { bg, color } = RANK_STYLES[rank];
    const name = customer.companie?.label ?? 'internal';
    return (
        <div className="d-flex align-items-center mb-3" style={{ gap: '0.5rem' }}>
            <span style={{
                width: 20, height: 20, borderRadius: '50%', flexShrink: 0,
                background: bg, color, fontSize: '0.7rem', fontWeight: 700,
                display: 'inline-flex', alignItems: 'center', justifyContent: 'center',
            }}>
                {rank + 1}
            </span>
            <span style={{ fontSize: '0.82rem', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', flex: 1 }} title={name}>
                {name}
            </span>
            <span className="badge text-bg-secondary" style={{ fontSize: '0.72rem' }}>{customer.quote_count}</span>
        </div>
    );
}

function KPICards({ kpi, topCustomers, trans }) {
    const customers = topCustomers ?? [];
    return (
        <div className="row">
            <div className="col-lg-4">
                <div className="small-box text-bg-success">
                    <div className="inner">
                        <h3>{kpi.averageAmount}</h3>
                        <p>{trans.average_quote_amount}</p>
                    </div>
                    <i className="small-box-icon fas fa-shipping-fast" aria-hidden="true" />
                </div>
                <CustomerMini customer={customers[0]} rank={0} trans={trans} />
            </div>
            <div className="col-lg-4">
                <div className="small-box text-bg-info">
                    <div className="inner">
                        <h3>{kpi.conversionRate} %</h3>
                        <p>{trans.quote_conversion_rate}</p>
                    </div>
                    <i className="small-box-icon fas fa-file-invoice-dollar" aria-hidden="true" />
                </div>
                <CustomerMini customer={customers[1]} rank={1} trans={trans} />
            </div>
            <div className="col-lg-4">
                <div className="small-box text-bg-primary">
                    <div className="inner">
                        <h3>{kpi.responseRate} %</h3>
                        <p>{trans.quote_response_rate}</p>
                    </div>
                    <i className="small-box-icon fas fa-chart-line" aria-hidden="true" />
                </div>
                <CustomerMini customer={customers[2]} rank={2} trans={trans} />
            </div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// (PieChart supprimé — remplacé par QuoteRateWidget qui utilise DonutChart)
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Line Chart — pure React SVG, no Chart.js dependency
// ---------------------------------------------------------------------------

const CHART_BLUE   = 'rgba(60,141,188,0.9)';
const CHART_ORANGE = 'rgba(240,173,78,0.85)';

function shortAmount(v) {
    if (v >= 1_000_000) return `${(v / 1_000_000).toFixed(1)}M`;
    if (v >= 1_000)     return `${(v / 1_000).toFixed(0)}k`;
    return String(Math.round(v));
}

function niceMax(value) {
    if (value <= 0) return 100;
    const exp = Math.pow(10, Math.floor(Math.log10(value)));
    return Math.ceil(value / exp) * exp;
}

function buildMonthlyData(items) {
    return Array.from({ length: 12 }, (_, i) => {
        const found = (items ?? []).find(d => d.month === i + 1);
        return found ? parseFloat(found.quoteSum) : 0;
    });
}

function LineChart({ chartData, trans }) {
    const [hovered, setHovered] = useState(null);

    const MONTHS = [
        trans.jan, trans.feb, trans.mar, trans.apr, trans.may, trans.jun,
        trans.jul, trans.aug, trans.sep, trans.oct, trans.nov, trans.dec,
    ];

    const current  = buildMonthlyData(chartData.quoteMonthlyRecap);
    const previous = buildMonthlyData(chartData.quoteMonthlyRecapPreviousYear);

    // Layout
    const W = 560, H = 260;
    const PAD = { top: 16, right: 16, bottom: 36, left: 52 };
    const plotW = W - PAD.left - PAD.right;
    const plotH = H - PAD.top - PAD.bottom;

    const maxVal  = niceMax(Math.max(...current, ...previous, 1));
    const Y_TICKS = 4;

    const xPos = (i) => PAD.left + (i / 11) * plotW;
    const yPos = (v) => PAD.top + plotH - Math.min(v / maxVal, 1) * plotH;

    const linePath = (data) =>
        data.map((v, i) => `${i === 0 ? 'M' : 'L'} ${xPos(i).toFixed(1)} ${yPos(v).toFixed(1)}`).join(' ');

    const areaPath = (data) =>
        `${linePath(data)} L ${xPos(11).toFixed(1)} ${(PAD.top + plotH).toFixed(1)} L ${xPos(0).toFixed(1)} ${(PAD.top + plotH).toFixed(1)} Z`;

    // Tooltip (SVG-native, avoids DOM positioning issues)
    const renderTooltip = () => {
        if (hovered === null) return null;
        const cv   = current[hovered];
        const pv   = previous[hovered];
        const tipW = 92, tipH = 52;
        const tx   = hovered > 8 ? xPos(hovered) - tipW - 8 : xPos(hovered) + 10;
        const ty   = PAD.top + 4;
        return (
            <g pointerEvents="none">
                <line x1={xPos(hovered)} y1={PAD.top} x2={xPos(hovered)} y2={PAD.top + plotH}
                    stroke="#ccc" strokeWidth="1" strokeDasharray="4,2" />
                <rect x={tx} y={ty} width={tipW} height={tipH} rx="4"
                    fill="white" stroke="#ddd" strokeWidth="1"
                    style={{ filter: 'drop-shadow(0 1px 3px rgba(0,0,0,.12))' }} />
                <text x={tx + 8} y={ty + 14} fontSize="10" fontWeight="700" fill="#333">
                    {MONTHS[hovered]}
                </text>
                <circle cx={tx + 10} cy={ty + 28} r={4} fill={CHART_BLUE} />
                <text x={tx + 18} y={ty + 32} fontSize="10" fill="#333">{shortAmount(cv)}</text>
                <circle cx={tx + 10} cy={ty + 42} r={4} fill={CHART_ORANGE} />
                <text x={tx + 18} y={ty + 46} fontSize="10" fill="#333">{shortAmount(pv)}</text>
            </g>
        );
    };

    return (
        <div>
            <svg viewBox={`0 0 ${W} ${H}`} style={{ width: '100%', display: 'block' }}>
                {/* Y-axis grid + labels */}
                {Array.from({ length: Y_TICKS + 1 }, (_, i) => {
                    const v = (maxVal / Y_TICKS) * i;
                    const y = yPos(v);
                    return (
                        <g key={i}>
                            <line x1={PAD.left} y1={y} x2={PAD.left + plotW} y2={y}
                                stroke={i === 0 ? '#ccc' : '#efefef'} strokeWidth="1" />
                            <text x={PAD.left - 6} y={y + 4} textAnchor="end" fontSize="10" fill="#999">
                                {shortAmount(v)}
                            </text>
                        </g>
                    );
                })}

                {/* Area fill — current year */}
                <path d={areaPath(current)} fill="rgba(60,141,188,0.08)" />

                {/* Lines */}
                <path d={linePath(previous)} fill="none"
                    stroke={CHART_ORANGE} strokeWidth="2" strokeDasharray="6,3" />
                <path d={linePath(current)} fill="none"
                    stroke={CHART_BLUE} strokeWidth="2.5" />

                {/* X-axis labels + hit zones */}
                {MONTHS.map((m, i) => (
                    <g key={i}
                        onMouseEnter={() => setHovered(i)}
                        onMouseLeave={() => setHovered(null)}
                        style={{ cursor: 'default' }}>
                        <rect x={xPos(i) - plotW / 24} y={PAD.top}
                            width={plotW / 12} height={plotH + 24}
                            fill="transparent" />
                        <text x={xPos(i)} y={H - 6}
                            textAnchor="middle" fontSize="10" fill="#666">
                            {m.substring(0, 3)}
                        </text>
                        {/* Dots */}
                        <circle cx={xPos(i)} cy={yPos(current[i])}
                            r={hovered === i ? 5 : 3}
                            fill={CHART_BLUE} stroke="#fff" strokeWidth="1.5"
                            style={{ transition: 'r 0.1s' }} />
                        <circle cx={xPos(i)} cy={yPos(previous[i])}
                            r={hovered === i ? 5 : 3}
                            fill={CHART_ORANGE} stroke="#fff" strokeWidth="1.5"
                            style={{ transition: 'r 0.1s' }} />
                    </g>
                ))}

                {renderTooltip()}
            </svg>

            {/* Legend */}
            <div className="d-flex justify-content-center mt-1" style={{ gap: '1.5rem' }}>
                {[
                    { color: CHART_BLUE,   dash: false, label: trans.quote_forecast },
                    { color: CHART_ORANGE, dash: true,  label: trans.quote_last_year },
                ].map(({ color, dash, label }) => (
                    <div key={label} className="d-flex align-items-center" style={{ gap: '6px', fontSize: '0.78rem', color: 'var(--bs-body-color)' }}>
                        <svg width="22" height="10">
                            <line x1="0" y1="5" x2="22" y2="5"
                                stroke={color} strokeWidth="2"
                                strokeDasharray={dash ? '5,3' : undefined} />
                        </svg>
                        {label}
                    </div>
                ))}
            </div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// Quotes by User KPI
// ---------------------------------------------------------------------------

function QuotesByUser({ quotesByUser, trans }) {
    return (
        <div className="quote-kpi-list">
            {Object.entries(quotesByUser ?? {}).map(([userId, quotes]) => {
                // Relation Eloquent sérialisée en snake_case (UserManagement → user_management)
                const name    = quotes[0]?.user_management?.name ?? 'N/A';
                const getSum  = (statu) => quotes.filter(q => q.statu === statu).reduce((s, q) => s + (q.total ?? 0), 0);
                return (
                    <div key={userId} className="quote-kpi-item border rounded p-2 mb-2">
                        <div className="fw-bold mb-2 text-truncate">{name}</div>
                        <div className="d-flex flex-wrap">
                            <span className="badge text-bg-info m-1">{trans.open}: {getSum(1)}</span>
                            <span className="badge text-bg-warning m-1">{trans.send}: {getSum(2)}</span>
                            <span className="badge text-bg-success m-1">{trans.win}: {getSum(3)}</span>
                            <span className="badge text-bg-danger m-1">{trans.lost}: {getSum(4)}</span>
                            <span className="badge text-bg-secondary m-1">{trans.closed}: {getSum(5)}</span>
                            <span className="badge text-bg-dark m-1">{trans.obsolete}: {getSum(6)}</span>
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

// ---------------------------------------------------------------------------
// Dashboard Tab
// ---------------------------------------------------------------------------

function DashboardTab({ kpi, chartData, topCustomers, quotesByUser, endpoints, trans }) {
    return (
        <div>
            <KPICards kpi={kpi} topCustomers={topCustomers} trans={trans} />
            <div className="row">
                <div className="col-md-3 mb-3">
                    <QuoteRateWidget
                        data={chartData.quotesDataRate}
                        trans={{ ...trans, quote_rate_title: trans.statistiques }}
                    />
                </div>
                <div className="col-lg-6">
                    <div className="card card-violet mb-3">
                        <div className="card-header">
                            <h3 className="card-title"><i className="fas fa-chart-bar me-1" />{trans.monthly_recap}</h3>
                        </div>
                        <div className="card-body">
                            <LineChart chartData={chartData} trans={trans} />
                        </div>
                    </div>
                </div>
                <div className="col-md-3">
                    <div className="card card-orange mb-3">
                        <div className="card-header">
                            <h3 className="card-title"><i className="fas fa-users me-1" />{trans.statistiques}</h3>
                        </div>
                        <div className="card-body">
                            <QuotesByUser quotesByUser={quotesByUser} trans={trans} />
                        </div>
                    </div>
                </div>
            </div>
            <QuoteLossStats
                endpoint={endpoints?.lossStats}
                trans={trans.losses ?? {}}
                currency={trans.currency}
                locale={trans.locale}
            />
        </div>
    );
}

// ---------------------------------------------------------------------------
// Status Badge
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Status Filter
// ---------------------------------------------------------------------------

const ALL_STATUSES = [1, 2, 3, 4, 5, 6];

// ---------------------------------------------------------------------------
// Quotes Table — colonnes déclarées, rendu par le DataTable partagé
// ---------------------------------------------------------------------------

const LS_COL_ORDER     = 'quotes_table_col_order';
const LS_HIDDEN_COLS   = 'quotes_table_hidden_cols';

function quoteColumns(trans, withCategory = false) {
    return [
        ...baseQuoteColumns(trans),
        ...(withCategory ? [affairCategoryColumn(trans)] : []),
    ];
}

function baseQuoteColumns(trans) {
    return [
        { key: 'code',          label: trans.code,          sortable: true,
          render: q => <code>{q.code}</code>, filter: 'text', mobile: 'title', mobileRender: q => q.code },
        { key: 'label',         label: trans.label,         sortable: true,
          filter: 'text', mobile: 'subtitle' },
        { key: 'client',        label: trans.client,        sortable: 'companie',
          render: q => q.companie?.label ?? '—', filterValue: q => q.companie?.label, filter: 'text', mobile: 'subtitle', mobileOrder: 1 },
        { key: 'contact',       label: trans.contact,       sortable: true,
          render: q => q.contact?.name ?? '—', filterValue: q => q.contact?.name, filter: 'text' },
        { key: 'validity_date', label: trans.validity_date, sortable: true,
          render: q => formatDate(q.validity_date, trans.locale), filter: 'date' },
        { key: 'status',        label: trans.status,        sortable: 'statu',
          render: q => <StatusBadge statu={q.statu} config={STATUS_CONFIG} trans={trans} fallback="value" />, mobile: 'badge' },
        { key: 'lines',         label: trans.lines,         sortable: 'quote_lines_count', align: 'center',
          render: q => <span className="badge text-bg-secondary">{q.quote_lines_count}</span> },
        { key: 'created_at',    label: trans.created_at,    sortable: true,
          filter: 'date' },
        { key: 'total',         label: trans.total,         sortable: 'total_amount', align: 'right', bold: true,
          render: q => (q.total_amount > 0
              ? formatCurrency(q.total_amount, trans.currency, trans.locale)
              : <span className="text-muted">—</span>),
          total: { value: q => q.total_amount ?? 0, format: sum => formatCurrency(sum, trans.currency, trans.locale) },
          mobile: 'amount', mobileRender: q => (q.total_amount > 0 ? formatCurrency(q.total_amount, trans.currency, trans.locale) : null) },
    ];
}

function QuotesTable({ quotes, loading, sortField, sortAsc, onSort, trans, withCategory }) {
    return (
        <DataTable
            rows={quotes}
            columns={quoteColumns(trans, withCategory)}
            loading={loading}
            trans={trans}
            sortField={sortField}
            sortAsc={sortAsc}
            onSort={onSort}
            storage={{ order: LS_COL_ORDER, hidden: LS_HIDDEN_COLS }}
            rowHref={q => q.url}
        />
    );
}

// ---------------------------------------------------------------------------
// Quote Cards
// ---------------------------------------------------------------------------

// Devis ouvert ou envoyé dont la date de validité est passée : le client ne peut plus
// l'accepter en l'état, c'est l'information à voir en premier sur la carte.
const OPEN_STATUSES = [1, 2];

function QuoteCards({ quotes, loading, trans }) {
    const today = todayIso();
    return (
        <IndexCardGrid items={quotes} loading={loading} emptyText={trans.no_results} renderCard={q => {
            const expired = OPEN_STATUSES.includes(q.statu) && daysPast(q.validity_date, today) > 0;
            return (
                <IndexCard
                    href={q.url}
                    status={STATUS_CONFIG[q.statu]?.badge}
                    code={q.code}
                    badges={<StatusBadge statu={q.statu} config={STATUS_CONFIG} trans={trans} fallback="value" />}
                    title={q.label}
                    details={[
                        { icon: 'fa-building', text: q.companie?.label ?? '—', title: q.companie?.label },
                        { icon: 'fa-user',     text: q.contact?.name, title: q.contact?.name },
                    ]}
                    meta={[
                        { icon: expired ? 'fa-exclamation-triangle' : 'fa-calendar-alt', danger: expired, title: trans.validity_date,
                          text: <>{q.validity_date ? formatDate(q.validity_date, trans.locale) : '—'}{expired && trans.expired && <span className="ms-1">({trans.expired})</span>}</> },
                        { icon: 'fa-list', text: String(q.quote_lines_count ?? 0), title: trans.lines },
                    ]}
                    amount={q.total_amount > 0 ? formatCurrency(q.total_amount, trans.currency, trans.locale) : null}
                />
            );
        }} />
    );
}

// ---------------------------------------------------------------------------
// Kanban Board (simple column per status)
// ---------------------------------------------------------------------------

function KanbanBoard({ quotes, trans }) {
    const byStatus = {};
    ALL_STATUSES.forEach(s => { byStatus[s] = []; });
    quotes.forEach(q => { if (byStatus[q.statu]) byStatus[q.statu].push(q); });

    return (
        <div className="d-flex gap-2" style={{ overflowX: 'auto', paddingBottom: 8 }}>
            {ALL_STATUSES.map(statu => {
                const cfg   = STATUS_CONFIG[statu];
                const items = byStatus[statu];
                return (
                    <div key={statu} className="card mb-3" style={{ minWidth: 220, flex: '0 0 220px' }}>
                        <div className={`card-header py-1 px-2 ${cfg.badge.replace(/^(badge|text-bg)-/, 'bg-')} text-white`}>
                            <strong>{trans[cfg.label]}</strong>
                            <span className="badge text-bg-light ms-1">{items.length}</span>
                        </div>
                        <div className="card-body p-1" style={{ maxHeight: 500, overflowY: 'auto' }}>
                            {items.map(q => (
                                <div key={q.id} className="card mb-1 shadow-sm">
                                    <div className="card-body py-1 px-2">
                                        <p className="mb-0 small fw-bold">{q.label}</p>
                                        <p className="mb-0 small text-muted">{q.companie?.label ?? '—'}</p>
                                        <a href={q.url} className="btn btn-sm btn-info mt-1">
                                            <i className="fas fa-eye" />
                                        </a>
                                    </div>
                                </div>
                            ))}
                            {items.length === 0 && <p className="text-muted small text-center py-2">—</p>}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

// ---------------------------------------------------------------------------
// Sub-modal: Create Address
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Sub-modal: Create Contact
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Create Quote Modal
// ---------------------------------------------------------------------------

function CreateModal({ show, onClose, endpoints, trans, initialTemplateId = null }) {
    const [selectData, setSelectData]         = useState(null);
    const [templates, setTemplates]           = useState([]);
    const [addresses, setAddresses]           = useState([]);
    const [contacts, setContacts]             = useState([]);
    const [errors, setErrors]                 = useState({});
    const [saving, setSaving]                 = useState(false);
    const [showAddrModal, setShowAddrModal]   = useState(false);
    const [showCtctModal, setShowCtctModal]   = useState(false);

    const [form, setForm] = useState({
        code:                             '',
        label:                            '',
        customer_reference:               '',
        companies_id:                     '',
        companies_contacts_id:            '',
        companies_addresses_id:           '',
        accounting_payment_conditions_id: '',
        accounting_payment_methods_id:    '',
        accounting_deliveries_id:         '',
        user_id:                          '',
        validity_date:                    '',
        comment:                          '',
        template_id:                      '',
        affair_category_id:               '',
    });

    // Trames proposées comme point de départ ; la liste est courte, on la charge en entier.
    useEffect(() => {
        if (!show || !endpoints.templates) return;
        apiFetch(endpoints.templates)
            .then(data => {
                const list = data.data ?? [];
                setTemplates(list);
                const preset = list.find(t => String(t.id) === String(initialTemplateId ?? ''));
                if (preset) {
                    setForm(f => ({
                        ...f,
                        template_id: String(preset.id),
                        label: !f.label || f.label === '-' ? preset.label : f.label,
                    }));
                }
            })
            .catch(() => setTemplates([]));
    }, [show, initialTemplateId]);

    const handleTemplateChange = (templateId) => {
        const previous = templates.find(t => String(t.id) === String(form.template_id));
        const next     = templates.find(t => String(t.id) === String(templateId));
        setForm(f => ({
            ...f,
            template_id: templateId,
            // Le libellé suit la trame tant que l'utilisateur ne l'a pas personnalisé.
            label: next && (!f.label || f.label === '-' || f.label === previous?.label) ? next.label : f.label,
        }));
    };

    useEffect(() => {
        if (!show || selectData) return;
        apiFetch(endpoints.selectData).then(data => {
            setSelectData(data);
            setForm(f => ({
                ...f,
                code:                             data.next_code ?? '',
                label:                            '-',
                accounting_payment_conditions_id: data.payment_conditions.find(x => x.default)?.id ?? '',
                accounting_payment_methods_id:    data.payment_methods.find(x => x.default)?.id ?? '',
                accounting_deliveries_id:         data.deliveries.find(x => x.default)?.id ?? '',
                user_id:                          data.current_user_id ? String(data.current_user_id) : '',
                validity_date:                    (() => {
                    const days = data.validity_days ?? 0;
                    if (!days) return '';
                    const d = new Date();
                    d.setDate(d.getDate() + days);
                    return d.toISOString().slice(0, 10);
                })(),
            }));
        });
    }, [show]);

    const reloadAddressesContacts = (companyId) => {
        const addrUrl = endpoints.addresses.replace('__ID__', companyId);
        const ctctUrl = endpoints.contacts.replace('__ID__', companyId);
        Promise.all([apiFetch(addrUrl), apiFetch(ctctUrl)]).then(([addrData, ctct]) => {
            // addressesJson retourne { addresses, default_address_id, default_contact_id }
            const addr             = addrData.addresses ?? addrData;
            const docAddrId        = addrData.default_address_id ? String(addrData.default_address_id) : null;
            const docCtctId        = addrData.default_contact_id ? String(addrData.default_contact_id) : null;

            setAddresses(addr);
            setContacts(ctct);

            // Priorité : companies_document_defaults (quote) > champ default=1 > seule entrée > vide
            const resolveId = (docId, list) => {
                if (docId && list.some(x => String(x.id) === docId)) return docId;
                const byDefault = list.find(x => x.default == 1);
                if (byDefault) return String(byDefault.id);
                if (list.length === 1) return String(list[0].id);
                return '';
            };

            setForm(f => ({
                ...f,
                companies_addresses_id: resolveId(docAddrId, addr),
                companies_contacts_id:  resolveId(docCtctId, ctct),
                // Conditions de règlement du client, sinon celles déjà proposées.
                ...(addrData.payment_condition_id ? { accounting_payment_conditions_id: String(addrData.payment_condition_id) } : {}),
                ...(addrData.payment_method_id    ? { accounting_payment_methods_id:    String(addrData.payment_method_id) }    : {}),
            }));
        });
    };

    const handleCompanyChange = (companyId) => {
        setForm(f => ({ ...f, companies_id: companyId, companies_addresses_id: '', companies_contacts_id: '' }));
        setAddresses([]);
        setContacts([]);
        if (companyId) reloadAddressesContacts(companyId);
    };

    const handleAddressCreated = (newAddr) => {
        setAddresses(prev => [...prev, newAddr]);
        setForm(f => ({ ...f, companies_addresses_id: String(newAddr.id) }));
    };

    const handleContactCreated = (newCtct) => {
        setContacts(prev => [...prev, newCtct]);
        setForm(f => ({ ...f, companies_contacts_id: String(newCtct.id) }));
    };

    const set = (field) => (e) => setForm(f => ({ ...f, [field]: e.target.value }));

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true);
        setErrors({});
        try {
            const res = await apiFetch(endpoints.store, {
                method: 'POST',
                body:   JSON.stringify(form),
            });
            window.location.href = res.redirect;
        } catch (err) {
            setErrors(err.errors ?? {});
            setSaving(false);
        }
    };

    if (!show) return null;

    const fieldError = (field) =>
        errors[field] ? <span className="text-danger small">{errors[field][0]}</span> : null;

    const hasCompany = !!form.companies_id;

    return (
        <>
            <div className="modal fade show d-block" tabIndex="-1" style={{ background: 'rgba(0,0,0,.5)' }}>
                <div className="modal-dialog modal-dialog-centered modal-xl">
                    <div className="modal-content">
                        <div className="modal-header bg-success">
                            <h5 className="modal-title text-white">{trans.new_quote}<GuideHelp guide="devis-avance" section="creer-le-devis-ou-partir-dune-trame" /></h5>
                            <button type="button" onClick={onClose} aria-label="Close" className="btn-close btn-close-white float-end"></button>
                        </div>
                        <form onSubmit={handleSubmit}>
                            <div className="modal-body">
                                {!selectData && <div className="text-center py-4"><i className="fas fa-spinner fa-spin fa-2x" /></div>}
                                {selectData && (
                                    <div className="card card-body mb-3">
                                        {templates.length > 0 && (
                                            <div className="row gx-2">
                                                <div className="mb-3 col-md-12">
                                                    <label><i className="fas fa-layer-group me-1 text-info" />{trans.start_from_template}</label>
                                                    <select className="form-select" value={form.template_id} onChange={e => handleTemplateChange(e.target.value)}>
                                                        <option value="">{trans.no_template}</option>
                                                        {templates.map(t => (
                                                            <option key={t.id} value={t.id}>
                                                                {t.label} ({t.quote_lines_count} {String(trans.lines ?? '').toLowerCase()})
                                                            </option>
                                                        ))}
                                                    </select>
                                                    {fieldError('template_id')}
                                                </div>
                                            </div>
                                        )}
                                        <div className="row gx-2">
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.code}</label>
                                                <input className="form-control" value={form.code} onChange={set('code')} />
                                                {fieldError('code')}
                                            </div>
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.label}</label>
                                                <input className="form-control" value={form.label} onChange={set('label')} />
                                                {fieldError('label')}
                                            </div>
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.customer_reference}</label>
                                                <input className="form-control" value={form.customer_reference} onChange={set('customer_reference')} />
                                            </div>
                                        </div>
                                        <div className="row gx-2">
                                            {/* Company */}
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.company} *</label>
                                                <select className="form-select" value={form.companies_id} onChange={e => handleCompanyChange(e.target.value)}>
                                                    <option value="">—</option>
                                                    {selectData.companies.map(c => (
                                                        <option key={c.id} value={c.id}>{c.label}</option>
                                                    ))}
                                                </select>
                                                {fieldError('companies_id')}
                                            </div>
                                            {/* Address + button */}
                                            <div className="mb-3 col-md-4">
                                                <label className="d-flex justify-content-between align-items-center">
                                                    <span>{trans.address} *</span>
                                                    {hasCompany && (
                                                        <button type="button" className="btn btn-sm btn-outline-primary py-0 px-1" onClick={() => setShowAddrModal(true)}>
                                                            <i className="fas fa-plus" />
                                                        </button>
                                                    )}
                                                </label>
                                                <select className="form-select" value={form.companies_addresses_id} onChange={set('companies_addresses_id')} disabled={!hasCompany}>
                                                    <option value="">—</option>
                                                    {addresses.map(a => (
                                                        <option key={a.id} value={a.id}>{a.label} — {a.adress}</option>
                                                    ))}
                                                </select>
                                                {fieldError('companies_addresses_id')}
                                            </div>
                                            {/* Contact + button */}
                                            <div className="mb-3 col-md-4">
                                                <label className="d-flex justify-content-between align-items-center">
                                                    <span>{trans.contact} *</span>
                                                    {hasCompany && (
                                                        <button type="button" className="btn btn-sm btn-outline-info py-0 px-1" onClick={() => setShowCtctModal(true)}>
                                                            <i className="fas fa-plus" />
                                                        </button>
                                                    )}
                                                </label>
                                                <select className="form-select" value={form.companies_contacts_id} onChange={set('companies_contacts_id')} disabled={!hasCompany}>
                                                    <option value="">—</option>
                                                    {contacts.map(c => (
                                                        <option key={c.id} value={c.id}>{c.name}</option>
                                                    ))}
                                                </select>
                                                {fieldError('companies_contacts_id')}
                                            </div>
                                        </div>
                                        <div className="row gx-2">
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.payment_condition} *</label>
                                                <select className="form-select" value={form.accounting_payment_conditions_id} onChange={set('accounting_payment_conditions_id')}>
                                                    <option value="">—</option>
                                                    {selectData.payment_conditions.map(x => (
                                                        <option key={x.id} value={x.id}>{x.label}</option>
                                                    ))}
                                                </select>
                                                {fieldError('accounting_payment_conditions_id')}
                                            </div>
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.payment_method} *</label>
                                                <select className="form-select" value={form.accounting_payment_methods_id} onChange={set('accounting_payment_methods_id')}>
                                                    <option value="">—</option>
                                                    {selectData.payment_methods.map(x => (
                                                        <option key={x.id} value={x.id}>{x.label}</option>
                                                    ))}
                                                </select>
                                                {fieldError('accounting_payment_methods_id')}
                                            </div>
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.delivery} *</label>
                                                <select className="form-select" value={form.accounting_deliveries_id} onChange={set('accounting_deliveries_id')}>
                                                    <option value="">—</option>
                                                    {selectData.deliveries.map(x => (
                                                        <option key={x.id} value={x.id}>{x.label}</option>
                                                    ))}
                                                </select>
                                                {fieldError('accounting_deliveries_id')}
                                            </div>
                                        </div>
                                        <div className="row gx-2">
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.assignee} *</label>
                                                <select className="form-select" value={form.user_id} onChange={set('user_id')}>
                                                    <option value="">—</option>
                                                    {selectData.users.map(u => (
                                                        <option key={u.id} value={u.id}>{u.name}</option>
                                                    ))}
                                                </select>
                                                {fieldError('user_id')}
                                            </div>
                                            <div className="mb-3 col-md-4">
                                                <label>{trans.validity_date}</label>
                                                <input type="date" className="form-control" value={form.validity_date} onChange={set('validity_date')} />
                                            </div>
                                            {selectData.affair_categories?.length > 0 && (
                                                <div className="mb-3 col-md-4">
                                                    <AffairCategoryField
                                                        categories={selectData.affair_categories}
                                                        value={form.affair_category_id}
                                                        onChange={v => setForm(f => ({ ...f, affair_category_id: v }))}
                                                        trans={trans}
                                                        error={errors.affair_category_id?.[0]}
                                                    />
                                                </div>
                                            )}
                                        </div>
                                        <div className="mb-3">
                                            <label>{trans.comment}</label>
                                            <textarea className="form-control" rows="2" value={form.comment} onChange={set('comment')} />
                                        </div>
                                    </div>
                                )}
                            </div>
                            <div className="modal-footer">
                                <button type="button" className="btn btn-secondary" onClick={onClose}>{trans.cancel}</button>
                                <button type="submit" className="btn btn-success" disabled={saving || !selectData}>
                                    {saving ? <><i className="fas fa-spinner fa-spin me-1" />{trans.saving}</> : trans.save}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            {/* Sub-modals rendered on top */}
            <CreateAddressSubModal
                show={showAddrModal}
                onClose={() => setShowAddrModal(false)}
                companiesId={form.companies_id}
                storeUrl={endpoints.storeAddress}
                onCreated={handleAddressCreated}
                trans={trans}
            />
            <CreateContactSubModal
                show={showCtctModal}
                onClose={() => setShowCtctModal(false)}
                companiesId={form.companies_id}
                storeUrl={endpoints.storeContact}
                onCreated={handleContactCreated}
                trans={trans}
            />
        </>
    );
}

// ---------------------------------------------------------------------------
// LocalStorage helpers
// ---------------------------------------------------------------------------

const LS_KEY = 'quotes_list_filters';

function loadFilters() {
    try {
        const raw = localStorage.getItem(LS_KEY);
        if (!raw) return null;
        return JSON.parse(raw);
    } catch {
        return null;
    }
}

function saveFilters(filters) {
    try { localStorage.setItem(LS_KEY, JSON.stringify(filters)); } catch {}
}

// ---------------------------------------------------------------------------
// List Tab
// ---------------------------------------------------------------------------

function ListTab({ endpoints, trans, companieId, initialTemplateId = null }) {
    const saved = loadFilters();

    const [quotes, setQuotes]         = useState([]);
    const [meta, setMeta]             = useState(null);
    const [loading, setLoading]       = useState(false);
    const [search, setSearch]         = useState(saved?.search   ?? '');
    const [statuses, setStatuses]     = useState(saved?.statuses ?? [1]);
    const [sortField, setSortField]   = useState(saved?.sortField ?? 'created_at');
    const [sortAsc, setSortAsc]       = useState(saved?.sortAsc   ?? false);
    const [page, setPage]             = useState(1);
    const [viewType, setViewType]     = useState(saved?.viewType  ?? 'table');
    const [showModal, setShowModal]   = useState(!!initialTemplateId);
    const [category, setCategory]     = useState(saved?.affairCategory ?? '');
    const [categories, setCategories] = useState([]);

    const searchTimeout = useRef(null);

    const fetchQuotes = useCallback((opts = {}) => {
        setLoading(true);
        const params = new URLSearchParams({
            search:   opts.search   ?? search,
            sort:     opts.sort     ?? sortField,
            asc:      opts.asc      ?? sortAsc ? '1' : '0',
            page:     opts.page     ?? page,
        });
        (opts.statuses ?? statuses).forEach(s => params.append('statuses[]', s));
        if (companieId) params.set('company_id', companieId);
        if (category) params.set('affair_category_id', category);

        apiFetch(`${endpoints.list}?${params}`)
            .then(data => { setQuotes(data.data); setMeta(data.meta); setCategories(data.affair_categories ?? []); })
            .finally(() => setLoading(false));
    }, [search, sortField, sortAsc, page, statuses, category, endpoints.list, companieId]);

    useEffect(() => { fetchQuotes(); }, [sortField, sortAsc, page, statuses, category]);

    const handleSearch = (val) => {
        setSearch(val);
        clearTimeout(searchTimeout.current);
        searchTimeout.current = setTimeout(() => {
            setPage(1);
            fetchQuotes({ search: val, page: 1 });
        }, 400);
    };

    // Persist filters whenever they change
    useEffect(() => {
        saveFilters({ search, statuses, sortField, sortAsc, viewType, affairCategory: category });
    }, [search, statuses, sortField, sortAsc, viewType, category]);

    const handleCategoryChange = (next) => {
        setCategory(next);
        setPage(1);
    };

    const handleSort = (field) => {
        const asc = field === sortField ? !sortAsc : true;
        setSortField(field);
        setSortAsc(asc);
    };

    const handleStatusChange = (next) => {
        setStatuses(next);
        setPage(1);
    };

    return (
        <div>
            {/* Toolbar — all controls on one line */}
            <div className="d-flex flex-wrap align-items-center mb-2" style={{ gap: '0.5rem' }}>
                {/* Search */}
                <div className="input-group input-group-sm flex-shrink-0" style={{ width: 200 }}>
                    <span className="input-group-text"><i className="fas fa-search" /></span>
                    <input
                        type="text"
                        className="form-control"
                        placeholder={trans.search}
                        value={search}
                        onChange={e => handleSearch(e.target.value)}
                    />
                </div>

                {/* Status filter */}
                <MobileFilters count={(statuses.length === ALL_STATUSES.length ? 0 : statuses.length) + (category ? 1 : 0)} trans={trans}>
                    <StatusFilter config={STATUS_CONFIG} ids={ALL_STATUSES} selected={statuses} onChange={handleStatusChange} trans={trans} allowEmpty={false} fallback="value" />
                    <AffairCategoryFilter categories={categories} value={category} onChange={handleCategoryChange} trans={trans} />
                </MobileFilters>

                {/* Spacer */}
                <div className="flex-grow-1" />

                {/* View toggle */}
                <div className="btn-group btn-group-sm flex-shrink-0">
                    {[
                        { key: 'table',  icon: 'fa-list' },
                        { key: 'card',   icon: 'fa-th' },
                        { key: 'kanban', icon: 'fa-columns' },
                    ].map(v => (
                        <button
                            key={v.key}
                            className={`btn ${viewType === v.key ? 'btn-primary' : 'btn-secondary'}`}
                            onClick={() => setViewType(v.key)}
                            title={v.key}
                        >
                            <i className={`fas ${v.icon}`} />
                        </button>
                    ))}
                </div>

                {/* New quote */}
                <button className="btn btn-sm btn-success flex-shrink-0" onClick={() => setShowModal(true)}>
                    <i className="fas fa-plus me-1" />{trans.new_quote}
                </button>
            </div>

            {/* Quote views */}
            {viewType === 'table' && (
                <QuotesTable quotes={quotes} loading={loading} sortField={sortField} sortAsc={sortAsc} onSort={handleSort} trans={trans} withCategory={categories.length > 0} />
            )}
            {viewType === 'card' && (
                <QuoteCards quotes={quotes} loading={loading} trans={trans} />
            )}
            {!loading && viewType === 'kanban' && (
                <KanbanBoard quotes={quotes} trans={trans} />
            )}

            <Pagination meta={meta} ulClassName="pagination pagination-sm justify-content-end" onPage={setPage} />

            <CreateModal
                show={showModal}
                onClose={() => setShowModal(false)}
                endpoints={endpoints}
                trans={trans}
                initialTemplateId={initialTemplateId}
            />
        </div>
    );
}

// ---------------------------------------------------------------------------
// Templates Tab — trames de devis
// ---------------------------------------------------------------------------

function TemplatesTab({ endpoints, trans }) {
    const [templates, setTemplates] = useState(null);
    const [search, setSearch]       = useState('');
    const [startFrom, setStartFrom] = useState(null);

    const load = useCallback(() => {
        const params = new URLSearchParams(search ? { search } : {});
        apiFetch(`${endpoints.templates}?${params}`)
            .then(data => setTemplates(data.data ?? []))
            .catch(() => setTemplates([]));
    }, [search, endpoints.templates]);

    useEffect(() => {
        const timer = setTimeout(load, 300);
        return () => clearTimeout(timer);
    }, [load]);

    const handleDelete = async (template) => {
        if (!window.confirm(trans.delete_template_confirm)) return;
        // La route renvoie une redirection (formulaire de la page devis) : seul le statut compte ici.
        const res = await fetch(template.destroy_url, {
            method:  'DELETE',
            headers: { 'X-CSRF-TOKEN': csrfToken(), 'Accept': 'text/html' },
        });
        if (res.ok) load();
    };

    return (
        <div>
            <div className="d-flex flex-wrap align-items-center mb-2" style={{ gap: '0.5rem' }}>
                <div className="input-group input-group-sm flex-shrink-0" style={{ width: 240 }}>
                    <span className="input-group-text"><i className="fas fa-search" /></span>
                    <input type="text" className="form-control" placeholder={trans.search}
                        value={search} onChange={e => setSearch(e.target.value)} />
                </div>
            </div>

            {templates === null ? (
                <div className="text-center py-4"><i className="fas fa-spinner fa-spin fa-2x" /></div>
            ) : templates.length === 0 ? (
                <div className="callout callout-info mb-0">{trans.no_templates_yet}</div>
            ) : (
                <div className="table-responsive">
                    <table className="table table-hover table-sm mb-0">
                        <thead className="table-light">
                            <tr>
                                <th>{trans.label}</th>
                                <th>{trans.code}</th>
                                <th className="text-end">{trans.lines}</th>
                                <th>{trans.author}</th>
                                <th>{trans.updated_at}</th>
                                <th className="text-end" />
                            </tr>
                        </thead>
                        <tbody>
                            {templates.map(t => (
                                <tr key={t.id}>
                                    <td>
                                        <a href={t.url}><i className="fas fa-layer-group me-1 text-info" />{t.label}</a>
                                        {t.comment && <div className="small text-muted text-truncate" style={{ maxWidth: 420 }}>{t.comment}</div>}
                                    </td>
                                    <td className="text-muted small">{t.code}</td>
                                    <td className="text-end">{t.quote_lines_count}</td>
                                    <td>{t.author ?? '—'}</td>
                                    <td>{t.updated_at}</td>
                                    <td className="text-end text-nowrap">
                                        <button className="btn btn-sm btn-success me-1" onClick={() => setStartFrom(t.id)}>
                                            <i className="fas fa-plus me-1" />{trans.new_quote}
                                        </button>
                                        <a href={t.url} className="btn btn-sm btn-outline-secondary me-1" title={trans.open_template}>
                                            <i className="fas fa-pen" />
                                        </a>
                                        <button className="btn btn-sm btn-outline-danger" title={trans.delete_template} onClick={() => handleDelete(t)}>
                                            <i className="fas fa-trash" />
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {startFrom && (
                <CreateModal
                    show
                    onClose={() => setStartFrom(null)}
                    endpoints={endpoints}
                    trans={trans}
                    initialTemplateId={startFrom}
                />
            )}
        </div>
    );
}

// ---------------------------------------------------------------------------
// Root Component
// ---------------------------------------------------------------------------

function readUrlParam(name) {
    try { return new URLSearchParams(window.location.search).get(name); } catch { return null; }
}

export default function QuotesIndex({ kpi, chartData, topCustomers, quotesByUser, endpoints, trans, companieId = null }) {
    // ?tab=templates|list ouvre directement l'onglet, ?template=ID pré-remplit « Nouveau devis ».
    const canTemplates = !companieId && !!endpoints.templates;
    const initialTemplateId = canTemplates ? readUrlParam('template') : null;
    // Onglet imposé par l'URL ou la fiche société ; sinon le dernier utilisé.
    const [forcedTab] = useState(() => {
        const tab = readUrlParam('tab');
        if (initialTemplateId) return 'list';
        if (tab === 'templates' && canTemplates) return 'templates';
        if (tab === 'list') return 'list';
        return companieId ? 'list' : null;
    });
    const [activeTab, setActiveTab] = useIndexTab('quotes_index_tab', {
        tabs: canTemplates ? ['dashboard', 'list', 'templates'] : ['dashboard', 'list'],
        forced: forcedTab,
    });

    return (
        <div className="card card-outline card-teal mb-3">
            <div className="card-header p-2">
                <ul className="nav nav-pills">
                    <li className="nav-item">
                        <a
                            className={`nav-link ${activeTab === 'dashboard' ? 'active' : ''}`}
                            href="#"
                            onClick={e => { e.preventDefault(); setActiveTab('dashboard'); }}
                        >
                            {trans.dashboard}
                        </a>
                    </li>
                    <li className="nav-item">
                        <a
                            className={`nav-link ${activeTab === 'list' ? 'active' : ''}`}
                            href="#"
                            onClick={e => { e.preventDefault(); setActiveTab('list'); }}
                        >
                            {trans.quotes_list}
                        </a>
                    </li>
                    {canTemplates && (
                        <li className="nav-item">
                            <a
                                className={`nav-link ${activeTab === 'templates' ? 'active' : ''}`}
                                href="#"
                                onClick={e => { e.preventDefault(); setActiveTab('templates'); }}
                            >
                                <i className="fas fa-layer-group me-1" />{trans.quote_templates}
                            </a>
                        </li>
                    )}
                </ul>
            </div>
            <div className="card-body p-3">
                {activeTab === 'dashboard' && (
                    <DashboardTab
                        kpi={kpi}
                        chartData={chartData}
                        topCustomers={topCustomers}
                        quotesByUser={quotesByUser}
                        endpoints={endpoints}
                        trans={trans}
                    />
                )}
                {activeTab === 'list' && (
                    <ListTab endpoints={endpoints} trans={trans} companieId={companieId} initialTemplateId={initialTemplateId} />
                )}
                {activeTab === 'templates' && (
                    <TemplatesTab endpoints={endpoints} trans={trans} />
                )}
            </div>
        </div>
    );
}
