// Pistes, relances et suivi commercial : e-mail déposé → piste + prospect, société préremplie
// par le répertoire Sirene, opportunité depuis la fiche société, activités commerciales et
// rendez-vous, calendrier commercial, devis d'un clic, devis perdu avec relance, e-mail depuis
// une piste (variables, signature) et relecture d'un e-mail envoyé.
// Usage : TRAINING_URL=http://127.0.0.1:8006 node tools/training/scenarios/suivi-commercial.mjs   (HEADED=1 pour voir)
//
// Garde-fous :
// - aucun e-mail n'est envoyé (le bouton « Soumettre » de l'écran d'envoi n'est jamais cliqué) ;
// - la dictée de piste est seulement ouverte (rien ne part vers le fournisseur d'IA) ;
// - la recherche Sirene reçoit une réponse fictive (aucune entreprise réelle à l'écran) et rien n'est enregistré ;
// - la flèche « Perdu » n'est cliquée que sur le devis [FORMATION] créé par ce scénario ;
// - la signature d'e-mail de l'utilisateur de formation est remise à vide à la fin.
import { readEnv, openSession, field, settle, tab } from '../lib.mjs';

const env = readEnv();
const BASE = (process.env.TRAINING_URL || env.TRAINING_URL || env.APP_URL || 'http://127.0.0.1:8001').replace(/\/$/, '');
const EMAIL = process.env.TRAINING_EMAIL || env.TRAINING_EMAIL;
const PASSWORD = process.env.TRAINING_PASSWORD || env.TRAINING_PASSWORD;
if (!EMAIL || !PASSWORD) {
    console.error('TRAINING_EMAIL / TRAINING_PASSWORD manquants (.env)');
    process.exit(1);
}
const stamp = new Date().toISOString().slice(5, 16).replace(/[-T:]/g, '');
const COMPANY = `[FORMATION] Chaudronnerie Lemoine ${stamp}`;
const SUBJECT = `[FORMATION] Demande de prix : 40 supports inox pliés ${stamp}`;
// Domaine propre à chaque passage : sinon l'expéditeur est rapproché du prospect déjà créé
// (et renommé) par un passage précédent, et la capture du piège « nom de l'expéditeur » disparaît.
const SENDER = `paul.lemoine@lemoine${stamp}.example`;
const SIRENE_QUERY = 'Tôlerie du Lac';
// Réponse fictive du répertoire Sirene, servie au navigateur à la place de la vraie (qui
// renvoie des entreprises réelles, parfois des entrepreneurs individuels avec leur adresse).
const SIRENE_FAKE = {
    results: [
        {
            siren: '900000001', siret: '90000000100018', label: '[FORMATION] TOLERIE DU LAC', naf_code: '25.62B',
            intra_community_vat: 'FR00900000001', is_head_office: true, active: true,
            address: { adress: '1 RUE DE LA FORMATION', zipcode: '00000', city: 'EXEMPLEVILLE', country: 'France' },
        },
        {
            siren: '900000001', siret: '90000000100026', label: '[FORMATION] TOLERIE DU LAC', naf_code: '25.62B',
            intra_community_vat: 'FR00900000001', is_head_office: false, active: false,
            address: { adress: '3 IMPASSE DES ESSAIS', zipcode: '00000', city: 'EXEMPLEVILLE', country: 'France' },
        },
    ],
};
const u = p => `${BASE}/fr${p}`;
const idFrom = (url, seg) => url.match(new RegExp(`/${seg}/(\\d+)`))?.[1];
const OUT = 'resources/guides/suivi-commercial';
const isoIn = days => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);

const { browser, page, shot, save } = await openSession({ baseUrl: BASE, outDir: OUT });
const ids = {};

async function step(title, fn) {
    console.log(`▶ ${title}`);
    try {
        await fn();
    } catch (e) {
        await page.screenshot({ path: 'storage/logs/training-ERREUR-suivi-commercial.png', fullPage: true }).catch(() => {});
        save({ scenario: 'suivi-commercial', failedAt: title, error: String(e), ids });
        console.error(`✖ ${title}\n${e}`);
        await browser.close();
        process.exit(1);
    }
}

