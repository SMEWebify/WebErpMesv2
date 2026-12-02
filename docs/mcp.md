# Nest2Prod ERP — Connecteur IA (MCP)

Brancher un assistant d'IA (Claude Desktop, Claude Code ou tout autre client compatible
[Model Context Protocol](https://modelcontextprotocol.io)) sur **son** instance de l'ERP, en
**lecture seule**, avec les droits d'un utilisateur de l'ERP.

> Dernière mise à jour : 2026-12-02.

## Ce que fait le connecteur

L'assistant de l'utilisateur interroge l'ERP en langage naturel (« quelles factures sont en
retard chez ce client ? », « combien de commandes livrées ce trimestre ? ») et peut croiser la
réponse avec ses autres sources (e-mails, fichiers, agenda…).

- **Lecture seule** : aucun outil ne crée, ne modifie ni ne supprime quoi que ce soit.
- **Droits de l'utilisateur du jeton** : un outil n'est proposé que si cet utilisateur a le menu
  correspondant dans l'ERP. Par exemple, sans le menu Factures, l'outil des factures n'existe pas
  pour lui.
- **Outils** : ceux de l'assistant intégré à l'ERP.

| Outil | Contenu | Menu exigé |
|---|---|---|
| `search_orders` | Commandes clients (client, code, statut) | Commandes |
| `search_quotes` | Devis (client, code, statut) | Devis |
| `search_invoices` | Factures, impayées ou non | Factures |
| `check_stock` | Stock d'un article | Articles |
| `get_purchasing` | Achats (selon la version installée) | Achats |
| `get_daily_journal` | Journal du jour (commandes, livraisons, réceptions) | Selon la section |
| `query` | Requête d'analyse (filtres, totaux, regroupements) sur une liste fermée de tables | Selon la table |

  `query` ne reçoit jamais de SQL : il compose une requête à partir d'une liste blanche de tables
  et de colonnes. Il renvoie 500 lignes au plus par appel. Les tables des salariés, des
  utilisateurs, des réglages d'intégration et des jetons n'en font pas partie.
- **Données personnelles** : les noms des contacts ne sont transmis que si l'entreprise a autorisé
  l'envoi de données personnelles à l'IA (Votre société → Intégrations → IA). Prix d'achat et
  remises sont transmis comme à l'écran.

> ⚠️ Les réponses partent vers le fournisseur d'IA choisi par l'utilisateur (Anthropic, OpenAI…),
> **pas** vers celui réglé dans l'ERP. C'est à l'entreprise de décider qui peut recevoir un jeton
> `mcp:read`.

## Mise en place

### 1. Prérequis côté serveur

- Instance accessible en **HTTPS** (les clients MCP refusent en général une adresse HTTP).
- Le serveur web doit transmettre l'en-tête `Authorization` à PHP. C'est le cas avec le
  `.htaccess` fourni (Apache) et avec la configuration Nginx du projet.
- Connecteur actif : `MCP_ERP_ENABLED=true` dans le `.env` (valeur par défaut).

### 2. Créer le jeton

Dans **Votre société → Tokens API** :

1. Choisir l'**utilisateur** au nom duquel l'assistant lira l'ERP. Ses menus déterminent les
   outils disponibles. Un compte dédié, avec les seuls menus utiles, est conseillé.
2. Cocher **uniquement** la capacité « Connecteur IA (MCP), lecture seule » (`mcp:read`).
3. Choisir une durée, créer, et copier le jeton (il n'est affiché qu'une fois).

Un jeton « toutes capacités » (`*`, créé avant les capacités) est **refusé** : l'accès d'un
assistant d'IA aux données doit être donné exprès.

### 3. Brancher le client

Adresse du connecteur : `https://<instance>/mcp/erp` (sans préfixe de langue ni `/api`).

**Claude Code** (ligne de commande) :

```bash
claude mcp add --transport http erp https://erp.example.com/mcp/erp \
  --header "Authorization: Bearer 12|k3Jf9sQe7XyZ0aBcDeFgHiJkLmNoPqRsTuVwXyZ1"
```

