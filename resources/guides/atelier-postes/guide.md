---
title: "La tablette d'atelier : poste, réception, documents, découpe, NC"
summary: Les écrans tablette de l'atelier en dehors de l'écran de suivi d'une opération — la file d'une machine, la réception d'une livraison fournisseur et sa mise en stock avec la coulée, les fiches suiveuses et bons d'envoi, la non-conformité au poste, la déclaration d'une découpe de tôle et l'écran de scan.
category: Production
order: 11
duration: 20
icon: fas fa-tablet-alt
updated: 2026-12-04
---

**Objectif** : faire à l'atelier, sur une tablette, ce qui demandait un passage au bureau :
voir le travail d'une machine, recevoir une livraison, ouvrir un document, signaler un défaut,
déclarer une découpe.

**Pour qui** : les **opérateurs**, les **magasiniers** et le **chef d'atelier** qui installe
les tablettes (sections 1 et 9).

## Avant de commencer {#avant-de-commencer}

- L'**écran de suivi d'une opération** (Play, Pause, Fin, pièces bonnes et rebuts, sortie de
  matière) est expliqué dans le guide « Atelier et production » : ce guide ne le reprend pas.
- Les **machines** (ressources) doivent être créées et rattachées à leur poste de charge
  (guide « Les Méthodes, le dictionnaire de l'atelier »).
- La **réception** suppose des commandes d'achat passées (guide « De la demande de prix à la facture fournisseur »).
- La tuile **Déclarer une découpe** n'apparaît qu'avec la permission « stock-cut-declare »
  (rôle Admin par défaut, à donner aux opérateurs qui découpent).

## Vue d'ensemble {#vue-densemble}

```steps
Ouvrir l'accueil atelier
Choisir son poste
Recevoir une livraison
Ranger en stock
Ouvrir un document
Signaler un défaut
Déclarer une découpe
Scanner
```

---

## 1. L'accueil atelier {#accueil-atelier}

Ouvrez l'adresse de votre instance suivie de **/workshop** sur la tablette, et mettez-la en
favori. L'écran est fait pour le doigt : de grandes tuiles, sans menu latéral.

![Accueil atelier](img/01-accueil-tuiles.png)

1. **Scanner** : l'écran de scan des fiches suiveuses (section 8).
2. **Poste** : les opérations de la machine (section 2).
3. **Réception** : recevoir une livraison fournisseur (sections 3 et 4).
4. **Documents** : fiches suiveuses et bons d'envoi en sous-traitance (section 5).
5. **Déclarer une découpe** : tôle ou chute utilisée, chutes rendues (section 7).

Les autres tuiles (liste des tâches, déclaration de production, stocks, rapports, Andon) sont
présentées dans le guide « Atelier et production ».

---

## 2. L'écran Poste : la file d'une machine {#ecran-poste}

Une tablette fixée sur une machine affiche le travail de **cette machine**, sans recherche.

**La première fois**, la tuile **Poste** demande « Quel est ce poste ? ». Touchez la machine.

![Choix du poste](img/02-poste-choix.png)

1. La machine de cette tablette.

Le choix est **gardé par la tablette** : ensuite, la tuile Poste ouvre directement sa file.

![File du poste](img/03-poste-file.png)

1. L'opération **en cours** vient en premier, avec le nom de l'opérateur qui l'a démarrée.
2. Les suivantes, marquées **À suivre**, dans l'ordre du planning (date de début, puis date
   de fin). Une date dépassée passe en rouge avec « En retard ».
3. **Changer de poste** : pour rattacher la tablette à une autre machine.

Chaque carte montre la pièce, la commande, les **pièces bonnes sur la quantité à faire** et
l'échéance. Touchez une carte pour ouvrir l'écran de suivi de l'opération.

> 💡 Les opérations **sans machine affectée** de ce poste de charge apparaissent aussi : elles
> attendent la première machine libre.

> 💡 La file se met à jour **toute seule, chaque minute**. Seules les opérations des
> commandes ouvertes, en cours ou livrées en partie s'y trouvent.

---

## 3. Recevoir une livraison fournisseur {#reception}

À l'arrivée du camion, le magasinier enregistre la réception sans aller au bureau.