// E-mail fictif, tel qu'enregistré depuis Outlook ou Thunderbird (.eml).
function buildEml() {
    const b64 = s => `=?UTF-8?B?${Buffer.from(s, 'utf8').toString('base64')}?=`;
    const body = [
        'Bonjour,',
        '',
        'Pourriez-vous nous chiffrer 40 supports en inox 304L, épaisseur 3 mm,',
        'découpés au laser puis pliés (2 plis), selon le plan joint à suivre ?',
        'Livraison souhaitée sous 4 semaines.',
        '',
        'Cordialement,',
        'Paul Lemoine',
        'Acheteur',
    ].join('\r\n');
    return [
        `From: Paul Lemoine <${SENDER}>`,
        'To: commercial@atelier-formation.example',
        `Subject: ${b64(SUBJECT)}`,
        `Date: ${new Date().toUTCString().replace('GMT', '+0000')}`,
        `Message-ID: <formation-${stamp}-${Date.now()}@lemoine${stamp}.example>`,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=utf-8',
        'Content-Transfer-Encoding: 8bit',
        '',
        body,
        '',
    ].join('\r\n');
}

const cardByTitle = title => page.locator('.card-title:visible', { hasText: title }).first()
    .locator("xpath=ancestor::div[contains(concat(' ', normalize-space(@class), ' '), ' card ')][1]");

async function expandCard(card) {
    const body = card.locator('.card-body').first();
    if (!(await body.evaluate(el => el.offsetHeight > 0 && getComputedStyle(el).display !== 'none'))) {
        await card.locator('[data-lte-toggle="card-collapse"]').first().click();
        await page.waitForTimeout(600);
    }
}

async function openCompany(hash) {
    await page.goto(u(`/companies/${ids.company}`));
    await settle(page);
    if (hash) {
        await page.locator(`a.nav-link[href="${hash}"]`).first().click();
        await settle(page);
    }
}

await step('Connexion', async () => {
    await page.goto(u('/login'));
    await page.fill('input[name="email"]', EMAIL);
    await page.fill('input[name="password"]', PASSWORD);
    await Promise.all([page.waitForURL(/dashboard|setup|settings|workshop/), page.click('button[type=submit]')]);
    await settle(page);
});

await step('1. Liste des leads : déposer un e-mail', async () => {
    await page.goto(u('/leads'));
    await settle(page);
    await tab(page, 'Liste des leads');
    // Seules les pistes de formation à l'écran (la base locale en contient d'autres).
    await page.locator('input[placeholder="Rechercher"]').first().fill('FORMATION');
    await settle(page);
    const drop = page.getByRole('button', { name: /Déposer un e-mail/ });
    const dictate = page.getByRole('button', { name: /Dicter une piste/ });
    const targets = [drop];
    if (await dictate.count()) { targets.push(dictate); ids.dictation = true; }
    await shot('leads-boutons', { title: 'Liste des leads — « Déposer un e-mail » et « Dicter une piste »', highlight: targets });

    await drop.click();
    const modal = page.locator('.modal.d-block', { hasText: 'Nouvelle demande depuis un e-mail' });
    await modal.waitFor();
    await shot('depot-email', { title: 'Fenêtre « Nouvelle demande depuis un e-mail »', highlight: modal.locator('[role=button]').first() });
    await Promise.all([
        page.waitForURL(/\/leads\/\d+/, { timeout: 45000 }),
        modal.locator('input[type=file]').setInputFiles({ name: 'demande-de-prix.eml', mimeType: 'message/rfc822', buffer: Buffer.from(buildEml(), 'utf8') }),
    ]);
    ids.lead = idFrom(page.url(), 'leads');
    await settle(page);
});

await step('2. La piste créée', async () => {
    const info = cardByTitle('Informations');
    const recv = info.locator('p', { hasText: 'Reçue le' }).first();
    const sender = info.locator('p', { hasText: 'Expéditeur' }).first();
    await shot('piste-creee', { title: 'Piste créée depuis l’e-mail : objet, date de réception, expéditeur', highlight: [field(info, 'Objet', 'input'), recv, sender] });
    const options = cardByTitle('Options');
    await shot('piste-options', {
        title: 'Carte « Options » : opportunité, devis d’un clic, e-mail',
        highlight: [options.locator('a.btn-success').first(), options.getByRole('button', { name: /Créer le devis/ }), options.locator('a', { hasText: 'E-mail' })],
    });
    await expandCard(cardByTitle('Documents'));
    await page.waitForTimeout(800);
    const fileItem = page.locator('.list-group-item', { hasText: 'demande-de-prix.eml' }).first();
    const viewerTitle = page.getByText(SUBJECT, { exact: true }).last();
    await shot('piste-documents', { title: 'L’e-mail d’origine rangé dans les documents de la piste', highlight: [fileItem, viewerTitle] });
    ids.company = await page.locator('[name="companies_id"]').first().inputValue();
});

