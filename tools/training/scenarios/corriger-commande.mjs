// Guide « Corriger une commande ou un BL déjà lancés » : suppression refusée d'une ligne livrée,
// annulation du reste non livré (motif, badge, total), annulation d'une ligne de BL (✕),
// report de date (date promise, historique), prix calculé verrouillé sur une ligne livrée.
// Prépare sa propre commande [FORMATION] (2 lignes, une opération) et un BL partiel par l'API ;
// la création du BL elle-même est décrite dans le guide « Facturer et encaisser ».
// Ne clique jamais : flèches de statut, e-mail, corbeilles autres que celle de la démonstration
// du refus (la suppression d'une ligne livrée est refusée par le serveur).
// Usage : TRAINING_URL=http://127.0.0.1:8008 node tools/training/scenarios/corriger-commande.mjs
import { execFileSync } from 'node:child_process';
import { readEnv, openSession, field, settle } from '../lib.mjs';

const env = readEnv();
const BASE = (process.env.TRAINING_URL || env.TRAINING_URL || env.APP_URL || 'http://127.0.0.1:8001').replace(/\/$/, '');
const PHP = process.env.TRAINING_PHP || 'C:/laragon/bin/php/php-8.4.26-nts-Win32-vs17-x64/php.exe';
const EMAIL = process.env.TRAINING_EMAIL || env.TRAINING_EMAIL;
const PASSWORD = process.env.TRAINING_PASSWORD || env.TRAINING_PASSWORD;
if (!EMAIL || !PASSWORD) {
    console.error('TRAINING_EMAIL / TRAINING_PASSWORD manquants (.env)');
    process.exit(1);
}
const SLUG = 'corriger-commande';
const OUT = `resources/guides/${SLUG}`;
const u = p => `${BASE}/fr${p}`;
const stamp = new Date().toISOString().slice(5, 16).replace(/[-T:]/g, '');
const isoIn = days => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);
const tinker = code => JSON.parse(execFileSync(PHP, ['artisan', 'tinker', '--execute', code]).toString().trim().split('\n').pop());

const company = tinker(`
$c = App\\Models\\Companies\\Companies::where('label','like','[FORMATION]%')->where('statu_customer',2)
  ->whereHas('Contacts')->whereHas('Addresses')->orderBy('id')->first();
echo json_encode(['id' => $c?->id, 'label' => $c?->label, 'contact' => $c?->Contacts()->value('id'), 'address' => $c?->Addresses()->value('id')]);
`);
if (!company.id) {
    console.error('Aucune société [FORMATION] cliente : relancer tools/training/scenarios/vente-complete.mjs');
    process.exit(1);
}

const PLT = { code: 'PLT-450', label: 'Platine acier S235 ép. 8 mm, pliée', qty: 10, selling_price: 42 };
const EQR = { code: 'EQR-120', label: 'Équerre de fixation galvanisée', qty: 50, selling_price: 6.5 };
const ids = {};

const { browser, page, shot: rawShot, save } = await openSession({ baseUrl: BASE, outDir: OUT });
// Logo de la société de l'instance (marque du menu latéral) : jamais sur une capture publiée.
const shot = (slug, opts = {}) => rawShot(slug, { ...opts, mask: [...(opts.mask ?? []), page.locator('.sidebar-brand, .brand-link')] });

async function step(title, fn) {
    console.log(`▶ ${title}`);
    try {
        await fn();
    } catch (e) {
        await page.screenshot({ path: 'storage/logs/training-ERREUR.png', fullPage: true }).catch(() => {});
        save({ scenario: SLUG, failedAt: title, error: String(e), ids });
        console.error(`✖ ${title}\n${e}`);
        await browser.close();
        process.exit(1);
    }
}

async function api(method, p, body) {
    return page.evaluate(async ([m, url, b]) => {
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        const r = await fetch(url, {
            method: m,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
            body: b ? JSON.stringify(b) : undefined,
        });
        return { status: r.status, data: await r.json().catch(() => null) };
    }, [method, u(p), body]);
}

const app = '#order-lines-page-app';
const lineRow = code => page.locator(`${app} tbody tr`, { hasText: code }).first();

async function openOrder(hash) {
    await page.goto(u(`/orders/${ids.order}`));
    await settle(page);
    if (hash) {
        await page.locator(`a[href="#${hash}"][data-bs-toggle="tab"]`).first().click();
        await settle(page);
    }
    if (hash === 'Lines') await lineRow(PLT.code).waitFor();
}

async function openMenu(code) {
    await lineRow(code).locator('.dropdown-toggle-split').click();
    await page.locator('.dropdown-menu.show').first().waitFor();
}

async function openLineEdit(code) {
    await openMenu(code);
    await page.locator('.dropdown-menu.show button', { hasText: 'Modifier' }).first().click();
    await page.locator('form#line-drawer-form').waitFor();
    await settle(page);
}

await step('Connexion', async () => {
    await page.goto(u('/login'));
    await page.fill('input[name="email"]', EMAIL);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForURL(/dashboard|setup|settings/), page.click('button[type=submit]')]);
    await settle(page);
});

