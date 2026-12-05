import React, { useState, useEffect } from 'react';
import WidgetCard from '../WidgetCard.jsx';
import { dashboardTexts as L } from '../texts.js';

// ─── Styles inline (reproduit le CSS du dashboard.blade.php) ─────────────────

const S = {
    board: {
        display: 'flex',
        flexDirection: 'column',
        gap: '0.75rem',
    },
    lane: {
        background: '#f8f9fb',
        border: '1px solid #e6e9ef',
        borderRadius: 12,
        padding: '0.75rem',
    },
    laneDanger: {
        borderColor: '#ffd4da',
        background: '#fff6f7',
    },
    laneContent: {
        display: 'flex',
        gap: '0.65rem',
        overflowX: 'auto',
        paddingBottom: '0.25rem',
    },
    badge: {
        minWidth: 150,
        borderRadius: 10,
        color: '#fff',
        padding: '0.9rem 0.75rem',
        display: 'flex',
        flexDirection: 'column',
        alignItems: 'center',
        justifyContent: 'center',
        fontWeight: 600,
        textAlign: 'center',
        textDecoration: 'none',
        flexShrink: 0,
        fontSize: '0.85rem',
        lineHeight: 1.3,
    },
    badgeWarning: { background: '#f4b000' },
    badgeDanger:  { background: '#dc3545' },
    card: {
        minWidth: 150,
        borderRadius: 10,
        color: '#fff',
        padding: '0.9rem 0.75rem',
        lineHeight: 1.4,
        fontSize: '0.95rem',
        flexShrink: 0,
        display: 'flex',
        flexDirection: 'column',
        gap: '0.25rem',
    },
    cardWarning: { background: '#f2bf33' },
    cardDanger:  { background: '#df3345' },
    cardLink: {
        color: '#fff',
        fontWeight: 600,
        textDecoration: 'none',
        display: 'flex',
        alignItems: 'center',
        gap: '0.35rem',
        fontSize: '0.88rem',
        whiteSpace: 'nowrap',
        overflow: 'hidden',
        textOverflow: 'ellipsis',
    },
    empty: {
        minWidth: 180,
        fontWeight: 600,
        color: 'var(--bs-secondary-color)',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        padding: '0.9rem',
        fontSize: '0.85rem',
    },
    more: {
        minWidth: 90,
        borderRadius: 10,
        color: '#fff',
        textDecoration: 'none',
        display: 'inline-flex',
        alignItems: 'center',
        justifyContent: 'center',
        flexDirection: 'column',
        fontWeight: 700,
        padding: '0.9rem 0.6rem',
        flexShrink: 0,
        fontSize: '0.9rem',
        gap: '0.2rem',
    },
    moreWarning: { background: '#f4b000' },
    moreDanger:  { background: '#dc3545' },
    week: {
        border: '1px solid var(--bs-border-color)',
        borderRadius: 12,
        padding: '0.75rem',
        background: 'var(--bs-tertiary-bg)',
    },
    weekTitle: {
        fontWeight: 600,
        fontSize: '0.9rem',
        marginBottom: '0.5rem',
        display: 'flex',
        alignItems: 'center',
        gap: '0.4rem',
    },
    weekGrid: {
        display: 'grid',
        gridTemplateColumns: 'repeat(5, minmax(140px, 1fr))',
        gap: '0.5rem',
        overflowX: 'auto',
    },
    day: {
        background: 'var(--bs-body-bg)',
        border: '1px solid var(--bs-border-color)',
        borderRadius: 10,
        padding: '0.5rem',
        display: 'flex',
        flexDirection: 'column',
        gap: '0.4rem',
        minWidth: 0,
    },
    dayToday: { borderColor: '#f4b000', boxShadow: 'inset 0 3px 0 #f4b000' },
    dayHead: {
        display: 'flex',
        justifyContent: 'space-between',
        alignItems: 'baseline',
        fontWeight: 600,
        fontSize: '0.85rem',
        textTransform: 'capitalize',
    },
    dayOrder: {
        display: 'block',
        borderLeft: '3px solid #f4b000',
        background: 'var(--bs-tertiary-bg)',
        borderRadius: 6,
        padding: '0.3rem 0.45rem',
        textDecoration: 'none',
        color: 'var(--bs-body-color)',
        fontSize: '0.8rem',
        lineHeight: 1.3,
        overflow: 'hidden',
    },
    dayEmpty: {
        color: 'var(--bs-secondary-color)',
        fontSize: '0.8rem',
        fontStyle: 'italic',
    },
};

// ─── Helpers ──────────────────────────────────────────────────────────────────

function formatDate(dateStr) {
    if (!dateStr) return '—';
    try {
        const [y, m, d] = dateStr.split('-').map(Number);
        return new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit' }).format(new Date(y, m - 1, d));
    } catch {
        return dateStr;
    }
}

