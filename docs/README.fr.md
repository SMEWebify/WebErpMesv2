# ΣEM - L'ERP/MES dédié à la Tolerie & Mécanique Industrielle 🏭

<p align="center">
  <a href="https://github.com/SMEWebify/WebErpMesv2/blob/WEM-2.0/README.md">English</a> •
  <a href="https://github.com/SMEWebify/WebErpMesv2/blob/WEM-2.0/docs/README.fr.md">Français</a>
</p>

<p align="center">
  <a href="https://github.com/SMEWebify/WebErpMesv2/stargazers"><img src="https://img.shields.io/github/stars/SMEWebify/WebErpMesv2?style=social" alt="Stars"></a>
  <a href="https://github.com/SMEWebify/WebErpMesv2/network/members"><img src="https://img.shields.io/github/forks/SMEWebify/WebErpMesv2?style=social" alt="Forks"></a>
  <a href="https://github.com/SMEWebify/WebErpMesv2/issues"><img src="https://img.shields.io/github/issues/SMEWebify/WebErpMesv2" alt="Issues"></a>
  <a href="https://github.com/SMEWebify/WebErpMesv2/blob/WEM-2.0/LICENSE"><img src="https://img.shields.io/github/license/SMEWebify/WebErpMesv2" alt="License"></a>
</p>

<p align="center">
  🌐 <b><a href="https://nest2prod-erp.com/">nest2prod-erp.com</a></b> — offre hébergée, support et démo par Nest2Prod
</p>

