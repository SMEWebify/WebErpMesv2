// Guide « Soudage, qualifications des soudeurs et essais / CND » : mode opératoire (DMOS)
// [FORMATION] créé puis complété, QMOS joint dans la GED ; qualification d'un soudeur,
// confirmation semestrielle, poinçon ; DMOS choisi sur l'opération de soudage d'une gamme,
// carte « Soudage » et avertissement de l'écran tâche (Play jamais cliqué), ligne DMOS de la
// fiche suiveuse ; épreuve hydraulique saisie et visée (PV), radiographie non conforme et NC.
// Données : soudage-essais-setup.php crée à chaque passage une ligne neuve sur la commande
// « [FORMATION] Soudage » (Découpe laser → Soudage cuve sur un poste [FORMATION]) et un
// manomètre [FORMATION] étalonné. Le BPF de la ligne y est donné si l'option est active.
// Le soudeur qualifié est l'utilisateur de test (id 3) ; la personne connectée n'a aucune
// qualification, d'où l'avertissement de l'écran tâche.
// Usage : node tools/training/scenarios/soudage-essais.mjs   (HEADED=1 pour voir le navigateur)
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import { readEnv, openSession, settle } from '../lib.mjs';

const env = readEnv();
const BASE = (process.env.TRAINING_URL || env.TRAINING_URL || env.APP_URL || 'http://127.0.0.1:8001').replace(/\/$/, '');
const PHP = process.env.TRAINING_PHP || 'C:/laragon/bin/php/php-8.4.26-nts-Win32-vs17-x64/php.exe';
const u = p => `${BASE}/fr${p}`;
const tinker = code => execFileSync(PHP, ['artisan', 'tinker', '--execute', code]).toString().trim().split('\n').pop();
const stamp = new Date().toISOString().slice(5, 16).replace(/[-T:]/g, '');
const DMOS = `DMOS-135-F${stamp}`;
const WELDER = 'Test';
const today = new Date().toISOString().slice(0, 10);

// QMOS factice (PDF minimal valide).
const QMOS = path.join(os.tmpdir(), 'FORMATION-QMOS-2026-014.pdf');
fs.writeFileSync(QMOS, '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');

const data = JSON.parse(tinker("require base_path('tools/training/scenarios/soudage-essais-setup.php');"));
console.log('Données', data);

const { browser, page, shot, save } = await openSession({ baseUrl: BASE, outDir: 'resources/guides/soudage-essais' });
const ids = { ...data };

async function step(title, fn) {
    console.log(`▶ ${title}`);
    try {
        await fn();
    } catch (e) {
        await page.screenshot({ path: 'storage/logs/training-ERREUR-soudage.png', fullPage: true }).catch(() => {});
        save({ scenario: 'soudage-essais', failedAt: title, error: String(e), ids });
        console.error(`✖ ${title}\n${e}`);
        await browser.close();
        process.exit(1);
    }
}

const card = title => page.locator('.card', { has: page.locator('.card-header, .card-title', { hasText: title }) }).first();
const submitAndWait = async btn => { await Promise.all([page.waitForLoadState('load'), page.waitForNavigation(), btn.click()]); await settle(page); };
const top = () => page.evaluate(() => window.scrollTo(0, 0));

await step('Connexion', async () => {
    await page.goto(u('/login'));
    await page.fill('input[name="email"]', env.TRAINING_EMAIL);
    await page.fill('input[name="password"]', env.TRAINING_PASSWORD);
    await Promise.all([page.waitForURL(/dashboard/), page.click('button[type=submit]')]);
    await settle(page);
});

// ---------------------------------------------------------------- Mode opératoire
await step('1. Nouveau mode opératoire', async () => {
    await page.goto(u('/quality/welding/procedures'));
    await settle(page);
    const form = page.locator('form[action$="/welding/procedures"]');
    await form.locator('#code').fill(DMOS);
    await form.locator('#revision').fill('A');
    await form.locator('#label').fill('[FORMATION] MAG bout à bout acier S235, 3 à 12 mm');
    await form.locator('#wpqr_reference').fill('QMOS-2026-014');
    await form.locator('#process').fill('135');
    const submit = form.locator('button[type=submit]');
    await shot('dmos-nouveau', {
        title: 'Modes opératoires de soudage : carte « Nouveau mode opératoire »',
        highlight: [form.locator('#code'), form.locator('#label'), form.locator('#wpqr_reference'), form.locator('#process'), submit],
    });
    await submitAndWait(submit);
    ids.procedure = page.url().match(/procedures\/(\d+)/)?.[1];
    if (!ids.procedure) throw new Error('Fiche du mode opératoire non ouverte');
});