/**
 * Normalise les données brutes (Blade ou API) en { incoming, incomingMore, late, lateMore }.
 *
 * Format Blade : { incomingOrders, incomingOrdersCount, lateOrders, lateOrdersCount }
 *   - incomingOrders[n].orders_id, .delivery_date, .order.code  (Eloquent sérialisé)
 * Format API  : { incoming, incoming_more, late, late_more }
 */
function normalize(raw) {
    if (!raw) return { incoming: [], incomingMore: 0, late: [], lateMore: 0, week: [] };

    const isApi = 'incoming' in raw;
    return {
        incoming:     isApi ? raw.incoming     : (raw.incomingOrders ?? []),
        incomingMore: isApi ? raw.incoming_more : (raw.incomingOrdersCount ?? 0),
        late:         isApi ? raw.late          : (raw.lateOrders ?? []),
        lateMore:     isApi ? raw.late_more     : (raw.lateOrdersCount ?? 0),
        week:         raw.week ?? [],
    };
}

function dayLabel(dateStr, locale) {
    const [y, m, d] = dateStr.split('-').map(Number);
    try {
        return new Intl.DateTimeFormat(locale || 'fr-FR', { weekday: 'short', day: '2-digit', month: '2-digit' })
            .format(new Date(y, m - 1, d));
    } catch {
        return dateStr;
    }
}

