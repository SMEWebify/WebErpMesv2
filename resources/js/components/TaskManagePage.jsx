import React, { useState, useEffect, useCallback, useRef } from 'react';
import { formatQty } from '../utils';
import { LinksCell, PlannedQtyCell, setRoutingTexts } from './planning/RoutingCells';
import { formatDuration, unitLabel } from '../lib/duration.js';
import TimeInput from './TimeInput.jsx';
import { fmt } from '../lib/i18n.js';
import Modal from './ui/Modal.jsx';
import UiDrawer from './ui/Drawer.jsx';
import LineExpandedRow from './lines/LineExpandedRow.jsx';
import ExpandToggle from './lines/ExpandToggle.jsx';

// Textes de l'écran (resources/lang/*/production_ui.php), posés par le composant principal
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};
// Textes du détail déplié des sous-ensembles (sales_lines), posés au rendu comme L.
let LD = {};

// ─────────────────────────────────────────────────────────────────────────────
// Constants
// ─────────────────────────────────────────────────────────────────────────────

const DRAWER = { TECHCUT: 'techcut', BOM: 'bom', SUBASSEMBLY: 'subassembly' };

const EMPTY_TECHCUT = {
    ordre: 10, label: '', methods_services_id: '', type: 1,
    methods_tools_id: '', seting_time: 0, unit_time: 0,
    unit_cost: 0, unit_price: 0, start_date: '', end_date: '',
    methods_units_id: '', welding_procedure_id: '',
};
const EMPTY_BOM = {
    ordre: 10, label: '', methods_services_id: '', type: 2,
    component_id: '', component_code: '', qty: 1, unit_cost: 0, unit_price: 0,
    methods_units_id: '',
};
const EMPTY_SUBASSEMBLY_DETAIL = {
    x_size: '', y_size: '', z_size: '', diameter: '',
    material: '', thickness: '', finishing: '', weight: '', bend_count: '',
    internal_comment: '', external_comment: '',
};
const EMPTY_SUBASSEMBLY = {
    ordre: 10, child_id: '', code: '', label: '', ind: '',
    qty: 1, unit_cost: 0, unit_price: 0,
    detail: { ...EMPTY_SUBASSEMBLY_DETAIL },
};

// ─────────────────────────────────────────────────────────────────────────────
// HTTP helper
// ─────────────────────────────────────────────────────────────────────────────