![image](https://github.com/SMEWebify/WebErpMesv2/assets/75578469/bcc022c1-465e-44fb-a7ce-011f9096eba7)

## 🎯 Pourquoi ΣEM pour votre atelier ?

Conçu **par des professionnels de la tolerie et mécanique, pour des professionnels**, ΣEM répond aux défis spécifiques de votre métier :

### 🔧 Votre activité
- **Tolerie industrielle** : pliage, découpe laser/plasma, poinçonnage, soudure
- **Mécanique de précision** : tournage, fraisage, rectification
- **Fabrication de moules** : conception, usinage, ajustage
- **Sous-traitance industrielle** : gestion multi-clients, séries variées

### 💡 Vos problématiques quotidiennes résolues

| Problème | Solution ΣEM |
|----------|-------------|
| 📋 **Devis complexes** avec nombreuses opérations | Nomenclatures (BOM) détaillées, gammes d'usinage, calcul automatique temps/coûts |
| ⏱️ **Suivi production** en temps réel impossible | Tableau de bord live, pointage atelier, avancement par OF |
| 📦 **Gestion matières premières** (tôles, barres, tubes) | Stock par dimensions, traçabilité matière, propositions de réapprovisionnement |
| 🔄 **Planification atelier** chaotique | Ordonnancement au plus tôt à capacité finie, gestion priorités, charge machines |
| 📊 **Rentabilité par projet** floue | Suivi coûts réels vs prévisionnels, analyse marges par commande |
| 🚚 **Traçabilité client/fournisseur** limitée | Historique complet, documents attachés, notes techniques |

## ✨ Fonctionnalités métier spécialisées

### 🏭 Module Production (MES)
- **Gammes d'usinage** : définir les opérations (découpe, pliage, soudure, usinage...)
- **Nomenclatures (BOM)** : matières premières, composants, sous-ensembles
- **Planning atelier** : ordonnancement au plus tôt à capacité finie, délais inter-opérations
  (réglage global ou par couple d'opérations, en heures atelier), charge par machine/poste
- **Ordres de fabrication** : génération automatique depuis devis
- **Pointage production** : suivi temps réel par opération
- **Contrôle qualité** : fiches de contrôle, non-conformités

### 🛠️ Outillage
- **Conception de poinçon de presse plieuse** : profil paramétrique ou bibliothèque constructeur,
  simulation de la pièce pliée, export PDF, catalogue d'outillage consultable
- **Configurateur d'outil de tournage** (ISO 5608 / 6261 / 1832) : code assemblé pas à pas,
  contrôle porte-outil ↔ plaquette, création optionnelle de l'article de stock associé
- **Stock des outils** : chaque outil peut être relié à l'article qui porte sa quantité et son mini

### 📋 Gestion Commerciale
- **Devis détaillés** : lignes multiples, options, variantes
- **Calcul coûts** : matière + main d'œuvre + sous-traitance
- **Suivi affaires** : du lead jusqu'à la livraison
- **Accusés de réception de commande** (ARC) envoyés au client
- **Gestion multi-devises** et multi-langues
- **Historique client** : toutes les commandes en un clin d'œil

### 📦 Stocks & Approvisionnement
- **Gestion par dimensions** : Tôle 2000x1000x3mm, Tube Ø50x3...
- **Traçabilité** : lots, numéros de série, certificats matière attachés aux documents
- **Mouvements stocks** : entrées, sorties, transferts, coût unitaire moyen pondéré (CUMP)
- **Inventaire physique** : comptage guidé, bilan valorisé, table des écarts
- **Réapprovisionnement** : mini + besoins réservés − stock − en commande, une commande d'achat
  brouillon par fournisseur
- **Fournisseurs** : tarifs, délais, évaluation

### 💰 Comptabilité & Facturation
- **Facturation** : factures, avoirs, retours
- **TVA** : gestion multi-taux
- **Paiements** : suivi des règlements
- **Analytique** : rentabilité par projet, client, période
- **Emails** : SMTP configurable depuis l'application, journal des envois, PDF joint automatiquement

### 👥 Ressources humaines
- **Soldes de congés** par salarié, nature de congé et période de référence (CP, RTT, récupération...)
- **Demandes d'absence** avec circuit de validation
- **Export paie** (CSV / XLSX) : absences, heures badgées et heures de production par salarié,
  dans un format neutre que tout logiciel de paie peut reprendre
- **Matrice de polyvalence** : habilitations par salarié et par machine, avec suivi des péremptions
- **Dossier salarié** : documents confidentiels (contrat, bulletins, attestations) réservés au
  salarié et aux RH

### 🗂️ Gestion documentaire avec visionneuses CAO intégrées
- **Pièces jointes unifiées** : produits, devis, commandes, bons de livraison, factures,
  achats, non-conformités, mouvements de stock, sociétés et opportunités partagent le même
  espace de fichiers
- **Stockage privé** : les fichiers sont hors de la racine web et servis par des routes authentifiées
- **Visionneuses chargées à la demande** (ouvrir un PDF ne télécharge pas le moteur 3D) :
  - **Maillages 3D** : STL, OBJ, PLY, 3MF, glTF (three.js)
  - **CAO 3D** : STEP, IGES, BREP via OpenCascade compilé en WebAssembly — aucun convertisseur serveur
  - **CAO 2D** : DXF, plus PDF, images et tableurs

### 🔧 Maintenance (GMAO) & atelier
- **Plans de maintenance et ordres de travail** par machine
- **Alertes Andon** : escalade temps réel depuis l'atelier
- **Rapports atelier** : temps pointé vs estimé, rebuts, charge machine
- **Tableaux Kanban et GTD**, diagramme de Gantt, planning de charge
- **Imbrication (nesting)** : écran de préparation par moyen de débit, matière et épaisseur — calcul d'imbrication disponible dans la version commerciale
- **Suivi des présences** et de la consommation énergétique

### ✅ Qualité, QHSE & conformité
- **Non-conformités**, plans de contrôle (bullage des plans), contrôle en fabrication et rapports premier article, planificateur d'audits, AMDEC
- **Étalonnage des appareils de contrôle** avec alertes automatiques
- **QHSE** : incidents, risques, formations, conformités réglementaires
- **RGPD** : suppressions logiques, journal d'activité, service d'anonymisation, export et
  effacement des données, purge hebdomadaire automatique, demandes en self-service

### 🔌 Intégrations & automatisation
- **Facturation électronique** (réforme 2026) : génération Factur-X / EN 16931, passerelle PDP
  avec drivers SUPER PDP et Qonto — émission et suivi du cycle de vie, boîte de réception des
  factures fournisseurs rapprochées des réceptions, statuts déclarés au fournisseur, annuaire
- **Export FEC** pour la comptabilité française
- **Nest2Prod** : envoi des commandes et synchronisation du stock tôles
- **Import d'utilisateurs LDAP / Active Directory**
- **API REST** (Laravel Sanctum) pour les logiciels tiers : jetons créés pour un utilisateur,
  avec des capacités restreintes et une date d'expiration, écriture sûre des devis (référence
  externe, `Idempotency-Key`), lectures paginées par curseur avec `updated_since`, webhooks
  sortants signés (devis, commandes, BL, factures) — guide dans [docs/API.md](API.md),
  description OpenAPI dans [docs/openapi.json](openapi.json)
- **Assistant IA intégré**
- **Sauvegardes automatiques** (spatie/laravel-backup) et supervision **Laravel Pulse**


## 💼 Cas d'usage sectoriels

### Exemple 1 : Atelier de tolerie fine
**Contexte** : 15 personnes, pliage + découpe laser + soudure

**Utilisation ΣEM** :
- Devis avec gammes détaillées (laser → ébavurage → pliage → soudure)
- Planification sur 3 plieuses et 2 lasers
- Gestion stock tôles par format et épaisseur
- Suivi temps réel des OF en cours

**Objectif** : planifier plus vite, réduire les stocks dormants

### Exemple 2 : Mécanique de précision
**Contexte** : Sous-traitance automobile, séries moyennes

**Utilisation ΣEM** :
- Nomenclatures avec matières premières certifiées
- Gammes d'usinage (tournage → fraisage → traitement thermique → rectif)
- Contrôle qualité intégré (fiches de contrôle par OF)
- Traçabilité complète matière → pièce finie

**Objectif** : des enregistrements de traçabilité prêts pour un audit ISO 9001

### Exemple 3 : Fabricant de moules
**Contexte** : Moules injection plastique, projets complexes

**Utilisation ΣEM** :
- Devis multi-phases (étude, ébauche, finition, essais)
- Gestion sous-traitance (traitements thermiques, polissage)
- Suivi rentabilité projet en temps réel
- Documentation technique centralisée

**Objectif** : meilleure maîtrise des coûts, délais respectés


## 🎬 Voir ΣEM en action

### 📺 Démo
**[Demander une démo sur nest2prod-erp.com](https://nest2prod-erp.com/)** — ou l'installer en local en quelques minutes (voir [Installation rapide](#-installation-rapide) ci-dessous).

### 🎥 Vidéo de présentation

https://github.com/user-attachments/assets/200e1322-ae60-4270-aa9c-0a28e5ca737a

<img width="1877" height="831" alt="image" src="https://github.com/user-attachments/assets/21b92345-46ad-4af2-9f3a-b38d601eb091" />


## 🚀 Installation rapide

### Option 1 : Docker (Recommandé) 🐳

Démarrage en **3 minutes** :

```bash
git clone https://github.com/SMEWebify/WebErpMesv2.git
cd WebErpMesv2
docker compose up --build
```

➡️ Accédez à http://localhost:45060

### Option 2 : Installation locale 💻

```bash
# Cloner et configurer
git clone https://github.com/SMEWebify/WebErpMesv2.git
cd WebErpMesv2
cp .env.example .env

# Installer les dépendances
composer install
npm install

# Configurer l'application
php artisan key:generate
php artisan migrate --seed

# Lancer
npm run dev
php artisan serve
```

➡️ Accédez à http://localhost:8000

> 📚 **Guides détaillés** : 
> - [Development setup](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-dev))
> - [Production deployment](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-production))