function todayStr() {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

// ─── Sous-composants ──────────────────────────────────────────────────────────

function DeliveryCard({ item, variant, urlOrders, urlCalendar }) {
    const code = item.order?.code ?? `#${item.orders_id}`;
    const date = formatDate(item.delivery_date);
    const cardStyle = { ...S.card, ...(variant === 'danger' ? S.cardDanger : S.cardWarning) };

    return (
        <div style={cardStyle}>
            <a
                href={urlOrders ? `${urlOrders}${item.orders_id}` : '#'}
                style={S.cardLink}
                title={code}
            >
                <i className="fas fa-calculator" style={{ flexShrink: 0 }} />
                <span style={{ overflow: 'hidden', textOverflow: 'ellipsis' }}>{code}</span>
            </a>
            <a href={urlCalendar ?? '#'} style={{ ...S.cardLink, fontWeight: 400 }}>
                <i className="fas fa-calendar-alt" style={{ flexShrink: 0 }} />
                {date}
            </a>
        </div>
    );
}

function DeliveryLane({ items, more, variant, label, urlOrders, urlCalendar, urlAll, emptyText }) {
    const iDanger  = variant === 'danger';
    const badgeStyle = { ...S.badge, ...(iDanger ? S.badgeDanger : S.badgeWarning) };
    const moreStyle  = { ...S.more,  ...(iDanger ? S.moreDanger  : S.moreWarning) };
    const laneStyle  = { ...S.lane,  ...(iDanger ? S.laneDanger  : {}) };

    return (
        <div style={laneStyle}>
            <div style={S.laneContent}>
                {/* Badge titre */}
                <a href={urlAll ?? '#'} style={badgeStyle}>
                    {label}
                    <i className="fas fa-ban" style={{ marginTop: '0.4rem' }} />
                </a>

                {/* Cartes commandes */}
                {items.length === 0 ? (
                    <div style={S.empty}>{emptyText}</div>
                ) : (
                    items.map((item, i) => (
                        <DeliveryCard
                            key={item.orders_id ?? i}
                            item={item}
                            variant={variant}
                            urlOrders={urlOrders}
                            urlCalendar={urlCalendar}
                        />
                    ))
                )}

                {/* "+N" overflow */}
                {more > 0 && (
                    <a href={urlAll ?? '#'} style={moreStyle}>
                        +{more}
                        <i className="fas fa-arrow-circle-right" style={{ marginTop: '0.2rem' }} />
                    </a>
                )}
            </div>
        </div>
    );
}

function WeekDeliveries({ week, locale, urlOrders, urlCalendar }) {
    const today = todayStr();
    const linesText = (n) => (L.delivery_week_lines ?? ':count ligne(s)').replace(':count', n);

    return (
        <div style={S.week}>
            <a href={urlCalendar ?? '#'} style={{ ...S.weekTitle, color: 'var(--bs-body-color)', textDecoration: 'none' }}>
                <i className="fas fa-calendar-week" />
                {L.delivery_week ?? 'Livraisons de la semaine'}
            </a>
            <div style={S.weekGrid}>
                {week.map((day) => {
                    const isToday = day.date === today;
                    return (
                        <div key={day.date} style={{ ...S.day, ...(isToday ? S.dayToday : {}) }}>
                            <div style={S.dayHead}>
                                <span>{isToday ? (L.delivery_today ?? "Aujourd'hui") : dayLabel(day.date, locale)}</span>
                                <span className="badge text-bg-secondary">{day.orders.length + (day.more ?? 0)}</span>
                            </div>
                            {day.orders.length === 0 ? (
                                <div style={S.dayEmpty}>{L.delivery_day_none ?? 'Aucune livraison'}</div>
                            ) : (
                                day.orders.map((o) => (
                                    <a
                                        key={o.orders_id}
                                        href={urlOrders ? `${urlOrders}${o.orders_id}` : '#'}
                                        style={S.dayOrder}
                                        title={[o.code, o.companie_label].filter(Boolean).join(' — ')}
                                    >
                                        <div className="fw-semibold text-truncate">{o.code}</div>
                                        {o.companie_label && (
                                            <div className="text-truncate" style={{ color: 'var(--bs-secondary-color)' }}>
                                                {o.companie_label}
                                            </div>
                                        )}
                                        <div style={{ color: 'var(--bs-secondary-color)' }}>
                                            {linesText(o.lines)}
                                            {o.delivery_date !== day.date && ` · ${formatDate(o.delivery_date)}`}
                                        </div>
                                    </a>
                                ))
                            )}
                            {day.more > 0 && (
                                <a href={urlCalendar ?? '#'} className="small fw-semibold">+{day.more}</a>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

// ─── DeliveryBoardWidget ──────────────────────────────────────────────────────

/**
 * DeliveryBoardWidget — kanban incoming / late orders
 *
 * Deux modes :
 *
 *   Mode 1 — données pré-chargées (Blade → props, aucun fetch)
 *     <DeliveryBoardWidget
 *       data={{ incomingOrders, incomingOrdersCount, lateOrders, lateOrdersCount }}
 *       urls={{ orders: '/fr/orders', ordersAll: '/fr/orders', calendar: '/fr/production/calendar/orders' }}
 *       trans={trans}
 *     />
 *
 *   Mode 2 — fetch autonome (dashboard personnalisable)
 *     <DeliveryBoardWidget
 *       endpoint="/fr/kpi/delivery/board"
 *       urls={{ orders: '/fr/orders', ordersAll: '/fr/orders', calendar: '/fr/production/calendar/orders' }}
 *       trans={trans}
 *     />
 *
 * Props :
 *   data      object   — données pré-chargées (format Blade)
 *   endpoint  string   — URL de l'API (si data absent)
 *   urls      object   — { orders: base URL pour /id, ordersAll, calendar }
 *   trans     object   — { incoming_orders, late_orders, no_coming_orders,
 *                          no_late_orders, order_to_be_delivered }
 *   // WidgetCard props
 *   editMode   bool
 *   onRemove   func
 */
export default function DeliveryBoardWidget({
    data: initialData,
    endpoint,
    urls = {},
    trans = {},
    locale,
    editMode = false,
    onRemove,
}) {
    const [board, setBoard]     = useState(() => initialData ? normalize(initialData) : null);
    const [loading, setLoading] = useState(!initialData && !!endpoint);
    const [error, setError]     = useState(null);

    // Fetch autonome
    useEffect(() => {
        if (initialData || !endpoint) return;

        setLoading(true);
        setError(null);

        fetch(endpoint, {
            headers: {
                'Accept':       'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            credentials: 'same-origin',
        })
            .then(res => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .then(json => {
                setBoard(normalize(json));
                setLoading(false);
            })
            .catch(err => {
                setError(err.message ?? (L.error_loading ?? 'Erreur de chargement'));
                setLoading(false);
            });
    }, [endpoint]);

    // Ré-normaliser si les données Blade changent
    useEffect(() => {
        if (initialData) setBoard(normalize(initialData));
    }, [initialData]);

    // La semaine reste affichée même vide : ses 5 colonnes disent « rien à livrer ».
    const isEmpty = !loading && !error && (
        !board || (board.week.length === 0 && board.incoming.length === 0 && board.late.length === 0)
    );

    return (
        <WidgetCard
            title={trans.order_to_be_delivered ?? 'Commandes à livrer'}
            icon="fa-shopping-cart"
            theme="orange"
            loading={loading}
            error={error}
            empty={isEmpty}
            emptyText={trans.no_orders_to_deliver ?? 'Aucune commande à livrer'}
            editMode={editMode}
            onRemove={onRemove}
        >
            <div style={S.board}>
                {board?.week?.length > 0 ? (
                    <WeekDeliveries
                        week={board.week}
                        locale={locale}
                        urlOrders={urls.orders}
                        urlCalendar={urls.calendar}
                    />
                ) : (
                    <DeliveryLane
                        items={board?.incoming ?? []}
                        more={board?.incomingMore ?? 0}
                        variant="warning"
                        label={trans.incoming_orders ?? 'À livrer (< 2j)'}
                        urlOrders={urls.orders}
                        urlCalendar={urls.calendar}
                        urlAll={urls.ordersAll}
                        emptyText={trans.no_coming_orders ?? 'Aucune commande imminente'}
                    />
                )}
                <DeliveryLane
                    items={board?.late ?? []}
                    more={board?.lateMore ?? 0}
                    variant="danger"
                    label={trans.late_orders ?? 'En retard'}
                    urlOrders={urls.orders}
                    urlCalendar={urls.calendar}
                    urlAll={urls.ordersAll}
                    emptyText={trans.no_late_orders ?? 'Aucun retard'}
                />
            </div>
        </WidgetCard>
    );
}
