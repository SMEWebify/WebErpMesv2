import React, { useState, useEffect, useRef, useCallback } from 'react';
import { formatQty, formatDate } from '../utils';
import { formatDuration } from '../lib/duration.js';
import useProductSearch from '../hooks/useProductSearch';
import CadDropzone from './CadDropzone.jsx';
import FileThumbnail from './files/FileThumbnail.jsx';
import { LINE_TYPES, PACKAGE, isArticle, computeLayout } from '../lib/salesLineLayout';
import { apiRequest as apiFetch } from '../lib/http';
import { calculatedPriceToggle, isValidReason } from '../lib/calculatedPrice';
import { askCreditOverride } from '../lib/creditLimit';
import ConfiguratorButton from './configurators/ConfiguratorButton.jsx';
import QuoteDictationModal from './quotes/QuoteDictationModal.jsx';
import { askCancelReason, fillPlaceholders } from '../lib/cancelReason';
import { EquipmentTagsInput, EquipmentTagBadges, parseTags, formatTags } from '../lib/equipmentTags';
import { isReleased, releasedOnText, releasableIds } from '../lib/productionRelease.js';
import { dossierState, dossierValidatedText, dossierActionIds } from '../lib/manufacturingDossier.js';
import GuideHelp from './GuideHelp';
import { fmt } from '../lib/i18n.js';
import SubAssemblyBadge from './table/SubAssemblyBadge';
import LineTasksTable from './lines/LineTasksTable.jsx';

// Textes de l'écran (resources/lang/*/sales_lines.php), posés par OrderLinesPage
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};

/** Libellé d'un statut traduit (clé `{prefix}_{id}`), sinon celui de la constante. */
function statusCfg(config, prefix, id) {
    const cfg = config[id];
    return cfg ? { ...cfg, label: L[`${prefix}_${id}`] ?? cfg.label } : { badge: 'text-bg-secondary', label: '—' };
}

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

const TASKS_STATUS_CONFIG = {
    1: { badge: 'text-bg-secondary', label: 'Sans tâche' },
    2: { badge: 'text-bg-info',      label: 'Créé' },
    3: { badge: 'text-bg-warning',   label: 'En cours' },
    4: { badge: 'text-bg-success',   label: 'Terminé' },
};

const DELIVERY_STATUS_CONFIG = {
    1: { badge: 'text-bg-secondary', label: 'Non livré' },
    2: { badge: 'text-bg-warning',   label: 'Partiel' },
    3: { badge: 'text-bg-success',   label: 'Livré' },
    4: { badge: 'text-bg-primary',   label: 'Sans BL' },
};

const INVOICE_STATUS_CONFIG = {
    1: { badge: 'text-bg-secondary', label: 'Non facturé' },
    2: { badge: 'text-bg-warning',   label: 'Partiel' },
    3: { badge: 'text-bg-success',   label: 'Facturé' },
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
    delay_reason: '',
};

// Une date de ligne peut arriver avec une heure (« 2026-12-15 00:00:00 ») : on compare le jour.
const dayOf = (value) => String(value ?? '').slice(0, 10);

// ---------------------------------------------------------------------------
// DelayHistory — reports de date d'une ligne (delivery_date / internal_delay)
// ---------------------------------------------------------------------------