await step('Préparation : commande, opération et BL partiel', async () => {
    const sd = await page.evaluate(async url => (await fetch(url, { headers: { Accept: 'application/json' } })).json(), u('/orders/json/select-data'));
    let code = sd.next_code_external;
    let res = null;
    for (let attempt = 0; attempt < 30; attempt += 1) {
        res = await api('POST', '/orders/json/store', {
            code, label: `[FORMATION] Corrections ${stamp}`, user_id: 1, type: 1,
            companies_id: company.id, companies_contacts_id: company.contact, companies_addresses_id: company.address,
            accounting_payment_conditions_id: sd.payment_conditions[0].id,
            accounting_payment_methods_id: (sd.payment_methods.find(m => m.default) ?? sd.payment_methods[0]).id,
            accounting_deliveries_id: (sd.deliveries.find(d => d.default) ?? sd.deliveries[0]).id,
            customer_reference: '[FORMATION] CDE-2026-1204',
        });
        if (res.status !== 422 || !res.data?.errors?.code) break;
        code = code.replace(/(\d+)(?!.*\d)/, n => String(Number(n) + 1).padStart(n.length, '0'));
    }
    if (res.status !== 201) throw new Error(`Commande non créée : ${res.status} ${JSON.stringify(res.data)}`);
    ids.order = Number(res.data.redirect.match(/\/(\d+)$/)[1]);
    ids.orderCode = code;
    for (const [i, l] of [PLT, EQR].entries()) {
        const r = await api('POST', `/orders/${ids.order}/lines/json/store`, { ordre: i + 1, discount: 0, delivery_date: isoIn(20), ...l });
        if (r.status >= 300) throw new Error(`Ligne ${l.code} non créée : ${r.status} ${JSON.stringify(r.data)}`);
    }
    const lines = await page.evaluate(async url => {
        const j = await (await fetch(url, { headers: { Accept: 'application/json' } })).json();
        return (j.data || j.lines || j).map(l => ({ id: l.id, code: l.code, task_url: l.task_url }));
    }, u(`/orders/${ids.order}/lines/json`));
    ids.plt = lines.find(l => l.code === PLT.code);
    ids.eqr = lines.find(l => l.code === EQR.code);

    // Une opération sur la platine : la fenêtre des tâches montre alors le réglage du prix calculé.
    await page.goto(new URL(ids.plt.task_url, BASE).href);
    await settle(page);
    await page.locator('button[title="Ajouter — Opération"]').click();
    const f = page.locator('form#techcut-form');
    await f.waitFor();
    const svc = field(f, 'Service', 'select');
    const opts = await svc.locator('option').allTextContents();
    const pick = opts.findIndex(t => /pli|laser|découpe/i.test(t));
    await svc.selectOption({ index: pick > 0 ? pick : 1 });
    await field(f, 'N° ordre').fill('10');
    await f.getByPlaceholder("Libellé de l'opération").fill('Découpe et pliage');
    await field(f, 'Temps de réglage').fill('0.25');
    await field(f, 'Temps unitaire').fill('0.1');
    const cost = field(f, 'Coût unitaire');
    const price = field(f, 'Prix unitaire');
    if (!(parseFloat(await cost.inputValue()) > 0)) await cost.fill('30');
    if (!(parseFloat(await price.inputValue()) > 0)) await price.fill('42');
    const [resp] = await Promise.all([page.waitForResponse(r => r.url().endsWith('/task') && r.request().method() === 'POST'), f.locator('button[type=submit]').click()]);
    if (!resp.ok()) throw new Error(`Opération refusée (${resp.status()}) : ${await resp.text()}`);
    await settle(page);

    // BL partiel : 4 platines sur 10, toutes les équerres.
    const bl = await api('POST', '/deliverys/request/store', {
        code: `BL-FORM-${stamp}`, label: `[FORMATION] Corrections ${stamp}`,
        companies_id: company.id, companies_addresses_id: company.address, companies_contacts_id: company.contact, user_id: 1,
        lines: [{ order_line_id: ids.plt.id, qty: 4 }, { order_line_id: ids.eqr.id, qty: 50 }],
        remove_from_stock: false,
    });
    if (bl.status >= 300) throw new Error(`BL non créé : ${bl.status} ${JSON.stringify(bl.data)}`);
    ids.delivery = Number(bl.data.redirect.match(/(\d+)$/)[1]);
    console.log('  ', ids);
});

await step('1. La suppression d’une ligne livrée est refusée', async () => {
    await openOrder('Lines');
    await shot('lignes-livraison-partielle', { title: 'Onglet « Lignes » : la platine est livrée en partie (4 sur 10)', highlight: lineRow(PLT.code) });
    await openMenu(PLT.code);
    const del = page.locator('.dropdown-menu.show button', { hasText: 'Supprimer' }).first();
    await del.click(); // confirm() accepté par la session : le serveur refuse (ligne livrée).
    await settle(page);
    const alert = page.locator(`${app} .alert-danger`, { hasText: 'ne peut plus être supprimée' }).first();
    await alert.waitFor();
    await shot('suppression-refusee', { title: 'Suppression refusée : utiliser « Annuler la ligne »', highlight: alert });
});