**Étape 1 : le fournisseur.** Tuile **Réception** : l'écran liste les fournisseurs qui ont
des lignes de commande d'achat encore à recevoir.

![Choix du fournisseur](img/04-reception-fournisseur.png)

1. Touchez le **fournisseur** qui livre (le badge compte ses lignes à recevoir).
2. **Réceptions à ranger** : les réceptions des 30 derniers jours dont un article attend
   encore sa mise en stock (section 4).

**Étape 2 : ce qui est arrivé.**

![Lignes reçues et bon de livraison](img/05-reception-lignes.png)

1. **Cochez** chaque ligne arrivée (« Tout cocher » pour toute la livraison).
2. Saisissez le **N° du bon de livraison** du fournisseur.
3. **Photo du bon de livraison** : la tablette ouvre l'appareil photo (ou acceptez un PDF).
   Facultatif ; la photo est rangée avec la réception.
4. Cliquez sur **« Réceptionner »**.

La réception est créée avec un numéro automatique, puis l'écran enchaîne sur la mise en stock.

> ⚠️ Chaque ligne cochée est reçue pour **toute sa quantité restante**. Livraison partielle :
> ne cochez pas la ligne, et faites la réception au bureau (Achats › En attente de
> réception), où la quantité se saisit.

> 💡 Le **contrôle à réception** (pièces acceptées, refusées, certificat) se fait au bureau,
> sur la fiche de la réception.

---

## 4. Ranger en stock, avec la coulée {#mise-en-stock}

L'écran **Mise en stock** propose chaque article reçu. Les lignes sans article (frais de
transport, prestation) sont signalées « Sans article : pas de mise en stock ».

![Mise en stock](img/06-mise-en-stock.png)

1. **Emplacement** : l'emplacement où l'article est déjà en stock, ou un **nouvel
   emplacement**.
2. **N° de coulée** : relevé sur le certificat matière ou sur la tôle.
3. **Lot fournisseur** : facultatif.
4. Cliquez sur **« Ranger »**.

![Article rangé](img/07-mise-en-stock-rangee.png)

1. La ligne passe à « Rangé », avec son emplacement.
2. **Finir plus tard** : les lignes restantes attendent dans « Réceptions à ranger » de
   l'écran Réception.

> 💡 Un **lot** est créé quand l'article est suivi par lot (le formulaire l'indique : « Article
> suivi par lot : un lot est créé ») ou dès qu'une coulée ou un lot fournisseur est saisi.
> C'est ce lot, avec sa coulée, que l'atelier consommera puis retrouvera sur la fiche
> suiveuse.

> ⚠️ Une ligne rangée ne se range pas deux fois : un double appui sur « Ranger » est sans
> effet. Une erreur d'emplacement se corrige au bureau, par un transfert de stock.

---

## 5. Les documents de l'atelier {#documents}

Tuile **Documents** : les documents à imprimer ou à consulter au poste, en lecture seule.

![Documents](img/08-documents.png)

1. **Recherche** : n° de commande, libellé ou n° de bon. Si la fiche suiveuse porte les codes
   de scan (section 9), scanner le code d'une opération retrouve sa commande.
2. **Fiches suiveuses** des commandes ouvertes, en cours ou livrées en partie : « Ouvrir »
   affiche le PDF dans un nouvel onglet.
3. **Bons d'envoi en sous-traitance** en préparation ou envoyés : la liste des pièces
   confiées au sous-traitant (traitement, peinture…), sans prix.

L'écran de suivi d'une opération propose aussi le bouton **Fiche suiveuse** de sa commande :