function DelayHistory({ lineId, endpoint, t }) {
    const [data, setData]   = useState(null);
    const [error, setError] = useState(false);

    useEffect(() => {
        if (!lineId || !endpoint) return;
        let cancelled = false;
        setData(null);
        setError(false);
        fetch(endpoint.replace('__ID__', lineId), { headers: { Accept: 'application/json' } })
            .then((r) => { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then((d) => { if (!cancelled) setData(d); })
            .catch(() => { if (!cancelled) setError(true); });
        return () => { cancelled = true; };
    }, [lineId, endpoint]);

    if (!endpoint) return null;

    return (
        <div className="mt-3 pt-2 border-top">
            <div className="d-flex align-items-center justify-content-between mb-2">
                <span className="small fw-bold">
                    <i className="fas fa-history me-1" />{t.history_title ?? 'Historique des reports'}
                    <GuideHelp guide="commande-revue-contrat" section="reporter-une-date-de-livraison" />
                </span>
                {data?.promised_delivery_date && (
                    <span className="small text-body-secondary">
                        {t.promised_label ?? 'Promise le'} {formatDate(data.promised_delivery_date)}
                    </span>
                )}
            </div>
            {error && <div className="small text-danger">{t.load_error ?? "Impossible de charger l'historique."}</div>}
            {!error && data === null && <div className="small text-body-secondary"><i className="fas fa-spinner fa-spin me-1" />{t.loading ?? 'Chargement…'}</div>}
            {data && data.history.length === 0 && <div className="small text-body-secondary">{t.no_history ?? 'Aucun report.'}</div>}
            {data && data.history.length > 0 && (
                <ul className="list-unstyled small mb-0">
                    {data.history.map((h) => (
                        <li key={h.id} className="border rounded px-2 py-1 mb-1 bg-body-tertiary">
                            <div className="d-flex flex-wrap column-gap-2">
                                <span className="fw-semibold">{t.fields?.[h.field] ?? h.field}</span>
                                <span>
                                    {h.old_value ? formatDate(h.old_value) : '—'}
                                    <i className="fas fa-arrow-right mx-1 text-body-secondary" />
                                    {h.new_value ? formatDate(h.new_value) : '—'}
                                </span>
                            </div>
                            {h.reason && <div className="text-break">{h.reason}</div>}
                            <div className="text-body-secondary">
                                {formatDate(dayOf(h.created_at))}
                                {h.user_name ? ` ${t.by ?? 'par'} ${h.user_name}` : ''}
                                {' · '}{t.origins?.[h.origin] ?? h.origin}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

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

function TaskModal({ lineId, lineLabel, endpoints, isReadOnly, useCalculatedPrice, calculatedPriceState, trans = {}, onLineUpdated, onClose }) {
    const [tasks, setTasks]         = useState(null);
    const [partTotals, setPartTotals] = useState(null);
    const [taskUrl, setTaskUrl]     = useState('#');
    const [calcPrice, setCalcPrice] = useState(useCalculatedPrice);
    const [toggling, setToggling]   = useState(false);
    const [priceState, setPriceState] = useState(calculatedPriceState ?? null);
    const [askReason, setAskReason] = useState(false);
    const [reason, setReason]       = useState('');
    const [toggleError, setToggleError] = useState(null);
    const toggle = calculatedPriceToggle(priceState, calcPrice);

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

    const handleToggle = async (withReason = null) => {
        // Commande sortie de préparation : motif demandé avant d'activer.
        if (!toggle.enabled && toggle.needsReason && withReason === null) {
            setAskReason(true);
            return;
        }
        setToggling(true);
        setToggleError(null);
        const res = await apiFetch(endpoints.calculatedPrice.replace('__ID__', lineId), {
            method: 'PATCH',
            body: JSON.stringify({ enable: !toggle.enabled, reason: withReason }),
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok) {
            setCalcPrice(Boolean(data.line?.use_calculated_price));
            setPriceState(data.line?.calculated_price ?? null);
            setAskReason(false);
            setReason('');
            onLineUpdated(data.line);
        } else {
            setToggleError(data.message ?? (L.error ?? 'Erreur'));
            if (data.reason_required) setAskReason(true);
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
                            <div className="fw-semibold">
                                {L.tasks_title ?? 'Tâches de la ligne'}
                                <GuideHelp guide="commande-revue-contrat" section="prix-calcule-tant-que-la-commande-est-en-preparation" />
                            </div>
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
                    {!isReadOnly && (
                        <div className="d-flex align-items-center flex-wrap" style={{ gap: '0.5rem' }}>
                            {toggle.explanation && (
                                <small className="text-body-secondary" style={{ maxWidth: 380 }}>
                                    <i className="fas fa-lock me-1" />{toggle.explanation}
                                </small>
                            )}
                            <button
                                type="button"
                                className={`btn btn-sm ${toggle.enabled ? 'btn-warning' : 'btn-success'}`}
                                onClick={() => handleToggle()}
                                disabled={toggling || toggle.disabled}
                                title={toggle.enabled ? (trans.disable_title ?? '') : (toggle.explanation ?? '')}
                            >
                                {toggling
                                    ? <i className="fas fa-spinner fa-spin me-1" />
                                    : <i className={`fas ${toggle.enabled ? 'fa-toggle-on' : 'fa-toggle-off'} me-1`} />}
                                {toggle.enabled
                                    ? (trans.disable ?? 'Désactiver prix calculé')
                                    : (trans.enable ?? 'Activer prix calculé')}
                            </button>
                        </div>
                    )}
                </div>
                {!isReadOnly && (askReason || toggleError) && (
                    <div className="border-top px-3 py-2">
                        {toggleError && <div className="alert alert-danger py-1 px-2 mb-2 small">{toggleError}</div>}
                        {askReason && (
                            <>
                                <label className="form-label small mb-1" htmlFor="calc-price-reason">
                                    {trans.reason_title ?? 'Motif de la réactivation du prix calculé ?'}
                                </label>
                                <div className="d-flex" style={{ gap: '0.5rem' }}>
                                    <input
                                        id="calc-price-reason"
                                        type="text"
                                        className="form-control form-control-sm"
                                        value={reason}
                                        maxLength={500}
                                        placeholder={trans.reason_placeholder ?? ''}
                                        onChange={(e) => setReason(e.target.value)}
                                    />
                                    <button type="button" className="btn btn-sm btn-success"
                                        disabled={toggling || !isValidReason(reason)}
                                        onClick={() => handleToggle(reason.trim())}>
                                        {trans.confirm ?? 'Activer'}
                                    </button>
                                    <button type="button" className="btn btn-sm btn-outline-secondary"
                                        onClick={() => { setAskReason(false); setReason(''); setToggleError(null); }}>
                                        {trans.cancel ?? 'Annuler'}
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                )}
            </div>
        </>
    );
}

// ---------------------------------------------------------------------------
// LineDrawer
// ---------------------------------------------------------------------------

function LineDrawer({ open, onClose, onOpenCreate, editingLine, selectData, endpoints, onSaved, isReadOnly, t = {}, tagTrans = {} }) {
    const [form, setForm]                   = useState(EMPTY_FORM);
    const [priceList, setPriceList]         = useState([]);
    const [saving, setSaving]               = useState(false);
    const [errors, setErrors]               = useState({});
    const [productSearch, setProductSearch] = useState('');
    const [showProductList, setShowProductList] = useState(false);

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
                delay_reason:       '',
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
                ordre:              selectData._nextOrdre         ?? 1,
                methods_units_id:   defaultUnit?.id              ?? '',
                accounting_vats_id: defaultVat?.id               ?? '',
                discount:           selectData.customer_discount ?? 0,
                delivery_date:      selectData.default_delivery  ?? '',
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
    const dateChanged = !!editingLine && dayOf(form.delivery_date) !== dayOf(editingLine.delivery_date);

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

    const handleSubmit = async (e, creditOverride = null) => {
        e?.preventDefault();
        if (isReadOnly) return;
        setSaving(true);
        setErrors({});
        const isEdit = !!editingLine;
        const url    = isEdit
            ? endpoints.update.replace('__ID__', editingLine.id)
            : endpoints.store;
        // Le motif ne part que si la date a réellement changé.
        const payload = {
            ...form,
            equipment_tag: parseTags(form.equipment_tag),
            delay_reason:  isEdit && dateChanged ? form.delay_reason : '',
            ...creditOverride,
        };
        try {
            const res  = await apiFetch(url, { method: isEdit ? 'PUT' : 'POST', body: JSON.stringify(payload) });
            const data = await res.json();
            if (!res.ok && data.credit_limit) {
                // Plafond d'encours dépassé : passe-droit motivé, puis nouvel envoi.
                setSaving(false);
                const override = await askCreditOverride(data.credit_limit);
                if (override) return handleSubmit(null, override);
                return;
            }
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

    const canAdd = !isReadOnly;

    return (
        <>
            {/* Backdrop */}
            <div onClick={onClose} style={{
                position: 'fixed', inset: 0, background: 'rgba(0,0,0,0.35)',
                zIndex: 1040, opacity: open ? 1 : 0,
                pointerEvents: open ? 'auto' : 'none',
                transition: 'opacity 0.2s',
            }} />

            {/* Tab handle */}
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

            {/* Panel */}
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
                        <GuideHelp guide="commande-revue-contrat" section="saisir-les-lignes-et-leurs-reperes-dequipement" />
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

                        {/* Motif du report : facultatif, seulement quand la date change */}
                        {dateChanged && !isReadOnly && (
                            <div className="mb-3">
                                <label className="mb-1 small fw-bold" htmlFor="line-delay-reason">{t.reason_label ?? 'Motif du report'}</label>
                                <input id="line-delay-reason" type="text" className="form-control form-control-sm"
                                    maxLength={255} value={form.delay_reason}
                                    placeholder={t.reason_placeholder ?? 'Facultatif'}
                                    onChange={(e) => set('delay_reason', e.target.value)} />
                            </div>
                        )}

                        <PriceGrid priceList={priceList} currentQty={form.qty}
                            onApplyPrice={(price) => set('selling_price', price)} />
                    </form>

                    {open && editingLine && isArticle(editingLine) && (
                        <DelayHistory lineId={editingLine.id} endpoint={endpoints.delayHistory} t={t} />
                    )}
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
// LinesPopover — liste cliquable des BL / factures associés
// ---------------------------------------------------------------------------

function LinesPopover({ items, badgeClass, badgeLabel }) {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);

    useEffect(() => {
        if (!open) return;
        const close = (e) => { if (ref.current && !ref.current.contains(e.target)) setOpen(false); };
        document.addEventListener('mousedown', close);
        return () => document.removeEventListener('mousedown', close);
    }, [open]);

    if (!items || items.length === 0) {
        return <span className={`badge ${badgeClass}`}>{badgeLabel}</span>;
    }

    return (
        <span ref={ref} style={{ position: 'relative' }}>
            <span className={`badge ${badgeClass}`} style={{ cursor: 'pointer' }} onClick={() => setOpen((o) => !o)}>
                {badgeLabel} <i className="fas fa-external-link-alt ms-1" style={{ fontSize: 9 }} />
            </span>
            {open && (
                <div style={{
                    position: 'absolute', zIndex: 1050, top: '100%', left: 0, minWidth: 200,
                    background: 'var(--bs-body-bg)', border: '1px solid var(--bs-border-color)', borderRadius: 4,
                    boxShadow: '0 4px 12px rgba(0,0,0,.15)', padding: '0.5rem',
                }}>
                    <ul className="list-unstyled mb-0">
                        {items.map((item) => (
                            <li key={item.id} className="mb-1">
                                <a href={item.url} className="text-primary fw-bold" target="_blank" rel="noreferrer">
                                    {item.code}
                                </a>
                                {' — '}<small className="text-muted">{formatQty(item.qty)}</small>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </span>
    );
}

// ---------------------------------------------------------------------------
// LineRow
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// Section, sous-total ou texte repris du devis — lecture seule : la mise en
// page se prépare sur le devis, la commande la reproduit.
// ---------------------------------------------------------------------------

function OrderPresentationRow({ line, info, sectionLabel, currency }) {
    const money = (v) => Number(v ?? 0).toLocaleString('fr-FR', { style: 'currency', currency: currency || 'EUR' });
    const type  = line.line_type;

    return (
        <tr className={`line-${type}`} style={{ background: type === LINE_TYPES.SECTION ? '#e9ecef' : type === LINE_TYPES.SUBTOTAL ? '#f8f9fa' : undefined }}>
            <td><span className="text-muted small">{line.ordre}</span></td>
            <td colSpan={13}>
                {type === LINE_TYPES.SECTION && (
                    <div className="d-flex align-items-center" style={{ gap: '0.5rem' }}>
                        <strong className="text-uppercase flex-grow-1">{line.label}</strong>
                        {Number(line.pdf_package) !== PACKAGE.NONE && <span className="badge text-bg-light border">{L.package_badge ?? 'forfait'}</span>}
                        <span className="fw-bold text-nowrap">{money(info?.amount)}</span>
                    </div>
                )}
                {type === LINE_TYPES.SUBTOTAL && (
                    <div className="d-flex">
                        <span className="flex-grow-1 text-end fw-bold me-2">
                            {line.label || (sectionLabel ? fmt(L.subtotal_of ?? 'Sous-total :section', { section: sectionLabel }) : (L.subtotal ?? 'Sous-total'))}
                        </span>
                        <span className="fw-bold text-nowrap">{money(info?.amount)}</span>
                    </div>
                )}
                {type === LINE_TYPES.TEXT && (
                    <span className="fst-italic" style={{ whiteSpace: 'pre-wrap' }}>{line.label}</span>
                )}
            </td>
            <td />
        </tr>
    );
}

function LineRow({
    line, isReadOnly, onEdit, onDelete, onDuplicate, onBreakDown, onOpenTaskModal, onToggleSelect, selected,
    onDragStart, onDragEnter, onDragEnd, isDragOver, isDragging, t = {}, tagTrans = {}, dictationTrans = {}, releaseTrans = null,
    dossierTrans = null, onCancel = null, cancelTrans = {},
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
            const rect   = toggleRef.current.getBoundingClientRect();
            const menuH  = 180;
            const openUp = rect.bottom + menuH > window.innerHeight;
            setMenuStyle(openUp
                ? { position: 'fixed', bottom: window.innerHeight - rect.top, top: 'auto', left: 'auto', right: window.innerWidth - rect.right, width: 'auto', minWidth: 180, maxWidth: 220, zIndex: 1060 }
                : { position: 'fixed', top: rect.bottom, bottom: 'auto', left: 'auto', right: window.innerWidth - rect.right, width: 'auto', minWidth: 180, maxWidth: 220, zIndex: 1060 }
            );
        }
        setMenuOpen((v) => !v);
    };

    const tasksCfg    = statusCfg(TASKS_STATUS_CONFIG, 'tasks_status', line.tasks_status);
    const deliveryCfg = statusCfg(DELIVERY_STATUS_CONFIG, 'delivery_status', line.delivery_status);
    const invoiceCfg  = statusCfg(INVOICE_STATUS_CONFIG, 'invoice_status', line.invoice_status);

    const rowStyle = {
        opacity:    isDragging ? 0.4  : 1,
        borderTop:  isDragOver ? '3px solid #007bff' : undefined,
        transition: 'border-top 0.1s, opacity 0.15s',
        background: selected  ? '#eef4ff' : undefined,
    };

    return (
        <tr
            draggable={!isReadOnly}
            onDragStart={!isReadOnly ? onDragStart : undefined}
            onDragEnter={!isReadOnly ? onDragEnter : undefined}
            onDragEnd={!isReadOnly ? onDragEnd : undefined}
            onDragOver={!isReadOnly ? (e) => e.preventDefault() : undefined}
            style={rowStyle}
        >
            {/* Drag handle + thumbnail ou ordre */}
            <td style={{ width: 52, cursor: !isReadOnly ? 'grab' : 'default', userSelect: 'none', padding: '2px 4px', verticalAlign: 'middle' }}>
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
                <input type="checkbox" checked={selected} onChange={() => onToggleSelect(line.id)} />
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
            <td style={{ maxWidth: 180, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                {line.hide_on_pdf && (
                    <i className="fas fa-eye-slash text-muted me-1" title={L.hidden_on_pdf ?? 'Masquée sur le PDF : comptée dans le total, non imprimée'} />
                )}
                {line.cancellation?.cancelled && (
                    <span className="badge text-bg-secondary me-1"
                        title={fillPlaceholders(cancelTrans.badge_title, {
                            at: line.cancellation.at, qty: formatQty(line.cancellation.qty), reason: line.cancellation.reason,
                        })}>
                        <i className="fas fa-ban me-1" />{cancelTrans.badge ?? 'Annulée'}
                    </span>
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

            {/* VAT */}
            <td className="small">{line.vat_label ?? '—'}</td>

            {/* Delivery date */}
            <td className="small" style={{ whiteSpace: 'nowrap' }}>
                {formatDate(line.delivery_date)}
                {line.promised_delivery_date && dayOf(line.promised_delivery_date) !== dayOf(line.delivery_date) && (
                    <div className="text-body-secondary" title={t.postponed ?? 'Reportée'}>
                        <i className="fas fa-history me-1" />{t.promised_label ?? 'Promise le'} {formatDate(line.promised_delivery_date)}
                    </div>
                )}
            </td>

            {/* Tasks status */}
            <td>
                <span className={`badge ${tasksCfg.badge}`}>{tasksCfg.label}</span>
                {/* Bon pour fabrication : seulement quand il est exigé */}
                {releaseTrans && (isReleased(line.release)
                    ? <span className="badge text-bg-success ms-1" title={releasedOnText(releaseTrans.released_on, line.release)}>
                          <i className="fas fa-check me-1" />{releaseTrans.short}
                      </span>
                    : <span className="badge text-bg-warning ms-1">{releaseTrans.not_released}</span>)}
                {/* Dossier de fin de fabrication : seulement sur les lignes qui l'exigent ou l'ont validé */}
                {dossierTrans && dossierState(line.dossier) === 'validated' && (
                    <span className="badge text-bg-success ms-1" title={dossierValidatedText(dossierTrans.validated_on, line.dossier)}>
                        <i className="fas fa-folder-open me-1" />{dossierTrans.validated}
                    </span>
                )}
                {dossierTrans && dossierState(line.dossier) === 'pending' && (
                    <span className="badge text-bg-danger ms-1" title={dossierTrans.label}>
                        <i className="fas fa-folder me-1" />{dossierTrans.not_validated}
                    </span>
                )}
            </td>

            {/* Delivery status — cliquable si des BL existent */}
            <td>
                <LinesPopover
                    items={(line.delivery_lines ?? []).map((dl) => ({
                        id: dl.id, qty: dl.qty, code: dl.delivery_code, url: dl.delivery_url,
                    }))}
                    badgeClass={deliveryCfg.badge}
                    badgeLabel={`${deliveryCfg.label}${line.delivered_qty > 0 ? ` (${formatQty(line.delivered_qty)})` : ''}`}
                />
            </td>

            {/* Invoice status — cliquable si des factures existent */}
            <td>
                <LinesPopover
                    items={(line.invoice_lines ?? []).map((il) => ({
                        id: il.id, qty: il.qty, code: il.invoice_code, url: il.invoice_url,
                    }))}
                    badgeClass={invoiceCfg.badge}
                    badgeLabel={`${invoiceCfg.label}${line.invoiced_qty > 0 ? ` (${formatQty(line.invoiced_qty)})` : ''}`}
                />
            </td>

            {/* Actions */}
            <td>
                <div className="btn-group btn-group-xs" ref={menuRef}>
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
                            {!isReadOnly && (
                                <button className="dropdown-item"
                                    onClick={() => { onEdit(line); setMenuOpen(false); }}>
                                    <i className="fas fa-edit fa-fw me-2 text-warning" />{L.edit ?? 'Modifier'}
                                </button>
                            )}
                            {!isReadOnly && (
                                <button className="dropdown-item"
                                    onClick={() => { onDuplicate(line.id); setMenuOpen(false); }}>
                                    <i className="fas fa-copy fa-fw me-2 text-info" />{L.duplicate ?? 'Dupliquer'}
                                </button>
                            )}
                            {!isReadOnly && onCancel && line.cancellation?.can_cancel && (
                                <button className="dropdown-item text-danger"
                                    onClick={() => { onCancel(line); setMenuOpen(false); }}>
                                    <i className="fas fa-ban fa-fw me-2" />{cancelTrans.action ?? 'Annuler la ligne'}
                                </button>
                            )}
                            {!isReadOnly && (
                                <button className="dropdown-item text-danger"
                                    onClick={() => { onDelete(line.id); setMenuOpen(false); }}>
                                    <i className="fas fa-trash fa-fw me-2" />{L.delete ?? 'Supprimer'}
                                </button>
                            )}
                            <div className="dropdown-divider" />
                            <a className="dropdown-item" href={line.detail_url} target="_blank" rel="noreferrer">
                                <i className="fas fa-info-circle fa-fw me-2 text-teal" />{L.technical_details ?? 'Détails techniques'}
                            </a>
                            {!isReadOnly && line.product_id && (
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
// OrderLinesPage
// ---------------------------------------------------------------------------

export default function OrderLinesPage({ orderId, orderStatu: initialStatu, orderType: initialType, canManageStock, endpoints, trans = {} }) {
    L = trans.lines ?? {};
    const delaysTrans = trans.delays ?? {};
    const tagTrans    = trans.equipment_tags ?? {};
    const configuratorTrans = trans.configurators ?? {};
    const dictationTrans = trans.quote_dictation ?? {};
    const [dictationOpen, setDictationOpen] = useState(false);
    const releaseTrans = trans.release ?? null; // null = bon pour fabrication non exigé
    const dossierTrans = trans.dossier ?? null; // dossier de fin de fabrication
    const cancelTrans  = trans.cancel ?? {};     // annulation du reste non livré
    const [dossierMenuOpen, setDossierMenuOpen] = useState(false);
    const [lines, setLines]             = useState([]);
    const [orderStatu, setOrderStatu]   = useState(Number(initialStatu));
    const [orderType]                   = useState(Number(initialType));
    const [selectData, setSelectData]   = useState({});
    const [loading, setLoading]         = useState(true);
    const [drawerOpen, setDrawerOpen]   = useState(false);
    const [editingLine, setEditingLine] = useState(null);
    const [search, setSearch]           = useState('');
    const [selected, setSelected]       = useState(new Set());
    const [priceIncAmt, setPriceIncAmt] = useState('');
    const [discountAll, setDiscountAll] = useState('');
    const [flash, setFlash]             = useState(null);
    const [taskModalLine, setTaskModalLine] = useState(null);
    const [removeFromStock, setRemoveFromStock]       = useState(false);
    const [createSerialNumber, setCreateSerialNumber] = useState(false);

    // Drag-and-drop state
    const dragIndexRef  = useRef(null);
    const [dragOver, setDragOver] = useState(null);

    const isReadOnly = orderStatu === 6 || orderType === 2;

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
            setOrderStatu(Number(linesData.order_statu ?? initialStatu));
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

        const sorted = [...lines].sort((a, b) => a.ordre - b.ordre);
        const currentSearch = search.toLowerCase();
        const filtered = sorted.filter((l) =>
            !currentSearch ||
            (l.label ?? '').toLowerCase().includes(currentSearch) ||
            (l.code  ?? '').toLowerCase().includes(currentSearch) ||
            (l.product_code ?? '').toLowerCase().includes(currentSearch)
        );

        const [moved] = filtered.splice(fromIndex, 1);
        filtered.splice(toIndex, 0, moved);

        const filteredIds = new Set(filtered.map((l) => l.id));
        const hidden      = sorted.filter((l) => !filteredIds.has(l.id));

        const reordered = [
            ...filtered.map((l, i) => ({ ...l, ordre: i + 1 })),
            ...hidden.map((l, i) => ({ ...l, ordre: filtered.length + i + 1 })),
        ];

        setLines(reordered);
        refreshNextOrdre(reordered);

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
            // Ligne livrée ou facturée : refusée, le serveur oriente vers « Annuler la ligne ».
            const data = await res.json().catch(() => ({}));
            showFlash('danger', data.message ?? (L.error_delete ?? 'Erreur lors de la suppression'));
        }
    };

    // Annule le reste non livré (OrderLineCancellation) : motif demandé, ligne remplacée.
    const handleCancel = async (line) => {
        const reason = await askCancelReason({
            ...cancelTrans,
            message: fillPlaceholders(cancelTrans.message, {
                qty: formatQty(line.delivered_remaining_qty),
                delivered: formatQty(line.delivered_qty),
            }),
        });
        if (!reason) return;
        const res  = await apiFetch(endpoints.cancel.replace('__ID__', line.id), {
            method: 'POST',
            body: JSON.stringify({ reason }),
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.line) {
            setLines((prev) => prev.map((l) => (l.id === data.line.id ? data.line : l)));
            showFlash('success', cancelTrans.done ?? 'Ligne annulée');
        } else {
            showFlash('danger', data.message ?? (L.error ?? 'Erreur'));
        }
    };

    const handleDuplicate = async (id, creditOverride = null) => {
        const res  = await apiFetch(endpoints.duplicate.replace('__ID__', id), {
            method: 'POST',
            ...(creditOverride ? { body: JSON.stringify(creditOverride) } : {}),
        });
        const data = await res.json();
        if (!res.ok && data.credit_limit) {
            const override = await askCreditOverride(data.credit_limit);
            if (override) return handleDuplicate(id, override);
            return;
        }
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

    const handleCadImported = (newLines) => {
        setLines((prev) => {
            const updated = [...prev, ...newLines];
            refreshNextOrdre(updated);
            return updated;
        });
        showFlash('success', fmt(newLines.length > 1 ? (L.lines_imported_cad_many ?? ':count lignes importées depuis un fichier CAO') : (L.lines_imported_cad_one ?? ':count ligne importée depuis un fichier CAO'), { count: newLines.length }));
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

    const handleDictatedLines = (newLines) => {
        setDictationOpen(false);
        setLines((prev) => {
            const updated = [...prev, ...newLines];
            refreshNextOrdre(updated);
            return updated;
        });
        showFlash('success', fmt(dictationTrans.created ?? ':count', { count: newLines.length }));
    };

    const handlePriceIncrease = async (creditOverride = null) => {
        const amt = parseFloat(priceIncAmt);
        if (!amt || amt <= 0) return;
        const res  = await apiFetch(endpoints.priceIncrease, { method: 'POST', body: JSON.stringify({ amount: amt, ...creditOverride }) });
        if (!res.ok) {
            const data = await res.clone().json().catch(() => ({}));
            if (data.credit_limit) {
                const override = await askCreditOverride(data.credit_limit);
                if (override) return handlePriceIncrease(override);
                return;
            }
        }
        if (res.ok) {
            const linesRes  = await fetch(endpoints.lines, { headers: { Accept: 'application/json' } });
            const linesData = await linesRes.json();
            setLines(linesData.lines ?? []);
            setPriceIncAmt('');
            showFlash('success', (L.price_increased ?? 'Prix augmenté'));
        } else {
            showFlash('danger', (L.error_price_update ?? 'Erreur lors de la mise à jour des prix'));
        }
    };

    const discountAllValid = discountAll !== '' && parseFloat(discountAll) >= 0 && parseFloat(discountAll) <= 100;

    const handleDiscountAll = async (creditOverride = null) => {
        if (!discountAllValid) return;
        const res = await apiFetch(endpoints.discountAll, { method: 'POST', body: JSON.stringify({ discount: parseFloat(discountAll), ...creditOverride }) });
        if (!res.ok) {
            const data = await res.clone().json().catch(() => ({}));
            if (data.credit_limit) {
                const override = await askCreditOverride(data.credit_limit);
                if (override) return handleDiscountAll(override);
                return;
            }
            showFlash('danger', (L.error_price_update ?? 'Erreur lors de la mise à jour des prix'));
            return;
        }
        const data      = await res.json();
        const linesRes  = await fetch(endpoints.lines, { headers: { Accept: 'application/json' } });
        const linesData = await linesRes.json();
        setLines(linesData.lines ?? []);
        setDiscountAll('');
        const msg = fmt(L.discount_applied ?? 'Remise appliquée à :count ligne(s)', { count: data.updated ?? 0 });
        showFlash(data.skipped ? 'warning' : 'success', data.skipped
            ? msg + fmt(L.discount_skipped_invoiced ?? ' — :count ligne(s) déjà facturée(s) non modifiée(s)', { count: data.skipped })
            : msg);
    };

    const handleToggleSelect = (id) => {
        setSelected((s) => { const ns = new Set(s); ns.has(id) ? ns.delete(id) : ns.add(id); return ns; });
    };

    const handleStoreDelivery = async (creditOverride = null) => {
        // Appelé directement par onClick : l'événement n'est pas un passe-droit.
        if (creditOverride && !('credit_override' in creditOverride)) creditOverride = null;
        const ids = [...selected].filter(id => {
            const line = lines.find(l => l.id === id);
            return line && line.delivered_remaining_qty > 0;
        });
        if (ids.length === 0) {
            showFlash('warning', (L.all_delivered ?? 'Toutes les lignes sélectionnées sont déjà entièrement livrées.'));
            return;
        }
        const skipped = selected.size - ids.length;
        const msg = skipped > 0
            ? fmt(L.confirm_delivery_skipped ?? 'Créer un BL à partir des :count ligne(s) à livrer ? (:skipped ligne(s) déjà livrée(s) ignorée(s))', { count: ids.length, skipped })
            : fmt(L.confirm_delivery ?? 'Créer un BL à partir des :count ligne(s) sélectionnée(s) ?', { count: ids.length });
        if (!creditOverride && !confirm(msg)) return;
        try {
            const res  = await apiFetch(endpoints.storeDelivery, {
                method: 'POST',
                body: JSON.stringify({ line_ids: ids, remove_from_stock: removeFromStock, create_serial_number: createSerialNumber, ...creditOverride }),
            });
            const data = await res.json();
            if (res.ok && data.redirect) {
                window.location.href = data.redirect;
            } else if (data.credit_limit) {
                // Plafond d'encours dépassé : passe-droit motivé, puis nouvel envoi.
                const override = await askCreditOverride(data.credit_limit);
                if (override) return handleStoreDelivery(override);
            } else {
                showFlash('danger', data.error ?? (L.error_create_delivery ?? 'Erreur lors de la création du BL'));
            }
        } catch {
            showFlash('danger', (L.network_error ?? 'Erreur réseau'));
        }
    };

    const handleStoreInvoice = async () => {
        const ids = [...selected].filter(id => {
            const line = lines.find(l => l.id === id);
            return line && line.invoiced_remaining_qty > 0;
        });
        if (ids.length === 0) {
            showFlash('warning', (L.all_invoiced ?? 'Toutes les lignes sélectionnées sont déjà entièrement facturées.'));
            return;
        }
        const skipped = selected.size - ids.length;
        const msg = skipped > 0
            ? fmt(L.confirm_invoice_skipped ?? 'Créer une facture à partir des :count ligne(s) à facturer ? (:skipped ligne(s) déjà facturée(s) ignorée(s))', { count: ids.length, skipped })
            : fmt(L.confirm_invoice ?? 'Créer une facture à partir des :count ligne(s) sélectionnée(s) ?', { count: ids.length });
        if (!confirm(msg)) return;
        try {
            const res  = await apiFetch(endpoints.storeInvoice, {
                method: 'POST',
                body: JSON.stringify({ line_ids: ids, remove_from_stock: removeFromStock, create_serial_number: createSerialNumber }),
            });
            const data = await res.json();
            if (res.ok && data.redirect) {
                window.location.href = data.redirect;
            } else {
                showFlash('danger', data.error ?? (L.error_create_invoice ?? 'Erreur lors de la création de la facture'));
            }
        } catch {
            showFlash('danger', (L.network_error ?? 'Erreur réseau'));
        }
    };

    const handleLinkProducts = async () => {
        const ids = [...selected].filter((id) => {
            const line = lines.find((l) => l.id === id);
            return line && !line.product_id && line.code && line.code.trim() !== '';
        });
        if (ids.length === 0) {
            showFlash('warning', (L.no_external_code ?? 'Aucune ligne sélectionnée n\'a de code externe sans produit lié.'));
            return;
        }
        if (!confirm(fmt(L.confirm_link_products ?? 'Rechercher un produit existant pour :count ligne(s) (par code externe) ?', { count: ids.length }))) return;
        const updatePrice = confirm((L.confirm_update_price ?? 'Forcer la mise à jour du prix unitaire des lignes avec le prix de vente du produit ?\n\n(OK = oui, Annuler = conserver le prix actuel des lignes)'));
        try {
            const res  = await apiFetch(endpoints.linkProducts, {
                method: 'POST',
                body: JSON.stringify({ line_ids: ids, update_price: updatePrice }),
            });
            const data = await res.json();
            if (res.ok) {
                const linked   = data.linked    ?? [];
                const notFound = data.not_found ?? [];
                setLines((prev) => prev.map((l) => {
                    const match = linked.find((c) => c.line_id === l.id);
                    if (!match) return l;
                    const updated = {
                        ...l,
                        product_id:   match.product_id,
                        product_code: match.product_code,
                        product_url:  match.product_url,
                    };
                    if (match.price_updated) {
                        updated.selling_price   = match.selling_price;
                        updated.formatted_price = match.formatted_price;
                    }
                    return updated;
                }));
                let msg = fmt(L.lines_linked ?? ':count ligne(s) liée(s)', { count: linked.length });
                if (updatePrice && linked.length > 0) msg += (L.price_updated_suffix ?? ' (prix mis à jour)');
                if (notFound.length > 0) {
                    msg += ` — ${notFound.length} sans correspondance : ${notFound.map((s) => s.code).join(', ')}`;
                }
                showFlash(linked.length > 0 ? 'success' : 'warning', msg);
            } else {
                showFlash('danger', data.error ?? (L.error_link_products ?? 'Erreur lors de la liaison des produits'));
            }
        } catch {
            showFlash('danger', (L.network_error ?? 'Erreur réseau'));
        }
    };

    const handleDossierMany = async (action) => {
        setDossierMenuOpen(false);
        const ids = dossierActionIds(lines, selected, action);
        if (ids.length === 0) {
            showFlash('warning', dossierTrans.bulk_none);
            return;
        }
        if (action === 'revoke' && !window.confirm(dossierTrans.revoke_confirm)) return;
        if (action === 'waive' && !window.confirm(dossierTrans.waive_confirm)) return;
        try {
            const res  = await apiFetch(endpoints.dossierMany, {
                method: 'POST',
                body: JSON.stringify({ line_ids: ids, action }),
            });
            const data = await res.json();
            if (!res.ok) {
                showFlash('danger', data.message ?? (L.error ?? 'Erreur'));
                return;
            }
            const states = data.lines ?? {};
            setLines((prev) => prev.map((l) => (states[l.id] ? { ...l, dossier: states[l.id] } : l)));
            showFlash((data.done ?? []).length > 0 ? 'success' : 'warning', data.message);
            if ((data.refused ?? []).length > 0) {
                window.alert(`${dossierTrans.bulk_refused}\n${data.refused.map((r) => `${r.code} — ${r.message}`).join('\n')}`);
            }
        } catch {
            showFlash('danger', (L.network_error ?? 'Erreur réseau'));
        }
    };

    const handleReleaseMany = async () => {
        const ids = releasableIds(lines, selected);
        if (ids.length === 0) {
            showFlash('warning', releaseTrans.bulk_none);
            return;
        }
        try {
            const res  = await apiFetch(endpoints.releaseMany, {
                method: 'POST',
                body: JSON.stringify({ line_ids: ids }),
            });
            const data = await res.json();
            if (!res.ok) {
                showFlash('danger', data.message ?? (L.error ?? 'Erreur'));
                return;
            }
            const states = data.lines ?? {};
            setLines((prev) => prev.map((l) => (states[l.id] ? { ...l, release: states[l.id] } : l)));
            showFlash((data.released ?? []).length > 0 ? 'success' : 'warning', data.message);
            // Les refus portent leur motif (revue rejetée, changement en attente) : à lire, pas à laisser filer.
            if ((data.refused ?? []).length > 0) {
                window.alert(`${releaseTrans.bulk_refused}\n${data.refused.map((r) => `${r.code} — ${r.message}`).join('\n')}`);
            }
        } catch {
            showFlash('danger', (L.network_error ?? 'Erreur réseau'));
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

    const filteredLines = lines
        .filter((l) => {
            const q = search.toLowerCase();
            return !q || (l.label ?? '').toLowerCase().includes(q)
                       || (l.code  ?? '').toLowerCase().includes(q)
                       || (l.product_code ?? '').toLowerCase().includes(q)
                       || (l.equipment_tag ?? []).some((tag) => tag.toLowerCase().includes(q));
        })
        .sort((a, b) => a.ordre - b.ordre);

    // Sections, sous-totaux et textes ne se livrent ni ne se facturent : pas de sélection.
    const layout          = computeLayout(lines);
    const selectableLines = filteredLines.filter(isArticle);
    const sectionLabelOf  = (line) => lines.find((l) => l.id === layout.byId[line.id]?.sectionId)?.label;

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

            {/* Toolbar */}
            <div className="d-flex flex-wrap align-items-center mb-3" style={{ gap: '0.5rem' }}>
                <div className="input-group input-group-sm" style={{ maxWidth: 260 }}>
                    <span className="input-group-text"><i className="fas fa-search" /></span>
                    <input type="text" className="form-control" placeholder={L.search ?? 'Rechercher…'}
                        value={search} onChange={(e) => setSearch(e.target.value)} />
                    {search && (
                        <button className="btn btn-outline-secondary" onClick={() => setSearch('')}><i className="fas fa-times" /></button>
                    )}
                </div>
                {!isReadOnly && (
                    <div className="input-group input-group-sm" style={{ maxWidth: 280 }}>
                        <input type="number" className="form-control" placeholder={L.price_increase ?? 'Augmentation de prix…'}
                            min="0" step="0.01" value={priceIncAmt}
                            onChange={(e) => setPriceIncAmt(e.target.value)} />
                        <button className="btn btn-primary"
                                onClick={() => handlePriceIncrease()}
                                disabled={!priceIncAmt || parseFloat(priceIncAmt) <= 0}>
                                <i className="fas fa-plus-circle me-1" />{L.apply ?? 'Appliquer'}
                            </button>
                    </div>
                )}
                {!isReadOnly && endpoints.discountAll && (
                    <div className="input-group input-group-sm" style={{ maxWidth: 280 }} title={L.discount_all_help ?? ''}>
                        <input type="number" className="form-control" placeholder={L.discount_all ?? 'Remise sur toutes les lignes…'}
                            min="0" max="100" step="0.01" value={discountAll}
                            onChange={(e) => setDiscountAll(e.target.value)} />
                        <span className="input-group-text">%</span>
                        <button className="btn btn-primary" onClick={() => handleDiscountAll()} disabled={!discountAllValid}>
                            <i className="fas fa-percent me-1" />{L.apply ?? 'Appliquer'}
                        </button>
                    </div>
                )}
                {!isReadOnly && orderStatu === 1 && (
                    <ConfiguratorButton
                        endpoints={endpoints}
                        configurators={configuratorTrans.list ?? []}
                        trans={configuratorTrans.ui ?? {}}
                        onApplied={handleConfigured}
                    />
                )}
                {/* Dictée : endpoints posés seulement sur une commande ouverte sans ARC (OrderDictation). */}
                {!isReadOnly && orderStatu === 1 && endpoints.dictationPropose && (
                    <button className="btn btn-outline-secondary btn-sm" onClick={() => setDictationOpen(true)}>
                        <i className="fas fa-microphone me-1" />{dictationTrans.button ?? 'Dicter'}
                    </button>
                )}
                <span className="badge text-bg-secondary ms-auto">
                    {fmt(filteredLines.length > 1 ? (L.lines_count_many ?? ':count lignes') : (L.lines_count_one ?? ':count ligne'), { count: filteredLines.length })}
                </span>
            </div>

            {/* Bulk actions — only when lines are selected and order not cancelled */}
            {selected.size > 0 && !isReadOnly && (
                <div className="card card-outline card-primary mb-3">
                    <div className="card-body py-2 px-3">
                        <div className="d-flex flex-wrap align-items-center" style={{ gap: '0.75rem' }}>
                            {/* Stock / serial options (guarded by canManageStock) */}
                            {canManageStock && (
                                <>
                                    <div className="form-check form-check-inline mb-0">
                                        <input className="form-check-input" type="checkbox" id="removeFromStock"
                                            checked={removeFromStock}
                                            onChange={(e) => setRemoveFromStock(e.target.checked)} />
                                        <label className="form-check-label small" htmlFor="removeFromStock">
                                            {L.take_from_stock ?? 'Retirer du stock'}
                                        </label>
                                    </div>
                                    <div className="form-check form-check-inline mb-0">
                                        <input className="form-check-input" type="checkbox" id="createSerialNumber"
                                            checked={createSerialNumber}
                                            onChange={(e) => setCreateSerialNumber(e.target.checked)} />
                                        <label className="form-check-label small" htmlFor="createSerialNumber">
                                            {L.create_serial ?? 'Créer n° série'}
                                        </label>
                                    </div>
                                    <span className="text-muted" style={{ borderLeft: '1px solid var(--bs-border-color)', height: 20 }} />
                                </>
                            )}

                            {/* Action buttons */}
                            {endpoints.createProducts && (
                                <button className="btn btn-success btn-sm" onClick={handleCreateProducts}>
                                    <i className="fas fa-barcode me-1" />
                                    {L.create_products_open ?? 'Créer produits ('}{selected.size})
                                </button>
                            )}
                            {(() => {
                                const linkableCount = [...selected].filter((id) => {
                                    const line = lines.find((l) => l.id === id);
                                    return line && !line.product_id && line.code && line.code.trim() !== '';
                                }).length;
                                if (linkableCount === 0) return null;
                                return (
                                    <button className="btn btn-info btn-sm" onClick={handleLinkProducts}
                                        title={L.link_products_help ?? 'Pour chaque ligne avec un code externe mais sans produit lié, chercher un produit existant par code'}>
                                        <i className="fas fa-link me-1" />
                                        {L.link_products_open ?? 'Lier articles existants ('}{linkableCount})
                                    </button>
                                );
                            })()}
                            {releaseTrans?.can_release && endpoints.releaseMany && (
                                <button className="btn btn-teal btn-sm" onClick={handleReleaseMany}
                                    title={releaseTrans.label}>
                                    <i className="fas fa-stamp me-1" />
                                    {releaseTrans.bulk_action} ({releasableIds(lines, selected).length})
                                </button>
                            )}
                            {releaseTrans?.can_release && endpoints.releaseMany && (
                                <GuideHelp guide="bon-pour-fabrication" section="donner-le-bpf-depuis-la-fiche-commande" />
                            )}
                            {dossierTrans?.can_validate && endpoints.dossierMany && (
                                <div className="dropdown">
                                    <button type="button" className="btn btn-info btn-sm dropdown-toggle"
                                        aria-expanded={dossierMenuOpen} title={dossierTrans.label}
                                        onClick={() => setDossierMenuOpen((open) => !open)}>
                                        <i className="fas fa-folder-open me-1" />
                                        {dossierTrans.actions}
                                    </button>
                                    {dossierMenuOpen && (
                                        <ul className="dropdown-menu show">
                                            {['validate', 'revoke', 'require', 'waive'].map((action) => (
                                                <li key={action}>
                                                    <button type="button" className="dropdown-item"
                                                        onClick={() => handleDossierMany(action)}>
                                                        {dossierTrans[`action_${action}`]} ({dossierActionIds(lines, selected, action).length})
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </div>
                            )}
                            {dossierTrans?.can_validate && endpoints.dossierMany && (
                                <GuideHelp guide="facturation" section="le-dossier-de-fin-de-fabrication-si-exige" />
                            )}
                            <button className="btn btn-primary btn-sm" onClick={handleStoreDelivery}>
                                <i className="fas fa-folder me-1" />
                                {L.new_delivery_open ?? 'Nouveau BL ('}{selected.size})
                            </button>
                            <button className="btn btn-primary btn-sm" onClick={handleStoreInvoice}>
                                <i className="fas fa-file-invoice me-1" />
                                {L.new_invoice_open ?? 'Nouvelle facture ('}{selected.size})
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Hint drag */}
            {!isReadOnly && filteredLines.length > 1 && !search && (
                <p className="text-muted small mb-2">
                    <i className="fas fa-grip-vertical me-1" />
                    {L.drag_help ?? 'Glissez les lignes pour modifier l\'ordre.'}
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
                                    disabled={filteredLines.length === 0} />
                            </th>
                            <th>{L.ext_ref_short ?? 'Réf. ext.'}</th>
                            <th style={{ width: 36 }} />
                            <th>{L.description ?? 'Description'}</th>
                            <th className="text-end">{L.qty ?? 'Qté'}</th>
                            <th>{L.unit ?? 'Unité'}</th>
                            <th className="text-end">{L.price ?? 'Prix'}</th>
                            <th className="text-end">{L.discount ?? 'Remise'}</th>
                            <th>{L.vat ?? 'TVA'}</th>
                            <th>{L.delivery ?? 'Livraison'}</th>
                            <th>{L.tasks ?? 'Tâches'}</th>
                            <th>{L.delivery ?? 'Livraison'}</th>
                            <th>{L.invoicing ?? 'Facturation'}</th>
                            <th style={{ width: 120 }}>{L.actions ?? 'Actions'}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {loading ? (
                            <tr>
                                <td colSpan={15} className="text-center py-4">
                                    <i className="fas fa-spinner fa-spin me-2" />{L.loading ?? 'Chargement…'}
                                </td>
                            </tr>
                        ) : filteredLines.length === 0 ? (
                            <tr>
                                <td colSpan={15} className="text-center py-4 text-muted">
                                    {search ? (L.no_match ?? 'Aucune ligne ne correspond.') : (L.no_line_order ?? 'Aucune ligne dans cette commande.')}
                                    {!search && !isReadOnly && (
                                        <button className="btn btn-link p-0 ms-2" onClick={handleOpenCreate}>
                                            {L.add_first_line ?? 'Ajouter la première ligne'}
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ) : filteredLines.map((line, index) => (!isArticle(line) ? (
                            <OrderPresentationRow
                                key={line.id}
                                line={line}
                                info={layout.byId[line.id]}
                                sectionLabel={sectionLabelOf(line)}
                                currency={selectData.currency}
                            />
                        ) : (
                            <LineRow
                                key={line.id}
                                line={line}
                                isReadOnly={isReadOnly}
                                onEdit={handleEdit}
                                onDelete={handleDelete}
                                onCancel={endpoints.cancel ? handleCancel : null}
                                cancelTrans={cancelTrans}
                                onDuplicate={handleDuplicate}
                                onBreakDown={handleBreakDown}
                                onOpenTaskModal={setTaskModalLine}
                                onToggleSelect={handleToggleSelect}
                                selected={selected.has(line.id)}
                                t={delaysTrans}
                                tagTrans={tagTrans}
                                dictationTrans={dictationTrans}
                                releaseTrans={releaseTrans}
                                dossierTrans={dossierTrans}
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

            {/* CAD import dropzone */}
            <CadDropzone
                endpoint={endpoints.importCad}
                disabled={isReadOnly}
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
                isReadOnly={isReadOnly}
                t={delaysTrans}
                tagTrans={tagTrans}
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

            {/* Task modal */}
            {taskModalLine && (
                <TaskModal
                    lineId={taskModalLine.id}
                    lineLabel={taskModalLine.label}
                    endpoints={endpoints}
                    isReadOnly={isReadOnly}
                    useCalculatedPrice={taskModalLine.use_calculated_price}
                    calculatedPriceState={taskModalLine.calculated_price}
                    trans={trans.calculated_price ?? {}}
                    onLineUpdated={(updatedLine) => {
                        setLines((prev) => prev.map((l) => l.id === updatedLine.id ? updatedLine : l));
                        setTaskModalLine((prev) => prev ? {
                            ...prev,
                            use_calculated_price: updatedLine.use_calculated_price,
                            calculated_price: updatedLine.calculated_price,
                        } : null);
                    }}
                    onClose={() => setTaskModalLine(null)}
                />
            )}
        </div>
    );
}
