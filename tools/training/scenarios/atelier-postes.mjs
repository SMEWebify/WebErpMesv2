// Guide « La tablette d'atelier » : accueil /workshop et ses tuiles, écran Poste (file des
// opérations d'une machine), réception fournisseur à l'atelier puis mise en stock avec coulée,
// documents (fiche suiveuse, bons d'envoi), non-conformité au poste, déclaration de découpe
// et écran de scan. L'écran de suivi d'une opération est couvert par le guide « atelier ».
// Données : atelier-postes-setup.php (poste [FORMATION] Pliage, tôle [FORMATION] en stock,
// commande d'achat [FORMATION] à réceptionner), recréées à chaque passage.
// Gestes évités : la non-conformité n'est pas envoyée (notification e-mail possible), aucun
// code n'est scanné (le mode « Début / fin » démarrerait une opération).
// Usage : node tools/training/scenarios/atelier-postes.mjs   (HEADED=1 pour voir le navigateur)
import { execFileSync } from 'node:child_process';
import { readEnv, openSession, settle } from '../lib.mjs';

const env = readEnv();
const BASE = (process.env.TRAINING_URL || env.TRAINING_URL || env.APP_URL || 'http://127.0.0.1:8001').replace(/\/$/, '');
const PHP = process.env.TRAINING_PHP || 'C:/laragon/bin/php/php-8.4.26-nts-Win32-vs17-x64/php.exe';
const u = p => `${BASE}/fr${p}`;
const tinker = code => execFileSync(PHP, ['artisan', 'tinker', '--execute', code]).toString().trim().split('\n').pop();

const data = JSON.parse(tinker("require base_path('tools/training/scenarios/atelier-postes-setup.php');"));
console.log('Données', data);

const { browser, page, shot, save } = await openSession({ baseUrl: BASE, outDir: 'resources/guides/atelier-postes' });

async function step(title, fn) {
    console.log(`▶ ${title}`);
    try {
        await fn();
    } catch (e) {
        await page.screenshot({ path: 'storage/logs/training-ERREUR.png', fullPage: true }).catch(() => {});
        save({ scenario: 'atelier-postes', failedAt: title, error: String(e), data });
        console.error(`✖ ${title}\n${e}`);
        await browser.close();
        process.exit(1);
    }
}

// Éléments d'une liste qui ne contiennent pas `keep` : retirés de l'affichage avant la capture
// (données d'autres parcours). `up` remonte au conteneur à cacher (colonne de grille).
async function hideOthers(selector, keep = '[FORMATION]', up = null) {
    await page.locator(selector).evaluateAll((els, [k, u]) => els.forEach(el => {
        if (!el.textContent.includes(k)) (u ? el.closest(u) : el).style.setProperty('display', 'none', 'important');
    }), [keep, up]);
}
// Écran plus haut le temps d'une capture : formulaire entier, bouton de validation compris.
async function tall(height, fn) {
    await page.setViewportSize({ width: 1440, height });
    try { await fn(); } finally { await page.setViewportSize({ width: 1440, height: 900 }); }
}

await step('Connexion', async () => {
    await page.goto(u('/login'));
    await page.fill('input[name="email"]', env.TRAINING_EMAIL);
    await page.fill('input[name="password"]', env.TRAINING_PASSWORD);
    await Promise.all([page.waitForURL(/dashboard/), page.click('button[type=submit]')]);
    await settle(page);
});

await step('1. Accueil atelier', async () => {
    await page.goto(u('/workshop'));
    await settle(page);
    await shot('accueil-tuiles', {
        title: 'Accueil atelier : les tuiles',
        highlight: [
            page.locator('.ws-tile--scan'), page.locator('.ws-tile--station'), page.locator('.ws-tile--receipt'),
            page.locator('.ws-tile--documents'), page.locator('.ws-tile--cut'),
        ],
    });
});

await step('2. Poste : choix de la machine', async () => {
    await page.goto(u('/workshop/Station'));
    await settle(page);
    const mine = page.locator('a.ws-station-pick', { hasText: '[FORMATION] Presse plieuse 1' });
    await shot('poste-choix', { title: 'Quel est ce poste ? Choix de la machine de la tablette', highlight: mine });
    await mine.click();
    await settle(page);
});

