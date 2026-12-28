import React from 'react';

// Anneau des index des avoirs et des BL : `data` = valeurs, `colors` / `labels` alignés.

export default function ValuesDonutChart({ data, colors, labels, totalLabel }) {
    const size = 180;
    const cx = size / 2, cy = size / 2;
    const outerR = 70, innerR = 42;
    const total = data.reduce((s, v) => s + v, 0);

    if (total === 0) {
        return (
            <div style={{ textAlign: 'center' }}>
                <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
                    <circle cx={cx} cy={cy} r={outerR} style={{ fill: 'var(--bs-secondary-bg)' }} />
                    <circle cx={cx} cy={cy} r={innerR} style={{ fill: 'var(--bs-body-bg)' }} />
                    <text x={cx} y={cy + 5} textAnchor="middle" style={{ fill: 'var(--bs-secondary-color)' }} fontSize="13">—</text>
                </svg>
            </div>
        );
    }

    let angle = -Math.PI / 2;
    const slices = data.map((val, i) => {
        const sweep = (val / total) * 2 * Math.PI;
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
        angle += sweep;
        return { d, color: colors[i % colors.length], label: labels[i], val };
    });

    return (
        <div style={{ textAlign: 'center' }}>
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
                {slices.map((s, i) => (
                    <path key={i} d={s.d} fill={s.color} style={{ stroke: 'var(--bs-body-bg)' }} strokeWidth="2">
                        <title>{s.label}: {s.val}</title>
                    </path>
                ))}
                <circle cx={cx} cy={cy} r={innerR} style={{ fill: 'var(--bs-body-bg)' }} />
                <text x={cx} y={cy - 6} textAnchor="middle" style={{ fill: 'var(--bs-body-color)' }} fontSize="20" fontWeight="700">{total}</text>
                <text x={cx} y={cy + 12} textAnchor="middle" style={{ fill: 'var(--bs-secondary-color)' }} fontSize="11">{totalLabel ?? 'total'}</text>
            </svg>
            <div style={{ display: 'flex', flexWrap: 'wrap', justifyContent: 'center', gap: '6px', marginTop: '6px' }}>
                {slices.map((s, i) => (
                    <span key={i} style={{ display: 'flex', alignItems: 'center', gap: '4px', fontSize: '12px', color: 'var(--bs-body-color)' }}>
                        <span style={{ width: 10, height: 10, background: s.color, borderRadius: 2, display: 'inline-block', flexShrink: 0 }} />
                        {s.label} <strong>({s.val})</strong>
                    </span>
                ))}
            </div>
        </div>
    );
}
