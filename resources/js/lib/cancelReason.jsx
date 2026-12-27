// Fenêtre « motif d'annulation » : annulation d'une ligne de commande
// (App\Services\Workflow\OrderLineCancellation) ou d'une ligne de BL
// (App\Services\Delivery\DeliveryLineCancellation). Le serveur exige le motif.
//
//   const reason = await askCancelReason({ title, message, reason, reason_help, confirm, close });
//   if (reason) envoyer { reason };
//
// Résout `null` si l'utilisateur ferme la fenêtre.

import React, { useState } from 'react';
import { mountDialog } from './mountDialog';
import Modal from '../components/ui/Modal.jsx';

export const MIN_REASON_LENGTH = 3;

/** Remplace les `:cle` d'un texte de traduction Laravel. */
export function fillPlaceholders(text, values = {}) {
    return Object.entries(values).reduce(
        (out, [key, value]) => out.replaceAll(`:${key}`, value ?? ''),
        String(text ?? ''),
    );
}

function CancelReasonDialog({ texts, onClose }) {
    const [reason, setReason] = useState('');
    const valid = reason.trim().length >= MIN_REASON_LENGTH;

    return (
        <Modal
            onClose={() => onClose(null)}
            title={texts.title}
            icon="fas fa-ban"
            headerClassName="text-bg-danger"
            lightClose
            zIndex={1070}
            closeOnEscape
            footer={(
                <>
                    <button type="button" className="btn btn-outline-secondary" onClick={() => onClose(null)}>
                        {texts.close}
                    </button>
                    <button
                        type="button"
                        className="btn btn-danger"
                        disabled={!valid}
                        onClick={() => onClose(reason.trim())}
                    >
                        {texts.confirm}
                    </button>
                </>
            )}
        >
            {texts.message && <p>{texts.message}</p>}
            <label className="form-label fw-bold" htmlFor="cancel-reason">{texts.reason} *</label>
            <textarea
                id="cancel-reason"
                className="form-control"
                rows={3}
                maxLength={255}
                value={reason}
                onChange={e => setReason(e.target.value)}
                autoFocus
            />
            {texts.reason_help && <div className="form-text">{texts.reason_help}</div>}
        </Modal>
    );
}

export function askCancelReason(texts) {
    return mountDialog(close => <CancelReasonDialog texts={texts ?? {}} onClose={close} />);
}