if (ids.dictation) {
    await step('3. Dicter une piste (fenêtre seulement)', async () => {
        await page.goto(u('/leads'));
        await settle(page);
        await tab(page, 'Liste des leads');
        await page.getByRole('button', { name: /Dicter une piste/ }).click();
        const modal = page.locator('.modal.d-block, .modal.show').last();
        await modal.waitFor();
        await page.waitForTimeout(500);
        await shot('dictee-piste', { title: 'Fenêtre « Dicter une piste »' });
        await modal.locator('.btn-close').first().click();
        await settle(page);
    });
}

await step('4. Compléter le prospect', async () => {
    await openCompany('#Company');
    const name = field(page.locator('#Company'), 'Nom du tiers', 'input');
    await name.waitFor();
    ids.prospectLabel = await name.inputValue();
    await shot('prospect-nom', { title: 'Le prospect porte le nom de l’expéditeur : le renommer', highlight: name });
    await name.fill(COMPANY);
    const update = page.locator('#Company button[type=submit]', { hasText: 'Mettre à jour' });
    await update.click();
    await settle(page);
    await page.waitForTimeout(800);
    await shot('prospect-renomme', { title: 'Prospect renommé puis « Mettre à jour »', highlight: [name, update] });
});

await step('5. Nouvelle société préremplie par le répertoire Sirene', async () => {
    await page.goto(u('/companies'));
    await settle(page);
    await tab(page, 'Liste des Tiers');
    await page.getByRole('button', { name: /Ajouter un tiers/i }).click();
    const modal = page.locator('.modal.show');
    await modal.waitFor();
    const search = modal.locator('input[placeholder*="SIRET"]');
    await search.waitFor();
    // Le vrai répertoire répond (vérifié), mais avec des entreprises réelles : réponse fictive.
    await page.route('**/companies/json/registry-search**', route => route.fulfill({
        status: 200, contentType: 'application/json', body: JSON.stringify(SIRENE_FAKE),
    }));
    await search.fill(SIRENE_QUERY);
    const go = modal.getByRole('button', { name: /Rechercher/ });
    await go.click();
    await settle(page);
    const results = modal.locator('.list-group-item');
    await results.first().waitFor();
    await shot('sirene-recherche', { title: 'Recherche par SIRET, SIREN ou nom : résultats du répertoire Sirene', highlight: [search, results.first().locator('.btn-success')] });
    await results.first().click();
    await page.waitForTimeout(600);
    const notice = modal.locator('.alert', { hasText: 'Informations reprises' });
    const address = modal.getByText('Adresse (créée comme adresse par défaut)').locator('xpath=..');
    await shot('sirene-repris', {
        title: 'Fiche préremplie : relire avant « Enregistrer »',
        highlight: [notice, field(modal, 'Nom du tiers', 'input'), field(modal, /^SIREN$/, 'input'), address, modal.getByRole('button', { name: 'Enregistrer' })],
    });
    // Exemple seulement : rien n'est enregistré.
    await page.unroute('**/companies/json/registry-search**');
    await modal.locator('.btn-close').first().click();
    await settle(page);
});

await step('6. Nouvelle opportunité depuis la fiche société', async () => {
    await openCompany('#Company');
    const btn = page.getByRole('button', { name: /Nouvelle opportunité/ });
    await shot('societe-nouvelle-opportunite', { title: 'Fiche société, onglet Détail — « Nouvelle opportunité »', highlight: btn });
    await Promise.all([page.waitForURL(/\/opportunities\/\d+/), btn.click()]);
    ids.opportunity = idFrom(page.url(), 'opportunities');
    await settle(page);
    await page.locator('a.nav-link[href="#Opportunity"]').first().click();
    await settle(page);
    const resp = page.locator('#Opportunity select[name="user_id"]');
    await shot('opportunite-responsable', { title: 'Onglet « Opportunité info » : le responsable de l’opportunité', highlight: resp });
});

