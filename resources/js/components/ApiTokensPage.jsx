import React, { useMemo, useState } from 'react';

function formatDate(iso) {
    if (!iso) return <span className="badge text-bg-secondary">Sans expiration</span>;
    const d = new Date(iso);
    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

function formatLastUsed(iso) {
    if (!iso) return <span className="text-muted">—</span>;
    const d = new Date(iso);
    return d.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function isExpired(iso) {
    if (!iso) return false;
    return new Date(iso) < new Date();
}

export default function ApiTokensPage({ initialTokens, users, abilities, durations, defaultDuration, labels, endpoints }) {
    const [tokens, setTokens] = useState(initialTokens);
    const [name, setName] = useState('');
    const [userId, setUserId] = useState('');
    const [checked, setChecked] = useState([]);
    const [duration, setDuration] = useState(defaultDuration);
    const [creating, setCreating] = useState(false);
    const [newToken, setNewToken] = useState(null);
    const [warnings, setWarnings] = useState([]);
    const [copied, setCopied] = useState(false);
    const [revoking, setRevoking] = useState(null);
    const [error, setError] = useState(null);
    // Modification d'un jeton existant (même secret) : un seul à la fois.
    const [edit, setEdit] = useState(null);
    const [saving, setSaving] = useState(false);
    const [editError, setEditError] = useState(null);
    const [editWarnings, setEditWarnings] = useState({});

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const owner = useMemo(() => users.find(u => String(u.id) === String(userId)), [users, userId]);
    const abilityLabel = key => abilities.find(a => a.key === key)?.label ?? key;

    function toggle(key) {
        setChecked(prev => prev.includes(key) ? prev.filter(k => k !== key) : [...prev, key]);
    }

    async function handleCreate(e) {
        e.preventDefault();
        if (checked.length === 0) {
            setError('Cochez au moins une capacité.');
            return;
        }
        setCreating(true);
        setError(null);
        try {
            const res = await fetch(endpoints.store, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ name, user_id: userId, abilities: checked, duration }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                setError(data.message ?? 'Erreur lors de la création');
                return;
            }
            setNewToken(data.plain_token);
            setWarnings(data.warnings ?? []);
            setTokens(prev => [data.token, ...prev]);
            setName('');
            setChecked([]);
            setDuration(defaultDuration);
        } catch {
            setError('Erreur réseau');
        } finally {
            setCreating(false);
        }
    }

    async function handleRevoke(id) {
        if (!confirm('Révoquer ce token ? Les intégrations utilisant ce token seront immédiatement coupées.')) return;
        setRevoking(id);
        try {
            const res = await fetch(endpoints.destroy.replace(':id', id), {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            });
            if (res.ok) {
                setTokens(prev => prev.filter(t => t.id !== id));
            }
        } finally {
            setRevoking(null);
        }
    }

    function startEdit(token) {
        setEditError(null);
        setEdit({
            id: token.id,
            legacy: token.legacy,
            name: token.name,
            userId: String(token.user_id ?? ''),
            // Jeton « * » : rien de coché = garder toutes les capacités.
            abilities: token.legacy ? [] : [...(token.abilities ?? [])],
            duration: '',
        });
    }

    function toggleEdit(key) {
        setEdit(prev => ({
            ...prev,
            abilities: prev.abilities.includes(key) ? prev.abilities.filter(k => k !== key) : [...prev.abilities, key],
        }));
    }

    async function handleUpdate(e) {
        e.preventDefault();
        if (!edit.legacy && edit.abilities.length === 0) {
            setEditError('Cochez au moins une capacité.');
            return;
        }
        const body = { name: edit.name, user_id: edit.userId };
        if (edit.abilities.length > 0) body.abilities = edit.abilities;
        if (edit.duration !== '') body.duration = edit.duration;

        setSaving(true);
        setEditError(null);
        try {
            const res = await fetch(endpoints.update.replace(':id', edit.id), {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(body),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                setEditError(data.message ?? 'Erreur lors de l\'enregistrement');
                return;
            }
            setTokens(prev => prev.map(t => t.id === data.token.id ? data.token : t));
            setEditWarnings(prev => ({ ...prev, [data.token.id]: data.warnings ?? [] }));
            setEdit(null);
        } catch {
            setEditError('Erreur réseau');
        } finally {
            setSaving(false);
        }
    }

    const editOwner = edit ? users.find(u => String(u.id) === String(edit.userId)) : null;

    function renderEditRow() {
        return (
            <tr>
                <td colSpan={5} className="bg-body-tertiary">
                    <form onSubmit={handleUpdate}>
                        <div className="alert alert-info py-2 small">
                            <i className="fas fa-info-circle me-1" />
                            Le secret du token ne change pas : l'intégration qui l'utilise continue de fonctionner.
                        </div>
                        <div className="row">
                            <div className="col-md-6 mb-3">
                                <label className="form-label">Nom</label>
                                <input type="text" className="form-control" value={edit.name} maxLength={100} required
                                    onChange={e => setEdit({ ...edit, name: e.target.value })} />
                            </div>
                            <div className="col-md-6 mb-3">
                                <label className="form-label">Utilisateur</label>
                                <select className="form-select" value={edit.userId} required
                                    onChange={e => setEdit({ ...edit, userId: e.target.value })}>
                                    <option value="">— Choisir —</option>
                                    {users.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                                </select>
                            </div>
                        </div>

                        <div className="mb-3">
                            <label className="form-label">Capacités</label>
                            {edit.legacy && (
                                <small className="d-block text-warning-emphasis mb-1">
                                    <i className="fas fa-triangle-exclamation me-1" />
                                    Jeton d'avant les capacités : rien de coché = il garde toutes les capacités.
                                    En cocher restreint le jeton, et le droit de l'utilisateur sera alors vérifié
                                    sur chaque appel : cochez tout ce que l'intégration utilise.
                                </small>
                            )}
                            {abilities.map(a => {
                                const isChecked = edit.abilities.includes(a.key);
                                const missing = editOwner && a.permission && !editOwner.permissions.includes(a.permission);
                                return (
                                    <div className="form-check" key={a.key}>
                                        <input className="form-check-input" type="checkbox" id={`edit-ability-${a.key}`}
                                            checked={isChecked} onChange={() => toggleEdit(a.key)} />
                                        <label className="form-check-label" htmlFor={`edit-ability-${a.key}`}>
                                            {a.label}
                                            <small className="d-block text-muted font-monospace">{a.hint}</small>
                                            {missing && isChecked && (
                                                <small className="d-block text-warning-emphasis">
                                                    <i className="fas fa-triangle-exclamation me-1" />{a.warning}
                                                </small>
                                            )}
                                        </label>
                                    </div>
                                );
                            })}
                        </div>

                        <div className="mb-3">
                            <label className="form-label">Durée de validité</label>
                            <select className="form-select" value={edit.duration}
                                onChange={e => setEdit({ ...edit, duration: e.target.value })}>
                                <option value="">Inchangée</option>
                                {durations.map(d => <option key={d.key} value={d.key}>{d.label} à partir d'aujourd'hui</option>)}
                            </select>
                        </div>

                        {editError && <div className="alert alert-danger py-2">{editError}</div>}
                        <div className="d-flex gap-2">
                            <button type="submit" className="btn btn-primary" disabled={saving}>
                                {saving ? <i className="fas fa-spinner fa-spin me-1" /> : <i className="fas fa-save me-1" />}
                                Enregistrer
                            </button>
                            <button type="button" className="btn btn-outline-secondary" onClick={() => setEdit(null)} disabled={saving}>
                                Annuler
                            </button>
                        </div>
                    </form>
                </td>
            </tr>
        );
    }

    function handleCopy() {
        navigator.clipboard.writeText(newToken).then(() => {
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        });
    }

    return (
        <div>
            {/* Jeton créé : affiché une seule fois */}
            {newToken && (
                <div className="alert alert-success">
                    <strong><i className="fas fa-key me-1" />Token créé — copiez-le maintenant, il ne sera plus affiché.</strong>
                    <div className="input-group mt-2">
                        <input type="text" className="form-control font-monospace" readOnly value={newToken} style={{ fontSize: '0.85rem' }} />
                        <button className="btn btn-outline-success" onClick={handleCopy}>
                            <i className={`fas ${copied ? 'fa-check' : 'fa-copy'}`} />
                            {copied ? ' Copié !' : ' Copier'}
                        </button>
                    </div>
                    {warnings.length > 0 && (
                        <ul className="mb-0 mt-2 text-warning-emphasis">
                            {warnings.map(w => <li key={w}>{w}</li>)}
                        </ul>
                    )}
                    <div className="mt-2">
                        <button className="btn btn-sm btn-success" onClick={() => { setNewToken(null); setWarnings([]); }}>
                            <i className="fas fa-check me-1" />J'ai copié le token
                        </button>
                        <small className="text-muted ms-2">Ce token ne sera plus jamais affiché.</small>
                    </div>
                </div>
            )}

            <div className="row">
                {/* Création */}
                <div className="col-md-5">
                    <div className="card card-primary card-outline mb-3">
                        <div className="card-header">
                            <h3 className="card-title"><i className="fas fa-plus-circle me-1" />Nouveau token</h3>
                        </div>
                        <div className="card-body">
                            <form onSubmit={handleCreate}>
                                <div className="mb-3">
                                    <label className="form-label">Nom <span className="text-danger">*</span></label>
                                    <input
                                        type="text"
                                        className="form-control"
                                        placeholder="Ex : Logiciel de chiffrage, n8n…"
                                        value={name}
                                        onChange={e => setName(e.target.value)}
                                        required
                                        maxLength={100}
                                    />
                                    <small className="text-muted">Identifie l'intégration qui utilise ce token.</small>
                                </div>

                                <div className="mb-3">
                                    <label className="form-label">Utilisateur <span className="text-danger">*</span></label>
                                    <select className="form-select" value={userId} onChange={e => setUserId(e.target.value)} required>
                                        <option value="">— Choisir —</option>
                                        {users.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                                    </select>
                                    <small className="text-muted">
                                        Le token agit avec les droits de cet utilisateur. De préférence un compte
                                        dédié à l'intégration, avec les seuls droits utiles.
                                    </small>
                                </div>

                                <div className="mb-3">
                                    <label className="form-label">Capacités <span className="text-danger">*</span></label>
                                    {abilities.map(a => {
                                        const missing = owner && a.permission && !owner.permissions.includes(a.permission);
                                        return (
                                            <div className="form-check" key={a.key}>
                                                <input
                                                    className="form-check-input"
                                                    type="checkbox"
                                                    id={`ability-${a.key}`}
                                                    checked={checked.includes(a.key)}
                                                    onChange={() => toggle(a.key)}
                                                />
                                                <label className="form-check-label" htmlFor={`ability-${a.key}`}>
                                                    {a.label}
                                                    <small className="d-block text-muted font-monospace">{a.hint}</small>
                                                    {missing && checked.includes(a.key) && (
                                                        <small className="d-block text-warning-emphasis">
                                                            <i className="fas fa-triangle-exclamation me-1" />{a.warning}
                                                        </small>
                                                    )}
                                                </label>
                                            </div>
                                        );
                                    })}
                                </div>

                                <div className="mb-3">
                                    <label className="form-label">Durée de validité</label>
                                    <select className="form-select" value={duration} onChange={e => setDuration(e.target.value)}>
                                        {durations.map(d => <option key={d.key} value={d.key}>{d.label}</option>)}
                                    </select>
                                </div>

                                {error && <div className="alert alert-danger py-2">{error}</div>}
                                <button type="submit" className="btn btn-primary w-100" disabled={creating}>
                                    {creating
                                        ? <><i className="fas fa-spinner fa-spin me-1" />Création…</>
                                        : <><i className="fas fa-key me-1" />Générer le token</>
                                    }
                                </button>
                            </form>
                        </div>
                    </div>

                    <div className="card card-secondary card-outline mb-3">
                        <div className="card-header">
                            <h3 className="card-title"><i className="fas fa-info-circle me-1" />Utilisation</h3>
                        </div>
                        <div className="card-body" style={{ fontSize: '0.875rem' }}>
                            <p>Ajoutez le token dans les en-têtes HTTP de vos requêtes :</p>
                            <code className="d-block bg-body-tertiary p-2 rounded" style={{ fontSize: '0.8rem' }}>
                                Authorization: Bearer {'{token}'}<br />
                                Accept: application/json
                            </code>
                            <p className="mt-2 mb-0">Les routes et leurs capacités sont décrites dans la documentation de l'API (docs/API.md).</p>
                        </div>
                    </div>
                </div>

                {/* Liste */}
                <div className="col-md-7">
                    <div className="card mb-3">
                        <div className="card-header">
                            <h3 className="card-title"><i className="fas fa-list me-1" />Tokens ({tokens.length})</h3>
                        </div>
                        <div className="card-body p-0">
                            {tokens.length === 0 ? (
                                <div className="text-center text-muted py-4">
                                    <i className="fas fa-key fa-2x mb-2 d-block" />
                                    Aucun token créé
                                </div>
                            ) : (
                                <div className="table-responsive">
                                    <table className="table table-hover mb-0">
                                        <thead>
                                            <tr>
                                                <th>Nom / utilisateur</th>
                                                <th>Capacités</th>
                                                <th>Expire le</th>
                                                <th>Dernière utilisation</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {tokens.map(token => (
                                                <React.Fragment key={token.id}>
                                                <tr className={isExpired(token.expires_at) ? 'table-warning' : ''}>
                                                    <td>
                                                        <strong>{token.name}</strong>
                                                        <small className="d-block text-muted">
                                                            <i className="fas fa-user me-1" />{token.user}
                                                        </small>
                                                        {isExpired(token.expires_at) && (
                                                            <span className="badge text-bg-warning">Expiré</span>
                                                        )}
                                                    </td>
                                                    <td>
                                                        {token.legacy
                                                            ? <span className="badge text-bg-warning" title="Jeton créé avant les capacités : à remplacer par un jeton restreint">{labels.all_abilities}</span>
                                                            : (token.abilities ?? []).map(a => (
                                                                <span key={a} className="badge text-bg-secondary me-1 mb-1" title={a}>{abilityLabel(a)}</span>
                                                            ))}
                                                        {(editWarnings[token.id] ?? []).map(w => (
                                                            <small key={w} className="d-block text-warning-emphasis">
                                                                <i className="fas fa-triangle-exclamation me-1" />{w}
                                                            </small>
                                                        ))}
                                                    </td>
                                                    <td>{formatDate(token.expires_at)}</td>
                                                    <td>{formatLastUsed(token.last_used_at)}</td>
                                                    <td className="text-end text-nowrap">
                                                        <button
                                                            className="btn btn-sm btn-outline-primary me-1"
                                                            onClick={() => (edit?.id === token.id ? setEdit(null) : startEdit(token))}
                                                            title="Modifier ce token"
                                                        >
                                                            <i className="fas fa-pen" />
                                                        </button>
                                                        <button
                                                            className="btn btn-sm btn-outline-danger"
                                                            onClick={() => handleRevoke(token.id)}
                                                            disabled={revoking === token.id}
                                                            title="Révoquer ce token"
                                                        >
                                                            {revoking === token.id
                                                                ? <i className="fas fa-spinner fa-spin" />
                                                                : <i className="fas fa-trash" />
                                                            }
                                                        </button>
                                                    </td>
                                                </tr>
                                                {edit?.id === token.id && renderEditRow()}
                                                </React.Fragment>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