**Claude Desktop** : passe par la passerelle `mcp-remote`, qui demande **Node.js** sur le poste.
Dans `claude_desktop_config.json` (menu Paramètres → Développeur → Modifier la configuration) :

```json
{
  "mcpServers": {
    "erp": {
      "command": "npx",
      "args": [
        "-y", "mcp-remote", "https://erp.example.com/mcp/erp",
        "--header", "Authorization:${ERP_AUTH}"
      ],
      "env": { "ERP_AUTH": "Bearer 12|k3Jf9sQe7XyZ0aBcDeFgHiJkLmNoPqRsTuVwXyZ1" }
    }
  }
}
```

Le jeton est passé par la variable `ERP_AUTH` : sous Windows, une espace dans les arguments casse
l'en-tête. Redémarrer Claude Desktop après la modification.

**Autre client** : transport « Streamable HTTP », méthode `POST`, en-tête
`Authorization: Bearer <jeton>`.

### IA installée chez l'entreprise (rien ne sort du réseau)

Avec un modèle qui tourne sur une machine de l'entreprise (par exemple via
[Ollama](https://ollama.com)), les réponses de l'ERP ne quittent pas le réseau. Il faut un client
de conversation qui parle MCP et accepte un en-tête :

- **LM Studio** : fichier `mcp.json` (onglet Programme → Installer → Modifier `mcp.json`) :

  ```json
  {
    "mcpServers": {
      "erp": {
        "url": "https://erp.example.com/mcp/erp",
        "headers": { "Authorization": "Bearer 12|k3Jf9sQe7XyZ0aBcDeFgHiJkLmNoPqRsTuVwXyZ1" }
      }
    }
  }
  ```

- **Open WebUI** (avec Ollama) : Réglages → Outils externes → ajouter un serveur MCP
  (Streamable HTTP), adresse `https://erp.example.com/mcp/erp`, authentification Bearer avec le jeton.

> ⚠️ Écrans et versions de ces logiciels susceptibles d'avoir changé : à vérifier sur la version
> installée. Choisir un modèle qui **sait appeler des outils** (qwen2.5, llama3.1, mistral-nemo…)
> et une machine équipée d'une carte graphique : un petit modèle sur un poste ordinaire répond
> lentement et choisit mal ses outils. Faire un essai sur la démo avant de le proposer.

Pour l'assistant **intégré** à l'ERP (sans client MCP), le même modèle local se choisit dans
Votre société → Intégrations → IA, fournisseur « Ollama ».

## Limites et refus

| Situation | Réponse |
|---|---|
| Sans jeton, jeton expiré ou révoqué | `401` |
| Jeton sans `mcp:read`, jeton `*`, session de navigateur | `403` |
| Plus de `MCP_RATE_PER_MINUTE` appels par minute (30 par défaut) pour un même jeton | `429` |
| Outil non proposé à l'utilisateur | Erreur JSON-RPC `Tool [...] not found.` |
| Requête SQL trop longue (`MCP_QUERY_TIMEOUT_MS`, 5 000 ms, MySQL / MariaDB) ou erreur de la base | Message générique, détail dans le journal de l'ERP |

## Suivi

Chaque appel est enregistré : outil, paramètres (tronqués), nombre de lignes, durée, statut,
jeton, utilisateur et adresse IP. Les refus de capacité (`403`) et les dépassements de limite
(`429`) le sont aussi ; un jeton inconnu ou expiré (`401`) est refusé avant d'atteindre le
connecteur et n'y figure pas.
L'écran **Votre société → Connecteur IA (MCP)** permet de le consulter (droit « Journal des
consultations »). Les lignes sont conservées 365 jours, puis supprimées par la purge
hebdomadaire `rgpd:purge`.

Couper l'accès : révoquer le jeton (effet immédiat), ou `MCP_ERP_ENABLED=false` pour toute
l'instance (puis `php artisan config:cache`).
