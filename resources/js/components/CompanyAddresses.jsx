import React, { useState } from 'react';
import { apiFetch, DOC_TYPES, DocBadge, Modal, nextOrdre } from './company/companyShared';
import GuideHelp from './GuideHelp';

// ---------------------------------------------------------------------------
// Address form (shared by create + edit)
// ---------------------------------------------------------------------------

const EMPTY = {
    ordre: '', label: '', adress: '', zipcode: '',
    city: '', province: '', country: '', number: '', mail: '', default: false,
    docTypes: [],
};

function AddressForm({ initial, onSubmit, saving, errors, trans, formId }) {
    const [form, setForm] = useState({ ...EMPTY, ...initial });

    const set = field => e => setForm(f => ({ ...f, [field]: e.target.value }));

    const toggleDocType = key => {
        setForm(f => ({
            ...f,
            docTypes: f.docTypes.includes(key)
                ? f.docTypes.filter(t => t !== key)
                : [...f.docTypes, key],
        }));
    };

    const handleSubmit = e => {
        e.preventDefault();
        onSubmit(form);
    };

    return (
        <form onSubmit={handleSubmit}>
            <div className="row">
                <div className="col-md-6">
                    <div className="mb-3">
                        <label>{trans.sort}</label>
                        <div className="input-group">
                            <span className="input-group-text"><i className="fas fa-sort-numeric-down" /></span>
                            <input type="number" className={`form-control ${errors.ordre ? 'is-invalid' : ''}`}
                                value={form.ordre ?? ''} onChange={set('ordre')} placeholder={trans.sort} />
                        </div>
                        {errors.ordre && <span className="text-danger small">{errors.ordre[0]}</span>}
                    </div>
                </div>
                <div className="col-md-6">
                    <div className="mb-3">
                        <label>{trans.label}</label>
                        <div className="input-group">
                            <span className="input-group-text"><i className="fas fa-tags" /></span>
                            <input type="text" className={`form-control ${errors.label ? 'is-invalid' : ''}`}
                                value={form.label ?? ''} onChange={set('label')} placeholder={trans.label} />
                        </div>
                        {errors.label && <span className="text-danger small">{errors.label[0]}</span>}
                    </div>
                </div>
            </div>
            <hr />
            <div className="mb-3">
                <label>{trans.adress}</label>
                <input type="text" className={`form-control ${errors.adress ? 'is-invalid' : ''}`}
                    value={form.adress ?? ''} onChange={set('adress')} placeholder={trans.adress} />
                {errors.adress && <span className="text-danger small">{errors.adress[0]}</span>}
            </div>
            <div className="row">
                <div className="col-md-4">
                    <div className="mb-3">
                        <label>{trans.zipcode}</label>
                        <input type="text" className={`form-control ${errors.zipcode ? 'is-invalid' : ''}`}
                            value={form.zipcode ?? ''} onChange={set('zipcode')} placeholder={trans.zipcode} />
                        {errors.zipcode && <span className="text-danger small">{errors.zipcode[0]}</span>}
                    </div>
                </div>
                <div className="col-md-4">
                    <div className="mb-3">
                        <label>{trans.city}</label>
                        <input type="text" className={`form-control ${errors.city ? 'is-invalid' : ''}`}
                            value={form.city ?? ''} onChange={set('city')} placeholder={trans.city} />
                        {errors.city && <span className="text-danger small">{errors.city[0]}</span>}
                    </div>
                </div>
                <div className="col-md-4">
                    <div className="mb-3">
                        <label>{trans.province}</label>
                        <input type="text" className="form-control"
                            value={form.province ?? ''} onChange={set('province')} placeholder={trans.province} />
                    </div>
                </div>
            </div>
            <div className="mb-3">
                <label>{trans.country}</label>
                <input type="text" className={`form-control ${errors.country ? 'is-invalid' : ''}`}
                    value={form.country ?? ''} onChange={set('country')} placeholder={trans.country} />
                {errors.country && <span className="text-danger small">{errors.country[0]}</span>}
            </div>
            <div className="row">
                <div className="col-md-6">
                    <div className="mb-3">
                        <label>{trans.phone}</label>
                        <input type="text" className="form-control"
                            value={form.number ?? ''} onChange={set('number')} placeholder={trans.phone} />
                    </div>
                </div>
                <div className="col-md-6">
                    <div className="mb-3">
                        <label>{trans.email}</label>
                        <input type="email" className="form-control"
                            value={form.mail ?? ''} onChange={set('mail')} placeholder={trans.email} />
                    </div>
                </div>
            </div>

            <hr />

            {/* Global default */}
            <div className="form-check form-switch mb-3">
                <input type="checkbox" className="form-check-input" id={`addr-default-${formId}`}
                    checked={!!form.default}
                    onChange={e => setForm(f => ({ ...f, default: e.target.checked }))} />
                <label className="form-check-label" htmlFor={`addr-default-${formId}`}>{trans.by_default}</label>
            </div>

            {/* Per-document-type defaults */}
            <div className="mb-3">
                <label style={{ display: 'block', marginBottom: '0.4rem' }}>{trans.default_by_doc ?? 'Adresse par défaut pour :'}</label>
                <div style={{ display: 'flex', gap: '1.5rem', flexWrap: 'wrap' }}>
                    {DOC_TYPES.map(({ key, label, color }) => {
                        const checked = form.docTypes.includes(key);
                        return (
                            <div key={key} className="form-check form-switch">
                                <input
                                    type="checkbox"
                                    className="form-check-input"
                                    id={`addr-doc-${key}-${formId}`}
                                    checked={checked}
                                    onChange={() => toggleDocType(key)}
                                />
                                <label
                                    className="form-check-label"
                                    htmlFor={`addr-doc-${key}-${formId}`}
                                    style={{ fontWeight: checked ? 600 : 400, color: checked ? color : undefined }}
                                >
                                    {label}
                                </label>
                            </div>
                        );
                    })}
                </div>
            </div>

            <button type="submit" className="btn btn-info rounded-0" disabled={saving}>
                <i className={`fas ${saving ? 'fa-spinner fa-spin' : 'fa-save'} me-1`} />
                {saving ? trans.saving : trans.save}
            </button>
        </form>
    );
}

