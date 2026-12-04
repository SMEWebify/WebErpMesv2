import React, { useEffect, useMemo, useState } from 'react';
import { familiesFor, defaultChecked, canCheck, filterItems, addFormat, NEST_TYPE_BY_KIND } from '../../lib/productCatalog.js';

/**
 * Catalogues standard (products/catalog) : tôles, tubes, visserie de la même
 * référence que Nest4Quote, avec les mêmes codes. Sélection → articles proposés
 * (rien n'est écrit) → cases cochées → création dans la base article.
 */

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function request(url, { method = 'GET', body } = {}) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const res = await fetch(url, { method, headers, credentials: 'same-origin', body: body !== undefined ? JSON.stringify(body) : undefined });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
        throw new Error(first ?? data?.message ?? `HTTP ${res.status}`);
    }
    return data;
}

const KINDS = ['sheet', 'tube', 'article'];

function CheckList({ items, selected, onToggle, render }) {
    return (
        <div className="border rounded p-2 bg-body-tertiary" style={{ maxHeight: 260, overflowY: 'auto' }}>
            {items.map((item) => {
                const key = item.key ?? item.ref;
                return (
                    <div className="form-check" key={key}>
                        <input className="form-check-input" type="checkbox" id={`pc-${key}`}
                            checked={selected.has(key)} onChange={() => onToggle(key)} />
                        <label className="form-check-label" htmlFor={`pc-${key}`}>{render(item)}</label>
                    </div>
                );
            })}
        </div>
    );
}