### ⚙️ Configuration après installation

**Important** : avant d'ajouter des lignes à un devis, configurez :

1. **TVA par défaut** : allez dans **Comptabilité → TVA** et marquez un taux par défaut
2. **Unité par défaut** : allez dans **Méthodes → Unités** et marquez une unité par défaut

Sans ces réglages, impossible d'ajouter des lignes aux devis.

<img width="831" alt="Configuration screenshot" src="https://github.com/user-attachments/assets/f527881c-a7c4-460a-9b06-f647c91402d8" />

## 🏗️ Architecture technique

### Stack technologique moderne
```
WebErpMesv2/
├── app/
│   ├── Http/Controllers/    # Contrôleurs web et API (devis, production, CRM)
│   ├── Models/              # Entités métier (commandes, produits, stocks)
│   └── Services/            # Logique métier (stock, fichiers, intégrations, RGPD)
├── database/
│   └── migrations/          # Database schemas (BOMs, routings, stock movements)
├── resources/
│   ├── js/                  # Composants React
│   └── views/               # Templates Blade
├── tests/                   # Test suite
└── docker/                  # Docker configuration
```

**Technologies clés** :
- **Backend** : Laravel 13, PHP 8.4+
- **Frontend** : React 19 (composants riches), Blade (layout/shell), Alpine.js (micro-interactions)
- **Bundler** : Vite
- **Interface** : AdminLTE 4 / Bootstrap 5.3 — modes clair, sombre et « pro », 18 habillages et une couleur principale au choix de chaque utilisateur (Profil → Apparence)
- **Base de données** : MySQL/PostgreSQL
- **Cache & files d'attente** : Redis
- **Temps réel** : Laravel Echo
- **Visionneuses 2D/3D** : three.js, occt-import-js (OpenCascade WASM), dxf-parser
- **DevOps** : Docker, Nginx

