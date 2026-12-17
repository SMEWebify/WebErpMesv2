import React, { useState, useEffect, useRef, useCallback, useMemo } from 'react';
import { formatQty, formatDate } from '../utils';
import { formatDuration } from '../lib/duration.js';
import useProductSearch from '../hooks/useProductSearch';
import CadDropzone from './CadDropzone.jsx';
import FileThumbnail from './files/FileThumbnail.jsx';
import { LINE_TYPES, PACKAGE, isArticle, computeLayout, moveLine } from '../lib/salesLineLayout';
import { apiRequest as apiFetch } from '../lib/http';
import { askCreditOverride } from '../lib/creditLimit';
import { askRequiredOperationsOverride } from '../lib/requiredOperations.jsx';
import { EquipmentTagsInput, EquipmentTagBadges, parseTags, formatTags } from '../lib/equipmentTags';
import { marginLevel, formatMarginRate, readMarginColumnVisible, writeMarginColumnVisible } from '../lib/quoteMargin.js';
import RequiredOperationsBanner from './affairs/RequiredOperationsBanner.jsx';
import GuideHelp from './GuideHelp';
import RewriteButton from './ai/RewriteButton.jsx';
import QuoteDictationModal from './quotes/QuoteDictationModal.jsx';
import DpgfImportModal from './quotes/DpgfImportModal.jsx';
import ConfiguratorButton from './configurators/ConfiguratorButton.jsx';
import { fmt } from '../lib/i18n.js';
import SubAssemblyBadge from './table/SubAssemblyBadge';
import LineTasksTable from './lines/LineTasksTable.jsx';

// Textes de l'écran (resources/lang/*/sales_lines.php), posés par QuoteLinesPage
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};

/** « 1 ligne » / « 3 lignes » */
function nLines(count, one = 'lines_count_one', many = 'lines_count_many') {
    const fallback = { lines_count_one: ':count ligne', lines_count_many: ':count lignes', lines_imported_one: ':count ligne importée', lines_imported_many: ':count lignes importées', lines_imported_cad_one: ':count ligne importée depuis un fichier CAO', lines_imported_cad_many: ':count lignes importées depuis un fichier CAO' };
    const key = count > 1 ? many : one;
    return fmt(L[key] ?? fallback[key], { count });
}

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

const STATUS_CONFIG = {
    1: { badge: 'text-bg-info',      label: 'Ouvert' },
    2: { badge: 'text-bg-warning',   label: 'Envoyé' },
    3: { badge: 'text-bg-success',   label: 'Gagné' },
    4: { badge: 'text-bg-danger',    label: 'Perdu' },
    5: { badge: 'text-bg-secondary', label: 'Fermé' },
    6: { badge: 'text-bg-dark',      label: 'Obsolète' },
};

const EMPTY_FORM = {
    ordre: 1,
    product_id: '',
    code: '',
    ind: '',
    label: '',
    equipment_tag: '',
    qty: 1,
    methods_units_id: '',
    selling_price: 0,
    discount: 0,
    accounting_vats_id: '',
    delivery_date: '',
    statu: 1,
};

// ---------------------------------------------------------------------------
// PriceGrid
// ---------------------------------------------------------------------------

