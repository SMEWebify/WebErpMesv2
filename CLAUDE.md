# WebErpMesv2 — ERP/MES pour l'industrie (tôlerie, usinage, moule)

> ⚠️ **PRODUCTION ACTIVE — 1 client en ligne depuis avril 2026.**
> Le dépôt n'est plus un projet pré-prod : des données réelles (devis, commandes, BL,
> factures, FEC) vivent sur une instance client. Conséquences sur toute modification :
> - **Migrations rétro-compatibles** : additives par défaut. Pas de `drop`/`rename` de colonne
>   sans étape de transition (ajout → double écriture → bascule → suppression).
> - **Backup avant migration** : `php artisan backup:run` puis `migrate --pretend` avant `migrate`.
> - **Pas de breaking change silencieux** sur les URLs, les exports comptables (FEC, factures)
>   ni les fichiers déjà attachés (GED / `LegacyFileController`).
> - **Toute régression est visible client** : privilégier le correctif ciblé au refactor large.

## Stack technique actuelle
- **Backend** : Laravel 13 (PHP 8.4+), architecture MVC classique
- **Frontend** : React (dominant — composants riches migrés), Blade (layout/shell), Alpine.js (micro-interactions)
- **Vue.js** : SUPPRIMÉ
- **Livewire** : SUPPRIMÉ ✅ (reste en vendor uniquement comme dépendance transitive de laravel/pulse)
- **CSS** : **AdminLTE 4 / Bootstrap 5.3** (jeroennoten/laravel-adminlte 4, depuis la v3.0.0),
  Bootstrap fourni **une seule fois** par `public/vendor/adminlte`. Classes **Bootstrap 5
  uniquement** (`ms-1`, `text-bg-success`, `float-end`, `form-select`…). Voir la section
  « Shell AdminLTE 4 ». Tailwind supprimé.
- **Briques de tableau** : `resources/js/components/table/` (`SortIcon`, `Pagination`,
  `StatusBadge`, `StatusFilter`) — à utiliser plutôt que d'en recopier dans un écran.
  `DataTable` : tableau d'index déclaratif (liste de colonnes `key/label/render/sortable/
  filter/total/mobile`), colonnes masquables et réordonnables persistées sous les clés
  localStorage **existantes** de l'écran, filtres par colonne, total de page, et rendu
  en cartes sous `md`. L'écran garde son fetch, son tri et sa pagination serveur.
  Utilisé par les 20 index React. Cas particuliers couverts par des props plutôt que par un
  tableau écrit à la main : `rowClickable`, `renderExpanded` (formulaire déplié sous la
  ligne), `renderGroupHeader` / `rowStyle` (regroupement RFQ), `actionsColumn={false}` +
  colonne `hideable: false` (actions déplaçables), `mobileActions`. Les variantes de rendu
  historiques (`unsortableIcon`, `unsortableCursor`, `nowrap`, `tableClassName`…) existent
  pour migrer un écran sans changement visible — ne pas les « nettoyer » sans le vouloir.
  `useIndexTab(clé, { tabs, forced })` : onglet d'un index (tableau de bord / liste…)
  mémorisé par navigateur sous `{ecran}_index_tab` ; à défaut « list » sur téléphone,
  `forced` (fiche société, `?tab=`) prime et n'est pas mémorisé.
- **Bundler** : Vite
- **Temps réel** : Laravel Echo + Redis
- **Tests** : PHPUnit (backend), Vitest (frontend, `resources/js/tests`, `npm test`)
- **Infra** : Docker (Nginx + PHP-FPM), docker-compose.yaml

## Structure clé
- `app/Http/Controllers` — Contrôleurs web et API
- `app/Models` — Modèles Eloquent
- `resources/js/components` — Composants React (80+ fichiers .jsx)
- `resources/views` — Templates Blade + shell pages montant les composants React
- `database/migrations` — Schéma ERP/MES

## Stratégie frontend cible (open source)

### Règle de décision
- **React** : tous les composants riches (index, show, lignes, tableaux, dashboards)
- **Blade** : layout, shell, formulaires simples sans interaction
- **Livewire** : SUPPRIMÉ ✅
- **Alpine.js** : micro-interactions uniquement
- **Vue.js** : SUPPRIMÉ ✅

### Roadmap de migration
1. ✅ Migrer Laravel Mix → Vite
2. ✅ Résoudre le conflit CSS Bootstrap/Tailwind
3. ✅ Migrer Vue.js → React (Prompt 4)
4. ✅ Migrer QuoteLine vers React
5. ✅ Migrer OrderLine vers React
6. ✅ Supprimer les derniers composants Livewire résiduels (ArrowSteps, Calendar, ChatLive, LogsViewer, StockCurrent)
7. ✅ AdminLTE 3 / Bootstrap 4 → AdminLTE 4 / Bootstrap 5.3 (v3.0.0)
8. ✅ Select2 → Tom Select (`<x-adminlte-select-bs>`), puis retrait de jQuery

## Shell AdminLTE 4 (v3.0.0)

Principe : **s'aligner sur la v4**, ne pas reproduire le rendu d'AdminLTE 3. Aucune couche
de compatibilité Bootstrap 4 n'est chargée.

### Assets
- **Bootstrap 5.3** (CSS et JS) vient d'AdminLTE (`public/vendor/adminlte`, `public/vendor/bootstrap`,
  ressources publiées et **suivies par git**). `resources/sass/app.scss` (pages AdminLTE) ne
  contient **que nos styles** ; ne jamais y réimporter `bootstrap/scss/bootstrap` : un second
  Bootstrap, compilé avec d'autres couleurs, écraserait les règles d'AdminLTE (`.btn-teal`…).
  Les pages **hors** gabarit AdminLTE (liens publics, portail client, installation, visite sur
  site, pointage) chargent `resources/sass/standalone.scss`, qui compile Bootstrap.
- **Bootstrap JS** : uniquement le bundle chargé par AdminLTE (`window.bootstrap`). Ne jamais
  `import 'bootstrap'` ni `import { Tooltip } from 'bootstrap'` dans Vite (le paquet n'a pas de
  `sideEffects` : tout le module serait embarqué, avec des écouteurs globaux en double).
- **jQuery n'est plus chargé du tout** (ni AdminLTE, ni Vite, ni plugin). Les listes
  déroulantes à recherche sont des `<x-adminlte-select-bs>` (**Tom Select**, plugin `TomSelect`
  de `config/adminlte.php`, assets dans `public/vendor/tom-select`). Tom Select déclenche
  l'événement natif `change` sur le `<select>` d'origine ; pour en remplacer les options :
  `el.tomselect.clear(true)`, `clearOptions()`, reconstruire les `<option>`, puis `sync()`
  (cf. `include/form/company-address-contact-sync`, société → adresse/contact sur proforma,
  facture, BL). Une option `value=""` devient un simple placeholder : passer
  `:config="['allowEmptyOption' => true]"` quand « aucun » est un vrai choix.
- **Font Awesome 6.7.2** reste la bibliothèque d'icônes (plugin `FontAwesome`) ; les vues du
  paquet utilisent Bootstrap Icons, chargées par AdminLTE. La copie `public/vendor/fontawesome-free`
  est la nôtre (AdminLTE 4 ne la publie plus) : aucun paquet npm. Les noms v5 (`fas fa-times`,
  `fa-edit`…) restent valides comme alias v6 ; écrire les noms v6 dans le nouveau code.

### Balisage
- Classes **Bootstrap 5** uniquement ; `tools/bs5-codemod.cjs` convertit une vue Bootstrap 4
  (`node tools/bs5-codemod.cjs [--write]`, utile pour une vue `print/custom` ou un fork).
- Couleurs : palette **AdminLTE 4** (`violet`, `sky`, `teal`, `orange`, `indigo`…). Un bouton
  coloré s'écrit `btn-teal` (généré par le paquet), jamais `btn bg-teal` ; un fond coloré avec
  texte contrasté s'écrit `text-bg-*`.
- **Mode sombre** : aucune couleur neutre en dur (`#fff`, `#f8f9fa`, `#495057`…) dans les styles
  inline ou SCSS → variables `var(--bs-body-bg)`, `var(--bs-tertiary-bg)`, `var(--bs-border-color)`,
  `var(--bs-secondary-color)` ; classes `bg-body` / `bg-body-tertiary` plutôt que `bg-white` /
  `bg-light` (qui restent clairs en sombre).
- **Cartes écrites à la main** : AdminLTE 4 ne donne plus de marge basse à `.card` (le
  composant `<x-adminlte-card>` pose `mb-4`) → `mb-3` explicite.
- `<select>` → `form-select` ; pas d'enveloppe `input-group-prepend/append` ; champ fichier =
  `<input type="file" class="form-control">`.
- Cartes de tableau de bord `small-box` : balisage v4 (`small-box-icon`, `text-bg-*`).

### Fichiers propres au projet
- `public/css/wem-shell.css` : ajustements assumés (élément actif de sidebar neutre en couleur
  primaire, place réservée aux badges du menu, `sidebar-hidden` des écrans atelier, onglets du
  mode IFrame, `table-light` en mode sombre, `profile-user-img`).
- Vues surchargées (`resources/views/vendor/adminlte`, 4) : `master` (permissions JS, favicons
  et fond de la marque, lanceur mobile, détection d'onglet IFrame), widget clair/sombre/pro,
  préchargeur WEM/N2P, bouton de menu + lanceur mobile.
- `App\Menu\Filters\LocalizedHrefFilter` : préfixe de langue sur les liens du menu (sans lui,
  l'entrée courante n'est jamais active).

### Apparence par utilisateur
`App\Support\UiTheme` : 17 habillages d'AdminLTE 4 repris de
`vendor/almasaeed2010/adminlte/src/utils/palette.mjs` + « nest2prod » (défaut tant que
`WEBERP_COLOR_THEME=nest2prod`), et une couleur principale (`data-lte-primary`). Choix stocké
dans `users.ui_preset` / `users.ui_primary` (null = défaut), réglé dans Profil → Apparence,
appliqué par `View::composer('adminlte::page')`. Le thème Nest2Prod (`theme-nest2prod.css`)
n'est chargé que si l'utilisateur garde cet habillage sans autre couleur principale.
Indépendant du mode clair / sombre / pro (`App\Support\ThemeMode`, en session).
**Lecture facilitée** (`users.ui_readable`, faux par défaut, même onglet) : `UiTheme::apply()` ajoute
`wem-readable` au `<body>` et active le plugin `ReadableText` (police Atkinson Hyperlegible, OFL,
copie locale `public/vendor/fonts/atkinson-hyperlegible`, + `public/css/wem-readable.css`, tout scopé
sous `body.wem-readable`). Pages AdminLTE seulement ; PDF et pages autonomes inchangés.
Elle pose aussi **« Lire à voix haute »** (`lib/readAloud.js`, `speechSynthesis` du navigateur, rien ne
part vers un serveur, phrases de 200 caractères au plus, voix de la langue de la page) : bouton
`include/read-aloud-button` (rendu seulement si `UiTheme::readable()`, masqué tant que le navigateur
ne sait pas lire) dans `<x-FormTextareaComment>`, sous les éditeurs riches (`include/ai-rewrite-rich`)
et `ReadAloudButton.jsx` dans le lecteur d'e-mails de la GED. Tests : `tests/Feature/ReadAloudTest.php`,
`resources/js/tests/lib/readAloud.test.js`.

## Commandes Artisan

### Commandes métier custom

| Commande | Description |
|---|---|
| `php artisan wem:diagnostics` | Vérifie les prérequis de l'environnement (PHP, extensions, APP_KEY, Redis, DB, Pusher) |
| `php artisan wem:n2p:push-order {orderId} [--sync]` | Pousse une commande vers Nest2Prod (queue par défaut, `--sync` pour immédiat). `--open [--dry-run] [--force]` : renvoie toutes les commandes déjà envoyées et non livrées (alignement des rangs `seq`, `docs/pointage-scan.md`) |
| `php artisan wem:pdp:sync [--tenant=] [--events] [--inbound]` | Synchronise la PDP : cycle de vie des factures émises + réception des factures fournisseurs. Indispensable pour les plateformes sans webhooks (SUPER PDP) |
| `php artisan wem:pdp:directory [--open=] [--date=] [--close=] [--lookup=] [--search=]` | Annuaire : liste/ouvre/ferme **notre** ligne de réception (prérequis du 1er sept. 2026), et cherche l'adresse de facturation d'un client par SIREN ou raison sociale |
| `php artisan wem:pdp:seed-sandbox [--force]` | **Dev uniquement.** Écrit l'identité bac à sable SUPER PDP : vendeur Burger Queen dans `factory`, client Tricatel dans `companies`. Écrase l'identité de la société |
| `php artisan wem:esign:sync` | Relit les enveloppes DocuSign en attente : range le devis signé dans la GED et passe le devis en « Gagné » ; range l'accord signé d'une dérogation dans sa GED. Filet de la notification DocuSign (instance non publiée en HTTPS) |
| `php artisan wem:sharepoint:sync [--failed] [--dry-run]` | Met en file la copie SharePoint des fichiers existants de la GED pas encore recopiés (`--failed` : relance les échecs). Ne fait rien sans liaison active |
| `php artisan wem:nest2bend:refresh` | Relit l'état de l'abonnement NEST2BEND (`GET /api/v1/compte`) et le garde en base : carte Intégrations, boutons « Simuler ». Ne fait rien sans clé saisie |
| `php artisan emails:send-auto-reports` | Envoie les rapports email automatiques aux utilisateurs selon l'heure configurée |
| `php artisan preorders:scan-output [--path=] [--pattern=] [--done-path=]` | Scanne le dossier output et importe les CSV comme pré-commandes |
| `php artisan wem:orders:backfill-promised-dates [--dry-run] [-v]` | **À lancer une fois après déploiement.** Renseigne `order_lines.promised_delivery_date` des lignes existantes : ancienne valeur du premier report historisé, sinon `delivery_date` actuelle. Ne touche jamais une ligne déjà renseignée |
| `php artisan wem:purchases:backfill-line-totals [--dry-run] [-v]` | **À lancer une fois après déploiement.** Recalcule `purchase_lines.unit_price_after_discount` / `total_selling_price` (prix × qté × (1 − remise)) des lignes où ils diffèrent : l'écran React des lignes d'achat ne les renseignait pas, d'où 0 € sur « En attente de facturation ». Les écritures comptables passées ne sont pas touchées |
| `php artisan wem:purchases:fix-swapped-contacts [--dry-run] [-v]` | **À lancer une fois après déploiement.** Remet contact et adresse dans leur colonne sur les commandes d'achat et demandes de prix créées depuis l'écran « Demande d'achat », qui les inversait. Ne corrige que les inversions certaines (aucun des deux ne correspond au fournisseur, les deux inversés oui) ; les cas ambigus sont seulement listés |
| `php artisan wem:orders:calculated-price-lines [--all]` | **Lecture seule.** Liste les lignes de commande encore en prix calculé (prix stocké / prix de la gamme), par défaut sur les commandes sorties de préparation. Aussi signalé par `wem:diagnostics` |
| `php artisan stock:recalculate-cump [--dry-run]` | Recalcule le CUMP historique pour tous les emplacements produit (`--dry-run` pour simuler) |
| `php artisan quality:dispatch-calibration-alerts` | Notifie les responsables pour les appareils de contrôle qualité à étalonner |
| `php artisan gmao:generate-work-orders [--dry-run]` | Crée les ordres de travail préventifs des plans de maintenance arrivés à échéance (génération automatique cochée, plans périodiques et à date fixe) |
| `php artisan ldap:import-users` | Importe les utilisateurs depuis l'Active Directory LDAP |
| `php artisan rgpd:erase-contact` | Anonymise les données personnelles d'un contact |
| `php artisan rgpd:export-contact` | Exporte les données personnelles d'un contact (droit d'accès RGPD) |
| `php artisan rgpd:purge` | Purge tokens expirés, email_logs > 1 an, mcp_calls > 365 j, soft-deleted > 90j — sauf personnes et tiers cités par un visa / document / activité (anonymisés et conservés, `RecordRetention`) |
| `php artisan wem:activitylog:clean [--dry-run]` | Purge `activity_log` selon la durée de chaque `log_name` (`config('activitylog.retention')`) : `access` 365 j, le reste jamais par défaut |
| `php artisan hr:recompute-absence-days [--dry-run]` | Recalcule le coût en jours de toutes les demandes d'absence (à lancer une fois après migration des soldes de congés, et après tout changement du calendrier des jours fériés) |
| `php artisan wem:files:import [--dry-run] [--skip-move]` | **À lancer une fois après déploiement.** Déplace `public/{file,photo,drawing,stl,svg,images/products}` vers `storage/app/private/legacy`, renseigne `disk/path/kind` des lignes `files` existantes, et convertit les colonnes CAO produit en fichiers attachés |

### Tâches planifiées (`routes/console.php`)

| Fréquence | Commande | Rôle |
|---|---|---|
| Quotidien à 01h00 | `backup:clean` | Supprime les anciennes sauvegardes (rétention `config/backup.php`) |
| Quotidien à 02h00 | `backup:run` | Sauvegarde complète DB + `storage/app` |
| Quotidien à 09h00 | `backup:monitor` | Alerte mail si dernier backup > 2 jours |
| Toutes les 15 min | `wem:pdp:sync` | Facturation électronique : statuts des factures émises + factures fournisseurs reçues |
| Toutes les 15 min | `wem:esign:sync` | Signature électronique : relecture des enveloppes de devis et de dérogations en attente |
| Quotidien à 05h40 | `wem:nest2bend:refresh` | NEST2BEND : état de l'abonnement (aussi relu à l'enregistrement / au test de la carte et sur un 403) |
| Quotidien à 06h00 | `gmao:generate-work-orders` | GMAO : ordres de travail préventifs des plans arrivés à échéance |
| Hebdomadaire | `rgpd:purge` | Purge RGPD (voir tableau ci-dessus) |
| Quotidien à 03h30 | `sanctum:prune-expired --hours=168` | Supprime les jetons d'API expirés depuis une semaine (`config('api_tokens.prune_after_hours')`) |
| Quotidien à 03h40 | `wem:integrations:prune-deliveries` | Purge `integration_deliveries` (MES, webhooks) au-delà de `integrations.delivery_retention_days` (30) |
| Mensuel | `wem:activitylog:clean` | Nettoie les logs d'activité, durée par `log_name` (`config/activitylog.php`, `retention`). ❌ Ne pas replanifier `activitylog:clean` du paquet (purge tout) |

> Pour que le scheduler fonctionne, ajouter au crontab du serveur :
> ```
> * * * * * php /var/www/html/artisan schedule:run >> /dev/null 2>&1
> ```

### Queue worker (Supervisor requis en prod)

```bash
# Démarrer le worker (développement)
php artisan queue:work --sleep=3 --tries=3

# Vérifier les jobs en échec
php artisan queue:failed

# Relancer les jobs en échec
php artisan queue:retry all

# Vider la file (⚠️ irréversible)
php artisan queue:flush
```

Config Supervisor recommandée (`/etc/supervisor/conf.d/wem-worker.conf`) :
```ini
[program:wem-worker]
command=php /var/www/html/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
numprocs=2
```

### Commandes utiles (maintenance)

```bash
# Cache
php artisan cache:clear          # Vider tout le cache (⚠️ si renommage statuts)
php artisan optimize:clear       # Vide tout : config, routes, views, cache (à faire avant de recacher)
php artisan config:cache         # ✅ Régénérer le cache de config
php artisan view:cache           # ✅ Précompiler les vues Blade
# ❌ PAS de php artisan route:cache — casse la localisation mcamara
# (setLocale() gelé au moment du cache CLI → routes figées sur une seule locale,
#  /fr/xxx et /en/xxx retournent 404. Cf. routes/web.php:29)

# Base de données
php artisan migrate              # Appliquer les migrations
php artisan migrate:status       # État des migrations

# Backup manuel (spatie/laravel-backup)
php artisan backup:run           # Déclencher un backup immédiat
php artisan backup:list          # Lister les sauvegardes disponibles
```

## Architecture de déploiement

### Phase 1 — Manuel (0 à 5 clients) — **en cours**
- VPS Ionos : demo + commercial
- VPS OVH (16vCore/64GB) : instances clients
- Installation manuelle par client
- **1 instance client en production depuis avril 2026**

### Procédure de déploiement sur une instance en production
```bash
php artisan down                 # fenêtre hors heures ouvrées
php artisan backup:run           # backup DB + storage AVANT tout
git pull && composer install --no-dev -o && npm ci && npm run build
php artisan migrate --pretend    # relire le SQL avant de l'appliquer
php artisan migrate
php artisan optimize:clear && php artisan config:cache && php artisan view:cache
# ❌ jamais php artisan route:cache (casse la localisation mcamara)
php artisan queue:restart        # les workers rechargent le nouveau code
php artisan up
```

**Serveur Windows** (Apache mod_php, worker NSSM) : `scripts/deploy.ps1` enchaîne la même
procédure, s'arrête à la première erreur (site laissé en maintenance, journal et retour arrière
affichés) et vérifie que le worker NSSM tourne avant `up` :
`powershell -NoProfile -ExecutionPolicy Bypass -File <instance>\scripts\deploy.ps1 -QueueService <ServiceNssm>`
(`-NoNpm`, `-NoComposer`, `-NoMigrate`, `-Yes`, `-Php`, `-Composer`). Fichier en UTF-8 **avec BOM** (PowerShell 5.1).

Passage de la v2.x à la **v3.0.0** (AdminLTE 4) : même procédure, plus les points de
`docs/upgrade-3.0.md` (vues surchargées et `print/custom`, cache navigateur).

### Phase 2 — Docker (5+ clients)
- Portainer + Nginx Proxy Manager
- 1 container + 1 base par client
- `/data/clients/{client}/storage` + `/data/clients/{client}/mysql`

### Monitoring
- Laravel Pulse : santé applicative
- Portainer : infrastructure
- UptimeRobot : disponibilité externe

### Seuils d'alerte
- SQL > 500ms → lente
- HTTP > 1s → dégradé  
- HTTP > 3s → critique
- Disque > 80% → alerte

## Clients

### Client 1 — ✅ EN PRODUCTION depuis avril 2026
- Secteur : Tôlerie
- Utilisateurs : 1
- Modules : CRM, Devis, Commandes, Pré-commandes IA, BL, Facturation, FEC
- Tarif : 1 mois gratuit → 100€/mois
- Données réelles → obligations RGPD effectives (mentions légales, registre des traitements)
- Point de vigilance : instance mono-utilisateur, donc pas de couverture "test en charge"
  par l'usage — les régressions se voient directement en exploitation

## Gestion documentaire unifiée (GED)

Toutes les entités qui portent des fichiers (produits, devis, commandes, BL, factures,
achats, NC, mouvements de stock, sociétés, opportunités) passent par un seul dispositif.

### Modèle
- `files` : `kind` (mesh / brep / cad2d / vector / doc / image / sheet / mail / archive / other,
  déduit de l'extension par `App\Services\Files\FileKindResolver`), `extension`, `disk`, `path`
- `fileables` (pivot polymorphe) : `role` (plan, modele_3d, vectoriel, photo, cam,
  certificat, controle, autre — `App\Services\Files\FileRole`) et `is_primary`
- `App\Services\Files\FileableRegistry` : liste blanche alias → modèle, pour que le front
  n'envoie jamais un nom de classe arbitraire

### Dossier salarié (confidentiel)
Les alias `user` et `employment-contract` portent des données personnelles. Contrairement au
reste de la GED, ils **ne sont pas lisibles par toute l'usine** :
`App\Services\Files\FileConfidentiality` restreint la lecture, l'écriture et la suppression
au salarié concerné et aux porteurs de `human-resources-menu` (plus le rôle Admin).
Le contrôle est posé à deux endroits — `FilePolicy::view/update/delete` pour l'accès par id
de fichier (`files.raw`, `files.download`), et `FileApiController::resolveEntity()` pour
l'accès par entité (liste, dépôt) — pour qu'aucune des deux portes ne reste ouverte.
Rôles de fichier dédiés : `contrat`, `bulletin_paie`, `arret_travail`, `diplome`, `identite`
(`FileRole::forHumanResources()`).

### Stockage
Hors racine web, sous `storage/app/private/files/{aaaa}/{mm}`, servi par les routes
authentifiées `files.raw` (inline) et `files.download`. Les anciens dossiers publics sont
servis par `LegacyFileController` sur les **mêmes URLs** (`/drawing/x.pdf`...), déclarées en
fin de `routes/web.php` hors du groupe de locale. Un SVG est renvoyé avec `nosniff` + CSP
`sandbox` (fichier utilisateur donc potentiellement exécutable).

### Front
- Montage Blade : `@include('include.file-manager-mount', ['fileableType' => 'product', 'fileableId' => $id])`
- `resources/js/components/files/` : `FileManager` (dépose + liste + viewer),
  `FileDropzone`, `FileViewer` (dispatch par `kind`), `viewers/` (Mesh, Brep, Dxf, Image, Pdf)
- Chaque moteur est en `React.lazy()` : ouvrir un PDF ne télécharge pas three.js
- **Tableurs et e-mails** (kinds `sheet` : xlsx/xls/ods/csv, `mail` : eml/msg) : aperçu **calculé
  par le serveur**, route `files.preview` (JSON, `preview_url` du fichier, même `FilePolicy::view`
  et journal des consultations que `files.raw`). `App\Services\Files\Preview` : `SpreadsheetPreview`
  (PhpSpreadsheet, toutes les feuilles, valeurs affichées comme dans Excel, tronqué à
  `files.preview.max_rows` × `max_columns`), `EmlParser` (MIME) et `MsgParser` + `CompoundFile`
  (Outlook, OLE lu en PHP pur : **aucun paquet Composer**, `hfig/mapi` dépend de `pear/ole`
  abandonné). Fichier > `files.preview.max_bytes` (15 Mo) ou illisible → 422 `reason`, le lecteur
  propose le téléchargement. HTML du mail nettoyé par HTMLPurifier (ni script ni ressource
  distante : pas de pixel de suivi), images `cid:` reprises en data URI, rendu dans une iframe
  `sandbox` sans `allow-scripts` + CSP. Pièces jointes : `files.preview.attachment`, toujours en
  `application/octet-stream` (jamais rendues par notre origine). Aperçu en **lecture seule**. `.msg` de test fabriqués
  par `tests/Support/CompoundFileWriter`. Tests : `tests/Feature/Files/FilePreviewTest.php`,
  `resources/js/tests/lib/filePreview.test.js`.
- **Modifier dans Excel / Word** (option `FILES_OFFICE_EDIT`, **false** par défaut : sans Office
  sur le poste le bouton ne ferait rien) : `files.json.office-edit` (même contrôle que
  « Remplacer ») renvoie un lien `ms-excel:ofe|u|…/dav/{jeton}/{nom}` qu'ouvre l'Office du poste.
  `App\Services\Files\OfficeEdit` : jeton aléatoire de 48 caractères **dans le chemin**, session
  (fichier, utilisateur, langue du clic) et verrou WebDAV **dans le cache** (aucune table ; vidage
  du cache = rouvrir), expiration glissante `files.office_edit.ttl_minutes` (480). `OfficeDavController`
  (`routes/dav.php`, enregistré **avant** web, **hors groupe web** : ni session ni CSRF) sert
  OPTIONS / PROPFIND / GET / LOCK / UNLOCK / PUT ; droits relus à chaque requête (`view` pour lire,
  `replace` pour verrouiller / enregistrer). **Chaque enregistrement (Ctrl+S) = une nouvelle version**
  (`FileVersioning::replace`, commentaire « Modifié dans Office », indice gardé), la session suit
  la dernière ; version déposée entre-temps par un autre → 409 (Office propose « Enregistrer
  sous »). Formats : `files.office_edit.schemes` (xlsx, xls, csv → Excel ; docx, doc → Word).
  À valider sur le poste client : Office peut refuser une adresse HTTP (prévoir HTTPS), et
  Apache doit laisser passer PROPFIND / LOCK jusqu'à PHP. Tests : `tests/Feature/Files/OfficeEditTest.php`.
- **STL/OBJ/PLY/3MF/glTF** : loaders three.js — **STEP/IGES/BREP** : `occt-import-js`
  (OpenCascade en WASM, 7,4 Mo chargés à la demande, aucun convertisseur serveur requis) —
  **DXF** : `dxf-parser` (parsing seul, pas de dépendance three) + rendu maison dans
  `resources/js/lib/dxf/toThree.js`, caméra orthographique
- **Programmes ISO** (kind `nc` : nc, tap, gcode, ngc, cnc ; rôle `cam` par défaut) : parcours
  d'outil lu **dans le navigateur** (`lib/gcode/parse.js`, sans paquet ; `toThree.js`), viewer
  `GcodeViewer` (rapides orange, usinage bleu, liste des lignes virtualisée, clic ligne ↔ parcours,
  curseur de simulation). G0-G3 (IJK / R), G17-G19, G90/G91, cycles G73/G81-G89 (G98/G99) ;
  G4 / G28 / G53 / G92 ne dessinent rien ; G41/G42, G68, macros signalés, non interprétés.
  Temps d'avance estimé (G94 seulement, hors rapides). Fichiers existants reclassés par la
  migration `2026_11_09_000010`. Tests : `resources/js/tests/lib/gcode.test.js`, `tests/Unit/Files/NcProgramKindTest.php`.
- **Vignette des lignes de devis / commande** : `picture` du détail (RadQuote, Nest4Quote, `.sym`)
  d'abord ; sinon `plan_file` du JSON (`App\Services\Files\LineThumbnailFile` : rôles plan /
  vectoriel / modèle 3D / photo de la ligne puis de l'article, miniature déjà rendue d'abord,
  chargé en une requête pour la page). Dessinée par le navigateur (`lib/files/fileThumbnail.js` :
  PDF, image, SVG à trait épaissi, DXF, STEP en vue iso) puis déposée dans `files.thumbnail_path`.
  Un STEP de plus de 15 Mo n'est dessiné qu'au dépôt dans `CadDropzone` (octets locaux).
  Tests : `tests/Feature/LineThumbnailFileTest.php`, `resources/js/tests/lib/fileThumbnail.test.js`.

### Compatibilité
`products.drawing_file / stl_file / svg_file / picture` ne sont plus la source de vérité
mais un **cache de lecture**, resynchronisé par `FileStorageService::refreshLegacyColumns()`
à chaque attache/détache. Les lignes de devis, lignes de commande, `ProductResource` et
`TaskStatuApp` continuent de les lire sans modification.

### Versions (dossier d'étude avec révisions)
`files.version_group_id` (id du premier fichier de la lignée), `version`, `revision_label`
(indice libre, proposé = `products.ind` au dépôt), `superseded_at` / `superseded_by`, nuls pour
l'existant. Écriture seulement par `App\Services\Files\FileVersioning::replace()`
(`files.json.replace`, historique `files.json.versions`, activitylog `file_version_replaced`).
- La nouvelle version reprend **tous** les rattachements de l'ancienne (entité, rôle, principal) ;
  l'ancienne reste rattachée, perd « principal », reste servie par `files.raw` / `download` et
  n'est **jamais supprimée** (suppression d'un fichier versionné → 409, `detach()` le garde).
- La liste de la GED n'affiche que `superseded_at` nul ; `refreshLegacyColumns()` suit donc la
  dernière version. Une seule version remplaçable (la dernière, sinon 409).
- Remplacer exige l'écriture sur l'entité (`FilePolicy::replace`, pas d'être l'auteur).
- **Ce qui cite un fichier par son id garde cette version** (`inspection_plans.file_id`, FAI) :
  voulu, ne pas les « mettre à jour ». Tests : `tests/Feature/Files/FileVersioningTest.php`.

### Copie vers SharePoint (Microsoft 365)
Recopie **à sens unique** : la GED reste la source de vérité, SharePoint n'est jamais lu en
retour et **rien n'y est jamais supprimé** (un fichier détaché dans l'ERP y reste).
`App\Services\Integrations\SharePoint` : `GraphClient` (Microsoft Graph, jeton
`client_credentials` en cache, pas de SDK), `SharePointMirror`, job `MirrorFileToSharePoint`.
- **Configuration en base** : Intégrations → SharePoint (`sharepoint_settings`, singleton) :
  tenant, application Entra ID, secret chiffré (`encrypted`, `$hidden`, champ vide = conserver),
  URL du site, bibliothèque (vide = par défaut), dossier racine (`ERP`), case « actif ».
  L'enregistrement teste la connexion et garde `site_id` / `drive_id`. Droit Graph conseillé :
  `Sites.Selected` + écriture sur le seul site. Aucune permission ERP dédiée (`your-company-menu`).
