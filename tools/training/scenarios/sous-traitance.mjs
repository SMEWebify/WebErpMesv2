// Guide « Envoyer des pièces en sous-traitance » : opération sous-traitée dans la gamme →
// commande d'achat (écran Demande d'achat) → bon d'envoi depuis la fiche commande d'achat →
// lignes, en-tête, PDF → envoi (opérations « Outsourced ») → pièces chez le sous-traitant et
// retour en retard → second bon créé depuis l'index, envoyé puis annulé avec un motif →
// réception de la commande d'achat.
// Données : sous-traitance-setup.php (poste [FORMATION] de type 7, sous-traitant [FORMATION]
// qualifié, commande client [FORMATION] avec une ligne neuve de 20 garde-corps à chaque passage).
// La commande d'achat est passée « En commande » par tinker (aucune flèche de statut cliquée),
// et le retour prévu du premier bon est antidaté par tinker pour montrer un retour en retard.
// Usage : node tools/training/scenarios/sous-traitance.mjs   (HEADED=1 pour voir le navigateur)
//         TRAINING_URL=http://127.0.0.1:8003 pour viser un autre port local.
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { readEnv, openSession, field, settle } from '../lib.mjs';

const env = readEnv();
const BASE = (process.env.TRAINING_URL || env.TRAINING_URL || env.APP_URL || 'http://127.0.0.1:8001').replace(/\/$/, '');
const PHP = process.env.TRAINING_PHP || 'C:/laragon/bin/php/php-8.4.26-nts-Win32-vs17-x64/php.exe';
const OUT = 'resources/guides/sous-traitance';
const u = p => `${BASE}/fr${p}`;
const idFrom = (url, seg) => url.match(new RegExp(`/${seg}/(\\d+)`))?.[1];
const inDays = d => new Date(Date.now() + d * 86400000).toISOString().slice(0, 10);
const tinker = code => execFileSync(PHP, ['artisan', 'tinker', '--execute', code]).toString().trim().split('\n').pop();

const data = JSON.parse(tinker("require base_path('tools/training/scenarios/sous-traitance-setup.php');"));
console.log('Données', data);
const stamp = new Date().toISOString().slice(5, 16).replace(/[-T:]/g, '');

const { browser, page, shot: rawShot, save } = await openSession({ baseUrl: BASE, outDir: OUT });
// Logo de la société déposé sur l'instance locale : remplacé par celui de Nest2Prod sur les
// captures (les guides partent sur le wiki public).
const shot = async (slug, opts) => {
    await page.evaluate(() => document.querySelectorAll('img[src*="images/factory/"]').forEach(img => { img.src = '/img/nest2prod_logo_seul.png'; })).catch(() => {});
    await page.waitForTimeout(200);
    return rawShot(slug, opts);
};
// Valeurs à masquer dans le rendu du PDF (dessiné sur un canvas, hors de portée du masque de shot()).
const FACTORY = JSON.parse(tinker("echo json_encode(App\\Models\\Admin\\Factory::first()?->only(['address','zipcode','city','mail','phone_number']) ?? []);"));
const PDF_PRIVATE = [...(env.TRAINING_PRIVATE || '').split('|'), ...Object.values(FACTORY)].map(v => String(v ?? '').trim()).filter(v => v.length >= 4);
const ids = {};

async function step(title, fn) {
    console.log(`▶ ${title}`);
    try {
        await fn();
    } catch (e) {
        await page.screenshot({ path: 'storage/logs/training-ERREUR.png', fullPage: true }).catch(() => {});
        save({ scenario: 'sous-traitance', failedAt: title, error: String(e), data, ids });
        console.error(`✖ ${title}\n${e}`);
        await browser.close();
        process.exit(1);
    }
}

