// Fenêtre « opérations obligatoires manquantes », ouverte quand le serveur refuse
// la conversion d'un devis en commande (réponse portant `required_operations`,
// voir App\Services\Quotes\RequiredOperationsGuard).
//
// Les textes viennent de la réponse du serveur, comme pour la fenêtre d'encours.
//
//   const extra = await askRequiredOperationsOverride(body.required_operations);
//   if (extra) renvoyer la requête avec { ...payload, ...extra };
//
// Résout `null` si l'utilisateur annule ou n'a pas le droit de forcer.

import React, { useState } from 'react';
import { mountDialog } from './mountDialog';
import Modal from '../components/ui/Modal.jsx';

/** Libellé court d'une ligne de devis : « 10 — CODE Libellé ». */
export function lineCaption(line) {
    return [line.ordre, [line.code, line.label].filter(Boolean).join(' ')].filter(v => v !== null && v !== undefined && v !== '').join(' — ');
}

/** Tableau ligne → opérations manquantes, partagé par la fenêtre et le bandeau du devis. */
export function MissingOperationsTable({ missing, texts }) {
    return (
        <table className="table table-sm mb-0">
            <thead>
                <tr>
                    <th>{texts.line}</th>
                    <th>{texts.missing}</th>
                </tr>
            </thead>
            <tbody>
                {(missing ?? []).map(line => (
                    <tr key={line.line_id}>
                        <td>{lineCaption(line)}</td>
                        <td>
                            {line.services.map(s => (
                                <span key={s.id} className="badge text-bg-warning me-1" title={s.label}>{s.code} — {s.label}</span>
                            ))}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function RequiredOperationsDialog({ data, onClose }) {
    const [reason, setReason] = useState('');
    const texts = data.texts ?? {};
    const valid = reason.trim().length >= 3;

    return (
        <Modal
            onClose={() => onClose(null)}
            title={texts.title}
            icon="fas fa-tools"
            headerClassName="text-bg-danger"
            lightClose
            size="lg"
            zIndex={1070}
            closeOnEscape
            footer={(
                <>
                    <button type="button" className="btn btn-outline-secondary" onClick={() => onClose(null)}>
                        {texts.cancel}
                    </button>
                    {data.can_override && (
                        <button
                            type="button"
                            className="btn btn-danger"
                            disabled={!valid}
                            onClick={() => onClose({ required_operations_override: 1, required_operations_override_reason: reason.trim() })}
                        >
                            {texts.override}
                        </button>
                    )}
                </>
            )}
        >
            <p>{texts.message}</p>
            <div className="table-responsive mb-3">
                <MissingOperationsTable missing={data.missing} texts={texts} />
            </div>
            {data.can_override ? (
                <div>
                    <label className="form-label fw-bold" htmlFor="required-operations-reason">{texts.reason_label} *</label>
                    <textarea
                        id="required-operations-reason"
                        className="form-control"
                        rows={3}
                        value={reason}
                        onChange={e => setReason(e.target.value)}
                        autoFocus
                    />
                    <div className="form-text">{texts.reason_help}</div>
                </div>
            ) : (
                <div className="alert alert-secondary mb-0">{texts.no_permission}</div>
            )}
        </Modal>
    );
}

export function askRequiredOperationsOverride(data) {
    if (!data) return Promise.resolve(null);

    return mountDialog(close => <RequiredOperationsDialog data={data} onClose={close} />);
}