await step('3. Poste : file des opérations', async () => {
    await page.locator('.ws-station-task').first().waitFor();
    await shot('poste-file', {
        title: 'File du poste : l’opération en cours, puis celles à suivre',
        highlight: [
            page.locator('.ws-station-task--running').first(),
            page.locator('.ws-station-task', { hasText: 'Cornière' }).first(),
            page.getByRole('link', { name: /Changer de poste/ }),
        ],
    });
});

await step('4. Réception : choix du fournisseur', async () => {
    await page.goto(u('/workshop/Receipt'));
    await settle(page);
    const supplier = page.locator('a.ws-receipt-supplier', { hasText: data.supplier_label });
    await hideOthers('a.ws-receipt-supplier', '[FORMATION]', '.col-12');
    await hideOthers('a.list-group-item[href*="/Receipt/"]');
    const toStock = page.locator('.card', { hasText: 'Réceptions à ranger' });
    if (await toStock.count() && !(await toStock.locator('a.list-group-item:visible').count())) {
        await toStock.evaluate(el => { el.style.display = 'none'; });
    }
    await shot('reception-fournisseur', {
        title: 'Réception : quel fournisseur livre ?',
        highlight: [supplier, ...(await toStock.locator('a.list-group-item:visible').count() ? [toStock] : [])],
    });
    await supplier.click();
    await settle(page);
});

await step('5. Réception : lignes et BL', async () => {
    const form = page.locator('#ws-receipt-form');
    const mine = form.locator('label.ws-receipt-line', { hasText: data.purchase });
    const count = await mine.count();
    for (let i = 0; i < count; i += 1) await mine.nth(i).locator('input[type=checkbox]').check();
    await page.fill('#ws-receipt-dn', '[FORMATION] BL 4512');
    // Lignes d'autres commandes [FORMATION] du même fournisseur (passages précédents) : cachées.
    await hideOthers('#ws-receipt-form label.ws-receipt-line', data.purchase);
    await tall(1050, () => shot('reception-lignes', {
        title: 'Cocher ce qui est arrivé, n° et photo du bon de livraison',
        highlight: [mine.first(), page.locator('#ws-receipt-dn'), page.locator('#ws-receipt-file'), form.locator('button[type=submit]')],
    }));
    await Promise.all([page.waitForURL(/\/Receipt\/\d+\/Stock/), form.locator('button[type=submit]').click()]);
    await settle(page);
});

await step('6. Mise en stock avec coulée', async () => {
    const card = page.locator('.card', { has: page.locator('input[name="heat_number"]') }).filter({ hasText: 'FORM-TOLE-S235-2-3015' }).first();
    const target = card.locator('select[name="target"]');
    if (!(await target.inputValue())) {
        await target.selectOption({ index: 1 });
    }
    await card.locator('input[name="heat_number"]').fill('F-41208');
    await card.locator('input[name="supplier_batch_code"]').fill('L-2026-118');
    await shot('mise-en-stock', {
        title: 'Mise en stock : emplacement, coulée, lot fournisseur, « Ranger »',
        highlight: [target, card.locator('input[name="heat_number"]'), card.locator('input[name="supplier_batch_code"]'), card.getByRole('button', { name: /Ranger/ })],
    });
    await Promise.all([page.waitForLoadState('load'), card.getByRole('button', { name: /Ranger/ }).click()]);
    await settle(page);
    await shot('mise-en-stock-rangee', {
        title: 'Article rangé ; les autres lignes attendent, ou « Finir plus tard »',
        highlight: [page.locator('.text-success', { hasText: 'Rangé' }).first(), page.getByRole('link', { name: /Finir plus tard/ })],
    });
});

await step('7. Documents', async () => {
    await page.goto(u('/workshop/Documents'));
    await settle(page);
    await hideOthers('a[href*="/ProductionSheet"]');
    await hideOthers('a[href*="/Documents/Subcontracting/"]');
    // La commande du guide et deux autres suffisent à la capture.
    await page.locator('a[href*="/ProductionSheet"]:visible').evaluateAll(els => els
        .filter(el => !el.textContent.includes('OR-FORM-ATELIER')).slice(2)
        .forEach(el => { el.style.setProperty('display', 'none', 'important'); }));
    await shot('documents', {
        title: 'Documents : fiches suiveuses des commandes en cours, bons d’envoi',
        highlight: [
            page.locator('input[name="q"]'),
            page.locator('a[href*="/ProductionSheet"]', { hasText: 'OR-FORM-ATELIER' }),
            page.locator('a[href*="/Documents/Subcontracting/"]:visible').first(),
        ],
    });
});

