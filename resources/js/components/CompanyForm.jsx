import React, { useState } from 'react';
import GuideHelp from './GuideHelp';
import CompanyRegistrySearch from './company/CompanyRegistrySearch';
import { applyRegistryResult } from '../lib/companyRegistry';
import { fmt } from '../lib/i18n.js';

// Textes de l'écran (resources/lang/*/crm_ui.php), posés par le composant principal
// avant le rendu de ses enfants ; repli sur le texte français.
let L = {};

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function apiFetch(url, body) {
    const res = await fetch(url, {
        method: 'POST',
        headers: {
            'Accept':       'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify(body),
    });
    const json = await res.json().catch(() => ({}));
    if (!res.ok) throw { ...json, status: res.status };
    return json;
}

// ---------------------------------------------------------------------------
// Toggle Switch (Bootstrap 4 form-switch)
// ---------------------------------------------------------------------------

function Toggle({ id, checked, onChange, label }) {
    return (
        <div className="form-check form-switch">
            <input
                type="checkbox"
                className="form-check-input"
                id={id}
                checked={!!checked}
                onChange={e => onChange(e.target.checked)}
            />
            <label className="form-check-label" htmlFor={id}>{label}</label>
        </div>
    );
}

// ---------------------------------------------------------------------------
// Field components
// ---------------------------------------------------------------------------

function Field({ label, children, error }) {
    return (
        <div className="mb-3">
            {label && <label className="mb-1">{label}</label>}
            {children}
            {error && <span className="text-danger small">{error}</span>}
        </div>
    );
}

function InputGroup({ icon, children }) {
    return (
        <div className="input-group">
            <span className="input-group-text"><i className={`fas ${icon}`} /></span>
            {children}
        </div>
    );
}

// ---------------------------------------------------------------------------
// Section Cards
// ---------------------------------------------------------------------------

function Card({ title, theme, children }) {
    return (
        <div className={`card card-${theme ?? 'primary'} mb-3`}>
            {title && (
                <div className="card-header">
                    <h3 className="card-title">{title}</h3>
                </div>
            )}
            <div className="card-body">{children}</div>
        </div>
    );
}

// ---------------------------------------------------------------------------
// Main component
// ---------------------------------------------------------------------------

export default function CompanyForm({ company: initial, users, vatRegimes = [], paymentOptions = { conditions: [], methods: [] }, endpoint, pdpLookupUrl, registryUrl, trans }) {
    L = trans?.ui ?? {};
    const [form, setForm]       = useState({ ...initial });
    const [errors, setErrors]   = useState({});
    const [saving, setSaving]   = useState(false);
    const [success, setSuccess] = useState(null);
    const [warning, setWarning] = useState(null);
    const [error, setError]     = useState(null);
    const [pdpLookup, setPdpLookup] = useState({ status: 'idle', message: '' });
    const [registryPick, setRegistryPick] = useState(null);
    const rt = trans.registry ?? {};

    const set = (field) => (value) => {
        setForm(f => ({ ...f, [field]: value }));
        setErrors(e => { const n = { ...e }; delete n[field]; return n; });
    };

    const setVal = (field) => (e) => set(field)(e.target.value);

    const normalizeForm = (data) => {
        const nullableFields = [
            'civility', 'last_name', 'website', 'fbsite', 'twittersite', 'lkdsite',
            'siren', 'naf_code', 'intra_community_vat',
            'vat_regime_id', 'vat_attestation_ref', 'vat_attestation_valid_until',
            'electronic_address', 'electronic_address_scheme',
            'discount', 'tolerance_days',
            'account_general_customer', 'account_auxiliary_customer',
            'account_general_supplier', 'account_auxiliary_supplier', 'supplier_account_code',
            'latitude', 'longitude', 'comment', 'barcode_value',
            'credit_limit',
            'accounting_payment_conditions_id', 'accounting_payment_methods_id',
        ];
        const result = { ...data };
        nullableFields.forEach(f => {
            if (result[f] === '' || result[f] === undefined) result[f] = null;
        });
        // Ces champs sont validés comme nullable|string côté Laravel :
        // s'ils arrivent de PHP comme integer, on les force en string.
        ['account_general_customer', 'account_auxiliary_customer',
         'account_general_supplier', 'account_auxiliary_supplier'].forEach(f => {
            if (result[f] !== null) result[f] = String(result[f]);
        });
        return result;
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSaving(true);
        setSuccess(null);
        setWarning(null);
        setError(null);
        setErrors({});
        try {
            const res = await apiFetch(endpoint, normalizeForm(form));
            setSuccess(trans.save_success);
            if (res.warning) setWarning(res.warning);
        } catch (err) {
            // Sans ce message, un refus hors validation (403, 419, 500…)
            // laissait croire que l'enregistrement avait eu lieu.
            if (err.errors) {
                setErrors(err.errors);
                setError(fmt(L.save_refused ?? 'Enregistrement refusé : :errors', { errors: Object.values(err.errors).flat().join(' ') }));
            } else if (err.status === 419) {
                setError((L.session_expired ?? 'Session expirée : rechargez la page puis enregistrez à nouveau.'));
            } else {
                setError(fmt(L.save_failed ?? 'Enregistrement impossible (:status):message.', {
                    status: err.status ?? (L.save_failed_network ?? 'réseau'),
                    message: err.message ? ' : ' + err.message : '',
                }));
            }
        } finally {
            setSaving(false);
        }
    };

    const isIndividual = parseInt(form.client_type, 10) === 2;

    // Consultation de l'annuaire PDP (BT-49). Fetch direct : endpoint GET
    // avec ?siren=…, sans CSRF ni JSON body — pas d'apiFetch.
    const handlePdpLookup = async () => {
        const siren = (form.siren ?? '').trim();
        if (!siren) {
            setPdpLookup({ status: 'error', message: (L.siren_first ?? 'Renseignez d’abord le SIREN.') });
            return;
        }

        setPdpLookup({ status: 'busy', message: (L.directory_lookup ?? 'Consultation de l’annuaire…') });

        try {
            const res  = await fetch(`${pdpLookupUrl}?siren=${encodeURIComponent(siren)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const data = await res.json().catch(() => ({}));

            if (!res.ok) {
                setPdpLookup({ status: 'error', message: data.message ?? (L.directory_failed ?? 'Consultation impossible.') });
                return;
            }

            const active = (data.entries ?? []).filter(e => e.is_active);
            if (!active.length) {
                setPdpLookup({
                    status: 'warning',
                    message: L.directory_not_registered ?? 'Ce client n’est pas encore inscrit à l’annuaire : demandez-lui son adresse.',
                });
                return;
            }

            // L'adresse est stockée sans son préfixe d'annuaire, porté à part
            // par le champ « Annuaire ».
            set('electronic_address')(active[0].identifier.replace(/^\d{4}:/, ''));
            setPdpLookup({
                status: 'success',
                message: active.length > 1
                    ? fmt(L.addresses_found ?? ':count adresses trouvées, la première est reprise (:name).', { count: active.length, name: active[0].name ?? '' })
                    : (active[0].name
                        ? fmt(L.address_found_named ?? 'Adresse trouvée — :name.', { name: active[0].name })
                        : (L.address_found ?? 'Adresse trouvée.')),
            });
        } catch {
            setPdpLookup({ status: 'error', message: (L.network_error ?? 'Erreur réseau.') });
        }
    };

    const pdpLookupClass = {
        idle:    'text-muted',
        busy:    'text-muted',
        success: 'text-success',
        warning: 'text-warning',
        error:   'text-danger',
    }[pdpLookup.status];

    return (
        <form onSubmit={handleSubmit}>

            {/* Feedback */}
            {success && (
                <div className="alert alert-success alert-dismissible">
                    <button type="button" onClick={() => setSuccess(null)} aria-label="Close" className="btn-close float-end"></button>
                    <i className="fas fa-check-circle me-1" />{success}
                </div>
            )}
            {warning && (
                <div className="alert alert-warning alert-dismissible">
                    <button type="button" onClick={() => setWarning(null)} aria-label="Close" className="btn-close float-end"></button>
                    <i className="fas fa-exclamation-triangle me-1" />{warning}
                </div>
            )}
            {error && (
                <div className="alert alert-danger alert-dismissible">
                    <button type="button" onClick={() => setError(null)} aria-label="Close" className="btn-close float-end"></button>
                    <i className="fas fa-times-circle me-1" />{error}
                </div>
            )}

            {/* General info */}
            <Card title={trans.general_information} theme="primary">
                <div className="row">
                    <div className="col-md-1">
                        <div className="text-muted">
                            <small>{trans.external_id}</small>
                            <b className="d-block">{form.code}</b>
                        </div>
                    </div>

                    <div className="col-md-2 d-flex align-items-center">
                        <Toggle
                            id="active"
                            checked={form.active}
                            onChange={set('active')}
                            label={trans.active}
                        />
                    </div>

                    {!isIndividual ? (
                        <div className="col-md-4">
                            <Field label={trans.name_company} error={errors.label?.[0]}>
                                <InputGroup icon="fa-building">
                                    <input
                                        type="text"
                                        className={`form-control ${errors.label ? 'is-invalid' : ''}`}
                                        value={form.label ?? ''}
                                        onChange={setVal('label')}
                                        placeholder={trans.name_company}
                                    />
                                </InputGroup>
                            </Field>
                        </div>
                    ) : (
                        <>
                            <div className="col-md-2">
                                <Field label={trans.civility} error={errors.civility?.[0]}>
                                    <input
                                        type="text"
                                        className="form-control"
                                        value={form.civility ?? ''}
                                        onChange={setVal('civility')}
                                        placeholder={trans.civility}
                                    />
                                </Field>
                            </div>
                            <div className="col-md-2">
                                <Field label={trans.first_name} error={errors.label?.[0]}>
                                    <input
                                        type="text"
                                        className="form-control"
                                        value={form.label ?? ''}
                                        onChange={setVal('label')}
                                        placeholder={trans.first_name}
                                    />
                                </Field>
                            </div>
                            <div className="col-md-2">
                                <Field label={trans.contact_name} error={errors.last_name?.[0]}>
                                    <input
                                        type="text"
                                        className="form-control"
                                        value={form.last_name ?? ''}
                                        onChange={setVal('last_name')}
                                        placeholder={trans.contact_name}
                                    />
                                </Field>
                            </div>
                        </>
                    )}

                    <div className="col-md-3">
                        <Field label={trans.user_management} error={errors.user_id?.[0]}>
                            <InputGroup icon="fa-user">
                                <select
                                    className={`form-select ${errors.user_id ? 'is-invalid' : ''}`}
                                    value={form.user_id ?? ''}
                                    onChange={setVal('user_id')}
                                >
                                    <option value="">{trans.select_user}</option>
                                    {users.map(u => (
                                        <option key={u.id} value={u.id}>{u.name}</option>
                                    ))}
                                </select>
                            </InputGroup>
                        </Field>
                    </div>
                </div>
            </Card>

            {/* Social links */}
            <Card title={trans.site_link} theme="secondary">
                <div className="row">
                    {[
                        { field: 'website',     icon: 'fa-globe',           placeholder: 'Website' },
                        { field: 'fbsite',      icon: 'fa-facebook-square', placeholder: 'Facebook' },
                        { field: 'twittersite', icon: 'fa-twitter-square',  placeholder: 'X / Twitter' },
                        { field: 'lkdsite',     icon: 'fa-linkedin',        placeholder: 'LinkedIn' },
                    ].map(({ field, icon, placeholder }) => (
                        <div key={field} className="col-md-3">
                            <div className="mb-3">
                                <InputGroup icon={icon}>
                                    <input
                                        type="text"
                                        className="form-control"
                                        value={form[field] ?? ''}
                                        onChange={setVal(field)}
                                        placeholder={placeholder}
                                    />
                                </InputGroup>
                                {form[field] && (
                                    <a href={form[field]} target="_blank" rel="noopener noreferrer" className="text-muted small mt-1 d-inline-block">
                                        <i className={`fab ${icon} fa-lg`} />
                                    </a>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            </Card>

            {/* Administrative info */}
            <Card title={trans.administrative_information} theme="warning">
                {registryUrl && !isIndividual && (
                    <>
                        <CompanyRegistrySearch
                            url={registryUrl}
                            trans={rt}
                            initialQuery={form.siren ?? ''}
                            onSelect={r => {
                                setForm(f => applyRegistryResult(f, r));
                                setRegistryPick(r);
                            }}
                        />
                        {registryPick && (
                            <div className={`alert ${registryPick.active ? 'alert-info' : 'alert-warning'} py-2 small`}>
                                {!registryPick.active && <div className="fw-bold">{rt.closed_warning}</div>}
                                {rt.filled_form} {registryPick.intra_community_vat && rt.vat_hint}
                            </div>
                        )}
                    </>
                )}
                <div className="row">
                    <div className="col-md-4">
                        <Field error={errors.siren?.[0]}>
                            <input
                                type="text"
                                className="form-control"
                                value={form.siren ?? ''}
                                onChange={setVal('siren')}
                                placeholder={trans.reg_number}
                                disabled={isIndividual}
                            />
                        </Field>
                    </div>
                    <div className="col-md-4">
                        <Field error={errors.naf_code?.[0]}>
                            <input
                                type="text"
                                className="form-control"
                                value={form.naf_code ?? ''}
                                onChange={setVal('naf_code')}
                                placeholder={trans.naf_code}
                                disabled={isIndividual}
                            />
                        </Field>
                    </div>
                    <div className="col-md-4">
                        <Field error={errors.intra_community_vat?.[0]}>
                            <input
                                type="text"
                                className="form-control"
                                value={form.intra_community_vat ?? ''}
                                onChange={setVal('intra_community_vat')}
                                placeholder={trans.vat_number}
                                disabled={isIndividual}
                            />
                        </Field>
                    </div>
                </div>
            </Card>

            {/* Régime de TVA du tiers : axe de la matrice (régime × nature).
                FRANCHISE = achat en franchise sur attestation (art. 275 CGI). */}
            <Card title={trans.vat_regime_card} theme="info">
                <div className="row">
                    <div className="col-md-4">
                        <Field label={trans.vat_regime} error={errors.vat_regime_id?.[0]}>
                            <select
                                className="form-select"
                                value={form.vat_regime_id ?? ''}
                                onChange={setVal('vat_regime_id')}
                            >
                                <option value="">{trans.vat_regime_default}</option>
                                {vatRegimes.map(r => (
                                    <option key={r.id} value={r.id}>{r.code} — {r.label}</option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    <div className="col-md-4">
                        <Field label={trans.vat_attestation_ref} error={errors.vat_attestation_ref?.[0]}>
                            <input
                                type="text"
                                className="form-control"
                                value={form.vat_attestation_ref ?? ''}
                                onChange={setVal('vat_attestation_ref')}
                            />
                        </Field>
                    </div>
                    <div className="col-md-4">
                        <Field label={trans.vat_attestation_valid_until} error={errors.vat_attestation_valid_until?.[0]}>
                            <input
                                type="date"
                                className="form-control"
                                value={form.vat_attestation_valid_until ?? ''}
                                onChange={setVal('vat_attestation_valid_until')}
                            />
                        </Field>
                    </div>
                </div>
            </Card>

            {/* Electronic invoicing address (EN 16931, BT-49).
                Vide, le SIREN sert de valeur par défaut : choix de la plupart
                des entreprises françaises. */}
            <Card title={L.e_invoicing_address_title ?? 'Adresse électronique de facturation'} theme="info">
                <div className="row">
                    <div className="col-md-2">
                        <Field label={L.directory ?? 'Annuaire'} error={errors.electronic_address_scheme?.[0]}>
                            <select
                                className="form-select"
                                value={form.electronic_address_scheme ?? '0225'}
                                onChange={setVal('electronic_address_scheme')}
                                disabled={isIndividual}
                            >
                                <option value="0225">{L.scheme_0225 ?? '0225 — France'}</option>
                                <option value="0208">{L.scheme_0208 ?? '0208 — Belgique'}</option>
                                <option value="0009">{L.scheme_0009 ?? '0009 — SIRET'}</option>
                            </select>
                        </Field>
                    </div>
                    <div className="col-md-6">
                        <Field label={L.e_invoicing_address ?? 'Adresse électronique'} error={errors.electronic_address?.[0]}>
                            <div className="input-group">
                                <input
                                    type="text"
                                    className={`form-control ${errors.electronic_address ? 'is-invalid' : ''}`}
                                    value={form.electronic_address ?? ''}
                                    onChange={setVal('electronic_address')}
                                    placeholder={form.siren || 'SIREN'}
                                    disabled={isIndividual}
                                />
                                {pdpLookupUrl && (
                                    <button
                                            type="button"
                                            className="btn btn-outline-secondary"
                                            onClick={handlePdpLookup}
                                            disabled={pdpLookup.status === 'busy' || isIndividual}
                                            title={L.directory_search_title ?? 'Chercher dans l’annuaire officiel à partir du SIREN'}
                                        >
                                            <i className={`fas ${pdpLookup.status === 'busy' ? 'fa-spinner fa-spin' : 'fa-search'}`} />
                                        </button>
                                )}
                            </div>
                            <small className={`form-text ${pdpLookupClass}`}>
                                {pdpLookup.status === 'idle'
                                    ? (L.e_invoicing_address_help ?? 'Vide = le SIREN fait office d’adresse.')
                                    : pdpLookup.message}
                            </small>
                        </Field>
                    </div>
                </div>
            </Card>

            {/* Customer status */}
            <div className="card card-outline card-success mb-3">
                <div className="card-body">
                    <div className="row">
                        <div className="col-md-3">
                            <Field label={trans.status_client} error={errors.statu_customer?.[0]}>
                                <InputGroup icon="fa-user-check">
                                    <select
                                        className="form-select"
                                        value={form.statu_customer ?? ''}
                                        onChange={setVal('statu_customer')}
                                    >
                                        <option value="">{trans.select_status}</option>
                                        <option value="1">{trans.inactive}</option>
                                        <option value="2">{trans.active}</option>
                                        <option value="3">{trans.prospect}</option>
                                    </select>
                                </InputGroup>
                            </Field>
                        </div>
                        <div className="col-md-3">
                            <Field label={`${trans.discount} :`} error={errors.discount?.[0]}>
                                <InputGroup icon="fa-percentage">
                                    <input
                                        type="number"
                                        className="form-control"
                                        value={form.discount ?? ''}
                                        onChange={setVal('discount')}
                                        placeholder={trans.discount}
                                    />
                                </InputGroup>
                            </Field>
                        </div>
                        <div className="col-md-3">
                            <Field label={trans.general_account} error={errors.account_general_customer?.[0]}>
                                <input
                                    type="text"
                                    className="form-control"
                                    value={form.account_general_customer ?? ''}
                                    onChange={setVal('account_general_customer')}
                                    placeholder={trans.general_account}
                                />
                            </Field>
                        </div>
                        <div className="col-md-3">
                            <Field label={trans.auxiliary_account} error={errors.account_auxiliary_customer?.[0]}>
                                <input
                                    type="text"
                                    className="form-control"
                                    value={form.account_auxiliary_customer ?? ''}
                                    onChange={setVal('account_auxiliary_customer')}
                                    placeholder={trans.auxiliary_account}
                                />
                            </Field>
                        </div>
                    </div>
                </div>
            </div>

            {/* Plafond d'encours : modifiable avec credit-limit-override seulement */}
            <div className="card card-outline card-danger mb-3">
                <div className="card-header">
                    <h3 className="card-title"><i className="fas fa-hand-holding-usd me-1" />{trans.credit_card_title}<GuideHelp guide="facturation" section="suivre-lencours-client" /></h3>
                </div>
                <div className="card-body">
                    <div className="row">
                        <div className="col-md-4">
                            <Field label={trans.credit_limit} error={errors.credit_limit?.[0]}>
                                <InputGroup icon="fa-euro-sign">
                                    <input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        className={`form-control ${errors.credit_limit ? 'is-invalid' : ''}`}
                                        value={form.credit_limit ?? ''}
                                        onChange={setVal('credit_limit')}
                                        disabled={!form.can_edit_credit}
                                    />
                                </InputGroup>
                                <small className="form-text">{trans.credit_limit_help}</small>
                            </Field>
                        </div>
                        <div className="col-md-4">
                            <Field label={trans.credit_block_level} error={errors.credit_block_level?.[0]}>
                                <select
                                    className="form-select"
                                    value={form.credit_block_level ?? 'none'}
                                    onChange={setVal('credit_block_level')}
                                    disabled={!form.can_edit_credit}
                                >
                                    <option value="none">{trans.credit_level_none}</option>
                                    <option value="warn">{trans.credit_level_warn}</option>
                                    <option value="block">{trans.credit_level_block}</option>
                                </select>
                            </Field>
                        </div>
                        {!form.can_edit_credit && (
                            <div className="col-md-4 d-flex align-items-center">
                                <small className="text-body-secondary">{trans.credit_read_only}</small>
                            </div>
                        )}
                    </div>
                    {/* Conditions et mode de règlement du client, proposés sur ses devis et commandes */}
                    <div className="row">
                        <div className="col-md-4">
                            <Field label={trans.payment_conditions} error={errors.accounting_payment_conditions_id?.[0]}>
                                <select
                                    className="form-select"
                                    value={form.accounting_payment_conditions_id ?? ''}
                                    onChange={setVal('accounting_payment_conditions_id')}
                                >
                                    <option value="">—</option>
                                    {(paymentOptions?.conditions ?? []).map(c => <option key={c.id} value={c.id}>{c.label}</option>)}
                                </select>
                            </Field>
                        </div>
                        <div className="col-md-4">
                            <Field label={trans.payment_method} error={errors.accounting_payment_methods_id?.[0]}>
                                <select
                                    className="form-select"
                                    value={form.accounting_payment_methods_id ?? ''}
                                    onChange={setVal('accounting_payment_methods_id')}
                                >
                                    <option value="">—</option>
                                    {(paymentOptions?.methods ?? []).map(m => <option key={m.id} value={m.id}>{m.label}</option>)}
                                </select>
                            </Field>
                        </div>
                        <div className="col-md-4 d-flex align-items-center">
                            <small className="text-body-secondary">{trans.payment_defaults_help}</small>
                        </div>
                    </div>
                </div>
            </div>

            {/* Supplier status */}
            <div className="card card-outline card-violet mb-3">
                <div className="card-body">
                    <div className="row">
                        <div className="col-md-3">
                            <Field label={trans.status_supplier} error={errors.statu_supplier?.[0]}>
                                <InputGroup icon="fa-truck">
                                    <select
                                        className="form-select"
                                        value={form.statu_supplier ?? ''}
                                        onChange={setVal('statu_supplier')}
                                    >
                                        <option value="">{trans.select_status}</option>
                                        <option value="1">{trans.inactive}</option>
                                        <option value="2">{trans.active}</option>
                                    </select>
                                </InputGroup>
                            </Field>
                        </div>
                        <div className="col-md-3">
                            <Field label={trans.reception_control} error={errors.recept_controle?.[0]}>
                                <select
                                    className="form-select"
                                    value={form.recept_controle ?? ''}
                                    onChange={setVal('recept_controle')}
                                >
                                    <option value="">{trans.select_control}</option>
                                    <option value="1">{trans.yes}</option>
                                    <option value="0">{trans.no}</option>
                                </select>
                            </Field>
                        </div>
                        <div className="col-md-3">
                            <Field label={trans.general_account} error={errors.account_general_supplier?.[0]}>
                                <input
                                    type="text"
                                    className="form-control"
                                    value={form.account_general_supplier ?? ''}
                                    onChange={setVal('account_general_supplier')}
                                    placeholder={trans.general_account}
                                />
                            </Field>
                        </div>
                        <div className="col-md-3">
                            <Field label={trans.auxiliary_account} error={errors.account_auxiliary_supplier?.[0]}>
                                <input
                                    type="text"
                                    className="form-control"
                                    value={form.account_auxiliary_supplier ?? ''}
                                    onChange={setVal('account_auxiliary_supplier')}
                                    placeholder={trans.auxiliary_account}
                                />
                            </Field>
                        </div>
                    </div>
                    <div className="row">
                        <div className="col-md-4">
                            <Field label={trans.supplier_account_code} error={errors.supplier_account_code?.[0]}>
                                <input
                                    type="text"
                                    maxLength={100}
                                    className={`form-control ${errors.supplier_account_code ? 'is-invalid' : ''}`}
                                    value={form.supplier_account_code ?? ''}
                                    onChange={setVal('supplier_account_code')}
                                />
                                <small className="form-text">{trans.supplier_account_code_help}</small>
                            </Field>
                        </div>
                    </div>
                </div>
            </div>

            {/* Geolocation / logistics */}
            <div className="card card-outline card-dark mb-3">
                <div className="card-body">
                    <div className="row">
                        <div className="col-md-2">
                            <Field label={trans.latitude} error={errors.latitude?.[0]}>
                                <input
                                    type="text"
                                    className="form-control"
                                    value={form.latitude ?? ''}
                                    onChange={setVal('latitude')}
                                    placeholder={trans.latitude}
                                />
                            </Field>
                        </div>
                        <div className="col-md-2">
                            <Field label={trans.longitude} error={errors.longitude?.[0]}>
                                <input
                                    type="text"
                                    className="form-control"
                                    value={form.longitude ?? ''}
                                    onChange={setVal('longitude')}
                                    placeholder={trans.longitude}
                                />
                            </Field>
                        </div>
                        <div className="col-md-3">
                            <Field label={trans.delivery_constraint} error={errors.delivery_constraint?.[0]}>
                                <InputGroup icon="fa-exclamation">
                                    <select
                                        className="form-select"
                                        value={form.delivery_constraint ?? '1'}
                                        onChange={setVal('delivery_constraint')}
                                    >
                                        <option value="1">{trans.no_constraints}</option>
                                        <option value="2">{trans.no_tolerance}</option>
                                        <option value="3">{trans.tolerance_in_days}</option>
                                    </select>
                                </InputGroup>
                            </Field>
                        </div>
                        {parseInt(form.delivery_constraint, 10) === 3 && (
                            <div className="col-md-2">
                                <Field label={trans.tolerance_days} error={errors.tolerance_days?.[0]}>
                                    <input
                                        type="number"
                                        className="form-control"
                                        value={form.tolerance_days ?? ''}
                                        onChange={setVal('tolerance_days')}
                                        placeholder={trans.tolerance_days}
                                    />
                                </Field>
                            </div>
                        )}
                        <div className="col-md-2 d-flex align-items-center">
                            <Toggle
                                id="quoted_delivery_note"
                                checked={form.quoted_delivery_note}
                                onChange={set('quoted_delivery_note')}
                                label={trans.quoted_delivery_note}
                            />
                        </div>
                        <div className="col-md-3 d-flex align-items-center">
                            <Toggle
                                id="order_status_email"
                                checked={form.order_status_email}
                                onChange={set('order_status_email')}
                                label={trans.order_status_email}
                            />
                        </div>
                        <div className="col-md-3 d-flex align-items-center" title={trans.requires_control_plan_help}>
                            <Toggle
                                id="requires_control_plan"
                                checked={!!form.requires_control_plan}
                                onChange={set('requires_control_plan')}
                                label={trans.requires_control_plan}
                            />
                        </div>
                    </div>
                </div>
            </div>

            {/* Comment */}
            <div className="mb-3">
                <label className="text-primary">{trans.comment}</label>
                <textarea
                    className="form-control"
                    rows={4}
                    value={form.comment ?? ''}
                    onChange={setVal('comment')}
                    placeholder={trans.comment}
                />
            </div>

            {/* Barcode */}
            <Card title="BARCODE" theme="orange">
                <Field error={errors.barcode_value?.[0]}>
                    <input
                        type="text"
                        className="form-control"
                        value={form.barcode_value ?? ''}
                        onChange={setVal('barcode_value')}
                    />
                </Field>
            </Card>

            {/* Submit */}
            <div className="card-footer px-0">
                <button type="submit" className="btn btn-info rounded-0" disabled={saving}>
                    <i className={`fas ${saving ? 'fa-spinner fa-spin' : 'fa-save'} me-1`} />
                    {saving ? trans.saving : trans.update}
                </button>
            </div>

        </form>
    );
}