await step('7. Activité commerciale et rendez-vous sur la fiche société', async () => {
    await openCompany('#Activities');
    const form = page.locator('form[action*="/opportunities/store/activity/"], form[action*="/activity/"]').filter({ has: page.locator('textarea[name="comment"]') }).first();
    await form.locator('input[name="label"]').fill('[FORMATION] Rappeler l’acheteur pour le plan des supports');
    await form.locator('select[name="opportunities_id"]').selectOption('');
    await form.locator('select[name="type"]').selectOption('5');
    await form.locator('select[name="priority"]').selectOption('2');
    await form.locator('input[name="due_date"]').fill(isoIn(5));
    const submit = form.getByRole('button', { name: /Soumettre/ });
    await shot('activite-nouvelle', {
        title: 'Onglet « Activités commerciales » — carte « Nouvelle activité »',
        highlight: [form.locator('input[name="label"]'), form.locator('select[name="opportunities_id"]'), form.locator('select[name="type"]'), form.locator('input[name="due_date"]')],
    });
    await Promise.all([page.waitForURL(/\/companies\/\d+/), submit.click()]);
    await settle(page);

    await openCompany('#Activities');
    const ev = page.locator('form[action*="/event/"]').filter({ has: page.locator('input[name="start_date"]') }).last();
    await ev.locator('input[name="label"]').fill('[FORMATION] Rendez-vous à l’atelier du client');
    await ev.locator('select[name="opportunities_id"]').selectOption(ids.opportunity);
    await ev.locator('select[name="type"]').selectOption('4');
    await ev.locator('input[name="start_date"]').fill(isoIn(8));
    await ev.locator('input[name="end_date"]').fill(isoIn(8));
    const evSubmit = ev.getByRole('button', { name: /Soumettre/ });
    await shot('evenement-nouveau', {
        title: 'Carte « Nouvel événement » : rendez-vous rattaché à l’opportunité',
        highlight: [ev.locator('input[name="label"]'), ev.locator('select[name="opportunities_id"]'), ev.locator('select[name="type"]'), ev.locator('input[name="start_date"]')],
    });
    await Promise.all([page.waitForURL(/\/companies\/\d+/), evSubmit.click()]);
    await settle(page);

    await openCompany('#Activities');
    const row = page.locator('#Activities tbody tr', { hasText: 'Rappeler l’acheteur' }).first();
    await shot('activites-liste', { title: 'Activités de la société : « Client seul » ou opportunité', highlight: row });
});

await step('8. Calendrier commercial', async () => {
    await page.goto(u('/opportunities'));
    await settle(page);
    const btn = page.locator('a', { hasText: 'Calendrier commercial' }).first();
    await shot('opportunites-calendrier-bouton', { title: 'Liste des opportunités — « Calendrier commercial »', highlight: btn });
    await Promise.all([page.waitForURL(/\/opportunities\/calendar/), btn.click()]);
    await settle(page);
    await page.waitForTimeout(1500);
    const ev = page.locator('.fc-event', { hasText: 'Rappeler l’acheteur' }).first();
    const hl = [page.locator('#calendar-user'), page.locator('#calendar-kind')];
    if (await ev.count()) hl.push(ev);
    await shot('calendrier-commercial', { title: 'Calendrier commercial : activités et événements', highlight: hl });
});

await step('9. Devis d’un clic depuis la piste', async () => {
    await page.goto(u(`/leads/${ids.lead}`));
    await settle(page);
    const btn = cardByTitle('Options').getByRole('button', { name: /Créer le devis/ });
    await Promise.all([page.waitForURL(/\/quotes\/\d+/, { timeout: 45000 }), btn.click()]);
    ids.quote = idFrom(page.url(), 'quotes');
    await settle(page);
    await shot('devis-cree', { title: 'Devis créé depuis la piste (opportunité créée au passage)', highlight: page.locator('.as-track').first() });
});

await step('10. Devis perdu : motif et relance', async () => {
    const lost = page.locator('.as-btn[title="Perdu"]');
    await lost.click();
    const dialog = page.locator('.modal.show', { has: page.locator('#loss-reason-select') });
    await dialog.waitFor();
    await dialog.locator('#loss-reason-select').selectOption({ index: 1 });
    await dialog.locator('#loss-reason-comment').fill('[FORMATION] Projet repoussé au trimestre prochain.');
    await dialog.locator('#loss-follow-up-date').fill(isoIn(30));
    const ok = dialog.locator('.btn-danger');
    await shot('motif-relance', {
        title: 'Devis perdu : motif, commentaire et « Relancer le client le »',
        highlight: [dialog.locator('#loss-reason-select'), dialog.locator('#loss-follow-up-date'), ok],
    });
    await Promise.all([page.waitForURL(/\/quotes\/\d+/), ok.click()]);
    await settle(page);
    await page.waitForTimeout(800);

    await openCompany('#Activities');
    const row = page.locator('#Activities tbody tr', { hasText: 'Relance devis' }).first();
    await shot('relance-creee', { title: 'L’appel de relance apparaît dans les activités de la société', highlight: row });
});

