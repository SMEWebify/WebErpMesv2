import React, { useState, useEffect } from 'react';
import { formatDateShort as formatDate } from '../../utils';

/*
 * Historique des documents d'une fiche (société, article) : pastilles de filtre par
 * type, séparateur à chaque mois, une carte par document.
 *
 * L'écran fournit :
 *   endpoint    : URL JSON renvoyant [{ id, type, code, label, statu, date, url }]
 *   types       : types proposés, dans l'ordre des pastilles
 *   typeConfig  : { [type]: { color, bg, icon } }
 *   typeLabel   : type => libellé du type
 *   statusOf    : item => { label, badge }
 *   texts       : { loading, empty, unknownDate }
 */

const DEFAULT_COLOR = '#6c757d';

export function groupByMonth(items) {
    const grouped = [];
    let lastMonth = null;
    for (const item of items) {
        const month = item.date ? item.date.substring(0, 7) : 'unknown';
        if (month !== lastMonth) {
            grouped.push({ type: 'separator', month });
            lastMonth = month;
        }
        grouped.push({ type: 'item', item });
    }
    return grouped;
}

export function MonthSeparator({ month, unknownLabel = 'Date inconnue' }) {
    const [y, m] = (month ?? '').split('-');
    const label  = month === 'unknown' ? unknownLabel
        : new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(new Date(+y, +m - 1));
    return (
        <div style={{ display: 'flex', alignItems: 'center', gap: 8, margin: '16px 0 8px' }}>
            <div style={{ fontSize: 11, fontWeight: 700, color: 'var(--bs-secondary-color)', textTransform: 'uppercase', whiteSpace: 'nowrap' }}>
                {label}
            </div>
            <div style={{ flex: 1, height: 1, background: 'var(--bs-border-color)' }} />
        </div>
    );
}

export function TimelineItem({ item, config = {}, typeLabel, status }) {
    const color = config.color ?? DEFAULT_COLOR;

    return (
        <div style={{ display: 'flex', gap: '12px', marginBottom: '12px' }}>
            {/* Left rail */}
            <div style={{ display: 'flex', flexDirection: 'column', alignItems: 'center', flexShrink: 0 }}>
                <div style={{
                    width: 36, height: 36, borderRadius: '50%',
                    // Teinte de la couleur du type sur le fond de la page : pastel en clair, sombre en mode sombre
                    background: config.bg ?? `color-mix(in srgb, ${color} 14%, var(--bs-body-bg))`,
                    border: `2px solid ${color}`,
                    display: 'flex', alignItems: 'center', justifyContent: 'center',
                    color,
                    fontSize: 14,
                }}>
                    <i className={config.icon ?? 'fas fa-circle'} />
                </div>
                <div style={{ width: 2, flexGrow: 1, background: 'var(--bs-border-color)', minHeight: 8 }} />
            </div>

            {/* Card */}
            <div style={{
                flex: 1,
                background: 'var(--bs-body-bg)',
                border: '1px solid var(--bs-border-color)',
                borderLeft: `3px solid ${color}`,
                borderRadius: 4,
                padding: '8px 12px',
                marginBottom: 4,
            }}>
                <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', flexWrap: 'wrap', gap: 4 }}>
                    <div>
                        <span style={{
                            display: 'inline-block',
                            fontSize: 10,
                            fontWeight: 600,
                            textTransform: 'uppercase',
                            letterSpacing: 0.5,
                            color,
                            marginBottom: 2,
                        }}>
                            {typeLabel ?? item.type}
                        </span>

                        <div style={{ fontWeight: 600, fontSize: 13 }}>
                            {item.code && (
                                <span style={{ marginRight: 6, color: 'var(--bs-body-color)' }}>{item.code}</span>
                            )}
                            {item.label && (
                                <span style={{ color: 'var(--bs-secondary-color)', fontWeight: 400 }}>{item.label}</span>
                            )}
                            {!item.code && !item.label && <span style={{ color: 'var(--bs-secondary-color)' }}>—</span>}
                        </div>
                    </div>

                    <div style={{ display: 'flex', alignItems: 'center', gap: 8, flexShrink: 0 }}>
                        {status && (
                            <span className={`badge ${status.badge}`} style={{ fontSize: 10 }}>
                                {status.label}
                            </span>
                        )}
                        <small style={{ color: 'var(--bs-secondary-color)', fontSize: 11 }}>{formatDate(item.date)}</small>
                        <a href={item.url} className="btn btn-sm btn-outline-secondary" style={{ fontSize: 10, padding: '1px 6px' }}>
                            <i className="fas fa-external-link-alt" />
                        </a>
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function DocumentTimeline({ endpoint, types, typeConfig, typeLabel, statusOf, texts = {} }) {
    const [items,       setItems]       = useState([]);
    const [loading,     setLoading]     = useState(true);
    const [error,       setError]       = useState(null);
    const [activeTypes, setActiveTypes] = useState(() => new Set(types));

    useEffect(() => {
        fetch(endpoint, { headers: { Accept: 'application/json' } })
            .then(r => { if (!r.ok) throw new Error(r.statusText); return r.json(); })
            .then(data => { setItems(data); setLoading(false); })
            .catch(e  => { setError(e.message); setLoading(false); });
    }, [endpoint]);

    function toggleType(type) {
        setActiveTypes(prev => {
            const next = new Set(prev);
            next.has(type) ? next.delete(type) : next.add(type);
            return next;
        });
    }

    const labelOf = type => typeLabel?.(type) ?? type;
    const visible = items.filter(i => activeTypes.has(i.type));
    const grouped = groupByMonth(visible);

    return (
        <div>
            {/* Filter pills */}
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6, marginBottom: 16 }}>
                {types.map(type => {
                    const cfg    = typeConfig[type];
                    const active = activeTypes.has(type);
                    const count  = items.filter(i => i.type === type).length;
                    if (count === 0) return null;
                    return (
                        <button
                            key={type}
                            onClick={() => toggleType(type)}
                            style={{
                                border: `1px solid ${cfg.color}`,
                                borderRadius: 20,
                                padding: '3px 10px',
                                fontSize: 12,
                                cursor: 'pointer',
                                background: active ? cfg.color : 'var(--bs-body-bg)',
                                color:      active ? '#fff'    : cfg.color,
                                transition: 'all .15s',
                            }}
                        >
                            <i className={`${cfg.icon} me-1`} style={{ fontSize: 10 }} />
                            {labelOf(type)} ({count})
                        </button>
                    );
                })}
            </div>

            {/* States */}
            {loading && (
                <div className="text-center text-muted py-4">
                    <i className="fas fa-spinner fa-spin me-2" /> {texts.loading ?? 'Chargement…'}
                </div>
            )}
            {error && <div className="alert alert-danger">{error}</div>}
            {!loading && !error && visible.length === 0 && (
                <div className="text-center text-muted py-4">
                    <i className="fas fa-inbox fa-2x mb-2 d-block" />
                    {texts.empty ?? 'Aucun document.'}
                </div>
            )}

            {/* Timeline */}
            {!loading && grouped.map((entry, idx) => (entry.type === 'separator'
                ? <MonthSeparator key={`sep-${idx}`} month={entry.month} unknownLabel={texts.unknownDate} />
                : (
                    <TimelineItem
                        key={`${entry.item.type}-${entry.item.id}`}
                        item={entry.item}
                        config={typeConfig[entry.item.type]}
                        typeLabel={labelOf(entry.item.type)}
                        status={statusOf(entry.item)}
                    />
                )
            ))}
        </div>
    );
}