- **Déclenchement** : `FileStorageService::attach()` et `FileVersioning::version()` (qui copie
  les rattachements en SQL brut) appellent `SharePointMirror::queue()` — une requête si la
  liaison est inactive, **ne lève jamais** (la GED ne dépend pas de SharePoint). Un nouveau
  chemin qui écrit dans `fileables` sans passer par eux doit l'appeler aussi.
- **Arborescence** : `{racine}/{config('sharepoint.folders')[alias]}/{code} - {libellé}/` ; lignes
  de devis / commande dans un sous-dossier de leur document (`line_parents`). Un dossier
  d'entité est nommé **une fois** (id gardé dans `sharepoint_mirror_items`) : renommer l'entité
  ne crée pas de doublon. Noms nettoyés par `SharePointNames` (caractères interdits, noms réservés).
- **Jamais recopiés** : alias absents de `config('sharepoint.folders')`, alias confidentiels
  (`FileableRegistry::CONFIDENTIAL`, même si ajoutés à la config), tout fichier **aussi** rattaché
  à une entité confidentielle, trames de devis et leurs lignes.
- **Versions** : une ligne `sharepoint_mirror_items` par (lignée, entité) ; une nouvelle version
  remplace le contenu du **même élément** SharePoint (historique des versions de SharePoint).
  > 4 Mo : session d'envoi par morceaux (URL de session sans jeton).
- **Erreurs** : réseau / 429 / 5xx → réessai (Retry-After respecté) ; 401-403, site ou fichier
  illisible → `failed` aussitôt, bouton « Relancer les échecs ». Dossier / élément supprimé dans
  SharePoint (404) → recréé une fois. Le worker de queue doit tourner.
- **Existant** : bouton « Recopier les fichiers existants » ou `wem:sharepoint:sync` (dernières versions).
- Non fait : bouton « Ouvrir dans SharePoint » dans la GED (`folder_web_url` / `web_url` sont
  gardés pour ça), création des dossiers à la création d'une affaire, regroupement par client.
  À valider sur un vrai tenant (tests en `Http::fake`).
- Tests : `tests/Feature/SharePoint/`.

## Description des droits

Écran Votre société → Rôles et permissions : chaque droit affiche une description sous son
nom (`resources/lang/{fr,en}/permissions.php`, clé `descriptions.{nom}`). **Un nouveau droit
(migration ou seeder) doit y être décrit** dans les deux langues, sinon
`tests/Feature/PermissionDescriptionsTest.php` échoue. Un droit créé à la main s'affiche sans description.

**Refus 403 explicites** (`App\Support\ForbiddenMessage`, `App\Exceptions\Handler::render`) : un 403 levé
(`abort(403)`, droit Spatie manquant, policy) renvoie en AJAX `{ message, error }` avec un texte lisible —
droit manquant nommé avec sa description, sinon texte de `abort(403, '…')`, sinon `forbidden.generic` ;
la page 403 affiche la même raison. Les écrans React qui lisent `data.error` / `data.message` l'affichent
sans changement. Préférer `abort(403, __('…'))` à un `abort(403)` nu pour dire **pourquoi**.
Tests : `tests/Feature/ForbiddenMessageTest.php`.

## Jetons d'API : capacités et droits