await step('2. Annuler le reste non livré', async () => {
    await openMenu(PLT.code);
    const item = page.locator('.dropdown-menu.show button', { hasText: 'Annuler la ligne' }).first();
    await shot('menu-annuler-ligne', { title: 'Menu de la ligne : « Annuler la ligne »', highlight: item });
    await item.click();
    const reason = page.locator('#cancel-reason');
    await reason.waitFor();
    await reason.fill('[FORMATION] Le client renonce aux 6 platines restantes (mail du 04/12).');
    const confirm = page.locator('.modal.show .modal-footer .btn-danger');
    await shot('annuler-ligne-motif', { title: 'Fenêtre « Annuler la ligne de commande » : motif obligatoire', highlight: [reason, confirm] });
    await confirm.click();
    await settle(page);
    const badge = lineRow(PLT.code).locator('.badge', { hasText: 'Annulée' }).first();
    await badge.waitFor();
    await shot('ligne-annulee', { title: 'La ligne reste visible, marquée « Annulée », quantité ramenée au livré', highlight: lineRow(PLT.code) });

    await openOrder('Order');
    const totals = page.locator('table', { hasText: 'Total' }).filter({ hasText: /Sous[- ]total|Sub/i }).first();
    await shot('total-commande', { title: 'Le total de la commande ne compte plus que les platines livrées', highlight: totals });
});

await step('3. Prix calculé impossible sur une ligne livrée', async () => {
    await openOrder('Lines');
    await lineRow(PLT.code).locator('button.btn-warning[title^="Tâches ("]').click();
    await page.locator('strong', { hasText: 'Tâches — ' }).waitFor();
    await settle(page);
    const btn = page.getByRole('button', { name: 'Activer prix calculé' });
    const why = page.locator('small', { has: page.locator('i.fa-lock') }).last();
    await shot('prix-verrouille', { title: 'Ligne livrée : « Activer prix calculé » grisé, cadenas et raison', highlight: [why, btn] });
    await page.locator('button.btn-outline-dark:has(i.fa-times)').last().click();
    await settle(page);
});

await step('4. Annuler une ligne de BL', async () => {
    await page.goto(u(`/deliverys/${ids.delivery}`));
    await settle(page);
    await page.locator('a.nav-link[href="#DeliveryLines"]').first().click();
    await settle(page);
    const row = page.locator('tbody tr', { hasText: EQR.code }).first();
    await row.waitFor();
    const x = row.locator('button[title="Annuler cette ligne de BL"]');
    await shot('bl-bouton-annuler', { title: 'Onglet « Lignes » du BL : bouton ✕ « Annuler cette ligne de BL »', highlight: x });
    await x.click();
    const reason = page.locator('#cancel-reason');
    await reason.waitFor();
    await reason.fill('[FORMATION] Équerres restées à quai, pas chargées dans le camion.');
    const confirm = page.locator('.modal.show .modal-footer .btn-danger');
    await shot('bl-annuler-motif', { title: 'Fenêtre « Annuler la ligne de BL » : motif obligatoire', highlight: [reason, confirm] });
    await confirm.click();
    await settle(page);
    await page.waitForTimeout(500);
    const done = page.locator('.alert', { hasText: 'Ligne de BL annulée' }).first();
    await done.waitFor();
    await shot('bl-ligne-annulee', { title: 'La ligne a disparu du BL', highlight: done });

    await openOrder('Lines');
    await shot('reste-a-livrer-rendu', { title: 'Commande : les 50 équerres sont de nouveau à livrer', highlight: lineRow(EQR.code) });
});

await step('5. Reporter la date de livraison', async () => {
    await openLineEdit(EQR.code);
    const form = page.locator('form#line-drawer-form');
    const date = field(form, 'Date livraison');
    await date.fill(isoIn(34));
    const reason = form.locator('#line-delay-reason');
    await reason.waitFor();
    await reason.fill('[FORMATION] Livraison regroupée avec la commande suivante, à la demande du client.');
    const submit = page.locator('button[type=submit][form="line-drawer-form"]');
    await shot('report-motif', { title: 'Nouvelle date de livraison et « Motif du report »', highlight: [date, reason, submit] });
    await submit.click();
    await settle(page);
    await page.waitForTimeout(500);
    const cell = lineRow(EQR.code).getByText('Promise le').first();
    await cell.waitFor();
    await shot('report-promise', { title: 'La ligne affiche « Promise le » : la date d’origine', highlight: cell });
    await openLineEdit(EQR.code);
    await page.locator('li', { hasText: 'Livraison regroupée' }).first().waitFor();
    const hist = page.locator('span', { hasText: 'Historique des reports' }).first();
    await shot('report-historique', { title: 'Panneau de la ligne : « Historique des reports »', highlight: hist.locator('xpath=ancestor::div[contains(@class,"border-top")][1]') });
    await page.getByRole('button', { name: 'Annuler', exact: true }).last().click();
    await settle(page);
});

save({ scenario: SLUG, order: ids.orderCode, ids, finishedAt: new Date().toISOString() });
console.log('✔ Parcours terminé', ids);
await browser.close();