await step('2. Domaine du mode opératoire', async () => {
    await page.locator('#p_joint_type').selectOption('BW');
    await page.locator('#p_material_group').fill('FM1');
    await page.locator('#p_filler_material').fill('G3Si1');
    await page.locator('#p_thickness_min').fill('3');
    await page.locator('#p_thickness_max').fill('12');
    await page.locator('#p_positions').fill('PA PF');
    const submit = page.locator('form[action*="/welding/procedures/"] .card-footer button[type=submit]');
    await shot('dmos-domaine', {
        title: 'Fiche du mode opératoire : joint, matériau, épaisseurs et positions',
        highlight: [page.locator('#p_joint_type'), page.locator('#p_material_group'), page.locator('#p_thickness_min'), page.locator('#p_thickness_max'), page.locator('#p_positions'), submit],
    });
    await submitAndWait(submit);
    await page.locator('.alert-success').first().waitFor();
});

await step('3. QMOS dans la GED', async () => {
    const docs = card('Documents (PV, DMOS, certificats)');
    const role = docs.locator('.wem-dropzone-form select').first();
    await role.waitFor();
    const opts = await role.locator('option').evaluateAll(os => os.map(o => ({ v: o.value, t: o.textContent.trim() })));
    console.log('  rôles', opts);
    await role.selectOption('controle');
    await shot('dmos-ged', { title: 'Joindre le QMOS : rôle « Contrôle qualité » puis dépôt du fichier', highlight: [role, docs.locator('[role=button]').first()] });
    await docs.locator('input[type=file]').setInputFiles(QMOS);
    await docs.getByText('FORMATION-QMOS-2026-014', { exact: false }).first().waitFor({ timeout: 20000 });
    await settle(page);
    await shot('dmos-ged-depose', { title: 'Le QMOS est rangé dans les documents du mode opératoire', highlight: docs.getByText('FORMATION-QMOS-2026-014', { exact: false }).first() });
});

// ---------------------------------------------------------------- Soudeur
await step('4. Nouvelle qualification', async () => {
    await page.goto(u('/quality/welding/welders'));
    await settle(page);
    const form = page.locator('form[action$="/welding/qualifications"]');
    const welder = form.locator('#user_id');
    await welder.selectOption({ label: WELDER });
    await form.locator('#process').fill('135');
    await form.locator('#qualified_at').fill('2026-07-01');
    await form.locator('#expires_at').fill('2028-07-01');
    await form.locator('#certificate_number').fill(`[FORMATION] CQS-${stamp}`);
    const submit = form.locator('button[type=submit]');
    await shot('qualif-nouvelle', {
        title: 'Soudeurs : carte « Nouvelle qualification »',
        highlight: [welder, form.locator('#standard'), form.locator('#process'), form.locator('#qualified_at'), form.locator('#expires_at'), submit],
    });
    await submitAndWait(submit);
    ids.qualification = page.url().match(/qualifications\/(\d+)/)?.[1];
    if (!ids.qualification) throw new Error('Fiche de la qualification non ouverte');
});