function PriceGrid({ priceList, currentQty, onApplyPrice }) {
    if (!priceList || priceList.length === 0) return null;

    const qty  = parseFloat(currentQty) || 0;
    const rows = priceList.map((e) => ({
        ...e,
        matches: qty >= e.min_qty && (e.max_qty === null || qty <= e.max_qty),
    }));

    return (
        <div className="mt-3">
            <div className="card card-outline card-info mb-0">
                <div className="card-header py-2">
                    <h6 className="card-title mb-0">
                        <i className="fas fa-tag me-1 text-info" />
                        {L.price_grid_title ?? 'Grille tarifaire client'}
                    </h6>
                </div>
                <div className="card-body p-0">
                    <table className="table table-sm table-striped mb-0">
                        <thead>
                            <tr>
                                <th>{L.source ?? 'Source'}</th><th>{L.qty_min ?? 'Qté min'}</th><th>{L.qty_max ?? 'Qté max'}</th><th>{L.price ?? 'Prix'}</th><th />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((e) => (
                                <tr key={e.id} className={e.matches ? 'table-success' : ''}>
                                    <td>{e.scope_label}</td>
                                    <td>{e.min_qty}</td>
                                    <td>{e.max_qty ?? '∞'}</td>
                                    <td>{e.formatted_price}</td>
                                    <td>
                                        <button
                                            type="button"
                                            className="btn btn-sm btn-outline-primary"
                                            onClick={() => onApplyPrice(e.price)}
                                        >
                                            {L.apply ?? 'Appliquer'}
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// TaskModal
// ---------------------------------------------------------------------------

function TaskModal({ lineId, lineLabel, endpoints, quoteStatu, useCalculatedPrice, onLineUpdated, onClose }) {
    const [tasks, setTasks]         = useState(null); // null = loading
    const [partTotals, setPartTotals] = useState(null);
    const [taskUrl, setTaskUrl]     = useState('#');
    const [calcPrice, setCalcPrice] = useState(useCalculatedPrice);
    const [toggling, setToggling]   = useState(false);

    useEffect(() => {
        if (!lineId || !endpoints.tasks) return;
        setTasks(null);
        fetch(endpoints.tasks.replace('__ID__', lineId), { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((d) => {
                setTasks(d.tasks ?? []);
                setPartTotals(d.part_totals ?? null);
                setTaskUrl(d.task_url ?? '#');
                setCalcPrice(d.use_calculated_price ?? false);
            })
            .catch(() => setTasks([]));
    }, [lineId]);

    const handleToggle = async () => {
        setToggling(true);
        const res  = await apiFetch(endpoints.calculatedPrice.replace('__ID__', lineId), {
            method: 'PATCH',
            body: JSON.stringify({ enable: !calcPrice }),
        });
        if (res.ok) {
            const data = await res.json();
            setCalcPrice(!calcPrice);
            onLineUpdated(data.line);
        }
        setToggling(false);
    };

    return (
        <>
            {/* Backdrop */}
            <div onClick={onClose} style={{
                position: 'fixed', inset: 0, background: 'rgba(0,0,0,0.5)',
                zIndex: 1055, cursor: 'pointer',
            }} />

            {/* Modal */}
            <div style={{
                position: 'fixed', top: '10%', left: '50%', transform: 'translateX(-50%)',
                width: '90%', maxWidth: 960, maxHeight: '80vh',
                background: 'var(--bs-body-bg)', borderRadius: 10, zIndex: 1060, overflow: 'hidden',
                display: 'flex', flexDirection: 'column',
                boxShadow: '0 8px 32px rgba(0,0,0,0.25)',
            }}>
                {/* Header */}
                <div className="d-flex align-items-center justify-content-between px-3 py-3 border-bottom">
                    <div className="d-flex align-items-center" style={{ gap: '0.75rem' }}>
                        <span className="d-inline-flex align-items-center justify-content-center rounded-circle text-bg-warning" style={{ width: 36, height: 36 }}>
                            <i className="fas fa-list-check" />
                        </span>
                        <div>
                            <div className="fw-semibold">{L.tasks_title ?? 'Tâches de la ligne'}</div>
                            <span className="badge bg-body-tertiary text-body border">{lineLabel}</span>
                        </div>
                    </div>
                    <button type="button" className="btn-close" aria-label="Close" onClick={onClose} />
                </div>

                {/* Body */}
                <div className="flex-grow-1 overflow-auto p-3">
                    {tasks === null ? (
                        <div className="text-center py-4">
                            <i className="fas fa-spinner fa-spin me-2" />{L.loading ?? 'Chargement…'}
                        </div>
                    ) : tasks.length === 0 ? (
                        <p className="text-muted text-center py-4">{L.no_task ?? 'Aucune tâche pour cette ligne.'}</p>
                    ) : (
                        <LineTasksTable tasks={tasks} partTotals={partTotals} L={L} />
                    )}
                </div>

                {/* Footer */}
                <div className="border-top px-3 py-2 d-flex align-items-center justify-content-between flex-wrap" style={{ gap: '0.5rem' }}>
                    <a href={taskUrl} className="btn btn-sm btn-info">
                        <i className="fas fa-folder me-1" />{L.manage_tasks ?? 'Gérer les tâches'}
                    </a>
                    {quoteStatu === 1 && (
                        <button
                            type="button"
                            className={`btn btn-sm ${calcPrice ? 'btn-warning' : 'btn-success'}`}
                            onClick={handleToggle}
                            disabled={toggling}
                        >
                            {toggling
                                ? <i className="fas fa-spinner fa-spin me-1" />
                                : <i className={`fas ${calcPrice ? 'fa-toggle-on' : 'fa-toggle-off'} me-1`} />}
                            {calcPrice ? (L.calc_price_disable ?? 'Désactiver prix calculé') : (L.calc_price_enable ?? 'Activer prix calculé')}
                        </button>
                    )}
                </div>
            </div>
        </>
    );
}

// ---------------------------------------------------------------------------
// LineDrawer
// ---------------------------------------------------------------------------

function LineDrawer({ open, onClose, onOpenCreate, editingLine, selectData, endpoints, onSaved, quoteStatu, tagTrans = {}, aiTrans = {} }) {
    const [form, setForm]                   = useState(EMPTY_FORM);
    const [priceList, setPriceList]         = useState([]);
    const [saving, setSaving]               = useState(false);
    const [errors, setErrors]               = useState({});
    const [productSearch, setProductSearch] = useState('');
    const [showProductList, setShowProductList] = useState(false);

    const isReadOnly = quoteStatu !== 1;

    useEffect(() => {
        if (!open) return;

        if (editingLine) {
            setForm({
                ordre:              editingLine.ordre              ?? 1,
                product_id:         editingLine.product_id         ?? '',
                code:               editingLine.code               ?? '',
                ind:                editingLine.ind                ?? '',
                label:              editingLine.label              ?? '',
                equipment_tag:      formatTags(editingLine.equipment_tag),
                qty:                editingLine.qty                ?? 1,
                methods_units_id:   editingLine.methods_units_id   ?? '',
                selling_price:      editingLine.selling_price      ?? 0,
                discount:           editingLine.discount           ?? 0,
                accounting_vats_id: editingLine.accounting_vats_id ?? '',
                delivery_date:      editingLine.delivery_date      ?? '',
                statu:              editingLine.statu              ?? 1,
            });
            setProductSearch(
                editingLine.product_code
                    ? `${editingLine.product_code} — ${editingLine.label}`
                    : ''
            );
        } else {
            const defaultUnit = selectData.units?.find((u) => u.default) ?? selectData.units?.[0];
            const defaultVat  = selectData.vats?.find((v)  => v.default) ?? selectData.vats?.[0];
            setForm({
                ...EMPTY_FORM,
                ordre:              selectData._nextOrdre          ?? 1,
                methods_units_id:   defaultUnit?.id               ?? '',
                accounting_vats_id: defaultVat?.id                ?? '',
                discount:           selectData.customer_discount  ?? 0,
                delivery_date:      selectData.default_delivery   ?? '',
            });
            setProductSearch('');
        }
        setErrors({});
        setPriceList([]);
    }, [open, editingLine]);

    // Load price list when product changes
    useEffect(() => {
        if (!form.product_id || !open) { setPriceList([]); return; }
        const url = endpoints.priceList.replace('__PRODUCT__', form.product_id);
        fetch(url, { headers: { Accept: 'application/json' } })
            .then((r) => r.json())
            .then((d) => setPriceList(d.price_list ?? []))
            .catch(() => setPriceList([]));
    }, [form.product_id, open]);

    const set = (field, value) => setForm((f) => ({ ...f, [field]: value }));

    const handleProductSelect = (product) => {
        setForm((f) => ({
            ...f,
            product_id:       product.id,
            code:             product.code,
            ind:              product.ind ?? '',
            label:            product.label ?? f.label,
            methods_units_id: product.methods_units_id ?? f.methods_units_id,
            selling_price:    product.selling_price     ?? f.selling_price,
        }));
        setProductSearch(`${product.code} — ${product.label}`);
        setShowProductList(false);
    };

    const handleProductClear = () => {
        set('product_id', '');
        setProductSearch('');
        setPriceList([]);
    };

    const filteredProducts = useProductSearch(endpoints.productSearch, productSearch, open && showProductList);

    const resetFormForCreate = (nextOrdre) => {
        const defaultUnit = selectData.units?.find((u) => u.default) ?? selectData.units?.[0];
        const defaultVat  = selectData.vats?.find((v)  => v.default) ?? selectData.vats?.[0];
        setForm({
            ...EMPTY_FORM,
            ordre:              nextOrdre,
            methods_units_id:   defaultUnit?.id              ?? '',
            accounting_vats_id: defaultVat?.id               ?? '',
            discount:           selectData.customer_discount ?? 0,
            delivery_date:      selectData.default_delivery  ?? '',
        });
        setProductSearch('');
        setErrors({});
        setPriceList([]);
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (isReadOnly) return;
        setSaving(true);
        setErrors({});
        const isEdit = !!editingLine;
        const url    = isEdit
            ? endpoints.update.replace('__ID__', editingLine.id)
            : endpoints.store;
        try {
            const res  = await apiFetch(url, { method: isEdit ? 'PUT' : 'POST', body: JSON.stringify({ ...form, equipment_tag: parseTags(form.equipment_tag) }) });
            const data = await res.json();
            if (!res.ok) { setErrors(data.errors ?? { _global: data.message ?? (L.error ?? 'Erreur') }); return; }
            onSaved(data.line, isEdit);
            if (isEdit) {
                onClose();
            } else {
                resetFormForCreate((data.line.ordre ?? form.ordre) + 1);
            }
        } catch {
            setErrors({ _global: (L.network_error ?? 'Erreur réseau') });
        } finally {
            setSaving(false);
        }
    };

    const canAdd = quoteStatu === 1;

    return (
        <>
            {/* Backdrop */}
            <div onClick={onClose} style={{
                position: 'fixed', inset: 0, background: 'rgba(0,0,0,0.35)',
                zIndex: 1040, opacity: open ? 1 : 0,
                pointerEvents: open ? 'auto' : 'none',
                transition: 'opacity 0.2s',
            }} />

            {/* Tab handle — independent fixed element, visible only when drawer is closed */}
            {canAdd && (
                <button
                    type="button"
                    onClick={onOpenCreate}
                    style={{
                        position: 'fixed',
                        right: 0,
                        top: '50%',
                        transform: 'translateY(-50%)',
                        width: 40,
                        padding: '18px 0',
                        background: '#28a745',
                        color: '#fff',
                        border: 'none',
                        borderRadius: '6px 0 0 6px',
                        boxShadow: '-3px 0 8px rgba(0,0,0,0.18)',
                        cursor: 'pointer',
                        opacity: open ? 0 : 1,
                        pointerEvents: open ? 'none' : 'auto',
                        transition: 'opacity 0.2s',
                        display: 'flex',
                        flexDirection: 'column',
                        alignItems: 'center',
                        gap: 8,
                        zIndex: 1049,
                    }}
                    title={L.add_line ?? 'Ajouter une ligne'}
                >
                    <i className="fas fa-plus" style={{ fontSize: 14 }} />
                    <span style={{
                        writingMode: 'vertical-rl',
                        transform: 'rotate(180deg)',
                        fontSize: 10,
                        fontWeight: 700,
                        letterSpacing: 1,
                        textTransform: 'uppercase',
                    }}>{L.add ?? 'Ajouter'}</span>
                </button>
            )}

            {/* Panel — fully off-screen when closed */}
            <div style={{
                position: 'fixed', top: 0, right: 0, bottom: 0,
                width: 460, maxWidth: '95vw',
                background: 'var(--bs-body-bg)', zIndex: 1050,
                display: 'flex', flexDirection: 'column',
                transform: open ? 'translateX(0)' : 'translateX(100%)',
                transition: 'transform 0.25s ease',
                boxShadow: '-4px 0 24px rgba(0,0,0,0.15)',
            }}>

                {/* Header */}
                <div className="d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-body-tertiary">
                    <strong>
                        {editingLine
                            ? <><i className="fas fa-edit me-2 text-warning" />{L.edit_line ?? 'Modifier la ligne'}</>
                            : <><i className="fas fa-plus-circle me-2 text-success" />{L.new_line ?? 'Nouvelle ligne'}</>}
                    </strong>
                    <button type="button" className="btn btn-sm btn-outline-secondary" onClick={onClose}>
                        <i className="fas fa-times" />
                    </button>
                </div>

                {/* Body */}
                <div className="flex-grow-1 overflow-auto p-3">
                    {errors._global && <div className="alert alert-danger py-2">{errors._global}</div>}

                    <form id="line-drawer-form" onSubmit={handleSubmit}>

                        {/* Product */}
                        <div className="mb-3 mb-2 position-relative">
                            <label className="mb-1 small fw-bold">{L.product ?? 'Produit'}</label>
                            <div className="input-group input-group-sm">
                                <span className="input-group-text"><i className="fas fa-barcode" /></span>
                                <input
                                    type="text"
                                    className="form-control"
                                    placeholder={L.search_product ?? 'Rechercher un produit…'}
                                    value={productSearch}
                                    onChange={(e) => { setProductSearch(e.target.value); setShowProductList(true); if (!e.target.value) handleProductClear(); }}
                                    onFocus={() => setShowProductList(true)}
                                    onBlur={() => setTimeout(() => setShowProductList(false), 150)}
                                    disabled={isReadOnly}
                                />
                                {form.product_id && (
                                    <button type="button" className="btn btn-sm btn-outline-secondary" onClick={handleProductClear}>
                                            <i className="fas fa-times" />
                                        </button>
                                )}
                            </div>
                            {showProductList && filteredProducts.length > 0 && (
                                <div style={{
                                    position: 'absolute', zIndex: 1060, left: 0, right: 0,
                                    background: 'var(--bs-body-bg)', border: '1px solid #ccc',
                                    borderRadius: '0 0 4px 4px', maxHeight: 200, overflowY: 'auto',
                                    boxShadow: '0 4px 8px rgba(0,0,0,0.12)',
                                }}>
                                    {filteredProducts.map((p) => (
                                        <div key={p.id} className="px-3 py-2"
                                            style={{ cursor: 'pointer', fontSize: '0.85rem' }}
                                            onMouseDown={() => handleProductSelect(p)}
                                            onMouseEnter={(e) => e.currentTarget.style.background = '#f0f4ff'}
                                            onMouseLeave={(e) => e.currentTarget.style.background = ''}>
                                            <strong>{p.code}</strong>
                                            <span className="text-muted ms-2">{p.label}</span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* Code + Ordre */}
                        <div className="row gx-2">
                            <div className="mb-3 col-5 mb-2">
                                <label className="mb-1 small fw-bold">{L.external_ref ?? 'Réf. externe'}</label>
                                <div className="input-group input-group-sm">
                                    <span className="input-group-text"><i className="fas fa-external-link-square-alt" /></span>
                                    <input type="text" className={`form-control ${errors.code ? 'is-invalid' : ''}`}
                                        placeholder={L.external_code ?? 'Code externe'} value={form.code}
                                        onChange={(e) => set('code', e.target.value)} disabled={isReadOnly} />
                                </div>
                            </div>
                            <div className="mb-3 col-3 mb-2">
                                <label className="mb-1 small fw-bold">{L.drawing_index ?? 'Ind. plan'}</label>
                                <input type="text" className={`form-control form-control-sm ${errors.ind ? 'is-invalid' : ''}`}
                                    maxLength={50} placeholder="A, B…" value={form.ind ?? ''}
                                    onChange={(e) => set('ind', e.target.value)} disabled={isReadOnly} />
                            </div>
                            <div className="mb-3 col-4 mb-2">
                                <label className="mb-1 small fw-bold">{L.order ?? 'Ordre'}</label>
                                <input type="number" className={`form-control form-control-sm ${errors.ordre ? 'is-invalid' : ''}`}
                                    min="1" value={form.ordre}
                                    onChange={(e) => set('ordre', e.target.value)} disabled={isReadOnly} />
                            </div>
                        </div>

                        {/* Label */}
                        <div className="mb-3 mb-2">
                            <label className="mb-1 small fw-bold">{L.description ?? 'Description'} <span className="text-danger">*</span></label>
                            <div className="input-group input-group-sm">
                                <span className="input-group-text"><i className="fas fa-tags" /></span>
                                <input type="text" className={`form-control ${errors.label ? 'is-invalid' : ''}`}
                                    placeholder={L.line_description ?? 'Description de la ligne'} value={form.label}
                                    onChange={(e) => set('label', e.target.value)} disabled={isReadOnly} />
                            </div>
                            {errors.label && <div className="invalid-feedback d-block">{errors.label[0]}</div>}
                            {!isReadOnly && (
                                <RewriteButton endpoint={endpoints.rewrite} value={form.label} maxLength={255}
                                    onAccept={(text) => set('label', text)} trans={aiTrans} />
                            )}
                        </div>

                        {/* Repères d'équipement */}
                        <EquipmentTagsInput value={form.equipment_tag} qty={form.qty} trans={tagTrans}
                            onChange={(v) => set('equipment_tag', v)} disabled={isReadOnly}
                            error={Object.entries(errors).find(([k]) => k.startsWith('equipment_tag'))?.[1]?.[0]} />

                        {/* Qty + Unit */}
                        <div className="row gx-2">
                            <div className="mb-3 col-5 mb-2">
                                <label className="mb-1 small fw-bold">{L.quantity ?? 'Quantité'} <span className="text-danger">*</span></label>
                                <div className="input-group input-group-sm">
                                    <span className="input-group-text"><i className="fas fa-times" /></span>
                                    <input type="number" className={`form-control ${errors.qty ? 'is-invalid' : ''}`}
                                        min="0" step="0.001" value={form.qty}
                                        onChange={(e) => set('qty', e.target.value)} disabled={isReadOnly} />
                                </div>
                                {errors.qty && <div className="invalid-feedback d-block">{errors.qty[0]}</div>}
                            </div>
                            <div className="mb-3 col-7 mb-2">
                                <label className="mb-1 small fw-bold">{L.unit ?? 'Unité'}</label>
                                <select className="form-select form-select-sm" value={form.methods_units_id}
                                    onChange={(e) => set('methods_units_id', e.target.value)} disabled={isReadOnly}>
                                    <option value="">{L.unit_placeholder ?? '— Unité —'}</option>
                                    {(selectData.units ?? []).map((u) => (
                                        <option key={u.id} value={u.id}>{u.code} - {u.label}</option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        {/* Price + Discount */}
                        <div className="row gx-2">
                            <div className="mb-3 col-6 mb-2">
                                <label className="mb-1 small fw-bold">{L.unit_price ?? 'Prix unitaire'} <span className="text-danger">*</span></label>
                                <div className="input-group input-group-sm">
                                    <span className="input-group-text">{selectData.currency ?? '€'}</span>
                                    <input type="number" className={`form-control ${errors.selling_price ? 'is-invalid' : ''}`}
                                        min="0" step="0.001" value={form.selling_price}
                                        onChange={(e) => set('selling_price', e.target.value)} disabled={isReadOnly} />
                                </div>
                                {errors.selling_price && <div className="invalid-feedback d-block">{errors.selling_price[0]}</div>}
                            </div>
                            <div className="mb-3 col-6 mb-2">
                                <label className="mb-1 small fw-bold">{L.discount_pct ?? 'Remise %'}</label>
                                <div className="input-group input-group-sm">
                                    <span className="input-group-text"><i className="fas fa-percentage" /></span>
                                    <input type="number" className={`form-control ${errors.discount ? 'is-invalid' : ''}`}
                                        min="0" max="100" step="0.01" value={form.discount}
                                        onChange={(e) => set('discount', e.target.value)} disabled={isReadOnly} />
                                </div>
                            </div>
                        </div>

                        {/* VAT + Delivery */}
                        <div className="row gx-2">
                            <div className="mb-3 col-6 mb-2">
                                <label className="mb-1 small fw-bold">{L.vat ?? 'TVA'}</label>
                                <select className="form-select form-select-sm" value={form.accounting_vats_id}
                                    onChange={(e) => set('accounting_vats_id', e.target.value)} disabled={isReadOnly}>
                                    <option value="">{L.vat_placeholder ?? '— TVA —'}</option>
                                    {(selectData.vats ?? []).map((v) => (
                                        <option key={v.id} value={v.id}>{v.label}</option>
                                    ))}
                                </select>
                            </div>
                            <div className="mb-3 col-6 mb-2">
                                <label className="mb-1 small fw-bold">{L.delivery_date ?? 'Date livraison'}</label>
                                <input type="date" className="form-control form-control-sm" value={form.delivery_date}
                                    onChange={(e) => set('delivery_date', e.target.value)} disabled={isReadOnly} />
                            </div>
                        </div>

                        {/* Statut (edit only) */}
                        {editingLine && (
                            <div className="mb-3 mb-2">
                                <label className="mb-1 small fw-bold">{L.status ?? 'Statut'}</label>
                                <select className="form-select form-select-sm" value={form.statu}
                                    onChange={(e) => set('statu', Number(e.target.value))} disabled={isReadOnly}>
                                    {Object.entries(STATUS_CONFIG).map(([id, cfg]) => (
                                        <option key={id} value={id}>{L[`quote_status_${id}`] ?? cfg.label}</option>
                                    ))}
                                </select>
                            </div>
                        )}

                        <PriceGrid priceList={priceList} currentQty={form.qty}
                            onApplyPrice={(price) => set('selling_price', price)} />
                    </form>
                </div>

                {/* Footer */}
                <div className="border-top px-3 py-2 d-flex justify-content-between align-items-center bg-body-tertiary">
                    {editingLine?.detail_url ? (
                        <a href={editingLine.detail_url} className="btn btn-sm btn-outline-info"
                            target="_blank" rel="noreferrer">
                            <i className="fas fa-info-circle me-1" />{L.technical_details ?? 'Détails techniques'}
                        </a>
                    ) : <span />}
                    <div>
                        <button type="button" className="btn btn-sm btn-outline-secondary me-2" onClick={onClose}>
                            {L.cancel ?? 'Annuler'}
                        </button>
                        {!isReadOnly && (
                            <button type="submit" form="line-drawer-form" className="btn btn-sm btn-success" disabled={saving}>
                                {editingLine
                                    ? saving
                                        ? <><i className="fas fa-spinner fa-spin me-1" />{L.saving ?? 'Enregistrement…'}</>
                                        : <><i className="fas fa-save me-1" />{L.save ?? 'Enregistrer'}</>
                                    : saving
                                        ? <><i className="fas fa-spinner fa-spin me-1" />{L.adding ?? 'Ajout…'}</>
                                        : <><i className="fas fa-plus me-1" />{L.add ?? 'Ajouter'}</>}
                            </button>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

// ---------------------------------------------------------------------------
// PresentationRow — section, sous-total ou texte (ni quantité, ni prix, ni TVA)
// ---------------------------------------------------------------------------

const PRESENTATION_LABELS = {
    [LINE_TYPES.SECTION]:  'Section',
    get [LINE_TYPES.SUBTOTAL]() { return L.subtotal ?? 'Sous-total'; },
    get [LINE_TYPES.TEXT]() { return L.text ?? 'Texte'; },
};

function PresentationRow({
    line, info, sectionLabel, quoteStatu, units, currency, autoEdit, extraColumns = 0,
    onSaveLabel, onDelete, onPresentation,
    canDrag, onDragStart, onDragEnter, onDragEnd, isDragOver, isDragging,
}) {
    const [editing, setEditing] = useState(!!autoEdit);
    const [label, setLabel]     = useState(line.label ?? '');
    const editable = quoteStatu === 1;
    const type     = line.line_type;

    useEffect(() => { if (!editing) setLabel(line.label ?? ''); }, [line.label, editing]);

    const money = (v) => Number(v ?? 0).toLocaleString('fr-FR', { style: 'currency', currency: currency || 'EUR' });

    const save = async () => {
        if (await onSaveLabel(line, label)) setEditing(false);
    };
    const onKeyDown = (e) => {
        if (e.key === 'Escape') { setLabel(line.label ?? ''); setEditing(false); }
        if (e.key === 'Enter' && (type !== LINE_TYPES.TEXT || e.ctrlKey)) { e.preventDefault(); save(); }
    };

    const rowStyle = {
        opacity:    isDragging ? 0.4 : 1,
        borderTop:  isDragOver ? '3px solid #007bff' : undefined,
        transition: 'border-top 0.1s, opacity 0.15s',
        background: type === LINE_TYPES.SECTION ? '#e9ecef' : type === LINE_TYPES.SUBTOTAL ? '#f8f9fa' : undefined,
    };

    const subtotalLabel = line.label || (sectionLabel ? fmt(L.subtotal_of ?? 'Sous-total :section', { section: sectionLabel }) : (L.subtotal ?? 'Sous-total'));

    const editor = type === LINE_TYPES.TEXT ? (
        <textarea className="form-control form-control-sm" rows={2} maxLength={255} autoFocus
            value={label} onChange={(e) => setLabel(e.target.value)} onKeyDown={onKeyDown}
            placeholder={L.text_placeholder ?? 'Texte imprimé sur le devis (Ctrl+Entrée pour valider)'} />
    ) : (
        <input type="text" className="form-control form-control-sm" maxLength={255} autoFocus
            value={label} onChange={(e) => setLabel(e.target.value)} onKeyDown={onKeyDown}
            placeholder={type === LINE_TYPES.SUBTOTAL ? subtotalLabel : (L.section_title ?? 'Titre de la section')} />
    );

    return (
        <tr
            className={`line-${type}`}
            draggable={canDrag}
            onDragStart={canDrag ? onDragStart : undefined}
            onDragEnter={canDrag ? onDragEnter : undefined}
            onDragEnd={canDrag ? onDragEnd : undefined}
            onDragOver={canDrag ? (e) => e.preventDefault() : undefined}
            style={rowStyle}
        >
            <td style={{ width: 52, cursor: canDrag ? 'grab' : 'default', userSelect: 'none', padding: '2px 4px', verticalAlign: 'middle' }}>
                <i className="fas fa-grip-vertical me-1" style={{ color: '#aaa' }} />
                <span className="text-muted small">{line.ordre}</span>
            </td>
            <td colSpan={11 + extraColumns}>
                <div className="d-flex align-items-center" style={{ gap: '0.5rem' }}>
                    <span className="badge text-bg-light border" title={L[`type_${type}`] ?? PRESENTATION_LABELS[type]}>
                        <i className={`fas fa-fw ${type === LINE_TYPES.SECTION ? 'fa-heading' : type === LINE_TYPES.SUBTOTAL ? 'fa-equals' : 'fa-paragraph'}`} />
                    </span>

                    {editing ? (
                        <div className="flex-grow-1 d-flex" style={{ gap: '0.25rem' }}>
                            {editor}
                            <button type="button" className="btn btn-sm btn-success" onClick={save} title={L.save ?? 'Enregistrer'}><i className="fas fa-check" /></button>
                            <button type="button" className="btn btn-sm btn-outline-secondary" title={L.cancel ?? 'Annuler'}
                                onClick={() => { setLabel(line.label ?? ''); setEditing(false); }}><i className="fas fa-times" /></button>
                        </div>
                    ) : type === LINE_TYPES.SECTION ? (
                        <span className="flex-grow-1">
                            <strong className="text-uppercase">{line.label}</strong>
                            {info?.empty && (
                                <span className="badge text-bg-warning ms-2"
                                    title={L.section_help ?? 'Une section regroupe les lignes placées en dessous d\'elle, jusqu\'à la section suivante'}>
                                    <i className="fas fa-exclamation-triangle me-1" />
                                    {L.section_empty ?? 'Section vide : placez-la au-dessus de ses lignes'}
                                </span>
                            )}
                        </span>
                    ) : type === LINE_TYPES.SUBTOTAL ? (
                        <span className="flex-grow-1 text-end fw-bold">{subtotalLabel}</span>
                    ) : (
                        <span className="flex-grow-1 fst-italic" style={{ whiteSpace: 'pre-wrap' }}>{line.label}</span>
                    )}

                    {type === LINE_TYPES.SECTION && (
                        <>
                            <select className="form-select form-select-sm" style={{ width: 'auto' }}
                                value={Number(line.pdf_package ?? 0)} disabled={!editable}
                                title={L.section_print ?? 'Impression de la section sur le devis'}
                                onChange={(e) => onPresentation(line, { pdf_package: Number(e.target.value) })}>
                                <option value={PACKAGE.NONE}>{L.package_none ?? 'Détail imprimé'}</option>
                                <option value={PACKAGE.AMOUNT}>{L.package_amount ?? 'Forfait : montant seul'}</option>
                                <option value={PACKAGE.UNIT}>{L.package_unit ?? 'Forfait : 1 × unité'}</option>
                            </select>
                            {Number(line.pdf_package) === PACKAGE.UNIT && (
                                <select className="form-select form-select-sm" style={{ width: 'auto' }}
                                    value={line.methods_units_id ?? ''} disabled={!editable}
                                    title={L.package_unit_help ?? 'Unité imprimée — créez une unité « Forfait » dans Méthodes > Unités si besoin'}
                                    onChange={(e) => onPresentation(line, { methods_units_id: Number(e.target.value) })}>
                                    {(units ?? []).map((u) => <option key={u.id} value={u.id}>{u.label}</option>)}
                                </select>
                            )}
                            <span className="fw-bold text-nowrap" title={L.section_total_help ?? 'Total HT de la section, lignes masquées comprises'}>
                                {money(info?.amount)}
                            </span>
                        </>
                    )}

                    {type === LINE_TYPES.SUBTOTAL && (
                        <span className={`fw-bold text-nowrap ${info?.inPackage ? 'text-muted' : ''}`}
                            title={info?.inPackage ? (L.subtotal_in_package ?? 'Non imprimé : la section est au forfait') : (L.subtotal_computed ?? 'Calculé, jamais saisi')}>
                            {money(info?.amount)}
                        </span>
                    )}
                </div>
            </td>
            <td>
                {editable && !editing && (
                    <div className="btn-group btn-group-xs">
                        <button type="button" className="btn btn-sm btn-outline-secondary" title={L.edit_label ?? 'Modifier le libellé'} onClick={() => setEditing(true)}>
                            <i className="fas fa-edit text-warning" />
                        </button>
                        <button type="button" className="btn btn-sm btn-outline-secondary" title={L.delete ?? 'Supprimer'} onClick={() => onDelete(line.id)}>
                            <i className="fas fa-trash text-danger" />
                        </button>
                    </div>
                )}
            </td>
        </tr>
    );
}

// ---------------------------------------------------------------------------
// LineRow  — avec drag-and-drop
// ---------------------------------------------------------------------------

function LineRow({
    line, quoteStatu, onEdit, onDelete, onDuplicate, onBreakDown, onCreateProduct, onOpenTaskModal, onToggleSelect, selected,
    info, onToggleHidden, onInsert,
    showMargin = false, marginThreshold = 0, marginTrans = {}, currency,
    // drag props
    canDrag, onDragStart, onDragEnter, onDragEnd, isDragOver, isDragging, tagTrans = {}, dictationTrans = {},
}) {
    const [menuOpen, setMenuOpen] = useState(false);
    const [menuStyle, setMenuStyle] = useState({});
    const menuRef   = useRef(null);
    const toggleRef = useRef(null);

    useEffect(() => {
        if (!menuOpen) return;
        const close = (e) => { if (menuRef.current && !menuRef.current.contains(e.target)) setMenuOpen(false); };
        document.addEventListener('mousedown', close);
        return () => document.removeEventListener('mousedown', close);
    }, [menuOpen]);

    const handleToggleMenu = () => {
        if (!menuOpen && toggleRef.current) {
            const rect    = toggleRef.current.getBoundingClientRect();
            const menuH   = 330; // estimated height
            const openUp  = rect.bottom + menuH > window.innerHeight;
            setMenuStyle(openUp
                ? { position: 'fixed', bottom: window.innerHeight - rect.top, top: 'auto', left: 'auto', right: window.innerWidth - rect.right, width: 'auto', minWidth: 180, maxWidth: 220, zIndex: 1060 }
                : { position: 'fixed', top: rect.bottom, bottom: 'auto', left: 'auto', right: window.innerWidth - rect.right, width: 'auto', minWidth: 180, maxWidth: 220, zIndex: 1060 }
            );
        }
        setMenuOpen((v) => !v);
    };

    const statusCfg = STATUS_CONFIG[line.statu];
    const cfg      = statusCfg ? { ...statusCfg, label: L[`quote_status_${line.statu}`] ?? statusCfg.label } : { badge: 'text-bg-secondary', label: '—' };
    const level    = marginLevel(line.margin, marginThreshold);
    const money    = (v) => Number(v ?? 0).toLocaleString('fr-FR', { style: 'currency', currency: currency || 'EUR' });
    const marginTitle = level === 'none'
        ? (marginTrans.no_cost ?? 'Pas de coût de revient')
        : [
            `${marginTrans.unit_cost ?? 'Coût unitaire'} : ${money(line.margin.unit_cost)}`,
            `${marginTrans.cost_total ?? 'Coût de revient'} : ${money(line.margin.cost_total)}`,
            `${marginTrans.sale_total ?? 'Prix de vente HT'} : ${money(line.margin.sale_total)}`,
            ...(level === 'below' ? [(marginTrans.below_threshold ?? 'Marge sous le seuil de :threshold %').replace(':threshold', marginThreshold)] : []),
        ].join('\n');

    const rowStyle = {
        opacity:        isDragging  ? 0.4  : (line.hide_on_pdf ? 0.55 : 1),
        borderTop:      isDragOver  ? '3px solid #007bff' : undefined,
        transition:     'border-top 0.1s, opacity 0.15s',
        background:     selected    ? '#eef4ff' : undefined,
    };

    return (
        <tr
            className={showMargin && level === 'below' ? 'table-danger' : undefined}
            draggable={canDrag}
            onDragStart={canDrag ? onDragStart : undefined}
            onDragEnter={canDrag ? onDragEnter : undefined}
            onDragEnd={canDrag ? onDragEnd : undefined}
            onDragOver={canDrag ? (e) => e.preventDefault() : undefined}
            style={rowStyle}
        >
            {/* Drag handle + thumbnail ou ordre */}
            <td style={{ width: 52, cursor: canDrag ? 'grab' : 'default', userSelect: 'none', padding: '2px 4px', verticalAlign: 'middle' }}>
                {line.picture || line.plan_file ? (
                    <div style={{ position: 'relative', display: 'inline-block' }}>
                        {line.picture ? (
                            <img
                                src={`/images/quote-lines/${line.picture}`}
                                alt=""
                                style={{ width: 42, height: 42, objectFit: 'contain', background: 'var(--bs-tertiary-bg)', border: '1px solid var(--bs-border-color)', borderRadius: 3, display: 'block' }}
                            />
                        ) : (
                            <FileThumbnail file={line.plan_file} />
                        )}
                        <span style={{ position: 'absolute', bottom: 0, right: 0, background: 'rgba(0,0,0,0.55)', color: '#fff', fontSize: '0.6rem', padding: '0 3px', borderRadius: '3px 0 3px 0', lineHeight: '1.5' }}>
                            {line.ordre}
                        </span>
                    </div>
                ) : (
                    <>
                        <i className="fas fa-grip-vertical me-1" style={{ color: '#aaa' }} />
                        <span className="text-muted small">{line.ordre}</span>
                    </>
                )}
            </td>

            {/* Select */}
            <td style={{ width: 32 }}>
                <input type="checkbox" checked={selected}
                    onChange={() => onToggleSelect(line.id)}
                    disabled={quoteStatu !== 1 && quoteStatu !== 2} />
            </td>

            {/* Code */}
            <td className="small">{line.code || '—'}{line.ind ? <span className="badge text-bg-light ms-1" title={L.drawing_index_title ?? 'Indice du plan'}>{L.ind_short ?? 'ind.'} {line.ind}</span> : null}<SubAssemblyBadge line={line} L={L} /></td>

            {/* Product link */}
            <td style={{ width: 36 }}>
                {line.product_id && line.product_url
                    ? <a href={line.product_url} className="btn btn-sm btn-outline-secondary" target="_blank" rel="noreferrer"><i className="fas fa-cube" /></a>
                    : null}
            </td>

            {/* Label */}
            <td style={{ maxWidth: 200, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                {line.hide_on_pdf && (
                    <i className="fas fa-eye-slash text-muted me-1" title={L.hidden_on_pdf ?? 'Masquée sur le PDF : comptée dans le total, non imprimée'} />
                )}
                <span title={line.label}>{line.label}</span>
                {line.configured && (
                    <span className="badge text-bg-light border ms-1" title={line.configured}>
                        <i className="fas fa-sliders-h me-1" />{line.configured}
                    </span>
                )}
                {line.ai_proposed && (
                    <span className="badge text-bg-light border ms-1" title={dictationTrans.badge_title}>
                        <i className="fas fa-robot me-1" />{dictationTrans.badge ?? 'IA'}
                    </span>
                )}
                {info?.inPackage && (
                    <span className="badge text-bg-light border ms-1" title={L.in_package ?? 'Section au forfait : la ligne n\'est pas détaillée sur le PDF'}>{L.package_badge ?? 'forfait'}</span>
                )}
                <EquipmentTagBadges tags={line.equipment_tag} title={tagTrans.label} />
            </td>

            {/* Qty */}
            <td className="text-end">{formatQty(line.qty)}</td>

            {/* Unit */}
            <td className="small">{line.unit_label ?? '—'}</td>

            {/* Price */}
            <td className={`text-end fw-bold ${line.use_calculated_price ? 'bg-warning' : ''}`}
                title={line.use_calculated_price ? (L.calculated_price ?? 'Prix calculé') : ''}>
                {line.formatted_price}
            </td>

            {/* Discount */}
            <td className="text-end">{line.discount} %</td>

            {/* Margin — interne, jamais imprimée */}
            {showMargin && (
                <td className="text-end text-nowrap" title={marginTitle}>
                    {level === 'none' ? (
                        <span className="text-body-secondary">—</span>
                    ) : (
                        <>
                            <span className={`fw-bold ${level === 'below' ? 'text-danger' : 'text-success'}`}>
                                {level === 'below' && <i className="fas fa-exclamation-triangle me-1" />}
                                {formatMarginRate(line.margin.margin_rate)}
                            </span>
                            <div className="small text-body-secondary">{money(line.margin.margin)}</div>
                        </>
                    )}
                </td>
            )}

            {/* VAT */}
            <td className="small">{line.vat_label ?? '—'}</td>

            {/* Delivery */}
            <td className="small" style={{ whiteSpace: 'nowrap' }}>{formatDate(line.delivery_date)}</td>

            {/* Status */}
            <td>
                <span className={`badge ${cfg.badge}`}>{cfg.label}</span>
                {line.statu === 3 && line.order_url && (
                    <a href={line.order_url} className="badge text-bg-primary ms-1" target="_blank" rel="noreferrer">
                        <i className="fas fa-file-alt" /> {line.order_code}
                    </a>
                )}
            </td>

            {/* Actions */}
            <td>
                <div className="btn-group btn-group-xs" ref={menuRef}>
                    {quoteStatu === 1 && (
                        <button type="button" className="btn btn-sm btn-outline-secondary"
                            title={line.hide_on_pdf ? (L.show_on_pdf ?? 'Afficher sur le PDF') : (L.hide_on_pdf ?? 'Masquer sur le PDF (reste comptée dans le total)')}
                            onClick={() => onToggleHidden(line)}>
                            <i className={`fas ${line.hide_on_pdf ? 'fa-eye-slash text-muted' : 'fa-eye'}`} />
                        </button>
                    )}
                    <a href={line.detail_url} className="btn btn-sm btn-teal" target="_blank" rel="noreferrer" title={L.technical_details ?? 'Détails techniques'}>
                        <i className="fas fa-info-circle" />
                    </a>
                    {line.task_count > 0 && (
                        <button type="button" className="btn btn-sm btn-warning"
                            title={fmt(L.tasks_count ?? 'Tâches (:count)', { count: line.task_count })}
                            onClick={() => onOpenTaskModal(line)}>
                            <span className="badge text-bg-dark">{line.task_count}</span>
                        </button>
                    )}
                    <button ref={toggleRef} className="btn btn-sm btn-outline-secondary dropdown-toggle dropdown-toggle-split"
                        onClick={handleToggleMenu} />
                    {menuOpen && (
                        <div className="dropdown-menu show" style={menuStyle}>
                            {quoteStatu === 1 && (
                                <button className="dropdown-item"
                                    onClick={() => { onEdit(line); setMenuOpen(false); }}>
                                    <i className="fas fa-edit fa-fw me-2 text-warning" />{L.edit ?? 'Modifier'}
                                </button>
                            )}
                            {quoteStatu === 1 && (
                                <button className="dropdown-item"
                                    onClick={() => { onDuplicate(line.id); setMenuOpen(false); }}>
                                    <i className="fas fa-copy fa-fw me-2 text-info" />{L.duplicate ?? 'Dupliquer'}
                                </button>
                            )}
                            {quoteStatu === 1 && (
                                <button className="dropdown-item text-danger"
                                    onClick={() => { onDelete(line.id); setMenuOpen(false); }}>
                                    <i className="fas fa-trash fa-fw me-2" />{L.delete ?? 'Supprimer'}
                                </button>
                            )}
                            {quoteStatu === 1 && onCreateProduct && line.code && line.label && (
                                <button className="dropdown-item"
                                    onClick={() => { onCreateProduct(line.id); setMenuOpen(false); }}>
                                    <i className="fas fa-barcode fa-fw me-2 text-success" />{L.create_product ?? 'Créer un produit'}
                                </button>
                            )}
                            {quoteStatu === 1 && (
                                <>
                                    <div className="dropdown-divider" />
                                    <button className="dropdown-item"
                                        onClick={() => { onInsert(LINE_TYPES.SECTION, line.ordre); setMenuOpen(false); }}>
                                        <i className="fas fa-heading fa-fw me-2 text-secondary" />{L.insert_section ?? 'Insérer une section au-dessus'}
                                    </button>
                                    <button className="dropdown-item"
                                        onClick={() => { onInsert(LINE_TYPES.TEXT, line.ordre); setMenuOpen(false); }}>
                                        <i className="fas fa-paragraph fa-fw me-2 text-secondary" />{L.insert_text ?? 'Insérer un texte au-dessus'}
                                    </button>
                                    <button className="dropdown-item"
                                        onClick={() => { onInsert(LINE_TYPES.SUBTOTAL, line.ordre + 1); setMenuOpen(false); }}>
                                        <i className="fas fa-equals fa-fw me-2 text-secondary" />{L.insert_subtotal ?? 'Insérer un sous-total en dessous'}
                                    </button>
                                </>
                            )}
                            <div className="dropdown-divider" />
                            <a className="dropdown-item" href={line.detail_url} target="_blank" rel="noreferrer">
                                <i className="fas fa-info-circle fa-fw me-2 text-teal" />{L.technical_details ?? 'Détails techniques'}
                            </a>
                            {quoteStatu === 1 && line.product_id && (
                                <button className="dropdown-item"
                                    onClick={() => { onBreakDown(line.id); setMenuOpen(false); }}>
                                    <i className="fas fa-sitemap fa-fw me-2 text-secondary" />{L.breakdown ?? 'Découpage technique'}
                                </button>
                            )}
                            <button className="dropdown-item"
                                onClick={() => { onOpenTaskModal(line); setMenuOpen(false); }}>
                                <i className="fas fa-list fa-fw me-2 text-warning" />{L.tasks_open ?? 'Tâches ('}{line.task_count})
                            </button>
                        </div>
                    )}
                </div>
            </td>
        </tr>
    );
}

// ---------------------------------------------------------------------------
// Conversion en commande d'un devis mis en page
// ---------------------------------------------------------------------------

function ConvertOrderModal({ count, onConfirm, onClose }) {
    const [presentation, setPresentation] = useState('keep');

    return (
        <div className="modal d-block" tabIndex={-1} style={{ background: 'rgba(0,0,0,0.4)' }}>
            <div className="modal-dialog">
                <div className="modal-content">
                    <div className="modal-header">
                        <h5 className="modal-title">{fmt(count > 1 ? (L.create_order_title_many ?? 'Créer une commande (:count lignes)') : (L.create_order_title_one ?? 'Créer une commande (:count ligne)'), { count })}<GuideHelp guide="vente-complete" section="transformer-le-devis-en-commande" /></h5>
                        <button type="button" onClick={onClose} aria-label="Close" className="btn-close float-end"></button>
                    </div>
                    <div className="modal-body">
                        <p className="mb-2">{L.convert_intro ?? 'Ce devis contient des sections, sous-totaux ou textes. Sur la commande :'}</p>
                        <div className="form-check mb-2">
                            <input type="radio" id="presentation-keep" className="form-check-input"
                                checked={presentation === 'keep'} onChange={() => setPresentation('keep')} />
                            <label className="form-check-label" htmlFor="presentation-keep">
                                <strong>{L.convert_keep ?? 'Reporter la mise en page'}</strong>
                                <div className="small text-muted">
                                    {L.convert_keep_help ?? 'Les sections des lignes choisies, leurs sous-totaux et textes, les forfaits et lignes masquées : le PDF de commande ressemble au devis.'}
                                </div>
                            </label>
                        </div>
                        <div className="form-check ">
                            <input type="radio" id="presentation-drop" className="form-check-input"
                                checked={presentation === 'drop'} onChange={() => setPresentation('drop')} />
                            <label className="form-check-label" htmlFor="presentation-drop">
                                <strong>{L.convert_drop ?? 'Articles seuls'}</strong>
                                <div className="small text-muted">{L.convert_drop_help ?? 'La commande ne reprend que les lignes article.'}</div>
                            </label>
                        </div>
                        <p className="small text-muted mt-3 mb-0">
                            <i className="fas fa-info-circle me-1" />
                            {L.convert_note ?? 'Dans les deux cas, seuls les articles se livrent et se facturent.'}
                        </p>
                    </div>
                    <div className="modal-footer">
                        <button type="button" className="btn btn-outline-secondary btn-sm" onClick={onClose}>{L.cancel ?? 'Annuler'}</button>
                        <button type="button" className="btn btn-primary btn-sm" onClick={() => onConfirm(presentation)}>
                            <i className="fas fa-folder me-1" />{L.create_order_confirm ?? 'Créer la commande'}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// QuoteLinesPage
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Import de lignes depuis un autre devis ou une trame
// ---------------------------------------------------------------------------

function ImportLinesModal({ endpoints, onImported, onClose }) {
    const [search, setSearch]     = useState('');
    const [sources, setSources]   = useState(null);
    const [open, setOpen]         = useState(new Set());
    const [picked, setPicked]     = useState(new Set());
    const [saving, setSaving]     = useState(false);
    const [error, setError]       = useState(null);

    useEffect(() => {
        const timer = setTimeout(() => {
            setSources(null);
            const params = new URLSearchParams(search ? { search } : {});
            fetch(`${endpoints.importSources}?${params}`, { headers: { Accept: 'application/json' } })
                .then((r) => r.json())
                .then((data) => setSources(data.data ?? []))
                .catch(() => setSources([]));
        }, 300);
        return () => clearTimeout(timer);
    }, [search]);

    const toggle = (set, setter, id) => setter(() => { const ns = new Set(set); ns.has(id) ? ns.delete(id) : ns.add(id); return ns; });

    const toggleQuote = (source) => {
        const ids = source.lines.map((l) => l.id);
        const all = ids.every((id) => picked.has(id));
        setPicked(() => { const ns = new Set(picked); ids.forEach((id) => (all ? ns.delete(id) : ns.add(id))); return ns; });
    };

    const handleImport = async () => {
        setSaving(true);
        setError(null);
        const res  = await apiFetch(endpoints.importFrom, { method: 'POST', body: JSON.stringify({ line_ids: [...picked] }) });
        const data = await res.json().catch(() => ({}));
        if (res.ok) {
            onImported(data.lines ?? []);
        } else {
            setError(data.message ?? (L.error_import ?? 'Erreur lors de l\'import des lignes'));
            setSaving(false);
        }
    };

    const money = (v) => Number(v ?? 0).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    return (
        <div className="modal fade show d-block" tabIndex="-1" style={{ background: 'rgba(0,0,0,.5)' }}>
            <div className="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
                <div className="modal-content">
                    <div className="modal-header">
                        <h5 className="modal-title"><i className="fas fa-file-import me-2" />{L.import_title ?? 'Importer des lignes d\'un autre devis'}<GuideHelp guide="devis-avance" section="copier-des-lignes-dun-autre-devis-ou-dune-trame" /></h5>
                        <button type="button" onClick={onClose} aria-label="Close" className="btn-close float-end"></button>
                    </div>
                    <div className="modal-body">
                        <div className="input-group input-group-sm mb-3">
                            <span className="input-group-text"><i className="fas fa-search" /></span>
                            <input type="text" className="form-control" autoFocus
                                placeholder={L.import_search ?? 'Code, libellé, client ou ligne…'}
                                value={search} onChange={(e) => setSearch(e.target.value)} />
                        </div>
                        <p className="text-muted small">
                            {L.import_help ?? 'Les lignes sont recopiées en fin de devis avec leur détail technique, leur gamme, leur nomenclature et leurs fichiers.'}
                        </p>
                        {error && <div className="alert alert-danger py-2">{error}</div>}
                        {sources === null ? (
                            <div className="text-center py-4"><i className="fas fa-spinner fa-spin me-2" />{L.loading ?? 'Chargement…'}</div>
                        ) : sources.length === 0 ? (
                            <p className="text-muted text-center py-4">{L.import_none ?? 'Aucun devis ne correspond.'}</p>
                        ) : sources.map((source) => {
                            const isOpen   = open.has(source.id);
                            const selected = source.lines.filter((l) => picked.has(l.id)).length;
                            return (
                                <div key={source.id} className="card card-outline card-secondary mb-2">
                                    <div className="card-header py-2 d-flex align-items-center" style={{ cursor: 'pointer', gap: '.5rem' }}
                                        onClick={() => toggle(open, setOpen, source.id)}>
                                        <input type="checkbox" onClick={(e) => e.stopPropagation()}
                                            checked={selected > 0 && selected === source.lines.length}
                                            ref={(el) => { if (el) el.indeterminate = selected > 0 && selected < source.lines.length; }}
                                            onChange={() => toggleQuote(source)} />
                                        <i className={`fas fa-chevron-${isOpen ? 'down' : 'right'} text-muted`} />
                                        {source.is_template
                                            ? <span className="badge text-bg-info"><i className="fas fa-layer-group me-1" />{L.template ?? 'Trame'}</span>
                                            : <span className="badge text-bg-light">{source.code}</span>}
                                        <strong className="text-truncate">{source.label}</strong>
                                        {source.companie && <span className="text-muted small text-truncate">— {source.companie}</span>}
                                        <span className="ms-auto badge text-bg-secondary">
                                            {selected > 0 ? `${selected} / ` : ''}{nLines(source.lines.length)}
                                        </span>
                                    </div>
                                    {isOpen && (
                                        <div className="card-body p-0">
                                            <table className="table table-sm table-hover mb-0">
                                                <tbody>
                                                    {source.lines.map((l) => (
                                                        <tr key={l.id} style={{ cursor: 'pointer' }} onClick={() => toggle(picked, setPicked, l.id)}>
                                                            <td style={{ width: 32 }}>
                                                                <input type="checkbox" checked={picked.has(l.id)} readOnly />
                                                            </td>
                                                            <td className="text-muted small">{l.code}</td>
                                                            <td>{l.label}</td>
                                                            <td className="text-end">{formatQty(l.qty)}</td>
                                                            <td className="text-end text-nowrap">{money(l.selling_price)}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                    <div className="modal-footer">
                        <button type="button" className="btn btn-secondary btn-sm" onClick={onClose}>{L.cancel ?? 'Annuler'}</button>
                        <button type="button" className="btn btn-primary btn-sm" disabled={picked.size === 0 || saving} onClick={handleImport}>
                            {saving ? <i className="fas fa-spinner fa-spin me-1" /> : <i className="fas fa-file-import me-1" />}
                            {picked.size > 0
                                ? fmt(picked.size > 1 ? (L.import_n_lines_many ?? 'Importer :count lignes') : (L.import_n_lines_one ?? 'Importer :count ligne'), { count: picked.size })
                                : (L.import ?? 'Importer')}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function QuoteLinesPage({ quoteId, quoteStatu: initialStatu, endpoints, trans = {} }) {
    L = trans.lines ?? {};
    const tagTrans = trans.equipment_tags ?? {};
    const dictationTrans = trans.quote_dictation ?? {};
    const aiTrans = trans.ai_text ?? {};
    const marginTrans = trans.quote_margin ?? {};
    const dpgfTrans = trans.dpgf ?? {};
    const configuratorTrans = trans.configurators ?? {};
    const [showMargin, setShowMargin]           = useState(() => readMarginColumnVisible());
    const [marginThreshold, setMarginThreshold] = useState(0);
    const [lines, setLines]             = useState([]);
    const [quoteStatu, setQuoteStatu]   = useState(Number(initialStatu));
    const [selectData, setSelectData]   = useState({});
    const [loading, setLoading]         = useState(true);
    const [drawerOpen, setDrawerOpen]   = useState(false);
    const [editingLine, setEditingLine] = useState(null);
    const [search, setSearch]           = useState('');
    const [selected, setSelected]       = useState(new Set());
    const [priceIncAmt, setPriceIncAmt]   = useState('');
    const [discountAll, setDiscountAll]   = useState('');
    const [flash, setFlash]               = useState(null);
    const [taskModalLine, setTaskModalLine] = useState(null);
    const [importOpen, setImportOpen]       = useState(false);
    const [dictationOpen, setDictationOpen] = useState(false);
    const [dpgfOpen, setDpgfOpen]           = useState(false);
    const [addMenuOpen, setAddMenuOpen]     = useState(false);
    const [autoEditId, setAutoEditId]       = useState(null);   // ligne de présentation tout juste créée
    const [convertOpen, setConvertOpen]     = useState(false);
    const [converting, setConverting]       = useState(false);

    const layout = useMemo(() => computeLayout(lines), [lines]);

    // Relecture des opérations obligatoires quand les lignes ou leur gamme changent
    // (la gamme se modifie dans la fenêtre des tâches : sa fermeture compte aussi).
    const operationsKey = useMemo(
        () => `${taskModalLine?.id ?? ''}|${lines.map(l => `${l.id}:${l.line_type}:${l.task_count ?? ''}`).join(',')}`,
        [lines, taskModalLine],
    );

    // Drag-and-drop state
    const dragIndexRef  = useRef(null);   // index in filteredLines
    const [dragOver, setDragOver] = useState(null); // index with top-border indicator

    const showFlash = (type, msg) => {
        setFlash({ type, msg });
        setTimeout(() => setFlash(null), 3500);
    };

    const refreshNextOrdre = (updated) => {
        const next = updated.reduce((m, l) => Math.max(m, l.ordre), 0) + 1;
        setSelectData((sd) => ({ ...sd, _nextOrdre: next }));
    };

    // Initial load
    useEffect(() => {
        Promise.all([
            fetch(endpoints.lines,      { headers: { Accept: 'application/json' } }).then((r) => r.json()),
            fetch(endpoints.selectData, { headers: { Accept: 'application/json' } }).then((r) => r.json()),
        ])
        .then(([linesData, sd]) => {
            const ls = linesData.lines ?? [];
            setLines(ls);
            setQuoteStatu(Number(linesData.quote_statu ?? initialStatu));
            setMarginThreshold(Number(linesData.margin_threshold ?? 0));
            const next = ls.reduce((m, l) => Math.max(m, l.ordre), 0) + 1;
            setSelectData({ ...sd, _nextOrdre: next });
        })
        .catch(() => showFlash('danger', (L.error_loading ?? 'Erreur lors du chargement')))
        .finally(() => setLoading(false));
    }, []);

    // ---------- Drag handlers ----------

    const handleDragStart = useCallback((e, index) => {
        dragIndexRef.current = index;
        e.dataTransfer.effectAllowed = 'move';
        // ghost image transparent (Firefox needs this)
        const ghost = document.createElement('span');
        ghost.style.cssText = 'position:fixed;top:-999px';
        document.body.appendChild(ghost);
        e.dataTransfer.setDragImage(ghost, 0, 0);
        setTimeout(() => document.body.removeChild(ghost), 0);
    }, []);

    const handleDragEnter = useCallback((e, index) => {
        e.preventDefault();
        setDragOver(index);
    }, []);

    const handleDragEnd = useCallback(async () => {
        const fromIndex = dragIndexRef.current;
        const toIndex   = dragOver;
        dragIndexRef.current = null;
        setDragOver(null);

        if (fromIndex === null || toIndex === null || fromIndex === toIndex) return;
        // Le glisser-déposer est coupé pendant une recherche : une liste filtrée
        // renvoyait les lignes masquées en fin de devis, hors de leur section.
        if (search) return;

        // Une section emporte ses lignes ; ordre renuméroté de 1 à N.
        const sorted    = [...lines].sort((a, b) => a.ordre - b.ordre);
        const reordered = moveLine(lines, sorted[fromIndex]?.id, sorted[toIndex]?.id);

        setLines(reordered);
        refreshNextOrdre(reordered);

        // Persist
        try {
            await apiFetch(endpoints.reorder, {
                method: 'POST',
                body: JSON.stringify({ order: reordered.map((l) => ({ id: l.id, ordre: l.ordre })) }),
            });
        } catch {
            showFlash('danger', (L.error_reorder ?? 'Erreur lors de la sauvegarde de l\'ordre'));
        }
    }, [lines, dragOver, search, endpoints]);

    // ---------- CRUD ----------

    const handleOpenCreate = () => { setEditingLine(null); setDrawerOpen(true); };
    const handleEdit        = (line) => { setEditingLine(line); setDrawerOpen(true); };

    const handleSaved = (savedLine, isEdit) => {
        setLines((prev) => {
            const updated = isEdit
                ? prev.map((l) => (l.id === savedLine.id ? savedLine : l))
                : [...prev, savedLine];
            refreshNextOrdre(updated);
            return updated;
        });
        showFlash('success', isEdit ? (L.line_updated ?? 'Ligne mise à jour') : (L.line_added ?? 'Ligne ajoutée'));
    };

    const handleDelete = async (id) => {
        if (!confirm((L.confirm_delete ?? 'Supprimer cette ligne ?'))) return;
        const res = await apiFetch(endpoints.destroy.replace('__ID__', id), { method: 'DELETE' });
        if (res.ok) {
            setLines((prev) => { const u = prev.filter((l) => l.id !== id); refreshNextOrdre(u); return u; });
            setSelected((s) => { s.delete(id); return new Set(s); });
            showFlash('success', (L.line_deleted ?? 'Ligne supprimée'));
        } else {
            showFlash('danger', (L.error_delete ?? 'Erreur lors de la suppression'));
        }
    };

    const handleDuplicate = async (id) => {
        const res  = await apiFetch(endpoints.duplicate.replace('__ID__', id), { method: 'POST' });
        const data = await res.json();
        if (res.ok) {
            // Le serveur insère la copie sous l'original et décale la suite.
            setLines((prev) => {
                const shifted = prev.map((l) => (l.ordre >= data.line.ordre ? { ...l, ordre: l.ordre + 1 } : l));
                const at      = shifted.findIndex((l) => l.id === id);
                const u       = at === -1 ? [...shifted, data.line] : [...shifted.slice(0, at + 1), data.line, ...shifted.slice(at + 1)];
                refreshNextOrdre(u);
                return u;
            });
            showFlash('success', (L.line_duplicated ?? 'Ligne dupliquée'));
        } else {
            showFlash('danger', (L.error_duplicate ?? 'Erreur lors de la duplication'));
        }
    };

    const handleBreakDown = async (id) => {
        if (!confirm((L.confirm_breakdown ?? 'Appliquer le découpage technique du produit sur cette ligne ?'))) return;
        const res  = await apiFetch(endpoints.breakdown.replace('__ID__', id), { method: 'POST' });
        const data = await res.json();
        if (res.ok) {
            setLines((prev) => prev.map((l) => l.id === id ? data.line : l));
            showFlash('success', (L.breakdown_applied ?? 'Découpage technique appliqué'));
        } else {
            showFlash('danger', (L.error_breakdown ?? 'Erreur lors du découpage technique'));
        }
    };

    // ---------- Lignes de présentation ----------

    const replaceLine = (updated) => setLines((prev) => prev.map((l) => (l.id === updated.id ? updated : l)));

    const handleInsert = async (lineType, ordre) => {
        setAddMenuOpen(false);
        const at = ordre ?? (lines.reduce((m, l) => Math.max(m, l.ordre), 0) + 1);
        const defaults = { [LINE_TYPES.SECTION]: (L.new_section ?? 'Nouvelle section'), [LINE_TYPES.TEXT]: (L.text ?? 'Texte'), [LINE_TYPES.SUBTOTAL]: '' };
        const res  = await apiFetch(endpoints.store, {
            method: 'POST',
            body: JSON.stringify({ line_type: lineType, ordre: at, label: defaults[lineType] }),
        });
        const data = await res.json();
        if (!res.ok) {
            showFlash('danger', data.message ?? data.error ?? (L.error_add ?? 'Erreur lors de l\'ajout'));
            return;
        }
        // Le serveur insère à la position demandée et décale la suite.
        setLines((prev) => {
            const u = [...prev.map((l) => (l.ordre >= data.line.ordre ? { ...l, ordre: l.ordre + 1 } : l)), data.line];
            refreshNextOrdre(u);
            return u;
        });
        if (lineType !== LINE_TYPES.SUBTOTAL) setAutoEditId(data.line.id);
    };

    const handleSaveLabel = async (line, label) => {
        const res  = await apiFetch(endpoints.update.replace('__ID__', line.id), {
            method: 'PUT',
            body: JSON.stringify({ ordre: line.ordre, label }),
        });
        const data = await res.json();
        if (!res.ok) {
            showFlash('danger', data.message ?? (L.invalid_label ?? 'Libellé invalide'));
            return false;
        }
        replaceLine(data.line);
        setAutoEditId(null);
        return true;
    };

    const handlePresentation = async (line, patch) => {
        if (!endpoints.presentation) return;
        const res  = await apiFetch(endpoints.presentation.replace('__ID__', line.id), {
            method: 'PATCH',
            body: JSON.stringify(patch),
        });
        const data = await res.json();
        if (res.ok) {
            replaceLine(data.line);
        } else {
            showFlash('danger', data.message ?? (L.error_update ?? 'Erreur lors de la mise à jour'));
        }
    };

    const handleToggleHidden = (line) => handlePresentation(line, { hide_on_pdf: !line.hide_on_pdf });

    // ---------- Conversion en commande ----------

    const hasPresentation = lines.some((l) => !isArticle(l));

    // `overrides` cumule les passe-droits déjà accordés (opérations obligatoires,
    // encours) : chaque refus en ajoute un et la requête repart avec tous.
    const handleStoreOrder = async (presentation = 'keep', overrides = null) => {
        const ids = [...selected];
        if (ids.length === 0) return;
        if (!overrides && !hasPresentation && !confirm(fmt(L.confirm_create_order ?? 'Créer une commande à partir des :count ligne(s) sélectionnée(s) ?', { count: ids.length }))) return;
        if (converting) return;
        setConvertOpen(false);
        // Une grosse conversion prend plusieurs secondes : la page est couverte jusqu'à la
        // redirection, ce qui empêche aussi un second clic de créer une deuxième commande.
        setConverting(true);
        try {
            const res  = await apiFetch(endpoints.storeOrder, { method: 'POST', body: JSON.stringify({ line_ids: ids, presentation, ...overrides }) });
            const data = await res.json();
            if (res.ok && data.redirect) {
                window.location.href = data.redirect;
                return;
            }
            setConverting(false);
            if (data.required_operations) {
                // Opérations exigées par la catégorie absentes de la gamme : passe-droit motivé.
                const override = await askRequiredOperationsOverride(data.required_operations);
                if (override) return handleStoreOrder(presentation, { ...overrides, ...override });
            } else if (data.credit_limit) {
                // Plafond d'encours dépassé : passe-droit motivé, puis nouvel envoi.
                const override = await askCreditOverride(data.credit_limit);
                if (override) return handleStoreOrder(presentation, { ...overrides, ...override });
            } else {
                showFlash('danger', data.error ?? (L.error_create_order ?? 'Erreur lors de la création de la commande'));
            }
        } catch {
            setConverting(false);
            showFlash('danger', (L.error_create_order ?? 'Erreur lors de la création de la commande'));
        }
    };

    const handleCreateProducts = async () => {
        const ids = [...selected];
        if (ids.length === 0) return;
        if (!confirm(fmt(L.confirm_create_products ?? 'Créer des produits à partir des :count ligne(s) sélectionnée(s) ?', { count: ids.length }))) return;
        try {
            const res  = await apiFetch(endpoints.createProducts, {
                method: 'POST',
                body: JSON.stringify({ line_ids: ids }),
            });
            const data = await res.json();
            if (res.ok) {
                const created = data.created ?? [];
                const skipped = data.skipped ?? [];
                setLines((prev) => prev.map((l) => {
                    const match = created.find((c) => c.line_id === l.id);
                    return match ? { ...l, product_id: match.product_id, product_url: match.product_url } : l;
                }));
                let msg = fmt(L.products_created ?? ':count produit(s) créé(s)', { count: created.length });
                if (skipped.length > 0) {
                    msg += fmt(L.products_skipped ?? ' — :count ignorée(s) (code déjà existant) : :codes', { count: skipped.length, codes: skipped.map((s) => s.code).join(', ') });
                }
                showFlash(created.length > 0 ? 'success' : 'warning', msg);
            } else {
                showFlash('danger', data.error ?? (L.error_create_products ?? 'Erreur lors de la création des produits'));
            }
        } catch {
            showFlash('danger', (L.network_error ?? 'Erreur réseau'));
        }
    };

    const handleCreateProduct = async (id) => {
        if (!endpoints.createProduct) {
            showFlash('danger', (L.missing_endpoint ?? 'Endpoint manquant — rechargez la page.'));
            return;
        }
        const res  = await apiFetch(endpoints.createProduct.replace('__ID__', id), { method: 'POST' });
        const data = await res.json();
        if (res.ok) {
            setLines((prev) => prev.map((l) => l.id === id
                ? { ...l, product_id: data.product_id, product_code: data.product_code, product_url: data.product_url }
                : l
            ));
            showFlash('success', (L.product_created_linked ?? 'Produit créé et lié à la ligne'));
        } else {
            showFlash('danger', data.error ?? (L.error_create_product ?? 'Erreur lors de la création du produit'));
        }
    };

    const handleLinesImported = (newLines) => {
        setImportOpen(false);
        setLines((prev) => {
            const updated = [...prev, ...newLines];
            refreshNextOrdre(updated);
            return updated;
        });
        showFlash('success', nLines(newLines.length, 'lines_imported_one', 'lines_imported_many'));
    };

    const handleDictatedLines = (newLines) => {
        setDictationOpen(false);
        setLines((prev) => {
            const updated = [...prev, ...newLines];
            refreshNextOrdre(updated);
            return updated;
        });
        showFlash('success', (dictationTrans.created ?? ':count').replace(':count', newLines.length));
    };

    // Lignes créées par un configurateur externe : relues pour avoir leur détail et leurs fichiers.
    const handleConfigured = async (data) => {
        try {
            const res  = await fetch(endpoints.lines, { headers: { Accept: 'application/json' } });
            const body = await res.json();
            if (res.ok) {
                setLines(body.lines ?? []);
                refreshNextOrdre(body.lines ?? []);
            }
        } catch {
            // lignes visibles au prochain chargement
        }
        showFlash(data.warnings?.length ? 'warning' : 'success', [data.message, ...(data.warnings ?? [])].filter(Boolean).join(' '));
    };

    const handleDpgfLines = (newLines) => {
        setDpgfOpen(false);
        setLines((prev) => {
            const updated = [...prev, ...newLines];
            refreshNextOrdre(updated);
            return updated;
        });
        showFlash('success', (dpgfTrans.created ?? ':count').replace(':count', newLines.length));
    };

    const handleCadImported = (newLines) => {
        setLines((prev) => {
            const updated = [...prev, ...newLines];
            refreshNextOrdre(updated);
            return updated;
        });
        showFlash('success', nLines(newLines.length, 'lines_imported_cad_one', 'lines_imported_cad_many'));
    };

    const handlePriceIncrease = async () => {
        const amt = parseFloat(priceIncAmt);
        if (!amt || amt <= 0) return;
        const res  = await apiFetch(endpoints.priceIncrease, { method: 'POST', body: JSON.stringify({ amount: amt }) });
        if (res.ok) {
            const linesRes  = await fetch(endpoints.lines, { headers: { Accept: 'application/json' } });
            const linesData = await linesRes.json();
            setLines(linesData.lines ?? []);
            setPriceIncAmt('');
            showFlash('success', fmt(L.price_increased ?? 'Prix augmenté', {  }));
        } else {
            showFlash('danger', (L.error_price_update ?? 'Erreur lors de la mise à jour des prix'));
        }
    };

    const discountAllValid = discountAll !== '' && parseFloat(discountAll) >= 0 && parseFloat(discountAll) <= 100;

    const handleDiscountAll = async () => {
        if (!discountAllValid) return;
        const res = await apiFetch(endpoints.discountAll, { method: 'POST', body: JSON.stringify({ discount: parseFloat(discountAll) }) });
        if (res.ok) {
            const data      = await res.json();
            const linesRes  = await fetch(endpoints.lines, { headers: { Accept: 'application/json' } });
            const linesData = await linesRes.json();
            setLines(linesData.lines ?? []);
            setDiscountAll('');
            showFlash('success', fmt(L.discount_applied ?? 'Remise appliquée à :count ligne(s)', { count: data.updated ?? 0 }));
        } else {
            showFlash('danger', (L.error_price_update ?? 'Erreur lors de la mise à jour des prix'));
        }
    };

    const handleToggleSelect = (id) => {
        setSelected((s) => { const ns = new Set(s); ns.has(id) ? ns.delete(id) : ns.add(id); return ns; });
    };

    const handleToggleMargin = () => {
        setShowMargin((v) => { writeMarginColumnVisible(!v); return !v; });
    };

    // La gamme se modifie dans la fenêtre des tâches : le coût, donc la marge, a pu changer.
    const handleCloseTaskModal = async () => {
        setTaskModalLine(null);
        try {
            const res  = await fetch(endpoints.lines, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (res.ok) setLines(data.lines ?? []);
        } catch {
            // marge rafraîchie au prochain chargement
        }
    };
    const extraColumns = showMargin ? 1 : 0;

    const filteredLines = lines
        .filter((l) => {
            const q = search.toLowerCase();
            return !q || (l.label ?? '').toLowerCase().includes(q)
                       || (l.code  ?? '').toLowerCase().includes(q)
                       || (l.ind   ?? '').toLowerCase().includes(q)
                       || (l.product_code ?? '').toLowerCase().includes(q)
                       || (l.equipment_tag ?? []).some((tag) => tag.toLowerCase().includes(q));
        })
        .sort((a, b) => a.ordre - b.ordre);

    // Seuls les articles se sélectionnent (commande, création de produits).
    const selectableLines = filteredLines.filter(isArticle);
    const articleCount    = filteredLines.length - filteredLines.filter((l) => !isArticle(l)).length;
    const sectionLabelOf  = (line) => lines.find((l) => l.id === layout.byId[line.id]?.sectionId)?.label;
    const canDrag         = quoteStatu === 1 && !search;

    const allSelected = selectableLines.length > 0 && selectableLines.every((l) => selected.has(l.id));
    const handleToggleAll = () => {
        const ids = selectableLines.map((l) => l.id);
        if (allSelected) {
            setSelected((s) => { const ns = new Set(s); ids.forEach((id) => ns.delete(id)); return ns; });
        } else {
            setSelected((s) => { const ns = new Set(s); ids.forEach((id) => ns.add(id)); return ns; });
        }
    };

    return (
        <div>
            {/* Flash */}
            {flash && (
                <div className={`alert alert-${flash.type} alert-dismissible py-2 mb-2`}>
                    {flash.msg}
                    <button type="button" onClick={() => setFlash(null)} aria-label="Close" className="btn-close float-end"></button>
                </div>
            )}

            <RequiredOperationsBanner endpoint={endpoints.requiredOperations} refreshKey={operationsKey} />

            {/* Toolbar */}
            <div className="d-flex flex-wrap align-items-center mb-3" style={{ gap: '0.5rem' }}>
                {endpoints.createProducts && quoteStatu === 1 && selected.size > 0 && (
                    <button className="btn btn-success btn-sm" onClick={handleCreateProducts}>
                        <i className="fas fa-barcode me-1" />
                        {L.create_products_open ?? 'Créer produits ('}{selected.size})
                    </button>
                )}
                {endpoints.storeOrder && (quoteStatu === 1 || quoteStatu === 2) && selected.size > 0 && (
                    <button className="btn btn-primary btn-sm" disabled={converting}
                        onClick={() => (hasPresentation ? setConvertOpen(true) : handleStoreOrder())}>
                        <i className="fas fa-folder me-1" />
                        {L.create_order_open ?? 'Créer une commande ('}{selected.size})
                    </button>
                )}
                <div className="input-group input-group-sm" style={{ maxWidth: 260 }}>
                    <span className="input-group-text"><i className="fas fa-search" /></span>
                    <input type="text" className="form-control" placeholder={L.search ?? 'Rechercher…'}
                        value={search} onChange={(e) => setSearch(e.target.value)} />
                    {search && (
                        <button className="btn btn-outline-secondary" onClick={() => setSearch('')}><i className="fas fa-times" /></button>
                    )}
                </div>
                {quoteStatu === 1 && (
                    <div className="input-group input-group-sm" style={{ maxWidth: 280 }}>
                        <input type="number" className="form-control" placeholder={L.price_increase ?? 'Augmentation de prix…'}
                            min="0" step="0.01" value={priceIncAmt}
                            onChange={(e) => setPriceIncAmt(e.target.value)} />
                        <button className="btn btn-primary"
                                onClick={handlePriceIncrease}
                                disabled={!priceIncAmt || parseFloat(priceIncAmt) <= 0}>
                                <i className="fas fa-plus-circle me-1" />{L.apply ?? 'Appliquer'}
                            </button>
                    </div>
                )}
                {quoteStatu === 1 && endpoints.discountAll && (
                    <div className="input-group input-group-sm" style={{ maxWidth: 280 }} title={L.discount_all_help ?? ''}>
                        <input type="number" className="form-control" placeholder={L.discount_all ?? 'Remise sur toutes les lignes…'}
                            min="0" max="100" step="0.01" value={discountAll}
                            onChange={(e) => setDiscountAll(e.target.value)} />
                        <span className="input-group-text">%</span>
                        <button className="btn btn-primary" onClick={handleDiscountAll} disabled={!discountAllValid}>
                            <i className="fas fa-percent me-1" />{L.apply ?? 'Appliquer'}
                        </button>
                    </div>
                )}
                {quoteStatu === 1 && endpoints.importFrom && (
                    <button className="btn btn-outline-secondary btn-sm" onClick={() => setImportOpen(true)}>
                        <i className="fas fa-file-import me-1" />{L.import_from_quote ?? 'Importer d\'un autre devis'}
                    </button>
                )}
                {quoteStatu === 1 && endpoints.dictationPropose && (
                    <button className="btn btn-outline-secondary btn-sm" onClick={() => setDictationOpen(true)}>
                        <i className="fas fa-microphone me-1" />{dictationTrans.button ?? 'Dicter'}
                    </button>
                )}
                {quoteStatu === 1 && (
                    <ConfiguratorButton
                        endpoints={endpoints}
                        configurators={configuratorTrans.list ?? []}
                        trans={configuratorTrans.ui ?? {}}
                        onApplied={handleConfigured}
                    />
                )}
                {quoteStatu === 1 && endpoints.dpgfPreview && (
                    <button className="btn btn-outline-secondary btn-sm" onClick={() => setDpgfOpen(true)}>
                        <i className="fas fa-file-excel me-1" />{dpgfTrans.button ?? 'Importer un DPGF'}
                    </button>
                )}
                {quoteStatu === 1 && (
                    <>
                    <div className="btn-group btn-group-sm position-relative">
                        <button type="button" className="btn btn-outline-secondary dropdown-toggle"
                            onClick={() => setAddMenuOpen((v) => !v)}>
                            <i className="fas fa-heading me-1" />{L.layout ?? 'Mise en page'}
                        </button>
                        {addMenuOpen && (
                            <div className="dropdown-menu show" style={{ zIndex: 1060 }}>
                                <button className="dropdown-item" onClick={() => handleInsert(LINE_TYPES.SECTION)}>
                                    <i className="fas fa-heading fa-fw me-2 text-secondary" />{L.add_section ?? 'Ajouter une section'}
                                </button>
                                <button className="dropdown-item" onClick={() => handleInsert(LINE_TYPES.SUBTOTAL)}>
                                    <i className="fas fa-equals fa-fw me-2 text-secondary" />{L.add_subtotal ?? 'Ajouter un sous-total'}
                                </button>
                                <button className="dropdown-item" onClick={() => handleInsert(LINE_TYPES.TEXT)}>
                                    <i className="fas fa-paragraph fa-fw me-2 text-secondary" />{L.add_text ?? 'Ajouter un texte'}
                                </button>
                            </div>
                        )}
                    </div>
                    <GuideHelp guide="devis-avance" section="presenter-le-devis-sections-sous-totaux-textes-forfaits" />
                    </>
                )}
                <button type="button"
                    className={`btn btn-sm ms-auto ${showMargin ? 'btn-secondary' : 'btn-outline-secondary'}`}
                    onClick={handleToggleMargin} aria-pressed={showMargin}
                    title={`${marginTrans.column_toggle ?? 'Afficher la colonne marge'} — ${marginTrans.internal ?? 'Information interne : jamais imprimée sur les documents client.'}`}>
                    <i className="fas fa-percentage me-1" />{marginTrans.column ?? 'Marge'}
                </button>
                <span className="badge text-bg-secondary">
                    {nLines(articleCount)}
                </span>
            </div>

            {/* Hint drag */}
            {quoteStatu === 1 && filteredLines.length > 1 && !search && (
                <p className="text-muted small mb-2">
                    <i className="fas fa-grip-vertical me-1" />
                    {L.drag_help_sections ?? 'Glissez les lignes pour modifier l\'ordre. Une section emporte ses lignes.'}
                </p>
            )}
            {quoteStatu === 1 && filteredLines.length > 1 && search && (
                <p className="text-muted small mb-2">
                    <i className="fas fa-info-circle me-1" />
                    {L.drag_clear_search ?? 'Videz la recherche pour réordonner les lignes.'}
                </p>
            )}

            {/* Table */}
            <div className="table-responsive p-0">
                <table className="table table-hover table-sm mb-0">
                    <thead className="table-light">
                        <tr>
                            <th style={{ width: 48 }} title={L.drag_title ?? 'Glisser pour réordonner'}>
                                <i className="fas fa-grip-vertical text-muted" />
                            </th>
                            <th style={{ width: 32 }}>
                                <input type="checkbox" checked={allSelected} onChange={handleToggleAll}
                                    disabled={(quoteStatu !== 1 && quoteStatu !== 2) || filteredLines.length === 0} />
                            </th>
                            <th>{L.ext_ref_short ?? 'Réf. ext.'}</th>
                            <th style={{ width: 36 }} />
                            <th>{L.description ?? 'Description'}</th>
                            <th className="text-end">{L.qty ?? 'Qté'}</th>
                            <th>{L.unit ?? 'Unité'}</th>
                            <th className="text-end">{L.price ?? 'Prix'}</th>
                            <th className="text-end">{L.discount ?? 'Remise'}</th>
                            {showMargin && (
                                <th className="text-end" title={marginTrans.internal}>
                                    <i className="fas fa-lock me-1 text-body-secondary" />{marginTrans.column ?? 'Marge'}
                                </th>
                            )}
                            <th>{L.vat ?? 'TVA'}</th>
                            <th>{L.delivery ?? 'Livraison'}</th>
                            <th>{L.status ?? 'Statut'}</th>
                            <th style={{ width: 120 }}>{L.actions ?? 'Actions'}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {loading ? (
                            <tr>
                                <td colSpan={13 + extraColumns} className="text-center py-4">
                                    <i className="fas fa-spinner fa-spin me-2" />{L.loading ?? 'Chargement…'}
                                </td>
                            </tr>
                        ) : filteredLines.length === 0 ? (
                            <tr>
                                <td colSpan={13 + extraColumns} className="text-center py-4 text-muted">
                                    {search ? (L.no_match ?? 'Aucune ligne ne correspond.') : (L.no_line_quote ?? 'Aucune ligne dans ce devis.')}
                                    {!search && quoteStatu === 1 && (
                                        <button className="btn btn-link p-0 ms-2" onClick={handleOpenCreate}>
                                            {L.add_first_line ?? 'Ajouter la première ligne'}
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ) : filteredLines.map((line, index) => (isArticle(line) ? (
                            <LineRow
                                key={line.id}
                                line={line}
                                info={layout.byId[line.id]}
                                onToggleHidden={handleToggleHidden}
                                onInsert={handleInsert}
                                canDrag={canDrag}
                                quoteStatu={quoteStatu}
                                tagTrans={tagTrans}
                                dictationTrans={dictationTrans}
                                showMargin={showMargin}
                                marginThreshold={marginThreshold}
                                marginTrans={marginTrans}
                                currency={selectData.currency}
                                onEdit={handleEdit}
                                onDelete={handleDelete}
                                onDuplicate={handleDuplicate}
                                onBreakDown={handleBreakDown}
                                onCreateProduct={endpoints.createProduct ? handleCreateProduct : null}
                                onOpenTaskModal={setTaskModalLine}
                                onToggleSelect={handleToggleSelect}
                                selected={selected.has(line.id)}
                                onDragStart={(e) => handleDragStart(e, index)}
                                onDragEnter={(e) => handleDragEnter(e, index)}
                                onDragEnd={handleDragEnd}
                                isDragOver={dragOver === index}
                                isDragging={dragIndexRef.current === index}
                            />
                        ) : (
                            <PresentationRow
                                key={line.id}
                                line={line}
                                info={layout.byId[line.id]}
                                sectionLabel={sectionLabelOf(line)}
                                quoteStatu={quoteStatu}
                                units={selectData.units}
                                currency={selectData.currency}
                                autoEdit={autoEditId === line.id}
                                extraColumns={extraColumns}
                                onSaveLabel={handleSaveLabel}
                                onDelete={handleDelete}
                                onPresentation={handlePresentation}
                                canDrag={canDrag}
                                onDragStart={(e) => handleDragStart(e, index)}
                                onDragEnter={(e) => handleDragEnter(e, index)}
                                onDragEnd={handleDragEnd}
                                isDragOver={dragOver === index}
                                isDragging={dragIndexRef.current === index}
                            />
                        )))}
                    </tbody>
                </table>
            </div>

            {/* Lignes masquées hors forfait : la somme imprimée ne fera pas le total */}
            {layout.hiddenOutsidePackage.count > 0 && (
                <div className="alert alert-warning py-2 mt-2 mb-0 small">
                    <i className="fas fa-eye-slash me-1" />
                    {fmt(layout.hiddenOutsidePackage.count > 1 ? (L.hidden_outside_package_many ?? ':count lignes masquées hors forfait :') : (L.hidden_outside_package_one ?? ':count ligne masquée hors forfait :'), { count: layout.hiddenOutsidePackage.count })}{' '}
                    <strong>{layout.hiddenOutsidePackage.amount.toLocaleString('fr-FR', { style: 'currency', currency: selectData.currency || 'EUR' })} {L.excl_tax ?? 'HT'}</strong>{' '}
                    {layout.hiddenOutsidePackage.count > 1 ? (L.hidden_note_many ?? 'comptés dans le total mais absents du PDF.') : (L.hidden_note_one ?? 'compté dans le total mais absent du PDF.')}
                    {' '}{L.hidden_note_sum ?? 'La somme des lignes imprimées sera inférieure au total.'}
                </div>
            )}

            {convertOpen && (
                <ConvertOrderModal
                    count={selected.size}
                    onConfirm={handleStoreOrder}
                    onClose={() => setConvertOpen(false)}
                />
            )}

            {converting && (
                <div role="status" aria-live="polite"
                    className="position-fixed top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center"
                    style={{ background: 'rgba(0,0,0,0.45)', zIndex: 2000 }}>
                    <div className="bg-body rounded shadow px-4 py-3 text-center">
                        <div className="spinner-border text-primary mb-2" aria-hidden="true" />
                        <div className="fw-semibold">
                            {fmt(L.creating_order ?? 'Création de la commande (:count lignes)…', { count: selected.size })}
                        </div>
                        <div className="small text-muted">{L.creating_order_wait ?? 'Merci de patienter, cela peut prendre quelques instants.'}</div>
                    </div>
                </div>
            )}

            {/* CAD import dropzone */}
            <CadDropzone
                endpoint={endpoints.importCad}
                disabled={quoteStatu !== 1}
                onImported={handleCadImported}
            />

            {/* Drawer */}
            <LineDrawer
                open={drawerOpen}
                onClose={() => setDrawerOpen(false)}
                onOpenCreate={handleOpenCreate}
                editingLine={editingLine}
                selectData={selectData}
                endpoints={endpoints}
                onSaved={handleSaved}
                quoteStatu={quoteStatu}
                tagTrans={tagTrans}
                aiTrans={aiTrans}
            />

            {dictationOpen && (
                <QuoteDictationModal
                    endpoints={endpoints}
                    units={selectData.units ?? []}
                    trans={dictationTrans}
                    onCreated={handleDictatedLines}
                    onClose={() => setDictationOpen(false)}
                />
            )}

            {dpgfOpen && (
                <DpgfImportModal
                    endpoints={endpoints}
                    units={selectData.units ?? []}
                    trans={dpgfTrans}
                    onCreated={handleDpgfLines}
                    onClose={() => setDpgfOpen(false)}
                />
            )}

            {importOpen && (
                <ImportLinesModal
                    endpoints={endpoints}
                    onImported={handleLinesImported}
                    onClose={() => setImportOpen(false)}
                />
            )}

            {/* Task modal */}
            {taskModalLine && (
                <TaskModal
                    lineId={taskModalLine.id}
                    lineLabel={taskModalLine.label}
                    endpoints={endpoints}
                    quoteStatu={quoteStatu}
                    useCalculatedPrice={taskModalLine.use_calculated_price}
                    onLineUpdated={(updatedLine) => {
                        setLines((prev) => prev.map((l) => l.id === updatedLine.id ? updatedLine : l));
                        setTaskModalLine((prev) => prev ? { ...prev, use_calculated_price: updatedLine.use_calculated_price } : null);
                    }}
                    onClose={handleCloseTaskModal}
                />
            )}
        </div>
    );
}