> Livewire et Vue.js ont été supprimés : les écrans riches sont des composants React montés
> depuis des vues Blade servant de coquille.

### 🧪 Tests

Lancer toute la suite de tests :

```bash
php artisan test
```

Lancer des tests ciblés :

```bash
php artisan test --filter TestName
```

## 🛠️ Custom Artisan Commands (Commandes Artisan spécifiques)

These commands are defined in this repository and complement the default Laravel tooling.

| Command | Description | Example |
| --- | --- | --- |
| `php artisan wem:diagnostics` | Vérifie les prérequis de l'environnement (version PHP, extensions, clé applicative, permissions cache/storage, Redis, base, diffusion). | `php artisan wem:diagnostics` |
| `php artisan wem:files:import` | Migration unique des pièces jointes historiques de `public/` vers le stockage privé. `--dry-run`, `--skip-move`. | `php artisan wem:files:import --dry-run` |
| `php artisan wem:n2p:push-order {orderId} {--sync}` | Pousse une commande vers Nest2Prod (`--sync` contourne la file d'attente). `--open [--dry-run] [--force]` renvoie toutes les commandes déjà envoyées et non entièrement livrées. | `php artisan wem:n2p:push-order 123 --sync` |
| `php artisan wem:n2p:sync-sheet-stock` | Rejoue les réceptions de tôles vers Nest2Prod (rattrapage ou mise en service). `--days=30`, `--sync`. | `php artisan wem:n2p:sync-sheet-stock --days=7` |
| `php artisan wem:esign:sync` | Relit les enveloppes DocuSign en attente (devis, dérogations) : range le document signé et met la fiche à jour. | `php artisan wem:esign:sync` |
| `php artisan wem:sharepoint:sync` | Met en file la copie SharePoint des fichiers de la GED pas encore recopiés. `--failed`, `--dry-run`. | `php artisan wem:sharepoint:sync --dry-run` |
| `php artisan wem:nest2bend:refresh` | Relit l'état de l'abonnement NEST2BEND (carte Intégrations, boutons « Simuler »). | `php artisan wem:nest2bend:refresh` |
| `php artisan wem:pdp:sync` | Facturation électronique : statuts des factures émises et réception des factures fournisseurs (indispensable pour les plateformes sans webhooks). `--tenant=`, `--events`, `--inbound`. | `php artisan wem:pdp:sync --inbound` |
| `php artisan wem:pdp:directory` | Annuaire : liste/ouvre/ferme notre ligne de réception, cherche l'adresse de facturation d'un client par SIREN ou raison sociale. `--open=`, `--date=`, `--close=`, `--lookup=`, `--search=`. | `php artisan wem:pdp:directory --lookup=123456789` |
| `php artisan wem:pdp:seed-sandbox` | **Dev uniquement.** Écrit l'identité bac à sable SUPER PDP (écrase l'identité de la société). `--force`. | `php artisan wem:pdp:seed-sandbox` |
| `php artisan hr:recompute-absence-days` | Recalcule le coût en jours de toutes les demandes d'absence (après migration des soldes ou changement des jours fériés). `--dry-run`. | `php artisan hr:recompute-absence-days --dry-run` |
| `php artisan preorders:scan-output` | Scanne le dossier de sortie et importe les CSV comme pré-commandes. `--path=`, `--pattern=`, `--done-path=`. | `php artisan preorders:scan-output` |
| `php artisan stock:recalculate-cump` | Recalcule tout l'historique du CUMP pour chaque emplacement produit. `--dry-run`. | `php artisan stock:recalculate-cump --dry-run` |
| `php artisan stock:rebuild-reservations` | Reconstruit les réservations de stock des composants achetés. `--product=`. | `php artisan stock:rebuild-reservations` |
| `php artisan quality:dispatch-calibration-alerts` | Notifie les responsables des appareils de contrôle à étalonner. | `php artisan quality:dispatch-calibration-alerts` |
| `php artisan gmao:generate-work-orders` | Crée les ordres de travail préventifs des plans de maintenance arrivés à échéance (génération automatique cochée). `--dry-run`. | `php artisan gmao:generate-work-orders --dry-run` |
| `php artisan wem:orders:backfill-promised-dates` | **Une fois après déploiement.** Renseigne la date promise des lignes de commande existantes. `--dry-run`. | `php artisan wem:orders:backfill-promised-dates --dry-run` |
| `php artisan wem:orders:calculated-price-lines` | **Lecture seule.** Liste les lignes de commande encore en prix calculé. `--all`. | `php artisan wem:orders:calculated-price-lines` |
| `php artisan wem:purchases:backfill-line-totals` | **Une fois après déploiement.** Recalcule les totaux enregistrés des lignes d'achat. `--dry-run`. | `php artisan wem:purchases:backfill-line-totals --dry-run` |
| `php artisan wem:purchases:fix-swapped-contacts` | **Une fois après déploiement.** Remet contact et adresse à leur place sur les commandes d'achat et demandes de prix qui les inversaient. `--dry-run`. | `php artisan wem:purchases:fix-swapped-contacts --dry-run` |
| `php artisan emails:send-auto-reports` | Envoie les rapports email automatiques selon les préférences utilisateur. | `php artisan emails:send-auto-reports` |
| `php artisan ldap:import-users` | Importe les utilisateurs LDAP dans la base Laravel. | `php artisan ldap:import-users` |
| `php artisan rgpd:export-contact {id}` | Exporte au format JSON toutes les données détenues sur un contact (art. 20 RGPD). | `php artisan rgpd:export-contact 42` |
| `php artisan rgpd:erase-contact {id}` | Traite une demande d'effacement RGPD pour un contact B2B. | `php artisan rgpd:erase-contact 42` |
| `php artisan rgpd:purge` | Purge les données personnelles au-delà de leur durée de conservation. Une personne ou un tiers cité par un visa, un document ou le journal est anonymisé et conservé. | `php artisan rgpd:purge` |
| `php artisan wem:activitylog:clean` | Purge le journal d'activité selon la durée de chaque journal (consultations 365 j, modifications et visas sans limite par défaut). `--dry-run`. | `php artisan wem:activitylog:clean --dry-run` |
| `php artisan wem:nesting:seed-svg` | Attache des vecteurs d'imbrication de démonstration aux lignes de commande. `--count=`, `--force`. | `php artisan wem:nesting:seed-svg` |
| `php artisan loadtest:seed` | Génère un jeu de données réaliste pour les tests de charge. `--scale=`. | `php artisan loadtest:seed --scale=0.5` |