await step('5. Domaine de la qualification', async () => {
    await page.locator('#q_product_form').selectOption('P');
    await page.locator('#q_joint_type').selectOption('BW');
    await page.locator('#q_material_group').fill('FM1');
    await page.locator('#q_filler_material').fill('G3Si1');
    await page.locator('#q_thickness_min').fill('3');
    await page.locator('#q_thickness_max').fill('20');
    await page.locator('#q_positions').fill('PA PB PC PF');
    await page.locator('#q_examiner').fill('[FORMATION] Organisme de certification');
    const submit = page.locator('form[action*="/welding/qualifications/"] .card-footer button[type=submit]');
    await shot('qualif-domaine', {
        title: 'Fiche de la qualification : domaine de validité',
        highlight: [page.locator('#q_product_form'), page.locator('#q_joint_type'), page.locator('#q_material_group'), page.locator('#q_thickness_max'), page.locator('#q_positions'), submit],
    });
    await submitAndWait(submit);
    await page.locator('.alert-success').first().waitFor();
    await top();
    const badge = page.locator('h1 ~ .badge').first();
    const conf = card('Confirmations semestrielles');
    await shot('qualif-a-confirmer', { title: 'État « Confirmation à faire » : échéance dans moins de 30 jours', highlight: [badge, conf.locator('p.small strong').first()] });
});

await step('6. Confirmation semestrielle', async () => {
    const conf = card('Confirmations semestrielles');
    await conf.locator('input[name="confirmed_on"]').fill(today);
    await conf.locator('input[name="comment"]').fill('[FORMATION] Soudures MAG conformes sur cuves');
    const btn = conf.getByRole('button', { name: 'Confirmer' });
    await shot('qualif-confirmer', { title: 'Confirmer : date et commentaire, puis « Confirmer »', highlight: [conf.locator('input[name="confirmed_on"]'), conf.locator('input[name="comment"]'), btn] });
    await submitAndWait(btn);
    await page.locator('.alert-success').first().waitFor();
    await top();
    const badge = page.locator('h1 ~ .badge').first();
    const covered = card('Modes opératoires couverts');
    await shot('qualif-valide', {
        title: 'Qualification « Valide », confirmation tracée, mode opératoire couvert',
        highlight: [badge, card('Confirmations semestrielles').locator('.border-top').first(), covered.getByText(DMOS).first()],
    });
});

await step('7. Poinçon et liste des soudeurs', async () => {
    await page.goto(u('/quality/welding/welders'));
    await settle(page);
    const header = page.locator('.card-header', { hasText: WELDER }).first();
    const input = header.locator('input[name="welder_stamp"]');
    await input.fill('S07');
    const btn = header.locator('button[type=submit]');
    await shot('soudeur-poincon', { title: 'Liste des soudeurs : poinçon, puis la disquette', highlight: [input, btn] });
    await submitAndWait(btn);
    await page.locator('.alert-success').first().waitFor();
    const row = page.locator('tr', { hasText: `CQS-${stamp}` }).first();
    await shot('soudeurs-liste', { title: 'Une ligne par qualification : prochaine confirmation et état', highlight: [row.locator('td').nth(4), row.locator('.badge')] });
});

await step('8. Soudeurs qualifiés du DMOS', async () => {
    await page.goto(u(`/quality/welding/procedures/${ids.procedure}`));
    await settle(page);
    const qual = card('Soudeurs qualifiés pour ce mode opératoire');
    await shot('dmos-soudeurs', { title: 'Fiche du mode opératoire : soudeurs dont la qualification le couvre', highlight: qual });
});

// ---------------------------------------------------------------- Gamme et atelier
await step('9. DMOS sur l’opération', async () => {
    await page.goto(u(`/task/order_lines_id/${data.order}/show/${data.line}`));
    await settle(page);
    const row = page.locator('tr', { hasText: 'Soudage cuve' }).first();
    await row.locator('.fa-ellipsis-v').click();
    await page.locator('.dropdown-menu.show .dropdown-item', { hasText: 'Modifier' }).click();
    const f = page.locator('form#techcut-form');
    await f.waitFor();
    const sel = f.locator('label', { hasText: 'Mode opératoire de soudage' }).locator('xpath=following::select[1]');
    const label = (await sel.locator('option').allTextContents()).find(t => t.includes(DMOS));
    await sel.selectOption({ label });
    await sel.scrollIntoViewIfNeeded();
    const submit = f.locator('button[type=submit]');
    await shot('gamme-dmos', { title: 'Gamme : « Modifier » l’opération de soudage, choisir le mode opératoire', highlight: [sel, submit] });
    const [resp] = await Promise.all([page.waitForResponse(r => /\/json\/task\/\d+$/.test(r.url()) && r.request().method() === 'PUT'), submit.click()]);
    if (!resp.ok()) throw new Error(`Opération refusée (${resp.status()}) : ${await resp.text()}`);
    await settle(page);
});