function apiFetch(url, options = {}) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const isFormData = options.body instanceof FormData;
    return fetch(url, {
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf,
            ...(isFormData ? {} : { 'Content-Type': 'application/json' }),
            ...(options.headers ?? {}),
        },
        ...options,
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Drawer shell (shared)
// ─────────────────────────────────────────────────────────────────────────────

function Drawer({ open, title, onClose, children, footer }) {
    return (
        <UiDrawer
            open={open}
            onClose={onClose}
            title={title}
            width={500}
            headerClassName="border-bottom"
            headerStyle={{ background: '#343a40', color: '#fff' }}
            lightClose
            footer={footer}
            footerStyle={{ gap: 8 }}
        >
            {children}
        </UiDrawer>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Inline field helpers
// ─────────────────────────────────────────────────────────────────────────────

function Field({ label, error, children }) {
    return (
        <div style={{ marginBottom: 14 }}>
            <label style={{ display: 'block', fontSize: 12, fontWeight: 600, marginBottom: 4, color: 'var(--bs-body-color)' }}>{label}</label>
            {children}
            {error && <div style={{ color: '#dc3545', fontSize: 11, marginTop: 2 }}>{error}</div>}
        </div>
    );
}

function Input({ error, ...props }) {
    return (
        <input
            className={`form-control form-control-sm${error ? ' is-invalid' : ''}`}
            {...props}
        />
    );
}

function Select({ error, children, ...props }) {
    return (
        <select className={`form-select form-select-sm${error ? ' is-invalid' : ''}`} {...props}>
            {children}
        </select>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Cost formula display
// ─────────────────────────────────────────────────────────────────────────────

function CostFormula({ setigTime, unitTime, lineQty, hourlyRate, currency }) {
    if (!hourlyRate) return null;
    const cost = ((parseFloat(setigTime) || 0) / (parseFloat(lineQty) || 1) + (parseFloat(unitTime) || 0)) * parseFloat(hourlyRate);
    return (
        <small style={{ color: 'var(--bs-secondary-color)', display: 'block', marginTop: 2 }}>
            ({formatDuration(setigTime || 0)} / {lineQty} + {formatDuration(unitTime || 0)}) × {hourlyRate} {currency}/h = <strong>{cost.toFixed(2)} {currency}</strong>
        </small>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// TechCut drawer form
// ─────────────────────────────────────────────────────────────────────────────

function TechCutForm({ editingItem, selectData, endpoints, context, lineQty, onSaved, onClose }) {
    const [form, setForm]     = useState(EMPTY_TECHCUT);
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const [toolWarning, setToolWarning] = useState(false);
    const formRef = useRef();

    // service metadata (margin + hourly_rate) for live cost calc
    const selectedService = selectData.services_techcut?.find(s => s.id === parseInt(form.methods_services_id));

    // Soudage : proposé dès qu'un mode opératoire actif existe (gamme de modèle exclue),
    // ou quand l'opération en porte déjà un (désactivé depuis, gardé dans la liste).
    const weldingProcedures = selectData.welding_procedures ?? [];
    const currentWeldingId = editingItem?.welding_procedure_id ?? null;
    const showWelding = context.idType !== 'nomenclature_lines_id' && (weldingProcedures.length > 0 || !!currentWeldingId);
    const weldingMissing = currentWeldingId && !weldingProcedures.some(p => p.id === currentWeldingId);

    useEffect(() => {
        if (editingItem) {
            setForm({
                ordre: editingItem.ordre,
                label: editingItem.label,
                methods_services_id: editingItem.methods_services_id ?? '',
                type: editingItem.type ?? 1,
                methods_tools_id: editingItem.methods_tools_id ?? '',
                seting_time: editingItem.seting_time ?? 0,
                unit_time: editingItem.unit_time ?? 0,
                unit_cost: editingItem.unit_cost ?? 0,
                unit_price: editingItem.unit_price ?? 0,
                start_date: editingItem.start_date ? editingItem.start_date.slice(0, 16) : '',
                end_date: editingItem.end_date ? editingItem.end_date.slice(0, 16) : '',
                methods_units_id: editingItem.methods_units_id ?? '',
                welding_procedure_id: editingItem.welding_procedure_id ?? '',
            });
        } else {
            // auto-increment ordre from last TechCut task
            setForm({ ...EMPTY_TECHCUT });
        }
        setErrors({});
        setToolWarning(false);
    }, [editingItem]);

    const set = (field, value) => setForm(f => ({ ...f, [field]: value }));

    // Auto-fill label + recalc cost when service changes
    const handleServiceChange = (serviceId) => {
        set('methods_services_id', serviceId);
        const svc = selectData.services_techcut?.find(s => s.id === parseInt(serviceId));
        if (svc) {
            set('label', svc.label);
            set('ordre', svc.ordre || form.ordre);
            recalcCost(form.seting_time, form.unit_time, svc.hourly_rate, svc.margin);
        }
    };

    const recalcCost = (setigTime, unitTime, hourlyRate, margin) => {
        if (!hourlyRate) return;
        const cost = ((parseFloat(setigTime) || 0) / (parseFloat(lineQty) || 1) + (parseFloat(unitTime) || 0)) * parseFloat(hourlyRate);
        const price = cost * (1 + (parseFloat(margin) || 0) / 100);
        setForm(f => ({ ...f, unit_cost: Math.round(cost * 100) / 100, unit_price: Math.round(price * 100) / 100 }));
    };

    const handleTimeChange = (field, value) => {
        set(field, value);
        if (selectedService?.hourly_rate) {
            const st = field === 'seting_time' ? value : form.seting_time;
            const ut = field === 'unit_time'   ? value : form.unit_time;
            recalcCost(st, ut, selectedService.hourly_rate, selectedService.margin);
        }
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true); setErrors({}); setToolWarning(false);

        const payload = {
            ...form,
            type: selectedService?.type ?? form.type ?? 1,
            methods_services_id: form.methods_services_id ? parseInt(form.methods_services_id) : null,
            methods_tools_id: form.methods_tools_id ? parseInt(form.methods_tools_id) : null,
            methods_units_id: form.methods_units_id ? parseInt(form.methods_units_id) : null,
        };
        // Soudage : champ envoyé seulement quand il est proposé (absent = inchangé)
        if (showWelding) {
            payload.welding_procedure_id = form.welding_procedure_id ? parseInt(form.welding_procedure_id) : null;
        } else {
            delete payload.welding_procedure_id;
        }

        const isEdit = !!editingItem;
        const url = isEdit
            ? endpoints.task_update.replace('__ID__', editingItem.id)
            : endpoints.task_store;

        const res  = await apiFetch(url, { method: isEdit ? 'PUT' : 'POST', body: JSON.stringify(payload) });
        const data = await res.json();

        setSaving(false);
        if (!res.ok) {
            setErrors(data.errors ?? { _global: data.message ?? (L.error ?? 'Erreur') });
            if (data.errors?.methods_tools_id) setToolWarning(true);
            return;
        }
        onSaved(data.task, isEdit);
        if (isEdit) { onClose(); } else { setForm(f => ({ ...EMPTY_TECHCUT, ordre: f.ordre + 10 })); }
    };

    return (
        <form id="techcut-form" ref={formRef} onSubmit={handleSubmit}>
            {errors._global && <div className="alert alert-danger py-2">{errors._global}</div>}

            <div className="row gx-2">
                <div className="col-3">
                    <Field label={L.order_no ?? 'N° ordre'} error={errors.ordre?.[0]}>
                        <Input type="number" value={form.ordre} min="1" error={errors.ordre?.[0]}
                               onChange={e => set('ordre', e.target.value)} />
                    </Field>
                </div>
                <div className="col-9">
                    <Field label={L.service ?? 'Service'} error={errors.methods_services_id?.[0]}>
                        <Select value={form.methods_services_id} error={errors.methods_services_id?.[0]}
                                onChange={e => handleServiceChange(e.target.value)}>
                            <option value="">{L.select_placeholder ?? '— Sélectionner —'}</option>
                            {selectData.services_techcut?.map(s => (
                                <option key={s.id} value={s.id}>{s.code} — {s.label}</option>
                            ))}
                        </Select>
                    </Field>
                </div>
            </div>

            <Field label={L.label ?? 'Libellé'} error={errors.label?.[0]}>
                <Input type="text" value={form.label} error={errors.label?.[0]}
                       onChange={e => set('label', e.target.value)} placeholder={L.operation_label ?? 'Libellé de l\'opération'} />
            </Field>

            <Field label={L.tool_optional ?? 'Outil (optionnel)'} error={errors.methods_tools_id?.[0]}>
                {toolWarning && (
                    <div className="alert alert-warning py-1 mb-1" style={{ fontSize: 12 }}>
                        <i className="fas fa-exclamation-triangle me-1" />
                        {L.tool_booked ?? 'Cet outil est déjà réservé sur cette période.'}
                    </div>
                )}
                <Select value={form.methods_tools_id} error={errors.methods_tools_id?.[0]}
                        onChange={e => { set('methods_tools_id', e.target.value); setToolWarning(false); }}>
                    <option value="">{L.no_tool ?? '— Aucun outil —'}</option>
                    {selectData.tools?.map(t => (
                        <option key={t.id} value={t.id}>{t.code} — {t.label}</option>
                    ))}
                </Select>
            </Field>

            {showWelding && (
                <Field label={L.welding_procedure ?? 'Mode opératoire de soudage (DMOS)'} error={errors.welding_procedure_id?.[0]}>
                    <Select value={form.welding_procedure_id} error={errors.welding_procedure_id?.[0]}
                            onChange={e => set('welding_procedure_id', e.target.value)}>
                        <option value="">{L.no_welding_procedure ?? '— Aucun —'}</option>
                        {weldingMissing && (
                            <option value={currentWeldingId}>{fmt(L.welding_procedure_inactive ?? 'N° :id (désactivé)', { id: currentWeldingId })}</option>
                        )}
                        {weldingProcedures.map(p => (
                            <option key={p.id} value={p.id}>{p.reference} — {p.label}</option>
                        ))}
                    </Select>
                </Field>
            )}

            <div style={{ background: 'var(--bs-tertiary-bg)', border: '1px solid var(--bs-border-color)', borderRadius: 4, padding: '12px 14px', marginBottom: 14 }}>
                <div style={{ fontSize: 11, fontWeight: 700, color: 'var(--bs-secondary-color)', marginBottom: 8, textTransform: 'uppercase', letterSpacing: '0.5px' }}>{L.time ?? 'Temps'}</div>
                <div className="row gx-2">
                    <div className="col-6">
                        <Field label={fmt(L.setup_time ?? 'Temps de réglage (:unit)', { unit: unitLabel() })} error={errors.seting_time?.[0]}>
                            <TimeInput as={Input} value={form.seting_time} error={errors.seting_time?.[0]}
                                   onChange={v => handleTimeChange('seting_time', v)} />
                        </Field>
                    </div>
                    <div className="col-6">
                        <Field label={fmt(L.unit_time ?? 'Temps unitaire (:unit)', { unit: unitLabel() })} error={errors.unit_time?.[0]}>
                            <TimeInput as={Input} value={form.unit_time} error={errors.unit_time?.[0]}
                                   onChange={v => handleTimeChange('unit_time', v)} />
                        </Field>
                    </div>
                </div>
                {selectedService?.hourly_rate && (
                    <CostFormula setigTime={form.seting_time} unitTime={form.unit_time}
                                 lineQty={lineQty} hourlyRate={selectedService.hourly_rate} currency={context.currency} />
                )}
            </div>

            <div className="row gx-2">
                <div className="col-6">
                    <Field label={fmt(L.unit_cost_cur ?? 'Coût unitaire (:currency)', { currency: context.currency })} error={errors.unit_cost?.[0]}>
                        <Input type="number" step="0.01" min="0" value={form.unit_cost} error={errors.unit_cost?.[0]}
                               onChange={e => set('unit_cost', e.target.value)} />
                    </Field>
                </div>
                <div className="col-6">
                    <Field label={fmt(L.unit_price_cur ?? 'Prix unitaire (:currency)', { currency: context.currency })} error={errors.unit_price?.[0]}>
                        <Input type="number" step="0.01" min="0" value={form.unit_price} error={errors.unit_price?.[0]}
                               onChange={e => set('unit_price', e.target.value)} />
                        {selectedService?.margin > 0 && (
                            <small style={{ color: 'var(--bs-secondary-color)', fontSize: 11 }}>{L.margin_colon ?? 'Marge:'} {selectedService.margin}%</small>
                        )}
                    </Field>
                </div>
            </div>

            {context.idType !== 'quote_lines_id' && (
                <div className="row gx-2">
                    <div className="col-6">
                        <Field label={L.start_date ?? 'Date début'} error={errors.start_date?.[0]}>
                            <Input type="datetime-local" value={form.start_date} error={errors.start_date?.[0]}
                                   onChange={e => set('start_date', e.target.value)} />
                        </Field>
                    </div>
                    <div className="col-6">
                        <Field label={L.end_date ?? 'Date fin'} error={errors.end_date?.[0]}>
                            <Input type="datetime-local" value={form.end_date} error={errors.end_date?.[0]}
                                   onChange={e => set('end_date', e.target.value)} />
                        </Field>
                    </div>
                </div>
            )}

            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 8 }}>
                <button type="button" className="btn btn-secondary btn-sm" onClick={onClose}>{L.cancel ?? 'Annuler'}</button>
                <button type="submit" className="btn btn-primary btn-sm" disabled={saving}>
                    {saving ? <><i className="fas fa-spinner fa-spin me-1" />{L.saving ?? 'Enregistrement…'}</> : (editingItem ? (L.update ?? 'Mettre à jour') : (L.add_operation ?? 'Ajouter l\'opération'))}
                </button>
            </div>
        </form>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// BOM drawer form
// ─────────────────────────────────────────────────────────────────────────────

function BOMForm({ editingItem, selectData, endpoints, context, lineQty, onSaved, onClose }) {
    const [form, setForm]     = useState(EMPTY_BOM);
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    // Composant catalogue (`component_id`) ou code externe (`component_code`). Le
    // label du composant reste obligatoire dans les deux cas — c'est une info de ligne BOM.
    const [componentMode, setComponentMode] = useState('catalog');

    const selectedService = selectData.services_bom?.find(s => s.id === parseInt(form.methods_services_id));
    const selectedProduct = selectData.products_bom?.find(p => p.id === parseInt(form.component_id));

    useEffect(() => {
        if (editingItem) {
            setForm({
                ordre: editingItem.ordre,
                label: editingItem.label,
                methods_services_id: editingItem.methods_services_id ?? '',
                type: editingItem.type ?? 2,
                component_id: editingItem.component_id ?? '',
                component_code: editingItem.component_code ?? '',
                qty: editingItem.qty ?? 1,
                unit_cost: editingItem.unit_cost ?? 0,
                unit_price: editingItem.unit_price ?? 0,
                methods_units_id: editingItem.methods_units_id ?? '',
            });
            setComponentMode(editingItem.component_id ? 'catalog' : (editingItem.component_code ? 'adhoc' : 'catalog'));
        } else {
            setForm({ ...EMPTY_BOM });
            setComponentMode('catalog');
        }
        setErrors({});
    }, [editingItem]);

    const set = (field, value) => setForm(f => ({ ...f, [field]: value }));

    const handleServiceChange = (serviceId) => {
        set('methods_services_id', serviceId);
        const svc = selectData.services_bom?.find(s => s.id === parseInt(serviceId));
        if (svc) {
            set('label', svc.label);
            set('type', svc.type);
        }
    };

    const handleComponentChange = (productId) => {
        set('component_id', productId);
        const product = selectData.products_bom?.find(p => p.id === parseInt(productId));
        if (product && selectedService) {
            const cost  = product.purchased_price ?? 0;
            const price = cost * (1 + (selectedService.margin || 0) / 100);
            setForm(f => ({ ...f, component_id: productId, unit_cost: Math.round(cost * 100) / 100, unit_price: Math.round(price * 100) / 100 }));
        }
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true); setErrors({});

        const payload = {
            ...form,
            type: selectedService?.type ?? form.type ?? 2,
            methods_services_id: form.methods_services_id ? parseInt(form.methods_services_id) : null,
            // Un seul des deux champs part : évite qu'un reste d'ancienne saisie
            // n'arrive en même temps que l'autre identifiant côté serveur.
            component_id:   componentMode === 'catalog' && form.component_id ? parseInt(form.component_id) : null,
            component_code: componentMode === 'adhoc'   ? (form.component_code || null) : null,
            methods_units_id: form.methods_units_id ? parseInt(form.methods_units_id) : null,
        };

        const isEdit = !!editingItem;
        const url = isEdit
            ? endpoints.task_update.replace('__ID__', editingItem.id)
            : endpoints.task_store;

        const res  = await apiFetch(url, { method: isEdit ? 'PUT' : 'POST', body: JSON.stringify(payload) });
        const data = await res.json();

        setSaving(false);
        if (!res.ok) { setErrors(data.errors ?? { _global: data.message ?? (L.error ?? 'Erreur') }); return; }
        onSaved(data.task, isEdit);
        if (isEdit) { onClose(); } else { setForm(f => ({ ...EMPTY_BOM, ordre: f.ordre + 10 })); }
    };

    return (
        <form id="bom-form" onSubmit={handleSubmit}>
            {errors._global && <div className="alert alert-danger py-2">{errors._global}</div>}

            <div className="row gx-2">
                <div className="col-3">
                    <Field label={L.order_no ?? 'N° ordre'} error={errors.ordre?.[0]}>
                        <Input type="number" value={form.ordre} min="1" error={errors.ordre?.[0]}
                               onChange={e => set('ordre', e.target.value)} />
                    </Field>
                </div>
                <div className="col-9">
                    <Field label={L.service_material ?? 'Service / Type matière'} error={errors.methods_services_id?.[0]}>
                        <Select value={form.methods_services_id} error={errors.methods_services_id?.[0]}
                                onChange={e => handleServiceChange(e.target.value)}>
                            <option value="">{L.select_placeholder ?? '— Sélectionner —'}</option>
                            {selectData.services_bom?.map(s => (
                                <option key={s.id} value={s.id}>{s.code} — {s.label}</option>
                            ))}
                        </Select>
                    </Field>
                </div>
            </div>

            <Field label={L.label ?? 'Libellé'} error={errors.label?.[0]}>
                <Input type="text" value={form.label} error={errors.label?.[0]}
                       onChange={e => set('label', e.target.value)} placeholder={L.component_label ?? 'Libellé du composant'} />
            </Field>

            <div className="btn-group btn-group-sm mb-2" role="group" aria-label={L.component_mode ?? 'Type de composant'}>
                <input type="radio" className="btn-check" id="bom-mode-catalog" name="bom-mode"
                       checked={componentMode === 'catalog'} onChange={() => setComponentMode('catalog')} />
                <label className="btn btn-outline-secondary" htmlFor="bom-mode-catalog">
                    <i className="fas fa-cubes me-1" />{L.catalog_item ?? 'Article catalogue'}
                </label>
                <input type="radio" className="btn-check" id="bom-mode-adhoc" name="bom-mode"
                       checked={componentMode === 'adhoc'} onChange={() => setComponentMode('adhoc')} />
                <label className="btn btn-outline-secondary" htmlFor="bom-mode-adhoc">
                    <i className="fas fa-pencil-alt me-1" />{L.external_code ?? 'Code externe'}
                </label>
            </div>

            {componentMode === 'catalog' ? (
                <Field label={L.component_ref ?? 'Composant (référence article)'} error={errors.component_id?.[0]}>
                    <Select value={form.component_id} error={errors.component_id?.[0]}
                            onChange={e => handleComponentChange(e.target.value)}>
                        <option value="">{L.select_item ?? '— Sélectionner un article —'}</option>
                        {selectData.products_bom?.map(p => (
                            <option key={p.id} value={p.id}>{p.code} — {p.label}</option>
                        ))}
                    </Select>
                    {selectedProduct && (
                        <small style={{ color: 'var(--bs-secondary-color)', fontSize: 11 }}>
                            {L.purchase_price_colon ?? 'Prix d\'achat:'} {selectedProduct.purchased_price?.toFixed(2)} {context.currency}
                        </small>
                    )}
                </Field>
            ) : (
                <Field label={L.component_code ?? 'Code externe du composant'} error={errors.component_code?.[0]}>
                    <Input type="text" value={form.component_code} error={errors.component_code?.[0]}
                           maxLength={50}
                           placeholder={L.component_code_hint ?? 'ex. EXT-COMP-0042'}
                           onChange={e => set('component_code', e.target.value)} />
                    <small style={{ color: 'var(--bs-secondary-color)', fontSize: 11 }}>
                        {L.component_code_help ?? 'Composant sans article catalogue (import, référence fournisseur…). À rattacher plus tard à un article si besoin.'}
                    </small>
                </Field>
            )}

            <div className="row gx-2">
                <div className="col-4">
                    <Field label={L.quantity ?? 'Quantité'} error={errors.qty?.[0]}>
                        <Input type="number" step="0.001" min="0" value={form.qty} error={errors.qty?.[0]}
                               onChange={e => set('qty', e.target.value)} />
                    </Field>
                </div>
                <div className="col-4">
                    <Field label={fmt(L.unit_cost_cur ?? 'Coût unitaire (:currency)', { currency: context.currency })} error={errors.unit_cost?.[0]}>
                        <Input type="number" step="0.01" min="0" value={form.unit_cost} error={errors.unit_cost?.[0]}
                               onChange={e => set('unit_cost', e.target.value)} />
                    </Field>
                </div>
                <div className="col-4">
                    <Field label={fmt(L.unit_price_cur ?? 'Prix unitaire (:currency)', { currency: context.currency })} error={errors.unit_price?.[0]}>
                        <Input type="number" step="0.01" min="0" value={form.unit_price} error={errors.unit_price?.[0]}
                               onChange={e => set('unit_price', e.target.value)} />
                        {selectedService?.margin > 0 && (
                            <small style={{ color: 'var(--bs-secondary-color)', fontSize: 11 }}>{L.margin_colon ?? 'Marge:'} {selectedService.margin}%</small>
                        )}
                    </Field>
                </div>
            </div>

            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 8 }}>
                <button type="button" className="btn btn-secondary btn-sm" onClick={onClose}>{L.cancel ?? 'Annuler'}</button>
                <button type="submit" className="btn btn-success btn-sm" disabled={saving}>
                    {saving ? <><i className="fas fa-spinner fa-spin me-1" />{L.saving ?? 'Enregistrement…'}</> : (editingItem ? (L.update ?? 'Mettre à jour') : (L.add_component ?? 'Ajouter le composant'))}
                </button>
            </div>
        </form>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// SubAssembly drawer form
// ─────────────────────────────────────────────────────────────────────────────

function SubAssemblyForm({ editingItem, selectData, endpoints, context, onSaved, onClose }) {
    const [form, setForm]     = useState(EMPTY_SUBASSEMBLY);
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    // Mode « catalog » = sélection d'un article existant (comportement historique).
    // Mode « adhoc » = saisie libre (code + label obligatoire) : utile pour un
    // sous-ensemble propre à la commande ou importé sans article de référence.
    const [mode, setMode] = useState('catalog');
    // Sous-tiroir « Détails de fabrication » replié par défaut : saisie optionnelle
    // des cotes/matière/plans. Auto-déplié si un détail existe déjà en édition.
    const [showDetail, setShowDetail] = useState(false);

    useEffect(() => {
        if (editingItem) {
            const d = editingItem.detail ?? null;
            setForm({
                ordre: editingItem.ordre,
                child_id: editingItem.child_id ?? '',
                code: editingItem.code ?? '',
                label: editingItem.label ?? '',
                ind: editingItem.ind ?? '',
                qty: editingItem.qty ?? 1,
                unit_cost: editingItem.unit_cost ?? 0,
                unit_price: editingItem.unit_price ?? 0,
                detail: {
                    x_size: d?.x_size ?? '', y_size: d?.y_size ?? '', z_size: d?.z_size ?? '',
                    diameter: d?.diameter ?? '',
                    material: d?.material ?? '', thickness: d?.thickness ?? '',
                    finishing: d?.finishing ?? '', weight: d?.weight ?? '',
                    bend_count: d?.bend_count ?? '',
                    internal_comment: d?.internal_comment ?? '',
                    external_comment: d?.external_comment ?? '',
                },
            });
            setMode(editingItem.child_id ? 'catalog' : 'adhoc');
            // Si quelque chose est renseigné dans le détail, on l'affiche d'emblée.
            setShowDetail(d !== null && Object.values(d ?? {}).some(v => v !== null && v !== ''));
        } else {
            setForm({ ...EMPTY_SUBASSEMBLY, detail: { ...EMPTY_SUBASSEMBLY_DETAIL } });
            setMode('catalog');
            setShowDetail(false);
        }
        setErrors({});
    }, [editingItem]);

    const set = (field, value) => setForm(f => ({ ...f, [field]: value }));
    const setDetail = (field, value) => setForm(f => ({ ...f, detail: { ...f.detail, [field]: value } }));

    const handleChildChange = (productId) => {
        const product = selectData.products_subassembly?.find(p => p.id === parseInt(productId));
        setForm(f => ({
            ...f,
            child_id: productId,
            unit_price: product?.selling_price ?? f.unit_price,
        }));
    };

    const selectedChild = selectData.products_subassembly?.find(p => p.id === parseInt(form.child_id));

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true); setErrors({});

        // Détail : chaînes vides → null (updateOrCreate laisse la ligne vide
        // au lieu de persister des "" sur des colonnes numériques).
        const detailPayload = Object.fromEntries(
            Object.entries(form.detail ?? {}).map(([k, v]) => [k, v === '' || v === null ? null : v])
        );
        // On n'envoie `detail` que si au moins un champ est renseigné : évite
        // de créer une ligne sub_assembly_details vide pour rien.
        const hasAnyDetail = Object.values(detailPayload).some(v => v !== null);

        // Un seul des deux modes est pris en compte à l'envoi : évite qu'un reste
        // d'ancienne saisie (passage catalogue → ad hoc) ne parte avec le payload.
        const base = mode === 'catalog'
            ? { ...form, child_id: form.child_id ? parseInt(form.child_id) : null, code: null, label: null }
            : { ...form, child_id: null };
        const payload = { ...base, detail: hasAnyDetail ? detailPayload : null };

        const isEdit = !!editingItem;
        const url = isEdit
            ? endpoints.subassembly_update.replace('__ID__', editingItem.id)
            : endpoints.subassembly_store;

        const res  = await apiFetch(url, { method: isEdit ? 'PUT' : 'POST', body: JSON.stringify(payload) });
        const data = await res.json();

        setSaving(false);
        if (!res.ok) { setErrors(data.errors ?? { _global: data.message ?? (L.error ?? 'Erreur') }); return; }
        onSaved(data.sub_assembly, isEdit);
        if (isEdit) { onClose(); } else { setForm(f => ({ ...EMPTY_SUBASSEMBLY, ordre: f.ordre + 10 })); setMode('catalog'); }
    };

    return (
        <form id="subassembly-form" onSubmit={handleSubmit}>
            {errors._global && <div className="alert alert-danger py-2">{errors._global}</div>}

            <div className="row gx-2">
                <div className="col-3">
                    <Field label={L.order_no ?? 'N° ordre'} error={errors.ordre?.[0]}>
                        <Input type="number" value={form.ordre} min="1" error={errors.ordre?.[0]}
                               onChange={e => set('ordre', e.target.value)} />
                    </Field>
                </div>
            </div>

            {/* Choix du mode : article catalogue (comportement historique) ou
                saisie ad hoc (sous-ensemble propre à la commande ou importé). */}
            <div className="btn-group btn-group-sm mb-3" role="group" aria-label={L.mode ?? 'Mode'}>
                <input type="radio" className="btn-check" id="sa-mode-catalog" name="sa-mode"
                       checked={mode === 'catalog'} onChange={() => setMode('catalog')} />
                <label className="btn btn-outline-secondary" htmlFor="sa-mode-catalog">
                    <i className="fas fa-cubes me-1" />{L.catalog_item ?? 'Article catalogue'}
                </label>
                <input type="radio" className="btn-check" id="sa-mode-adhoc" name="sa-mode"
                       checked={mode === 'adhoc'} onChange={() => setMode('adhoc')} />
                <label className="btn btn-outline-secondary" htmlFor="sa-mode-adhoc">
                    <i className="fas fa-pencil-alt me-1" />{L.adhoc_item ?? 'Ad hoc'}
                </label>
            </div>

            {mode === 'catalog' ? (
                <Field label={L.sub_assembly_item ?? 'Sous-ensemble (article de type assemblage)'} error={errors.child_id?.[0]}>
                    <Select value={form.child_id} error={errors.child_id?.[0]}
                            onChange={e => handleChildChange(e.target.value)}>
                        <option value="">{L.select_placeholder ?? '— Sélectionner —'}</option>
                        {selectData.products_subassembly?.map(p => (
                            <option key={p.id} value={p.id}>{p.code} — {p.label}</option>
                        ))}
                    </Select>
                    {selectedChild && (
                        <small style={{ color: 'var(--bs-secondary-color)', fontSize: 11 }}>
                            {L.label_colon ?? 'Label:'} {selectedChild.label}
                        </small>
                    )}
                </Field>
            ) : (
                <>
                    <div className="row gx-2">
                        <div className="col-4">
                            <Field label={L.code ?? 'Code'} error={errors.code?.[0]}>
                                <Input type="text" value={form.code} error={errors.code?.[0]}
                                       maxLength={50}
                                       placeholder={L.code_hint ?? 'ex. ASM-0001'}
                                       onChange={e => set('code', e.target.value)} />
                            </Field>
                        </div>
                        <div className="col-8">
                            <Field label={L.label ?? 'Libellé'} error={errors.label?.[0]}>
                                <Input type="text" value={form.label} error={errors.label?.[0]}
                                       maxLength={255}
                                       placeholder={L.label_hint ?? 'Nom du sous-ensemble'}
                                       onChange={e => set('label', e.target.value)} />
                            </Field>
                        </div>
                    </div>
                </>
            )}

            <div className="row gx-2">
                <div className="col-3">
                    <Field label={L.quantity ?? 'Quantité'} error={errors.qty?.[0]}>
                        <Input type="number" step="0.001" min="0" value={form.qty} error={errors.qty?.[0]}
                               onChange={e => set('qty', e.target.value)} />
                    </Field>
                </div>
                <div className="col-3">
                    <Field label={L.ind ?? 'Indice'} error={errors.ind?.[0]}>
                        <Input type="text" value={form.ind} error={errors.ind?.[0]}
                               maxLength={50}
                               placeholder={L.ind_hint ?? 'ex. B'}
                               onChange={e => set('ind', e.target.value)} />
                    </Field>
                </div>
                <div className="col-3">
                    <Field label={fmt(L.unit_cost_cur ?? 'Coût unitaire (:currency)', { currency: context.currency })} error={errors.unit_cost?.[0]}>
                        <Input type="number" step="0.01" min="0" value={form.unit_cost} error={errors.unit_cost?.[0]}
                               onChange={e => set('unit_cost', e.target.value)} />
                    </Field>
                </div>
                <div className="col-3">
                    <Field label={fmt(L.unit_price_cur ?? 'Prix unitaire (:currency)', { currency: context.currency })} error={errors.unit_price?.[0]}>
                        <Input type="number" step="0.01" min="0" value={form.unit_price} error={errors.unit_price?.[0]}
                               onChange={e => set('unit_price', e.target.value)} />
                    </Field>
                </div>
            </div>

            {/* Détails de fabrication (cotes, matière, plans, commentaires) :
                repliés par défaut, auto-dépliés si un détail existe déjà en édition. */}
            <div className="mb-2 mt-2">
                <button type="button"
                        className="btn btn-sm btn-outline-secondary w-100 text-start"
                        onClick={() => setShowDetail(s => !s)}>
                    <i className={`fas fa-chevron-${showDetail ? 'down' : 'right'} me-2`} style={{ fontSize: 10 }} />
                    <i className="fas fa-ruler-combined me-1" />
                    {L.manufacturing_detail ?? 'Détails de fabrication'}
                </button>
            </div>

            {showDetail && (
                <div style={{ background: 'var(--bs-tertiary-bg)', border: '1px solid var(--bs-border-color)', borderRadius: 4, padding: 12, marginBottom: 12 }}>
                    <div className="row gx-2">
                        <div className="col-4">
                            <Field label={L.x_size ?? 'X (mm)'} error={errors['detail.x_size']?.[0]}>
                                <Input type="number" step="0.001" value={form.detail.x_size}
                                       onChange={e => setDetail('x_size', e.target.value)} />
                            </Field>
                        </div>
                        <div className="col-4">
                            <Field label={L.y_size ?? 'Y (mm)'} error={errors['detail.y_size']?.[0]}>
                                <Input type="number" step="0.001" value={form.detail.y_size}
                                       onChange={e => setDetail('y_size', e.target.value)} />
                            </Field>
                        </div>
                        <div className="col-4">
                            <Field label={L.z_size ?? 'Z (mm)'} error={errors['detail.z_size']?.[0]}>
                                <Input type="number" step="0.001" value={form.detail.z_size}
                                       onChange={e => setDetail('z_size', e.target.value)} />
                            </Field>
                        </div>
                    </div>
                    <div className="row gx-2">
                        <div className="col-4">
                            <Field label={L.diameter ?? 'Diamètre'} error={errors['detail.diameter']?.[0]}>
                                <Input type="number" step="0.001" value={form.detail.diameter}
                                       onChange={e => setDetail('diameter', e.target.value)} />
                            </Field>
                        </div>
                        <div className="col-4">
                            <Field label={L.material ?? 'Matière'} error={errors['detail.material']?.[0]}>
                                <Input type="text" maxLength={255} value={form.detail.material}
                                       placeholder={L.material_hint ?? 'ex. S235'}
                                       onChange={e => setDetail('material', e.target.value)} />
                            </Field>
                        </div>
                        <div className="col-4">
                            <Field label={L.thickness ?? 'Épaisseur'} error={errors['detail.thickness']?.[0]}>
                                <Input type="number" step="0.001" value={form.detail.thickness}
                                       onChange={e => setDetail('thickness', e.target.value)} />
                            </Field>
                        </div>
                    </div>
                    <div className="row gx-2">
                        <div className="col-4">
                            <Field label={L.finishing ?? 'Finition'} error={errors['detail.finishing']?.[0]}>
                                <Input type="text" maxLength={255} value={form.detail.finishing}
                                       onChange={e => setDetail('finishing', e.target.value)} />
                            </Field>
                        </div>
                        <div className="col-4">
                            <Field label={L.weight ?? 'Poids'} error={errors['detail.weight']?.[0]}>
                                <Input type="number" step="0.001" value={form.detail.weight}
                                       onChange={e => setDetail('weight', e.target.value)} />
                            </Field>
                        </div>
                        <div className="col-4">
                            <Field label={L.bend_count ?? 'Nombre de plis'} error={errors['detail.bend_count']?.[0]}>
                                <Input type="number" step="1" value={form.detail.bend_count}
                                       onChange={e => setDetail('bend_count', e.target.value)} />
                            </Field>
                        </div>
                    </div>
                    <Field label={L.internal_comment ?? 'Commentaire interne'} error={errors['detail.internal_comment']?.[0]}>
                        <textarea className="form-control form-control-sm" rows={2} value={form.detail.internal_comment}
                                  onChange={e => setDetail('internal_comment', e.target.value)} />
                    </Field>
                    <Field label={L.external_comment ?? 'Commentaire externe'} error={errors['detail.external_comment']?.[0]}>
                        <textarea className="form-control form-control-sm" rows={2} value={form.detail.external_comment}
                                  onChange={e => setDetail('external_comment', e.target.value)} />
                    </Field>
                </div>
            )}

            <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 8 }}>
                <button type="button" className="btn btn-secondary btn-sm" onClick={onClose}>{L.cancel ?? 'Annuler'}</button>
                <button type="submit" className="btn btn-warning btn-sm" disabled={saving}>
                    {saving ? <><i className="fas fa-spinner fa-spin me-1" />{L.saving ?? 'Enregistrement…'}</> : (editingItem ? (L.update ?? 'Mettre à jour') : (L.add_sub_assembly ?? 'Ajouter le sous-ensemble'))}
                </button>
            </div>
        </form>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// CSV Import modal (BOM)
// ─────────────────────────────────────────────────────────────────────────────

function CsvImportModal({ open, endpoint, onImported, onClose }) {
    const [file, setFile]     = useState(null);
    const [loading, setLoading] = useState(false);
    const [result, setResult]   = useState(null);

    useEffect(() => { if (!open) { setFile(null); setResult(null); } }, [open]);

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (!file) return;
        setLoading(true); setResult(null);
        const fd = new FormData();
        fd.append('csv_file', file);
        const res  = await apiFetch(endpoint, { method: 'POST', body: fd });
        const data = await res.json().catch(() => ({}));
        setLoading(false);
        if (!res.ok) {
            const fileError = data.errors?.csv_file?.[0];
            setResult({ success_count: 0, errors: [fileError ?? data.message ?? (L.import_failed ?? 'Import impossible.')] });
            return;
        }
        setResult(data);
        onImported(data);
    };

    if (!open) return null;

    return (
        <Modal
            onClose={onClose}
            title={L.import_title ?? 'Importer la gamme / nomenclature (CSV ou Excel)'}
            centered
            withBody={false}
        >
            <form onSubmit={handleSubmit}>
                <div className="modal-body">
                    <p style={{ fontSize: 12, color: 'var(--bs-secondary-color)' }}>
                        {L.import_help_1 ?? 'Première ligne = en-tête avec les colonnes :'} <code>ordre, service_code, label, component_code, unit_code, qty, unit_cost, unit_price</code>
                        {L.import_help_2 ?? '(facultatives :'} <code>seting_time, unit_time</code>{L.import_help_3 ?? '). Une opération sans composant laisse'} <code>component_code</code> {L.import_help_4 ?? 'vide ;'}
                        <code>qty</code> {L.import_help_5 ?? 'vide = 1, coûts et prix vides = 0. Séparateur'} <code>;</code> <code>,</code> {L.import_help_6 ?? 'ou tabulation.'}
                    </p>
                    <input type="file" accept=".csv,.txt,.xlsx,.xls" className="form-control"
                           onChange={e => setFile(e.target.files[0])} />
                    {result && (
                        <div className="mt-3">
                            <div className="alert alert-success py-2">{result.success_count} {L.lines_imported ?? 'ligne(s) importée(s)'}</div>
                            {result.errors?.map((err, i) => (
                                <div key={i} className="alert alert-warning py-1" style={{ fontSize: 12 }}>{err}</div>
                            ))}
                        </div>
                    )}
                </div>
                <div className="modal-footer">
                    <button type="button" className="btn btn-secondary btn-sm" onClick={onClose}>{L.close ?? 'Fermer'}</button>
                    <button type="submit" className="btn btn-success btn-sm" disabled={loading || !file}>
                        {loading ? <><i className="fas fa-spinner fa-spin me-1" />{L.importing ?? 'Import…'}</> : (L.import ?? 'Importer')}
                    </button>
                </div>
            </form>
        </Modal>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Task row (TechCut + BOM share same row structure)
// ─────────────────────────────────────────────────────────────────────────────

function endDateColor(dateStr) {
    if (!dateStr) return '#6c757d';
    const d = new Date(dateStr);
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    const tomorrow = new Date(today); tomorrow.setDate(tomorrow.getDate() + 1);
    if (d < today)   return '#dc3545'; // overdue
    if (d < tomorrow) return '#fd7e14'; // today
    return '#007bff'; // future
}

function ServiceBadge({ service }) {
    if (!service) return <span className="badge text-bg-secondary">—</span>;
    const bg = service.color || '#6c757d';
    return (
        <span className="badge" style={{ background: bg, color: '#fff', maxWidth: 100, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', display: 'inline-block' }}
              title={service.label}>
            {service.code}
        </span>
    );
}

function ProgressBar({ value }) {
    const pct = Math.min(100, Math.max(0, Math.round(value)));
    const color = pct >= 100 ? '#28a745' : pct >= 50 ? '#17a2b8' : '#ffc107';
    return (
        <div style={{ background: 'var(--bs-secondary-bg)', borderRadius: 3, height: 6, minWidth: 60 }}>
            <div style={{ width: `${pct}%`, height: '100%', background: color, borderRadius: 3 }} />
        </div>
    );
}

// Titre libre côté admin (table statuses) → mapping heuristique vers un badge Bootstrap.
function statusBadge(status) {
    if (!status) return <span className="text-muted" style={{ fontSize: 11 }}>—</span>;
    const low = (status.title || '').toLowerCase();
    let cls = 'text-bg-secondary';
    if (/(finish|done|terminé|supplied|fourni)/.test(low))            cls = 'text-bg-success';
    else if (/(progress|started|cours|outsourced|sous.?traité)/.test(low)) cls = 'text-bg-warning';
    else if (/(suspend|cancel|rejet)/.test(low))                       cls = 'text-bg-danger';
    else if (/(rfq)/.test(low))                                        cls = 'text-bg-info';
    return <span className={`badge ${cls}`} style={{ fontSize: 10 }} title={status.title}>{status.title}</span>;
}

function TaskRow({ task, canEdit, onEdit, onDelete, onDuplicate, currency, isBOM, showDates, statuUrl,
                   links, showLinks, onSaveLinks, showQty, lineQty, onSaveQty }) {
    const [menuOpen, setMenuOpen] = useState(false);

    const totalCost  = isBOM ? task.unit_cost * task.qty : task.unit_cost;
    const totalPrice = isBOM ? task.unit_price * task.qty : task.unit_price;
    const margin     = totalCost > 0 ? Math.round((totalPrice / totalCost - 1) * 100) : 0;

    return (
        <tr>
            <td style={{ color: 'var(--bs-secondary-color)', fontSize: 12 }}>{task.ordre}</td>
            {showLinks && !isBOM && (
                <LinksCell info={links} canEdit={canEdit} onSave={(notation) => onSaveLinks(task.id, notation)} />
            )}
            <td><ServiceBadge service={task.service} /></td>
            <td style={{ maxWidth: 150 }}>
                {statuUrl ? (
                    <a href={statuUrl}
                       title={fmt(L.tracking_screen ?? ':label — écran de suivi', { label: task.label })}
                       style={{ display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                        {task.label}
                        <i className="fas fa-external-link-alt ms-1" style={{ fontSize: 10, opacity: 0.6 }} />
                    </a>
                ) : (
                    <span title={task.label} style={{ display: 'block', overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>
                        {task.label}
                    </span>
                )}
            </td>
            {isBOM ? (
                <>
                    <td>{task.component ? <code style={{ fontSize: 11 }}>{task.component.code}</code> : '—'}</td>
                    <td style={{ textAlign: 'right' }}>{formatQty(task.qty)}</td>
                </>
            ) : (
                <>
                    <td style={{ textAlign: 'right', fontSize: 12 }}>{task.tool ? task.tool.code : '—'}</td>
                    <td style={{ textAlign: 'right', fontSize: 12 }}>{formatDuration(task.seting_time, { hoursSuffix: 'h' })}</td>
                    <td style={{ textAlign: 'right', fontSize: 12 }}>{formatDuration(task.unit_time, { hoursSuffix: 'h' })}</td>
                    {showQty && (
                        <PlannedQtyCell plannedQty={task.planned_qty} lineQty={lineQty} canEdit={canEdit}
                                        onSave={(value) => onSaveQty(task.id, value)} />
                    )}
                    <td>{statusBadge(task.status)}</td>
                    <td>
                        <ProgressBar value={task.progress} />
                    </td>
                </>
            )}
            <td style={{ textAlign: 'right', fontSize: 12, color: 'var(--bs-secondary-color)' }}>
                {totalCost.toFixed(2)} {currency}
            </td>
            <td style={{ textAlign: 'right', fontSize: 12 }}>
                <span style={{ color: margin >= 0 ? '#28a745' : '#dc3545' }}>{margin}%</span>
            </td>
            <td style={{ textAlign: 'right', fontSize: 12, fontWeight: 500 }}>
                {totalPrice.toFixed(2)} {currency}
            </td>
            {!isBOM && (
                showDates && task.end_date
                    ? <td style={{ fontSize: 11, color: endDateColor(task.end_date) }}>{new Date(task.end_date).toLocaleDateString('fr-FR')}</td>
                    : <td />
            )}
            {isBOM && <td />}
            {canEdit && (
                <td style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>
                    <div className="dropdown" style={{ display: 'inline-block', position: 'relative' }}>
                        <button className="btn btn-sm btn-outline-secondary" onClick={() => setMenuOpen(o => !o)}
                                style={{ padding: '1px 6px' }}>
                            <i className="fas fa-ellipsis-v" />
                        </button>
                        {menuOpen && (
                            <>
                                <div onClick={() => setMenuOpen(false)} style={{ position: 'fixed', inset: 0, zIndex: 900 }} />
                                <div className="dropdown-menu show" style={{ right: 0, left: 'auto', zIndex: 901 }}>
                                    <button className="dropdown-item" onClick={() => { setMenuOpen(false); onEdit(task); }}>
                                        <i className="fas fa-edit me-2" />{L.edit ?? 'Modifier'}
                                    </button>
                                    <button className="dropdown-item" onClick={() => { setMenuOpen(false); onDuplicate(task.id); }}>
                                        <i className="fas fa-copy me-2" />{L.duplicate ?? 'Dupliquer'}
                                    </button>
                                    <div className="dropdown-divider" />
                                    <button className="dropdown-item text-danger" onClick={() => { setMenuOpen(false); onDelete(task.id); }}>
                                        <i className="fas fa-trash me-2" />{L.delete ?? 'Supprimer'}
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                </td>
            )}
        </tr>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// SubAssembly row
// ─────────────────────────────────────────────────────────────────────────────

function SubAssemblyRow({ sa, canEdit, onEdit, onDelete, onDuplicate, currency, openUrl, onOpenFiles, expanded = false, onToggleExpand = null }) {
    const [menuOpen, setMenuOpen] = useState(false);
    // Ad hoc = sous-ensemble sans article catalogue ; les cellules code/label
    // basculent sur sa.code / sa.label plutôt que sur l'article attaché.
    const isAdHoc = !sa.child;
    const displayCode  = sa.child?.code  ?? sa.code  ?? null;
    const displayLabel = sa.child?.label ?? sa.label ?? null;

    return (
        <tr>
            <td style={{ color: 'var(--bs-secondary-color)', fontSize: 12, whiteSpace: 'nowrap' }}>
                {onToggleExpand && <ExpandToggle expanded={expanded} onClick={() => onToggleExpand(sa.id)} L={LD} />}
                {sa.ordre}
            </td>
            <td>
                {displayCode ? <code style={{ fontSize: 11 }}>{displayCode}</code> : '—'}
                {isAdHoc && (
                    <span className="badge text-bg-secondary ms-1" style={{ fontSize: 9 }} title={L.adhoc_hint ?? 'Sous-ensemble sans article catalogue'}>
                        {L.adhoc ?? 'ad hoc'}
                    </span>
                )}
            </td>
            <td style={{ maxWidth: 150 }}>
                <span title={displayLabel ?? ''} style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', display: 'block' }}>
                    {displayLabel ?? '—'}
                </span>
            </td>
            <td style={{ textAlign: 'right' }}>{formatQty(sa.qty)}</td>
            <td style={{ textAlign: 'right', fontSize: 12 }}>{sa.unit_price?.toFixed(2)} {currency}</td>
            <td style={{ textAlign: 'right', fontSize: 12, fontWeight: 500 }}>
                {((sa.qty ?? 0) * (sa.unit_price ?? 0)).toFixed(2)} {currency}
            </td>
            <td style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>
                <div className="btn-group btn-group-sm" role="group">
                    {/* Drill-down vers la gamme / BOM / sous-arbre : même codification
                        « (opérations) (sous-ensembles) » que l'index des lignes de devis. */}
                    {openUrl && (
                        <a href={openUrl}
                           className="btn btn-success btn-sm"
                           title={L.open_sub_assembly ?? 'Ouvrir ce sous-ensemble'}>
                            <i className="fas fa-list" />
                            {' '}({sa.task_count ?? 0}) ({sa.sub_assembly_count ?? 0})
                        </a>
                    )}
                    {onOpenFiles && (
                        <button type="button"
                                className="btn btn-outline-info btn-sm"
                                title={L.files ?? 'Documents'}
                                onClick={() => onOpenFiles(sa)}>
                            <i className="fas fa-paperclip" />
                        </button>
                    )}
                    {canEdit && (
                        <div className="dropdown" style={{ display: 'inline-block', position: 'relative' }}>
                            <button className="btn btn-sm btn-outline-secondary" onClick={() => setMenuOpen(o => !o)}>
                                <i className="fas fa-ellipsis-v" />
                            </button>
                            {menuOpen && (
                                <>
                                    <div onClick={() => setMenuOpen(false)} style={{ position: 'fixed', inset: 0, zIndex: 900 }} />
                                    <div className="dropdown-menu show" style={{ right: 0, left: 'auto', zIndex: 901 }}>
                                        <button className="dropdown-item" onClick={() => { setMenuOpen(false); onEdit(sa); }}>
                                            <i className="fas fa-edit me-2" />{L.edit ?? 'Modifier'}
                                        </button>
                                        <button className="dropdown-item" onClick={() => { setMenuOpen(false); onDuplicate(sa.id); }}>
                                            <i className="fas fa-copy me-2" />{L.duplicate ?? 'Dupliquer'}
                                        </button>
                                        <div className="dropdown-divider" />
                                        <button className="dropdown-item text-danger" onClick={() => { setMenuOpen(false); onDelete(sa.id); }}>
                                            <i className="fas fa-trash me-2" />{L.delete ?? 'Supprimer'}
                                        </button>
                                    </div>
                                </>
                            )}
                        </div>
                    )}
                </div>
            </td>
        </tr>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Section footer totals
// ─────────────────────────────────────────────────────────────────────────────

function SectionTotals({ items, currency, isBOM, isSubAssembly, canEdit, showLinks, showQty }) {
    if (isSubAssembly) {
        const total = items.reduce((s, sa) => s + (sa.qty ?? 0) * (sa.unit_price ?? 0), 0);
        return (
            <tfoot>
                <tr style={{ background: 'var(--bs-tertiary-bg)', fontWeight: 600 }}>
                    <td colSpan={5} style={{ textAlign: 'right', fontSize: 12 }}>{L.total_sub_assemblies ?? 'Total sous-ensembles'}</td>
                    <td style={{ textAlign: 'right', fontSize: 12 }}>{total.toFixed(2)} {currency}</td>
                    {canEdit && <td />}
                </tr>
            </tfoot>
        );
    }
    if (isBOM) {
        const totalCost  = items.reduce((s, t) => s + (t.unit_cost ?? 0) * (t.qty ?? 0), 0);
        const totalPrice = items.reduce((s, t) => s + (t.unit_price ?? 0) * (t.qty ?? 0), 0);
        const margin     = totalCost > 0 ? Math.round((totalPrice / totalCost - 1) * 100) : 0;
        return (
            <tfoot>
                <tr style={{ background: 'var(--bs-tertiary-bg)', fontWeight: 600 }}>
                    <td colSpan={5} style={{ textAlign: 'right', fontSize: 12 }}>{L.total_bom ?? 'Total nomenclature'}</td>
                    <td style={{ textAlign: 'right', fontSize: 12 }}>{totalCost.toFixed(2)} {currency}</td>
                    <td style={{ textAlign: 'right', fontSize: 12, color: margin >= 0 ? '#28a745' : '#dc3545' }}>{margin}%</td>
                    <td style={{ textAlign: 'right', fontSize: 12 }}>{totalPrice.toFixed(2)} {currency}</td>
                    <td />
                    {canEdit && <td />}
                </tr>
            </tfoot>
        );
    }
    // TechCut
    const totalSeting  = items.reduce((s, t) => s + (t.seting_time ?? 0), 0);
    const totalUnit    = items.reduce((s, t) => s + (t.unit_time ?? 0), 0);
    const totalCost    = items.reduce((s, t) => s + (t.unit_cost ?? 0), 0);
    const totalPrice   = items.reduce((s, t) => s + (t.unit_price ?? 0), 0);
    const margin       = totalCost > 0 ? Math.round((totalPrice / totalCost - 1) * 100) : 0;
    return (
        <tfoot>
            <tr style={{ background: 'var(--bs-tertiary-bg)', fontWeight: 600 }}>
                <td colSpan={showLinks ? 4 : 3} style={{ textAlign: 'right', fontSize: 12 }}>{L.total_routing ?? 'Total gamme'}</td>
                <td />
                <td style={{ textAlign: 'right', fontSize: 12 }}>{formatDuration(totalSeting, { hoursDecimals: 3, hoursSuffix: 'h' })}</td>
                <td style={{ textAlign: 'right', fontSize: 12 }}>{formatDuration(totalUnit, { hoursDecimals: 3, hoursSuffix: 'h' })}</td>
                {showQty && <td />}
                <td />{/* Statut */}
                <td />{/* Avance */}
                <td style={{ textAlign: 'right', fontSize: 12 }}>{totalCost.toFixed(2)} {currency}</td>
                <td style={{ textAlign: 'right', fontSize: 12, color: margin >= 0 ? '#28a745' : '#dc3545' }}>{margin}%</td>
                <td style={{ textAlign: 'right', fontSize: 12 }}>{totalPrice.toFixed(2)} {currency}</td>
                <td />
                {canEdit && <td />}
            </tr>
        </tfoot>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Section card wrapper
// ─────────────────────────────────────────────────────────────────────────────

function SectionCard({ title, icon, colorClass, extra, children }) {
    return (
        <div className="card mb-3">
            <div className="card-header d-flex align-items-center justify-content-between" style={{ padding: '8px 16px' }}>
                <h6 className="mb-0">
                    <i className={`${icon} me-2 ${colorClass}`} />{title}
                </h6>
                {extra && <div>{extra}</div>}
            </div>
            <div className="card-body p-0">
                {children}
            </div>
        </div>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Fixed tab-handle buttons (one per drawer type)
// ─────────────────────────────────────────────────────────────────────────────

const TAB_DEFS = [
    { type: DRAWER.TECHCUT,    get label() { return L.tab_operation ?? 'Opération'; },    bg: '#007bff', top: '30%' },
    { type: DRAWER.BOM,        get label() { return L.component ?? 'Composant'; },    bg: '#28a745', top: '50%' },
    { type: DRAWER.SUBASSEMBLY,get label() { return L.tab_sub_assembly ?? 'Sous-ensemble'; },bg: '#fd7e14', top: '70%' },
];

function DrawerTabs({ drawerOpen, drawerType, canEdit, hideSubAssembly, onOpen }) {
    if (!canEdit) return null;
    return (
        <>
            {TAB_DEFS.filter(t => !(hideSubAssembly && t.type === DRAWER.SUBASSEMBLY)).map(tab => (
                <button
                    key={tab.type}
                    type="button"
                    onClick={() => onOpen(tab.type)}
                    title={fmt(L.add_drawer_title ?? 'Ajouter — :label', { label: tab.label })}
                    style={{
                        position: 'fixed',
                        right: 0,
                        top: tab.top,
                        transform: 'translateY(-50%)',
                        width: 36,
                        padding: '14px 0',
                        background: tab.bg,
                        color: '#fff',
                        border: 'none',
                        borderRadius: '6px 0 0 6px',
                        boxShadow: '-3px 0 8px rgba(0,0,0,0.18)',
                        cursor: 'pointer',
                        display: 'flex',
                        flexDirection: 'column',
                        alignItems: 'center',
                        gap: 6,
                        zIndex: 1049,
                        opacity: drawerOpen ? 0 : 1,
                        pointerEvents: drawerOpen ? 'none' : 'auto',
                        transition: 'opacity 0.2s',
                    }}
                >
                    <i className="fas fa-plus" style={{ fontSize: 12 }} />
                    <span style={{
                        writingMode: 'vertical-rl',
                        transform: 'rotate(180deg)',
                        fontSize: 9,
                        fontWeight: 700,
                        letterSpacing: 1,
                        textTransform: 'uppercase',
                    }}>{tab.label}</span>
                </button>
            ))}
        </>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Nomenclature templates card
// ─────────────────────────────────────────────────────────────────────────────

function NomenclatureTemplatesCard({ templates, canEdit, onApply, loading }) {
    if (!templates?.length || !canEdit) return null;
    return (
        <div className="card mb-3">
            <div className="card-header" style={{ padding: '8px 16px' }}>
                <h6 className="mb-0"><i className="fas fa-clone me-2 text-secondary" />{L.standard_templates ?? 'Modèles standards'}</h6>
            </div>
            <div className="card-body" style={{ padding: '10px 16px' }}>
                <div className="d-flex flex-wrap" style={{ gap: 8 }}>
                    {templates.map(tpl => (
                        <button
                            key={tpl.id}
                            className="btn btn-outline-secondary btn-sm"
                            onClick={() => onApply(tpl.id)}
                            disabled={loading}
                            title={fmt(L.template_copy ?? 'Copie :count opération(s) dans la gamme', { count: tpl.task_count })}
                        >
                            {loading ? <i className="fas fa-spinner fa-spin me-1" /> : <i className="fas fa-file-import me-1" />}
                            {tpl.label}
                            <span className="badge text-bg-secondary ms-1">{tpl.task_count}</span>
                        </button>
                    ))}
                </div>
            </div>
        </div>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Context header (line info + custom requirements)
// ─────────────────────────────────────────────────────────────────────────────

function ContextHeader({ line, isLocked }) {
    if (!line) return null;
    return (
        <>
            {isLocked && (
                <div className="alert alert-warning alert-dismissible py-2 mb-3">
                    <i className="fas fa-lock me-2" />
                    {L.locked ?? 'Document verrouillé — consultation uniquement.'}
                </div>
            )}
            {line.custom_requirements?.length > 0 && (
                <div className="card mb-3">
                    <div className="card-header" style={{ padding: '8px 16px' }}>
                        <h6 className="mb-0"><i className="fas fa-swatchbook me-2 text-secondary" />{L.customer_requirements ?? 'Exigences client'}</h6>
                    </div>
                    <div className="card-body py-2">
                        <ul className="mb-0" style={{ fontSize: 13 }}>
                            {line.custom_requirements.map((req, i) => (
                                <li key={i}><strong>{req.label}:</strong> {req.value}</li>
                            ))}
                        </ul>
                    </div>
                </div>
            )}
        </>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Vue arbre (arborescence multi-niveau)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Nœud récursif : chevron, badges, clic = drill-down. Le libellé `has_children`
 * provient du serveur (une requête, aucun comptage côté client). L'état plié
 * est local par nœud — Set partagé dans le parent pour la persistance.
 */
function SubAssemblyTreeNode({ node, depth, collapsed, toggleNode, openUrlFor, currentId }) {
    const hasChildren = (node.children?.length ?? 0) > 0;
    const isAdHoc = !node.child;
    const code  = node.child?.code  ?? node.code  ?? null;
    const label = node.child?.label ?? node.label ?? '—';
    const isCurrent = String(node.id) === String(currentId);
    const isCollapsed = collapsed.has(node.id);
    const url = openUrlFor('sub_assembly_id', node.id);

    return (
        <li style={{ listStyle: 'none', margin: 0 }}>
            <div
                style={{
                    display: 'flex',
                    alignItems: 'center',
                    padding: '4px 6px',
                    paddingLeft: 6 + depth * 18,
                    borderRadius: 3,
                    background: isCurrent ? 'var(--bs-primary-bg-subtle, #cfe2ff)' : 'transparent',
                    fontWeight: isCurrent ? 600 : 400,
                    fontSize: 13,
                    gap: 6,
                }}
            >
                {/* Chevron : espace réservé même sans enfants pour aligner la colonne */}
                <button
                    type="button"
                    onClick={() => hasChildren && toggleNode(node.id)}
                    className="btn p-0"
                    style={{ width: 16, height: 16, visibility: hasChildren ? 'visible' : 'hidden', border: 'none', background: 'none' }}
                    aria-label={isCollapsed ? 'Déplier' : 'Replier'}
                >
                    <i className={`fas fa-chevron-${isCollapsed ? 'right' : 'down'}`} style={{ fontSize: 10, color: 'var(--bs-secondary-color)' }} />
                </button>
                <i className={`fas ${hasChildren ? 'fa-cubes' : 'fa-cube'}`} style={{ fontSize: 12, color: 'var(--bs-secondary-color)' }} />
                {code && <code style={{ fontSize: 11 }}>{code}</code>}
                <a
                    href={url || '#'}
                    style={{ flex: 1, overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap', textDecoration: 'none', color: 'inherit' }}
                    title={label}
                >
                    {label}
                </a>
                {isAdHoc && <span className="badge text-bg-secondary" style={{ fontSize: 9 }}>{L.adhoc ?? 'ad hoc'}</span>}
                {hasChildren && (
                    <span className="badge text-bg-light" style={{ fontSize: 9 }}>
                        {node.children.length}
                    </span>
                )}
                {isCurrent && <span className="badge text-bg-primary" style={{ fontSize: 9 }}>{L.current ?? 'courant'}</span>}
            </div>
            {hasChildren && !isCollapsed && (
                <ul style={{ padding: 0, margin: 0 }}>
                    {node.children.map(child => (
                        <SubAssemblyTreeNode
                            key={child.id}
                            node={child}
                            depth={depth + 1}
                            collapsed={collapsed}
                            toggleNode={toggleNode}
                            openUrlFor={openUrlFor}
                            currentId={currentId}
                        />
                    ))}
                </ul>
            )}
        </li>
    );
}

/**
 * Vue arbre sur une racine documentaire. Pliable (fermée par défaut) ;
 * chargement paresseux la première fois qu'on la déplie, pour ne pas peser
 * sur les lignes qui n'ont pas d'arborescence multi-niveau.
 */
function SubAssemblyTreeCard({ endpoints, context, openUrlFor, currentId }) {
    // Ouvre la carte d'emblée si l'URL demande ?tree=1 (clic sur le badge
    // multi-niveau dans l'index des lignes de devis / commande).
    const [expanded, setExpanded] = useState(() => {
        try { return new URLSearchParams(window.location.search).get('tree') === '1'; }
        catch { return false; }
    });
    const [data, setData]         = useState(null);
    const [loading, setLoading]   = useState(false);
    const [error, setError]       = useState(null);
    // Jeu d'ids repliés : partagé entre tous les nœuds pour la persistance.
    const [collapsed, setCollapsed] = useState(() => new Set());

    const toggleNode = useCallback((id) => {
        setCollapsed(prev => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id); else next.add(id);
            return next;
        });
    }, []);

    const load = useCallback(async () => {
        if (!endpoints.tree) return;
        setLoading(true); setError(null);
        try {
            const res = await apiFetch(endpoints.tree);
            if (!res.ok) throw new Error('Load failed');
            setData(await res.json());
        } catch (e) {
            setError(e.message);
        } finally {
            setLoading(false);
        }
    }, [endpoints.tree]);

    const onToggleExpand = () => {
        const next = !expanded;
        setExpanded(next);
        if (next && data === null) load();
    };

    // Si la carte est déjà dépliée au premier render (?tree=1), on déclenche
    // le chargement une fois — autrement l'arbre resterait vide.
    useEffect(() => {
        if (expanded && data === null) load();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    // Vue arbre refusée côté serveur sur `sub_assembly_id` / `nomenclature_lines_id` /
    // `generic` : pas de racine documentaire. On n'affiche la carte que là où elle
    // peut rendre quelque chose.
    if (!['quote_lines_id', 'order_lines_id', 'products_id'].includes(context.idType)) {
        return null;
    }
    if (!endpoints.tree) return null;

    const hasNodes = (data?.nodes?.length ?? 0) > 0;

    return (
        <div className="card mb-3">
            <div
                className="card-header d-flex align-items-center justify-content-between"
                style={{ padding: '8px 16px', cursor: 'pointer' }}
                onClick={onToggleExpand}
            >
                <h6 className="mb-0">
                    <i className={`fas fa-chevron-${expanded ? 'down' : 'right'} me-2`} style={{ fontSize: 11 }} />
                    <i className="fas fa-sitemap me-2 text-primary" />
                    {L.tree_title ?? 'Arborescence'}
                    {hasNodes && <span className="badge text-bg-light ms-2" style={{ fontSize: 10 }}>{data.nodes.length}</span>}
                </h6>
                {loading && <i className="fas fa-spinner fa-spin text-secondary" />}
            </div>
            {expanded && (
                <div className="card-body" style={{ padding: '10px 16px' }}>
                    {error && <div className="alert alert-danger py-2">{error}</div>}
                    {!loading && !error && data !== null && !hasNodes && (
                        <div className="text-muted" style={{ fontSize: 13 }}>
                            {L.tree_empty ?? 'Aucun sous-ensemble rattaché à cette ligne.'}
                        </div>
                    )}
                    {!loading && !error && hasNodes && (
                        <ul style={{ padding: 0, margin: 0 }}>
                            {data.nodes.map(node => (
                                <SubAssemblyTreeNode
                                    key={node.id}
                                    node={node}
                                    depth={0}
                                    collapsed={collapsed}
                                    toggleNode={toggleNode}
                                    openUrlFor={openUrlFor}
                                    currentId={currentId}
                                />
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Breadcrumb (drill-down multi-niveau)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Affiche le fil d'ariane document → ligne → sous-ensemble courant. Toujours
 * visible dès qu'au moins deux étapes existent (le document racine étant
 * désormais systématiquement renvoyé par initialDataJson, cela couvre tous les
 * contextes utiles : quote_lines_id, order_lines_id, products_id, sub_assembly_id).
 *
 * Deux formats d'étape :
 *  - `type === 'document'` : URL finale fournie par le serveur (fiche devis /
 *    commande / article), pas un écran task.manage ;
 *  - autre type : URL calculée via `openUrlFor` (task.manage sur ce contexte).
 */
function MultiLevelBreadcrumb({ steps, openUrlFor }) {
    if (!steps || steps.length < 2) return null;
    return (
        <nav aria-label="breadcrumb" style={{ fontSize: 13 }}>
            <ol className="breadcrumb mb-3" style={{ padding: '6px 12px', background: 'var(--bs-tertiary-bg)', borderRadius: 4 }}>
                {steps.map((step, i) => {
                    const label = step.code ? `${step.code} — ${step.label}` : step.label;
                    if (step.is_current) {
                        return (
                            <li key={i} className="breadcrumb-item active" aria-current="page">
                                {label}
                            </li>
                        );
                    }
                    const href = step.type === 'document' ? step.url : openUrlFor(step.type, step.line_id);
                    return (
                        <li key={i} className="breadcrumb-item">
                            <a href={href}>{label}</a>
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// Root component
// ─────────────────────────────────────────────────────────────────────────────

// ─────────────────────────────────────────────────────────────────────────────
// GED modal — monte le FileManager pour l'alias sub-assembly
// ─────────────────────────────────────────────────────────────────────────────

const LazyFileManager = React.lazy(() => import('./files/FileManager.jsx'));

function SubAssemblyFilesModal({ open, subAssembly, filesConfig, canEdit, onClose }) {
    if (!open || !subAssembly || !filesConfig) return null;
    // Le FileManager lit `target.type` (alias du FileableRegistry) côté
    // files/api.js. L'ancienne clé `alias` partait en undefined dans la
    // requête `fileable_type` → 404 sur la GED du sous-ensemble.
    const target = { type: 'sub-assembly', id: subAssembly.id };
    const titleLabel = subAssembly.code
        ? `${subAssembly.code} — ${subAssembly.label ?? ''}`
        : (subAssembly.label ?? `#${subAssembly.id}`);
    return (
        <Modal
            onClose={onClose}
            title={<>{L.files_of ?? 'Documents de'} {titleLabel}</>}
            icon="fas fa-paperclip"
            size="xl"
            scrollable
            zIndex={1055}
            footer={(
                <>
                    <button type="button" className="btn btn-secondary btn-sm" onClick={onClose}>{L.close ?? 'Fermer'}</button>
                </>
            )}
        >
            <React.Suspense fallback={<div className="text-center py-3"><i className="fas fa-spinner fa-spin" /></div>}>
                <LazyFileManager
                    endpoints={filesConfig.endpoints}
                    target={target}
                    roles={filesConfig.roles}
                    accept={filesConfig.accept}
                    trans={filesConfig.trans}
                    canEdit={canEdit}
                />
            </React.Suspense>
        </Modal>
    );
}

export default function TaskManagePage({ context, endpoints, trans = {}, filesConfig = null }) {
    L = trans?.ui ?? {};
    setRoutingTexts(L);
    LD = { ...(trans?.lines ?? {}), no_task: L.no_task_sub_assembly ?? trans?.lines?.no_task };
    const [line, setLine]               = useState(null);
    const [techCutTasks, setTechCutTasks] = useState([]);
    const [bomTasks, setBomTasks]         = useState([]);
    const [subAssemblies, setSubAssemblies] = useState([]);
    const [breadcrumb, setBreadcrumb]   = useState([]);
    const [selectData, setSelectData]     = useState({});
    const [loading, setLoading]           = useState(true);
    const [error, setError]               = useState(null);

    // Construit l'URL d'un écran `task.manage` en remplaçant les placeholders
    // du modèle fourni par le Blade. L'id_page est constant sur toute la session
    // (racine documentaire) — même devis / commande / article.
    const openUrlFor = useCallback((type, lineId) => (
        endpoints.task_manage_url
            ? endpoints.task_manage_url.replace('__TYPE__', type).replace('__LINE__', String(lineId))
            : null
    ), [endpoints.task_manage_url]);

    // Sous-ensembles dépliés (détail sous la ligne, chargé au premier dépliage).
    const [expandedSa, setExpandedSa] = useState(() => new Set());
    const toggleExpandSa = useCallback((id) => {
        setExpandedSa(prev => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id); else next.add(id);
            return next;
        });
    }, []);

    const [drawerOpen, setDrawerOpen]   = useState(false);
    const [drawerType, setDrawerType]   = useState(null);
    const [editingItem, setEditingItem] = useState(null);

    const [csvModalOpen, setCsvModalOpen]   = useState(false);
    // GED d'un sous-ensemble : le SA cliqué, null = modal fermée.
    const [filesSubAssembly, setFilesSubAssembly] = useState(null);
    const [nomenclatureLoading, setNomenclatureLoading] = useState(false);

    const canEdit = context.statu === 1 || context.idType === 'nomenclature_lines_id';

    // Liens entre opérations et quantité par opération : gammes de ligne de devis,
    // de ligne de commande et d'article (un article n'a pas de lot : pas de Qté).
    const [links, setLinks] = useState({});
    const showLinks = !!endpoints.task_dependencies
        && ['quote_lines_id', 'order_lines_id', 'products_id', 'sub_assembly_id'].includes(context.idType);
    const showQty = !!endpoints.task_planned_qty
        && ['quote_lines_id', 'order_lines_id'].includes(context.idType);

    // L'écran de suivi opérateur n'existe que pour les tâches rattachées à une
    // ligne de commande : un devis n'a ni pointage ni déclaration de quantité.
    const statuUrlFor = (taskId) => (
        context.idType === 'order_lines_id' && endpoints.task_statu
            ? endpoints.task_statu.replace('__ID__', taskId)
            : null
    );

    // ── Initial data fetch ──────────────────────────────────────────────────

    useEffect(() => {
        const fetchAll = async () => {
            try {
                const [dataRes, selectRes] = await Promise.all([
                    apiFetch(endpoints.initial_data),
                    apiFetch(endpoints.select_data),
                ]);
                if (!dataRes.ok || !selectRes.ok) throw new Error((L.load_failed ?? 'Chargement échoué'));
                const [data, selects] = await Promise.all([dataRes.json(), selectRes.json()]);
                setLine(data.line);
                setTechCutTasks(data.tasks.technical_cut ?? []);
                setBomTasks(data.tasks.bom ?? []);
                setSubAssemblies(data.sub_assemblies ?? []);
                setBreadcrumb(data.breadcrumb ?? []);
                setLinks(data.dependencies ?? {});
                setSelectData(selects);
            } catch (e) {
                setError(e.message);
            } finally {
                setLoading(false);
            }
        };
        fetchAll();
    }, []);

    // ── Drawer helpers ──────────────────────────────────────────────────────

    const openCreate = useCallback((type) => {
        setDrawerType(type);
        setEditingItem(null);
        setDrawerOpen(true);
    }, []);

    const openEdit = useCallback((type, item) => {
        setDrawerType(type);
        setEditingItem(item);
        setDrawerOpen(true);
    }, []);

    const closeDrawer = useCallback(() => setDrawerOpen(false), []);

    // ── Task CRUD ───────────────────────────────────────────────────────────

    const handleTaskSaved = useCallback((task, isEdit) => {
        if (!task) return;
        const isTechCut = [1, 7].includes(task.type);
        const setter = isTechCut ? setTechCutTasks : setBomTasks;
        setter(prev => {
            if (isEdit) return prev.map(t => t.id === task.id ? task : t).sort((a, b) => a.ordre - b.ordre);
            return [...prev, task].sort((a, b) => a.ordre - b.ordre);
        });
    }, []);

    const handleTaskDelete = useCallback(async (id) => {
        if (!window.confirm((L.confirm_delete_task ?? 'Supprimer cette tâche ?'))) return;
        await apiFetch(endpoints.task_destroy.replace('__ID__', id), { method: 'DELETE' });
        setTechCutTasks(prev => prev.filter(t => t.id !== id));
        setBomTasks(prev => prev.filter(t => t.id !== id));
    }, [endpoints]);

    const handleTaskDuplicate = useCallback(async (id) => {
        const res  = await apiFetch(endpoints.task_duplicate.replace('__ID__', id), { method: 'POST' });
        const data = await res.json();
        if (res.ok && data.task) handleTaskSaved(data.task, false);
    }, [endpoints, handleTaskSaved]);

    // ── Liens et quantité par opération ─────────────────────────────────────

    const refreshLinks = useCallback(async () => {
        if (!showLinks) return;
        const res = await apiFetch(endpoints.initial_data);
        if (!res.ok) return;
        const data = await res.json();
        setLinks(data.dependencies ?? {});
    }, [endpoints, showLinks]);

    const handleSaveLinks = useCallback(async (taskId, notation) => {
        const res  = await apiFetch(endpoints.task_dependencies.replace('__ID__', taskId), {
            method: 'PUT', body: JSON.stringify({ notation }),
        });
        const data = await res.json();
        if (!res.ok) return { ok: false, error: data.errors?.links?.[0] ?? data.message ?? (L.error ?? 'Erreur') };
        setLinks(Object.fromEntries((data.routing ?? []).map(r => [r.id, r])));
        return { ok: true };
    }, [endpoints]);

    const handleSavePlannedQty = useCallback(async (taskId, value) => {
        const res  = await apiFetch(endpoints.task_planned_qty.replace('__ID__', taskId), {
            method: 'PATCH', body: JSON.stringify({ planned_qty: value }),
        });
        const data = await res.json();
        if (!res.ok) return { ok: false, error: data.errors?.planned_qty?.[0] ?? data.message ?? (L.error ?? 'Erreur') };
        setTechCutTasks(prev => prev.map(t => t.id === taskId ? data.task : t));
        return { ok: true };
    }, [endpoints]);

    // Une opération ajoutée, supprimée, dupliquée ou renumérotée change les liens
    // implicites (« après 20 ») : on relit les liens de la gamme.
    const routingKey = techCutTasks.map(t => `${t.id}:${t.ordre}`).join(',');
    const linksKey   = useRef(null);
    useEffect(() => {
        if (loading) return;
        if (linksKey.current === null) { linksKey.current = routingKey; return; }
        if (linksKey.current !== routingKey) {
            linksKey.current = routingKey;
            refreshLinks();
        }
    }, [routingKey, loading, refreshLinks]);

    // ── SubAssembly CRUD ────────────────────────────────────────────────────

    const handleSubAssemblySaved = useCallback((sa, isEdit) => {
        if (!sa) return;
        setSubAssemblies(prev => {
            if (isEdit) return prev.map(s => s.id === sa.id ? sa : s).sort((a, b) => a.ordre - b.ordre);
            return [...prev, sa].sort((a, b) => a.ordre - b.ordre);
        });
    }, []);

    const handleSubAssemblyDelete = useCallback(async (id) => {
        if (!window.confirm((L.confirm_delete_sub_assembly ?? 'Supprimer ce sous-ensemble ?'))) return;
        await apiFetch(endpoints.subassembly_destroy.replace('__ID__', id), { method: 'DELETE' });
        setSubAssemblies(prev => prev.filter(s => s.id !== id));
    }, [endpoints]);

    const handleSubAssemblyDuplicate = useCallback(async (id) => {
        const res  = await apiFetch(endpoints.subassembly_duplicate.replace('__ID__', id), { method: 'POST' });
        const data = await res.json();
        if (res.ok && data.sub_assembly) handleSubAssemblySaved(data.sub_assembly, false);
    }, [endpoints, handleSubAssemblySaved]);

    // ── Apply nomenclature ──────────────────────────────────────────────────

    const handleApplyNomenclature = useCallback(async (tplId) => {
        if (!window.confirm((L.confirm_apply_template ?? 'Ajouter toutes les opérations de ce modèle à la gamme ?'))) return;
        setNomenclatureLoading(true);
        const url = endpoints.apply_nomenclature.replace('__TPL_ID__', tplId);
        const res  = await apiFetch(url, { method: 'POST' });
        const data = await res.json();
        if (res.ok) {
            setTechCutTasks(data.technical_cut ?? []);
            setBomTasks(data.bom ?? []);
        }
        setNomenclatureLoading(false);
    }, [endpoints]);

    // ── CSV import callback ─────────────────────────────────────────────────

    const handleCsvImported = useCallback((data) => {
        setBomTasks(data.bom ?? []);
        if (data.technical_cut) setTechCutTasks(data.technical_cut);
        // Des lignes rejetées : la fenêtre reste ouverte pour qu'on les lise.
        if (!data.errors?.length) setCsvModalOpen(false);
    }, []);

    // ── Drawer title ────────────────────────────────────────────────────────

    const drawerTitle = {
        [DRAWER.TECHCUT]:    editingItem ? (L.edit_operation ?? 'Modifier l\'opération') : (L.new_operation ?? 'Nouvelle opération'),
        [DRAWER.BOM]:        editingItem ? (L.edit_component ?? 'Modifier le composant') : (L.new_component ?? 'Nouveau composant'),
        [DRAWER.SUBASSEMBLY]: editingItem ? (L.edit_sub_assembly ?? 'Modifier le sous-ensemble') : (L.new_sub_assembly ?? 'Nouveau sous-ensemble'),
    }[drawerType] ?? '';

    // ── Render ──────────────────────────────────────────────────────────────

    if (loading) {
        return (
            <div className="text-center py-5">
                <i className="fas fa-spinner fa-spin fa-2x text-secondary" />
                <p className="mt-2 text-muted">{L.loading_routing ?? 'Chargement de la gamme…'}</p>
            </div>
        );
    }
    if (error) {
        return <div className="alert alert-danger">{error}</div>;
    }

    const currency = context.currency || '€';

    // Nœud courant pour surligner dans l'arbre : seulement en contexte sub_assembly_id,
    // là où la navigation nous a positionnés sur un nœud précis.
    const currentId = context.idType === 'sub_assembly_id' ? context.idLine : null;

    // Arborescence : utile seulement si un sous-ensemble en contient d'autres.
    // `?tree=1` (badge multi-niveau de l'index des lignes) l'affiche toujours.
    const hasNestedSubAssemblies = subAssemblies.some(sa => (sa.sub_assembly_count ?? 0) > 0);
    const openTreeOnLoad = (() => {
        try { return new URLSearchParams(window.location.search).get('tree') === '1'; }
        catch { return false; }
    })();

    return (
        <div>
            <MultiLevelBreadcrumb steps={breadcrumb} openUrlFor={openUrlFor} />

            <ContextHeader line={line} isLocked={!canEdit} />

            <DrawerTabs
                drawerOpen={drawerOpen}
                drawerType={drawerType}
                canEdit={canEdit}
                hideSubAssembly={context.idType === 'nomenclature_lines_id'}
                onOpen={openCreate}
            />

            {/* ── Gamme opératoire (TechCut) ── */}
            <SectionCard
                title={L.routing ?? 'Gamme opératoire'}
                icon="fas fa-cogs"
                colorClass="text-primary"
            >
                {techCutTasks.length === 0 ? (
                    <div className="text-center text-muted py-4" style={{ fontSize: 13 }}>
                        <i className="fas fa-tools mb-2" style={{ fontSize: 24 }} /><br />
                        {L.no_operation ?? 'Aucune opération.'} {canEdit && (L.no_operation_help ?? 'Cliquez sur "+ Opération" pour commencer.')}
                    </div>
                ) : (
                    <div className="table-responsive">
                        <table className="table table-sm table-hover mb-0" style={{ fontSize: 13 }}>
                            <thead className="table-light">
                                <tr>
                                    <th style={{ width: 40 }}>N°</th>
                                    {showLinks && (
                                        <th style={{ width: 130 }} title={L.links_title ?? 'Opérations amont : 20FD;30FD · 20DD+2h · 20DD+10pc;20FF+10pc — vide = après la précédente'}>{L.links ?? 'Liens'}</th>
                                    )}
                                    <th style={{ width: 90 }}>{L.service ?? 'Service'}</th>
                                    <th>{L.label ?? 'Libellé'}</th>
                                    <th style={{ width: 70, textAlign: 'right' }}>{L.tool ?? 'Outil'}</th>
                                    <th style={{ width: 60, textAlign: 'right' }}>{L.setup_short ?? 'Régl.'}</th>
                                    <th style={{ width: 60, textAlign: 'right' }}>{L.unit_short ?? 'Unit.'}</th>
                                    {showQty && (
                                        <th style={{ width: 60, textAlign: 'right' }} title={L.planned_qty_title ?? 'Quantité traitée par l\'opération — vide = quantité de la ligne'}>{L.qty ?? 'Qté'}</th>
                                    )}
                                    <th style={{ width: 90 }}>{L.status ?? 'Statut'}</th>
                                    <th style={{ width: 80 }}>{L.progress ?? 'Avance'}</th>
                                    <th style={{ width: 80, textAlign: 'right' }}>{L.cost ?? 'Coût'}</th>
                                    <th style={{ width: 60, textAlign: 'right' }}>{L.margin ?? 'Marge'}</th>
                                    <th style={{ width: 80, textAlign: 'right' }}>{L.price ?? 'Prix'}</th>
                                    {context.idType !== 'quote_lines_id' && <th style={{ width: 80 }}>{L.planned_end ?? 'Fin prév.'}</th>}
                                    {context.idType === 'quote_lines_id' && <th />}
                                    {canEdit && <th style={{ width: 40 }} />}
                                </tr>
                            </thead>
                            <tbody>
                                {techCutTasks.map(task => (
                                    <TaskRow key={task.id} task={task} canEdit={canEdit} currency={currency}
                                             isBOM={false}
                                             links={links[task.id]} showLinks={showLinks} onSaveLinks={handleSaveLinks}
                                             showQty={showQty} lineQty={line?.qty} onSaveQty={handleSavePlannedQty}
                                             showDates={context.idType !== 'quote_lines_id'}
                                             statuUrl={statuUrlFor(task.id)}
                                             onEdit={t => openEdit(DRAWER.TECHCUT, t)}
                                             onDelete={handleTaskDelete}
                                             onDuplicate={handleTaskDuplicate} />
                                ))}
                            </tbody>
                            <SectionTotals items={techCutTasks} currency={currency} isBOM={false} canEdit={canEdit}
                                           showLinks={showLinks} showQty={showQty} />
                        </table>
                    </div>
                )}
            </SectionCard>

            {/* ── Nomenclature matières (BOM) ── */}
            <SectionCard
                title={L.bom ?? 'Nomenclature matières'}
                icon="fas fa-list-alt"
                colorClass="text-success"
                extra={canEdit && (
                    <button className="btn btn-sm btn-outline-success" onClick={() => setCsvModalOpen(true)}>
                        <i className="fas fa-file-import me-1" />{L.csv_excel ?? 'CSV / Excel'}
                    </button>
                )}
            >
                {bomTasks.length === 0 ? (
                    <div className="text-center text-muted py-4" style={{ fontSize: 13 }}>
                        <i className="fas fa-boxes mb-2" style={{ fontSize: 24 }} /><br />
                        {L.no_component ?? 'Aucun composant.'} {canEdit && (L.no_component_help ?? 'Ajoutez des matières ou importez un CSV.')}
                    </div>
                ) : (
                    <div className="table-responsive">
                        <table className="table table-sm table-hover mb-0" style={{ fontSize: 13 }}>
                            <thead className="table-light">
                                <tr>
                                    <th style={{ width: 40 }}>N°</th>
                                    <th style={{ width: 90 }}>{L.service ?? 'Service'}</th>
                                    <th>{L.label ?? 'Libellé'}</th>
                                    <th style={{ width: 90 }}>{L.component ?? 'Composant'}</th>
                                    <th style={{ width: 60, textAlign: 'right' }}>{L.qty ?? 'Qté'}</th>
                                    <th style={{ width: 80, textAlign: 'right' }}>{L.cost ?? 'Coût'}</th>
                                    <th style={{ width: 60, textAlign: 'right' }}>{L.margin ?? 'Marge'}</th>
                                    <th style={{ width: 80, textAlign: 'right' }}>{L.price ?? 'Prix'}</th>
                                    <th />
                                    {canEdit && <th style={{ width: 40 }} />}
                                </tr>
                            </thead>
                            <tbody>
                                {bomTasks.map(task => (
                                    <TaskRow key={task.id} task={task} canEdit={canEdit} currency={currency}
                                             isBOM={true}
                                             statuUrl={statuUrlFor(task.id)}
                                             onEdit={t => openEdit(DRAWER.BOM, t)}
                                             onDelete={handleTaskDelete}
                                             onDuplicate={handleTaskDuplicate} />
                                ))}
                            </tbody>
                            <SectionTotals items={bomTasks} currency={currency} isBOM={true} canEdit={canEdit} />
                        </table>
                    </div>
                )}
            </SectionCard>

            {/* ── Sous-ensembles ── */}
            {context.idType !== 'nomenclature_lines_id' && (
                <SectionCard
                    title={L.sub_assemblies ?? 'Sous-ensembles'}
                    icon="fas fa-cubes"
                    colorClass="text-warning"
                >
                    {subAssemblies.length === 0 ? (
                        <div className="text-center text-muted py-4" style={{ fontSize: 13 }}>
                            <i className="fas fa-cube mb-2" style={{ fontSize: 24 }} /><br />
                            {L.no_sub_assembly ?? 'Aucun sous-ensemble.'} {canEdit && (L.no_sub_assembly_help ?? 'Ajoutez un assemblage enfant.')}
                        </div>
                    ) : (
                        <div className="table-responsive">
                            <table className="table table-sm table-hover mb-0" style={{ fontSize: 13 }}>
                                <thead className="table-light">
                                    <tr>
                                        <th style={{ width: 40, whiteSpace: 'nowrap' }}>
                                            {endpoints.subassembly_detail && (
                                                <ExpandToggle all
                                                    expanded={subAssemblies.every(sa => expandedSa.has(sa.id))}
                                                    onClick={() => setExpandedSa(prev => (
                                                        subAssemblies.every(sa => prev.has(sa.id))
                                                            ? new Set()
                                                            : new Set(subAssemblies.map(sa => sa.id))
                                                    ))}
                                                    L={LD} />
                                            )}
                                            N°
                                        </th>
                                        <th style={{ width: 90 }}>{L.code ?? 'Code'}</th>
                                        <th>{L.label ?? 'Libellé'}</th>
                                        <th style={{ width: 60, textAlign: 'right' }}>{L.qty ?? 'Qté'}</th>
                                        <th style={{ width: 80, textAlign: 'right' }}>P.U.</th>
                                        <th style={{ width: 80, textAlign: 'right' }}>{L.total ?? 'Total'}</th>
                                        {/* Colonne actions : toujours présente — porte le bouton
                                            « Ouvrir » (drill-down) même en lecture seule. */}
                                        <th style={{ width: 80 }} />
                                    </tr>
                                </thead>
                                <tbody>
                                    {subAssemblies.map(sa => (
                                        <React.Fragment key={sa.id}>
                                            <SubAssemblyRow sa={sa} canEdit={canEdit} currency={currency}
                                                            openUrl={openUrlFor('sub_assembly_id', sa.id)}
                                                            onEdit={s => openEdit(DRAWER.SUBASSEMBLY, s)}
                                                            onDelete={handleSubAssemblyDelete}
                                                            onDuplicate={handleSubAssemblyDuplicate}
                                                            onOpenFiles={filesConfig ? (s => setFilesSubAssembly(s)) : null}
                                                            expanded={expandedSa.has(sa.id)}
                                                            onToggleExpand={endpoints.subassembly_detail ? toggleExpandSa : null} />
                                            {expandedSa.has(sa.id) && (
                                                <LineExpandedRow line={{ id: sa.id }} colSpan={7}
                                                                 endpoint={endpoints.subassembly_detail} L={LD} />
                                            )}
                                        </React.Fragment>
                                    ))}
                                </tbody>
                                <SectionTotals items={subAssemblies} currency={currency} isSubAssembly={true} canEdit={canEdit} />
                            </table>
                        </div>
                    )}
                </SectionCard>
            )}

            {/* ── Arborescence complète : en bas, et seulement quand un sous-ensemble
                   en contient d'autres (sinon elle répète la carte Sous-ensembles). ── */}
            {(hasNestedSubAssemblies || openTreeOnLoad) && (
                <SubAssemblyTreeCard
                    endpoints={endpoints}
                    context={context}
                    openUrlFor={openUrlFor}
                    currentId={currentId}
                />
            )}

            {/* ── Modèles standards ── */}
            <NomenclatureTemplatesCard
                templates={selectData.nomenclatures}
                canEdit={canEdit}
                onApply={handleApplyNomenclature}
                loading={nomenclatureLoading}
            />

            {/* ── Drawer ── */}
            <Drawer open={drawerOpen} title={drawerTitle} onClose={closeDrawer}>
                {drawerType === DRAWER.TECHCUT && (
                    <TechCutForm
                        editingItem={editingItem}
                        selectData={selectData}
                        endpoints={endpoints}
                        context={context}
                        // Coût par pièce traitée : le réglage se répartit sur la quantité
                        // propre de l'opération quand elle est saisie.
                        lineQty={editingItem?.planned_qty ?? line?.qty ?? 1}
                        onSaved={handleTaskSaved}
                        onClose={closeDrawer}
                    />
                )}
                {drawerType === DRAWER.BOM && (
                    <BOMForm
                        editingItem={editingItem}
                        selectData={selectData}
                        endpoints={endpoints}
                        context={context}
                        lineQty={line?.qty ?? 1}
                        onSaved={handleTaskSaved}
                        onClose={closeDrawer}
                    />
                )}
                {drawerType === DRAWER.SUBASSEMBLY && (
                    <SubAssemblyForm
                        editingItem={editingItem}
                        selectData={selectData}
                        endpoints={endpoints}
                        context={context}
                        onSaved={handleSubAssemblySaved}
                        onClose={closeDrawer}
                    />
                )}
            </Drawer>

            {/* ── CSV Modal ── */}
            <CsvImportModal
                open={csvModalOpen}
                endpoint={endpoints.import_csv}
                onImported={handleCsvImported}
                onClose={() => setCsvModalOpen(false)}
            />

            {/* ── GED Modal (sous-ensemble) ── */}
            <SubAssemblyFilesModal
                open={!!filesSubAssembly}
                subAssembly={filesSubAssembly}
                filesConfig={filesConfig}
                canEdit={canEdit}
                onClose={() => setFilesSubAssembly(null)}
            />
        </div>
    );
}