![Fiche suiveuse depuis l'opération](img/09-tache-fiche-suiveuse.png)

1. **Fiche suiveuse** suivie du numéro de la commande.

---

## 6. Signaler une non-conformité au poste {#non-conformite-au-poste}

Une pièce hors cote, un défaut d'aspect, une matière douteuse : l'opérateur le déclare depuis
l'écran de l'opération, carte **Qualité**.

![Carte Qualité](img/10-tache-nc.png)

1. Cliquez sur **« Nouvelle non conformité »**.

![Déclarer une non-conformité](img/11-nc-formulaire.png)

1. **Pièces concernées** : le nombre de pièces.
2. **Défaut** : choisissez dans la liste du service qualité (facultatif).
3. **Ce qui ne va pas** : décrivez ce que vous voyez (cote, aspect, matière, machine…).
   Obligatoire.
4. **Photos** : jusqu'à 5, prises avec la tablette. Facultatif.
5. Cliquez sur **« Déclarer »**.

La non-conformité est créée, liée à l'opération et à la commande, et **le service qualité est
prévenu**. L'écran revient sur l'opération avec le message « Non-conformité … déclarée ».

> 💡 « Annuler » revient à l'opération sans rien créer. La suite (analyse, actions, coût) se
> traite au bureau, dans le module Qualité.

---

## 7. Déclarer une découpe de tôle {#declarer-une-decoupe}

Une tôle (ou une chute) passe sur la machine de découpe : la déclaration la **sort du stock**,
répartit les pièces sur les opérations des commandes et **remet les chutes en stock**.

**La source.** Tuile **Déclarer une découpe** :

![Source de la découpe](img/12-decoupe-source.png)

La carte **Programmes des commandes en cours** liste les programmes de découpe (.bvc, .lxds)
rangés dans les documents des commandes : touchez-en un, puis choisissez l'imbrication
découpée. Sinon :

1. **Déposer un programme** : un fichier .bvc ou .lxds de la clé USB ou du poste (il est lu,
   pas conservé) ;
2. **Sans programme : saisir la découpe** : vous choisissez la tôle et saisissez tout.

> 💡 Depuis l'écran de suivi d'une opération de **matière** (une tôle), la carte « Retirer du
> stock » propose le lien **Déclarer une découpe** : la tôle et l'opération sont alors déjà
> remplies. C'est le cas de la capture suivante.

**La saisie.**

![Saisie de la découpe](img/13-decoupe-saisie.png)

1. **Pièce sortie du stock** : l'écran **propose** une pièce (★ Proposée). Format standard :
   la tôle entière la plus ancienne. Format réduit : la chute qui convient avec le moins de
   perte. Vous pouvez en choisir une autre.
2. **Nombre de tôles** découpées ; puis, si besoin, l'utilisation (%), le nom du programme et
   un commentaire.
3. **Pièces découpées** : pour chaque opération de commande, la quantité découpée.
   « Ajouter une tâche » pour une autre commande imbriquée sur la même tôle.
4. **Chutes remises en stock** : dimensions X × Y et nombre (« Ajouter une chute »). Une chute
   prévue par le programme est proposée : décochez-la si elle est partie à la ferraille.
5. Cliquez sur **« Valider la découpe »**.

![Découpe enregistrée](img/14-decoupe-validee.png)

1. La découpe est enregistrée ; « Voir » ouvre l'imbrication, « Déclarer une autre découpe »
   recommence.

> ⚠️ **Rien n'est enregistré avant « Valider la découpe »**, mais ensuite la tôle est sortie du
> stock **tout de suite**. Une même imbrication d'un programme ne se déclare qu'**une fois** :
> elle apparaît ensuite « Déjà déclarée ».

> ⚠️ La case **« Déclarer aussi les pièces bonnes sur les tâches »** est décochée par défaut. Ne
> la cochez que si personne ne déclare ces pièces sur l'écran de l'opération : sinon elles
> seraient comptées deux fois.

> 💡 Une pièce laissée **sans tâche** est gardée sur l'imbrication, sans commande : la tôle sort
> quand même du stock.

---

## 8. L'écran de scan {#ecran-de-scan}

Tuile **Scanner** : l'opérateur scanne le code d'une opération imprimé sur la fiche suiveuse
(douchette, ou bouton « Caméra » quand le navigateur de la tablette sait lire un code).

![Écran de scan](img/15-scan.png)

1. Le **champ de scan** : il reçoit le code lu par la douchette.

Ce que fait un scan dépend du **mode**, affiché en haut à droite et réglé pour toute
l'instance (section 9) :

- **Ouvrir la tâche** : le scan ouvre l'écran de suivi de l'opération ;
- **Début / fin** : premier scan = début, scan suivant = fin (une opération en pause reprend) ;
- **Début / fin avec quantités** : au scan de fin, l'écran demande la quantité bonne et le
  rebut, puis termine.

Le centre de l'écran montre le résultat du dernier scan (en vert : démarrée, en bleu :
terminée, en rouge : refusée, avec la raison), et le bas les derniers scans.