### ⏱️ Tâches planifiées & file d'attente

Le planificateur (`routes/console.php`) déclenche les sauvegardes quotidiennes (`backup:run`,
`backup:clean`, `backup:monitor`), la synchronisation de facturation électronique et celle des
signatures électroniques toutes les 15 minutes (`wem:pdp:sync`, `wem:esign:sync`), les ordres
de travail préventifs de la GMAO (`gmao:generate-work-orders`, 06h00), la relecture de
l'abonnement NEST2BEND (`wem:nest2bend:refresh`, 05h40) et la suppression des jetons d'API
expirés depuis une semaine (`sanctum:prune-expired`, 03h30) et la purge du journal des échanges
d'intégration (`wem:integrations:prune-deliveries`, 03h40, 30 jours) chaque jour, la purge RGPD
hebdomadaire (`rgpd:purge`) et le nettoyage mensuel du journal d'activité
(`wem:activitylog:clean`, voir `docs/conservation-enregistrements.md`). À déclarer une fois sur le serveur :

```
* * * * * php /chemin/vers/artisan schedule:run >> /dev/null 2>&1
```

Sous Windows, lancer `php artisan schedule:run` chaque minute depuis le Planificateur de tâches,
et faire tourner le worker de file d'attente comme service (NSSM par exemple).