await step('8. Non-conformité au poste', async () => {
    await page.goto(u(`/workshop/Task/Statu/Id/${data.bend_running}`));
    await page.locator('#task-statu-app').waitFor();
    await settle(page);
    const nc = page.locator('a.ts-btn', { hasText: /non conformit/i }).first();
    const sheet = page.locator('a.ts-btn', { hasText: /Fiche suiveuse/ }).first();
    await shot('tache-fiche-suiveuse', { title: 'Écran de l’opération : bouton « Fiche suiveuse »', highlight: sheet });
    await shot('tache-nc', { title: 'Carte Qualité : « Nouvelle non conformité »', highlight: nc });
    await nc.click();
    await settle(page);
    await page.fill('#ws-nc-qty', '2');
    await page.fill('#ws-nc-description', '[FORMATION] Angle de pliage à 92° au lieu de 90° sur les deux dernières pièces.');
    const failures = await page.locator('#ws-nc-failure option').count();
    if (failures > 1) await page.selectOption('#ws-nc-failure', { index: 1 });
    // Formulaire rempli pour la capture, jamais envoyé (la notification peut partir par e-mail).
    await shot('nc-formulaire', {
        title: 'Déclarer une non-conformité : pièces, défaut, description, photos',
        highlight: [page.locator('#ws-nc-qty'), page.locator('#ws-nc-failure'), page.locator('#ws-nc-description'), page.locator('#ws-nc-photos'), page.getByRole('button', { name: /Déclarer/ })],
    });
});

await step('9. Déclarer une découpe', async () => {
    await page.goto(u('/workshop/Cut'));
    await settle(page);
    await shot('decoupe-source', {
        title: 'Déclarer une découpe : programme d’une commande, programme déposé ou saisie',
        highlight: [page.locator('label.btn', { hasText: /Déposer un programme/ }), page.getByRole('button', { name: /Sans programme/ })],
    });

    // Depuis l'opération de matière : article et tâche préremplis.
    await page.goto(u(`/workshop/Cut?task=${data.material}`));
    await settle(page);
    await page.locator('#cut-sheets').waitFor();
    await settle(page);
    await page.fill('#cut-sheets', '1');
    await page.fill('#cut-usage', '78');
    await page.fill('#cut-name', '[FORMATION] PLATINE-24');
    const partRow = page.locator('table tbody tr').first();
    await partRow.locator('input[type=number]').fill('24');
    await page.getByRole('button', { name: /Ajouter une chute/ }).click();
    const remnant = page.locator('.card', { hasText: 'Chutes remises en stock' }).locator('.d-flex.align-items-center').last();
    await remnant.locator('input[aria-label="X"]').fill('1200');
    await remnant.locator('input[aria-label="Y"]').fill('600');
    await tall(1100, () => shot('decoupe-saisie', {
        title: 'Tôle proposée, nombre de tôles, pièces sur la tâche, chute rendue au stock',
        highlight: [
            page.locator('select[aria-label="Pièce sortie du stock"]'), page.locator('#cut-sheets'),
            partRow, remnant, page.getByRole('button', { name: /Valider la découpe/ }),
        ],
    }));
    await page.getByRole('button', { name: /Valider la découpe/ }).click();
    await settle(page);
    await page.locator('.alert-success').first().waitFor();
    await shot('decoupe-validee', { title: 'Découpe enregistrée', highlight: page.locator('.alert-success').first() });
});

await step('10. Écran de scan', async () => {
    await page.goto(u('/workshop/Scan'));
    await settle(page);
    await page.locator('#scan-station-app input').first().waitFor();
    await shot('scan', {
        title: 'Écran de scan : mode, champ de scan, derniers scans',
        highlight: page.locator('#scan-station-app input').first(),
    });
});

save({ scenario: 'atelier-postes', data, finishedAt: new Date().toISOString() });
console.log('✔ Parcours terminé', data);
await browser.close();
