import React, { useEffect, useId, useRef } from 'react';

// Fenêtres ouvertes, la dernière au-dessus : seule elle répond à Échap.
const stack = [];

/**
 * Fenêtre modale Bootstrap 5 rendue par React (sans le JS de Bootstrap).
 *
 * Remplace le balisage recopié dans les écrans (fond, `modal show d-block`,
 * en-tête avec croix, corps, pied). Ce qu'elle ajoute :
 * - avec `closeOnEscape`, Échap ferme la fenêtre **du dessus** seulement
 *   (fenêtres empilées : un motif de passe-droit ouvert par-dessus une fenêtre
 *   de création). Désactivé par défaut : dans un formulaire, Échap sert aussi à
 *   refermer une liste déroulante, et la saisie serait perdue ;
 * - le focus entre dans la fenêtre à l'ouverture et revient où il était à la
 *   fermeture ;
 * - `role="dialog"`, `aria-modal`, titre relié par `aria-labelledby`.
 *
 * Le clic sur le fond ne ferme pas, sauf `closeOnBackdrop` : une saisie en
 * cours ne doit pas se perdre sur un clic à côté.
 *
 * @param {object}   props
 * @param {Function} props.onClose          Croix, Échap, fond (selon options). Appelée sans argument.
 * @param {React.ReactNode} props.title
 * @param {string}   [props.titleClassName] Classes en plus sur `modal-title` (ex. `text-white`).
 * @param {string}   [props.icon]           Classe Font Awesome posée avant le titre.
 * @param {string}   [props.headerClassName] Ex. `text-bg-danger`, `bg-success`.
 * @param {boolean}  [props.lightClose=false] Croix blanche (en-tête coloré foncé).
 * @param {string}   [props.closeLabel='Close'] Libellé de la croix (lecteurs d'écran).
 * @param {'sm'|'lg'|'xl'} [props.size]
 * @param {boolean}  [props.centered]
 * @param {boolean}  [props.scrollable]
 * @param {string}   [props.fullscreen]     Ex. `md-down` → `modal-fullscreen-md-down`.
 * @param {number}   [props.zIndex]         z-index de la fenêtre ; le fond est posé juste en dessous.
 * @param {React.ReactNode} [props.footer]  Contenu de `modal-footer` (absent = pas de pied).
 * @param {string}   [props.bodyClassName]
 * @param {object}   [props.bodyStyle]
 * @param {string}   [props.contentClassName]
 * @param {boolean}  [props.closeOnEscape=false]
 * @param {boolean}  [props.closeOnBackdrop=false]
 * @param {boolean}  [props.closeDisabled=false]  Croix grisée et Échap sans effet (envoi en cours).
 * @param {Function} [props.onSubmit]       Fait de `modal-content` un `<form>` (corps et pied dedans).
 * @param {boolean}  [props.withBody=true]  Faux : `children` rendus tels quels dans `modal-content`
 *                                          (formulaire qui enveloppe corps et pied).
 */
export default function Modal({
    onClose,
    title,
    icon,
    titleClassName = '',
    headerClassName = '',
    lightClose = false,
    closeLabel = 'Close',
    size,
    centered = false,
    scrollable = false,
    fullscreen,
    zIndex,
    footer,
    bodyClassName = '',
    bodyStyle,
    contentClassName = '',
    closeOnEscape = false,
    closeOnBackdrop = false,
    closeDisabled = false,
    withBody = true,
    onSubmit,
    children,
}) {
    const titleId = useId();
    const modalRef = useRef(null);
    const token = useRef({});
    const latest = useRef({ onClose, closeOnEscape, closeDisabled });
    latest.current = { onClose, closeOnEscape, closeDisabled };

    useEffect(() => {
        const self = token.current;
        stack.push(self);
        const previous = document.activeElement;
        if (modalRef.current && !modalRef.current.contains(document.activeElement)) {
            modalRef.current.focus({ preventScroll: true });
        }

        const onKey = (event) => {
            if (event.key !== 'Escape' || stack[stack.length - 1] !== self) return;
            const { onClose: close, closeOnEscape: enabled, closeDisabled: disabled } = latest.current;
            if (!enabled || disabled || !close) return;
            event.stopPropagation();
            close();
        };
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            const index = stack.indexOf(self);
            if (index !== -1) stack.splice(index, 1);
            if (previous && typeof previous.focus === 'function' && document.contains(previous)) {
                previous.focus({ preventScroll: true });
            }
        };
    }, []);

    const dialogClass = [
        'modal-dialog',
        size ? `modal-${size}` : '',
        centered ? 'modal-dialog-centered' : '',
        scrollable ? 'modal-dialog-scrollable' : '',
        fullscreen ? `modal-fullscreen-${fullscreen}` : '',
    ].filter(Boolean).join(' ');

    const Content = onSubmit ? 'form' : 'div';

    const onBackdrop = (event) => {
        if (closeOnBackdrop && !closeDisabled && event.target === event.currentTarget) onClose?.();
    };

    return (
        <>
            <div className="modal-backdrop fade show" style={zIndex ? { zIndex: zIndex - 1 } : undefined} />
            <div
                ref={modalRef}
                className="modal show d-block"
                tabIndex="-1"
                role="dialog"
                aria-modal="true"
                aria-labelledby={title ? titleId : undefined}
                style={zIndex ? { zIndex } : undefined}
                onMouseDown={onBackdrop}
            >
                <div className={dialogClass}>
                    <Content className={`modal-content ${contentClassName}`.trim()} {...(onSubmit ? { onSubmit } : {})}>
                        {(title || onClose) && (
                            <div className={`modal-header ${headerClassName}`.trim()}>
                                {title && (
                                    <h5 className={`modal-title ${titleClassName}`.trim()} id={titleId}>
                                        {icon && <i className={`${icon} me-2`} />}
                                        {title}
                                    </h5>
                                )}
                                {onClose && (
                                    <button
                                        type="button"
                                        className={`btn-close${lightClose ? ' btn-close-white' : ''}`}
                                        aria-label={closeLabel}
                                        disabled={closeDisabled}
                                        onClick={() => onClose()}
                                    />
                                )}
                            </div>
                        )}
                        {withBody ? (
                            <>
                                <div className={`modal-body ${bodyClassName}`.trim()} style={bodyStyle}>{children}</div>
                                {footer && <div className="modal-footer">{footer}</div>}
                            </>
                        ) : children}
                    </Content>
                </div>
            </div>
        </>
    );
}
