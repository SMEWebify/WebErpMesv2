import React, { useEffect, useMemo, useState } from 'react';
import { distinctValues, filterProducts, formatSize } from '../../lib/cutDeclaration.js';

/** Lignes affichées au plus : au-delà, l'utilisateur affine ses filtres. */
const MAX_ROWS = 200;

/**
 * Choix de l'article tôle / barre de « Déclarer une découpe » : tableau filtrable
 * (texte, matière, épaisseur, en stock, matière et épaisseur du programme), clic
 * sur une ligne pour choisir. Une fois choisi, réduit à un résumé.
 */
export default function SheetProductPicker({ products, selectedId, onSelect, t, workshop = false, disabled = false }) {
    const hasMatches = products.some((p) => p.matches);
    const hasStock = products.some((p) => p.stock_full > 0 || p.stock_remnant > 0);
    const [search, setSearch] = useState('');
    const [material, setMaterial] = useState('');
    const [thickness, setThickness] = useState('');
    const [inStock, setInStock] = useState(hasStock);
    const [matchesOnly, setMatchesOnly] = useState(hasMatches);
    const [open, setOpen] = useState(!selectedId);
    // Article choisi d'office (seul article du programme, tâche de l'écran tâche) : tableau replié.
    useEffect(() => { if (selectedId) setOpen(false); }, [selectedId]);

    const materials = useMemo(() => distinctValues(products, 'material'), [products]);
    const thicknesses = useMemo(() => distinctValues(products, 'thickness'), [products]);
    const rows = useMemo(
        () => filterProducts(products, { search, material, thickness, inStock, matchesOnly }),
        [products, search, material, thickness, inStock, matchesOnly],
    );
    const selected = products.find((p) => String(p.id) === String(selectedId));
    const lg = workshop ? '-lg' : '-sm';

    const choose = (id) => {
        if (disabled) return;
        setOpen(false);
        onSelect(String(id));
    };

    const stockCells = (p) => (
        <>
            <td className="text-end">{p.stock_full > 0 ? p.stock_full : <span className="text-body-secondary">0</span>}</td>
            <td className="text-end">{p.stock_remnant > 0 ? <span className="badge text-bg-warning">{p.stock_remnant}</span> : <span className="text-body-secondary">0</span>}</td>
        </>
    );

    if (selected && !open) {
        return (
            <div className="d-flex flex-wrap align-items-center gap-2">
                <span className={`fw-semibold ${workshop ? 'fs-5' : ''}`}>{selected.code}</span>
                <span>{selected.label}</span>
                <span className="text-body-secondary">
                    {[selected.material, selected.thickness ? `${selected.thickness} mm` : null, formatSize(selected.x_size, selected.y_size)].filter(Boolean).join(' · ')}
                </span>
                <span className="badge text-bg-secondary">{t('full_sheet')} {selected.stock_full}</span>
                <span className="badge text-bg-warning">{t('remnant')} {selected.stock_remnant}</span>
                <button type="button" className={`btn btn-outline-secondary btn${lg} ms-auto`} onClick={() => setOpen(true)} disabled={disabled}>
                    <i className="fas fa-exchange-alt me-1" />{t('change_product')}
                </button>
            </div>
        );
    }

    return (
        <>
            <div className="row g-2 align-items-end mb-2">
                <div className="col-12 col-md-4">
                    <input type="search" className={`form-control form-control${lg}`} placeholder={t('search_product')}
                        aria-label={t('search_product')} value={search} onChange={(e) => setSearch(e.target.value)} />
                </div>
                <div className="col-6 col-md-2">
                    <select className={`form-select form-select${lg}`} aria-label={t('material')} value={material} onChange={(e) => setMaterial(e.target.value)}>
                        <option value="">{t('all_materials')}</option>
                        {materials.map((m) => <option key={m} value={m}>{m}</option>)}
                    </select>
                </div>
                <div className="col-6 col-md-2">
                    <select className={`form-select form-select${lg}`} aria-label={t('thickness')} value={thickness} onChange={(e) => setThickness(e.target.value)}>
                        <option value="">{t('all_thicknesses')}</option>
                        {thicknesses.map((v) => <option key={v} value={v}>{v} mm</option>)}
                    </select>
                </div>
                <div className="col-12 col-md-4 d-flex flex-wrap gap-3">
                    <div className="form-check mb-0">
                        <input id="cut-in-stock" type="checkbox" className="form-check-input" checked={inStock} onChange={(e) => setInStock(e.target.checked)} />
                        <label htmlFor="cut-in-stock" className="form-check-label">{t('in_stock_only')}</label>
                    </div>
                    {hasMatches && (
                        <div className="form-check mb-0">
                            <input id="cut-matches" type="checkbox" className="form-check-input" checked={matchesOnly} onChange={(e) => setMatchesOnly(e.target.checked)} />
                            <label htmlFor="cut-matches" className="form-check-label">{t('matches_only')}</label>
                        </div>
                    )}
                </div>
            </div>

            <div className="table-responsive" style={{ maxHeight: '22rem', overflowY: 'auto' }}>
                <table className={`table table-hover align-middle mb-0 ${workshop ? 'fs-5' : 'table-sm'}`}>
                    <thead className="table-light" style={{ position: 'sticky', top: 0 }}>
                        <tr>
                            <th>{t('code')}</th>
                            <th>{t('label')}</th>
                            <th>{t('material')}</th>
                            <th className="text-end">{t('thickness')}</th>
                            <th>{t('format')}</th>
                            <th className="text-end">{t('full_sheets')}</th>
                            <th className="text-end">{t('remnants')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.slice(0, MAX_ROWS).map((p) => (
                            <tr key={p.id} role="button" tabIndex={0}
                                className={String(p.id) === String(selectedId) ? 'table-primary' : ''}
                                onClick={() => choose(p.id)}
                                onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(p.id); } }}>
                                <td className="fw-semibold text-nowrap">
                                    {p.code}
                                    {p.matches && <i className="fas fa-check-circle text-success ms-1" title={t('matches_only')} />}
                                </td>
                                <td>{p.label}</td>
                                <td>{p.material}</td>
                                <td className="text-end text-nowrap">{p.thickness ? `${p.thickness} mm` : ''}</td>
                                <td className="text-nowrap">{p.is_bar ? (p.x_size ? `${p.x_size} mm` : '') : formatSize(p.x_size, p.y_size)}</td>
                                {stockCells(p)}
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr><td colSpan={7} className="text-center text-body-secondary py-3">{t('no_product')}</td></tr>
                        )}
                    </tbody>
                </table>
            </div>
            <div className="form-text">
                {rows.length > MAX_ROWS ? t('too_many_products', { shown: MAX_ROWS, count: rows.length }) : t('products_count', { count: rows.length })}
            </div>
        </>
    );
}
