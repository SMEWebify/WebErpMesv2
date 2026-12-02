# Routes JSON internes — ne pas diffuser

> **Interne, ne pas diffuser.** Ce document liste ce qui ne fait **pas** partie de l'API
> intégrateur (`docs/API.md`) : routes de session consommées par le front, routes Sanctum
> internes (Qonto / PDP), webhooks prestataires, mécanique des webhooks sortants et de la
> description OpenAPI, et le détail technique des routes publiques.
> Il cite des middlewares, guards, journaux et classes : rien de tout cela ne doit partir chez un
> tiers.
>
> Dernière mise à jour : 2026-12-02.

## Sommaire

1. [Carte de l'authentification](#1-carte-de-lauthentification)
2. [Capacités des jetons et lectures](#2-capacités-des-jetons-et-lectures)
3. [Intégrations Qonto et PDP](#3-intégrations-qonto-et-pdp)
4. [Webhooks prestataires et endpoint générique](#4-webhooks-prestataires-et-endpoint-générique)
5. [Webhooks sortants](#5-webhooks-sortants)
6. [Description OpenAPI (Scramble)](#6-description-openapi-scramble)
7. [Routes de session consommées par le front](#7-routes-de-session-consommées-par-le-front)
8. [Notes sur les routes Sanctum documentées pour les tiers](#8-notes-sur-les-routes-sanctum-documentées-pour-les-tiers)
9. [Ce qui a disparu de l'ancienne `docs/API.md`](#9-ce-qui-a-disparu-de-lancienne-docsapimd)

---

## 1. Carte de l'authentification

| Groupe | Où | Authentification | Utilisable par un tiers |
|---|---|---|---|
| `auth:sanctum` | `routes/api.php` | jeton personnel Sanctum (`personal_access_tokens`), créé par `Admin\ApiTokenController::store` pour l'utilisateur choisi, capacités cochées ; middleware `api.ability` (`RequireTokenAbility`) sur chaque route | **oui** (`docs/API.md`), sauf les routes `integrations:manage` (§ 3) |
| sans auth + signature | `routes/api.php` (début) | HMAC / bearer vérifiés par le contrôleur ou par `integration.inbound` | partenaires déclarés seulement |
| `web` (session + CSRF) | `routes/web.php` | session du navigateur | **non**, même quand l'URL contient `/api/` |

L'ancienne garde `api` (driver `token`, colonne `users.api_token` jamais créée) est **supprimée**
depuis le 2026-12-02 (`config/auth.php`), avec le groupe `auth:api` : ses lectures sont passées
sous Sanctum (§ 2) ; la route `/api/user`, `POST /api/companies` et les déclarations `apiResource`
sans méthode ont disparu.

Toutes les routes de `routes/api.php` passent par le groupe `api` du Kernel (`throttle:api` +
`SubstituteBindings`), limiteur `api` = 60/min **par jeton** (clé `token:{id}`), sinon par
utilisateur, sinon par IP (`RouteServiceProvider::configureRateLimiting`). Pas
d'`EnsureFrontendRequestsAreStateful` : un cookie de session n'authentifie pas une route Sanctum.
CORS : `config/cors.php`, origines de `CORS_ALLOWED_ORIGINS` (vide par défaut, liste séparée par
des virgules ; ex. l'application de chiffrage en ligne `https://nest4quote.com`). `allowed_headers`
= `Content-Type`, `Authorization`, `Accept`, `X-Requested-With`, `X-CSRF-TOKEN`,
`Idempotency-Key` ; `exposed_headers` = `X-RateLimit-Limit`, `X-RateLimit-Remaining`,
`Retry-After`, `Idempotent-Replayed` ; `supports_credentials` faux.

Jetons expirés supprimés par `sanctum:prune-expired --hours=168` (`api_tokens.prune_after_hours`),
planifié chaque jour à 03h30 (`routes/console.php`). Écran : `admin.api-tokens.*`
(`Admin\ApiTokenController`, `components/ApiTokensPage.jsx`) ; création / révocation tracées
(`api_token_created` / `api_token_revoked`).

Les URL de `routes/web.php` sont sous le groupe de locale (`routes/web.php:29`) :
`/{langue}/…` (`/fr/kpi/otd`, `/en/production/Task/Statu/Api/12`…).

---

## 2. Capacités des jetons et lectures

`config/api_tokens.php` : capacité → permission métier, drapeau `legacy` (jeton `*` d'avant
dispensé de la permission sur les routes historiques ; `api.ability:{capacité},strict` sur une
route récente qui partage la capacité). `UpsertQuoteRequest` / `UpsertProductRequest::authorize()`
appellent `RequireTokenAbility::allows()`.

| Capacité | Permission | `legacy` | Présentée aux tiers |
|---|---|---|---|
| `clients:read` | `companies-menu` | oui (`GET /clients` ; `,strict` sur `/companies`) | oui |
| `quotes:write` | `quotes-menu` | oui | oui |
| `products:write` | `products-edit` | oui | oui |
| `files:read`, `files:write` | — (droits par entité : `FileApiController`, `FilePolicy`) | non | oui |
| `leads:inbound` | `leads-menu` | oui | oui |
| `prospects:write` | `companies-menu` | non | oui |
| `nests:write`, `remnants:read` | `stock-lot-serial-management` | non | oui |
| `stock:read` | `stock-lot-serial-management` | oui (`n2p/sheet-lots` ; `,strict` sur `/stock`) | oui |
| `products:read` | `products-menu` | non | oui |
| `quotes:read` | `quotes-menu` | non | oui |
| `orders:read` | `orders-menu` | non | oui |
| `tasks:read` | `scheduling-menu` | non | oui |
| `deliveries:read` | `deliverys-menu` | non | oui |
| `invoices:read` | `invoices-menu` | non | oui |
| `energy:write` | `methods-menu` | non | oui |
| `integrations:manage` | `your-company-menu` | non | **non** (§ 3) |

Une capacité inconnue posée sur une route répond 500 (`Unknown API ability`) ;
`ApiRouteAbilitiesTest` l'empêche (§ 6).

Lectures (`Api\Concerns\ListsForApi` : `cursorPaginate`, tri par id, `per_page` ≤ 100,
`updated_since` sur `updated_at`, filtres d'égalité déclarés par contrôleur) :

| URL | Contrôleur | Capacité | Filtres |
|---|---|---|---|
| `/api/companies`, `/{company}` | `CompanyController@index/show` | `clients:read,strict` | `code`, `statu_customer`, `statu_supplier`, `search` |
| `/api/product`, `/{product}` | `ProductController@index/show` | `products:read` | `code`, `methods_families_id` |
| `/api/quote`, `/{quote}` | `QuoteController@index/show` | `quotes:read` | `code`, `companies_id`, `statu`, `system`, `external_id` |
| `/api/order`, `/{order}` | `OrderController` | `orders:read` | `code`, `companies_id`, `statu`, `quotes_id` |
| `/api/exports/sales-orders` | `ExportSalesOrderController` | `orders:read` | `ExportSalesOrderRequest` (inchangé) |
| `/api/tasks`, `/{task}` | `TaskController` | `tasks:read` | `order_lines_id`, `quote_lines_id`, `status_id`, `methods_services_id` |
| `/api/deliveries`, `/{delivery}` | `DeliveryController` | `deliveries:read` | `code`, `companies_id`, `order_id`, `statu` |
| `/api/invoices`, `/{invoice}` | `InvoiceController` | `invoices:read` | `code`, `companies_id`, `order_id`, `statu`, `invoice_type` |
| `/api/stock` | `StockController` | `stock:read,strict` | `product_code`, `products_id`, `stock_locations_id` |
| `/api/energy-consumptions` (GET, POST) | `EnergyConsumptionController` | `energy:write` | `methods_ressource_id` (GET paginé) |

Champs volontairement absents : commentaires internes des BL et factures, coût moyen du stock.
`TaskResource` garde `unit_cost` / `unit_price` (gamme) ; `QuoteResource` garde le détail et les
opérations sur `show`. Totaux de facture recalculés depuis les lignes (`InvoiceResource`, pas
`InvoiceCalculatorService`).

---

## 3. Intégrations Qonto et PDP

L'écran d'administration et la fiche facture n'utilisent **pas** les routes `/api/…` : ils
passent par des routes de session.

| Usage réel (session) | Route |
|---|---|
| Écran Qonto | `admin.integrations.qonto.*` (préfixe `/{langue}/admin/integrations/qonto`) : index, connect, sync, settings, disconnect, `reviews/{id}/resolve` |
| Callback OAuth Qonto | `admin.integrations.qonto.callback` (sans auth, `state` en cache) — c'est le `redirect_uri` envoyé par `QontoSettingsController` |
| Dépôt / suivi d'une facture sur la PDP active | `invoices.pdp.submit`, `invoices.pdp.poll` |
| Annuaire PDP d'une société | `companies.pdp.lookup` |

Doublons sous Sanctum, capacité **`integrations:manage`** (permission `your-company-menu`,
jamais à donner à un intégrateur) :

- `/api/integrations/qonto/` : `status`, `connect`, `clients/sync`, `clients/reconcile`,
  `clients/{wemClientId}/push`, `clients/{reviewId}/resolve`, `settings`, `disconnect`,
  `invoices/{invoiceId}/submit`, `invoices/{invoiceId}/poll` (`QontoIntegrationController`).
- `/api/integrations/pdp/` : `status`, `invoices/{invoiceId}/submit`,
  `invoices/{invoiceId}/poll` (`PdpIntegrationController`, factures types 1 et 4, résolues par
  `auth()->id()`).
- `GET /api/integrations/qonto/callback` est hors auth, mais n'est le `redirect_uri` que de
  `QontoIntegrationController::connect`.

Détails de l'intégration : `docs/integration-qonto.md`.

---

## 4. Webhooks prestataires et endpoint générique

| Méthode | URL | Contrôle | Throttle | Réponses |
|---|---|---|---|---|
| POST | `/api/integrations/qonto/webhook/invoice` | HMAC-SHA256 hex du corps brut, en-tête `Qonto-SHA256-Signature`, secret `QONTO_WEBHOOK_SECRET` (`QontoGateway`) | limiteur `api` seul | 401 signature, 200 acquitté, 500 → Qonto réessaie. Inerte (Qonto ne publie pas d'événement `client_invoice.*`) |
| POST | `/api/integrations/esignature/webhook` | HMAC DocuSign Connect si une clé HMAC est saisie, vérifié par le driver ; l'enveloppe est toujours relue par l'API DocuSign (`ESignatureWebhookController`) | `throttle:120,1` | 404 non configuré, 401 signature, 200 (y compris enveloppe inconnue), 500 → DocuSign réessaie |
| POST | `/api/integrations/{system_code}/inbound` | middleware `integration.inbound` (`VerifyIntegrationInbound`) | `throttle:120,1` | décrit pour les tiers dans `docs/API.md` § 10 |

`VerifyIntegrationInbound` : endpoint `integration_endpoints` (`system_code`, direction
`inbound`) ; `auth_method` `none` | `bearer` | `hmac` | `bearer_hmac` ; en-têtes
`timestamp_header` / `hmac_header` (défauts `X-Timestamp` / `X-Signature-256`, endpoint N2P
seedé avec `X-N2P-Timestamp` / `X-N2P-Signature-256`) ; tolérance `timestamp_tolerance_s`
(300). Rejets journalisés (`Integration inbound rejected`). Dispatch par
`IntegrationDispatcher::dispatchInbound` (dédoublonnage `integration_deliveries.event_id`,
verrou, transaction) vers `config('integrations.handlers')`. Erreurs du dispatch journalisées
dans le canal `n2p` avec un `correlation_id`.

Réglage : écran `admin.integrations.endpoints.*` (`routes/web.php:1200-1212`), carte « Tester
depuis le partenaire (curl) » sur la fiche d'un endpoint entrant. Contrats d'événements :
`docs/pointage-scan.md` (`task.*`), `docs/n2p-integration.md` (`stock.consumed`,
`nest.updated`).

> Écart relevé : la carte curl annonce `200 {"status":"ignored","reason":"event_type_not_subscribed"}`
> pour un `ping`. Le code renvoie `202` avec cette raison quand l'endpoint filtre ses
> événements, et `200` avec `"error": "no_handler"` quand il les accepte tous
> (`IntegrationInboundController::handle`).

---

## 5. Webhooks sortants

Décrits pour les tiers dans `docs/API.md` § 12. Mécanique :

- **Événements** : `config('integrations.webhooks.events')` (`quote.created|updated|accepted`,
  `order.created|updated`, `delivery.created`, `invoice.created|paid`), émis par
  `App\Observers\WebhookObserver` (branché dans `AppServiceProvider` sur `Quotes`, `Orders`,
  `Deliverys`, `Invoices` ; trames de devis ignorées ; `accepted` = `statu` passé à 3, `paid` =
  `statu` passé à 5). Une écriture de masse (`Model::where()->update()`) n'émet rien.
- **Abonnés** (`App\Services\Integrations\Webhooks\WebhookDispatcher`) : endpoints
  `integration_endpoints` actifs, `direction = outbound`, `url` renseignée, `system_code` hors
  `integrations.webhooks.reserved_systems` (`n2p` : le MES ne reçoit que les envois de
  `N2PClient`), événement coché ou `*`. Liste en cache 5 min (`webhooks.subscriptions`), vidée à
  l'enregistrement d'un endpoint. Aucun abonné = aucune ligne écrite.
- **Livraison** : après commit, une ligne `integration_deliveries` par endpoint (`direction` out,
  `event_id` UUID propre, `error = queued`) puis job `App\Jobs\SendWebhook` (file : **le worker
  doit tourner**). Corps = `WebhookDispatcher::envelope()` (`event_id`, `event_type`,
  `occurred_at`, `data`). En-têtes `X-Event-Id`, `X-Event-Type` ; HMAC-SHA256 hex de
  `{timestamp}.{corps}` dans `hmac_header` / `timestamp_header` (défauts `X-Signature-256` /
  `X-Timestamp`) **seulement si `hmac_secret` est saisi** ; `Authorization: Bearer` si
  `auth_method` vaut `bearer` ou `bearer_hmac`. Délai 15 s, `verify_ssl` de l'endpoint.
- **Réessais** : `tries = 1` côté file ; chaque échec incrémente `integration_deliveries.attempts`
  (migration `2026_12_02_000020`) et remet le job en file tant que `attempts ≤ retry_max` (5 par
  défaut), délai `retry_backoff[attempts-1]` en secondes (`IntegrationEndpoint::DEFAULT_RETRY_BACKOFF`
  = 60, 300, 900, 1800, 3600) : 1 envoi + 5 réessais par défaut.
- **Relance manuelle** : bouton du journal de l'endpoint,
  `admin.integrations.endpoints.deliveries.replay` (`IntegrationEndpointController::replay`) :
  livraison sortante non livrée d'un endpoint non réservé, `attempts` remis à 0, même `event_id`.
  Refusée pour le MES.
- `data` : `id`, `code`, `label`, `statu`, `companies_id`, `customer_reference`, `updated_at`, plus
  `external_system` / `external_id` (devis), `quotes_id` (commande), `order_id` (BL, facture),
  `invoice_type` (facture) et `api_url` (route de lecture `api.*.show`).
- Rétention : `wem:integrations:prune-deliveries [--dry-run]` (`PruneIntegrationDeliveries`,
  planifiée chaque jour à 03h40) supprime les lignes plus vieilles que
  `integrations.delivery_retention_days` (30), entrées et sorties. Le dédoublonnage des événements
  reçus s'appuie sur ce journal : un événement rejoué au-delà serait retraité.
- Tests : `tests/Feature/Api/WebhookTest.php`.

---

## 6. Description OpenAPI (Scramble)

`docs/openapi.json` (OpenAPI 3.1) est produit par `dedoc/scramble` (`require-dev` : absent d'une
installation `composer install --no-dev`, donc jamais en production). Configuration :
`config/scramble.php` (`api_path` `api`, `exclude` `api/integrations` : ni Qonto, ni PDP, ni
DocuSign, ni l'endpoint entrant signé, décrit à la main dans `docs/API.md` § 10) et
`AppServiceProvider` sous `class_exists` (routes `auth:sanctum` seulement, sécurité Bearer).

- **Après tout changement de l'API** : `php artisan scramble:export` (en local, PHP 8.4), puis
  commiter `docs/openapi.json`. Page locale `/docs/api` (middleware `RestrictedDocsAccess`).
- `tests/Feature/Api/ApiRouteAbilitiesTest.php` : chaque route au jeton a une capacité connue et
  décrite en FR / EN, refuse capacité ou droit absents (routes sans paramètre), et figure dans
  `docs/openapi.json` (sinon : régénérer).

---

## 7. Routes de session consommées par le front

Middlewares habituels : `auth`, `verified`, `has.role`, `check.factory` (+ permission du
module). Session et CSRF (`X-CSRF-TOKEN`). Liste non exhaustive : chaque écran React a ses
routes `*.json.*` ; seules celles que l'ancienne doc présentait comme API sont reprises.

### KPI des widgets (`routes/web.php:97-119`, `Api\KpiController`)

Préfixe `/{langue}/kpi`, middlewares `auth`, `verified`, `has.role`, `check.factory`.

| Méthode | URL | Paramètres |
|---|---|---|
| GET | `/quotes/rate` | `year`, `company_id` |
| GET | `/orders/monthly` | `year` ; achats et objectifs à `null` sans `purchases-menu` |
| GET | `/delivery/board` | |
| GET | `/recent/orders`, `/recent/quotes` | `limit` (5 par défaut, 20 max) |
| GET | `/recent/invoices`, `/recent/deliveries`, `/recent/purchases` | `limit` (8 par défaut, 20 max) |
| GET | `/top-clients`, `/nc-stats`, `/supplier-delays`, `/otd` | |
| GET | `/invoice-reminders`, `/non-quality-cost`, `/subcontracting` | |
| GET | `/my-tasks`, `/my-quotes`, `/my-leads`, `/absences-to-validate` | |
| GET, POST | `/mood` | POST : `mood` |

### Écran tâche / MES (`routes/web.php:1140-1158`, `Api\TaskStatuController`)

Préfixe `/{langue}/production/Task/Statu/Api`, middlewares `auth`, `verified`, `has.role`,
`check.factory`, `check.task.status`.

| Méthode | URL |
|---|---|
| GET | `/resolve` |
| GET | `/{id}` |
| POST | `/{id}/start`, `/{id}/pause`, `/{id}/finish` |
| POST | `/{id}/good-qty`, `/{id}/good-qty-stock`, `/{id}/bad-qty` |
| PUT | `/{id}/date`, `/{id}/resource` |
| POST | `/{id}/nc` |
| POST, DELETE | `/{id}/release` (`permission:task-release`) |
| GET | `/{id}/inspection` ; POST `/{id}/inspection/measure`, `/{id}/inspection/close`, `/{id}/inspection/measures/{measure}/nc` (`InspectionDossierController`) |

Le pointage par scan (`/{langue}/workshop/Scan`, `workshop.scan.store`, `throttle:120,1`) est
décrit dans `docs/pointage-scan.md`.

### Tableaux blancs (`routes/web.php:157-170`)

URL `/{langue}/api/collaboration/whiteboards…` **malgré le préfixe `api`** : routes web, session.
`ApiWhiteboardController` (index, store, show, update), `WhiteboardSnapshotController` (index,
store), `WhiteboardFileController` (index, store). Consommées par `components/Whiteboard.jsx`.

### GED

Le front utilise `files.json.*` ; les routes Sanctum `/api/files/json/*` appellent le même
contrôleur (`FileApiController`) mais n'en reprennent que cinq (list, download, store, patch,
delete) : ni `replace`, ni `versions`, ni `office-edit`, ni `thumbnail`, ni `preview`.

---

## 8. Notes sur les routes Sanctum documentées pour les tiers

À connaître côté équipe, non écrit (ou écrit sans le détail technique) dans `docs/API.md` :

- `QuoteController` écrit chaque payload dans le canal `quote_import` (images base64 remplacées
  par leur taille), `ProductController` dans `product_import` (code, libellé et **liste** des
  champs reçus seulement, plus leur contenu).
- `PUT /api/quote` : refusé (409) sur trame ou statut 3-6 ; `statu` limité à 1 / 2 ;
  `"lines": []` exige `replace_lines`. `quotes.code` **n'a pas** d'index unique : un doublon est
  accepté.
- `POST /api/quote` : `Idempotency-Key` (`EnsureIdempotency`, cache 24 h, verrou), référence
  `external_system` / `external_id` (index unique `quotes_external_ref_unique`).
- `PUT /api/product` : `sold` / `purchased` / `tracability_type` absents remis à 1, poste /
  famille / unité absents remis aux défauts (`ProductController::resolveReferences`).
- Vignettes de devis écrites dans `public/images/quote-lines` (hors GED).
- `GET /api/n2p/sheet-lots/{ref}/stock` : n'expose que les mouvements `typ_move` 3, 5, 12, 14
  d'un article dont le poste est de type 3 (tôle) ; `aggregate_qty` = stock de la ligne de
  stock, pas du lot.
- Écran des jetons (`admin.api-tokens.*`) : tout porteur de `your-company-menu` voit et révoque
  tous les jetons, et en crée pour n'importe quel utilisateur.

---

## 9. Ce qui a disparu de l'ancienne `docs/API.md`

L'ancienne version (dernière mise à jour 2026-05-04) présentait comme API :

- `/api/kpi/*`, `/api/production/Task/Statu/Api/*`, `/api/collaboration/whiteboards*` : ce sont
  des routes **web** (§ 7), sans le préfixe `/api` pour les deux premières.
- `/api/inspection-projects/{id}`, `/api/inspection-sessions/{id}`, `/api/inspection-measures`,
  `/api/inspection-nonconformities` : **n'existent plus** (ancien écran d'inspection supprimé,
  remplacé par les plans de contrôle ; la saisie passe par `/{langue}/production/Task/Statu/Api/{id}/inspection*`).
- Les lectures `GET /api/companies`, `/api/quote`, `/api/order`, `/api/product`, `/api/tasks`,
  `/api/exports/sales-orders`, `/api/energy-consumptions` : sous l'ancienne garde `api`,
  inutilisables jusqu'au 2026-12-02, désormais sous Sanctum (§ 2). `POST /api/companies` supprimé
  (remplacé par `POST /api/prospects`).
- Erreurs factuelles corrigées : `tracability_type` vaut 1 = sans traçabilité, 2 = lot,
  3 = numéro de série (l'ancienne doc disait 1 = lot) ; les réponses devis et article sont
  enveloppées dans `data`.