// Rend la 1re page d'un PDF de l'application avec pdf.js (servi depuis node_modules sous
// l'origine de l'application, pour que le PDF soit lu avec la session).
async function showPdf(pdfUrl) {
    const dist = path.resolve('node_modules/pdfjs-dist/build');
    await page.route(`${BASE}/__training_pdf/**`, async route => {
        const name = new URL(route.request().url()).pathname.split('/').pop();
        if (name === 'view.html') {
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><body style="margin:0;background:#6c757d">
<canvas id="c" style="display:block;margin:12px auto;box-shadow:0 0 8px #0006"></canvas>
<script type="module">
import * as pdfjs from '/__training_pdf/pdf.mjs';
pdfjs.GlobalWorkerOptions.workerSrc = '/__training_pdf/pdf.worker.mjs';
const doc = await pdfjs.getDocument({ url: ${JSON.stringify(pdfUrl)} }).promise;
const pg = await doc.getPage(1);
const vp = pg.getViewport({ scale: 1.45 });
const c = document.getElementById('c'); c.width = vp.width; c.height = vp.height;
await pg.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
const hide = ${JSON.stringify(PDF_PRIVATE)};
const ctx = c.getContext('2d');
for (const it of (await pg.getTextContent()).items) {
    const str = (it.str || '').trim();
    if (str.length < 3 || !hide.some(v => str.includes(v) || v.includes(str))) continue;
    const [x, y] = vp.convertToViewportPoint(it.transform[4], it.transform[5]);
    const h = Math.hypot(it.transform[2], it.transform[3]) * vp.scale;
    ctx.fillStyle = '#adb5bd';
    ctx.fillRect(x - 2, y - h - 1, it.width * vp.scale + 4, h + 4);
}
document.body.dataset.done = '1';
</script></body></html>` });
        }
        return route.fulfill({ contentType: 'text/javascript', body: fs.readFileSync(path.join(dist, name)) });
    });
    const log = m => console.log(`  pdf.js : ${m.text?.() ?? m}`);
    page.on('console', log);
    page.on('pageerror', log);
    await page.goto(`${BASE}/__training_pdf/view.html`);
    await page.waitForSelector('body[data-done="1"]', { state: 'attached', timeout: 30000 });
    page.off('console', log);
    page.off('pageerror', log);
}

await step('Connexion', async () => {
    await page.goto(u('/login'));
    await page.fill('input[name="email"]', env.TRAINING_EMAIL);
    await page.fill('input[name="password"]', env.TRAINING_PASSWORD);
    await Promise.all([page.waitForURL(/dashboard/), page.click('button[type=submit]')]);
    await settle(page);
});

await step('1. Opération sous-traitée dans la gamme', async () => {
    await page.goto(u(`/task/order_lines_id/${data.order}/show/${data.line}`));
    await settle(page);
    await page.waitForTimeout(800);
    const row = page.locator('tr', { hasText: 'Galvanisation à chaud' }).first();
    await shot('gamme-operation', { title: 'Gamme de la ligne : opération « Galvanisation à chaud » sur un poste de sous-traitance', highlight: row });
});

await step("2. Commande d'achat de la sous-traitance", async () => {
    await page.goto(u('/purchases/request'));
    await settle(page);
    const type = field(page, 'Type de document', 'select');
    await type.selectOption('PU');
    await settle(page);
    const supplier = field(page, 'Commande achat — Fournisseur', 'select');
    const label = (await supplier.locator('option').allTextContents()).find(t => t.includes(data.supplier_label));
    await supplier.selectOption({ label });
    const lib = field(page, 'Libellé', 'input');
    await lib.fill(`[FORMATION] Galvanisation garde-corps ${stamp}`);
    const box = page.locator(`#task-${data.sub}`);
    await box.check();
    const submit = page.locator('button[type=submit].btn-success').first();
    const row = page.locator('tr', { has: box });
    await shot('commande-achat-operation', { title: 'Demande d’achat : cocher l’opération sous-traitée', highlight: [row.locator('td').nth(3), box] });
    await shot('commande-achat-creation', { title: 'Demande d’achat : type « Commande achat », sous-traitant, libellé', highlight: [type, supplier, lib, submit] });
    await Promise.all([page.waitForURL(/\/purchases\/\d+$/, { timeout: 30000 }), submit.click()]);
    ids.purchase = idFrom(page.url(), 'purchases');
    ids.purchaseCode = tinker(`echo App\\Models\\Purchases\\Purchases::find(${ids.purchase})->code;`);
    await settle(page);
    // La commande part chez le sous-traitant : « En commande », sans cliquer les flèches de statut.
    tinker(`$p = App\\Models\\Purchases\\Purchases::find(${ids.purchase}); $p->statu = 2; $p->save(); echo 'ok';`);
});

await step("3. Bon d'envoi depuis la commande d'achat", async () => {
    await page.goto(u(`/purchases/${ids.purchase}`));
    await settle(page);
    const card = page.locator('.card', { hasText: 'Préparer un bon d\'envoi' }).last();
    const prepare = card.getByRole('button', { name: /Préparer un bon d'envoi/ });
    await shot('commande-achat-carte', { title: 'Fiche commande d’achat : carte « Sous-traitance »', highlight: [card, prepare] });
    await Promise.all([page.waitForURL(/\/purchases\/subcontracting\/\d+$/, { timeout: 30000 }), prepare.click()]);
    ids.shipment = idFrom(page.url(), 'subcontracting');
    await settle(page);
    await shot('bon-preparation', { title: 'Bon d’envoi en préparation : opération reprise avec ses 20 pièces et le poids' });
});

await step('4. Lignes et en-tête du bon', async () => {
    const qty = page.locator('input[name="qty"][form^="line-"]').first();
    await qty.fill('12');
    const weight = page.locator('input[name="weight_kg"][form^="line-"]').first();
    await weight.fill('78');
    const comment = page.locator('input[name="comment"][form^="line-"]').first();
    await comment.fill('Premier lot : 12 pièces');
    const saveLine = page.locator('button[form^="line-"].btn-outline-primary').first();
    await shot('bon-ligne', { title: 'Envoyer 12 pièces sur 20 : pièces, poids, précision, puis disquette', highlight: [qty, weight, saveLine] });
    await saveLine.click();
    await settle(page);

    await page.locator('#s_return').fill(inDays(10));
    await page.locator('#s_packages').fill('2');
    await page.locator('#s_carrier').fill('Transports Le Goff');
    await page.locator('#s_comment').fill('Galvanisation à chaud selon NF EN ISO 1461. Pièces à retourner avec ce bon.');
    const submit = page.locator('form[action$="/subcontracting/' + ids.shipment + '"]').getByRole('button', { name: 'Soumettre' });
    await shot('bon-entete', { title: 'En-tête du bon : retour prévu, colis, transporteur, commentaire', highlight: [page.locator('#s_return'), page.locator('#s_packages'), page.locator('#s_carrier'), submit] });
    await submit.click();
    await settle(page);
    const pdf = page.locator('a', { hasText: 'PDF' }).first();
    await shot('bon-pdf-bouton', { title: 'Bon enregistré : bouton « PDF » pour l’imprimer', highlight: pdf });
});

await step("5. PDF du bon d'envoi", async () => {
    const back = page.url();
    await showPdf(`${BASE}/fr/purchases/subcontracting/${ids.shipment}/pdf`);
    await shot('bon-pdf', { title: 'PDF du bon d’envoi : aucune valeur, juste les pièces, la commande d’achat et les signatures' });
    await page.unroute(`${BASE}/__training_pdf/**`);
    await page.goto(back);
    await settle(page);
});

await step('6. Envoyer', async () => {
    const ship = page.locator('button.btn-teal', { hasText: 'Envoyer' });
    await shot('bon-envoyer', { title: 'Bouton « Envoyer » : lignes figées, opérations chez le sous-traitant', highlight: ship });
    await ship.click();
    await page.waitForLoadState('load');
    await settle(page);
    const banner = page.locator('.alert-success', { hasText: 'Envoyé le' }).first();
    const status = page.locator('td .small', { hasText: 'Outsourced' }).first();
    await shot('bon-envoye', { title: 'Bon envoyé : bandeau vert, opération passée en « Outsourced »', highlight: [banner, status] });
});

await step('7. Pièces chez le sous-traitant', async () => {
    // Retour prévu dépassé, pour montrer l'alerte de retard.
    tinker(`App\\Models\\Purchases\\SubcontractShipment::whereKey(${ids.shipment})->update(['planned_return_date' => now()->subDays(2)->toDateString()]); echo 'ok';`);
    await page.goto(u(`/purchases/subcontracting?companies_id=${data.supplier}`));
    await settle(page);
    const row = page.locator('tr', { hasText: 'Galvanisation à chaud' }).first();
    const late = row.locator('.badge.text-bg-danger');
    await shot('pieces-chez-sous-traitant', { title: 'Acheter › Sous-traitance : 12 pièces chez le sous-traitant, retour en retard', highlight: [row, late] });
});

await step("8. Second bon depuis l'index, puis annulation", async () => {
    const supplier = page.locator('#companies_id');
    const label = (await supplier.locator('option').allTextContents()).find(t => t.includes(data.supplier_label));
    await supplier.selectOption({ label });
    const create = page.getByRole('button', { name: 'Créer le bon' });
    await shot('nouveau-bon', { title: 'Carte « Nouveau bon d’envoi » : choisir le sous-traitant, « Créer le bon »', highlight: [supplier, create] });
    await Promise.all([page.waitForURL(/\/purchases\/subcontracting\/\d+$/, { timeout: 30000 }), create.click()]);
    ids.shipment2 = idFrom(page.url(), 'subcontracting');
    await settle(page);

    const op = page.locator('#purchase_line_id');
    const opLabel = (await op.locator('option').allTextContents()).find(t => t.includes('Galvanisation à chaud'));
    await op.selectOption({ label: opLabel });
    const add = page.getByRole('button', { name: 'Ajouter une opération' });
    await shot('ajouter-operation', { title: 'Bon vide : « Ajouter une opération » (reste 8 pièces)', highlight: [op, page.locator('#add_qty'), add] });
    await add.click();
    await settle(page);

    await page.locator('button.btn-teal', { hasText: 'Envoyer' }).click();
    await page.waitForLoadState('load');
    await settle(page);

    const reason = page.locator('#cancel_reason');
    await reason.fill('Transporteur non passé, pièces restées à l’atelier');
    const cancel = page.getByRole('button', { name: /Annuler l'envoi/ });
    await shot('annuler-envoi', { title: 'Annuler un bon envoyé : motif obligatoire', highlight: [reason, cancel] });
    await cancel.click();
    await page.waitForLoadState('load');
    await settle(page);
    const banner = page.locator('.alert-secondary', { hasText: 'Annulé le' }).first();
    await shot('bon-annule', { title: 'Bon annulé : date, auteur et motif conservés', highlight: banner });
});

await step('9. Réception de la commande d’achat', async () => {
    await page.goto(u('/purchases/waiting/receipt'));
    await settle(page);
    const supplier = field(page, 'Trie Tiers', 'select');
    const label = (await supplier.locator('option').allTextContents()).find(t => t.includes(data.supplier_label));
    await supplier.selectOption({ label });
    await settle(page);
    await field(page, 'Nom du bon de livraison', 'input').fill(`BL GALVA ${stamp}`);
    await field(page, 'Utilisateur responsable', 'select').selectOption({ index: 1 });
    // Seule la ligne de la commande d'achat de ce passage.
    const line = page.locator('tr', { hasText: ids.purchaseCode }).first();
    const box = line.locator('input[id^="line-"]');
    await box.check();
    const create = page.getByRole('button', { name: 'Nouveau reçu', exact: true });
    await shot('reception', { title: '« En attente de réception » : le retour se saisit comme toute réception', highlight: [supplier, field(page, 'Nom du bon de livraison', 'input'), box, create] });
    await Promise.all([page.waitForURL(/\/purchases\/receipt\/\d+/, { timeout: 30000 }), create.click()]);
    ids.receipt = idFrom(page.url(), 'receipt');
    await settle(page);
    const rating = page.locator('.modal.show', { has: page.locator('#receipt-rating-title') });
    if (await rating.count()) {
        await rating.getByRole('button', { name: /Plus tard/ }).click().catch(() => {});
        await settle(page);
    }

    await page.goto(u(`/purchases/subcontracting?companies_id=${data.supplier}`));
    await settle(page);
    const out = page.locator('.card', { hasText: 'Pièces chez les sous-traitants' }).first();
    await shot('apres-reception', { title: 'Après la réception : plus aucune pièce chez le sous-traitant', highlight: out });
});

save({ scenario: 'sous-traitance', data, ids, finishedAt: new Date().toISOString() });
console.log('✔ Parcours terminé', ids);
await browser.close();