// ---------------------------------------------------------------------------
// Derive which doc types an address is default for, from the global defaults map
// ---------------------------------------------------------------------------

function docTypesForAddress(addressId, docDefaults) {
    return DOC_TYPES
        .filter(({ key }) => docDefaults[key]?.address_id === addressId)
        .map(({ key }) => key);
}

// ---------------------------------------------------------------------------
// Main component
// ---------------------------------------------------------------------------

export default function CompanyAddresses({
    initialAddresses, storeUrl, updateBaseUrl, companieId, trans,
    initialDocDefaults, syncAddressBaseUrl,
}) {
    const [addresses, setAddresses]       = useState(initialAddresses ?? []);
    const [docDefaults, setDocDefaults]   = useState(initialDocDefaults ?? {});
    const [editItem, setEditItem]         = useState(null);
    const [createErrors, setCreateErrors] = useState({});
    const [editErrors, setEditErrors]     = useState({});
    const [creating, setCreating]         = useState(false);
    const [updating, setUpdating]         = useState(false);

    const openEdit = (a) => {
        setEditItem({ ...a, docTypes: docTypesForAddress(a.id, docDefaults) });
        setEditErrors({});
    };

    const syncDocTypes = async (addressId, docTypes) => {
        if (!syncAddressBaseUrl) return;
        const url = syncAddressBaseUrl.replace('__ID__', addressId);
        await apiFetch(url, { document_types: docTypes });

        setDocDefaults(prev => {
            const next = { ...prev };
            for (const { key } of DOC_TYPES) {
                next[key] = {
                    ...next[key],
                    address_id: docTypes.includes(key) ? addressId : (next[key]?.address_id === addressId ? null : next[key]?.address_id),
                };
            }
            return next;
        });
    };

    const handleCreate = async (form) => {
        setCreating(true);
        setCreateErrors({});
        try {
            const { docTypes, ...addressData } = form;
            const created = await apiFetch(storeUrl, { ...addressData, companies_id: companieId });
            setAddresses(a => {
                const base = created.default ? a.map(x => ({ ...x, default: false })) : a;
                return [...base, created];
            });
            if (docTypes.length > 0) {
                await syncDocTypes(created.id, docTypes);
            }
        } catch (err) {
            if (err.errors) setCreateErrors(err.errors);
        } finally {
            setCreating(false);
        }
    };

    const handleUpdate = async (form) => {
        setUpdating(true);
        setEditErrors({});
        try {
            const { docTypes, ...addressData } = form;
            const updated = await apiFetch(updateBaseUrl.replace('__ID__', editItem.id), addressData);
            setAddresses(a => a.map(x => {
                if (x.id === updated.id) return updated;
                return updated.default ? { ...x, default: false } : x;
            }));
            await syncDocTypes(updated.id, docTypes);
            setEditItem(null);
        } catch (err) {
            if (err.errors) setEditErrors(err.errors);
        } finally {
            setUpdating(false);
        }
    };

    const thStyle = { whiteSpace: 'nowrap', verticalAlign: 'middle' };

    return (
        <div className="row">
            {/* Table */}
            <div className="col-md-8">
                <div className="card card-primary mb-3">
                    <div className="card-header">
                        <h3 className="card-title">{trans.addresses}</h3>
                    </div>
                    <div className="card-body p-0">
                        <div className="table-responsive">
                            <table className="table table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th style={thStyle}>#</th>
                                        <th style={thStyle}>{trans.label}</th>
                                        <th style={thStyle}>{trans.adress}</th>
                                        <th style={thStyle}>{trans.zipcode}</th>
                                        <th style={thStyle}>{trans.city}</th>
                                        <th style={thStyle}>{trans.country}</th>
                                        <th style={thStyle}>{trans.phone}</th>
                                        <th style={thStyle}>{trans.email}</th>
                                        <th style={{ ...thStyle, minWidth: '100px' }}>{trans.by_default}</th>
                                        <th style={{ ...thStyle, width: '1px' }}></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {addresses.length === 0 ? (
                                        <tr><td colSpan="10" className="text-center text-muted py-3">{trans.no_data}</td></tr>
                                    ) : addresses.map(a => {
                                        const activeTypes = docTypesForAddress(a.id, docDefaults);
                                        return (
                                            <tr key={a.id}>
                                                <td className="align-middle">{a.ordre}</td>
                                                <td className="align-middle">{a.label}</td>
                                                <td className="align-middle">{a.adress}</td>
                                                <td className="align-middle">{a.zipcode}</td>
                                                <td className="align-middle">{a.city}</td>
                                                <td className="align-middle">{a.country}</td>
                                                <td className="align-middle">{a.number}</td>
                                                <td className="align-middle">{a.mail}</td>
                                                <td className="align-middle">
                                                    {!!a.default && (
                                                        <i className="fas fa-check-circle text-success me-1" title={trans.by_default} />
                                                    )}
                                                    {DOC_TYPES.map(({ key }) => (
                                                        <DocBadge key={key} type={key} active={activeTypes.includes(key)} />
                                                    ))}
                                                </td>
                                                <td className="py-1 align-middle" style={{ whiteSpace: 'nowrap' }}>
                                                    <button
                                                        type="button"
                                                        className="btn btn-sm btn-info"
                                                        onClick={() => openEdit(a)}
                                                    >
                                                        <i className="fas fa-pen" />
                                                    </button>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {/* Create form */}
            <div className="col-md-4">
                <div className="card card-secondary mb-3">
                    <div className="card-header">
                        <h3 className="card-title">{trans.new_address}<GuideHelp guide="vente-complete" section="creer-le-prospect" /></h3>
                    </div>
                    <div className="card-body">
                        {/* key : formulaire vidé après chaque création, tri suivant proposé */}
                        <AddressForm
                            key={`create-${addresses.length}`}
                            initial={{ ordre: nextOrdre(addresses) }}
                            onSubmit={handleCreate}
                            saving={creating}
                            errors={createErrors}
                            trans={trans}
                            formId="create"
                        />
                    </div>
                </div>
            </div>

            {/* Edit modal */}
            {editItem && (
                <Modal title={`${trans.edit} — ${editItem.label}`} icon="fa-map-marker-alt" onClose={() => setEditItem(null)}>
                    <AddressForm
                        initial={editItem}
                        onSubmit={handleUpdate}
                        saving={updating}
                        errors={editErrors}
                        trans={trans}
                        formId={`edit-${editItem.id}`}
                    />
                </Modal>
            )}
        </div>
    );
}