Écran Votre société → Tokens API (`ApiTokenController`, `components/ApiTokensPage.jsx`) : jeton créé
**pour l'utilisateur choisi** (compte technique conseillé), capacités cochées (au moins une, jamais
`*`), durée de `config('api_tokens.durations')` (1 / 3 / 6 / 12 mois, 1 an par défaut, « sans
expiration » déconseillé), avertissement si le propriétaire n'a pas le droit d'une capacité ;
création et révocation tracées par activitylog (`api_token_created` / `_revoked`). Tous les jetons
listés avec leur propriétaire ; un jeton `*` (d'avant) est signalé « à remplacer ».
  **Modifier** (crayon, `admin.api-tokens.update`, PATCH) : nom, propriétaire, capacités, durée (repart
  d'aujourd'hui) **sans changer le secret** ; champ absent = inchangé, `*` jamais accordé (un jeton `*`
  se restreint, jamais l'inverse) ; activitylog `api_token_updated` (avant / après).
- **Contrôle** : middleware `api.ability:{capacité}` (`RequireTokenAbility`) sur chaque route Sanctum
  = capacité du jeton **et** permission métier du propriétaire (`config('api_tokens.abilities')`,
  libellés `resources/lang/*/api_tokens.php`). `UpsertQuoteRequest` / `UpsertProductRequest::authorize()`
  appellent la même règle (`RequireTokenAbility::allows`). Fichiers : permission par entité
  (`FileApiController`, `FilePolicy`), pas dans la config.
- **Compatibilité** : un jeton `*` garde le comportement d'avant (permission non vérifiée) sur les
  routes `legacy` (clients, quote, product, leads/inbound, n2p/sheet-lots) ; ailleurs (prospects,
  nests, remnants, fichiers) la permission vaut pour lui aussi. Une session (TransientToken) n'est
  jamais un jeton `*`. **Une nouvelle route au jeton** : une capacité dans la config (`legacy` faux),
  `api.ability` sur la route, libellé FR / EN, ligne du tableau de `docs/API.md`.
- Limite d'appels **par jeton** (`RouteServiceProvider`, clé `token:{id}`) ; `sanctum:prune-expired`
  planifié chaque jour (jetons expirés depuis `api_tokens.prune_after_hours`, 168) ; CORS : origines
  de `CORS_ALLOWED_ORIGINS` (vide = aucune ; seuls les appels depuis un navigateur sont concernés).
  **Changement cassant** : avant le 2026-12-02 la config valait `*` ; une instance reliée à Nest4Quote
  (appels depuis la page web) doit porter `CORS_ALLOWED_ORIGINS=https://nest4quote.com`.
  `Idempotency-Key` accepté, `X-RateLimit-*` / `Retry-After` / `Idempotent-Replayed` exposés.
- Tests : `tests/Feature/Api/ApiTokenAbilitiesTest.php` (vrais jetons Bearer ; `forgetGuards()` entre
  deux appels d'un même test, sinon le garde garde le premier jeton).
- **Écriture des devis par l'API** (`Api\QuoteController`) :
  - `quotes.external_system` + `external_id` (hors `$fillable`, unique, jamais recopiés par
    `QuoteDuplicator`) : un `POST` du même couple met à jour ce devis (200) ; référence ni changée
    ni partagée (409).
  - `Idempotency-Key` (middleware `idempotency`, `EnsureIdempotency`) sur `POST /quote` : réponse 2xx
    rejouée 24 h par jeton, autre contenu → 422, requête en cours → 409.
  - `PUT` (et `POST` par référence) refusé en 409 sur une trame ou un devis 3-6 (gagné, perdu, fermé,
    obsolète) ; ouvert / envoyé restent modifiables (Nest4Quote renvoie le devis entier en `PUT` à
    chaque envoi, sans `statu` ni id de ligne).
  - `statu` limité à 1 / 2 ; `"lines": []` exige `replace_lines: true`. `code` **non** contrôlé (pas
    d'index unique ; Nest4Quote y met sa référence client).
  - Tests : `tests/Feature/Api/QuoteApiSafetyTest.php`.
  - **Article matière d'une nomenclature** (`App\Services\Quotes\QuoteComponentResolver`) : une tâche de
    type 2-6 / 8 sans `component_id` qui envoie la clé `component` voit son article cherché — `component.code`,
    sinon (tôle, type 3) famille `nest_type = sheet`, matière (casse et espaces ignorés), épaisseur, format
    `x_size` / `y_size` (tourné admis). Un seul → `component_id` ; aucun ou plusieurs → ligne sans article +
    `warnings` à côté de `data`, jamais bloquant. **Sans la clé, aucune recherche** : un appelant qui envoie
    « 1 par pièce » ne doit pas réserver ni acheter une tôle entière par pièce. La quantité d'une ligne
    rattachée est en unité de l'article (moitié de tôle = 0,5) : `tasks.qty` en `decimal(14,6)` depuis
    `2026_12_02_000200` (cast `float`), arrondie à 6 décimales à la réception (bruit des flottants de Nest4Quote). Achat : `Task::purchaseQty()` arrondit **au-dessus** (lignes d'achat
    et de demande de prix créées depuis une tâche), fractions d'un même article regroupées avant l'arrondi
    (section « Achat des fractions d'article »). Nest4Quote : option « fraction de tôle » de son panneau ERP.
    Tests : `tests/Feature/Api/QuoteApiComponentTest.php`.
  - **Article d'une ligne** : `lines.*.product_code` (code article de l'ERP, ex. réf. d'un article
    bibliothèque Nest4Quote) → `product_id` ; inconnu = ligne sans article + `warnings`. Le `code` de
    la ligne n'est **jamais** rapproché d'un article (codes de pièce générés, codes CSV). Même test.
- **Lectures par jeton** (2026-12-02) : `companies`, `product`, `quote`, `order`, `exports/sales-orders`,
  `tasks`, `deliveries`, `invoices`, `stock`, `energy-consumptions` (paginé aussi), une capacité chacune (permission
  toujours vérifiée ; `clients:read` / `stock:read` en `,strict`) ; `settings/company`,
  `settings/payment-conditions`, `settings/payment-methods` (`settings:read`, sans droit métier sauf
  IBAN / BIC sous `invoices-menu`, `Api\SettingsController`, `FactoryResource`). Trait `Api\Concerns\ListsForApi` :
  `cursorPaginate` par id, `per_page` ≤ 100, `updated_since`, filtres d'égalité déclarés.
  `DeliveryResource` / `InvoiceResource` (totaux depuis les lignes) sans commentaire interne ;
  `StockController` sans coût moyen, quantités en une requête. **Garde `api` et groupe `auth:api`
  supprimés** (`users.api_token` n'a jamais existé) ; Qonto / PDP de l'API sous `integrations:manage`
  (doublons internes des écrans). `authenticateApiUser()` des tests = Sanctum + droits de toutes les
  capacités. Tests : `tests/Feature/Api/ApiReadTest.php`, `ApiSettingsTest.php`.
- **Webhooks sortants** (`config('integrations.webhooks')`) : endpoints **sortants** de l'écran
  Intégrations → Endpoints dont le `system_code` n'est pas réservé (`reserved_systems` : `n2p`, dont
  les envois restent ceux de `N2PClient`), événements cochés (`quote.created|updated|accepted`,
  `order.created|updated`, `delivery.created`, `invoice.created|paid`). `WebhookObserver` (devis hors
  trames, commandes, BL, factures) → `WebhookDispatcher` (abonnements en cache 5 min, vidé à
  l'enregistrement d'un endpoint ; rien sans abonné ; après commit) → une `integration_deliveries`
  par endpoint (`event_id` propre, réutilisé à chaque essai) → job `SendWebhook` : HMAC-SHA256 hex de
  `{timestamp}.{corps}` (en-têtes de l'endpoint, défauts `X-Timestamp` / `X-Signature-256`),
  `X-Event-Id` / `X-Event-Type`, réessais `retry_max` / `retry_backoff`, `attempts` (migration
  additive). Journal purgé chaque jour par `wem:integrations:prune-deliveries`
  (`integrations.delivery_retention_days`, 30). Relance : bouton du journal (`admin.integrations.endpoints.deliveries.replay`). `data`
  court + `api_url` (lecture par l'API). Écriture de masse : rien n'est émis. Tests :
  `tests/Feature/Api/WebhookTest.php`.
- **OpenAPI** : `docs/openapi.json` généré par **Scramble** (`dedoc/scramble`, `require-dev` : jamais
  installé en production ; `config/scramble.php`, configuration dans `AppServiceProvider` sous
  `class_exists` : routes `auth:sanctum` hors `api/integrations`, sécurité Bearer). **Après tout
  changement de l'API : `php artisan scramble:export`** (PHP 8.4) et commiter le fichier ; page
  locale `/docs/api`. Ressources annotées `@mixin` (sinon avertissements). `ApiRouteAbilitiesTest` :
  chaque route au jeton a une capacité connue et décrite FR / EN, refuse capacité ou droit absents
  (routes sans paramètre), et figure dans `docs/openapi.json`.

## Connecteur IA (MCP, lecture seule)

`POST /mcp/erp` (`routes/ai.php`, chargé par `laravel/mcp`, **hors groupe web et hors préfixe de
langue**) : Claude Desktop / Claude Code / autre client MCP lisent l'ERP avec les outils de
l'assistant interne. Doc client : `docs/mcp.md`. `MCP_ERP_ENABLED` (vrai) : faux = route absente.
- **Jeton** : `auth:sanctum` + `mcp.token` (`EnsureMcpToken`) = `PersonalAccessToken` portant
  `mcp:read` **en toutes lettres** (jeton `*` et session refusés, 403 journalisé) + `api.ability:mcp:read`
  (contrat de `ApiRouteAbilitiesTest`). Capacité `mcp:read` de `config/api_tokens.php`, permission nulle.
- **Outils** : `App\Mcp\Servers\ErpReadServer::boot()` construit un `App\Mcp\Tools\RegistryTool` par
  entrée de `ERPToolRegistry::definitions()` (déjà filtré par les menus) : un outil ajouté au registre
  est exposé sans autre code. Schéma repris tel quel (`toArray()` surchargé), annotations `readOnlyHint`.
  Exécution par `ERPToolRegistry::dispatch()` ; outil non proposé = « Tool not found » du paquet.
- **Profil de données** (`App\Services\Mcp\McpDataProfile`, sur le **résultat**, à toute profondeur) :
  clés `contact*` retirées sauf `AISettingsResolver::allowsPersonalData()`. Prix d'achat et remises
  **exposés** comme à l'écran (décision du 2026-12-01). Le chat interne n'est pas filtré.
- **Charge** : limiteur `mcp` par jeton (`MCP_RATE_PER_MINUTE`, 30, 429 journalisé),
  `mcp.query-timeout` (`LimitMcpQueryTime` : `max_execution_time` MySQL / `max_statement_time`
  MariaDB, `MCP_QUERY_TIMEOUT_MS` 5000), plafond de 500 lignes de `query`.
- **Journal** `mcp_calls` (`McpCallLogger`, ne lève jamais) : jeton (sans FK), utilisateur, méthode,
  outil, paramètres tronqués, lignes (`count` du résultat), durée, statut `ok | error | denied | limited`,
  IP. Écran `admin/mcp-calls` (Blade, `audit-access-log`). Purge par `rgpd:purge` (`mcp_erp.log_retention_days`, 365).
- `UniversalQueryTool` : refus de la liste blanche (`InvalidArgumentException`) expliqué au modèle ;
  toute autre erreur (SQL, délai) = message générique, détail dans le log. Liens des outils par
  `ToolLinks::to()` (préfixe de langue explicite ; les anciens `/workflow/...` menaient à un 404).
- Tests : `tests/Feature/Mcp/ErpMcpServerTest.php` (vrais jetons Bearer).

## Base article : lecture / écriture (products-menu, products-edit)

`products-menu` = **lecture** de la base article (index, fiche, gamme, nomenclature, GED) ;
`products-edit` = **écriture** (création, modification, duplication, fusion — avec
`products-merge` —, fournisseurs, grille tarifaire, champs personnalisés `type=product`, import
CSV, gamme / nomenclature de l'article, dépôt / modification / détachement de fichiers sur
l'alias `product`). Migration `2026_10_30_000060` : donnée à Admin, à tous les rôles et
utilisateurs qui avaient `products-menu` (rien ne change pour l'existant).
- `App\Services\Products\ProductCatalogAccess` : `canEdit()`, et rattachement à un article
  d'une tâche / d'un sous-ensemble **par l'objet visé** (chaîne `sub_assembly_id` remontée),
  jamais par le seul `id_type` de l'URL. Posé dans `TaskManageApiController` (toutes les écritures).
- GED : `FileableRegistry::WRITE_PERMISSIONS` (contrôlé par `resolveEntity(..., write: true)`)
  **et** `FilePolicy::update/delete` (fichier attaché à un article, même déposé par soi).
- Restent ouverts aux devis / commandes : sélecteurs (`products.json.search`, `select-data`),
  « Décomposer » (gamme de l'article copiée dans la ligne). « Créer l'article » depuis une ligne
  de devis / commande exige `products-edit` (middleware de route + endpoint retiré du front).
- API Sanctum `api.product.store/update` : `products-edit` exigé depuis le 2026-12-02 (capacité
  `products:write`), sauf jeton `*` d'avant (section « Jetons d'API »). Non couvert : création
  d'outil presse plieuse (`ToolStockService`).
- Fiche en lecture : bandeau `products.read_only`, formulaire en `fieldset disabled`, gamme
  `data-statu="0"`, GED `fileManagerCanEdit = false`. Tests : `tests/Feature/Products/ProductEditPermissionTest.php`.

## Catalogues standard (tôles, tubes, visserie)

Écran Articles → Catalogues standard (`/products/catalog`, `products-edit`, React
`components/products/ProductCatalogApp.jsx`). **Le catalogue propose, l'utilisateur crée** : aperçu
sans écriture (`products.catalog.json.preview`), puis création des codes cochés (`.store`).
- **Même référence et mêmes codes que Nest4Quote, sans synchronisation** : `resources/data/catalog/reference.json`
  (10 matières avec code court, 254 profilés ISO, 139 articles de visserie), copie régénérée par
  `node tools/catalog/build-reference.mjs [chemin de Nest4Quote]` (recopie aussi `tests/Fixtures/catalog-codes.json`).
  Règle `App\Services\Products\CatalogCodes` : `TOL-{matière}-{ép}-{grand}x{petit}`, `TUB-{matière}-{réf. ISO}`,
  visserie = sa référence normalisée. La fixture fait foi des deux côtés (PHP, JS et Python de Nest4Quote) :
  **ne jamais changer la règle d'un seul côté.**
- **Jamais touché** : un code existant (sauté, même coché) ; un article de même matière, épaisseur et géométrie
  sous un autre code (codes du client) est signalé « semblable » et décoché par défaut. Clients existants :
  leurs codes restent, le catalogue sert aux articles suivants.
- Tôle → famille `nest_type = sheet`, tube → `bar` (sinon 422 : nesting, chutes et devis ne les verraient pas) ;
  poste = celui de la famille. Tôle : matière = nom du catalogue (« S235 JR », celui qu'envoie Nest4Quote),
  X × Y, poids. Tube : X = longueur de barre, profil Y × Z, tube rond = diamètre. Prix d'achat indicatif
  (€/kg du catalogue) seulement sur demande, sinon 0.
- Tests : `tests/Feature/Products/ProductCatalogTest.php`, `resources/js/tests/lib/productCatalog.test.js`.
- **Rapprochement des matières** : Nest4Quote envoie le **code** (« 304L »), le catalogue écrit le **nom**
  (« Inox 304L »). Toute comparaison de matière passe par `App\Services\Products\MaterialKey` (`of()`, et
  `constrain()` pour une requête) : casse et espaces ignorés, code / nom / id de la référence = même clé,
  matière hors référence comparée telle quelle. Utilisé par l'imbrication (groupes, besoin tôles / barres via
  `material_key`, format tôle, chutes), l'article matière de l'API des devis, la déclaration de découpe et le
  « semblable » du catalogue. Tests : `tests/Feature/Products/MaterialKeyTest.php`.

## Langue des seeders

`php artisan db:seed` écrit les données de référence dans une langue choisie :
`$env:SEED_LOCALE='fr'; php artisan db:seed` (ou `SEED_LOCALE=fr` dans le `.env`, config
`app.seed_locale`), à défaut `app.locale`. `Database\Seeders\Concerns\SeedLocale` :
- libellés courts par code (unités, postes, sections, familles, ressources, horaires, congés,
  catégories d'affaire, imputations, régimes / natures / codes de TVA) :
  `resources/lang/{fr,en}/seeders.php`, `SeedLocale::text('units.KG')` ;
- contenus longs (trames de devis, grille d'audit ISO 9001) : `database/seeders/data/{nom}.{langue}.php`,
  `SeedLocale::data()`, **même structure et mêmes chiffres** dans chaque langue.
Langue sans traduction → anglais. Les **codes ne changent jamais**, seul le libellé suit la langue ;
écrit une fois en base (changer la langue ensuite ne traduit rien). Les seeders idempotents par
libellé (trames, audit) recréent leur contenu si on les relance dans une autre langue.
Faker (sociétés, contacts, adresses de démo) : `APP_FAKER_LOCALE` (`fr_FR`, `en_US`…).
Un nouveau libellé seedé : clé dans les deux langues (`SeedLocaleTest` compare les clés).
Non traduit : seeder de démo négoce (profil JSON), messages console.

## Guides utilisateur (menu « Guides »)

`/guides` liste les pas à pas illustrés, `/guides/{slug}` en affiche un. **Un guide = un dossier**
`resources/guides/{slug}/` : `guide.md` (en-tête YAML `title`, `summary`, `category`, `order`,
`duration`, `icon`, `can`, `updated` + Markdown), traduction facultative `guide.{locale}.md`,
captures dans `img/`. Ajouter un guide = déposer un dossier : ni route, ni migration, ni code.
- `App\Services\Guides\GuideLibrary` lit, filtre (`can` : une permission suffit) et rend le
  Markdown (`html_input => escape`) avec deux extensions : bloc ```` ```steps ```` (frise
  d'étapes) et citations `> ⚠️` / `> 💡` (encadrés). Les `## ` forment le sommaire latéral.
- **Options du `.env`** : `config('guides.features')` = liste blanche nom → clé de config
  (`production-release`, `qualified-supplier`, `access-log`, `nesting`, `commercial`). En-tête
  `features:` (toutes requises) = guide masqué tant qu'une option est inactive ; blocs
  `<!-- feature: nom -->` … `<!-- /feature -->` (`!nom` = option inactive), retirés **avant**
  la conversion (sommaire compris), non imbriquables. Nom inconnu = inactive.
- **« ? » d'aide dans l'application** : `<x-guide-help guide="slug" section="ancre" />` (Blade) et
  `<GuideHelp guide="slug" section="ancre" />` (React, `components/GuideHelp.jsx`, lit
  `<meta name="guide-links">` du gabarit). Rien n'est affiché si l'utilisateur ne peut pas lire le
  guide (permission, option). Une section se vise par son **ancre explicite** `## Titre {#ancre}`,
  identique en FR et EN : **ne jamais renommer ni supprimer une ancre** (un titre se reformule
  librement). `GuideHelpTest` relit le code (`guide` puis `section`, en littéraux) et échoue si une
  ancre visée manque dans une langue. L'export wiki retire les `{#…}`.
- Captures servies par `guides.media` (images du dossier `img/` seulement, `nosniff`).
- Production des guides : agent `training-writer` + Playwright (`tools/training/`, scénarios
  rejoués sur l'instance **locale**, données préfixées `[FORMATION]`, identifiants
  `TRAINING_EMAIL` / `TRAINING_PASSWORD` du `.env`). Jamais sur une instance client.
- Tests : `tests/Feature/GuidesTest.php`.

## Plans de contrôle (bullage) — lot 1 du chantier FAI

Écran « Plans qualité » (`/quality/plans`, menu Qualité → Inspection), bulleur
(`/quality/plans/{plan}/bubbler`) et onglet « Plans de contrôle » de la fiche article.
L'ancien écran d'inspection est **supprimé** : son URL (`quality.inspection.projects`, citée
par d'anciennes notifications) redirige vers Plans qualité ; ses tables `inspection_documents`,
`inspection_instruments`, `inspection_nonconformities` sont supprimées par migration **si
vides** (sinon conservées, orphelines, avec un avertissement).
- **Plan de contrôle** = `inspection_plans` : article + révision (= `products.ind`, ou l'indice
  de la ligne de commande) + fichier plan **de la GED de l'article**. Brouillon → validé (figé,
  409 sur toute écriture) ; « Nouvelle version » recopie les cotes, et sa validation rend
  obsolète le plan validé **de la même révision** seulement (des commandes à l'ancien indice
  peuvent tourner).
- **Cotes** = `inspection_control_points` avec `inspection_plan_id` (l'ancien
  `inspection_project_id` est devenu facultatif) : rectangle et bulle en **proportions de la
  page** (0–1), tolérancement géométrique, `is_fai`, opération (`methods_services_id`).
  `tol_min` / `tol_max` restent des **écarts signés** ; une tolérance géométrique = nominal 0,
  tol_max = zone. Coordonnées toujours dans le **repère de la page d'origine** :
  `inspection_plans.rotation` (0/90/180/270, en plus du /Rotate du PDF) n'est qu'un affichage,
  converti à l'écran (`toView` / `toPage` du bulleur, `InspectionPlan::toView()` pour la
  renumérotation).
- **Onglet « À bullé »** : `App\Services\Inspection\ControlPlanNeeds` (2 requêtes, test de
  comptage). Besoin = `companies.requires_control_plan`, sauf forçage
  `products.control_plan_mode` (`always` / `never`).
- **Droits** : écrans `/quality/*` sous `quality-menu` ; lecture des plans par `inspection-plans` /
  `inspection-dossiers` (fiche article, écran tâche) pour tous ; `inspection-plans-edit` (créer, bullé) et
  `inspection-plans-approve` (valider), posés en middleware de route.
- **Lecture de la zone tracée** (pré-remplit la fiche, n'enregistre rien d'autre que ce
  pré-remplissage, l'utilisateur relit) : texte du PDF dans le rectangle (`textIn`, décodé par
  `parseDimensionText` de `characteristics.js`, tests Vitest), sinon image découpée envoyée à
  `App\Services\Inspection\CharacteristicReader` (provider IA actif, même patron que les
  justificatifs de notes de frais ; seule la zone part, jamais le plan ; route throttlée 30/min).
- **pdf.js** (`pdfjs-dist`, chargé à la demande, `resources/js/lib/pdf/pdfRender.js`) dessine
  le plan sous les bulles. Le lecteur PDF de la GED reste celui du navigateur.
- **Miniatures** : rendues par le navigateur puis déposées (`files.thumbnail_path`,
  `inspection_plans.thumbnail_path`, `App\Services\Files\ThumbnailStore` : PNG/WebP/JPEG
  ≤ 480 px relus dans les octets). Aucun moteur PDF côté serveur.
- **Contrôle en fabrication (lot 2)** : `App\Services\Inspection\TaskInspection`. Un dossier
  (`inspection_projects` avec `inspection_plan_id`) par ligne de commande dont l'article a un
  plan **validé à l'indice commandé**, créé au démarrage de la tâche ou à l'ouverture de
  l'onglet ; premier dossier d'un article à un indice = premier article (`is_fai`). Une
  session de mesure par tâche, une mesure par (session, cote, pièce `part_index`), la grille
  affiche la dernière toutes tâches confondues. Pièces à mesurer selon l'échantillonnage
  (`partsFor`, grille plafonnée à 50 pièces) ; une cote FAI d'un dossier FAI exige la pièce 1.
  Jugement par `InspectionControlPoint::evaluate()` ; sans tolérance, l'opérateur juge.
  Écran tâche : onglet « Contrôle » (`components/inspection/TaskInspection.jsx`, plan bullé +
  grille, appareils `quality_control_devices`) et **simple avertissement** à la déclaration de
  pièces bonnes tant que la pièce 1 n'est pas mesurée — **jamais de blocage serveur** (test).
  Onglets « En cours » / « Terminés » de Plans qualité.
- **Contrôle libre** (article choisi à la main, sans commande ni tâche : réception, audit) :
  bouton « Contrôler » d'un plan validé → `TaskInspection::createFree()`, page
  `/quality/inspections/{dossier}`, même composant de saisie (`TaskInspection.jsx`, prop
  `baseUrl`). Un dossier est donc identifié par lui-même, pas par une tâche
  (`InspectionDossierController` sert les deux portes).
- **NC depuis une mesure** hors tolérance : `TaskInspection::declareNonConformity()` crée une
  NC du module qualité (`quality_non_conformities`, code `NC-CTRL-{mesure}`) pré-remplie
  (exigence via `InspectionControlPoint::requirementText()`, valeur, pièce, appareil,
  opérateur, commande, tâche) et la relie à la mesure ; une seule NC par mesure.
- **Rapport premier article (lot 3)** : `App\Services\Inspection\FaiReport` (formulaires 1-3
  sur le modèle AS9102, tout déduit de l'ERP sauf `FaiReport::EDITABLE`), page
  `/quality/inspections/{dossier}/report`, signatures « vérifié » (`inspection-plans-edit`)
  puis « approuvé » (`inspection-plans-approve`, fige le rapport), PDF `print/inspection-fai`
  rangé dans la GED de la commande (sinon de l'article), rôle `controle`. Format neutre ou
  AS9102 : `config('inspection.report_format')` / `INSPECTION_REPORT_FORMAT`.
- Tests : `tests/Feature/Inspection/`. Suite (lots 2-4) : mémoire `project_quality_plans_fai_chantier`.

## Visite sur site (opportunité, mobile)

`/opportunities/{id}/visit` : page autonome sans sidebar (`opportunity-visit.blade.php` →
`components/visits/OpportunityVisitApp.jsx`), un brouillon `opportunity_visits` par visite.
- **Photos** : réduites à 2560 px dans le navigateur, envoyées par `files.json.store` dans la
  GED **de l'opportunité** (rôle `photo`, hashtag `visite-{id}`) — pas de stockage propre.
- **Cotes** : JSON `measurements` [{label, value, unit, note}], sauvegarde automatique.
- **Mémo vocal** : `MediaRecorder` → `VisitTranscriptionService` (Whisper OVH, clé OVH de
  l'écran IA). L'audio n'est **jamais écrit** côté serveur (fichier temporaire de la requête) ;
  en cas d'échec le navigateur le garde pour réessayer. Sans clé OVH : dictée navigateur.
- **Compte rendu** : `VisitReportService`, provider IA actif, éditable ; la validation crée un
  événement type 3 « Visite sur site » et fige la visite.

## Dossier d'affaire (synthèse de l'opportunité)

L'affaire **est** l'opportunité : pas d'entité propre. Onglet « Synthèse » (premier, actif)
de `opportunities.show`, alimenté par `opportunities.json.summary` / `.timeline`
(`OpportunitySummaryController`, mêmes middlewares que la fiche).
- **Périmètre** (`App\Services\Affairs\AffairScope`) : devis `opportunities_id` → commandes
  client `quotes_id` → lignes article → tâches → lignes d'achat `tasks_id` ; factures par
  `order_id` **ou** par une ligne de facture sur une ligne de l'affaire (facture
  multi-commandes). Un devis sans opportunité reste un devis courant, jamais rattaché.
- **`AffairSummaryService`** : étape déduite des documents (`App\Enums\AffairStage`),
  blocages par règles explicites (devis expiré / envoyé sans réponse, achat en retard,
  réception partielle, tâche suspendue, commande en retard, facture échue, visite non
  validée), prochaine action, montants. **11 requêtes quelle que soit la taille** (risques et NC compris), lectures
  en `toBase()` (les accesseurs de prix feraient une requête par ligne) — couvert par un
  test de comptage. Seuils dans `config/affairs.php`.
- **Permissions** : les sections d'un module dont l'utilisateur n'a pas le menu
  (`quotes-menu`, `orders-menu`, `purchases-menu`, `deliverys-menu`, `invoices-menu`)
  disparaissent avec leurs blocages, montants et actions ; l'étape reste calculée sur tout.
- Front : `components/affairs/AffairSummary.jsx` et `AffairTimeline.jsx` (onglet
  `#TimeLine`, chargé quand il devient visible). Traductions `resources/lang/*/affairs.php`.
- Tests : `tests/Feature/Affairs/`.

### Registre des risques de l'affaire
`affair_risks` (opportunité, commande de l'affaire facultative, catégorie de
`config('affairs.risks.categories')`, probabilité et gravité 1-4, action de maîtrise, responsable,
échéance, statut `open` | `mitigated` | `closed` | `occurred`), activitylog, **jamais supprimé**.
`App\Services\Affairs\AffairRiskRegister`, routes `opportunities.json.risks*` (écriture sous
`permission:opportunities-menu`), onglet « Risques » (`components/affairs/AffairRisks.jsx`, DataTable).
- **Criticité** = P × G ; **actif** = ouvert ou survenu ; **critique** = actif et criticité ≥
  `affairs.risks.critical_threshold` (`AFFAIRS_RISK_CRITICAL_THRESHOLD`, 9).
- **Clôture d'un risque critique** (criticité avant **ou** après la saisie) : permission
  `affair-risk-close` (Admin par migration), sinon 403. Autres statuts libres.
- **Synthèse** : 10ᵉ requête ; blocages `risk_critical` (danger) et `risk_overdue` (warning, échéance
  passée), tous deux possibles sur un même risque ; bloc `risks` (hors `sections`, `counts` inchangé)
  pour la carte « Risques critiques ouverts ». Section `risks` toujours visible.
- **Revue de contrat** : `affair_categories.requires_risk_register` (faux par défaut) →
  `ContractReview::state()['risk_register']` non nul tant qu'aucun risque (affaire ou commande),
  bandeau dans l'onglet ; **jamais bloquant** (test).
- Tests : `tests/Feature/Affairs/AffairRiskRegisterTest.php`, `resources/js/tests/lib/affairRisks.test.js`.

## Préremplissage des sociétés (répertoire Sirene)

Fenêtre « Nouvelle société » et carte « Informations administratives » de la fiche : recherche
par SIRET, SIREN ou nom dans l'API Recherche d'entreprises de l'État (gratuite, sans clé),
`App\Services\Companies\CompanyRegistryLookup`, route `companies.json.registry-search`
(throttle 30/min, cache 12 h). **N'écrit rien** : l'utilisateur relit puis enregistre.
- Repris : raison sociale, SIREN, NAF (`25.62B`), adresse (SIRET = l'établissement visé, sinon le
  siège). TVA **calculée** depuis le SIREN (clé officielle), signalée comme telle : Sirene ne dit
  pas si l'entreprise est assujettie (la fiche la valide par VIES à l'enregistrement).
- Création : `storeJson` accepte `siren`, `naf_code`, `intra_community_vat` et `address`, créée
  comme adresse par défaut (libellé « Siège ») dans la même transaction. Sans ces champs,
  création identique à avant. Sur la fiche, l'adresse n'est jamais touchée (onglet Adresses).
- Entreprise ou établissement fermé : badge et avertissement, jamais bloquant.
- `COMPANY_REGISTRY_ENABLED` (vrai par défaut) : faux = ni bouton ni appel. API injoignable → 503,
  saisie manuelle possible. Seul le texte cherché part vers l'API.
- Tests : `tests/Feature/Companies/CompanyRegistryLookupTest.php`, `resources/js/tests/lib/companyRegistry.test.js`.

## Demandes entrantes (pistes créées depuis un e-mail)

L'ERP **ne lit aucune boîte mail** : la relève est faite par n8n (ou autre), l'ERP reçoit et range.
Un seul service, `App\Services\Crm\InboundLeadService::receive()`, pour deux portes :
- **API** `POST /api/leads/inbound` (`api.leads.inbound`, Sanctum, capacité `leads:inbound`,
  60/min, multipart) : `from_email` (requis), `from_name`, `subject`, `received_at`, `body`,
  `message_id`, `owner_email`, `original` (.eml / .msg), `attachments[]`. 201 créée, 200 si déjà reçue.
- **Dépôt** d'un `.eml` / `.msg` (bouton « Déposer un e-mail » de l'index des pistes,
  `leads.json.import-mail`, lu par `InboundMailFile` avec `EmlParser` / `MsgParser` de la GED),
  piste attribuée à celui qui dépose.
- **Pas de doublon** : `leads.message_id` unique (Message-ID, sinon `sha1:` expéditeur + date + objet).
- **Rapprochement** : contact par e-mail, sinon société d'un contact du même domaine (hors
  `leads.inbound.public_domains`) puis `companies.website` ; à défaut société prospect
  (`statu_customer` 3) + contact + adresse « à compléter ». Responsable : `owner_email`, sinon
  `LEADS_INBOUND_OWNER_EMAIL`, sinon aucun ; notifié (`LeadNotification`).
- `leads.subject`, `received_at`, `sender_email`, `message_id` (nullable) ; texte du mail échappé
  dans `comment`. E-mail d'origine (principal) et pièces jointes (hors images `Content-ID`) dans la
  GED de la piste, alias `lead`. Index : colonnes Objet / Reçue le (tri `COALESCE(received_at, created_at)`).
- **API prospect** `POST /api/prospects` (`api.prospects.store`, Sanctum, capacité `prospects:write`,
  60/min, JSON) : logiciel de chiffrage, formulaire du site, salon, CRM tiers ; **crée et met à jour**.
  `App\Services\Crm\InboundProspectService` (réutilise `InboundLeadService`) : `system`, `company`
  (`external_id`, `status` prospect | customer), `contact` (nom ou e-mail **et** e-mail ou téléphone,
  sinon 422), `address`, `lead` facultatif (piste seulement s'il est fourni). Rapprochement
  `company_external_refs` (`system` + `external_id`, unique, enregistré à chaque appel) → SIREN (ou
  SIRET) → contact par e-mail → domaine ; à défaut société + contact + adresse (ou « à compléter »).
  **Fiche connue : champs vides complétés seulement** (jamais la raison sociale ni une valeur
  saisie ; adresse seulement si absente ou « à compléter »), listés dans `updated` ; `customer`
  passe un prospect / inactif en client (2), jamais l'inverse. Pas de doublon de piste :
  `leads.message_id` = `api:{lead.external_id}`, sinon `sha1:` e-mail + objet + message. 201 si
  quelque chose est créé, 200 sinon. Tests : `tests/Feature/Crm/InboundProspectTest.php`.
- **`statu_customer`** : 1 = inactif, 2 = client actif, 3 = prospect. `InboundLeadService::createProspect`
  (e-mail, dictée, API) pose 3 depuis le 2026-11-27 ; avant, la société restait à 1 (défaut de la
  colonne) et disparaissait des sélecteurs (`SelectDataService`, 2 et 3 seulement).
- **Devis d'un clic** (`leads.store.quote`, POST) : opportunité créée (libellé = objet) ou reprise,
  puis devis — `App\Services\Crm\LeadConversion`, partagé avec `opportunities.store.quote`.
- **Journal des échanges** : l'historique de la société (`companies.json.timeline`) liste les
  `email_logs` de ses documents (type `email`, filtré par permission de module, 200 derniers).
  Le PDF envoyé est archivé depuis le 2026-12-01 (section « E-mails des documents »).
- Tests : `tests/Feature/Crm/`.

## Imports CSV / Excel (sociétés, articles, devis, commandes, lignes, gamme)

- **Assistant** (Votre société → Imports/Exports, onglet « Importer des données », React
  `components/imports/ImportWizard.jsx`, `App\Http\Controllers\Admin\DataImportController`,
  routes `admin.imports.{preview,check,run,template}`, type dans la liste blanche
  `ImportCsvService::WIZARD_TYPES`) : type + dépôt → correspondance champ → colonne proposée
  d'après les en-têtes (`suggestMapping` : nom exact puis début d'en-tête, noms reconnus dans
  `config/imports.php`) et **aperçu simulé** (`process(..., dryRun: true)`, rien n'est écrit) →
  import. Fichier gardé dans le stockage privé `imports/{user_id}/{jeton}` (jamais un autre
  utilisateur), supprimé après l'import ou au bout de `imports.temporary_hours`. Correspondance
  mémorisée par type dans le navigateur (`lib/importWizard.js`, nom d'en-tête par champ).
  Articles : `products-edit` exigé (403). Modèle Excel = libellés des champs, reconnus tels quels.
- **Anciens formulaires « numéro de colonne »** : routes `companies.import`, `quotes.import`,
  `orders.import`, `products.import` conservées (plus affichées) ; onglet « Importation de
  lignes » des fiches devis / commande (`quote-lines`, `order-lines`) inchangé. Tous passent
  par le même moteur `ImportCsvService::process()`.
- **Gamme** : bouton « CSV / Excel » de l'écran de gamme (`TaskManageApiController::importCsvJson`,
  colonnes nommées par l'en-tête).
- **Lecteur commun** `App\Services\Imports\SpreadsheetReader` : `.xlsx` / `.xls` (première
  feuille, valeurs calculées, dates en Y-m-d), `.csv` / `.txt` (séparateur détecté sur la
  1re ligne : `;` d'abord pour les fichiers d'avant, puis tabulation, puis `,` ; lignes sans
  limite ; BOM retiré ; UTF-16 converti). Chaque cellule ressort en UTF-8 (UTF-8 gardé, sinon
  lue en Windows-1252). Plus aucun `utf8_encode`, plus rien écrit dans `public/imports`
  (dont les fichiers suivis par git servent d'exemples et de tests).
- **Règles par ligne** : en-tête = première ligne non vide, ni erreur ni ligne importée ;
  lignes vides ignorées. Champs obligatoires, nombres (virgule décimale admise) et dates
  (`jj/mm/aaaa` ou ISO) contrôlés avant l'enregistrement. **Code déjà existant** (en base ou
  plus haut dans le fichier) : client / devis / commande **rejeté** (pas de doublon), article
  **mis à jour**. Une exception à l'enregistrement rejette la ligne (journalisée).
- Devis / commande : contact et adresse **par défaut** du client (code client en colonne).
  Lignes : unité et TVA par défaut, remise vide = 0, numérotées à la suite (`ordre` max + 1).
- Gamme : `component_code` et `unit_code` facultatifs (opération sans composant) mais
  refusés s'ils sont inconnus ; `qty` vide = 1, coûts / prix vides = 0, `seting_time` /
  `unit_time` acceptés ; premier statut du flux posé. Réponse JSON avec `technical_cut` et `bom`.
- **Messages** : « N créée(s)[, U mise(s) à jour], M rejetée(s) » + rejets « Ligne n : raison »
  (n° de ligne du fichier). Textes `resources/lang/{fr,en}/imports.php` (`wizard.*` pour l'écran).
- Fichiers d'exemple : `docs/imports-exemples/` (rejoués par un test, doivent passer sans rejet).
- Tests : `tests/Feature/Imports/`, `resources/js/tests/lib/importWizard.test.js`.

## Trames de devis, duplication, copie de lignes

Une trame est un devis `quotes.is_template = true`, éditée avec l'écran devis habituel
(code `TRAME-{id}`, hors numérotation). Elle garde un client de l'origine sans importance :
le vrai client est choisi à l'instanciation (« Nouveau devis » → « Partir d'une trame »).
- **Scope global** sur `Quotes` : une trame est invisible partout par défaut (listes,
  sélecteurs, KPI Eloquent, IA). Un écran qui édite un devis donné passe par
  `Quotes::withTemplates()` ; `onlyTemplates()` liste les trames. La liaison de route
  `/quotes/{id}` et `FileableRegistry::find()` incluent les trames.
- Les agrégats lus **directement** sur `quotes` / `quote_lines` (`DB::table`) ne voient pas le
  scope : filtrer `is_template` ou `QuoteLines::excludingTemplates()`.
- Une trame ne se convertit jamais en commande (`storeOrderJson` → 422).
- Toutes les copies passent par `App\Services\Quotes` (`QuoteDuplicator` pour un devis entier,
  `QuoteLineCopier` pour une ligne) et `Planning\BillOfMaterialsCopier` pour la gamme : la
  nomenclature est recopiée sur toute sa profondeur (les niveaux inférieurs ne portent que
  `sub_assembly_id`).

## Commentaire interne des documents

`internal_comment` (texte nullable, activitylog) sur `quotes`, `orders`, `deliverys`, `invoices`
(proformas comprises) et `purchases`, à côté de `comment` qui, lui, est **imprimé** (libellé
« Commentaire externe » sur les fiches). **Aucune vue `print/` ne le lit** : rendu des PDF inchangé.
- Fiche : champ sous le commentaire externe ; absent de la requête = inchangé. Facture émise :
  modifiable (rien ne part dans le PDF ni le Factur-X).
- Conversion devis → commande et proforma → commande : repris (`OrderService::createOrder(..., internalComment:)`).
- API : `internal_comment` en écriture sur `POST / PUT /api/quote` (absent = inchangé, `null` = effacé,
  Nest4Quote peut l'envoyer), en lecture dans `QuoteResource` / `OrderResource`. BL et factures
  de l'API ne renvoient aucun commentaire.
- Non fait : réceptions, demandes de prix, factures d'achat.
- Tests : `tests/Feature/DocumentInternalCommentTest.php`.

## Indices et variantes de devis

`quotes.parent_quote_id` (référent), `revision`, `variant_label`, nullable. Famille **à plat** :
indices et variantes pointent tous vers le référent racine, qui garde les trois colonnes à null
(indice « A » implicite). `App\Services\Quotes\QuoteRevisions`, copies par `QuoteDuplicator`.
- **Nouvel indice** (`quotes.revision`) : `QT-0001` → `QT-0001-B` → `QT-0001-C` ; le précédent
  passe en **6 Obsolète** s'il était ouvert / envoyé (gagné ou perdu : inchangé). Seul le dernier
  indice d'une ligne se révise (sinon refus, flash `error`).
- **Variante** (`quotes.variant`, libellé obligatoire) : `QT-0001-V1`, `-V2`…, ouverte en
  parallèle, origine non touchée ; chaîne d'indices propre (`QT-0001-V1-B`). Une ligne de la
  famille = code sans suffixe d'indice (`baseCode()`).
- **Devis gagné** : la fiche propose de clore les autres devis ouverts / envoyés de la famille
  (`quotes.family.close` → **5 Fermé**, pas Perdu : ni motif de perte ni opportunité perdue).
- « Dupliquer » et « Enregistrer comme trame » ne recopient **jamais** le lien (`QuoteDuplicator::RESET`).
- **PDF** : légende « Indice B · Variante : … » sous le numéro (`Quotes::printRevisionCaption()`),
  seulement si renseignée et seulement pour un devis (l'ARC a sa propre `revision`) ; `@if` collé
  à `</td>` pour qu'un devis sans indice s'imprime à l'identique. Une vue `print/custom/pdf-sales`
  ne l'affiche pas tant qu'elle n'en reprend pas le bloc.
- Fiche : carte « Historique » (référent, indices, variantes, statuts). Aucune permission dédiée
  (même droit que « Dupliquer »). Tests : `tests/Feature/QuoteRevisionTest.php`.

## Lignes de présentation (sections, sous-totaux, textes, masquage, forfait)

`quote_lines`, `order_lines` et `order_confirmation_lines` portent `line_type`
(`article` par défaut | `section` | `subtotal` | `text`, enum `App\Enums\SalesLineType`),
`hide_on_pdf` (article compté dans le total mais non imprimé) et `pdf_package`
(section imprimée au forfait : 0 détail, 1 montant seul, 2 « 1 × unité », l'unité étant
le `methods_units_id` de la section — pas d'unité « forfait » en dur).
- **Une ligne non article vaut zéro** : `HasSalesLineType` force qty/prix/remise à 0 à
  l'enregistrement, et côté commande reliquats à 0 + statuts livraison/facturation à 3.
  Une somme SQL non filtrée reste donc juste ; **un comptage ou une moyenne par ligne doit
  filtrer** (`->articles()`, `->filter->isArticle()`), de même que la ventilation de TVA.
- **Jamais livrée ni facturée** : `DeliveryLines` et `InvoiceLines` refusent à la création
  une ligne de commande non article (`OrderLines::guardArticle`), donc rien n'atteint le
  Factur-X. N2P, planning, nesting et export des commandes ne voient que les articles.
- **PDF** : `SalesPrintLayout` réécrit `$Document->Lines` (articles visibles + une ligne
  synthétique par forfait) et fournit `$printRows` aux vues qui savent afficher titres et
  sous-totaux. Un document sans présentation n'est pas touché (`printRows = null`) :
  `SalesPdfLegacyRenderingTest` compare le HTML à des références capturées avant la
  fonctionnalité — **ne jamais régénérer ces références pour faire passer le test**.
  Une vue `print/custom/*` (non versionnée) qui ignore `$printRows` imprime quand même un
  document juste, sans les titres.
- Pages client (lien public devis/commande, portail) : `SalesPrintLayout::webRows()`.
- Conversion en commande : `presentation=keep|drop` (`QuoteLineToOrderLineConverter::linesToConvert`) ;
  une section suit si un de ses articles est commandé. L'API d'upsert ne supprime jamais
  une ligne non article absente du payload.

## Import DPGF (appels d'offres bâtiment)

Option `dpgf.enabled` (`QUOTES_DPGF_IMPORT`, **false** par défaut) : inactive = ni bouton, routes
en 404. Bouton « Importer un DPGF » de l'écran des lignes de devis (statut 1) :
`components/quotes/DpgfImportModal.jsx`, `App\Services\Quotes\DpgfImporter`, `config/dpgf.php`.
- **Parcours** : dépôt (`quotes.lines.json.dpgf.preview`, fichier gardé par
  `App\Services\Imports\TemporaryImportFile` sous `imports/{user}`, comme l'assistant d'import) →
  aperçu recalculé à chaque choix d'onglet, de ligne d'en-tête ou de colonne (`.dpgf.analyse`,
  **rien d'écrit**) → correction ligne par ligne → `.dpgf.store` (lignes en fin de devis,
  transaction). Le classeur d'origine est alors rangé dans la GED du devis (hashtag `dpgf`).
- **Détection** : en-tête = première ligne qui nomme la désignation + 2 autres colonnes (N°, unité,
  qté, PU, montant ; en-tête sur deux lignes accolé), noms dans `dpgf.columns` (exact, sinon le plus
  long début : « Prix total HT » = montant). Non trouvé → l'utilisateur choisit sur le début de la feuille.
- **Classement** : poste chiffrable → article (`code` = n° de poste) ; ligne numérotée sans
  quantité, « Lot … » ou titre en capitales → section (n° gardé dans le libellé : sections **à plat**) ;
  « Total / Sous-total / Montant » → sous-total ; PM / inclus / sans objet → texte « … — PM » ;
  total général, TVA, TTC → ignorés. L'utilisateur peut changer chaque type.
- Unités par groupes d'alias (`dpgf.units` : m² = M2, ens, ft…), sinon montrée et unité par
  défaut. Ens / ft sans quantité = 1 ; autre poste sans quantité = 0, signalé. Prix = PU, sinon
  montant ÷ qté, sinon 0. Désignation > 255 caractères → texte complet dans `external_comment`.
- `SpreadsheetReader::read(..., $sheet)` et `sheetNames()` : autre onglet que le premier.
- Tests : `tests/Feature/Quotes/DpgfImportTest.php`, `resources/js/tests/lib/dpgfImport.test.js`.

## Marge du devis (interne)

`App\Services\Quotes\QuoteMargin`, **jamais imprimée** (aucune vue `print/` ne la lit).
- **Coût unitaire d'une ligne article** = opérations types 1/7 (`unit_cost × lineShare`, réglage déjà
  réparti par TaskManagePage) + nomenclature types 2-6/8 (`unit_cost × qty`) + sous-ensembles
  (`qty × coût du sous-ensemble`, même règle, toute la profondeur). Opération portant
  `sub_assembly_id` comptée avec son sous-ensemble seulement. Requêtes constantes (+1 par niveau).
- Vente = formule de `QuoteCalculatorService::getSubTotal()`. Marge % **sur le coût** (comme
  `methods_services.margin`) ; une ligne sans coût est comptée au prix de vente et signalée.
- Fiche : carte « Marge (interne) » (`include/quote-margin-card`). Lignes : `margin` dans le JSON,
  colonne masquable (`quote_lines_margin_column`), ligne `table-danger` sous
  `config('quotes.margin_alert_threshold')` (`QUOTES_MARGIN_ALERT_THRESHOLD`, 0).
- **Marge globale** (`quotes.margin.apply`) : prix = coût × (1 + taux) / (1 − remise), prix calculé
  désactivé, lignes sans coût inchangées. Refusée si une ligne a une ligne de commande ou si le
  devis a une commande (même rouvert), et hors statut 1. Les commandes ne sont jamais touchées.
- Tests : `tests/Feature/QuoteMarginTest.php`, `resources/js/tests/lib/quoteMargin.test.js`.

## Dictée de devis et « Réécrire sans fautes »

Bouton « Dicter » de l'écran des lignes de devis (statut 1), affiché seulement si un fournisseur
d'IA est configuré (`QuoteDictation::isAvailable()`). `components/quotes/QuoteDictationModal.jsx`.
- **Parcours** : texte (micro ou clavier) → `quotes.lines.json.dictation.propose` (brouillon,
  **rien d'écrit**) → correction → `quotes.lines.json.dictation.store` (lignes en fin de devis,
  transaction). Micro : `hooks/useVoiceRecorder.js` (MediaRecorder envoyé à
  `dictation.transcribe` = `VisitTranscriptionService`, Whisper OVH, audio jamais écrit ; sans
  clé OVH, dictée du navigateur). Le mémo de visite garde sa propre copie du code micro.
- **`App\Services\Quotes\QuoteDictation`** : seuls la consigne, la liste des unités et le texte
  partent chez le provider (ni client ni prix). Unité reconnue par code ou libellé, sinon montrée
  à l'utilisateur (`unit_text`). **Prix repris seulement s'il est dicté**, sinon 0. Aucun calcul
  de quantité par l'IA. Matière → `quote_line_details.material`, précisions → `internal_comment`.
- **Marque** `quote_lines.ai_proposed_at` (hors `$fillable`, `ai_proposed` dans le JSON des
  lignes, pastille « IA », jamais imprimée) ; remise à null par `QuoteLineCopier` (copie,
  import, duplication de devis).
- **Commande** (`App\Services\Workflow\OrderDictation`, `OrderDictationController`, routes
  `orders.lines.json.dictation.*`) : même brouillon (`QuoteDictation::propose`) et même fenêtre ;
  permise **seulement** sur une commande client (pas interne) au statut 1 **sans aucun ARC**
  (`refusal()`, sinon 403 avec message, endpoints non posés). Lignes en fin de commande, restes à
  livrer / facturer = qté, TVA par défaut, plafond d'encours contrôlé (409 + passe-droit dans la
  fenêtre). Marque `order_lines.ai_proposed_at` (hors `$fillable`), remise à null à la duplication.
  Tests : `tests/Feature/Orders/OrderDictationTest.php`.
- **Données personnelles vers l'IA** : `ai_settings.allow_personal_data` (faux par défaut, hors
  `$fillable`, `personal_data_allowed_at / _by` tracés), interrupteur de la carte Intégrations → IA,
  lu par `AISettingsResolver::allowsPersonalData()` (faux sans ligne en base : le .env seul n'autorise
  rien). **Changer de provider le retire.** Ne conditionne que les fonctions qui envoient des noms /
  coordonnées de tiers — aujourd'hui la seule dictée de piste ; assistant, visite, justificatifs,
  dictée de devis / commande ne le lisent pas. Une nouvelle fonction de ce type doit le lire.
- **Piste** (`App\Services\Crm\LeadDictation`, `LeadDictationController`, routes
  `leads.json.dictation.*`, bouton « Dicter une piste » de l'index, `components/leads/LeadDictationModal.jsx`) :
  exige l'autorisation ci-dessus (403 sinon, bouton absent). L'IA extrait société, contact,
  coordonnées, objet, besoin, priorité ; l'**ERP** rapproche (contact par e-mail → sa société, sinon
  nom de société identique ; nom approchant = simple proposition), rien de la base ne part. Création :
  société inconnue = prospect (`InboundLeadService::createProspect`), contact créé, adresse à compléter,
  source « Téléphone » modifiable, piste attribuée à celui qui dicte. Tests : `tests/Feature/Crm/LeadDictationTest.php`,
  `resources/js/tests/lib/leadDictation.test.js`.
- **Appel IA commun** `App\Services\AI\DirectTextCompletion` (Claude ou API compatible OpenAI,
  sans outils, aucune consommation enregistrée). Indisponible / en échec → 502 avec message.
- **Fournisseurs** (Intégrations → IA) : Claude, et compatibles OpenAI `AISettingsResolver::OPENAI_COMPATIBLE`
  = OVH, **Mistral AI** (clé obligatoire, refus à l'enregistrement sans clé) et **Ollama** (installé chez le
  client, sans clé, URL par défaut `http://127.0.0.1:11434/v1`, délai 180 s). Un fournisseur ajouté : entrée
  dans `config/ai.php` (modèle et URL par défaut, seule source), `AISettingsController::PROVIDERS` (libellé,
  `key` = required | anonymous | none, `key_placeholder`), `ai_providers.destination.{fournisseur}` dans chaque
  langue (phrase de confidentialité des dictées, `privacy_text` + `AISettingsResolver::privacyNotice()`, construite
  côté serveur) et ligne de `/rgpd-policy` s'il est sous-traitant.
  Transcription vocale (Whisper) : toujours la clé OVH. Tests : `tests/Feature/AI/MistralOllamaProviderTest.php`.
- **« Réécrire sans fautes »** (`App\Services\AI\TextRewriter`, route `ai.rewrite`, throttle 30/min) :
  proposition avant / après, l'utilisateur choisit de la reprendre. Désignation du tiroir de ligne
  (`components/ai/RewriteButton.jsx`) et `<x-FormTextareaComment :rewrite="true" :max-length="…">`
  (commentaire du devis, commentaire externe de ligne), branché par `lib/aiRewrite.js` dans `app.js`.
  Proposition plus longue que le champ : signalée, non reprise.
  **Éditeurs riches** (`include/ai-rewrite-rich`, `bindRichRewriteButtons`) : e-mail des documents,
  commentaires de piste, d'opportunité et d'article. `ai.rewrite` avec `html` →
  `TextRewriter::rewriteHtml()` : seuls les morceaux de texte partent (JSON `segments`, même nombre
  exigé sinon 502), remplacés un à un, balises / liens / images / signature intacts, morceau dont les
  `{variables}` changent gardé tel quel, sortie passée par `SafeHtml`. E-mail, piste, opportunité
  (`personal`) : bouton seulement si `allowsPersonalData()` ; article : toujours. Tests :
  `tests/Feature/AI/RichTextRewriteTest.php`.
- Tests : `tests/Feature/Quotes/QuoteDictationTest.php`, `tests/Feature/AI/TextRewriteTest.php`,
  `resources/js/tests/lib/quoteDictation.test.js`.

## Assistant IA : outil achats

`get_purchasing` (`App\Services\AI\Tools\PurchaseQueryTool`, `ERPToolRegistry`, permission
`purchases-menu`), lecture seule, paramètre `view` :
`late_lines` (date de référence `SupplierAcknowledgement::REFERENCE_SQL` passée), `open_lines`
(reste à recevoir), `missing_ack` (`overdueList()`), `supplier_scores` (`SupplierReceiptRating::rolling()`
+ `SupplierOnTimeDelivery::summary()`, moins ponctuels d'abord, qualification seulement si l'option est
active), `rfq_comparison` (dernier indice de chaque offre, prix HT ; sans `reference` = dernières
consultations). Filtre `supplier` (nom ou code), `limit` ≤ 50.
- Lignes de commandes **passées et non annulées** seulement (statuts 1 et 5 exclus), contrairement à
  l'écran « En attente de réception » qui liste aussi les commandes en cours.
- **Aucune coordonnée de contact** renvoyée : une relance est rédigée par l'assistant dans la
  conversation, l'acheteur l'envoie. Pas de vue « stocks dormants » (module Stock inutilisé en prod).
- Requêtes en nombre constant. Exposé aussi par tout ce qui lit `ERPToolRegistry` (connecteur MCP).
- Tests : `tests/Feature/AI/PurchaseQueryToolTest.php`, `ERPToolPermissionsTest`.

## E-mails des documents : variables et signature

`App\Services\Mail\MailPersonalization`, appelé par `EmailController::create` (devis, commande,
BL, facture, avoir, achats, piste, opportunité) et `InvoiceReminderService::preview` (relances).
Piste et opportunité (`EmailController::WITHOUT_PDF`) : aucun PDF joint, `leads-menu` /
`opportunities-menu` exigés, objet = objet du mail reçu / libellé, destinataire de repli
`leads.sender_email` ; listées dans l'historique de la société. Tout est remplacé
**à l'ouverture** de l'écran d'envoi : l'éditeur montre ce qui partira, rien n'est recalculé à l'envoi.
- **Variables** : `{code}`, `{libelle}`, `{client}`, `{contact}`, `{utilisateur}`, `{entreprise}`,
  `{signature}` (échappées en HTML ; inconnue = laissée telle quelle). Objet sans `{code}` : numéro
  ajouté à la suite, comme avant. Aide : `include/email-variables-help` (modèles, profil).
- **Signature** : `users.email_signature` (nullable, HTML `SafeHtml`), Profil → onglet « E-mail »
  (`profile.email-signature.update`, Quill ; éditeur vidé = null). Posée à la place de
  `{signature}`, sinon en fin de message ; sans signature, message inchangé.
- `emails/document` n'affiche plus le titre « Quotes #id » (nom de classe et id interne).
- Pas de modèle par utilisateur ni de logo en CID (image collée = data URI, souvent bloquée).
- **Copie (Cc) et copie cachée (Cci)** : champs repliés sous le destinataire (lien « Cc / Cci » et
  « Me mettre en copie »), Tom Select avec saisie rapide (soi-même, collègues, contacts de la société
  du document, `App\Services\Mail\MailRecipients::suggestions()`) et toute adresse tapée ; sans JS,
  adresses séparées par `,` `;` ou espace. 20 au plus par champ, une invalide → rien n'est envoyé ;
  destinataire retiré des copies, Cc retiré du Cci. `email_logs.cc` / `bcc` (JSON, nuls avant), repris
  par le renvoi du journal, affichés dans « Email attachés ». Relances de factures : pas de copie.
  Tests : `tests/Feature/Mail/DocumentMailCopyTest.php`.
- **Relire un envoi** : carte « Email attachés » des fiches (`include/email-list`, liste + fenêtre du
  message nettoyé par `SafeHtml`). Le PDF du document est **gardé tel qu'il est parti**
  (`EmailLog::archivePdf`, colonnes `pdf_path` / `pdf_name`, stockage privé `email-logs/{aaaa}/{mm}`) à
  l'envoi, au renvoi et dans les relances (une copie par facture) ; ne lève jamais. Envois d'avant :
  « PDF non archivé », jamais régénéré. Route `email-logs.file` (`pdf` inline, `attachment` toujours
  en téléchargement `octet-stream`), **hors groupe « Votre société »** ; piste / opportunité exigent
  leur menu. `rgpd:purge` supprime les fichiers avec les lignes (> 1 an).
  Tests : `tests/Feature/DocumentEmailListTest.php`.
- Tests : `tests/Feature/Mail/MailPersonalizationTest.php`.

## Modèles d'impression (devis, commande, AR)

Menu PDF des fiches devis et AR (`<x-pdf-print-menu>`) : modèle + langue (`?layout=&lang=` sur
`pdf.quote`, `pdf.order`, `pdf.orders.confirm`). Sans paramètre = PDF d'avant ; e-mails,
signature et relances appellent `DocumentPdfService::render($doc)` sans modèle, donc inchangés.
- **« short »** = la vue de base (`print/pdf-sales`), thème `pdf_theme` et `print/custom/pdf-sales`
  compris.
- **Vues client** (non versionnées) : `print/custom/{client}/` si `PDF_CUSTOM_CLIENT` est renseigné
  (local : `dcmetal`), puis `print/custom/` (déploiements d'avant) — `PdfThemeResolver::customView()`.
  Les modèles client passent alors dans `print/custom/{client}/layouts`. Le service est couvert par `SalesPdfLegacyRenderingTest` (mêmes références).
  La fiche suiveuse suit la même règle (`print/custom/{client}/production-sheet`) ; `ProductionSheetBuilder`
  fournit pour ces vues `orderLabel`, `orderComment`, `orderDate`, `quoteCode`, `followedBy` et, par
  opération, `service_code / _label / _color` (ignorés par la fiche standard).
- **Un modèle = un dossier** qui reprend les noms de fichier de `print/` :
  `print/layouts/{modèle}/pdf-sales.blade.php` (versionné) ou `print/custom/layouts/{modèle}/…`
  (client, non versionné, prioritaire fichier par fichier). Proposé pour un document dès que
  le dossier contient sa vue de base. `layout.json` (le plus proche, custom d'abord) : `label`,
  `prices`, `with` (`details`, `plans`, `estimates`), `order`. `App\Services\Documents\PdfLayoutRegistry`
  est la liste blanche : une valeur hors liste → 404, jamais assemblée en chemin.
- **`prices: false`** (modèle « technical ») : ni calculateur, ni variable de montant, ni ligne
  Eloquent (`$Document->Lines` vide) — seulement `$layoutRows` sans prix (`SalesLayoutRows`).
  Seulement pour les vues de base de `PdfLayoutRegistry::PRICELESS` (ventes) ; ailleurs le
  modèle n'est pas proposé (warning dans le log).
- **« long »** : description longue = `external_comment` du détail de ligne ; vignette = plan
  principal (rôle `plan`) de la ligne puis de l'article, lu sur disque (`files.thumbnail_path`
  ou image) par `PlanThumbnail` — dompdf ne lit ni PDF ni URL ; estimations de projet cochées
  (case = 1), coûts imprimés « non compris dans le total ».
- **Achats** : `pdf.purchase`, `pdf.purchase.quotation` et `pdf.receipt` passent aussi par
  `DocumentPdfService` (`?lang=`, fournisseur étranger) : menu `<x-pdf-print-menu base="print/pdf-purchases">`
  sur les fiches commande d'achat et réception, liste de langues à côté du bouton PDF de la demande de prix (React).
  Commande d'achat : modèle par défaut libellé « Livraison chez nous », et modèle **« Livraison directe chez le
  client »** (`print/layouts/direct-delivery`, `with: ["customer_delivery"]`, achat-revente) : adresse et contact de
  la commande de vente servie (`App\Services\Purchases\PurchaseCustomerDelivery` : opérations des lignes, sous-ensembles
  remontés, commande rattachée à l'en-tête). Plusieurs adresses → rien n'est choisi, « adresse à préciser ». Vue
  standard : bloc en tête de `<main>` sous `@isset` (rendu par défaut identique) ; une vue `print/custom/{client}`
  l'affiche si elle teste `$customerDelivery` et que `layouts/direct-delivery/pdf-purchases` l'inclut.
- **Langue** : tout le rendu (titre compris) dans `withLocale`, `config('pdf.languages')`. Une vue
  `print/custom` aux textes écrits en dur reste dans sa langue.
- Tests : `tests/Feature/PdfLayoutTest.php`.

### Mentions du PDF de facture et d'avoir (#1243)
`print/pdf-invoice` / `pdf-credit-note` (vues standard ; `print/custom` non touchées) : date = celle
du document (plus `date('Y-m-d')`), échéance dans l'en-tête, et sous les totaux
`print/partials/invoice-mentions` (`App\Services\Documents\InvoicePrintMentions`) : SIREN / TVA des
deux parties, `accounting_vats.legal_mention` des codes de TVA des lignes, IBAN / BIC et
`config('invoicing.legal_notices')` (mêmes textes que le Factur-X ; ni sur une proforma ni sur un
avoir), facture corrigée et motif sur l'avoir. Rien d'imprimé de ce qui n'est pas renseigné.
Textes `resources/lang/*/invoice_print.php`. Tests : `tests/Feature/InvoicePdfTest.php`.

## Liste de colisage (BL)

Modèle `print/layouts/packing-list/pdf-delivery` (`with: ["packages"]`) du menu d'impression
de la fiche BL (`<x-pdf-print-menu base="print/pdf-delivery">`, modèle par défaut libellé
« Bon de livraison »). `pdf.delivery` passe désormais par `DocumentPdfService` ; sans paramètre,
BL identique (référence `delivery-standard.html` de `SalesPdfLegacyRenderingTest`).
- **Contenu des colis** : `packaging_lines` (colis, ligne de BL, quantité ; une ligne peut être
  répartie). Saisi dans les formulaires de l'onglet Packaging (`include/packaging-content-fields`),
  enregistré par `App\Services\Delivery\PackagingContent` : refus (erreur de validation, colis
  non créé) si une ligne est colisée au-delà de sa quantité livrée tous colis confondus, ou
  si la ligne est d'un autre BL.
- **PDF** (`App\Services\Documents\PackingList`) : par colis n°, dimensions, poids net / brut,
  lignes (quantité, repères d'équipement) ; bloc « hors colis » = quantité livrée non colisée ;
  totaux nombre de colis et poids (saisis sur les colis, jamais déduits des articles). Aucun prix.
- Tests : `tests/Feature/PackingListTest.php`.

## Signature électronique des devis (DocuSign)

Le client signe un devis depuis son **lien public** (`/guest/quote/{uuid}`) : bouton
« Signer le devis » sur un devis **Envoyé** (statu 2), non expiré, hors trame, dont le
contact a un e-mail valide (`QuoteSignatureService::blockingReason()`).
- **Configuration en base, pas dans le .env** : écran Intégrations → Signature électronique
  (`esignature_settings`, singleton). Clé privée RSA et clé HMAC chiffrées (`encrypted`),
  jamais réaffichées (champ vide = conserver). Bouton de test + lien de consentement JWT
  (à faire une fois ; l'URL de l'écran doit figurer dans les « Redirect URIs » DocuSign).
- **Contrat** `App\Services\Integrations\Signature\Contracts\SignatureGateway`, driver
  `DocuSignGateway` (JWT Grant signé par openssl, client HTTP Laravel, pas de SDK).
  Un second prestataire s'ajoute par un driver dans `QuoteSignatureService::gateway()`.
- **Enveloppe** = PDF du devis (`DocumentPdfService`, inchangé) + page « Bon pour accord »
  (`print/esignature-acceptance`) qui porte les marqueurs en texte blanc où DocuSign
  accroche signature / nom / date. Le PDF commercial n'est **pas** modifié.
- **Mode** : signature intégrée depuis la page publique (défaut, toute personne ayant le
  lien peut signer) ou e-mail DocuSign au contact (identité vérifiée par la boîte mail).
- **Rien n'est cru sans relecture API** : le retour navigateur (`?event=signing_complete`),
  la notification Connect (HMAC si clé saisie) et `wem:esign:sync` ne font qu'appeler
  `QuoteSignatureService::sync()`, verrouillé par enveloppe. La notification n'est
  demandée que si l'URL de l'instance est en HTTPS.
- **Signé** → PDF signé + certificat dans la GED du devis (rôle `document_signe`,
  hashtag `signature-{id}`), devis passé en Gagné (statu 3) s'il était ouvert/envoyé.
  **Pas de conversion automatique en commande.**
- Devis modifié après l'envoi (total TTC différent) ou mode changé → l'enveloppe en
  attente est annulée (`voided`) et une nouvelle part au clic suivant.
- Tests : `tests/Feature/ESignature/` (API DocuSign simulée, clé RSA jetable en fixture).

## Configurateurs externes (lignes de devis et de commande)

Contrat complet : `docs/conception/configurateurs-externes.md` (API v1 côté configurateur). L'ERP ne
configure rien : il ouvre une session chez un configurateur tiers et écrit le résultat qu'il relit.
Lot 1 fait ; « Reconfigurer », recopie à la conversion, impression PDF des options, webhook et
`routing` (gamme, Deltafluid) restent à faire.
- **Réglage en base** : Intégrations → Configurateurs (`external_configurators`, plusieurs) : URL,
  clé chiffrée (`encrypted`, `$hidden`, champ vide = conserver), `display` iframe | tab,
  `document_types`, `families`, `price_mode` (`gross` : remise du client appliquée ; `net` : aucune),
  actif, bouton « Tester » (`GET /api/v1/ping`). `CONFIGURATORS_ENABLED` (vrai) coupe tout.
  Aucun configurateur actif = ni bouton ni route utile (`ConfiguratorScreen::endpoints()` vide).
- **Parcours** (`LineConfiguratorController`, `App\Services\Configurators`) : bouton « Configurer »
  de la barre des lignes (devis statut 1, commande statut 1 hors interne) → `configurators.open`
  (`POST {api}/sessions` : document, client sans adresse, article, quantité, langue, URL de retour) →
  iframe ou onglet (ouvert au clic, sinon bloqué) → `postMessage` filtré par origine **et** fenêtre
  (`lib/configuratorMessage.js`), ou page de retour de l'ERP pour l'onglet (`configurators.return`) →
  `configurators.result` : **relecture serveur** de `GET {api}/results/{id}`, refusée si le résultat ne
  ferme pas la session ouverte ici (`configurator_sessions`, liée à l'utilisateur) → aperçu, **rien
  d'écrit** → `configurators.apply` (session verrouillée : un double clic ne recrée rien).
- **Écriture** (`ConfiguredLineWriter`) : lignes en fin de document, prix figé, remise selon `price_mode`,
  TVA par défaut, délai → `delivery_date`, détail (matière, épaisseur, cotes, commentaires), options /
  cotes / exigences / référence fournisseur en lignes `line_configuration_items` (polymorphe, servira à
  B5), marque `external_configurator_id` / `configuration_ref` / `configured_at` (hors `$fillable`,
  pastille `configured` du JSON des lignes). Fichiers téléchargés **depuis l'URL réglée seulement**,
  bornés (`config/configurators.php`), rangés dans la GED de la ligne (rôle donné, premier plan
  principal) ou du document ; un fichier en échec est signalé, jamais bloquant. Commande : plafond
  d'encours contrôlé comme une saisie (409 + passe-droit).
- Tests : `tests/Feature/Configurators/`, `resources/js/tests/lib/configuratorMessage.test.js`.

## Simulation de pliage NEST2BEND (iframe)

NEST2BEND (SaaS externe) s'affiche dans l'ERP en iframe. L'utilisateur ne s'y connecte jamais :
la liaison est une **clé API `n2b_…` par société**, et c'est NEST2BEND qui juge l'abonnement.
`App\Services\Integrations\Nest2Bend`.
- **Configuration en base** : écran Intégrations → NEST2BEND (`nest2bend_settings`, singleton) :
  URL + clé chiffrée (`encrypted`, `$hidden`), affichée masquée (`n2b_••••` + 4 derniers
  caractères), champ vide = conserver. L'écran affiche l'**origine de l'ERP à déclarer dans
  NEST2BEND** (sinon 422 et iframe refusée).
- **État** (`Nest2BendAccess`) = dernier `GET /api/v1/compte`, gardé en base, relu à
  l'enregistrement, au test, chaque jour (`wem:nest2bend:refresh`) et sur un 403 d'embed-sessions.
  **Aucun écran n'appelle NEST2BEND pour s'afficher** (test). Statuts : `none` / `unknown` (clé
  jamais vérifiée) / `invalid` (401) → écran commercial, pas de bouton ; `expired`
  (`peut_ecrire = false`) → boutons grisés + lien ; `active` → boutons actifs, avertissement +
  échéance si `etat` = essai / grâce. Une panne réseau / 5xx **garde** le dernier état (`last_error`).
- **Écran commercial** : `methods.tool.punch-designer` / `methods.tool.catalog` (configurateur et
  catalogue retirés en oct. 2026) montrent l'offre si `show_commercial`, sinon l'état de la liaison.
- **Bouton « Simuler le pliage »** : fiche détail de la ligne de devis (carte Documents,
  `include/nest2bend-simulate`), **seulement si la GED de la ligne, sinon de son article, contient
  un STEP** (`QuoteLineStepSource`, seule conversion « pièce ERP → NEST2BEND », à faire évoluer
  ici). Le bouton suit les dépôts de la GED sans recharger (événement `wem:files-changed` émis par
  `FileManager`).
- **Session** (`quotes.lines.nest2bend.session`) : le serveur envoie le STEP **brut en base64**
  (aucune conversion d'encodage, 20 Mo max), `politique = calcule`, `quantite` = qté de la ligne,
  `reference_externe` = `{code devis}/L{ordre}`. L'URL d'iframe (code 60 s, usage unique) part au
  navigateur et **n'est jamais stockée** ; une URL d'une autre origine que celle configurée est
  refusée. Erreurs : 403 (expiré ; ses `droits` mettent la carte à jour sans rappeler `/compte`,
  sinon `/compte` est relu), 422 (message de NEST2BEND tel quel, traduit selon `langue`), 429
  (quota de **120 requêtes / min par clé, tous utilisateurs confondus**), 503 (lecture STEP > 15 s
  ou panne) ; un 401 de NEST2BEND devient 409 (pas une déconnexion ERP). Un F5 dans l'iframe la
  casse (404 voulu) : bouton « Relancer » de la fenêtre = nouvelle session. L'iframe n'utilise
  aucun cookie. Rotation de clé : plusieurs clés actives possibles côté NEST2BEND.
- **Retour** : `postMessage` filtré par `lib/nest2bendMessage.js` (origine **et** fenêtre de
  l'iframe, seul `resultId` lu) → `quotes.lines.nest2bend.result` relit `GET /results/{id}`. **Le
  resultId n'est cru que s'il ferme une session ouverte ici** (`bending_simulations` : même
  `session_id`, ligne, utilisateur, `reference_externe`) ; rejoué = sans effet. Le temps retenu
  est **ajouté** à `quote_line_details.internal_comment` (`[NEST2BEND jj/mm/aaaa] Préparation … ·
  …/pièce (lot n) · compteurs`), jamais dans la gamme pour l'instant ; le champ de la page est mis
  à jour pour qu'un enregistrement du formulaire ne l'écrase pas. `retenu`, ses temps et
  `compteurs` peuvent être null (politique « masque », « erp » sans temps imposé) : « pas de
  temps retenu », jamais une erreur. `resultId` = UUID v7, lisible dès réception du message.
- Session abandonnée (iframe fermée) : rien à signaler à NEST2BEND (code 60 s, jeton 8 h, purge
  30 j) ; la ligne `bending_simulations` reste `pending`. L'origine de l'iframe = `APP_URL` de
  NEST2BEND, qui doit être **exactement** l'URL saisie dans l'ERP (sinon refus, message explicite).
- **Contrat** : référence = `BRIEF.md` §5 du dépôt NEST2BEND. Tant que NEST2BEND n'a pas de
  premier client, `/api/v1` peut encore changer **de façon incompatible** (changements annoncés
  avant déploiement) ; ensuite seulement des ajouts, l'incompatible passant par `/api/v2`. Le
  code ERP lit défensivement (champs absents ou null tolérés) : en cas d'annonce, relire
  `Data\*` et `Drivers\HttpNest2BendGateway`.
- `methods_services.is_bending` (case « Poste de pliage » des postes de charge) : prêt pour
  écrire le temps dans la gamme, **non utilisé** aujourd'hui.
- Tests : `tests/Feature/Nest2Bend/` (NEST2BEND simulé par `Http::fake`),
  `resources/js/tests/lib/nest2bendMessage.test.js`.

## Jumeau numérique d'atelier (package commercial factory-twin)

`/production/digital-twin` (menu Planification) : écran 3D du package **propriétaire**
`nestprod/factory-twin` (dépôt séparé, aussi utilisé par le MES), **jamais** dans le `composer.json`
de l'ERP (LGPL). `App\Providers\FactoryTwinServiceProvider` le charge depuis `FACTORY_TWIN_PATH`
(`services.factory_twin.path`, relatif à la racine sauf chemin absolu ; autoloader PSR-4 propre,
pas `addPsr4()` de Composer qui mémorise les classes introuvables), avant `RouteServiceProvider` :
macro `Route::factoryTwin` (page kiosque, `scene`, `snapshot`, `order`, `assets`), migration
`twin_scenes` chargée depuis le package. **Sans le dossier** : `Route::view` de la page de
présentation, ni table ni route en plus (`FactoryTwinPackageTest`).
- **Données** : `App\Services\Integrations\FactoryTwin\FactoryTwinSnapshot` (ne dépend pas du
  package, testé partout), transmis par `ErpTwinDataProvider` (cache `FACTORY_TWIN_CACHE_SECONDS`, 15).
  Opération = poste productif (type 1), **code en majuscules** ; machine = ressource non
  main-d'œuvre (tâche rangée par sa ressource `machine` de `task_resources`) ; OF = ligne de
  commande (`OF{id}`) ; tâches des lignes article de commandes statu 1-3. Charge du jour :
  capacité `ResourceCapacityService`, fait = temps pointé depuis minuit, reste = tâches en cours
  ou prévues jusqu'à ce soir. Flux : opération précédente de la ligne finie (ou bonnes déclarées)
  → suivante non démarrée ; ligne finie avec reste à livrer → expédition. Suivi de commande par
  `orders.code`. Pas encore : tôles / imbrications, stock, palettes, plan proposé (`initialScene` null,
  postes rangés en grille par le front ; la scène se range dans `twin_scenes`).
- **Type d'équipement** (`App\Enums\EquipmentKind`, 17 valeurs) : `methods_services.equipment_kind`
  et `methods_ressources.equipment_kind` (nullable, liste des écrans Postes de charge / Ressources,
  `include/equipment-kind-select`, absent de la requête = inchangé). Snapshot : `kind` de la
  ressource = le sien sinon celui du poste ; `kind` de l'opération = celui du poste (poste sans
  machine). Le package choisit le modèle 3D par `kind` (`KIND_BUILDERS`), sinon le devine par le nom ou
  un code court usuel (LAS, FRAI, POLI, ASS / ASSY, EMBA, ETUD…). **Liste identique des deux
  côtés** : une valeur ajoutée ici l'est aussi dans le package et dans
  `resources/lang/{fr,en}/equipment.php` (`FactoryTwinPackageTest` compare les deux listes quand le
  package est présent). Tests : `tests/Feature/Methods/EquipmentKindTest.php`.
- Requêtes en nombre constant (+ capacité par machine), test de comptage.
- Tests : `tests/Feature/FactoryTwin/`.

## Dérogations — accord du client (ISO 19443)

Écran Qualité → Dérogations (`quality_derogations`, 2021) + fiche `/quality/derogation/{id}`
(`quality-derogation-show`). Type 1 = interne, 2 = externe ; statut 1 en cours, 2 attente
client, 3 validé, 4 annulé.
- **Colonnes additives** : `companies_id`, `companies_contacts_id`, `order_lines_id` (repris de
  la NC à l'enregistrement s'ils sont vides), `customer_reply_date`, `customer_signatory`,
  `validated_by` / `validated_at`. `reply` et `decision` sont devenues facultatives.
- **Validation** (`App\Services\Quality\DerogationApproval`) : passer en « Validé » exige la
  permission `quality-derogation-validate` (rôle Admin, migration) et, pour une **externe**,
  client, réponse, date, signataire et une pièce de la GED au rôle `accord_client` ou
  `document_signe`. Une interne n'exige que la décision. Une dérogation validée n'est
  modifiable que par un porteur de la permission. Historique : activitylog sur le modèle.
- **GED** : alias `derogation`, rôles `FileRole::forDerogations()`.
- **BL bloqué** (`DerogationDeliveryGuard`) : une ligne de commande visée par une dérogation
  **externe ouverte** (statut 1 ou 2), directement ou via `quality_non_conformities.order_lines_id`,
  ne passe pas sur un BL (`orders.lines.json.store-delivery`, `deliverys-request.store` → 422).
  Non contrôlé : BL automatique de la facturation directe (comme le plafond d'encours).
- **DocuSign** (`DerogationSignatureService`, table `quality_derogation_signatures`) : réutilise
  la configuration et le driver des devis, mais toujours **par e-mail DocuSign** au contact
  (pas de page publique), et seulement `isComplete()` (l'option « signature des devis
  publics » ne s'applique pas). Document = `print/derogation-request`. Envoi → statut 2.
  Dérogation modifiée (empreinte `contentHash()`) → enveloppe en attente annulée. Signée →
  PDF signé + certificat dans la GED (rôle `document_signe`), réponse / date / signataire
  complétés s'ils étaient vides ; **jamais validée d'office**. Notification et
  `wem:esign:sync` relisent devis et dérogations.
- Tests : `tests/Feature/Quality/DerogationApprovalTest.php`, `tests/Feature/ESignature/DerogationSignatureTest.php`.

## Revue de contrat des commandes (ISO 19443)

Onglet « Revue de contrat » de la fiche commande (React `components/orders/ContractReview.jsx`),
qui remplace le bloc « Suivi des revues et changements » du formulaire Informations.
`App\Services\Workflow\ContractReview`, routes `orders.json.contract-review*`.
- **Colonnes** : `reviewed_by` / `reviewed_at` / `review_decision` (2024) + `review_gaps` (écarts
  avec l'offre) et `review_checklist` (JSON clé → bool, points de `config('orders.review_checklist')`,
  libellés `contract_review.checklist.*`), hors `$fillable` pour les deux dernières.
  `UpdateOrderRequest` ne porte plus aucun champ de revue ni de changement.
- **Préparation** (check-list, écarts) : tout utilisateur du module. **Visa** (`approved` |
  `rejected`) : permission `contract-review-approve` (Admin par migration), sinon 403 ;
  `reviewed_by` / `reviewed_at` posés par le serveur. Rejet, ou validation avec un point non
  coché → écarts obligatoires (422). Revue visée = **figée** (409) ; un ancien `pending` vaut
  « à faire ». Commande interne (type 2) : pas de revue (422), l'onglet n'affiche que la
  demande de changement.
- **Validation** → ARC préparé (`OrderConfirmationService::createFromOrder`, déplacé
  d'`OrdersController::update`).
- **Jamais bloquant** : bandeau sur l'onglet Informations et colonne « Revue » de l'index
  (`contract_review` = done | rejected | todo | null). Seul effet existant : une revue rejetée
  ou un changement non approuvé refusent le BPF (`ProductionRelease::releaseRefusal`).
- **Avenants** (`order_amendments`, `App\Services\Workflow\OrderAmendments`, routes
  `orders.json.amendments.*`) : numéro par commande, motif, demandeur, date, TTC avant (à la
  création) / après (au visa), décision. Créer un avenant (tout utilisateur du module, même revue
  figée) recopie la revue en place dans `previous_review` puis vide décision / auteur / date :
  la commande repasse « à faire » (check-list et écarts gardés comme base). **Le visa de la revue
  est le visa de l'avenant** (`ContractReview::decide` → `closeOnDecision`, nouvel ARC si validé).
  Un seul avenant ouvert (409) ; annulation (`contract-review-approve`) = revue d'avant rétablie.
  Commande interne : pas d'avenant (422). Un avenant ouvert refuse le BPF. Devis jamais touché.
- **Ancienne demande de changement** : colonnes `change_requested_by / change_reason /
  change_approved_at` d'`orders` **lues seulement** (carte en lecture, refus de BPF conservé) ;
  la route `orders.json.change-request` est supprimée.
- **Documents contractuels** : GED de la commande, rôle `contractuel` (`FileRole::CONTRACTUAL`),
  listés dans l'onglet. Historique (activitylog) dans l'onglet, plus dans Logs.
- **Devis** : pas de visa ; le même bloc est sorti du formulaire Informations vers un onglet
  « Revue » (Blade, `quotes.review.update`, mêmes champs et règles qu'avant, historique
  `workflow/partials/review-timeline` partagé avec la commande). Onglet Informations des
  deux fiches = icône « i ».
- Tests : `tests/Feature/ContractReviewTest.php`, `tests/Feature/OrderAmendmentTest.php`, `tests/Feature/QuoteReviewTabTest.php`,
  `resources/js/tests/lib/contractReview.test.js`.

## Reports de date des lignes de commande

`delivery_date` / `internal_delay` ne gardent que la dernière valeur saisie ; chaque
changement est historisé dans `order_line_delay_histories` (ancienne/nouvelle valeur, motif,
origine, auteur) par `OrderLinesObserver::updated`. `order_lines.promised_delivery_date` est
la date promise au client : posée à la création, **jamais modifiée** (l'observer annule toute
écriture, colonne hors `$fillable`).
- **Une écriture de masse contourne l'observer** : `OrderLines::where(...)->update(['delivery_date' => …])`
  ou `DB::table('order_lines')` ne laissent aucune trace. Mettre à jour ligne par ligne.
- Origine et motif : `App\Support\OrderLineDelayContext::run($origin, fn () => …, $motif)` ;
  par défaut `manual` (web), `api` (/api), `system` (console).
- Lignes de présentation non historisées.
- **OTD** : `OrderKPIService::getPromisedDateServiceRate()` (date promise) est servi **à côté**
  de la mesure historique (dernière date) par `kpi.otd` — bascule non décidée.
- Dossier d'affaire : blocage `order_postponed` (date promise dépassée, date actuelle non) et
  entrées `line_rescheduled` dans la chronologie.
- Tests : `tests/Feature/OrderLineDelayHistoryTest.php`.

## Annulation de ligne de commande et de ligne de BL

Une ligne de commande déjà livrée ou facturée ne se supprime plus (`destroyLineJson` → 422
`delete_used`, `can_cancel`) : sa suppression laissait des lignes de BL orphelines dont le PDF
ne s'imprimait plus (client dcmetal, nov. 2026). Textes `resources/lang/*/order_line_cancel.php`.
- **Ligne de commande** (`App\Services\Workflow\OrderLineCancellation`, `orders.lines.json.cancel`,
  menu de la ligne) : annule le **reste non livré**, motif ≥ 3 caractères obligatoire. `qty` tombe à
  `delivered_qty`, l'écart dans `cancelled_qty` (avec `cancelled_at / _by`, `cancel_reason`, hors
  `$fillable`) : le total de la commande baisse. Reste à livrer 0, reste à facturer = livré non
  facturé. Tâches non terminées fermées (« Finished »). Commande passée livrée si toutes ses lignes
  le sont et qu'une pièce est partie. Refus : ligne de présentation, déjà annulée, tout livré
  (retour / avoir), facturé au-delà du livré. Badge « Annulée ». Activitylog `order_line_cancelled`.
  Aucune permission dédiée ; pas de « désannulation ».
- **Ligne de BL** (`App\Services\Delivery\DeliveryLineCancellation`, `deliverys.line.cancel`,
  bouton ✕ de l'onglet Lignes du BL) : ligne supprimée, quantité rendue au reste à livrer (ou ajoutée
  à `cancelled_qty` si la ligne de commande est annulée), sortie de stock du BL (`typ_move` 9 de la
  ligne de commande) compensée par une entrée `typ_move` 5 **au CUMP du moment** (CUMP inchangé).
  Statut de commande 3/4 recalculé. Refus : facturée, retour client, colis, NC liée. Ligne orpheline
  annulable. Tâches non rouvertes, numéros de série non touchés. Activitylog `delivery_line_cancelled`
  sur le BL.
- `print/pdf-delivery` lit la ligne de commande en `?->` (BL orphelin imprimable, rendu inchangé).
- Tests : `tests/Feature/OrderLineCancellationTest.php`, `resources/js/tests/lib/cancelReason.test.js`.

## Prix figé des lignes de commande (prix calculé)

`order_lines.use_calculated_price` fait relire le prix sur la gamme à chaque lecture
(`OrderLines::getSellingPriceAttribute()`). `App\Services\Workflow\OrderLineCalculatedPrice` :
- **Activation** libre tant que la commande est **en préparation** = statut 1 **et** revue de
  contrat non validée (`review_decision ≠ approved`). Au-delà : permission
  `order-price-recalculate` (Admin par migration, sinon 403) **et** motif ≥ 3 caractères (422
  `reason_required`), tracé par activitylog (`calculated_price_enabled`).
- **Toujours refusée** (422, même avec la permission) sur une ligne livrée ou facturée, même en
  partie, et sur une ligne de présentation.
- **Désactivation** toujours permise : le prix calculé du moment est d'abord écrit dans
  `selling_price` (`calculated_price_disabled`, ancien et nouveau prix).
- Écran des lignes (modal des tâches) : `calculated_price` du JSON de ligne
  (`can_enable`, `needs_reason`, `blocked_reason`), `lib/calculatedPrice.js`.
- Lignes déjà en prix calculé : **non modifiées**, listées par `wem:orders:calculated-price-lines`.
- Tests : `tests/Feature/OrderLineCalculatedPriceTest.php`, `resources/js/tests/lib/calculatedPrice.test.js`.

## Quantité des tâches de sous-ensemble

`Task::GetOrderQtyLine()` d'une tâche rangée sous un sous-ensemble = quantité de la ligne racine
(commande ou devis) × produit des `qty` des sous-ensembles traversés
(`App\Services\Planning\SubAssemblyQuantities`, sans état) ; sous-ensemble d'un article : `qty` de la
tâche, comme avant. Le sous-ensemble est lu **avant** `order_lines_id`. Avant le 2026-12-27, la tâche
retombait sur sa propre `qty` (1 à la saisie) : planning de charge, durées planifiées, quantité à
produire, TRS et quantité à acheter (`purchaseQty()`, qui valait `qty²`) ignoraient la quantité
commandée. Dans une boucle : `Task::preloadLineQuantities($tasks)` (une requête par niveau + lignes),
posé dans le planning, le calcul des dates et des ressources, le Gantt, les listes de tâches, le poste,
l'écran de gamme et l'indicateur d'heures par ressource (`TaskKPIService`, qui doit sélectionner `sub_assembly_id`).
Un sous-ensemble sans ligne (gamme d'article) est mémorisé par le préchargement : pas de nouvelle recherche.
Le bilan d'affaire, la marge et les graphiques du devis et les réservations calculent seuls (pas
de double compte). `planned_qty` d'une tâche de sous-ensemble reste lue telle quelle (le bilan la
rapporte à la quantité du sous-ensemble). Données existantes : relancer « Calculer les dates ».
Tests : `tests/Feature/Planning/SubAssemblyTaskQuantityTest.php`.

## Repères d'équipement (nucléaire)

`quote_lines`, `order_lines`, `order_confirmation_lines` portent `equipment_tag` (texte
nullable) : une **liste JSON** de repères (une ligne de quantité > 1 en porte plusieurs), lue
et écrite par le cast `App\Casts\EquipmentTags` (toujours un tableau, null en base si vide,
JSON sans échappement de `/` pour que le LIKE trouve `1RCP/001`). Trait `HasEquipmentTags`.
- Recopiés par `QuoteLineToOrderLineConverter` (conversion et proforma) et figés sur l'ARC ;
  **jamais** sur une ligne dupliquée ni sur une ligne de présentation.
- Recherche : `->withEquipmentTag($texte)` (partielle, `ESCAPE '!'` pour SQLite et MySQL) ;
  la recherche de l'index des commandes porte aussi sur les repères (`matched_equipment_tags`).
- Impression seulement si renseigné (`pdf-sales` = devis/commande/AR, BL, fiche suiveuse) ;
  blocs `@if` placés juste avant `</td>` : un `@endif` en fin de ligne mangerait le saut de
  ligne et changerait le rendu des documents sans repère.
- Plus de repères que la quantité : simple avertissement dans le tiroir, jamais bloquant.
- Tests : `tests/Feature/EquipmentTagTest.php`, `resources/js/tests/components/equipmentTags.test.jsx`.

## Bon pour fabrication (BPF)

`order_lines.released_for_production_at` / `_by` (hors `$fillable`), écrits seulement par
`App\Services\Production\ProductionRelease`. Option `production.require_release`
(`PRODUCTION_REQUIRE_RELEASE`, **false** par défaut) : inactive = aucun blocage **et aucun
## Achat-revente (tâche de fourniture automatique)

L'achat suit toujours une tâche (Demande d'achat, lignes d'achat, réceptions par `tasks_id`).
`App\Services\Workflow\ResaleSupplyTask::provision()` crée la tâche qu'on aurait saisie à la main
quand une ligne de commande porte un article **acheté** (`purchased = 1`) **sans gamme** (ni tâche
ni sous-ensemble sur l'article ni sur la ligne) : poste de l'article s'il est de type 2-6, sinon
premier poste « Fourniture » (6) ; composant = l'article, qté 1 par pièce, coût = `purchased_price`,
prix = coût × (1 + marge du poste), premier statut. Aucun poste possible = rien créé.
- Appelé par l'ajout manuel d'une ligne (`orders.lines.json.store`) et la conversion de devis
  quand la ligne de devis n'a pas de gamme. Pas encore : import CSV, API,
  « lier aux articles ». Prix de vente de la ligne jamais touché.
- **Configurateurs** (`ConfiguredLineWriter`) : ligne de commande avec article → `provision()` ;
  ligne **sans article** (devis ou commande) dont le résultat porte `supplier` ou `purchase_price`
  → `provisionConfigured()` : tâche **sans composant**, poste Fourniture, coût = `purchase_price`
  (sinon 0), libellé de la ligne ; recopiée à la conversion du devis avec la gamme. La ligne
  d'achat créée depuis la tâche reprend la référence / désignation du fabricant
  (`ResaleSupplyTask::supplierReference()`, `PurchaseOrderService::createPurchaseOrderLine`) ;
  la demande de prix non (pas de colonne). Sans article : ni stock ni statistiques article.
- Tests : `tests/Feature/Workflow/ResaleSupplyTaskTest.php`.

affichage** BPF (colonne, bandeau, badges).
- **Bloqué** : démarrage d'une tâche dont le **service** est productif (type 1) et dont la
  ligne (directe ou via sous-ensembles) n'a pas de BPF. Matière (2-6, 8), sous-traitance (7),
  achats, réservations : jamais. Points de démarrage : `Api/TaskStatuController::start`
  (422), Kanban `TaskController::sync` (colonnes « Started » et « In progress », 422, rien
  appliqué), GTD `gtdMove`, événement N2P
  `task.started/resumed` (livraison en échec, rejouable), commande passée « En cours »
  (tâches productives non libérées laissées à leur statut). Un nouveau point de démarrage
  doit appeler `blockingReason()` / `assertCanStart()`.
- **Donner / annuler** : `order-lines.json.release` (POST/DELETE), permission
  `production-release` (Admin par migration). Annulation refusée dès qu'une tâche de la
  ligne a une activité START.
- **Revue et changement** : BPF refusé si la revue de commande est `rejected` ou si une
  demande de changement attend (`change_requested_by` sans `change_approved_at`). Un
  changement d'`ind` révoque le BPF (`OrderLinesObserver::updating`) ; une ligne neuve ou
  dupliquée n'en a jamais. BPF et indice tracés par activitylog.
- Affichage : colonne de l'index des lignes de commande, badge par ligne et action groupée
  sur les lignes cochées de la fiche commande (`orders.lines.json.release`, refus rendus
  ligne par ligne), bandeau de l'écran tâche, cadenas de la liste des tâches
  (`/production/Task`), badge « sans BPF » du planning de charge (`unreleasedTaskIds`,
  1 requête) et du Gantt.
- Tests : `tests/Feature/Production/ProductionReleaseTest.php`,
  `resources/js/tests/lib/productionRelease.test.js`.

## Visa de libération des phases (tâches de l'OF)

`methods_services.requires_release` (case « Visa de libération requis » de l'écran Postes de
charge, **faux par défaut**) ; `tasks.released_at` / `released_by` / `release_comment` (hors
`$fillable`, remis à null par `Task::replicating`). Aucun poste coché = une requête, rien
d'affiché : fonctionnement d'avant.
- **Écriture unique** : `App\Services\Production\TaskRelease::release($task, $user, $source)`
  (`manual` exige `task-release`, Admin par migration ; `siteflow` / `api` sans utilisateur
  possible). Refus : poste sans visa, tâche non terminée (statut « Finished »), déjà libérée.
  Source et commentaire tracés par activitylog (`task_released`, `task_release_revoked`).
  Routes `production.task.statu.api.release` (POST / DELETE, `permission:task-release`).
- **Tâche suivante** : avertissement seulement — **jamais de blocage serveur** (test). Précédente
  = liens fin-début du `DependencyGraph` de la gamme (liens saisis, sinon opération précédente) ;
  SS / FF ignorés. Écran tâche : bandeau + confirmation au Play ; carte « Visa de libération ».
- Kanban : `phase_release` posé sur les cartes concernées (`TaskController::withPhaseRelease`,
  nombre de requêtes constant), badges `lib/taskRelease.js`. Synthèse d'affaire : blocage
  `task_awaiting_release` par commande et `awaiting_release` des commandes, par jointure dans
  `loadTasks` (sans requête en plus).
- Tests : `tests/Feature/Production/TaskReleaseTest.php`, `AffairSummaryServiceTest`,
  `resources/js/tests/lib/taskRelease.test.js`.

## Soudage : modes opératoires et qualifications des soudeurs

Menu Qualité → « Modes opératoires de soudage » (`/quality/welding/procedures`) et « Soudeurs »
(`/quality/welding/welders`), Blade, `Quality\WeldingController`. Lecture sous `quality-menu` (groupe `quality`), écriture sous
`welding-manage` (Admin par migration, middleware des routes). Rien ne se supprime : `active` à faux.
- **Mode opératoire** `welding_procedures` (DMOS : code unique figé après création, indice, norme,
  n° du QMOS en texte, domaine : procédé ISO 4063, joint, groupe de matériau, métal d'apport,
  épaisseurs, diamètre, positions). **Qualification** `welder_qualifications` (soudeur `user_id`,
  norme, désignation libre, même domaine + forme de produit, n° de certificat, organisme, date,
  fin de validité nullable) ; **confirmations** semestrielles `welder_qualification_confirmations`
  (date, auteur, commentaire), écrites par `WelderQualifications::confirm()` (ni future, ni avant la
  qualification, ni sur une qualification retirée). Poinçon `users.welder_stamp` (unique, hors
  `$fillable`, gardé à l'anonymisation : il identifie des soudures). Activitylog sur les deux modèles.
- **État** (`App\Services\Welding\WelderQualifications::state()`, jamais stocké) : retirée > échue >
  confirmation en retard (dernière confirmation, sinon date de qualification, + `welding.confirmation_months`,
  6) > échéance proche / confirmation à faire (`welding.warning_days`, 30) > valide. Utilisable =
  valide, échéance proche, confirmation à faire.
- **Couverture** (`gaps()`, simplifiée) : procédé identique, joint (BW couvre FW), groupe de matériau
  identique, plages d'épaisseur et de diamètre, chaque position du DMOS sur la qualification ; champ
  vide d'un côté = non comparé. Métal d'apport et tables d'équivalence de la norme **non déroulés**.
- **Gamme** : `tasks.welding_procedure_id` (champ du formulaire d'opération de `TaskManagePage`, affiché
  dès qu'un DMOS actif existe ; absent de la requête = inchangé ; pas sur les gammes de modèle
  `methods_standard_tasks`). Recopié avec la gamme (`replicate`), journalisé par `Task`.
- **Pointage** : `task_activities.welding_procedure_id` figé par `TaskService::recordTaskActivity()`
  (tous les chemins : écran tâche, scan, N2P) ; le soudeur = `user_id` de l'activité.
- **Écran tâche** : bloc `welding` (null sans DMOS), carte « Soudage » et confirmation au Play quand
  aucune qualification utilisable du soudeur connecté ne couvre le DMOS. **Jamais de blocage** (test).
- **Fiche suiveuse** : sous-ligne `op-welding` (DMOS + case soudeur) seulement si renseigné ; sans DMOS,
  HTML identique (`ProductionSheetLegacyRenderingTest`). `print/custom` ne l'affiche pas.
- **GED** : alias `welding-procedure` et `welder-qualification` (lecture tous, écriture
  `welding-manage`, non confidentiels : un certificat de soudeur se remet au client), rôles
  `FileRole::forWelding()`. Rétention : `welder_qualifications.user_id` et `confirmed_by` protégés
  (`RecordRetention`).
- Non fait : alerte de confirmation / d'échéance, carnet de soudage (soudeur × soudure × OF) et
  repérage des soudures sur plan, qualification de mode opératoire (QMOS) gérée comme document propre.
- Tests : `tests/Feature/Welding/WeldingTest.php`.

## Essais et contrôles non destructifs (DESP, CND)

Menu Qualité → « Essais et CND » (`/quality/tests`, Blade, `Quality\QualityTestsController`).
Lecture sous `quality-menu` ; saisie `quality-tests-edit`, visa `quality-tests-approve` (Admin par migration,
middleware des routes). Seule porte d'écriture : `App\Services\Quality\QualityTests`.
- **`quality_tests`** : un essai = une zone d'une **ligne de commande** (obligatoire, ligne article),
  type de la liste blanche `config('quality_tests.types')` (épreuve hydraulique / pneumatique,
  étanchéité, VT, PT, MT, RT, UT ; `pressure` = champs de pression, sinon technique de CND ; norme
  proposée à la création), opération de la ligne (autre ligne → refus), repère de pièce et de
  soudure, soudeur (`welder_user_id`, poinçon affiché), norme, critère, étendue, pressions / unité /
  maintien / fluide / température, opérateur salarié **ou** intervenant extérieur + certification,
  appareil `quality_control_devices` (échéance d'étalonnage **figée** dans `device_calibration_due_at`),
  témoin / organisme notifié, date, résultat `pending | accepted | rejected`, constat. Code `ESS-00042`.
  Activitylog ; jamais supprimé.
- **Visa** : exige résultat rendu, date, opérateur (422 sinon) ; fige l'essai (toute écriture → 409),
  génère le PV `print/quality-test` (dompdf) rangé dans la GED de la **ligne de commande** et de l'essai
  (rôle `controle`, `report_file_id`). Un PV ne se régénère pas.
- **NC** : essai non conforme → `declareNonConformity()` (code `NC-ESS-{id}`, ligne, opération, constat),
  une seule par essai, même après le visa.
- **Avertissements, jamais bloquants** : appareil échu à la date de l'essai, intervenant extérieur sans
  certification, non conforme sans NC. Ni BL, ni facture, ni dossier de fin de fabrication ne lisent les
  essais (à faire : dossier de fin de fabrication avec liste des pièces attendues et PDF assemblé).
- GED alias `quality-test` (écriture `quality-tests-edit`). Rétention : `approved_by` (visa),
  `created_by`, `operator_user_id`, `welder_user_id`. Création possible avec `?order_line=` prérempli.
- Non fait : bouton depuis la fiche commande / l'écran tâche, contrôle de la certification de
  l'opérateur par la matrice de polyvalence, protection du PV contre le détachement dans la GED.
- Tests : `tests/Feature/Quality/QualityTestsTest.php`.

## Temps masqués à l'atelier (écran tâche)

`factory.hide_production_times` (case de Votre société, carte des réglages atelier, **faux par
défaut**) : sur l'écran tâche (`TaskStatuApp`, `/production/Task/Statu` et `/workshop/Task/Statu`),
ni temps prévus (réglage, unitaire, total), ni temps pointé / chrono, ni TRS, ni avancement en
temps ; accueil sans heures ni TRS. Pour ne pas presser l'opérateur : **le pointage est inchangé**
(Play / Pause / Fin, pièces bonnes / rebutées, avancement en quantité), les temps restent enregistrés.
- `App\Services\Production\ProductionTimesVisibility::hiddenFor($user)` : champs mis à **null côté
  serveur** (`TaskStatuController::show`, `statu()` des deux contrôleurs), `times_hidden` /
  `kpi.timesHidden` pour l'écran. Droit `production-times-view` (Admin par migration) = tout voir.
- Coût, prix et marge ne sont **plus jamais** envoyés par l'écran tâche, option ou non.
- Hors périmètre : fiche suiveuse, lignes atelier (`TaskLines`), Kanban, écran de scan.
- Tests : `tests/Feature/Production/ProductionTimesVisibilityTest.php`.

## Temps ajouté après coup (« Ajouter du temps », écran tâche)

Bouton sous Play / Pause / Fin (opérations productives, bureau et atelier) : +15 min, +30 min,
+1 h, +2 h ou durée libre (≤ 720 min), pour l'utilisateur connecté. Route
`production.task.statu.api.add_time`, `App\Services\Production\ManualTimeEntry`.
- **Vraie paire START → END datée dans le passé**, `task_activities.source = manual_add`
  (colonne additive, null = pointage en direct) : temps passé, TRS, export paie, rapports, coût
  réel la comptent sans changement. Statut de la tâche non touché.
- **Placement** : fin = maintenant, sinon une seconde avant la session de l'opérateur qu'il
  chevaucherait (toutes ses tâches pointées depuis 8 jours, `Task::sessionsFrom()`), jamais plus
  de 24 h en arrière ; session restée ouverte → refus qui la nomme. Refus aussi si la paire
  n'ajouterait pas exactement la durée à la tâche (FIN de tâche ou FIN orpheline dans le créneau).
- BPF : même refus que Play. Pas de saisie pour autrui ni de correction (à faire : grille de
  retour de fiche suiveuse, saisie bureau).
- Tests : `tests/Feature/Production/ManualTimeEntryTest.php`.

## Pointage par scan (ERP / MES Nest2Prod)

Contrat commun dans `docs/pointage-scan.md` (codes `N2P:{of}*{ligne}*{op}*{seq}` et `N2P-B:{badge}`,
événements `task.*`, règles de réception). Un client pointe avec l'ERP **ou** le MES.
- **Réception MES → ERP** : `HandleTaskEvent` (recherche par (`seq`, `operation_code`), OF et ligne
  concordants, `task.canceled`, statut sans recul, opérateur de repli `INTEGRATIONS_FALLBACK_USER_EMAIL`).
  Payload des OF : `tasks[].seq`, `production_released` si l'option BPF est active.
- **Fiche suiveuse** : option `factory.production_sheet_scan_codes` (fiche inchangée sans elle).
  Opération de sous-ensemble (sans ligne de commande) : n° de tâche seul, lu par l'ERP, pas par le MES.
  Caméra de l'écran de scan : seule la zone de visée est analysée, code le plus proche du centre,
  Code128 confirmé par deux lectures identiques (`lib/scanStation.js`).
- **Écran de scan** `/workshop/Scan` : mode `factory.scan_mode` (`open` | `toggle` | `toggle_qty`),
  `App\Services\Production\ScanStation` + `TaskExecution` (mêmes activités que l'écran tâche).
- **Badges** `users.badge_code` (RH, masqué, effacé par l'anonymisation) ; compte de poste
  `workshop-kiosk` enfermé sur l'écran de scan (`RestrictWorkshopKiosk`), badge obligatoire.
- **Permissions restrictives** (`App\Support\RestrictivePermissions` : `workshop-kiosk`, `workshop-only`) :
  jamais accordées en bloc (seeder Admin, rôle proposé par l'assistant), retirées d'Admin par
  `2026_12_16_000010` (#1251 : l'admin d'une installation neuve bouclait sur `/workshop/Scan`). Les deux
  middlewares laissent passer `setup.*` (sinon boucle tant que l'installation n'est pas finie). Une nouvelle
  permission qui restreint doit y être ajoutée. Tests : `tests/Feature/RestrictivePermissionsTest.php`.
- **Opérateur atelier seulement** : permission `workshop-only` (donnée à personne, rôle « Opérateur ») →
  `/workshop` à la connexion quel que soit le mode choisi, pages du bureau (navigation GET `text/html`)
  renvoyées vers l'atelier (`RestrictWorkshopOnly`, écran tâche du bureau → son équivalent atelier).
  Affichage seulement : AJAX et formulaires passent, chaque route garde ses droits. Sans la permission,
  choix bureau / atelier inchangé. Tests : `tests/Feature/Production/WorkshopOnlyTest.php`.
- **Écrans atelier en plus** (tuiles de `/workshop`, routes `workshop.*` donc ouvertes à `workshop-only`) :
  - **Réception** `/workshop/Receipt` (`WorkshopReceiptController`) : fournisseur → lignes cochées → n° et
    photo du BL, même création que « En attente de réception » (`PurchaseReceiptService`, toute la quantité
    restante, code généré, auteur = l'opérateur, BL rôle `bl_fournisseur`), sans permission dédiée (comme
    au bureau). Puis **mise en stock** `/workshop/Receipt/{id}/Stock` : ligne de stock existante de l'article
    ou nouvel emplacement, coulée / lot fournisseur, ligne verrouillée (pas de double entrée). Écriture
    partagée avec le tiroir de la fiche réception : `App\Services\Stock\ReceiptStockEntry`. Contrôle à
    réception : au bureau.
  - **Documents** `/workshop/Documents` (lecture) : fiche suiveuse des commandes statu 1-3 (même rendu que
    `print.manufacturing.instruction`) et PDF des bons d'envoi en préparation / envoyés ; un code `N2P:…`
    douché retrouve la commande (`ScanCode`).
  - **Poste** `/workshop/Station/{ressource}` (`WorkstationQueue`) : opérations non terminées des commandes
    statu 1-3 affectées à la ressource (ou sans ressource sur son poste de charge), en cours d'abord puis
    `start_date` / `end_date` ; quantités seulement, jamais de temps. Poste retenu par la tablette
    (localStorage `ws_station_url`), page relue chaque minute.
  - **NC au poste** `/workshop/Task/{id}/NonConformity` (`WorkshopNonConformityController`) : quantité, défaut,
    description, photos (GED, rôle `photo`) → NC interne (code `non-conformities`, tâche, ligne de commande),
    notification qualité. L'écran tâche atelier y mène (`data-nc-create-url`) ; le bureau garde l'ancien bouton.
  - Écran tâche : bouton « Fiche suiveuse » (`data-production-sheet-url`, les deux écrans), « Plein écran »
    du plan (Fullscreen API), lien vers la fiche commande masqué à l'atelier (`data-workshop`). Tuile Andon.
  Tests : `tests/Feature/Production/WorkshopReceiptDocumentsTest.php`, `WorkshopFloorTest.php`.
- Tests : `tests/Feature/IntegrationInboundTest.php`, `tests/Feature/Production/{ScanStation,ProductionSheetScanCode}Test.php`.

## Dossier de fin de fabrication (BL et facture bloqués)

`order_lines.dossier_required` (faux par défaut), `dossier_validated_at` / `_by`, `dossier_source`
(`manual` | `siteflow`), hors `$fillable`, écrits seulement par
`App\Services\Production\ManufacturingDossierGate`. Aucune option : une ligne sans exigence
n'est jamais concernée, donc rien ne change tant qu'on n'exige rien.
- **Exigence** : reprise à la création de la ligne de `affair_categories.requires_manufacturing_dossier`
  (`OrderLinesObserver::creating`, écran Catégories d'affaire), puis réglable ligne par ligne.
  Changer la catégorie ne touche pas les lignes existantes. Ligne de présentation : jamais.
  Une copie garde l'exigence, **jamais** la validation.
- **Bloqué (422 `dossier_lines`)** : `deliverys-request.store`, `orders.lines.json.store-delivery`,
  `orders.lines.json.store-invoice` (facturation directe, contrôlée avant de créer facture et
  BL automatique), `invoices-request.store`, `invoices-request.generate-all` (rien n'est
  généré), `invoices.store.from.delivery` (retour avec `error`), `proformas.convert`. Création
  de proforma non contrôlée (payée avant fabrication). Un nouveau chemin BL / facture doit
  appeler `blockingLines()` / `jsonRefusal()`.
- **Validation** : `orders.lines.json.dossier` (`action` = validate | revoke | require | waive),
  permission `dossier-validate` (Admin par migration), menu « Dossier » des lignes cochées de
  la fiche commande. Annulation refusée dès que la ligne est livrée ou facturée, même en
  partie. Siteflow (flux 5) appellera `validate($line, null, SOURCE_SITEFLOW)`. Tracé par activitylog.
- Synthèse d'affaire : blocage `dossier_unvalidated` (une ligne par commande, reste à livrer
  ou à facturer), sans requête en plus.
- Tests : `tests/Feature/Production/ManufacturingDossierGateTest.php`,
  `resources/js/tests/lib/manufacturingDossier.test.js`.

## Journal des consultations (traçabilité des accès, nucléaire)

Les modifications sont tracées par activitylog ; les **lectures** des fiches sensibles le
sont dans `activity_log` avec `log_name = access` (causer, sujet, `properties.route` / `ip`).
- Option `audit.log_reads` (`AUDIT_LOG_READS`, **false** par défaut) : inactive = aucune écriture.
- Middleware `audit.access:{type},{paramètre}` (`LogReadAccess`) posé sur `opportunities.show`,
  `quotes.show`, `orders.show`, `orders.lines.detail.edit`, `files.raw`, `files.download`.
  Écriture dans `terminate()` seulement (GET 2xx, utilisateur connecté), sujet jamais chargé.
  Types autorisés : `AccessLogger::SUBJECTS` (`batch` posé sur la fiche lot `products.batches.show`).
- Dédoublonnage : `Cache::add` par (utilisateur, sujet), fenêtre `audit.dedup_minutes` (10).
- Écran `admin/access-log` + export CSV, permission `audit-access-log` (rôle Admin, migration).
  L'historique partagé (`LogsViewerController`, ouvert à tous) **exclut** `access`.
- Purge : `wem:activitylog:clean` (mensuel), durée propre au journal `access` :
  `ACTIVITYLOG_ACCESS_RETENTION_DAYS` (365). Voir « Conservation des enregistrements » ci-dessous.

## Conservation des enregistrements (ISO 19443)

Un client nucléaire doit pouvoir relire les preuves pendant la vie de l'installation : ni la
purge du journal ni la purge RGPD ne détruisent un visa ou son auteur. Aucune migration.
- **Journal d'activité par `log_name`** : `config('activitylog.retention')` — `log_names.access`
  (`ACTIVITYLOG_ACCESS_RETENTION_DAYS`, 365) et `default` pour tous les autres, `log_name` nul
  compris (`ACTIVITYLOG_RETENTION_DAYS`, **vide = jamais purgé** : journal des modifications,
  visas, entrées RGPD). Appliqué par `wem:activitylog:clean [--dry-run]` (mensuel). Le
  `activitylog:clean` du paquet n'est plus planifié ; sa durée (`delete_records_older_than_days`)
  est portée à 36500 pour qu'un lancement à la main ne détruise rien.
- **`rgpd:purge`** (`App\Services\Rgpd\RecordRetention`) : un soft-deleted de plus de 90 jours
  n'est supprimé définitivement que si rien ne le cite.
  - Utilisateur : colonne de visa (`USER_VISA_COLUMNS`, **liste unique : un nouveau visa doit y
    être ajouté**), auteur d'un enregistrement (`USER_RECORD_COLUMNS` : devis, commandes,
    factures, NC… dont beaucoup sont en `onDelete('cascade')` : la suppression effaçait le
    document) ou causer d'une activité, tous journaux. Sinon : anonymisé par
    `RgpdAnonymizationService::anonymizeUser()` (pseudonyme stable « Utilisateur #12 », e-mail
    `deleted-{id}@supprime.invalid`) et laissé soft-deleted ; anonymisé une seule fois.
  - Société / contact / adresse : cités par un document, une NC, une dérogation
    (`COMPANY_COLUMNS`, `CONTACT_COLUMNS`, `ADDRESS_COLUMNS`). Une société est aussi gardée
    quand un de ses contacts ou adresses l'est (la cascade passerait par eux). Contact gardé =
    anonymisé ; société et adresse gardées telles quelles.
  - L'anonymisation n'écrit plus d'entrée « modifié » (elle recopierait l'ancien nom dans un
    journal conservé sans limite) ; seule l'entrée `rgpd = anonymisation` reste. Les
    anciennes entrées qui citent le nom ne sont pas réécrites.
  - Tables ou colonnes absentes de la base ignorées ; `test_every_listed_column_exists` vérifie
    la liste.
- Non protégés (données personnelles, suppression voulue) : pointages, notes de frais, soldes de
  congés, formations `osh_formations`, humeurs.
- Doc d'exploitation : `docs/conservation-enregistrements.md`. Tests : `tests/Feature/Rgpd/RecordRetentionTest.php`.
- Tests : `tests/Feature/Audit/AccessLogTest.php`.

## Journal des modifications qualité (ISO 19443)

`LogsActivity` (`logOnly` explicite + `logOnlyDirty` + `dontSubmitEmptyLogs` : champs modifiés
seulement, jamais les horodatages) sur NC, actions, causes, corrections, défaillances, appareils
de contrôle, AMDEC, cartographies de processus (`ProcessDiagram` : nom / description seulement,
pas le graphe JSON) et dérogations.
- Visas : `Task` journalise `released_*` (en plus de l'entrée `task_released`) ;
  `PurchaseReceiptLines` journalise certificat reçu, `document_check_*` et NC liée, **en
  modification seulement** (`$recordEvents = ['updated']`).
- Lecture : `App\Support\ActivityHistory` (libellés `activity_history.fields`, valeurs codées et
  clés étrangères résolues, une requête par référence). Fiche NC : `quality.nonConformitie.api.history`
  + `components/ActivityHistory.jsx` ; fiche action : `include/activity-history` (`forSubjects`,
  requêtes en nombre constant pour la page).
- Une écriture de masse (`Model::where()->update()`) n'est pas journalisée : passer par le modèle.
- Tests : `tests/Feature/Quality/QualityActivityLogTest.php`, `resources/js/tests/components/activityHistory.test.jsx`.

## Impact des NC : coût, délai, ordre de retouche

Service unique `App\Services\Quality\NonConformityImpact`, appelé par la fiche NC et par le
futur connecteur Siteflow (flux 4 : `source` = `siteflow`, sans utilisateur).
- **Colonnes nullable** de `quality_non_conformities` : `cost_internal`, `cost_external`
  (sous-traitance, transport), `cost_scrap`, `delay_days`, `impact_comment` (activitylog).
- **Coût interne réel** = temps pointé sur les tâches de retouche × `hourly_rate` du poste
  (`Task::workedSecondsFrom`), affiché à côté du coût saisi. **Total** = coût interne saisi,
  à défaut le réel, + externe + rebut (`NonConformityImpact::total()`, `lib/ncImpact.js`).
- **Ordre de retouche** (`quality.nonConformitie.api.rework`, permission `quality-rework-order`,
  Admin par migration) : une tâche par opération sur la ligne de commande de la NC,
  `tasks.quality_non_conformity_id` (hors `$fillable`, remis à null par `Task::replicating`),
  `origin = '9'`, temps prévu en `seting_time`, `planned_qty` = qté de la NC, **prix et coût
  unitaires à 0** : prix calculé, quantités et montants de la ligne inchangés. Postes de type 1
  ou 7 seulement. Refus : NC annulée, sans ligne de commande, ligne de présentation. Tâches
  ordinaires : **BPF et visa de phase s'appliquent** sans exception.
- **Délai** : report proposé (date de la ligne + `delay_days`), **jamais appliqué d'office** ;
  appliqué (`.api.delay`, même permission) par `OrderLineDelayContext`, origine
  `non_conformity`, motif « NC {code} ». La date promise ne bouge pas.
- **Synthèse d'affaire** : 11ᵉ requête (NC des lignes, hors annulées) ; coût dans `totals.nc_cost`,
  blocage `rework_in_progress` (tâche de retouche non terminée, une par commande), section `orders`.
- **Indicateur** coût de non-qualité (`.api.cost-stats`, carte de l'index des NC) : 12 mois, par
  mois et par fournisseur (société `statu_supplier = 2`), NC annulées exclues, 3 requêtes.
- Front : `components/quality/NonConformityImpact.jsx` (fenêtre « Info » de la NC),
  `NonQualityCostCard.jsx`. Traductions `resources/lang/*/nc_impact.php`.
- Tests : `tests/Feature/Quality/NonConformityImpactTest.php`, `AffairSummaryServiceTest`,
  `resources/js/tests/lib/ncImpact.test.js`.

## Motifs de perte (devis, opportunités)

Référentiel `loss_reasons` (écran Méthodes → Motifs de perte, `methods-menu` ; 5 motifs
insérés par la migration, désactivables, jamais supprimés) ; colonnes nullable
`loss_reason_id` + `loss_comment` sur `quotes` et `opportunities`.
- **Règle** (`App\Services\Workflow\LossReasonRecorder`) : motif exigé quand le document
  **entre** en perdu (devis 4, opportunité 5) et qu'au moins un motif est actif. Un document
  déjà perdu reste valide sans motif ; le renseigner après coup (`*.json.loss-reason`) est
  facultatif. Posée sur `quotes.json.statu`, `opportunities.json.statu`, `kanban-move`.
- Refus = 422 portant `loss_reason` (config de la fenêtre) : `resources/js/lib/lossReason.jsx`
  (`sendWithLossReason`) ouvre la fenêtre et renvoie la requête. `ArrowSteps` reçoit la config
  d'avance (`<x-document-header :loss>`) et affiche le motif d'un document perdu.
- Devis perdu → opportunité perdue (`UpdateOpportunityStatus`) avec le motif du devis si
  l'opportunité n'en a pas.
- Indicateur « pertes commerciales » : `QuoteLossStats` (3 requêtes, trames exclues, devis sans
  motif comptés « non renseigné »), carte du tableau de bord de l'index des devis.
- Tests : `tests/Feature/LossReasonTest.php`, `resources/js/tests/components/lossReason.test.jsx`.

## Activités commerciales et relances client

`opportunities_activities_logs` / `opportunities_events_logs` portent `companies_id` (nullable,
renseignée depuis l'opportunité pour l'existant et à chaque enregistrement) ; `opportunities_id`
devenue **facultative** : une relance ou un rendez-vous se pose sur le client seul.
- Onglet « Activités commerciales » de la fiche société (`include/commercial-activities`,
  `include/commercial-events`, partagés avec la fiche opportunité) : toutes les lignes de la société,
  avec ou sans opportunité, choix facultatif de l'opportunité (contrôlée : celle de la société).
  Mêmes routes `opportunities.store/update.activity|event` (`return_to=company`).
- Calendrier commercial : sans opportunité, lien vers la fiche société et responsable de repli =
  commercial de la société.
- **Relance à la perte** : champ facultatif « Relancer le client le » de la fenêtre de motif de perte
  (`follow_up_date`, devis et opportunité, aussi après coup) → `LossReasonRecorder::scheduleFollowUp()`
  crée un appel à faire (type 5) à cette date, société + opportunité du document, confié au commercial
  du document. Date passée → 422 avant tout enregistrement.
- **Responsable de l'opportunité** (`opportunities.user_id`) : modifiable sur la fiche (absent de la
  requête = inchangé). Toute affectation (création par n'importe quel chemin, changement) notifie le
  nouveau responsable (`OpportunityAssignedNotification`, `Opportunities::booted`), sauf celui qui
  s'affecte lui-même ; cloche et / ou e-mail selon `users.opportunity_notification` (vrai) /
  `opportunity_email_notification` (faux), carte des notifications du profil. Envoi synchrone, un
  échec (SMTP) est journalisé et ne bloque pas l'enregistrement. Tests : `tests/Feature/OpportunityAssignedNotificationTest.php`.
- Tests : `tests/Feature/CommercialFollowUpTest.php`.

## Encours client et relances de factures

Un seul calcul sert aux deux : `App\Services\Receivables\ReceivablesService`.
- **Reste dû d'une facture** = TTC (recalculé depuis les lignes, comme partout) − règlements
  (`invoice_payments`) − avoirs émis sur cette facture (`credit_notes.invoices_id`, hors
  refusés — `config/receivables.php`). Il n'existe pas d'imputation d'avoir : l'avoir corrige
  la facture qu'il cite. Un trop-perçu compte pour zéro.
- **`invoices.statu` n'est jamais lu** : modifiable à la main ou par la PDP, et aveugle aux
  avoirs. Une facture « soldée » au sens du service peut donc rester « en attente ».
- **Encours d'une société** = factures non soldées (brouillons compris : leurs lignes de
  commande ne sont plus « à facturer ») + commandes non facturées si
  `receivables.include_open_orders` (lignes article, `invoiced_remaining_qty`, commandes
  type 1 hors statuts 0/5/6, au `selling_price` stocké). Une requête par appel, y compris
  pour une page entière de sociétés (`exposures()`) — couvert par un test de comptage.
- Seuil « soldée » écrit en littéral dans le SQL (`EPSILON`) : lié en paramètre, SQLite le
  compare comme du texte.

### Plafond d'encours
`companies.credit_limit` (TTC, null = pas de plafond) et `credit_block_level`
(`none` | `warn` | `block`, `App\Enums\CreditBlockLevel`). Une société sans plafond n'est
jamais calculée. `CreditLimitGuard` est appelé à la **création** (il n'existe pas d'étape de
validation) :
- commande manuelle (`orders.json.store`, montant ajouté 0), conversion de devis (montant des
  lignes converties), conversion de pré-commande (formulaire Blade), BL (`deliverys-request.store`
  et `orders.lines.json.store-delivery`, montant ajouté 0 : déjà compté dans la commande) ;
- **lignes d'une commande existante** (`OrderLinesController::creditGuardForLines`) : ajout
  (montant TTC de la ligne), modification (hausse seulement), duplication, hausse de prix
  groupée. Sans ce contrôle, une commande créée vide puis remplie échappait au plafond.
  Passe-droit tracé sur la commande. Tests : `tests/Feature/Receivables/OrderLineCreditLimitTest.php` ;
- **non contrôlés** : import CSV, proforma (statut 0, payée avant), commandes internes,
  BL automatique de la facturation directe (bloquer la facturation dégraderait la trésorerie).
- `warn` : le document est créé, avertissement flashé en session (`include/alert-result`).
  `block` : réponse 409 portant `credit_limit` (montants + textes) →
  `resources/js/lib/creditLimit.jsx` ouvre la fenêtre ; un porteur de
  `credit-limit-override` saisit un motif et l'écran renvoie la requête avec
  `credit_override` / `credit_override_reason`. Le passe-droit vaut **pour ce seul document**
  (`credit_limit_overrides`, polymorphe), affiché sur le tableau de bord de la fiche société.
- Le plafond lui-même n'est modifiable qu'avec `credit-limit-override` (`updateJson` retire
  les champs sinon).

### Conditions de règlement du client
`companies.accounting_payment_conditions_id` / `accounting_payment_methods_id` (nullable,
carte « Encours client » de la fiche) : proposés à la création d'un devis ou d'une commande à
la place des valeurs par défaut de l'instance (`Companies::paymentDefaults()`) — fenêtres de
création (`addressesJson` des devis / commandes renvoie `payment_condition_id` / `payment_method_id`),
devis depuis la fiche société, l'opportunité ou la piste, API `api.quote.store`. Vide = rien ne change.
Le tiers payeur (société facturée différente) n'existe pas.

### Relances
Écran `invoices/reminders` (React `InvoiceRemindersApp`), lecture pour tout le module
factures, envoi et paramétrage sous `invoice-reminders-send`.
- `invoice_reminder_levels` (3 niveaux insérés par migration : J+1, J+15, J+30, avec leurs
  modèles `email_templates.document_type = invoice-reminder`). Variables remplacées par
  `InvoiceReminderService` uniquement : `{client}`, `{factures}`, `{total_du}`, `{retard}`,
  `{entreprise}`.
- **Niveau proposé** = le plus bas de (niveau atteint par le retard, niveau suivant la
  dernière relance) : jamais de saut de niveau, et une facture déjà relancée au niveau que
  justifie son retard n'est plus proposée.
- Seules les factures `invoice_type = 1` et les factures d'acompte (`4`), hors brouillons,
  échues et non soldées. Proformas (pas une créance) et avoirs (déjà déduits) sont exclus.
- **Aucun envoi automatique.** Un e-mail par client (`InvoiceReminderMail`, PDF de chaque
  facture joint, envoi synchrone comme `EmailController`), une ligne `email_logs` **et** une
  ligne `invoice_reminders` par facture. Un e-mail en échec est tracé mais ne fait pas monter
  le niveau. Appel / courrier : relance tracée sans e-mail, qui compte comme une relance.
- Une facture soldée entre l'affichage et l'envoi fait refuser l'envoi (422).
- Une tâche planifiée viendra plus tard : sous Windows en production → Planificateur de
  tâches, pas de cron.
- Tests : `tests/Feature/Receivables/`.

## Factures d'acompte

`invoice_type = 4`, `App\Services\Invoicing\DownPayments`. Carte « Acomptes » de la fiche commande
(`workflow/partials/order-down-payments`, % ou montant HT, `invoices.down-payments.store`) → facture
d'acompte **en brouillon**, même numérotation que les factures, `order_id` = la commande.
- **Aucune quantité touchée** : une ligne par taux de TVA de la commande, sans `order_line_id`
  (« Acompte 50 % sur commande … », qté 1, HT au prorata de la base de chaque taux). BL, reste à
  facturer, tâches : inchangés. Somme des acomptes ≤ HT de la commande (lignes article). Refusé sur
  commande interne ou annulée.
- **Déduction** : ligne négative (**qté −1, prix positif** : BR-27 interdit un prix net négatif) sur la
  facture ordinaire, `invoice_lines.down_payment_line_id` → ligne d'acompte (hors `$fillable`), même
  taux de TVA. Posée par `applyToInvoice()` **après** la mise à jour des quantités, dans les 5 chemins :
  `invoices-request.store`, `.generate-all`, `invoices.store.from.delivery`, facturation directe
  (`orders.lines.json.store-invoice`), conversion de proforma. Un nouveau chemin de facture doit l'appeler.
- **Prorata cumulé** : part déduite d'une ligne d'acompte = HT × (HT facturé de la commande d'après
  `invoiced_qty` / HT commandé) − déjà déduit ; la facture qui solde la commande prend tout le reste.
  Bornée par la **part payée** (règlements, moins les avoirs) d'un acompte **émis** : brouillon ou
  impayé = rien déduit (bandeau sur la facture), rattrapé à la facture suivante. Jamais plus que ce que
  la facture porte pour la commande. Reste à déduire **jamais stocké** : relu sur les lignes (facture
  supprimée = déduction libérée).
- **Brouillon** : montant de la déduction modifiable (`invoices.lines.update`, `unit_price` seul, borné ;
  qté / remise → 422), bouton « Recalculer » (`invoices.down-payments.recompute`).
- **Comptabilité** : HT de l'acompte et de sa déduction au compte `invoicing.down_payment.account`
  (`INVOICING_DOWN_PAYMENT_ACCOUNT`, **4191**) au lieu du produit ; déduction = écriture inversée
  (crédit 411, débit 4191 et TVA). Avoir sur un acompte **pas encore déduit** : même compte ; sur un
  acompte déjà déduit (client crédité deux fois) ou sur une ligne de déduction : refusé, l'avoir se
  fait sur la facture finale.
- **Proforma** : sa conversion déduit les acomptes payés comme les autres chemins ; elle est refusée
  (422) si une de ses lignes a été facturée depuis sa création (quantité > reste à facturer), sinon
  la commande était facturée deux fois.
- **Factur-X** : acompte en 386 ; facture qui déduit = cadre `B4/S4/M4` (lettre de
  `invoicing.business_process`) + `InvoiceReferencedDocument` (BT-25) de chaque acompte. PDP : types 1 et 4.
  **À valider dans le bac à sable SUPER PDP** (quantité négative, cadre 4).
- **Encours / relances** : `ReceivablesService::RECEIVABLE_TYPES` = 1 et 4 ; les commandes non facturées
  de l'encours sont diminuées des acomptes pas encore déduits. **CA** (`InvoiceKPIService`) : déductions
  exclues (un acompte n'est pas du CA, la facture finale compte pour son montant plein).
- Index des factures : acomptes listés avec un badge. Tests : `tests/Feature/Invoicing/DownPaymentTest.php`.

## Avoirs entiers ou partiels

`App\Services\Invoicing\CreditNoteBuilder`, formulaire `workflow/partials/invoice-credit-note-form`
(carte « Faire un avoir » de l'onglet Lignes d'une facture émise), route inchangée
`credit-notes.store.from.invoice`.
- Par ligne : `qty[id]` et `unit_price[id]` ; absents = tout ce qui reste créditable au prix de la
  facture (l'ancien formulaire, qui n'envoie que `selected_invoice_lines`, crédite donc la ligne
  entière comme avant). Remise de la ligne de facture reprise.
- **Plafond** (`creditable()`) : quantité et HT de la ligne moins les avoirs non refusés
  (`receivables.deducted_credit_note_statuses`) ; prix crédité ≤ prix facturé. Une seule facture
  par avoir, facture verrouillée pendant la création.
- `credit_note_lines.restores_quantity` (hors `$fillable`, vrai pour l'existant) : case « Remettre
  ces quantités dans le reste à facturer » (`restore_quantities`, cochée par défaut ; prise en
  compte seulement si `restore_quantities_sent`). Décochée = geste commercial / rebut non refait :
  `invoiced_qty` inchangé.
- **Refus** (statut 3) : `syncQuantities()` reprend les quantités remises à facturer (refusé avec
  message si elles ont été refacturées depuis) ; rouvert, il les rend. Les écritures suivent déjà
  par `syncCreditNoteEntries`.
- Refus d'avoir sur une déduction d'acompte ou un acompte déjà déduit (section « Factures d'acompte »).
- Tests : `tests/Feature/Invoicing/PartialCreditNoteTest.php`, `tests/Feature/CreditNotesTest.php`.

## Client figé sur les factures émises et les BL facturés

Issue #1241. La facture ne garde que des identifiants de société / adresse / contact, et son PDF
comme son Factur-X sont refaits à chaque impression : changer le client après l'émission
réimprimerait le même numéro chez un autre client. Trait `App\Models\Concerns\HasLockedParty`
(`partyChangedBy()`), `partyLocked()` propre à chaque modèle :
- **Facture** : figée dès `statu ≠ 1` (émise). **BL** : figé dès qu'une ligne est facturée
  (`delivery_lines.invoice_status = 4`) ; un BL expédié non facturé reste corrigeable.
- `InvoicesController::update` / `DeliverysController::update` : changement de société, d'adresse ou
  de contact → retour avec erreur `companies_id` (`party_lock.*`), rien d'écrit ; libellé,
  référence, échéance, commentaire, suivi restent modifiables. Fiche : les trois champs en lecture
  seule + champs cachés.
- **Facture émise, suite (#1243)** : référence client (BT-10) et échéance figées aussi
  (`Invoices::issuedTermsChangedBy()`, erreur `customer_reference` / `party_lock.invoice_terms`) ;
  champs affichés sans `name`, donc absents de la requête = inchangés. Libellé, incoterm, commentaire libres.
- **Statut posé à la main** (`InvoicesController::statusRefusal`, bandeau et bouton « Émettre ») : facture
  sans ligne non émise ; « Payée » refusée tant que règlements + avoirs ne couvrent pas le TTC (types 1 et 4,
  pas la proforma). Les règlements posent toujours « Payée » d'eux-mêmes.
- Non fait : copie de la raison sociale / TVA / adresse à l'émission (mémoire `project_party_snapshot_chantier`).
- Tests : `tests/Feature/DocumentPartyLockTest.php`.

## Notation fournisseur à la réception

`App\Services\Purchases\SupplierReceiptRating`. Fenêtre **facultative** sur la fiche réception
(`components/purchases/ReceiptSupplierRating.jsx`), ouverte seule après la création (`?rate=1`,
écran « En attente de réception » et commande d'achat), « Plus tard » n'enregistre rien.
- Une ligne `supplier_ratings` par réception (`purchase_receipt_id`, unique ; `purchases_id` =
  commande de la première ligne). Conformité / délai / documents (1-5) rangés × 20 dans
  `evaluation_score_quality / _logistics / _service` (échelle 0-100 existante), `rating` = moyenne.
- Délai proposé : retard de la pire ligne (date de réception − `purchase_lines.delivery_date`),
  barème `config/supplier_rating.php`.
- **Note glissante** (`rolling()`, 2 requêtes) : toutes les évaluations des 12 derniers mois.
  Une réception dont une ligne porte une NC non annulée compte qualité = `nc_quality_score`
  (1), notée ou non — appliqué **à la lecture**, la note saisie n'est jamais réécrite.
  Affichée sur la fiche fournisseur ; alimente `PurchaseKPIService::getSupplierCompositeIndicators()`.
- Les notes de réception n'ont ni statut ni échéance : exclues de la « dernière évaluation »
  (requalification) de la fiche fournisseur et de `Purchases::Rating()` (fiche commande d'achat).
- Tests : `tests/Feature/Purchases/SupplierReceiptRatingTest.php`,
  `resources/js/tests/components/receiptSupplierRating.test.jsx`.

## Livraison à l'heure des fournisseurs

`App\Services\Purchases\SupplierOnTimeDelivery` (pendant achats du taux OTD client de `kpi.otd`),
**une requête** pour tous les fournisseurs. Vrai taux à l'heure, servi à côté du délai moyen
de réception (`getAverageReceptionDelayBySupplier`, inchangé).
- **Ligne mesurée** = ligne d'achat entièrement réceptionnée (somme des `receipt_qty` ≥ `qty`),
  à la date de sa **dernière** réception ; une ligne encore partielle n'est pas mesurée.
- **Référence** : `purchase_lines.confirmed_delivery_date` (saisie avec l'accusé de réception
  fournisseur, section suivante), sinon `delivery_date`. Sans aucune des deux : hors
  taux, comptée à part (`undated`).
- À l'heure si dernière réception ≤ référence + `purchases.on_time_tolerance_days`
  (`PURCHASES_ON_TIME_TOLERANCE_DAYS`, 0), comparaison à la journée.
- Fenêtre : celle de la note glissante (`supplier_rating.window_months`), sur la date de
  dernière réception. Réceptions / lignes / commandes supprimées ignorées.
- Affichage : carte du tableau de bord Achats (`PurchaseKPIService::getSupplierOnTimeDelivery()`,
  global + moins ponctuels) et fiche fournisseur sous la note glissante. Seuils du badge :
  `badgeClass()` et `lib/supplierOnTime.js`.
- Tests : `tests/Feature/Purchases/SupplierOnTimeDeliveryTest.php`,
  `resources/js/tests/lib/supplierOnTime.test.js`.

## Accusé de réception fournisseur (commandes d'achat)

`App\Services\Purchases\SupplierAcknowledgement`. Colonnes nullable `purchase_lines.supplier_ack_at`,
`supplier_ack_reference` (hors `$fillable`, écrites seulement par le service) et
`confirmed_delivery_date` ; `purchases.ordered_at` posé par `Purchases::booted` au passage de
« en cours » à commandée (effacé au retour en cours, nul pour l'existant).
- **Saisie** : bouton « AR reçu » (toutes les lignes) et menu de la ligne, fiche commande
  (`purchases.lines.json.acknowledge`), même lignes verrouillées. Date confirmée par ligne, par
  défaut la date demandée ; une nouvelle saisie remplace la précédente (activitylog). Refus 422
  sur une commande en cours (1) ou annulée (5), ou une ligne d'une autre commande. Pas de
  permission dédiée (même droit que les lignes). Document facultatif déposé dans la GED de la
  commande, rôle `ar_fournisseur` (`FileRole::SUPPLIER_ACK`). Une ligne dupliquée n'a pas d'AR.
- **Ligne** : date de référence en badge, date demandée et écart (`gapDays()`, `lib/supplierAck.js`).
- **Liste** `/purchases/acknowledgements/missing` (menu Achats, badge) : commandes au statut 2
  ou 3, passées depuis ≥ `purchases.ack_overdue_days` (`PURCHASES_ACK_OVERDUE_DAYS`, 3) jours
  (`ordered_at`, sinon `created_at`), avec une ligne de quantité non nulle sans AR. Informatif.
- **Date de référence des retards** = date confirmée, sinon demandée (`referenceDate()`,
  `REFERENCE_SQL`) : synthèse d'affaire (`purchase_late`, prochaine date), écran « En attente de
  réception », retard proposé à la notation (`SupplierReceiptRating::daysLate`), taux à l'heure.
  Les écrans de planning (Gantt, charge) ne lisent aucune date d'achat.
- Tests : `tests/Feature/Purchases/SupplierAcknowledgementTest.php`, `AffairSummaryServiceTest`,
  `resources/js/tests/lib/supplierAck.test.js`.

## Avis de livraison fournisseur (réception)

`purchase_receipts.carrier`, `tracking_number`, `shipped_at` (nullable, activitylog), à côté de
`delivery_note_number`. Saisis à la création depuis « En attente de réception » (réception avec
lignes ou vierge, envoi multipart) avec le **BL du fournisseur** (PDF / JPG / PNG, 20 Mo) rangé
dans la GED de la réception, rôle `bl_fournisseur` (`FileRole::SUPPLIER_DELIVERY_NOTE`,
principal), puis modifiables sur la fiche réception. GED de la réception : `FileRole::forPurchaseReceipts()`.
Réception depuis la fiche commande (`purchases.lines.json.store-receipt`) : inchangée, champs à
compléter sur la fiche. Non fait : lecture IA du BL, livraison directe (réception valant BL client).
Tests : `tests/Feature/Purchases/SupplierShipmentNoticeTest.php`.

## Sous-traitance : bons d'envoi (lot 1)

Achats → Sous-traitance (`/purchases/subcontracting`, `SubcontractShipmentsController`, même droit que
le module Achats). `App\Services\Purchases\SubcontractShipments`, seule porte d'écriture de
`subcontract_shipments` / `subcontract_shipment_lines`. **Pas un BL** : une ligne de BL est une ligne de
commande client et décompte le reste à livrer.
- **Ligne** = tâche de type 7 + sa ligne de commande d'achat chez ce fournisseur (commande non annulée,
  ligne pas entièrement reçue, tâche non terminée), pièces (entier) et poids (proposé = poids du détail
  de la ligne de commande, sinon de l'article, × pièces). Jamais plus que commandé − déjà sur un bon
  **préparé ou envoyé** (`candidates()`). Une tâche une fois par bon.
- Création depuis l'index ou la carte « Sous-traitance » de la fiche commande d'achat (lignes reprises
  avec leur reste). L'index ne propose que les fournisseurs qui ont des pièces à envoyer
  (`suppliersToShip()`) et refuse les autres : le fournisseur d'un bon ne se change pas, un bon vide ne
  se remplirait jamais. Code `subcontract-shipment` de `DocumentCodeGenerator` (modèle
  réglable dans Votre société). GED alias `subcontract-shipment`. PDF `print/subcontract-shipment` :
  aucun prix, client final jamais cité (OF, article, commande d'achat).
- **Statuts** 1 préparation (supprimable) → 2 envoyé (lignes figées ; en-tête, suivi, retour prévu
  modifiables) → 3 annulé (motif ≥ 3 caractères). Envoi : tâches en « Outsourced » (sauf terminées ;
  statut absent du Kanban = rien ne change), statut d'avant gardé dans `previous_status_id` et rendu à
  l'annulation si la tâche n'a plus de pièce chez un sous-traitant. Événement `TaskChangeStatu` émis.
- **Chez le sous-traitant** = envoyé (bons envoyés) − reçu (réceptions des lignes d'achat de la tâche
  chez ce fournisseur), par (tâche, fournisseur), calculé à la lecture (`outstanding()`, requêtes en
  nombre constant), retour en retard si `planned_return_date` passée.
- **La réception de la commande d'achat est inchangée** (toute la ligne, tâche « Finished ») : retour
  partiel, prix au kilo, minimum de facturation, certificat de traitement = lots suivants (test
  `test_a_receipt_without_any_note_works_as_before`).
- Tests : `tests/Feature/Purchases/SubcontractShipmentTest.php`.

## Achats liés aux devis et aux affaires

Un achat se rattachait à une vente seulement par `tasks_id` de ses lignes, et l'écran
« Demande d'achat » ne listait que des opérations de commande ferme.
- **Demande de prix depuis un devis** : source « Devis en cours » de l'écran (`?source=quotes` sur
  `purchases.request.tasks`) = opérations (premier statut, types 2-7, `quote_lines_id` direct) des
  lignes article de devis ouverts / envoyés / gagnés **pas encore commandées**. **Demande de prix
  seulement** : `purchases.request.store` en PU refuse toute tâche sans `order_lines_id` (422), et la
  conversion demande de prix → commande (`purchases.orders.store`) refuse une ligne posée sur une
  opération de devis.
- **Prix retenu** (`App\Services\Purchases\PurchaseQuotationRetention`, route
  `purchases.quotation.api.lines.retain`, bouton sur la fiche demande de prix et le comparatif) :
  le prix de la ligne devient `tasks.unit_cost` de l'opération du devis, donc la marge
  (`QuoteMargin`) ; `purchase_quotation_lines.retained_at` (hors `$fillable`), une seule ligne
  retenue par tâche. Refusé si le devis n'est plus ouvert / envoyé ou déjà converti. Aucune
  permission dédiée (même droit que les lignes de demande de prix).
- **Conversion du devis** : `QuoteLineToOrderLineConverter` rebranche les lignes de demande de prix
  des opérations du devis sur leurs copies (`BillOfMaterialsCopier::taskMap()`). La commande
  d'achat devient alors possible depuis la demande de prix.
- **Rattachement d'en-tête** (`App\Services\Purchases\PurchaseAffairLink`) : `opportunities_id`,
  `quotes_id`, `orders_id` nullable (un seul renseigné, valeur de formulaire « type:id ») sur
  `purchases` et `purchases_quotations`, pour les achats sans opération (frais, outillage dédié).
  Champ « Affaire rattachée » des deux fiches ; absent de la requête = inchangé. Déduit des tâches
  à la création depuis l'écran Demande d'achat (une seule commande ou un seul devis), recopié à la
  duplication et à la conversion en commande d'achat. `AffairScope::purchaseLinesQuery()` : lignes
  sur une tâche de l'affaire **ou** d'une commande d'achat rattachée (synthèse et chronologie,
  même nombre de requêtes). Les demandes de prix n'apparaissent pas dans la synthèse.
- Non fait : rattacher à une tâche une ligne ajoutée à la main sur un document existant.
- Tests : `tests/Feature/Purchases/PurchaseFromQuoteTest.php`.

## Achat des fractions d'article (lignes regroupées)

Une pièce Nest4Quote consomme 0,0019 tôle : arrondie au-dessus opération par opération, chaque pièce
demandait une tôle entière. `App\Services\Purchases\PurchaseTaskGrouping`, table additive
`purchase_line_tasks` (ligne d'achat **ou** de demande de prix, opération, fraction `qty`).
- **Regroupées** à la création depuis l'écran « Demande d'achat » (commande et demande de prix) : opérations
  matière (types 2-6, 8) de même `component_id`, même unité et même `unit_cost`, dont la quantité requise
  n'est **pas entière** → une ligne, qté = somme arrondie **une fois** au-dessus. Quantité entière, article
  seul, sous-traitance (7), coût différent : une ligne par opération, comme avant (aucune ligne dans la table).
- La ligne garde `tasks_id` = **première** opération du groupe : tout ce qui lit `tasks_id` marche encore,
  mais ne voit que celle-là. Lisent aussi le groupe : réception (`PurchaseReceiptService`, toutes les
  opérations terminées, activité = `purchaseQty()` de chacune), synthèse d'affaire (`AffairScope`, montant
  entier compté dans chaque affaire), bilan de commande (coût reçu au prorata des fractions), onglet Achats
  et compteur de la fiche commande, frise de l'écran tâche, codes client et livraison directe du PDF, prix
  retenu (coût posé sur toutes les opérations), conversion demande de prix → commande (groupe recopié, qté
  recalculée), nouvel indice d'offre, conversion de devis (opérations rebranchées).
- **Non regroupés** : ligne ajoutée à la main, réappro, configurateurs. Rapport FAI : fournisseur de la seule
  première opération. Une nouvelle lecture de `purchase_lines.tasks_id` qui doit voir toutes les opérations
  passe par `PurchaseTaskGrouping::taskIds()` / `taskIdsByPurchaseLine()`.
- Tests : `tests/Feature/Purchases/PurchaseTaskGroupingTest.php`.

## Offres fournisseurs indicées (demandes de prix)

`purchases_quotations` porte `supplier_offer_reference`, `supplier_offer_revision` (indice donné par
le fournisseur, texte libre), `supplier_offer_date`, `supplier_offer_validity`, et
`parent_purchase_quotation_id` / `superseded_at` (hors `$fillable`, écrits seulement par
`App\Services\Purchases\PurchaseOfferRevisions`). Tout nullable : l'existant n'a ni offre ni indice.
- **Nouvelle offre** (`purchases.quotation.api.revision`, aucune permission dédiée) : copie de la
  demande et de ses lignes (sans quantités commandées ni prix retenu), famille **à plat** vers le
  référent, code `{référent}-2`, `-3`… ; indice proposé = précédent + 1 (`str_increment`), date et
  validité vidées, statut 1. La précédente est **remplacée** (`superseded_at`) — pas un statut : le
  `statu` 1-6 est réécrit par `UpdatePurchasesQuotationStatus` et par les flèches.
- Refus (409) : demande déjà remplacée, ou commande déjà sortie (statut 5 / 6, on commanderait deux fois).
- **Indice remplacé** : conversion en commande refusée (`purchases.orders.store`, flash `error`),
  écriture de l'en-tête et des lignes refusée (409), prix non retenu (`retain_refused.superseded`),
  absent du comparatif RFQ. Fiche en lecture + bandeau vers le dernier indice.
- **GED** : alias `purchase-quotation`, rôle `offre_fournisseur` (`FileRole::forPurchaseQuotations()`).
- Carte « Historique des offres » (indices, dates, total, une requête), affichée dès 2 indices.
- **Commande d'achat** : `purchases.supplier_offer_reference / _revision` recopiés à la conversion ;
  PDF `print/pdf-purchases` par `Purchases::printSupplierOfferCaption()` (**écho** en fin de ligne du
  `<pre>`, jamais un `@if` : HTML identique sans offre, `PurchasePdfLegacyRenderingTest`). Une vue
  `print/custom/pdf-purchases` ne l'affiche pas tant qu'elle n'en reprend pas l'appel.
- Tests : `tests/Feature/Purchases/PurchaseOfferRevisionTest.php`, `resources/js/tests/lib/purchaseOffers.test.js`.

## Codes client chez les fournisseurs (commandes d'achat)

- **Notre code client chez un fournisseur** : `companies.supplier_account_code` (nullable, carte
  fournisseur de la fiche société, `CompanyForm.jsx`) ; absent de la requête = inchangé.
- **Code d'un de nos clients chez un fournisseur** : `customer_supplier_codes` (client, fournisseur,
  code ; unique par couple, remplacé à la nouvelle saisie). Cartes « Codes chez nos fournisseurs »
  (société cliente, statu 2/3) et « Codes de nos clients chez ce fournisseur » (statu_supplier 2) de
  l'onglet Détail (`include/customer-supplier-codes`, routes `companies.supplier-codes.*`, même droit
  que la fiche).
- **Client d'une ligne d'achat** (`App\Services\Purchases\PurchaseCustomerCodes`) : commande, sinon
  devis, de son opération (chaîne `sub_assembly_id` remontée), plus le client de l'affaire rattachée
  à l'en-tête. Un seul client sur la commande → code en en-tête ; plusieurs → sous la référence
  fournisseur de chaque ligne ; sans code → rien.
- **PDF** `print/pdf-purchases` : `printCustomerCodesCaption()` / `printCustomerCodeForLine()` en
  **écho** (chaîne vide sans code : `PurchasePdfLegacyRenderingTest` inchangé). La demande de prix ne
  les affiche pas ; une vue `print/custom/pdf-purchases` seulement si elle les reprend
  (`customerCodeParts()` = les deux codes séparés, pour les placer elle-même).
- Tests : `tests/Feature/Companies/CustomerSupplierCodesTest.php`.

## Fournisseur qualifié obligatoire (commandes d'achat)

`App\Services\Purchases\SupplierQualification`. Option `purchases.require_qualified_supplier`
(`PURCHASES_REQUIRE_QUALIFIED_SUPPLIER`, **false** par défaut) : inactive = aucun contrôle
**et aucun affichage** (badges, carte, bouton d'export).
- **Qualifié** = dernière évaluation **formelle** (`supplier_ratings` sans `purchase_receipt_id`,
  la plus récente par `created_at`) au statut `approved`, `next_review_at` nulle ou ≥ aujourd'hui.
  Sinon `unqualified` (aucune évaluation, ou autre statut) ou `review_overdue`. `states()` :
  une requête pour une liste de fournisseurs (test de comptage).
- **Contrôlés** (422 portant `supplier_qualification`) : `purchases.json.store`, `purchases.store`
  (formulaire), `purchases.orders.store` (demande de prix → commande, formulaire : passe-droit
  saisi dans l'écran), `purchases.request.store` en PU (tâches sous-traitées / matière),
  `purchases.reorder.store` (tous les fournisseurs avant toute création, un motif pour toutes),
  validation `purchases.json.statu` (statut non validé → 2/3/4 ; annuler reste libre),
  changement de fournisseur d'une commande déjà validée (`purchase.update`, refus sans
  passe-droit : repasser « en cours »). Un nouveau chemin de création doit appeler
  `check()` / `guardJson()` / `recordOverride()`.
- **Non contrôlés** : demandes de prix (PQ), commande `MANUAL-…` créée par une ligne de
  réception manuelle (marchandise déjà reçue), statuts posés par la réception.
- **Passe-droit** : `supplier_override` + `supplier_override_reason` (≥ 3 caractères), permission
  `unqualified-supplier-override` (Admin par migration), sinon 403. Tracé dans
  `supplier_qualification_overrides` (polymorphe, `context` create | validate | supplier_change,
  état et dates de l'évaluation au moment du forçage). Vaut pour **cette** commande : un
  passe-droit donné à la création couvre sa validation (même fournisseur).
- **Front** : `resources/js/lib/supplierQualification.jsx` (badge, libellé d'option, fenêtre,
  `sendWithSupplierOverride`), branché sur la création (PurchasesIndex), la demande d'achat,
  le réappro, les flèches de statut (`ArrowSteps`) et la demande de prix. Carte
  `include/supplier-qualification-card` sur la fiche commande et l'onglet évaluation de la
  fiche société. Export CSV `purchases.suppliers.qualified.export` (`?scope=all` : tous avec
  leur état), disponible même option inactive.
- Tests : `tests/Feature/Purchases/SupplierQualificationTest.php`,
  `resources/js/tests/components/supplierQualification.test.jsx`.

## Clauses qualité des commandes d'achat (criticité)

Criticité = `certificate_type` (EN 10204 : 2.1, 2.2, 3.1, 3.2), `construction_code` (RCC-M,
RCC-MX), `nuclear_level` (N1, N2, N3, NC) — valeurs dans `config/purchase_quality.php`,
`App\Services\Purchases\PurchaseCriticality`. Colonnes nullable sur `products` (fiche article)
et `purchase_lines` (tiroir de l'écran des lignes, badges sous la désignation).
- **Ligne d'achat** : `PurchaseLines::booted` reprend de l'article chaque champ **absent**
  des attributs à la création (tous les chemins : écran, demande d'achat, réappro, réception) ;
  une valeur fournie, même vide, est gardée. L'écran préremplit au choix de l'article
  (`lib/purchaseCriticality.js`). En mise à jour, un champ absent de la requête n'est pas touché.
  Le type de certificat de la ligne sert au visa documentaire de la réception (section suivante).
- **Référentiel** : `purchase_quality_clauses` (code, libellé, texte FR/EN, actif, jamais
  supprimée) + `purchase_quality_clause_rules` (critère vide = toute valeur ; une règle **sans
  critère ne s'applique à rien**). Écran Achats → Clauses qualité (`/purchases/quality-clauses`,
  Blade), permission `purchase-quality-clauses-manage` (Admin, migration).
- **Figées** (`App\Services\Purchases\PurchaseQualityClauses`) : commande en cours (statu 1) =
  calcul à la lecture, rien d'écrit ; sortie de « en cours » (`Purchases::booted`, statu
  modifié par le modèle — `changeStatusJson` passe désormais par le modèle) = copie dans
  `purchase_order_quality_clauses` + `purchases.quality_clauses_frozen_at`. Retour en cours =
  copie effacée. Une sortie par requête de masse est figée à la première lecture. La migration
  fige **sans clause** les commandes déjà émises.
- **PDF** : `appendToHtml()` insère `print/partials/purchase-quality-clauses` avant `</main>`
  (sinon `</body>`) du HTML rendu, dans les deux chemins (`PrintController::generatePdf`,
  `DocumentPdfService`) : vue standard comme `print/custom`. Sans clause, HTML inchangé —
  `PurchasePdfLegacyRenderingTest` compare à des références capturées avant la fonctionnalité
  (`tests/fixtures/pdf-purchases`, **ne jamais les régénérer**). Texte FR ou EN selon la langue.
- Tests : `tests/Feature/Purchases/PurchaseQualityClausesTest.php`,
  `tests/Feature/Purchases/PurchasePdfLegacyRenderingTest.php`,
  `resources/js/tests/lib/purchaseCriticality.test.js`.

## Visa documentaire des réceptions (certificats)

Distinct du contrôle physique (`inspected_by`, `accepted_qty`…). `purchase_receipt_lines` porte
`received_certificate_type` (certificat EN 10204 reçu, saisi dans le tiroir d'inspection ou au
visa) et `document_check_by / _at / _result / _comment` (hors `$fillable`, écrits seulement par
`App\Services\Purchases\ReceiptDocumentCheck`). `_result` : `pending` | `compliant` |
`non_compliant`, null = pas encore visé.
- **Concernée** = la ligne d'achat exige un certificat (`purchase_lines.certificate_type`) ou un
  certificat a été reçu. Aucune ligne antérieure ne l'est : rien ne change pour l'existant.
- **Écart** (`certificateGap`) : manquant, ou rang inférieur (ordre de
  `config('purchase_quality.certificate_types')`) ; un rang supérieur couvre l'exigence. Signalé,
  jamais bloquant ; un visa « conforme » malgré un écart exige un commentaire (422).
- **Visa** : `purchase.receipts.lines.document-check`, `permission:reception-document-check`
  (Admin par migration). Changer le certificat reçu efface un visa déjà posé.
- **Décision finale** (`decision()`) = physique ET documentaire conformes ; physique déduit des
  champs existants (pièce rejetée = non conforme, inspection datée ou pièces acceptées = conforme).
- **NC** : un non-conforme peut créer une NC fournisseur (type 2) reliée par
  `quality_non_conformity_id` ; une NC déjà liée est gardée.
- **Liste qualité** `/purchases/receipt/document-check` (menu Qualité, React
  `components/purchases/ReceiptDocumentCheckApp.jsx`), tiroir partagé avec la fiche réception.
- **Le visa ne touche pas au stock** (quarantaine = chantier séparé, test).
- Tests : `tests/Feature/Purchases/ReceiptDocumentCheckTest.php`,
  `resources/js/tests/lib/receiptDocumentCheck.test.js`.

## Lots : coulée et certificat matière

`batches` porte `heat_number` (indexé), `supplier_batch_code`, `certificate_type` (EN 10204,
`config('purchase_quality.certificate_types')`), `companies_id` (fournisseur) et
`purchase_receipt_line_id`, tous nullable. Pose les liens de la traçabilité ; la remontée /
descente complète reste un chantier séparé.
- **Création à la réception** (`BatchService::createFromReceiptLine`, tiroir « Mise en stock »
  de la fiche réception, `storeFromPurchaseOrder` et `entryFromPurchaseOrder`) : un lot est créé
  si l'article est suivi par lot (`tracability_type = 2`, l'ancien n° `BATCH-…` devient le code
  du lot) **ou** si une coulée / un lot fournisseur est saisi. Sinon mouvement sans lot, comme
  avant. Certificat repris de `received_certificate_type` de la ligne s'il n'est pas saisi.
- **Lien mouvement → lot** : `StockService::createStockMove` rattache `batch_id` quand
  `tracability` est le code d'un lot (sorties manuelles, transferts). `goodQtyStock` (sortie
  depuis l'écran tâche) répartit la sortie **par pièce** (`SheetRemnants::consumptionOrder`) :
  pièces au format de l'article en FIFO, puis chutes ; une ligne par pièce, avec son lot et son
  format, une seule sans lot ni format comme avant.
- **Certificat** : GED du lot, alias `batch` (permission `stock-lot-serial-management`), rôles
  `FileRole::forBatches()`. Fiche lot `/products/batches/{batch}` (coulée, réception, GED,
  mouvements), journal des consultations `audit.access:batch`.
- **Affichage** : recherche par coulée / lot fournisseur / code sur l'écran des lots, coulée
  sur l'historique de l'article (type `batch`, porteurs de la permission), sur les mouvements
  de la ligne de stock et dans « Lots consommés » de l'écran tâche (`consumed_batches`).
- **Fiche suiveuse** (`print/production-sheet`) : `ProductionSheetBuilder::consumedBatches()` relit en
  **une requête** les sorties (typ_move 2) avec lot de toutes les tâches de la commande ; coulée dans
  la colonne « Lot matière » du composant (vide = à remplir au poste), ligne « Lots consommés » sous
  l'opération. Sans lot, HTML identique aux références `tests/Fixtures/production-sheet`
  (`ProductionSheetLegacyRenderingTest`, **ne jamais les régénérer**).
- Tests : `tests/Feature/Products/BatchHeatTraceabilityTest.php`,
  `resources/js/tests/components/batchHeat.test.jsx`.

## Chutes de tôle

Le stock reste une somme de mouvements ; une **pièce** = mouvements de même lot et même géométrie
(`batch_id`, `x_size`, `y_size`, `z_size`, `nb_part`, `surface_perc`), la clé de l'inventaire.
`App\Services\Stock\SheetRemnants`, aucune table en plus.
- **Chute** = pièce dont une entrée porte `stock_moves.remnant_source_move_id` (sortie d'origine,
  hors `$fillable`), **ou** dont le format diffère de celui de l'article (chute retrouvée à l'inventaire).
- **Sorties sans géométrie** (écrites avant, ou sortie manuelle sans pièce choisie) : leur solde négatif est imputé aux
  pièces **de leur lot** (format de l'article d'abord, puis chutes), le reste seulement aux autres
  lots : la liste des pièces dit la même coulée que la tâche. La somme des pièces = stock de la ligne.
- **Ligne de stock** : carte « Pièces en stock » et, dans la sortie, choix de la pièce + 2 chutes
  (X × Y, nombre). Sans pièce choisie, sortie d'avant inchangée ; chute sans pièce refusée.
  La sortie recopie la géométrie et le lot de la pièce, sous verrou de la ligne.
- **Entrée de chute** : `typ_move` 5 (aucune liste de types touchée), même ligne, lot, traçabilité
  et tâche que la sortie, épaisseur de la pièce. Valeur = CUMP × surface chute / surface pièce
  (passe par `StockService::createStockMove`) ; dimensions ou coût inconnus → entrée à 0, valeur du
  stock inchangée (CUMP dilué : une chute compte pour une pièce).
- **Refus** (`DomainException`, flash `error` ou 422) : chute qui ne tient pas dans la pièce (rotation
  admise), chutes ≥ surface sortie, quantité > pièce, dimensions invalides, plus de 4 lignes.
- **Dessin de la chute** (DXF / SVG, facultatif, `remnants[i][drawing]`) : sortie depuis la ligne de stock
  et déclaration d'imbrication (pas l'écran tâche, pas N2P). Rangé dans la GED du mouvement d'entrée
  (alias `stock-move`, rôle `vectoriel`, principal) ; dessin sans dimensions ou autre format refusé,
  échec d'écriture = toute la sortie annulée. La pièce reste identifiée par lot + dimensions : deux
  chutes de même format et même lot sont **une même pièce**, qui liste leurs dessins (`pieces()['drawings']`).
- **Écran tâche** : `good-qty-stock` accepte `remnants` (composant au format tôle,
  `component.x_size / y_size` du JSON) ; chute posée sur la ligne et le lot de la dernière sortie,
  bornée par le format de la pièce sortie. Une chute ne part comme une tôle que s'il ne reste plus
  de pièce au format de l'article. La sortie **n'enregistre aucune activité** (avant 2026-11-28 elle
  écrivait une « déclaration de pièces bonnes », comptée dans l'avancement de la tâche) ; seul le
  composant de la tâche est accepté ; rien en stock → 422, stock insuffisant → `negative_stock` + message.
- **Barres / tubes** (`SheetRemnants::isBar` : famille `nest_type = bar`, longueur = `x_size`,
  profil = `y_size × z_size`) : chute saisie en **longueur seule** (ligne de stock, imbrication,
  écran tâche via `component.is_bar`), `normalize(..., $product)` reprend le Y de l'article ; un Y
  envoyé reste pris tel quel (API, N2P). Une tôle exige toujours les deux cotes.
- **Nesting** : `sheet-stock` renvoie `stock_qty` sans les chutes et `remnant_qty` à part.
  Avec `NESTENGINE_USE_REMNANTS`, les chutes sont proposées à NestEngine (section « Nesting »).
- **API** `GET /api/remnants` (`api.remnants.index`, `RemnantController`, Sanctum, capacité
  `remnants:read` + `stock-lot-serial-management`) : chutes en stock de tous les articles (filtres
  `product_code`, `material`, `thickness`, `min_x` / `min_y` avec rotation, `include_sheets`),
  par `SheetRemnants::available()` (même calcul que l'écran), valeur = CUMP × surface chute /
  surface tôle, 500 articles au plus, dessins de chute (`drawings`, `drawingsByPieces()` : 2 requêtes
  pour toutes les lignes). Lecture seule ; la découpe se déclare par `POST /api/nests`. Contenu d'un
  dessin (ou de tout fichier de la GED) par jeton : `GET /api/files/json/{file}/download`
  (`api.files.download`, même `FilePolicy::view` et journal des consultations que `files.download`).
  Tests : `tests/Feature/Products/RemnantApiTest.php`.
- **Export Excel** (boutons de l'écran Stock, `products.stock.sheets.export`, `?scope=remnants` =
  chutes seules) : mêmes lignes que l'API (`App\Services\Stock\RemnantInventory`, partagé), sans
  plafond d'articles, limité aux familles tôle / barre et aux articles qui ont une chute (sinon
  « entière » listerait tout le stock). Tests : `tests/Feature/Products/SheetStockExportTest.php`.
- **Droits sous jeton** : `User::$guard_name = 'web'` (Spatie). Sans lui, une requête Sanctum
  cherchait les permissions de la garde `sanctum` et `can()` refusait tout (GED par l'API comprise).
  Tests : `tests/Feature/Files/FileApiTokenTest.php`.
- Tests : `tests/Feature/Products/SheetRemnantTest.php`.

## Imbrications réalisées (tôle → plusieurs lignes de commande)

`nests` (source `manual` | `n2p` | `import`, `external_id`, programme, article tôle, format,
tôles, utilisation, statut, `payload` du dernier message) + `nest_parts` (ligne de commande,
tâche, quantité, surface et poids d'une pièce) + `stock_moves.nest_id` (hors `$fillable`).
`App\Services\Stock\NestRecorder`, écran `/products/nests` (menu Stock,
`stock-lot-serial-management`). **NestEngine n'en est jamais la source** : il estime le besoin,
la vérité est l'imbrication réellement découpée (FAO ou Nest2Prod MES).
- **Saisie** (bouton « Déclarer une imbrication » de la carte Pièces en stock) : pièce sortie,
  nombre de tôles, quantité par tâche candidate (`component_id` = la tôle, ligne de commande,
  non terminée), chutes. Sortie `typ_move` 2 valorisée au CUMP (`component_price`), tâche
  rattachée si une seule. Refus : aucune pièce, tâche d'une autre tôle.
- **Nest2Prod MES** (`docs/n2p-integration.md`) : `stock.consumed` avec `consumed_by.nest_id`
  rattache la sortie (imbrication créée en attente au besoin) ; `nest.updated` (`HandleNestEvent`)
  remplace les pièces (OF `OF<id de ligne>` → ligne, tâche dont le composant est la tôle) et
  écrit les chutes **une fois**, imbrication terminée et sortie reçue, ordre d'arrivée
  indifférent. Chute impossible ignorée et journalisée (le message reste accepté).
  N2P n'émet pas encore `nest.updated` : à ajouter côté MES.
- **FAO tierce** `POST /api/nests` (`api.nests.store`, Sanctum, capacité `nests:write` **et**
  `stock-lot-serial-management`, 60/min, `InboundNestController` →
  `upsertFromImport()`) : source `import`, `external_id` = `{system}:{id}`, rejouable (pièces
  remplacées). Tôle par `sheet.product_code` ; pièce en stock choisie par format (rotation admise,
  0,5 mm) et lot / coulée facultatifs, sur la première ligne de stock qui l'a. Sortie + chutes
  **une seule fois**, au premier envoi `done` (`consume_stock: false` = rien au stock) ; ensuite
  avertissement `stock_already_recorded`. **Synchrone, tout ou rien** : sortie impossible → 422,
  rien d'écrit (à l'inverse de N2P). Pièces : `order_line_id` ou `of_code` `OF<id>`, inconnue =
  non rattachée (`part_unmatched:`). Tests : `tests/Feature/Products/InboundNestApiTest.php`.
- **Coût par ligne** (`allocation()`, à la lecture) : sorties (valeur, sinon CUMP actuel) −
  chutes rendues, au prorata de la surface des pièces, sinon du poids, sinon du nombre.
- Non fait : réservation de lot / pièce sur la tâche (soldée par l'imbrication), import CSV
  d'une FAO tierce (l'API existe), coût repris sur la marge de la commande, avancement des tâches,
  annulation d'une sortie déjà faite par l'API.
- Tests : `tests/Feature/Products/NestRecorderTest.php`.

## Déclarer une découpe (bureau et atelier)

Écran `/products/cuts` (menu Stock) et `/workshop/Cut` (tuile atelier), même composant React
`components/stock/CutDeclarationApp.jsx`, permission **`stock-cut-declare`** (Admin par migration,
à donner aux opérateurs ; la fiche imbrication reste à `stock-lot-serial-management`).
`App\Services\Stock\CutDeclaration`, `Products\CutDeclarationController`, routes `products.cuts.json.*`.
- **Source** : programme `.bvc` (BySoft) / `.lxds` (CypCut) / machine (`.lst`, `.nc`, `.cnc`, section suivante) de la GED d'une commande en cours (commande
  ou ligne, statu 1-3) ou déposé (non gardé), lu par `BvcJob` / `LxdsProject` ; sinon saisie. Depuis
  l'écran tâche (carte « Sortir du stock » d'une tôle) : `?task=` préremplit article et tâche.
- **Lecture seule jusqu'à « Valider »** : imbrications (format, tôles = `multiplicity`, pièces, chutes
  prévues `residual_sheets` du .bvc, une par tôle ; CypCut n'en donne pas) ; article tôle / barre de la
  matière + épaisseur, sinon tous ; pièce = code de la ligne de commande (commande du programme d'abord).
- **Pièce proposée** (`propose()`) : format standard (ou inconnu) → tôle entière la plus ancienne ;
  format plus petit → pièce qui l'accueille avec le moins de perte, chute d'abord (rotation, 0,5 mm) ;
  sinon aucune, avec la raison. L'opérateur peut changer. Coulée imposée : non gérée.
- **Écriture** : `NestRecorder::recordManual()` (source `manual`), `external_id` = `cut:{file-id|sha1-…}:{imbrication}` :
  une imbrication d'un programme ne se déclare qu'une fois (contrôle + index unique). Pièce sans
  tâche gardée sur l'imbrication (`part_ref`, sans commande) ; aucune tâche, voire aucune pièce, admise
  (`recordManual(..., requireTask: false)` ; l'écran Imbrications exige toujours une tâche). Case « Déclarer aussi les pièces bonnes » (décochée par défaut) :
  activité type 4 sur chaque tâche, sinon l'avancement ne bouge pas.
- Un `.bvc` / `.lxds` renommé en `.zip` est reconnu par son contenu (`JobInfo.xml` / `Nest2D`), un autre zip refusé.
- **Rapport imprimé lu par l'IA** (bouton « Lire un rapport (PDF, photo) », affiché si un fournisseur IA est
  configuré ; `products.cuts.json.read-report`, throttle 20/min, `App\Services\Stock\CutReportReader`) : liste de
  commande BySoft ou feuille d'imbrication de toute FAO, en PDF, scan ou photo (réduite à 2000 px, redressée).
  Claude reçoit le document ; une API compatible OpenAI reçoit l'image ou le seul texte d'un PDF (scan refusé).
  Rendu sous la forme de `readPath()` (quantité lue **par tôle** × nombre de tôles, chutes seulement si le
  document les cote), sans dessin ; bandeau « à relire », rien d'écrit, document non gardé. Anti-doublon par
  empreinte du fichier + nom d'imbrication (une seconde photo de la même feuille n'est pas reconnue).
- Rattachement des pièces : code de ligne exact, sinon code de ligne (≥ 3 caractères) contenu en mot entier
  dans le nom de la pièce (« S235 - 4mm - BANQUETTE NUT-BQ-01 (x2) »), le plus long d'abord.
- Non fait : .drg RADAN.
- Tests : `tests/Feature/Products/CutDeclarationTest.php`, `resources/js/tests/lib/cutDeclaration.test.js`.

## Programmes machine de découpe (TRUMPF, Mazak, Amada, ISO plasma)

`App\Services\Cad\Nc\NcProgram` lit un programme de tôle (`.lst`, `.nc`, `.cnc`) en **une imbrication** et
ses pièces, dans la forme de `BvcJob` (contours, placements) : dessins `BvcSvg` / `BvcGeometry` réutilisés.
Dialecte reconnu **par le contenu** (`NcProgram::dialect`), jamais par l'extension :
- **TRUMPF `.lst`** : tables (tôle, matière « ACIER-1 » → « ACIER », pièces, positions = quantités, temps machine,
  nombre de passages) + un sous-programme `SPn_…` incrémental par exemplaire, nommé par le commentaire
  `;(PART NUMBER: …)` ; laser `TC_LASER_ON / OFF`. Nom hors table (`101`, `@GRID`) = coupe de séparation.
  Cotes de la table ignorées si la pièce est dessinée (elles sont à l'angle du fichier, « Surface area » = boîte).
- **Mazak** : en-tête en commentaires (`Material`, `Thickness`, `Sheet Size`, `Quantity`), sous-programme
  `O01nn` `(Partname: …)` par pièce, placé par `G52` et appelé par `M98P` ; faisceau `G601 / G602` / `G605`.
- **Amada** : `(WK/ épT largeurX hauteur)`, `(MA/ACIER1.00)`, exemplaire stocké entre `Un` et `Vn`, coupé par `Wn` à
  l'origine `G98` ; `M103 / M104`. **Aucun nom** : pièces `{programme}-01…`.
- **ISO plasma à plat** (Hypertherm…) : `M07 / M08`, incrémental, ni en-tête ni nom ; tôle **estimée** (boîte des
  coupes arrondie à 10 mm, jamais donnée à la déclaration de découpe) ; trous rattachés au plus petit contour qui
  les entoure (test point-dans-contour). Refusé s'il y a broche, changement d'outil, `M09` ou axe Z (usinage).
- `NcInterpreter` : G90 / G91, G20 / G21, G00-G03 (I J relatifs, R), origine locale ; une coupe = trajet faisceau
  allumé, refermée sur le perçage, **amorce retirée** quand le contour se referme sur sa fin (≤ 2 mm pour une
  micro-attache, amorce d'un ou deux segments). Exemplaires sans nom regroupés par surface + longueur de coupe
  (invariants par rotation) : **deux pièces symétriques donnent une seule pièce** (limite connue).
- **Branché** : import sur les lignes de devis / commande (`NcProgramParser`, une ligne par pièce, qté =
  exemplaires × passages, contour SVG dans la GED, programme rangé sur **chaque** ligne en rôle `cam`, principal, contrairement au `.bvc`) ; GED d'un devis
  ou d'une commande (`NcNestPreviews` : SVG de la tôle à côté ; programme non reconnu gardé sans dessin, un `.nc`
  reste ouvert par le lecteur G-code) ; déclaration de découpe (`CutDeclaration::fromNc`, chutes saisies). `.lst`
  en kind `other`.
- Validé sur le même placement RADAN sorti par les 4 post-processeurs (70 pièces, 7 références). Tests :
  `tests/Unit/Cad/NcProgramTest.php` (programmes synthétiques `NcFixture`), `tests/Feature/Files/NcNestPreviewTest.php`.

## Nesting (imbrication tôle)

L'imbrication tôle repose **entièrement** sur NestEngine : il n'y a plus de calcul
local (l'ancien shelf packer `nestSheets()` et le parsing DXF/SVG navigateur ont été
retirés de `NestingPage.jsx`).

### Sélection du moteur
- **Open source** (`services.nestengine.enabled` faux) — l'écran garde ses
  paramètres et son bouton « Calculer le besoin », mais le clic affiche l'écran
  « disponible dans la version commerciale » (même présentation que l'outillage
  presse plieuse : `include/commercial-feature-styles.blade.php`, textes
  `commercial.nesting`). `POST /nesting/compute` répond 403.
- **Barres / tubes** : le débit 1D (`nestBars()`, First-Fit Decreasing) reste
  calculé dans le navigateur, mais seulement en version commerciale. Barre = composant
  matière de famille `nest_type = bar`, **ou**, sans composant matière, poste de débit dont
  l'`equipment_kind` est `laser_tube` / `saw` : longueur = `x_size` du détail de ligne, aucun
  DXF requis, profil (`y_size` / `z_size`) facultatif dans ce cas (« — », pas de rapprochement
  avec le stock de barres). Pièce ou article rond (« Spécifications circulaires », `diameter`
  renseigné) : le diamètre fait le profil Y, sans Z (« Ø 50 »), détail de ligne puis composant
  matière, et de même pour les barres du stock (`NestingController::barProfile()`).
- **NestEngine** (payant, forme exacte) — moteur NFP + algorithme génétique
  déployé localement à côté de Laravel. Actif si :
  ```
  APP_COMMERCIAL=true
  NESTENGINE_URL=http://127.0.0.1:8000
  ```
  `NestingController::dispatchNestEngineJobs()` copie les DXF de la GED dans
  `NESTENGINE_INPUTS_DIR`, POSTe un job par groupe (matière+épaisseur ; v1, ou v2 avec les chutes),
  puis le front poll `/nesting/engine/status/{jobId}` toutes les 2 s et
  affiche les preview SVG servies par `/nesting/engine/preview/{jobId}/{n}`.

### Déploiement du service NestEngine local (Windows + NSSM)

Le moteur tourne dans un `venv` Python + uvicorn, encapsulé par NSSM pour
survivre aux redémarrages. Pas de Docker requis (cf. mémoire
`project_windows_prod.md`).

```powershell
# 1. Installation
cd C:\services\NestEngine
python -m venv .venv
.venv\Scripts\pip install -r requirements-api.txt

# 2. NSSM
nssm install NestEngine "C:\services\NestEngine\.venv\Scripts\python.exe"
nssm set NestEngine AppParameters "-m uvicorn api.main:app --host 127.0.0.1 --port 8000"
nssm set NestEngine AppDirectory "C:\services\NestEngine"
nssm set NestEngine AppEnvironmentExtra ^
    NEST_INPUTS_DIR=C:\laragon\www\WebErpMesv2\storage\app\nesting-inputs ^
    NEST_JOBS_DIR=C:\services\NestEngine\jobs ^
    NEST_RETENTION_HOURS=24
nssm start NestEngine
```

Sanity check : `curl http://127.0.0.1:8000/healthz` retourne `{"status":"ok"}`.

### Variables `.env` côté Laravel
| Variable | Défaut | Rôle |
|---|---|---|
| `APP_COMMERCIAL` | `false` | Master switch du mode payant (déjà existant, gate global) |
| `NESTENGINE_URL` | *(vide)* | Point d'entrée HTTP du service NestEngine local |
| `NESTENGINE_TIMEOUT` | `120` | Timeout HTTP (s) — un job peut durer 60 s |
| `NESTENGINE_ROTATIONS` | `36` | Nb d'orientations testées (36 = tous les 10°) |
| `NESTENGINE_SPACING` | `5` | Marge entre pièces **et au bord de la tôle** (mm, laser kerf compris ; NestEngine n'a pas de marge de bord séparée). Valeur par défaut du champ « Écart entre pièces » de l'écran (`spacing` de `/nesting/compute`, 0-50, mémorisé par navigateur sous `nesting_spacing`, vide = cette valeur) |
| `NESTENGINE_MAX_SHEETS` | `50` | Plafond de tôles par job |
| `NESTENGINE_INPUTS_DIR` | `storage/app/nesting-inputs` | Dossier de travail partagé Laravel↔NestEngine |

### Retour arrière et diagnostic
- Si NestEngine est injoignable au moment du POST /compute, la route loggue un
  warning et répond 503 : **plus de repli local**, l'utilisateur voit l'erreur.
- Un groupe tôle qui n'a pas pu partir porte `engine_skipped`
  (`no_cad_file` : aucune pièce avec DXF/SVG — les cotes de ligne ne suffisent pas ;
  `files_unreadable` ; `job_failed`) et s'affiche « Non imbriqué » avec la raison.
- Le tableau « Besoin tôles » est alimenté par le nombre de tôles des jobs terminés
  (format = `sheet_format` du job), puis croisé avec le stock comme avant.
- **Périmètre** : commandes lancées (statut 2, + ouvertes si cochée), filtrables par plage sur
  `order_lines.delivery_date` (`delivery_from` / `delivery_to`, facultatifs, raccourcis
  « 2 sem. / 1 mois / 3 mois » = fin seule, retards gardés). Dès qu'une borne est posée, une
  ligne sans date est écartée et comptée (`stats.lines_without_date`).
- Tests : `tests/Feature/NestingComputeTest.php`.
- Le format tôle envoyé à NestEngine est résolu par `resolveSheetFormat()` :
  produit stock exact → même matière → plus grande dispo → 3000×1500 en dernier
  recours. En v2 (chutes), c'est l'entrée `sheet` du stock ; plusieurs formats de
  tôle entière ne sont pas encore proposés.

## Facturation électronique (PDP)

| `NESTENGINE_USE_REMNANTS` | `false` | Chutes de tôle en stock proposées au moteur (job v2) |

### Chutes proposées au moteur (`NESTENGINE_USE_REMNANTS`)
Moteur **inchangé** : l'ERP utilise `POST /v2/jobs` (stock multi-formats, NestEngine ≥ 1.1.0, lu
sur `/version` → `apiVersion` par `NestEngineClient::supportsStockJobs()`).
- Stock d'un groupe = tôle entière (`id` `sheet`, format `resolveSheetFormat()`, qté illimitée) +
  chutes de `App\Services\Stock\NestingRemnantStock::forGroup()` (`R1`, `R2`…, qté = stock), lues
  par `SheetRemnants::available()` sur les articles tôle de même matière et épaisseur (± 0,001).
- **Écartées** : chutes avec un dessin (le moteur n'imbrique que des rectangles ; comptées
  `remnants_with_drawing`), et chutes déjà proposées à un autre groupe du même calcul (même
  matière / épaisseur sur un autre moyen de débit : `remnants_already_offered`, le premier groupe
  les a toutes). Rien n'est réservé.
- Option inactive, aucune chute, ou moteur < 1.1.0 (`remnants_unsupported`) → job v1 inchangé.
- Le groupe porte `engine_api` (v1 | v2) et `remnants` (id, cotes, qté, article, lot, emplacement).
  `engineStatus` relaie `apiVersion`, `stockConsumption` et `placed` par schéma (`placedPerSheet`).
- Front : un fichier v2 = un schéma × `repeat`, `stockId` = tôle ou chute. « Besoin tôles » ne
  compte que les tôles entières ; les chutes utilisées sont affichées à part.
- **Limite du moteur** : il retient pour chaque tôle le format qui place le plus de pièces, donc
  les grandes tôles d'abord ; les chutes ramassent surtout le reliquat (pas de priorité, voulu).
- **« Commencer par les chutes »** (case de la colonne Paramètres, `remnants_first`, mémorisée
  dans le navigateur, affichée seulement avec l'option) : **deux passes**, moteur toujours inchangé.
  1re = job v2 sur les **chutes seules** (`remnants_first` sur le groupe ; pièces, format, réglages
  gardés en cache 24 h, clé `nesting:follow-up:{jobId}`, liés à l'utilisateur). Une fois terminé, le
  front appelle `nesting.engine.follow-up` : instances `unplaced` (`line-12#3`) recomptées par
  référence → job v1 sur la tôle standard pour ce reliquat seulement (aucun si tout est placé).
  Verrou + job gardé en cache : un second appel renvoie le même. 409 tant que la 1re passe tourne,
  404 hors cache ou autre utilisateur. Les fichiers des deux jobs s'affichent sous « 1. Sur chutes »
  / « 2. Reliquat sur tôle standard ».
- Tests : `tests/Feature/NestingRemnantsTest.php`.
Réforme française : réception obligatoire pour toutes les entreprises au **1er septembre 2026**.

### Architecture
Un contrat, plusieurs plateformes. `App\Services\Integrations\Pdp` :
- `Contracts\PdpGateway` — émission et suivi (**obligatoire**)
- `Contracts\PdpInboundGateway` — réception des factures fournisseurs
- `Contracts\PdpCursorSyncGateway` — plateformes sans webhooks, synchro par curseur
- `Contracts\PdpDirectoryGateway` — annuaire : nos lignes de réception, adresses de nos clients
- `Contracts\PdpStatusReportingGateway` — statuts déclarés au fournisseur (obligation acheteur)
- `PdpManager` — registre des drivers, résolu par `config('services.pdp.default')`
- `PdpInvoiceService` / `PdpIncomingInvoiceService` — orchestration agnostique

Seul `PdpGateway` est requis ; les quatre autres sont optionnels et testés par
`instanceof`, ce qui permet à une plateforme pauvre en fonctions de coexister
sans code mort ni méthodes vides.

Les drivers sont enregistrés dans `AppServiceProvider::register()`.

### Drivers
| Driver | Émission | Réception | Suivi | Annuaire | Statuts sortants |
|---|---|---|---|---|---|
| `qonto` | données structurées, Qonto produit le document | non | polling manuel | non | non |
| `superpdp` | **notre** Factur-X déposé tel quel | oui | curseurs + `wem:pdp:sync` | oui | oui |

### Pièges vérifiés en conditions réelles (SUPER PDP, bac à sable)
- **Un « warning » schematron fait rejeter.** `PEPPOL-EN16931-R008` porte le libellé « still status warning » et fait pourtant rejeter la facture en `fr:213` / `REJ_SEMAN`. Règle retenue : tout ce qui rend `is_valid` faux bloque le dépôt.
- **Le rejet arrive des heures après.** Constaté : dépôt à 23h58, `fr:213` à 03h07. Interroger l'API quelques secondes après un dépôt n'apprend rien — seul `wem:pdp:sync` fait foi.
- **Un dépôt accepté n'est pas une facture émise.** `POST /invoices` renvoie 200 et `api:uploaded` même quand le document sera rejeté. Il n'existe aucun signal synchrone.
- **`POST /invoices/convert` est l'outil de diagnostic** : il analyse le document et renvoie l'erreur réelle sans rien déposer, là où `/validation_reports` minimise et où `/invoices` échoue en silence.
- **Le numéro de facture est consommé dès le premier dépôt, même rejeté.** Tout renvoi sous le même numéro est refusé (`fr:213`, code `DOUBLON`). Corriger une facture rejetée impose donc d'en émettre une nouvelle — la carte masque le bouton de dépôt dans ce cas.

### SUPER PDP
API REST `https://api.superpdp.tech/v1.beta/`, OAuth 2.1 `client_credentials`
(access_token 30 min). **Aucun webhook** : la spec OpenAPI n'en déclare pas, la
synchronisation officielle passe par `starting_after_id` sur `/invoices` et
`/invoice_events`, d'où la table `pdp_sync_cursors` et la tâche planifiée.
Le mode bac à sable / production est porté par les identifiants, pas par l'URL.

### Statuts déclarés au fournisseur (obligation de l'acheteur)
Recevoir ne suffit pas : l'acheteur doit renvoyer le cycle de vie du document
(`fr:204` prise en charge, `fr:205` approuvée, `fr:207` litige, `fr:210` refus,
`fr:211` paiement transmis). Ces statuts remontent aussi à l'administration,
qui en déduit l'exigibilité de la TVA sur les prestations de services.

Menu « Déclarer » sur chaque ligne de la boîte de réception →
`PdpIncomingInvoiceService::reportStatus()` → `PdpStatusReportingGateway`.
Un motif est **exigé** sur les statuts défavorables et transmis tel quel au
fournisseur ; un document déposé à la main n'a pas de destinataire et ne
propose pas l'action.

### Réception et rapprochement
Une facture reçue entre dans `pdp_incoming_invoices` (boîte de réception), puis
deux voies :
- **Rapprochement** (voie normale) : l'écran `/purchases/waiting/invoice` est
  ouvert avec `?companies_id=&incoming_id=`, affiche le document du fournisseur
  en regard des réceptions à cocher, signale l'écart de total, et rattache le
  document à la facture d'achat créée.
- **Sans rapprochement** : crée l'en-tête seul, pour les factures sans commande
  ni réception (frais, abonnements).

Les lignes du document reçu **ne sont jamais recopiées** :
`purchase_invoice_lines` ne porte ni libellé ni montant, seulement les clés vers
la ligne de commande et la ligne de réception. C'est ce qui garantit qu'on ne
paie que ce qui a été commandé et reçu ; le document du fournisseur reste une
pièce à confronter, conservée dans `payload`.

### Document
`App\Services\Invoicing\FacturXBuilder` est la source unique du Factur-X
(profil EN 16931, via `horstoeko/zugferd`) : le PDF téléchargé par le client et
celui déposé sur la plateforme sont le même fichier. Il n'écrit rien sur disque.

`assertPartiesAreIdentifiable()` refuse en amont les documents dont les parties
ne sont pas identifiables (SIREN, TVA, adresse, pays, acheminement), avec un message
en français listant tout ce qui manque. Pays : `App\Support\CountryCodes` (table générée
`resources/data/country-names.php`, noms EN/FR/DE/ES/IT + liste de l'écran Société, sans intl) ;
vide = FR, inconnu = refus (avant #1243, tout pays inconnu partait en FR) — sinon l'utilisateur reçoit une règle
schematron après un aller-retour jusqu'à la plateforme.

`config/invoicing.php` porte le contenu **normatif** : mode de facturation
(BT-23) et mentions légales obligatoires (BT-22 : pénalités de retard,
indemnité de recouvrement, escompte). ⚠️ Les textes par défaut sont le régime
légal supplétif : **à aligner sur les CGV de chaque société déployée**, une
facture qui les contredit n'étant pas opposable.

## Ressources humaines

### Soldes de congés
- `leave_types` : nature du congé (CP, RTT, récupération, maladie, événement familial,
  formation, sans solde). `counts_against_balance` distingue ce qui consomme un droit de ce
  qui est seulement tracé (un arrêt maladie est une absence, pas un congé décompté).
- `leave_balances` : **uniquement le crédit** — droit acquis, report N-1, régularisation —
  par (salarié, nature, période de référence). Le débit n'est jamais stocké là : il est
  recalculé depuis `times_absences` par `LeaveBalanceService`, donc les deux ne peuvent pas
  diverger.
- `times_absences.days_count` : coût résolu de la demande, écrit à l'enregistrement par
  `TimesAbsenceObserver` (week-ends et jours fériés déjà retirés selon `absence_type_day` :
  calendaire / ouvrable = lun-sam / ouvré = lun-ven). Évite de dérouler chaque plage de
  dates à la lecture d'un solde.
- Période de référence configurable dans `config/hr.php` (défaut français : 1er juin →
  31 mai ; mettre le mois à 1 pour une année civile). Une absence à cheval sur deux périodes
  est **répartie** entre elles, jamais comptée deux fois.
- Le solde restant déduit les demandes validées **et** les demandes en attente, pour qu'un
  salarié ne puisse pas poser deux fois le même reliquat.
- Écrans : onglet « Soldes de congés » sur la fiche salarié (saisie des droits, RH),
  tableau usine sur `human-resources/leave/balances`, lecture seule sur le profil du salarié.

### Absences — validation
Le circuit existe : `times_absences.statu` vaut 1 = à valider, 2 = validé, 3 = refusé.
**Vue salarié** = onglet « Demande d'absence » du profil (saisie, puis amendement tant que
la demande est en attente — le bouton disparaît une fois traitée). **Vue valideur** = onglet
Absence de l'écran Temps, qui porte le select `statu`.

`AbsenceController` limite la saisie pour autrui et le changement de `statu` aux porteurs de
`human-resources-menu` ; un salarié ne peut amender que sa propre demande tant qu'elle est
en attente. Avant ça la distinction des deux vues était visuelle et non appliquée :
n'importe qui pouvait POSTer `statu=2` sur sa demande, et le solde n'aurait rien voulu dire.

**Notifications** (`App\Services\HumanResources\AbsenceNotifier`, cloche seulement,
`AbsenceRequestNotification`) : une nouvelle demande prévient les RH (`human-resources-menu`
ou rôle Admin) et le responsable `users.supervisor_id` ; un changement de `statu` vers
validé / refusé prévient le salarié. Celui qui agit n'est jamais notifié.

**Validation par le responsable** : `times.absence.decide` (`statu` 2 | 3 seulement, ni dates
ni type) — RH sur toute demande, responsable direct (`users.supervisor_id`) sur une demande
**à valider** d'un autre que lui (`AbsenceController::canDecide`), sinon 403. Carte « Demandes
de mon équipe à valider » de l'onglet Demande d'absence du profil ; la notification d'un
responsable sans droit RH y mène (`#LeaveRequest`). Revenir sur une décision reste aux RH.
Tests : `tests/Feature/HumanResources/AbsenceNotificationTest.php`, `AbsenceSupervisorApprovalTest.php`.

**Capacité du planning** : `ResourceCapacityService` retire les absences **validées** des
postes de main-d'œuvre (`is_labor`, personnes rattachées par `users()`), au prorata des
présents ; demi-journée / deux demi-journées / heures = 0,5 / 1 jour / `hours_count`, au total
de la demande (même lecture que `daysForAbsence`), réparti sur les jours de semaine de la
plage. Vaut pour la maille ressource, l'ordonnancement et l'affectation, et pour la maille
service (`capacityPerDay` de `mapServices` : capacité fixe × part disponible de chaque
ressource ce jour-là, arrêts machine compris ; service sans ressource inchangé).

### Notes de frais — justificatifs et lecture IA
- **Justificatifs dans la GED**, alias `expense-report` (`UserExpenseReport`), **confidentiel**
  comme le dossier salarié (`FileConfidentiality` : salarié de la note + RH). Rôle
  `justificatif` par défaut. Carte « Justificatifs » séparée du formulaire de dépense.
  L'ancien `user_expenses.scan_file` (stockage `expenses/`) reste lu pour l'existant.
- **Accès** : écran, lignes, anciens scans → salarié de la note ou RH
  (`authorizeExpenseReport`) ; valider / retourner une note → RH uniquement.
- **Lecture IA** (`App\Services\HumanResources\ExpenseReceiptReader`, provider actif de
  l'écran IA, appel direct sans outils comme le compte rendu de visite) : **pré-remplit
  le formulaire, n'enregistre rien**. Photo réduite à 1600 px et redressée (EXIF) ; PDF lu
  par Claude seulement (OVH : image uniquement). Montant = TTC, TVA = taux principal.
- `user_expenses.file_id` relie la ligne à son justificatif ; la liste ne propose que les
  justificatifs pas encore saisis. Tests : `tests/Feature/HumanResources/ExpenseReceipt*`.

### Export paie
Il n'existe **pas** de format d'export standard : la DSN est produite par le logiciel de
paie, pas par l'ERP, et chaque éditeur (Silae, Sage, Cegid, Quadra…) importe sa propre
mise en page. `PayrollExportService` produit donc le plus petit dénominateur commun, une
ligne par salarié et par rubrique : matricule, période, code rubrique, quantité, unité.
S'adapter à un éditeur = mapper la colonne `code`, pas réécrire l'export.
- Rubriques émises : une par nature de congé (code = `leave_types.code`, en jours, absences
  **validées uniquement**), `HTRAV` (heures badgées) et `HPROD` (heures sur tâches).
- Une absence à cheval sur deux mois est répartie entre les deux bulletins.
- `users.payroll_number` porte le matricule connu du logiciel de paie ; à défaut l'export
  retombe sur `users.id` et le signale.
- L'écran liste les anomalies à traiter avant transmission (badgeage non refermé, matricule
  absent) et propose CSV ou XLSX via `maatwebsite/excel`, sur le patron de l'export FEC.

### Matrice de polyvalence (QSE)
`osh_formations` tenait déjà un registre de formations par salarié avec date de péremption,
mais `type_of_training` était du texte libre — « CACES 3 » et « Caces 3 » ne se regroupaient
pas. `training_types` fournit le référentiel, `training_type_resource` relie une
habilitation aux ressources sur lesquelles elle est attendue, et `HabilitationService`
calcule l'état par salarié : valide / bientôt échue / périmée / non obtenue / non formé
(fenêtre d'alerte dans `config/hr.php`, 60 jours par défaut). Un renouvellement prime sur la
session périmée ; sans date de fin l'habilitation est à vie.

**L'écran est informatif et ne bloque rien.** `HabilitationService` n'est appelé par aucun
chemin d'affectation, de lancement de tâche ni d'ordonnancement : `taskAlerts()` est calculé
à la demande pour l'écran et se contente de lister les tâches dont l'opérateur n'est pas
couvert. Une habilitation périmée ne doit jamais arrêter une machine — c'est couvert par un
test dédié (`SkillsMatrixTest::a_missing_authorisation_does_not_prevent_assigning_the_task`).

### Badgeuse d'entrée (`/pointage`)
Écran partagé à l'entrée : le salarié choisit son nom puis Entrée / Sortie (`attendances`,
source `public`). **Jamais anonyme** (GHSA-gjf3-jqcj-wpwf) : `auth` + `throttle:30,1`. Le poste
est connecté une fois avec un compte de poste (`workshop-kiosk`, autorisé par
`RestrictWorkshopKiosk`) ; lui et les RH (`human-resources-menu`) listent et pointent pour tous
(`AttendanceController::punchesForEveryone`), tout autre compte pour lui-même seulement (403).
Tests : `tests/Feature/HumanResources/AttendanceKioskTest.php`.

### Temps travaillé — agrégation partagée
`AttendanceAggregator` apparie les événements bruts en temps travaillé, pour les pointages
badgeuse (`attendances`, in/out) comme pour l'activité de production (`task_activities`,
start/end par tâche). L'écran présence et l'export paie s'appuient dessus, donc ils ne
peuvent pas diverger. Un badgeage non refermé, une ouverture en double ou une fermeture
orpheline sont comptés en anomalies plutôt qu'ignorés.

> ⚠️ Corrigé au passage : Carbon 3 renvoie un écart **signé**, et le code d'origine appelait
> `$fin->diffInSeconds($debut)` — l'écran présence cumulait donc des secondes négatives.
> Régression couverte par `AttendanceReportTest`.

## Versions et nommage des releases

Chaque release GitHub porte le nom d'un **papillon de jour menacé**, pris **dans l'ordre**
de la Liste rouge UICN France des papillons de jour de métropole
(https://uicn.fr/wp-content/uploads/2012/03/Liste_rouge_France_Papillons_de_jour_de_metropole.pdf),
en commençant par les plus menacés (RE, CR, EN, VU, puis NT).
- Titre : `vX.Y.Z - Genre espèce` (nom latin seul), ex. `v2.0.1 - Parnassius mnemosyne`.
- Dernier utilisé : *Boloria aquilonaris* (v3.3.1). Suivant : reprendre la liste UICN juste
  après *Boloria aquilonaris*.
- Mettre à jour cette ligne à chaque release, ainsi que `config/app.php` → `version`
  (affichée sur les écrans de connexion).
- Numérotation : correctif seul → Z (2.0.1) ; nouvelles fonctionnalités → Y (2.1.0).
- Note de version en anglais, sur le modèle de v2.0.1 : avertissements de mise à jour
  (migrations, permissions, suppressions) en tête, tableau des avis GHSA, puis nouveautés.

## Dette technique

### 🔴 Exploitation (client 1 en ligne)
- ✅ spatie/laravel-backup en place (`backup:run` / `backup:clean` / `backup:monitor` planifiés)
- Queue worker → Supervisor sur le VPS client : à confirmer + surveiller (jobs en échec,
  `queue:failed` non vide = fonctionnalité silencieusement cassée côté client)
- Vérifier que le cron `schedule:run` tourne bien sur l'instance client (sinon : pas de
  backup, pas de purge RGPD, pas de rapports email auto)
- Restauration de backup jamais testée en réel → à faire une fois sur une copie

### 🔴 Facturation électronique
- **`factory.electronic_address` sans UI** : éditable en base uniquement, contrairement à celui des sociétés clientes
- **`companies.siren` non obligatoire à la saisie** : `FacturXBuilder::assertPartiesAreIdentifiable()` bloque désormais l'émission si SIREN/TVA sont absents ou malformés, mais rien n'empêche encore de créer une société sans ces champs

### 📋 Roadmap

#### Frontend — suite AdminLTE 4
- **Éditeur des modèles d'e-mail** (`admin/templates-index`) : reste une simple zone de texte.
  Les `<x-adminlte-text-editor>` (e-mail, commentaires article / lead / opportunité) utilisent
  Quill 2 (plugin `Quill`, `public/vendor/quill`, chargé par `@section('plugins.Quill', true)`
  sur ces seules vues) ; les `$config` Summernote de ces vues sont ignorés par le composant.
- **Sauvegarde de la disposition du tableau de bord** à revérifier après le passage de
  `react-grid-layout` en 2.3.0 (Dependabot) : l'enregistrement serveur fonctionne, le
  comportement du glisser-redimensionner reste à observer en navigateur.
- **Font Awesome 6 → 7** (non prioritaire) : seule `fa-vector-square`
  (`FileKindResolver::icon()`) disparaît, et la v7 rend toutes les icônes à largeur fixe
  (contrôle visuel). Remplacer `public/vendor/fontawesome-free/{css,webfonts}` par ceux du
  paquet npm, comme pour le passage 5 → 6 (#1189).

#### Administration — écran des droits
- **Page dédiée aux droits, triés par section** (Ventes, Production, Achats, Qualité, Stock,
  Comptabilité, RH, Administration…) : aujourd'hui `admin/factory-roles-permissions` liste les
  45 droits à plat, par ordre de création, dans une fenêtre par rôle. Cible : une matrice
  rôles × droits groupée par section, avec la description (`permissions.descriptions`).
  Section rangée à côté de la description (même fichier de langue ou liste en config), pas en
  base. Un droit inconnu (créé à la main) tombe dans « Autres ».
- Au passage : la liste déroulante « Nouvelle permission » est écrite en dur dans la vue
  (18 droits, il en manque la plupart) ; et l'attribution de rôle sans contrôle de
  `HumanResourcesController@UpdateUser` (voir RH).

#### RH — reste à faire
- **Alerte de péremption des habilitations** : `expiration_date` est affichée sur la matrice
  mais aucune notification n'est déclenchée, alors que le patron existe juste à côté
  (`quality:dispatch-calibration-alerts`)
- **Mapping des codes rubrique paie** par éditeur (Silae, Sage, Cegid…) : l'export sort un
  format neutre, la correspondance des codes reste à faire côté client
- ✅ **Périmètre de droits du module RH** : `human-resources-menu` posé sur toutes les routes RH
  sauf les notes de frais du salarié (GHSA-4fxm-cprv-pjr2). Reste : lignes de frais encore
  modifiables par le salarié sur une note soumise ou approuvée (`storeExpenseUser` / `updateExpenseUser`),
  et `HumanResourcesController@UpdateUser` qui laisse un porteur du droit RH attribuer n'importe quel rôle
- Sélects dynamiques précommande (client/adresse/contact)
- Accessors Eloquent sans cache (formatted_price, TotalTime, Margin)
- Try/catch sans logging
- Tests métier manquants

#### Devis — suite de l'import DPGF
L'import est fait (section « Import DPGF »). Reste :
- **Renvoi du DPGF chiffré au format du maître d'œuvre** (la vraie valeur : l'AO exige son
  fichier, pas notre PDF) : colonne additive nullable `quote_lines.source_ref` (cellule
  d'origine), puis réécriture des PU (et quantités corrigées) dans le classeur d'origine
  sans casser formules ni mise en page. Aucun export XLSX de devis n'existe aujourd'hui.
- **Plus tard** : rapprochement désignation → article / trame avec prix des devis passés,
  classement assisté par IA (`AIGateway`) des structures irrégulières, alerte sur les
  quantités (l'entreprise est responsable de ses quantités dans un DPGF).
- **Contrainte** : sections non imbriquables (pas de parent/niveau sur `quote_lines`) →
  aplatir l'arborescence en sections numérotées + sous-total par lot ; ne pas introduire
  d'imbrication (impact PDF / Factur-X).
- Pour le renvoi : le n° de ligne du fichier (`row` de l'aperçu) et l'onglet sont connus à
  l'import mais **pas gardés** (pas de `source_ref`) ; le classeur est dans la GED du devis.

#### Facturation bâtiment (marchés de travaux)
Besoin identifié sur un prospect (oct. 2026 : cuisines, bâtiment léger, serrurerie / pliage
à façon). À confirmer avant de développer : facture-t-il des marchés (situations) ou de
simples devis / factures ? Rien n'existe aujourd'hui hors ce qui est marqué « existe ».
- **Situations de travaux** (facturation à l'avancement) : facture n = cumul à date
  (% d'avancement par ligne ou montant) − cumul déjà facturé. Pas d'imbrication avec
  `invoiced_remaining_qty` (quantités entières par ligne) : prévoir un avancement par ligne
  de commande et un récapitulatif cumulé sur le PDF (marché, situations antérieures,
  présente situation). Factur-X : facture ordinaire (380) qui porte le montant de la
  période — vérifier le traitement attendu par la PDP.
  **Modèle à étudier : Dolibarr 24** (`compta/facture/class/facture.class.php`, type 5) — cycle
  (`situation_cycle_ref`, `situation_counter`, `situation_final`), ligne liée à celle de la
  situation précédente (`fk_prev_id`), deux modes (% cumulé ou delta de la période,
  `FactureLigne::getSituationRatio()`), avoir sur la situation finale qui rouvre le cycle,
  PDF récapitulatif `pdf_octopus` (`getDataSituation`, `sumSituation`).
- **Acomptes** — **fait** (section « Factures d'acompte »), issue **#558** / discussion
  **#409**. Reste : pourcentage d'acompte par défaut (condition de paiement), blocage du
  lancement tant que l'acompte n'est pas payé, avoir sur une déduction. Sert aussi aux
  situations de travaux.
- **Retenue de garantie** (5 % max, loi 71-584) : déduite du net à payer, sans effet sur
  la base HT ni la TVA ; libération à 1 an (ou caution bancaire qui la remplace). Suivi de
  l'échéance de libération, et prise en compte dans `ReceivablesService` (reste dû hors
  retenue, retenue à échoir séparée), sinon les relances partent sur la retenue.
  Dolibarr : % + date limite + condition de paiement propre à la retenue
  (`getRetainedWarrantyAmount()`), option « sur la situation finale seulement ».
- **Autoliquidation sous-traitance BTP** (art. 283-2 nonies CGI) : **existe en partie** —
  un taux de TVA peut porter la catégorie EN 16931 `AE` et sa mention légale
  (`AccountingVat`). Reste à vérifier le rendu PDF / FEC et la proposer par défaut quand
  la société cliente est donneur d'ordre BTP.
- **TVA réduite rénovation** (10 % / 5,5 %) : les taux se créent déjà ; manque la
  mention / le rattachement de l'attestation client (GED).
- **Prorata / compte prorata** et **révision de prix** (indices BT) : uniquement si le
  prospect le demande, pas en premier lot.
- Lien avec l'**import DPGF** ci-dessus : le DPGF chiffré devient le marché de référence
  des situations.
- Pliage à façon (cornières, couvertines, bavettes) : **ne pas développer de configurateur**,
  intégrer le partenaire **Atoutpli** (import de ses exports → lignes de devis + DXF dans la
  GED). Formats / API à obtenir auprès d'Atoutpli.

#### Stock — suite de la refonte
- **Stock projeté** (courbe temporelle physique + PO en attente − réservations) : algo `projectionForProduct(daysHorizon)`, colonne "Rupture prévue à J+X" sur écran Statut du stock, courbe chart.js sur fiche produit
- ✅ **Bug 3 — CUMP** (corrigé 2026-11-28) : `recalculateAndPersist()` comptait l'entrée déjà écrite
  dans le stock « d'avant » (5 × 100 € sur stock vide → CUMP 50). Désormais stock sans l'entrée
  (`$incomingMoveId`), une somme SQL sous verrou, `createStockMove` en transaction ; stock nul ou
  négatif avant → prix d'entrée (gardé si l'entrée est à 0). Aucune reprise des CUMP existants : le
  stock n'était utilisé par aucun client à cette date.
  Tests : `tests/Feature/Products/StockCumpTest.php`.
- **Bug — sorting TOCTOU** : `StockLocationProductsController::sorting()` fait `canDispatch()` sans lock ni transaction, même schéma que le transfert avant fix (voir commit f29bad10)
- **Bug — transfer.destination race** : `StockService::transfer()` fait un `firstOrCreate` sur la destination sans lock → race possible si deux transferts créent la même paire (stock_locations_id, products_id) simultanément
- **Inventaire physique** : table `inventory_details` créée en 2021, jamais reliée à un contrôleur ni à une UI, `typ_move=1 "Inventories"` jamais émis. À activer complètement (comptage, écarts, régularisation). Modèle : Dolibarr
  `product/inventory` (brouillon → en cours = photo du stock théorique → comptage, scan code-barres →
  enregistré = mouvements d'écart, PMP attendu / réel)
- **Champ `stock_location_products.reserve_qty` mort** : jamais écrit, lu par un paramètre `includeReserve` trompeur de `getCurrentStockMove`. À supprimer (source de vérité = `stock_reservations`) ou à câbler comme cache dénormalisé
- **Allocation BOM automatique** à la clôture de tâche : aujourd'hui `good-qty-stock` doit être appelé manuellement, pas de décrément auto des composants du BOM
- **FIFO/FEFO automatique** sur consommation tâche : `expiration_date` du batch est stockée mais l'allocation dans `TaskStatuController@goodQtyStock` boucle sans tri
- **Quarantaine réception** : `storeFromPurchaseOrder` met directement en stock, pas d'étape "zone d'attente / contrôle qualité" avant validation
- **Alerte réappro auto** : `mini_qty` sert uniquement au coloriage UI, aucun event / notification / mail déclenché quand stock < mini_qty
- **Validation qty négative sur autres flux stock** : `StoreStockMoveRequest` durci (commit f29bad10) mais `UpdateStockMoveRequest` reste à vérifier
- **Pré-affectation de coulée à une tâche** (avant production) : aujourd'hui la coulée n'est connue
  qu'à la consommation (fiche suiveuse = lots déjà sortis). `stock_reservations` ne convient pas :
  quantité seule, recalculée et purgée à chaque mouvement par `StockReservationService`. Cible :
  table additive `task_batch_allocations` (tâche, lot, qté, auteur), plusieurs lots par tâche ;
  disponible d'un lot = solde − affectations des autres tâches ; `goodQtyStock` sort d'abord les
  lots affectés puis le FIFO ; coulée « prévue » imprimée sur la fiche suiveuse (rendu sans
  affectation inchangé). À trancher : qui affecte (magasin / méthodes avec droit dédié, ou
  opérateur), écart de coulée = avertissement ou blocage, articles concernés (`tracability_type = 2`
  ou tout article ayant des lots)

#### Pistes reprises de Dolibarr (analyse de la v24.0.4, 2026-12-18)
Dolibarr est en **GPL-3** : reprendre idées et modèles de données, **jamais copier de code**
(le fichier passerait sous GPL). Situations, retenue de garantie, inventaire et purge RGPD :
notés dans leur section ci-dessus. En plus :
- **Données personnelles vers l'IA masquées puis rétablies** (`ai/class/privacy_guard.class.php`) :
  noms / coordonnées remplacés par des jetons avant l'envoi, remis dans la réponse. Alternative au
  tout ou rien de `ai_settings.allow_personal_data` (dictée de piste, réécriture d'e-mail).
- **Journal inaltérable chaîné** (`blockedlog`) : chaque entrée signée HMAC-SHA256 avec l'empreinte
  de la précédente, marqueur de fin de chaîne contre la suppression ; émission / paiement de facture,
  téléchargement de PDF. Preuve d'intégrité (facturation, conservation ISO 19443) que
  l'activitylog ne donne pas.
- Points où WebErpMes est en avance (ne rien reprendre) : Factur-X / PDP (absent du cœur Dolibarr),
  gamme, planning de charge, pointage atelier, relances par niveaux, acomptes déduits au prorata.

#### Dépendances — montées majeures repoussées
- **spatie/laravel-activitylog 4 → 5** (PR Dependabot #1220 fermée, version 5 ignorée, nov. 2026) :
  à faire à la main dans une branche, jamais par Dependabot. La v5 change le **schéma** (colonne
  `attribute_changes`, `batch_uuid` supprimée) et le contenu de `properties` (seulement les données
  propres, plus `old` / `attributes`) : sans reprise de l'historique existant, `ActivityHistory`,
  le journal qualité, la revue de contrat et l'écran Logs ne liraient plus les entrées passées.
  Aussi : namespaces déplacés (`Models\Concerns\LogsActivity`, `Support\LogOptions`),
  `dontSubmitEmptyLogs()` → `dontLogEmptyChanges()` (15 modèles), clés de config renommées
  (`delete_records_older_than_days` → `clean_after_days`, `ACTIVITY_LOGGER_ENABLED` →
  `ACTIVITYLOG_ENABLED`). Le journal des consultations (`log_name = access`) écrit ses
  propres `properties` (`route`, `ip`) : à garder dans `properties`.

### ⚠️ À vérifier
- ✅ `default(0)` des quantités d'`order_lines` et de `stock_moves.qty`, perdu par
  `2026_04_21_000004` (`->change()` ne reprend pas les modificateurs), rétabli par
  `2026_11_15_000050`. Tout `->change()` doit répéter `default` / `nullable`.
- **Quantités restées en entier** (`delivery_lines.qty`, `purchase_lines.qty / receipt_qty /
  invoiced_qty`, `task_activities.good_qt / bad_qt`, `purchase_receipt_lines.accepted_qty /
  rejected_qty`…) alors que `order_lines.qty` est décimal : MySQL arrondit 2,5 à 3 sans erreur.
  **Laissé en l'état (nov. 2026) : aucun client ne livre en décimal.** Un passage en décimal
  change l'affichage brut des vues Blade et PDF (« 4.000 ») : prévoir le formatage avec.
- password exclu des logs d'activité User
- ✅ rgpd:purge passe par RgpdAnonymizationService avant force-delete (personnes et tiers cités par un enregistrement : section « Conservation des enregistrements »)
- Cache::rememberForever() Status IDs → php artisan cache:clear si renommage

### RGPD — Reste à faire (hors code) — ⚠️ exigible dès maintenant (client en prod)
Modèle fourni : `docs/registre-traitements.md` (registre art. 30 pré-rempli + mentions légales
à compléter) ; page `/rgpd-policy` alignée sur le code (durées réelles, sous-traitants, date de
révision `$revisedAt` à changer à chaque modification). Reste, côté entreprise déployée :
- Compléter et tenir le registre (champs `[à compléter]`)
- Publier les mentions légales (identité, hébergeur, directeur de la publication)
- Durées « suppression par l'entreprise » (prospects 3 ans, RH 5 ans) : **aucune purge
  automatique**, à appliquer à la main ou à automatiser plus tard (modèle : Dolibarr
  `datapolicy`, anonymisation par tâche planifiée des prospects / contacts après un délai réglable)

## Fait ✅

### Sécurité
- Permission de module sur les routes ventes / achats (même faille que GHSA-rqxq-q992-xj2h,
  rapport du 2026-12-02, correctif 3.1.1) : `quotes-menu`, `orders-menu` (+ pré-commandes),
  `order-confirmations-menu`, `deliverys-menu`, `returns-menu`, `invoices-menu` (+ proformas,
  avoirs), `purchases-menu`, et chaque PDF de document. Hors verrou : `invoices.company-ac`
  (sélecteur partagé), `deliverys.json.lines` (`deliverys-menu|returns-menu`), visa documentaire
  (`reception-document-check`). `SalesPurchasesAccessTest` échoue si une route de ces groupes
  n'a pas son droit ; les tests qui n'en traitent pas utilisent `Tests\Support\GrantsModulePermissions`.
  Pas encore couverts : GED et e-mails de ces documents.
- Même faille sur le CRM, la comptabilité et les RH (GHSA-2cj6-8m44-xw88, GHSA-4fxm-cprv-pjr2) :
  `companies-menu` (sociétés, contacts, adresses ; le groupe `companies/contacts` n'avait **aucun**
  middleware en test), `leads-menu`, `opportunities-menu`, `accounting-menu|accounting-manage`,
  `human-resources-menu` (index RH, salariés, fiche salarié, présence, catégories de frais). Partagés :
  `companies.ratings.store` (`companies-menu|purchases-menu`, fiche achat), activités / événements
  commerciaux (`opportunities-menu|companies-menu`, fiche société). Notes de frais ouvertes au salarié
  pour les siennes (`authorizeExpenseReport`), qui ne peut plus les passer qu'en 1-3 (l'approbation
  par `status=5` sur sa propre note était possible). Garde-fou : `CrmAccountingHrAccessTest`.
- Même faille sur les autres modules (GHSA-67wp-xvm6-76r6, corrigé en 3.3.0) :
  `quality-menu` (groupe `quality`, `pdf.nc`), `methods-menu` (vue d'ensemble : `|scheduling-menu`),
  `osh-menu`, `settings-time-menu` (sauf demandes d'absence, contrôlées par `AbsenceController`),
  `scheduling-menu` (planning de charge, Kanban, Gantt, calendriers, jumeau, liste des tâches,
  imbrication ; **pointage et GTD restent ouverts**), `reports-menu`, `documents-menu`,
  `your-company-menu` (énergie). **Gamme** (`task/{id_type}/…`) : middleware `routing.access`
  (`App\Services\Planning\RoutingAccess`) = droit du document de la ligne **et** de la tâche / du
  sous-ensemble visé (remonté jusqu'à sa ligne) ; routes mortes `task.store/update/delete` retirées.
  Sélecteurs d'article `products.json.*` : un des modules qui en ont un. **E-mails** :
  `EmailController::PERMISSIONS` (droit du PDF du document) pour l'écran, l'envoi et l'aperçu, relu
  par `email-logs.file`. **GED** : `FileableRegistry::WRITE_PERMISSIONS` couvre ventes, achats, CRM,
  NC et dérogations (dépôt, remplacement, détachement ; lecture inchangée), `a|b` lu par `userCan()` ;
  `upload-file` / `upload-photo` passent par les mêmes contrôles (`FileUpload::targets()`).
  Recherche de la barre : seulement les modules permis (`SearchController::SOURCES`). Annuaire
  `/users` : rôle exigé, sans téléphone personnel. `production.trace.show` exigeait **aucune session**.
  Fiche suiveuse `print.manufacturing.instruction` volontairement ouverte (document d'atelier).
  Garde-fou : `ModuleRoutesAccessTest`. Restent ouverts : widgets `kpi/*` et `today/*` du tableau de bord.
- Corrigé en 3.3.1 (AKAR-2027-140, AKAR-2027-139, GHSA-vrqv-m529-8mx9, GHSA-jq2h-p989-qjv9) : jeton d'un compte suspendu
  refusé (401) sur toutes les routes `auth:sanctum` (API, MCP, fichiers) par le rappel Sanctum de
  `AppServiceProvider` (`User::isSuspended()`), jeton gardé pour la fin de la suspension ;
  chat des devis (`chats.index` / `chats.store`) sous `quotes-menu`, type en liste blanche
  (`ChatController::DOCUMENTS`), document existant. Tests : `tests/Feature/Security/`.
- Ownership QuoteLine (9 méthodes) + OrderLine (5 méthodes)
- Auth sur composants Livewire (QuotesIndex, OrdersIndex, etc.)
- Route guest NC avec UUID
- $fillable Orders nettoyé
- Champs révision restreints aux rôles admin/manager

### Performance
- whereColumn() sur PurchaseLines
- DB::transaction() sur storeOrder()
- Batch load QuoteLines dans storeOrder()
- Cache::remember() sur 5 requêtes SQL menu
- SelectDataService : 16 méthodes cachées
- Index manquants + invoice_status ajoutés
- OrdersObserver : isDirty() avant Cache::forget()
- Products : Status IDs en rememberForever
- HomeController : eager loading N+1 corrigé
- storeOrder() : batch load avant boucle

### Events & Observers
- ShouldQueue sur tous les listeners
- Events transportent les modèles complets
- broadcastOn() supprimé (channel-name littéral retiré)
- EventServiceProvider nettoyé
- MenuServiceProvider extrait de AppServiceProvider
- Orders::find()->update() → observers déclenchés

### Frontend — Migration React (complète)
- Vite migré (Laravel Mix supprimé)
- Bootstrap/Tailwind conflit résolu (Tailwind supprimé)
- Vue.js entièrement supprimé
- 80+ composants React dans `resources/js/components/`
- Migration Livewire → React :
  - **CRM** : LeadsIndex, OpportunitiesIndex, CompaniesIndex, CompanyForm, CompanyContacts, CompanyAddresses, CompanyTimeline, CompanyDashboard
  - **Devis** : QuotesIndex, QuoteLinesIndex, QuoteLinesPage, QuoteChartsTab
  - **Commandes** : OrdersIndex, OrderLinesIndex, OrderLinesPage
  - **Achats** : PurchasesIndex, PurchaseLinesPage, PurchasesQuotationIndex, PurchasesQuotationShow, PurchasesRequest, PurchaseReceiptIndex, PurchaseReceiptLinesPage, PurchasesWaitingReceipt, PurchasesWaitingInvoice, PurchaseInvoicesIndex
  - **Livraisons** : DeliverysIndex, DeliverysRequest, DeliveryLinesTab
  - **Facturation** : InvoicesIndex, InvoicesRequest, InvoiceExportLines, FecExportLines
  - **Avoirs** : CreditNotesIndex, ReturnsIndex, ReturnShow
  - **Stocks** : StockDetailPage, ProductHistory, ProductsIndex
  - **Tasks** : TasksIndex, TaskManagePage, TaskStatuApp, TaskLines, GtdBoard, TodayView
  - **Atelier** : WorkshopReportsApp (rapports atelier : réalisé pointé, rebuts, charge machine, andon)
  - **Planning** : LoadPlanningIndex, KanbanBoard, KanbanSetting
  - **GMAO** : GmaoDashboard
  - **Qualité** : QualityIndex, NonConformitiesIndex, AuditPlannerApp, InspectionProjectsApp
  - **Dashboard** : HomeDashboard, DashboardGrid + widgets (KPI, OTD, NcStats, MoodTracker, TopClients, SupplierDelay, MonthlyStats, RecentItems, Goal, Announcement, OrdersMonthly, DeliveryBoard, QuoteRate)
  - **Autres** : SerialNumbersIndex, MethodsOverview, EstimatedBudgetsIndex, NestingPage, ConstructionSitePage, GanttChart, DocumentTable, SetupWizard, ProcessDiagramApp, NotificationLinePage, UserProfilePage, UserAutoEmailReportsPage, Whiteboard
  - NikoNiko (MoodTrackerWidget), ChartJS, SerialNumber

### RGPD
- SoftDeletes : companies, contacts, addresses, users
- LogsActivity sur Users et Companies
- RgpdAnonymizationService
- Commandes : rgpd:erase-contact, rgpd:export-contact, rgpd:purge
- Rétention activity_log : par journal (`access` 365 jours, modifications et visas sans limite)
- Purge hebdomadaire automatique