await step('11. Signature des e-mails (Profil → E-mail)', async () => {
    await page.goto(u('/users/Profile/1'));
    await settle(page);
    await page.locator('a.nav-link[href="#EmailSignature"]').click();
    await settle(page);
    const editor = page.locator('#EmailSignature .ql-editor');
    await editor.click();
    await page.keyboard.press('Control+A');
    await page.keyboard.type('Jeanne Martin\nService commercial — [FORMATION]');
    const upd = page.locator('#EmailSignature button[type=submit]');
    await shot('signature', { title: 'Profil, onglet « E-mail » : signature des e-mails', highlight: [editor, upd] });
    await upd.click();
    await settle(page);
});

await step('12. Variables des modèles d’e-mail', async () => {
    await page.goto(u('/admin/emails/templates'));
    await settle(page);
    const help = page.locator('.card', { has: page.locator('.card-header', { hasText: 'Variables' }) }).first();
    await shot('variables', { title: 'Modèles d’e-mail : variables disponibles', highlight: help });
});

await step('13. Écrire au contact depuis la piste', async () => {
    await page.goto(u(`/leads/${ids.lead}`));
    await settle(page);
    const btn = cardByTitle('Options').locator('a', { hasText: 'E-mail' });
    await Promise.all([page.waitForURL(/\/lead\/\d+\/email/), btn.click()]);
    await settle(page);
    await page.waitForTimeout(800);
    const subject = page.locator('input[name="subject"]');
    const message = page.locator('.ql-container').first().locator('..');
    const send = page.getByRole('button', { name: /Soumettre/ });
    // Écran d'envoi seulement : « Soumettre » n'est jamais cliqué.
    await shot('email-piste', { title: 'Écran d’envoi : objet repris de la piste, signature ajoutée', highlight: [subject, message, send] });
});

await step('14. Relire un e-mail envoyé', async () => {
    const quoteId = process.env.TRAINING_MAIL_QUOTE || '641';
    await page.goto(u(`/quotes/${quoteId}`));
    await settle(page);
    const card = cardByTitle('Email attachés');
    await expandCard(card);
    const item = card.locator('.list-group-item').first();
    await shot('emails-attaches', { title: 'Carte « Email attachés » d’un devis', highlight: item });
    await item.click();
    const modal = page.locator('.modal.show');
    await modal.waitFor();
    await page.waitForTimeout(500);
    // Le message est signé d'un prénom : dernière ligne masquée, comme toute personne réelle.
    await modal.locator('.bg-body-tertiary').evaluate(box => {
        const walker = document.createTreeWalker(box, NodeFilter.SHOW_TEXT);
        let last = null;
        while (walker.nextNode()) if (walker.currentNode.nodeValue.trim()) last = walker.currentNode;
        if (!last) return;
        const span = document.createElement('span');
        span.className = 'training-mask';
        last.parentNode.replaceChild(span, last);
        span.appendChild(last);
    });
    await shot('email-relu', { title: 'Message envoyé, PDF tel qu’il est parti', highlight: modal.locator('dd a, dd .btn').first(), mask: [modal.locator('.training-mask')] });
    await modal.locator('.btn-close').first().click();
});

await step('15. Remettre la signature à vide', async () => {
    await page.goto(u('/users/Profile/1'));
    await settle(page);
    await page.locator('a.nav-link[href="#EmailSignature"]').click();
    const editor = page.locator('#EmailSignature .ql-editor');
    await editor.click();
    await page.keyboard.press('Control+A');
    await page.keyboard.press('Delete');
    await page.locator('#EmailSignature button[type=submit]').click();
    await settle(page);
});

save({ scenario: 'suivi-commercial', ids, prospectLabel: ids.prospectLabel });
await browser.close();
console.log('✔ terminé', ids);