await step('10. Écran tâche', async () => {
    await page.goto(u(`/production/Task/Statu/Id/${data.welding}`));
    await page.locator('#task-statu-app').waitFor();
    await settle(page);
    const weld = page.locator('.ts-card', { has: page.locator('.ts-card__title', { hasText: 'Soudage' }) }).first();
    await weld.waitFor();
    const play = page.locator('button.ts-run__btn--start');
    await shot('tache-soudage', { title: 'Écran de suivi : carte « Soudage » et avertissement (Play reste disponible)', highlight: [weld, play] });
    const sheet = page.locator('a.ts-btn', { hasText: 'Fiche suiveuse' }).first();
    await shot('tache-fiche-suiveuse', { title: 'Bouton « Fiche suiveuse » de l’écran de suivi', highlight: sheet });
});

await step('11. Fiche suiveuse', async () => {
    const { file } = JSON.parse(tinker(`$orderId = ${data.order}; require base_path('tools/training/scenarios/soudage-essais-sheet.php');`));
    await page.goto(pathToFileURL(file).href);
    await page.waitForLoadState('load');
    // La fiche liste toutes les lignes de la commande : viser la dernière ligne DMOS (ligne du jour).
    const rows = page.locator('tr.op-welding');
    const last = rows.nth((await rows.count()) - 1);
    await shot('fiche-suiveuse-dmos', { title: 'Fiche suiveuse : ligne « Mode opératoire de soudage » et case du soudeur', highlight: last });
});

// ---------------------------------------------------------------- Essais
// Liste filtrée sur la commande du guide : la base locale contient d'autres essais.
async function newTest(type) {
    await page.goto(u(`/quality/tests?search=${encodeURIComponent(data.order_code)}`));
    await settle(page);
    const form = page.locator('form[method="POST"][action$="/quality/tests"]');
    await form.locator('#order_lines_id').selectOption(String(data.line));
    await form.locator('#type').selectOption(type);
    return form;
}

await step('12. Nouvel essai', async () => {
    const form = await newTest('hydrostatic');
    const submit = form.locator('button[type=submit]');
    await shot('essai-nouveau', { title: 'Essais et CND : carte « Nouvel essai » (ligne de commande et type)', highlight: [form.locator('#order_lines_id'), form.locator('#type'), submit] });
    await submitAndWait(submit);
    ids.test1 = page.url().match(/tests\/(\d+)/)?.[1];
    if (!ids.test1) throw new Error('Fiche de l’essai non ouverte');
});

await step('13. Saisie de l’épreuve', async () => {
    await page.locator('#t_task').selectOption({ label: '20 Soudage cuve' }).catch(async () => {
        const opt = (await page.locator('#t_task option').allTextContents()).find(t => t.includes('Soudage'));
        await page.locator('#t_task').selectOption({ label: opt });
    });
    await page.locator('#t_part').fill('CUVE-01');
    await page.locator('#t_weld').fill('S1 à S8');
    const welder = (await page.locator('#t_welder option').allTextContents()).find(t => t.startsWith(WELDER));
    await page.locator('#t_welder').selectOption({ label: welder });
    await page.locator('#t_extent').fill('100 %');
    await page.locator('#t_criteria').fill('Aucune fuite ni déformation permanente pendant le maintien.');
    await page.locator('#t_ps').fill('4');
    await page.locator('#t_pt').fill('6');
    await page.locator('#t_unit').selectOption('bar');
    await page.locator('#t_hold').fill('30');
    await page.locator('#t_temp').fill('18');
    await page.locator('#t_medium').fill('Eau');
    await top();
    await shot('essai-objet', {
        title: 'Fiche de l’essai : objet (opération, repères, soudeur)',
        highlight: [page.locator('#t_task'), page.locator('#t_weld'), page.locator('#t_welder')],
    });
    const trainer = (await page.locator('#t_operator option').allTextContents()).find(t => t.trim() === 'Admin');
    await page.locator('#t_operator').selectOption({ label: trainer });
    await page.locator('#t_device').selectOption(String(data.device));
    await page.locator('#t_date').fill(`${today}T10:30`);
    await page.locator('#t_result').selectOption('accepted');
    await page.locator('#t_findings').fill('Pression maintenue 30 min, aucune fuite, aucune déformation.');
    const submit = page.locator('form[action*="/quality/tests/"] .card-footer button[type=submit]');
    await shot('essai-resultat', {
        title: 'Conditions d’épreuve, intervenant, appareil, date et résultat',
        highlight: [page.locator('#t_operator'), page.locator('#t_device'), page.locator('#t_date'), page.locator('#t_result')],
    });
    await submitAndWait(submit);
    await page.locator('.alert-success').first().waitFor();
});