export default function ProductCatalogApp({ endpoints, trans }) {
    const t = (key, params = {}) => {
        const value = key.split('.').reduce((o, k) => (o ? o[k] : undefined), trans) ?? key;
        return typeof value === 'string'
            ? Object.entries(params).reduce((s, [k, v]) => s.replaceAll(`:${k}`, v ?? ''), value)
            : key;
    };

    const [data, setData] = useState(null);
    const [kind, setKind] = useState('sheet');
    const [material, setMaterial] = useState('');
    const [thicknesses, setThicknesses] = useState(new Set());
    const [formats, setFormats] = useState([]);
    const [formatsOn, setFormatsOn] = useState(new Set());
    const [custom, setCustom] = useState({ w: '', h: '' });
    const [category, setCategory] = useState('');
    const [search, setSearch] = useState('');
    const [refs, setRefs] = useState(new Set());
    const [barLength, setBarLength] = useState(6000);
    const [rows, setRows] = useState(null);
    const [checked, setChecked] = useState(new Set());
    const [familyId, setFamilyId] = useState('');
    const [unitId, setUnitId] = useState('');
    const [withPrices, setWithPrices] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [done, setDone] = useState(null);

    useEffect(() => {
        request(endpoints.reference).then((d) => {
            setData(d);
            setUnitId(d.default_unit_id ? String(d.default_unit_id) : '');
            setFormats(d.reference.sheet_formats.map((f) => ({ w: Math.max(f.w, f.h), h: Math.min(f.w, f.h), id: f.id })));
        }).catch((e) => setError(e.message));
    }, []);

    const ref = data?.reference;
    const mat = useMemo(() => ref?.materials.find((m) => m.id === material) ?? null, [ref, material]);
    const families = useMemo(() => familiesFor(kind, data?.families), [kind, data]);

    // Toute modification de la sélection rend l'aperçu caduc.
    const touch = () => { setRows(null); setDone(null); setError(null); };

    const chooseKind = (k) => {
        setKind(k); setCategory(''); setSearch(''); setRefs(new Set()); setFamilyId(''); touch();
    };

    const chooseMaterial = (id) => {
        setMaterial(id);
        const m = ref?.materials.find((x) => x.id === id);
        setThicknesses(new Set());
        setFormatsOn(new Set(formats.filter((f) => m?.default_formats.includes(f.id)).map((f) => `${f.w}x${f.h}`)));
        touch();
    };

    const toggle = (set, setter) => (key) => {
        const next = new Set(set);
        next.has(key) ? next.delete(key) : next.add(key);
        setter(next);
        touch();
    };

    const items = kind === 'tube' ? ref?.tubes : ref?.articles;
    const categories = kind === 'tube' ? ref?.tube_categories : ref?.article_categories;
    const visible = useMemo(() => filterItems(items, category, search), [items, category, search]);

    const selection = () => {
        if (kind === 'sheet') {
            return {
                material,
                thicknesses: [...thicknesses].map(Number),
                formats: formats.filter((f) => formatsOn.has(`${f.w}x${f.h}`)).map(({ w, h }) => ({ w, h })),
            };
        }
        if (kind === 'tube') return { material, refs: [...refs], bar_length: Number(barLength) || 6000 };
        return { refs: [...refs] };
    };

    const preview = async () => {
        setBusy(true); setError(null); setDone(null);
        try {
            const res = await request(endpoints.preview, { method: 'POST', body: { kind, selection: selection() } });
            setRows(res.rows);
            setChecked(defaultChecked(res.rows));
        } catch (e) { setError(e.message); } finally { setBusy(false); }
    };

    const create = async () => {
        if (!checked.size) { setError(t('nothing_checked')); return; }
        setBusy(true); setError(null);
        try {
            const res = await request(endpoints.store, {
                method: 'POST',
                body: {
                    kind, selection: selection(), codes: [...checked],
                    family_id: Number(familyId), unit_id: Number(unitId), with_prices: withPrices,
                },
            });
            setDone(res.message);
            const again = await request(endpoints.preview, { method: 'POST', body: { kind, selection: selection() } });
            setRows(again.rows);
            setChecked(defaultChecked(again.rows));
        } catch (e) { setError(e.message); } finally { setBusy(false); }
    };

    if (!data) {
        return error ? <div className="alert alert-danger">{error}</div> : <p className="text-body-secondary">{t('loading')}</p>;
    }

    const canPreview = kind === 'sheet'
        ? material && thicknesses.size && formatsOn.size
        : (kind === 'tube' ? material && refs.size : refs.size);
    const nestType = NEST_TYPE_BY_KIND[kind];

    return (
        <div className="card mb-3">
            <div className="card-header">
                <ul className="nav nav-tabs card-header-tabs">
                    {KINDS.map((k) => (
                        <li className="nav-item" key={k}>
                            <button type="button" className={`nav-link ${kind === k ? 'active' : ''}`} onClick={() => chooseKind(k)}>
                                {t(`tabs.${k}`)}
                            </button>
                        </li>
                    ))}
                </ul>
            </div>
            <div className="card-body">
                <div className="row g-3">
                    {kind !== 'article' && (
                        <div className="col-md-4">
                            <label className="form-label">{t('material')}</label>
                            <select className="form-select" value={material} onChange={(e) => chooseMaterial(e.target.value)}>
                                <option value="">—</option>
                                {ref.materials.map((m) => (
                                    <option key={m.id} value={m.id}>{m.name} ({m.code}) · {m.family}</option>
                                ))}
                            </select>
                            {kind === 'tube' && (
                                <div className="mt-2">
                                    <label className="form-label">{t('bar_length')}</label>
                                    <input type="number" className="form-control" min="100" value={barLength}
                                        onChange={(e) => { setBarLength(e.target.value); touch(); }} />
                                </div>
                            )}
                        </div>
                    )}

                    {kind === 'sheet' && mat && (
                        <>
                            <div className="col-md-4">
                                <label className="form-label d-flex justify-content-between">
                                    <span>{t('thicknesses')}</span>
                                    <span>
                                        <button type="button" className="btn btn-link btn-sm p-0 me-2"
                                            onClick={() => { setThicknesses(new Set(mat.thicknesses.map((x) => String(x.t)))); touch(); }}>{t('all')}</button>
                                        <button type="button" className="btn btn-link btn-sm p-0"
                                            onClick={() => { setThicknesses(new Set()); touch(); }}>{t('none')}</button>
                                    </span>
                                </label>
                                <CheckList items={mat.thicknesses.map((x) => ({ key: String(x.t), t: x.t }))}
                                    selected={thicknesses} onToggle={toggle(thicknesses, setThicknesses)} render={(x) => `${x.t} mm`} />
                            </div>
                            <div className="col-md-4">
                                <label className="form-label">{t('formats')}</label>
                                <CheckList items={formats.map((f) => ({ ...f, key: `${f.w}x${f.h}` }))}
                                    selected={formatsOn} onToggle={toggle(formatsOn, setFormatsOn)} render={(f) => `${f.w} × ${f.h}`} />
                                <div className="input-group input-group-sm mt-2">
                                    <span className="input-group-text">{t('custom_format')}</span>
                                    <input type="number" className="form-control" value={custom.w} onChange={(e) => setCustom({ ...custom, w: e.target.value })} />
                                    <input type="number" className="form-control" value={custom.h} onChange={(e) => setCustom({ ...custom, h: e.target.value })} />
                                    <button type="button" className="btn btn-outline-secondary" onClick={() => {
                                        const next = addFormat(formats, custom.w, custom.h);
                                        if (next !== formats) {
                                            const f = next[next.length - 1];
                                            setFormats(next);
                                            setFormatsOn(new Set([...formatsOn, `${f.w}x${f.h}`]));
                                            setCustom({ w: '', h: '' });
                                            touch();
                                        }
                                    }}>{t('add')}</button>
                                </div>
                            </div>
                        </>
                    )}

                    {kind !== 'sheet' && (
                        <div className={kind === 'tube' ? 'col-md-8' : 'col-12'}>
                            <div className="d-flex flex-wrap gap-2 mb-2">
                                <select className="form-select w-auto" value={category} onChange={(e) => setCategory(e.target.value)}>
                                    <option value="">{t('category')} : {t('all')}</option>
                                    {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                </select>
                                <input type="search" className="form-control w-auto" placeholder={t('search')}
                                    value={search} onChange={(e) => setSearch(e.target.value)} />
                                <button type="button" className="btn btn-link btn-sm"
                                    onClick={() => { setRefs(new Set([...refs, ...visible.map((i) => i.ref)])); touch(); }}>{t('all')}</button>
                                <button type="button" className="btn btn-link btn-sm"
                                    onClick={() => { const n = new Set(refs); visible.forEach((i) => n.delete(i.ref)); setRefs(n); touch(); }}>{t('none')}</button>
                                <span className="align-self-center text-body-secondary small">{refs.size} / {items.length}</span>
                            </div>
                            <CheckList items={visible} selected={refs} onToggle={toggle(refs, setRefs)}
                                render={(i) => <><code className="me-2">{i.ref}</code>{i.name}</>} />
                        </div>
                    )}
                </div>

                <button type="button" className="btn btn-primary mt-3" disabled={!canPreview || busy} onClick={preview}>
                    <i className="fas fa-list me-1" />{t('preview')}
                </button>

                {error && <div className="alert alert-danger mt-3 mb-0">{error}</div>}
                {done && (
                    <div className="alert alert-success mt-3 mb-0">
                        {done} <a href={endpoints.products} className="alert-link ms-2">{t('open_products')}</a>
                    </div>
                )}

                {rows && (
                    <>
                        <div className="table-responsive mt-3">
                            <table className="table table-sm table-hover align-middle mb-2">
                                <thead className="table-light">
                                    <tr>
                                        <th style={{ width: 32 }} />
                                        <th>{t('columns.code')}</th>
                                        <th>{t('columns.label')}</th>
                                        {kind !== 'article' && <th className="text-end">{t('columns.weight')}</th>}
                                        <th className="text-end">{t('columns.price')}</th>
                                        <th>{t('columns.status')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((r) => (
                                        <tr key={r.code} className={r.status === 'exists' ? 'text-body-secondary' : ''}>
                                            <td>
                                                <input className="form-check-input" type="checkbox" disabled={!canCheck(r)}
                                                    checked={checked.has(r.code)}
                                                    onChange={() => {
                                                        const n = new Set(checked);
                                                        n.has(r.code) ? n.delete(r.code) : n.add(r.code);
                                                        setChecked(n);
                                                    }} />
                                            </td>
                                            <td><code>{r.code}</code></td>
                                            <td>{r.label}</td>
                                            {kind !== 'article' && <td className="text-end">{r.attributes?.weight ?? ''}</td>}
                                            <td className="text-end">{r.purchased_price != null ? `${r.purchased_price} €` : ''}</td>
                                            <td>
                                                {r.status === 'new' && <span className="badge text-bg-success">{t('status.new')}</span>}
                                                {r.status === 'exists' && <span className="badge text-bg-secondary">{t('status.exists')}</span>}
                                                {r.status === 'similar' && (
                                                    <span className="badge text-bg-warning" title={t('similar_hint')}>
                                                        {t('status.similar', { code: r.existing_code })}
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="row g-2 align-items-end">
                            <div className="col-md-4">
                                <label className="form-label">{t('family')}</label>
                                <select className="form-select" value={familyId} onChange={(e) => setFamilyId(e.target.value)}>
                                    <option value="">—</option>
                                    {families.map((f) => <option key={f.id} value={f.id}>{f.code} - {f.label}</option>)}
                                </select>
                                <div className="form-text">
                                    {nestType && !families.length
                                        ? <span className="text-danger">{t('family_none', { type: t(`nest_types.${nestType}`) })}</span>
                                        : t('family_hint')}
                                </div>
                            </div>
                            <div className="col-md-3">
                                <label className="form-label">{t('unit')}</label>
                                <select className="form-select" value={unitId} onChange={(e) => setUnitId(e.target.value)}>
                                    {data.units.map((u) => <option key={u.id} value={u.id}>{u.code} - {u.label}</option>)}
                                </select>
                                <div className="form-text">&nbsp;</div>
                            </div>
                            <div className="col-md-5">
                                <div className="form-check">
                                    <input className="form-check-input" type="checkbox" id="pc-with-prices"
                                        checked={withPrices} onChange={(e) => setWithPrices(e.target.checked)} />
                                    <label className="form-check-label" htmlFor="pc-with-prices">{t('with_prices')}</label>
                                </div>
                                <div className="form-text">{t('with_prices_hint')}</div>
                            </div>
                        </div>
                        <button type="button" className="btn btn-success mt-3"
                            disabled={busy || !checked.size || !familyId || !unitId} onClick={create}>
                            <i className="fas fa-plus me-1" />{t('create', { count: checked.size })}
                        </button>
                    </>
                )}
            </div>
        </div>
    );
}
