/*
 * Easter egg : taper « G00 » (ou « G0 ») dans la recherche de la barre du haut fait
 * tomber une pluie de copeaux métalliques au lieu de lancer la recherche.
 *
 * - 100 % côté navigateur : aucune requête, aucune route, aucune donnée touchée.
 * - Désactivable par instance : EASTER_EGGS=false dans .env (config branding.easter_eggs).
 * - Respecte prefers-reduced-motion (quelques copeaux qui apparaissent puis s'effacent,
 *   sans chute ni rotation).
 * - Chargé par le layout maître AdminLTE, donc présent sur toutes les pages qui ont la barre.
 */
(() => {
    'use strict';

    if (window.__wemG00) return; // une seule installation, même si le script est inclus deux fois
    window.__wemG00 = true;

    const TRIGGER = /^g0?0$/i;
    const COUNT = 70;
    const DURATION_MIN = 1800;
    const DURATION_MAX = 3400;

    // Teintes réelles de copeaux : acier brut, acier bleui par la chaleur, paille, laiton, alu.
    const COLORS = ['#aeb6bf', '#8d99a6', '#5b6f9c', '#c9a45c', '#b8863b', '#d9dde1'];

    // Formes de copeaux : boucle, spirale serrée, virgule, ressort.
    const SHAPES = [
        'M4 20 C4 8 20 4 22 14 C24 22 12 24 12 16 C12 12 17 11 17 15',
        'M14 14 m-2 0 a2 2 0 1 1 4 0 a4 4 0 1 1 -8 0 a6 6 0 1 1 12 0 a8 8 0 1 1 -16 0',
        'M3 22 C8 22 12 18 13 12 C14 6 19 3 24 4',
        'M2 14 c3 -8 5 8 8 0 c3 -8 5 8 8 0 c3 -8 5 8 8 0',
    ];

    let running = false;

    const rand = (min, max) => min + Math.random() * (max - min);
    const pick = (list) => list[Math.floor(Math.random() * list.length)];

    function makeChip(reduced) {
        const size = rand(14, 30);
        const svgNs = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(svgNs, 'svg');
        svg.setAttribute('viewBox', '0 0 28 28');
        svg.setAttribute('width', size);
        svg.setAttribute('height', size);
        svg.style.position = 'absolute';
        svg.style.left = `${rand(0, 100)}vw`;
        svg.style.top = reduced ? `${rand(5, 85)}vh` : `-${size + 10}px`;
        svg.style.overflow = 'visible';
        svg.style.filter = 'drop-shadow(0 1px 1px rgba(0,0,0,.35))';

        const path = document.createElementNS(svgNs, 'path');
        path.setAttribute('d', pick(SHAPES));
        path.setAttribute('fill', 'none');
        path.setAttribute('stroke', pick(COLORS));
        path.setAttribute('stroke-width', rand(1.6, 2.8).toFixed(1));
        path.setAttribute('stroke-linecap', 'round');
        svg.appendChild(path);
        return svg;
    }

    function animateChip(chip, reduced) {
        const duration = rand(DURATION_MIN, DURATION_MAX);
        const delay = rand(0, 900);

        if (reduced) {
            return chip.animate(
                [{ opacity: 0 }, { opacity: 1, offset: 0.2 }, { opacity: 1, offset: 0.7 }, { opacity: 0 }],
                { duration: 1600, delay, fill: 'forwards' }
            ).finished;
        }

        const drift = rand(-12, 12);       // dérive latérale en vw
        const spin = rand(360, 1440) * (Math.random() < 0.5 ? -1 : 1);
        const fall = window.innerHeight + 80;

        return chip.animate(
            [
                { transform: 'translate(0, 0) rotate(0deg)', opacity: 1 },
                { transform: `translate(${drift * 0.4}vw, ${fall * 0.5}px) rotate(${spin * 0.5}deg)`, opacity: 1, offset: 0.5 },
                { transform: `translate(${drift}vw, ${fall}px) rotate(${spin}deg)`, opacity: 0.85 },
            ],
            { duration, delay, easing: 'cubic-bezier(.45,.05,.75,.6)', fill: 'forwards' }
        ).finished;
    }

    function shower() {
        if (running) return;
        running = true;

        const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

        const layer = document.createElement('div');
        layer.setAttribute('aria-hidden', 'true');
        layer.className = 'wem-g00-chips';
        Object.assign(layer.style, {
            position: 'fixed',
            inset: '0',
            pointerEvents: 'none',
            overflow: 'hidden',
            zIndex: '2147483000',
        });
        document.body.appendChild(layer);

        const count = reduced ? 18 : COUNT;
        const runs = [];
        for (let i = 0; i < count; i += 1) {
            const chip = makeChip(reduced);
            layer.appendChild(chip);
            runs.push(typeof chip.animate === 'function' ? animateChip(chip, reduced) : Promise.resolve());
        }

        const cleanup = () => {
            layer.remove();
            running = false;
        };
        Promise.allSettled(runs).then(cleanup);
        setTimeout(cleanup, DURATION_MAX + 1500); // filet de sécurité (onglet en arrière-plan…)
    }

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.matches('form.navbar-search')) return;

        const input = form.querySelector('input[type="search"]');
        if (!input || !TRIGGER.test(input.value.trim())) return;

        event.preventDefault();
        input.value = '';
        input.blur();
        shower();
    }, true);
})();