await step('14. Visa et PV', async () => {
    await top();
    const visa = card('Visa');
    const btn = visa.getByRole('button', { name: /Viser l'essai/ });
    await shot('essai-viser', { title: 'Carte « Visa » : « Viser l’essai »', highlight: btn });
    await submitAndWait(btn);
    await page.locator('.alert-success').first().waitFor();
    await top();
    await shot('essai-vise', { title: 'Essai visé : bandeau, formulaire figé, bouton « PV »', highlight: [page.locator('.alert-success', { hasText: 'Essai visé le' }).first(), card('Visa').locator('a', { hasText: 'PV' })] });
    const { file } = JSON.parse(tinker(`$testId = ${ids.test1}; require base_path('tools/training/scenarios/soudage-essais-sheet.php');`));
    await page.goto(pathToFileURL(file).href);
    await page.waitForLoadState('load');
    await shot('essai-pv', { title: 'Le procès-verbal d’essai (PDF rangé dans la GED de la ligne de commande)' });
});

await step('15. Contrôle non conforme et NC', async () => {
    const form = await newTest('rt');
    await submitAndWait(form.locator('button[type=submit]'));
    ids.test2 = page.url().match(/tests\/(\d+)/)?.[1];
    const opt = (await page.locator('#t_task option').allTextContents()).find(t => t.includes('Soudage'));
    await page.locator('#t_task').selectOption({ label: opt });
    await page.locator('#t_part').fill('CUVE-02');
    await page.locator('#t_weld').fill('S3');
    await page.locator('#t_extent').fill('10 % des soudures');
    await page.locator('#t_technique').fill('Rayons X, film classe C5');
    await page.locator('#t_operator_name').fill('[FORMATION] Contrôleur extérieur');
    await page.locator('#t_cert').fill('COFREND RT2');
    await page.locator('#t_date').fill(`${today}T14:00`);
    await page.locator('#t_result').selectOption('rejected');
    await page.locator('#t_findings').fill('Manque de pénétration sur 15 mm, soudure S3.');
    await submitAndWait(page.locator('form[action*="/quality/tests/"] .card-footer button[type=submit]'));
    await top();
    const warn = page.locator('.alert-warning', { hasText: 'sans NC' }).first();
    const nc = card('NC liée').getByRole('button', { name: 'Ouvrir une NC' });
    await shot('essai-non-conforme', { title: 'Radiographie non conforme : avertissement et « Ouvrir une NC »', highlight: [warn, nc] });
    await submitAndWait(nc);
    await page.locator('.alert-success').first().waitFor();
    await top();
    await shot('essai-nc', { title: 'La NC est créée et liée à l’essai', highlight: [page.locator('.alert-success').first(), card('NC liée')] });
});

await step('16. Liste des essais', async () => {
    await page.goto(u(`/quality/tests?search=${encodeURIComponent(data.order_code)}`));
    await settle(page);
    const row1 = page.locator('tr', { hasText: `ESS-${String(ids.test1).padStart(5, '0')}` }).first();
    const row2 = page.locator('tr', { hasText: `ESS-${String(ids.test2).padStart(5, '0')}` }).first();
    await shot('essais-liste', { title: 'Liste des essais : résultat et visa', highlight: [page.locator('#state_to_approve'), row1, row2] });
});

save({ scenario: 'soudage-essais', procedure: DMOS, ids, finishedAt: new Date().toISOString() });
console.log('✔ Parcours terminé', ids);
await browser.close();
