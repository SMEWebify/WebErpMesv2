import React, { useEffect } from 'react';

// Tiroirs ouverts : la page ne défile plus tant qu'il en reste un
// (l'écran de réception garde deux tiroirs montés en même temps).
let openCount = 0;
function lockBodyScroll() {
    openCount += 1;
    document.body.style.overflow = 'hidden';
}
function unlockBodyScroll() {
    openCount = Math.max(0, openCount - 1);
    if (openCount === 0) document.body.style.overflow = '';
}

/**
 * Panneau latéral droit (saisie d'une ligne, inspection, retour…).
 *
 * Toujours monté : `open` le fait glisser, ce qui garde la saisie et l'animation.
 * Le clic sur le fond ferme, comme les tiroirs d'avant.
 *
 * @param {object}   props
 * @param {boolean}  props.open
 * @param {Function} props.onClose
 * @param {React.ReactNode} props.title            Contenu du titre (dans un `<strong>`).
 * @param {number}   [props.width=460]
 * @param {string}   [props.headerClassName='border-bottom bg-body-tertiary']
 * @param {object}   [props.headerStyle]
 * @param {boolean}  [props.lightClose=false]      Bouton de fermeture clair (en-tête coloré).
 * @param {string}   [props.closeLabel='Close']
 * @param {string}   [props.bodyClassName='flex-grow-1 overflow-auto p-3']
 * @param {React.ReactNode} [props.footer]
 * @param {string}   [props.footerClassName='border-top px-3 py-2 d-flex justify-content-end align-items-center bg-body-tertiary']
 * @param {object}   [props.footerStyle]
 * @param {number}   [props.zIndex=1050]           Panneau ; le fond est posé 10 en dessous.
 */
export default function Drawer({
    open,
    onClose,
    title,
    width = 460,
    headerClassName = 'border-bottom bg-body-tertiary',
    headerStyle,
    lightClose = false,
    closeLabel = 'Close',
    bodyClassName = 'flex-grow-1 overflow-auto p-3',
    footer,
    footerClassName = 'border-top px-3 py-2 d-flex justify-content-end align-items-center bg-body-tertiary',
    footerStyle,
    zIndex = 1050,
    children,
}) {
    useEffect(() => {
        if (!open) return undefined;
        lockBodyScroll();
        return unlockBodyScroll;
    }, [open]);

    return (
        <>
            <div
                onClick={onClose}
                style={{
                    position: 'fixed', inset: 0, background: 'rgba(0,0,0,0.35)',
                    zIndex: zIndex - 10, opacity: open ? 1 : 0,
                    pointerEvents: open ? 'auto' : 'none',
                    transition: 'opacity 0.2s',
                }}
            />
            <div
                role="dialog"
                aria-modal="true"
                style={{
                    position: 'fixed', top: 0, right: 0, bottom: 0,
                    width, maxWidth: '95vw',
                    background: 'var(--bs-body-bg)', zIndex,
                    display: 'flex', flexDirection: 'column',
                    transform: open ? 'translateX(0)' : 'translateX(100%)',
                    transition: 'transform 0.25s ease',
                    boxShadow: '-4px 0 24px rgba(0,0,0,0.15)',
                }}
            >
                <div
                    className={`d-flex align-items-center justify-content-between px-3 py-2 ${headerClassName}`.trim()}
                    style={headerStyle}
                >
                    <strong>{title}</strong>
                    <button
                        type="button"
                        className={`btn btn-sm ${lightClose ? 'btn-outline-light' : 'btn-outline-secondary'}`}
                        aria-label={closeLabel}
                        onClick={onClose}
                    >
                        <i className="fas fa-xmark" />
                    </button>
                </div>
                <div className={bodyClassName}>{children}</div>
                {footer && <div className={footerClassName} style={footerStyle}>{footer}</div>}
            </div>
        </>
    );
}
