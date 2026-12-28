import React, { useState } from 'react';

// Anneau par statut des index des pistes et des opportunités :
// `data` = [{ statu, count }], `config` = libellés par statut, `colors` = couleur par statut.

export default function StatusDonutChart({ data, trans, config, colors }) {
    const [hovered, setHovered] = useState(null);
    const size = 180;
    const cx = size / 2, cy = size / 2;
    const outerR = 70, innerR = 42;
    const total = data.reduce((s, v) => s + v.count, 0);

    if (total === 0) {
        return (
            <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`}>
                <circle cx={cx} cy={cy} r={outerR} style={{ fill: 'var(--bs-secondary-bg)' }} />
                <circle cx={cx} cy={cy} r={innerR} style={{ fill: 'var(--bs-body-bg)' }} />
                <text x={cx} y={cy + 5} textAnchor="middle" style={{ fill: 'var(--bs-secondary-color)' }} fontSize="13">—</text>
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
        const result = { d, color: colors[item.statu] ?? '#ccc', statu: item.statu, count: item.count };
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
                <circle cx={cx} cy={cy} r={innerR} style={{ fill: 'var(--bs-body-bg)' }} />
                {hoveredItem ? (
                    <>
                        <text x={cx} y={cy - 4} textAnchor="middle" style={{ fill: 'var(--bs-body-color)' }} fontSize="11" fontWeight="600">
                            {trans[config[hoveredItem.statu]?.label] ?? hoveredItem.statu}
                        </text>
                        <text x={cx} y={cy + 13} textAnchor="middle" style={{ fill: 'var(--bs-secondary-color)' }} fontSize="13">
                            {hoveredItem.count}
                        </text>
                    </>
                ) : (
                    <text x={cx} y={cy + 5} textAnchor="middle" style={{ fill: 'var(--bs-body-color)' }} fontSize="14" fontWeight="600">
                        {total}
                    </text>
                )}
            </svg>
            <div className="mt-1" style={{ fontSize: '0.72rem' }}>
                {slices.map((s, i) => (
                    <span key={i} className="me-2" style={{ color: s.color, fontWeight: hovered === i ? 700 : 400 }}>
                        ● {trans[config[s.statu]?.label] ?? s.statu}
                    </span>
                ))}
            </div>
        </div>
    );
}