> 💡 **Badges** : si les opérateurs ont un code badge (fiche de l'utilisateur, champ « Code
> badge (écran de scan) »), ils scannent d'abord leur badge, et le pointage est fait à leur
> nom. Sans badge, il est fait au nom du compte connecté.

> ⚠️ En mode « Début / fin », **chaque scan enregistre** un début ou une fin. Un second scan
> du même code juste après est ignoré (« Scan en double ignoré »).

---

## 9. Installer les tablettes : droits et réglages {#reglages-atelier}

**Opérateur limité à l'atelier.** Donnez à un rôle « Opérateur » la permission
**« workshop-only »** : à la connexion, l'opérateur arrive sur l'accueil atelier, et les pages
du bureau le renvoient vers l'atelier. Les écrans de ce guide lui restent ouverts. Un compte
sans cette permission garde le choix bureau / atelier.

**Poste partagé avec badge.** La permission **« workshop-kiosk »** enferme un compte de poste
sur l'écran de scan : chaque pointage exige alors le badge d'un opérateur.

**Réglages** (Votre société, carte **Informations de fabrication**) :

- **Mode de l'écran de scan** (section 8) ;
- **Codes de scan sur la fiche suiveuse** : imprime pour chaque opération le code lu par
  l'écran de scan ;
- **Masquer les temps et l'avancement sur l'écran tâche** : les opérateurs ne voient plus ni
  temps prévus, ni temps pointé, ni TRS. Le pointage et la déclaration des pièces ne changent
  pas, et les temps restent enregistrés pour le bureau. La permission
  « production-times-view » garde l'affichage complet.

> 💡 L'écran Poste n'affiche **jamais** de temps, seulement des quantités, que les temps
> soient masqués ou non.

## Et ensuite ? {#et-ensuite}

- Les opérations se déclarent sur l'écran de suivi : guide « Atelier et production ».
- Les réceptions se contrôlent et se facturent au bureau : guide « De la demande de prix à
  la facture fournisseur ».
- Les non-conformités déclarées au poste se traitent dans le module Qualité : guide « Qualité —
  non-conformités et contrôle ».
- Les pièces confiées à un sous-traitant partent avec leur bon d'envoi, préparé au bureau
  (Achats › Sous-traitance).

## Questions fréquentes {#questions-frequentes}

**La tuile « Déclarer une découpe » n'apparaît pas.**
Votre compte n'a pas la permission « stock-cut-declare » : demandez-la à l'administrateur.

**La tuile Poste ouvre toujours la même machine.**
La tablette a gardé son poste. Ouvrez la file puis « Changer de poste ».

**Mon opération n'est pas dans la file du poste.**
Elle est affectée à une autre machine, sa commande n'est pas en cours, ou elle est terminée.
Vérifiez la ressource de l'opération (carte « Planification » de l'écran de suivi).

**Le fournisseur n'apparaît pas dans la Réception.**
Il n'a aucune ligne de commande d'achat encore à recevoir : la commande n'est peut-être pas
passée, ou déjà reçue.

**Le fournisseur n'a livré qu'une partie d'une ligne.**
Ne cochez pas la ligne à l'atelier : faites la réception au bureau, où la quantité se saisit.

**J'ai oublié la coulée à la mise en stock.**
Une fois la ligne rangée, l'atelier ne peut plus la saisir : prévenez le bureau avant que la
matière soit consommée.

**« Cette imbrication a déjà été déclarée ».**
Quelqu'un l'a déjà validée : la tôle est déjà sortie du stock. Ouvrez l'imbrication avec
« Voir » pour vérifier.

**Le scan répond « Aucune tâche ne correspond à ce code ».**
Le code vient d'une ancienne fiche suiveuse ou d'une autre instance : réimprimez la fiche
suiveuse de la commande.
