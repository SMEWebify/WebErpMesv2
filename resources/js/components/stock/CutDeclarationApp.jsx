import React, { useEffect, useMemo, useState } from 'react';
import SheetProductPicker from './SheetProductPicker.jsx';
import { proposedPieceValue, pieceValue, partsToSend, remnantsToSend, formatSize } from '../../lib/cutDeclaration.js';

/**
 * Déclarer une découpe (bureau et atelier, products.cut-declaration).
 * Programme (GED de la commande, fichier déposé) ou saisie → article tôle →
 * pièce de stock proposée → pièces sur les tâches, chutes → validation.
 * Rien n'est écrit avant « Valider ».
 */

/** Dessin SVG d'une imbrication en image : un <img> n'exécute rien du SVG. */
function svgSrc(svg) {
    return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
}

function csrf() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function request(url, { method = 'GET', body, form } = {}) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const res = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: form ?? (body !== undefined ? JSON.stringify(body) : undefined),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
        throw new Error(data?.message && !first ? data.message : (first ?? data?.message ?? `HTTP ${res.status}`));
    }
    return data;
}

export default function CutDeclarationApp({ endpoints, trans, workshop = false, initial = null }) {
    const t = (key, params = {}) => {
        const value = key.split('.').reduce((o, k) => (o ? o[k] : undefined), trans) ?? key;
        return typeof value === 'string'
            ? Object.entries(params).reduce((s, [k, v]) => s.replaceAll(`:${k}`, v ?? ''), value)
            : key;
    };
    const lg = workshop ? '-lg' : '';

    const [programs, setPrograms] = useState(null);
    const [source, setSource] = useState(null);        // { key, name, order_id }
    const [nests, setNests] = useState([]);
    const [nest, setNest] = useState(null);            // imbrication choisie, null = saisie
    const [manual, setManual] = useState(false);
    const [products, setProducts] = useState([]);
    const [productId, setProductId] = useState('');
    const [prep, setPrep] = useState(null);
    const [form, setForm] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [done, setDone] = useState(null);

    useEffect(() => {
        request(endpoints.programs).then((d) => setPrograms(d.programs ?? [])).catch(() => setPrograms([]));
        if (initial?.product_id) startManual(initial.product_id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    function reset() {
        setSource(null); setNests([]); setNest(null); setManual(false);
        setProducts([]); setProductId(''); setPrep(null); setForm(null); setError(null); setDone(null);
    }

    async function readProgram(payload, url = endpoints.read) {
        setBusy(true); setError(null);
        try {
            const d = await request(url, payload);
            setSource(d.source);
            setNests(d.nests ?? []);
            if ((d.nests ?? []).length === 1 && !d.nests[0].declared) chooseNest(d.nests[0], d.source);
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    }

    function readFromGed(fileId) {
        readProgram({ method: 'POST', body: { file_id: fileId } });
    }

    function readUpload(file, url = endpoints.read) {
        if (!file) return;
        const data = new FormData();
        data.append('file', file);
        readProgram({ method: 'POST', form: data }, url);
    }

    async function startManual(presetProductId = null) {
        setManual(true); setNest(null); setError(null);
        try {
            const d = await request(endpoints.products);
            setProducts(d.products ?? []);
        } catch (e) {
            setError(e.message);
        }
        if (presetProductId) loadProduct(String(presetProductId), null, null);
    }

    function chooseNest(n, src = source) {
        setNest(n);
        setProducts(n.products ?? []);
        const matching = (n.products ?? []).filter((p) => p.matches);
        if (matching.length === 1) loadProduct(String(matching[0].id), n, src);
        else { setProductId(''); setPrep(null); setForm(null); }
    }

    async function loadProduct(id, n = nest, src = source) {
        setProductId(id);
        setPrep(null); setForm(null);
        if (!id) return;
        setBusy(true); setError(null);
        try {
            const d = await request(endpoints.prepare, {
                method: 'POST',
                body: {
                    product_id: Number(id),
                    order_id: src?.order_id ?? initial?.order_id ?? null,
                    task_id: n ? null : (initial?.task_id ?? null),
                    nest: n ? { sheet_x: n.sheet_x, sheet_y: n.sheet_y, sheet_qty: n.sheet_qty, parts: n.parts } : null,
                },
            });
            setPrep(d);
            setForm({
                piece: proposedPieceValue(d.proposal),
                sheetQty: n?.sheet_qty ?? 1,
                name: n?.name ?? '',
                usage: n?.usage_percent ?? '',
                comment: '',
                parts: (d.parts ?? []).map((p) => ({ ...p, qty: p.qty ?? '' })),
                remnants: (n?.remnants ?? []).map((r) => ({ ...r, keep: true, fromProgram: true })),
                declareGood: false,
            });
        } catch (e) {
            setError(e.message);
        } finally {
            setBusy(false);
        }
    }

    const set = (patch) => setForm((f) => ({ ...f, ...patch }));
    const setPart = (i, patch) => set({ parts: form.parts.map((p, j) => (j === i ? { ...p, ...patch } : p)) });
    const setRemnant = (i, patch) => set({ remnants: form.remnants.map((r, j) => (j === i ? { ...r, ...patch } : r)) });

    const isBar = !!prep?.product?.is_bar;
    const proposedValue = prep ? proposedPieceValue(prep.proposal) : '';
    const tasksById = useMemo(() => Object.fromEntries((prep?.tasks ?? []).map((tk) => [tk.id, tk])), [prep]);

    async function submit(e) {
        e.preventDefault();
        const [stockLineId, ...rest] = (form.piece ?? '').split('|');
        setBusy(true); setError(null);
        try {
            const d = await request(endpoints.store, {
                method: 'POST',
                body: {
                    stock_line_id: Number(stockLineId),
                    piece: rest.join('|'),
                    sheet_qty: Number(form.sheetQty),
                    name: form.name,
                    usage_percent: form.usage === '' ? null : Number(form.usage),
                    comment: form.comment || null,
                    source_key: nest && source ? source.key : null,
                    nest_key: nest && source ? nest.key : null,
                    declare_good: form.declareGood,
                    parts: partsToSend(form.parts),
                    remnants: remnantsToSend(form.remnants, isBar),
                },
            });
            setDone(d);
        } catch (err) {
            setError(err.message);
        } finally {
            setBusy(false);
        }
    }

    if (done) {
        return (
            <div className={`alert alert-success ${workshop ? 'fs-4' : ''}`} role="status">
                <i className="fas fa-check-circle me-2" />{done.message}
                {done.url && <a href={done.url} className="ms-2">{t('see_nest')}</a>}
                <div className="mt-3">
                    <button type="button" className={`btn btn-primary btn${lg}`} onClick={reset}>{t('another')}</button>
                </div>
            </div>
        );
    }

    const errorBox = error && <div className="alert alert-danger" role="alert">{error}</div>;

    // Étape 1 : source du programme
    if (!source && !manual) {
        return (
            <>
                {errorBox}
                <div className="card mb-3">
                    <div className="card-header"><h3 className="card-title mb-0">{t('from_order')}</h3></div>
                    <div className="list-group list-group-flush">
                        {programs === null && <div className="list-group-item text-body-secondary"><i className="fas fa-spinner fa-spin me-2" /></div>}
                        {programs?.length === 0 && <div className="list-group-item text-body-secondary">{t('no_program')}</div>}
                        {(programs ?? []).map((p) => (
                            <button key={p.file_id} type="button" disabled={busy}
                                className={`list-group-item list-group-item-action d-flex align-items-center gap-3 ${workshop ? 'py-3 fs-5' : ''}`}
                                onClick={() => readFromGed(p.file_id)}>
                                <i className="fas fa-file-code text-primary" />
                                <span className="flex-grow-1 text-start">
                                    <span className="fw-semibold">{p.name}</span>
                                    {p.order_code && <small className="text-body-secondary ms-2">{p.order_code} {p.order_label}</small>}
                                </span>
                                <small className="text-body-secondary">{p.created_at}</small>
                            </button>
                        ))}
                    </div>
                </div>
                <div className="d-flex flex-wrap gap-2">
                    <label className={`btn btn-outline-primary btn${lg} mb-0`}>
                        <i className="fas fa-upload me-1" />{t('upload')}
                        <input type="file" accept=".bvc,.lxds,.zip,.lst,.nc,.cnc" hidden onChange={(e) => readUpload(e.target.files?.[0])} />
                    </label>
                    {endpoints.readReport && (
                        <label className={`btn btn-outline-primary btn${lg} mb-0`} title={t('ai.hint')}>
                            <i className="fas fa-camera me-1" />{t('ai.upload')}
                            <input type="file" accept=".pdf,image/jpeg,image/png,image/webp" hidden
                                onChange={(e) => readUpload(e.target.files?.[0], endpoints.readReport)} />
                        </label>
                    )}
                    <button type="button" className={`btn btn-outline-secondary btn${lg}`} onClick={() => startManual()}>
                        <i className="fas fa-keyboard me-1" />{t('manual')}
                    </button>
                </div>
                {busy && <p className="mt-3 text-body-secondary"><i className="fas fa-spinner fa-spin me-2" />{t('reading')}</p>}
            </>
        );
    }

    return (
        <>
            {errorBox}
            <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
                {source && <span className={`badge text-bg-secondary ${workshop ? 'fs-6' : ''}`}><i className="fas fa-file-code me-1" />{source.name}</span>}
                <button type="button" className="btn btn-link p-0" onClick={reset}>{t('change_source')}</button>
            </div>
            {source?.ai && (
                <div className="alert alert-warning" role="note">
                    <i className="fas fa-robot me-2" />{t('ai.review')}
                </div>
            )}

            {/* Étape 2 : imbrication du programme */}
            {source && nests.length > 1 && (
                <div className="card mb-3">
                    <div className="card-header"><h3 className="card-title mb-0">{t('choose_nest')}</h3></div>
                    <div className="list-group list-group-flush">
                        {nests.map((n) => (
                            <button key={n.key} type="button" disabled={!!n.declared || busy}
                                className={`list-group-item list-group-item-action d-flex flex-wrap align-items-center gap-2 ${nest?.key === n.key ? 'active' : ''} ${workshop ? 'py-3 fs-5' : ''}`}
                                onClick={() => chooseNest(n)}>
                                {n.svg && <img src={svgSrc(n.svg)} alt="" style={{ height: workshop ? '5rem' : '3.5rem', maxWidth: '8rem' }} className="me-1" />}
                                <span className="fw-semibold">{n.name}</span>
                                <small>{[n.material, n.thickness ? `${n.thickness} mm` : null, formatSize(n.sheet_x, n.sheet_y)].filter(Boolean).join(' · ')}</small>
                                <span className="badge text-bg-info">{t('sheets', { qty: n.sheet_qty })}</span>
                                <span className="badge text-bg-light">{t('parts_count', { count: n.parts.length })}</span>
                                {n.declared && (
                                    <span className="badge text-bg-success ms-auto">
                                        {t('declared', { date: n.declared.date })}
                                        {n.declared.url && <a href={n.declared.url} className="text-white ms-1" onClick={(e) => e.stopPropagation()}>{t('see_nest')}</a>}
                                    </span>
                                )}
                            </button>
                        ))}
                    </div>
                </div>
            )}
            {source && nests.length === 1 && nests[0].declared && (
                <div className="alert alert-success">{t('declared', { date: nests[0].declared.date })}</div>
            )}

            {nest?.svg && (
                <div className="card mb-3">
                    <div className="card-body text-center bg-body-tertiary">
                        <img src={svgSrc(nest.svg)} alt={nest.name} className="img-fluid" style={{ maxHeight: workshop ? '40vh' : '30vh' }} />
                    </div>
                </div>
            )}

            {/* Étape 3 : article tôle */}
            {(manual || nest) && (
                <div className="card mb-3">
                    <div className="card-header"><h3 className="card-title mb-0">{t('product')}</h3></div>
                    <div className="card-body">
                        <SheetProductPicker
                            key={`${nest?.key ?? 'manual'}-${products.length}`}
                            products={products}
                            selectedId={productId}
                            onSelect={(id) => loadProduct(id)}
                            t={t}
                            workshop={workshop}
                            disabled={busy}
                        />
                    </div>
                </div>
            )}

            {busy && !form && <p className="text-body-secondary"><i className="fas fa-spinner fa-spin me-2" /></p>}

            {form && prep && (
                <form onSubmit={submit}>
                    <div className="row">
                        <div className="col-lg-5">
                            <div className="card mb-3">
                                <div className="card-header"><h3 className="card-title mb-0">{t('piece')}</h3></div>
                                <div className="card-body">
                                    {nest && (nest.sheet_x || nest.sheet_y) && (
                                        <p className="mb-2 text-body-secondary">{t('program_format', { format: formatSize(nest.sheet_x, nest.sheet_y) })}</p>
                                    )}
                                    <select className={`form-select form-select${lg}`} value={form.piece} required
                                        aria-label={t('piece')} onChange={(e) => set({ piece: e.target.value })}>
                                        <option value="" />
                                        {prep.stock.map((line) => (
                                            <optgroup key={line.id} label={[line.code, line.location].filter(Boolean).join(' · ')}>
                                                {line.pieces.map((p) => {
                                                    const value = pieceValue(line.id, p.key);
                                                    return (
                                                        <option key={value} value={value}>
                                                            {value === proposedValue ? '★ ' : ''}
                                                            {p.is_remnant ? t('remnant') : t('full_sheet')} {p.format ?? t('format_standard')}
                                                            {(p.heat_number || p.batch_code || p.tracability) ? ` — ${p.heat_number || p.batch_code || p.tracability}` : ''}
                                                            {` (${t('in_stock', { qty: p.qty })})`}
                                                        </option>
                                                    );
                                                })}
                                            </optgroup>
                                        ))}
                                    </select>
                                    <div className={`form-text ${prep.proposal.piece ? '' : 'text-warning-emphasis'}`}>
                                        {prep.proposal.piece && <span className="badge text-bg-primary me-1">★ {t('proposed')}</span>}
                                        {t(`reasons.${prep.proposal.reason}`)}
                                    </div>

                                    <div className="row g-2 mt-2">
                                        <div className="col-6">
                                            <label className="form-label" htmlFor="cut-sheets">{t('sheet_qty')}</label>
                                            <input id="cut-sheets" type="number" min="0.001" step="any" required className={`form-control form-control${lg}`}
                                                value={form.sheetQty} onChange={(e) => set({ sheetQty: e.target.value })} />
                                        </div>
                                        <div className="col-6">
                                            <label className="form-label" htmlFor="cut-usage">{t('usage_percent')}</label>
                                            <input id="cut-usage" type="number" min="0" max="100" step="any" className={`form-control form-control${lg}`}
                                                value={form.usage ?? ''} onChange={(e) => set({ usage: e.target.value })} />
                                        </div>
                                        <div className="col-12">
                                            <label className="form-label" htmlFor="cut-name">{t('name')}</label>
                                            <input id="cut-name" type="text" required maxLength={255} className={`form-control form-control${lg}`}
                                                value={form.name} onChange={(e) => set({ name: e.target.value })} />
                                        </div>
                                        <div className="col-12">
                                            <label className="form-label" htmlFor="cut-comment">{t('comment')}</label>
                                            <textarea id="cut-comment" rows={2} maxLength={2000} className="form-control"
                                                value={form.comment} onChange={(e) => set({ comment: e.target.value })} />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div className="card mb-3">
                                <div className="card-header"><h3 className="card-title mb-0">{t('remnants_title')}</h3></div>
                                <div className="card-body">
                                    {form.remnants.some((r) => r.fromProgram) && <div className="form-text mt-0 mb-2">{t('remnants_hint')}</div>}
                                    {form.remnants.map((r, i) => (
                                        <div key={i} className="d-flex align-items-center gap-2 mb-2">
                                            <input type="checkbox" className="form-check-input m-0" checked={r.keep}
                                                aria-label={t('remnants_title')} onChange={(e) => setRemnant(i, { keep: e.target.checked })} />
                                            <input type="number" min="0" step="any" className={`form-control form-control${lg}`}
                                                placeholder={isBar ? t('length') : 'X'} aria-label={isBar ? t('length') : 'X'}
                                                value={r.x_size ?? ''} onChange={(e) => setRemnant(i, { x_size: e.target.value })} />
                                            {!isBar && <>
                                                <span>×</span>
                                                <input type="number" min="0" step="any" className={`form-control form-control${lg}`}
                                                    placeholder="Y" aria-label="Y"
                                                    value={r.y_size ?? ''} onChange={(e) => setRemnant(i, { y_size: e.target.value })} />
                                            </>}
                                            <input type="number" min="1" step="1" className={`form-control form-control${lg}`} style={{ maxWidth: '5rem' }}
                                                aria-label={t('qty')} value={r.qty ?? 1} onChange={(e) => setRemnant(i, { qty: e.target.value })} />
                                        </div>
                                    ))}
                                    <button type="button" className="btn btn-sm btn-outline-secondary"
                                        onClick={() => set({ remnants: [...form.remnants, { x_size: '', y_size: '', qty: 1, keep: true }] })}>
                                        <i className="fas fa-plus me-1" />{t('add_remnant')}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div className="col-lg-7">
                            <div className="card mb-3">
                                <div className="card-header"><h3 className="card-title mb-0">{t('parts_title')}</h3></div>
                                <div className="card-body p-0">
                                    {prep.tasks.length === 0 && <p className="m-3 text-body-secondary">{t('no_candidates')}</p>}
                                    <div className="table-responsive">
                                        <table className={`table align-middle mb-0 ${workshop ? 'fs-5' : 'table-sm'}`}>
                                            <thead>
                                                <tr>
                                                    {nest && <th>{t('reference')}</th>}
                                                    <th>{t('task')}</th>
                                                    <th style={{ width: '7rem' }}>{t('qty')}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {form.parts.map((p, i) => (
                                                    <tr key={i} className={p.task_id ? '' : 'table-warning'}>
                                                        {nest && <td className="fw-semibold">{p.reference}</td>}
                                                        <td>
                                                            <select className={`form-select form-select${workshop ? '-lg' : '-sm'}`} value={p.task_id ?? ''}
                                                                aria-label={t('task')}
                                                                onChange={(e) => setPart(i, { task_id: e.target.value ? Number(e.target.value) : null })}>
                                                                <option value="">{t('no_task')}</option>
                                                                {prep.tasks.map((tk) => (
                                                                    <option key={tk.id} value={tk.id}>
                                                                        {[tk.order_code, tk.line_code, tk.line_label].filter(Boolean).join(' · ')} — #{tk.id} {tk.label}
                                                                    </option>
                                                                ))}
                                                            </select>
                                                            {p.task_id && tasksById[p.task_id]?.line_qty != null && (
                                                                <small className="text-body-secondary">{t('qty')} {tasksById[p.task_id].line_qty}</small>
                                                            )}
                                                        </td>
                                                        <td>
                                                            <input type="number" min="0" step="any" className={`form-control form-control${workshop ? '-lg' : '-sm'}`}
                                                                aria-label={t('qty')} value={p.qty ?? ''} onChange={(e) => setPart(i, { qty: e.target.value })} />
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                    <div className="p-2 d-flex flex-wrap align-items-center gap-2">
                                        {prep.tasks.length > 0 && (
                                            <button type="button" className="btn btn-sm btn-outline-secondary"
                                                onClick={() => set({ parts: [...form.parts, { reference: '', qty: '', task_id: null }] })}>
                                                <i className="fas fa-plus me-1" />{t('add_part')}
                                            </button>
                                        )}
                                        {form.parts.some((p) => !p.task_id) && <small className="text-body-secondary">{t('unmatched_hint')}</small>}
                                    </div>
                                </div>
                            </div>

                            <div className="form-check mb-3">
                                <input id="cut-good" type="checkbox" className="form-check-input" checked={form.declareGood}
                                    onChange={(e) => set({ declareGood: e.target.checked })} />
                                <label htmlFor="cut-good" className="form-check-label">{t('declare_good')}</label>
                                <div className="form-text">{t('declare_good_hint')}</div>
                            </div>

                            <button type="submit" className={`btn btn-success btn${lg} w-100`} disabled={busy || !form.piece}>
                                <i className="fas fa-check me-1" />{busy ? t('saving') : t('submit')}
                            </button>
                        </div>
                    </div>
                </form>
            )}
        </>
    );
}
