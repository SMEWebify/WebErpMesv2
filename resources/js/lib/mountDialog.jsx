import { createRoot } from 'react-dom/client';

/**
 * Ouvre une fenêtre React hors de l'arbre de l'écran et attend sa réponse.
 * `render(close)` rend la fenêtre ; elle appelle `close(résultat)` pour se fermer.
 * Partagé par les fenêtres de motif (passe-droits, perte, annulation).
 */
export function mountDialog(render) {
    return new Promise(resolve => {
        const host = document.createElement('div');
        document.body.appendChild(host);
        const root = createRoot(host);
        const close = (result) => {
            root.unmount();
            host.remove();
            resolve(result);
        };
        root.render(render(close));
    });
}