Un worker de file d'attente est nécessaire pour les traitements asynchrones (emails,
intégrations, webhooks sortants, exports) :

```bash
php artisan queue:work redis --sleep=3 --tries=3
```

> Note : ne pas exécuter `php artisan route:cache` — la locale est figée au moment de la mise
> en cache, ce qui casse les routes localisées.

Les pages web d'autres sites qui appellent l'API depuis le navigateur doivent figurer dans
`CORS_ALLOWED_ORIGINS` (origines séparées par des virgules, vide par défaut). Les appels de
serveur à serveur ne sont pas concernés.

## 🤝 Contribuer au projet

ΣEM est **open source** ! Votre expertise métier est précieuse.

### 🌟 Comment aider ?

**Développeurs** :
- Corriger des bugs → [`good first issue`](https://github.com/SMEWebify/WebErpMesv2/labels/good%20first%20issue)
- Ajouter des fonctionnalités → voir [Roadmap](../ROADMAP.md)
- Améliorer la documentation → [Contributing Guide](../CONTRIBUTING.md)

**Professionnels du secteur** :
- Tester et donner du feedback
- Proposer des améliorations métier
- Partager vos cas d'usage
- Traduire l'interface

### Development Workflow

```bash
# Fork the repository and clone it
git clone https://github.com/YOUR_USERNAME/WebErpMesv2.git

# Create a feature branch
git checkout -b feature/amazing-feature

# Make your changes and commit
git commit -m "Add amazing feature"

# Push and create a Pull Request
git push origin feature/amazing-feature
```

## 👥 Contributeurs

Merci à tous ceux qui font vivre ce projet !

<table>
  <tr>
    <td align="center">
      <a href="https://github.com/SMEWebify">
        <img src="https://github.com/SMEWebify.png" width="100px;" alt="SMEWebify"/>
        <br />
        <sub><b>SMEWebify</b></sub>
      </a>
      <br />
      <sub>Creator & Lead Maintainer</sub>
      <br />
      <sub>1,225+ commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/sunxiaoguang">
        <img src="https://github.com/sunxiaoguang.png" width="100px;" alt="sunxiaoguang"/>
        <br />
        <sub><b>sunxiaoguang</b></sub>
      </a>
      <br />
      <sub>Core Contributor</sub>
      <br />
      <sub>11 commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/saosangmo">
        <img src="https://github.com/saosangmo.png" width="100px;" alt="saosangmo"/>
        <br />
        <sub><b>saosangmo</b></sub>
      </a>
      <br />
      <sub>Active Contributor</sub>
      <br />
      <sub>8 commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/RobertoBochet">
        <img src="https://github.com/RobertoBochet.png" width="100px;" alt="RobertoBochet"/>
        <br />
        <sub><b>RobertoBochet</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>3 commits</sub>
    </td>
  </tr>
  <tr>
    <td align="center">
      <a href="https://github.com/globalcitizen">
        <img src="https://github.com/globalcitizen.png" width="100px;" alt="globalcitizen"/>
        <br />
        <sub><b>globalcitizen</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>1 commit</sub>
    </td>
    <td align="center">
      <a href="https://github.com/nedlir">
        <img src="https://github.com/nedlir.png" width="100px;" alt="nedlir"/>
        <br />
        <sub><b>nedlir</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
    </td>
    <td align="center">
      <a href="https://github.com/amir13861010">
        <img src="https://github.com/amir13861010.png" width="100px;" alt="amir13861010"/>
        <br />
        <sub><b>amir13861010</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>1 commit</sub>
    </td>
    <td align="center">
      <a href="https://github.com/Lumpe1975">
        <img src="https://github.com/Lumpe1975.png" width="100px;" alt="Lumpe1975"/>
        <br />
        <sub><b>Lumpe1975</b></sub>
      </a>
      <br />
      <sub>Contributor</sub>
      <br />
      <sub>7 commits</sub>
    </td>
    <td align="center">
      <a href="https://github.com/SMEWebify/WebErpMesv2/graphs/contributors">
        <img src="https://via.placeholder.com/100x100/4a5568/ffffff?text=%2B1" width="100px;" alt="More contributors"/>
        <br />
        <sub><b>+1 more</b></sub>
      </a>
      <br />
      <sub><a href="https://github.com/SMEWebify/WebErpMesv2/graphs/contributors">See all →</a></sub>
    </td>
  </tr>
</table>

### Want to be featured here?

Check our [Contributing Guide](../CONTRIBUTING.md) and make your first contribution!

### 🛡️ Chercheurs en sécurité

Merci aux chercheurs qui ont signalé des vulnérabilités de manière responsable. Chaque signalement a rendu ΣEM plus sûr pour tous les ateliers qui l'utilisent.

| Chercheur | Avis de sécurité |
|---|---|
| [@redhotchilihacker1](https://github.com/redhotchilihacker1) | [GHSA-cqq2-7c22-p2gg](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-cqq2-7c22-p2gg), [GHSA-cvm4-63hj-966j](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-cvm4-63hj-966j), [GHSA-8fp9-7236-m69r](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-8fp9-7236-m69r), [GHSA-fp5p-mpqh-7fvx](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-fp5p-mpqh-7fvx), [GHSA-rqxq-q992-xj2h](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-rqxq-q992-xj2h) |
| [@DifficultSnow](https://github.com/DifficultSnow) | [GHSA-c2xh-26jp-56fx](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-c2xh-26jp-56fx) |
| [@sec-reex](https://github.com/sec-reex) | [GHSA-5x85-8gmm-7v5w](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-5x85-8gmm-7v5w) |
| [@germadarangalvarez-ops](https://github.com/germadarangalvarez-ops) | [GHSA-chhq-7p67-2ff9](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-chhq-7p67-2ff9) (CVE-2026-49827) |
| [@nedlir](https://github.com/nedlir) | [GHSA-pp68-5pc2-hv7w](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-pp68-5pc2-hv7w) (CVE-2026-22788), [GHSA-64rv-f829-x6m4](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-64rv-f829-x6m4) (CVE-2026-22789) |
| [@Lumpe1975](https://github.com/Lumpe1975) | [GHSA-9r9x-268j-qjwv](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-9r9x-268j-qjwv), [GHSA-4424-c6rm-xgq2](https://github.com/SMEWebify/WebErpMesv2/security/advisories/GHSA-4424-c6rm-xgq2) |

Vous avez trouvé une vulnérabilité ? Merci de la signaler en privé, voir [SECURITY.md](../SECURITY.md).


## 📊 Project Stats

- ⭐ **220+** Stars
- 🍴 **99** Forks
- 👥 **8+** Active Contributors
- 📝 **2 600+** Commits
- 🎉 **26** Releases (dernière : v3.0.0)
- 🧪 **240+** fichiers de tests PHPUnit et **60+** fichiers de tests Vitest
- 📦 **Open Source** sous licence LGPL v3

## 📚 Documentation

- 📖 [User Guide](https://github.com/SMEWebify/WebErpMesv2/wiki)
- 🔧 [Development Setup](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-dev))
- 🚀 [Production Deployment](https://github.com/SMEWebify/WebErpMesv2/wiki/Installation-Steps-(for-production))
- 🏗️ [Architecture Overview](../ARCHITECTURE.md)
- 🤝 [Contributing Guide](../CONTRIBUTING.md)
- 🔒 [Security Policy](../SECURITY.md)

## 🗺️ Roadmap

Consultez la [roadmap](../ROADMAP.md) pour voir ce qui arrive et comment aider !

**Priorités actuelles :**
- 🧪 Amélioration de la couverture de tests (règles métier backend avec PHPUnit, écrans React avec Vitest)
- 📚 Documentation complète de l'API ([docs/API.md](API.md))
- 📦 Stock : courbe de stock projeté, notifications de stock bas
- 🐳 Déploiement Docker multi-clients (1 conteneur + 1 base par client)

## 💬 Support & Communauté

- 💭 [Discussions GitHub](https://github.com/SMEWebify/WebErpMesv2/discussions) - Questions, idées, retours
- 🐛 [Issue Tracker](https://github.com/SMEWebify/WebErpMesv2/issues) - Bugs et demandes de fonctionnalités
- 📧 [Email](mailto:contact@nest2prod.com) - Support direct
- 🌐 [nest2prod-erp.com](https://nest2prod-erp.com/) - Offre hébergée, support et démo

## 📄 Licence

Depuis la **v2.2.0**, le projet est sous licence **GNU LGPL v3 ou ultérieure** - Voir [LICENSE](../LICENSE), [COPYING](../COPYING) et [NOTICE](../NOTICE).
Les versions jusqu'à la v2.1.0 ont été publiées sous licence MIT et le restent.
Le nom et les logos Nest2Prod sont des marques et ne sont pas couverts par la licence du code - Voir [TRADEMARKS.md](../TRADEMARKS.md).

Vous êtes libre de :
- ✅ L'utiliser commercialement, en interne comme pour vos clients
- ✅ Modifier le code
- ✅ Le distribuer, à condition de fournir le code source de vos modifications du code lui-même
- ✅ Développer des extensions séparées sous la licence de votre choix

## 🙏 Remerciements

Merci à :
- Tous nos [contributeurs](https://github.com/SMEWebify/WebErpMesv2/graphs/contributors)
- Les ateliers qui testent et donnent leur feedback
- Les communautés Laravel et React
- Tous ceux qui ont ⭐ starred le projet

---

## 🏭 Développé pour l'industrie, par l'industrie

ΣEM est né de l'expérience terrain en tolerie industrielle. Chaque fonctionnalité répond à un besoin réel d'atelier.

**Vous êtes tôlier, mécanicien, usineur ?**  
Votre retour est précieux pour améliorer l'outil → [Contactez-nous](mailto:contact@nest2prod.com)

**Vous êtes développeur passionné d'industrie ?**  
Rejoignez-nous → [Guide de contribution](../CONTRIBUTING.md)

---

<p align="center">
  <b>Fait avec ❤️ pour les professionnels de la tolerie et de la mécanique</b>
  <br />
  <br />
  <a href="https://github.com/SMEWebify/WebErpMesv2/stargazers">⭐ Star le projet</a> •
  <a href="https://github.com/SMEWebify/WebErpMesv2/fork">🍴 Fork</a> •
  <a href="../CONTRIBUTING.md">🤝 Contribuer</a> •
  <a href="https://nest2prod-erp.com/">🌐 nest2prod-erp.com</a>
</p>
