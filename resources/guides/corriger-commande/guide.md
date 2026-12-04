---
title: Corriger une commande ou un BL déjà lancés
summary: Le client renonce à une partie de sa commande, un BL est faux, la livraison glisse — annuler le reste non livré d'une ligne, annuler une ligne de bon de livraison, reporter une date en gardant la date promise, et savoir quand le prix d'une ligne peut encore bouger.
category: Ventes
order: 19
duration: 8
icon: fas fa-pen-to-square
can: orders-menu
updated: 2026-12-04
---

**Objectif** : corriger une commande déjà livrée en partie, ou un bon de livraison déjà
établi, sans perdre la trace de ce qui a été commandé, livré et facturé.

**Exemple utilisé** : la Métallerie Durand a commandé 10 platines pliées et 50 équerres.
4 platines et les 50 équerres figurent sur un bon de livraison. Le client renonce aux
6 platines restantes, puis on s'aperçoit que les équerres ne sont pas parties avec le camion.

## Avant de commencer {#avant-de-commencer}

- Vous devez avoir accès au menu **Commandes**, et au menu **Bons de livraison** pour
  corriger un BL.
- Annuler une ligne ou un BL **ne demande aucun droit particulier** : un motif suffit.
- Réactiver le **prix calculé** sur une commande qui n'est plus en préparation demande le
  droit « order-price-recalculate » (Votre société › Rôles et permissions).
- Les corrections décrites ici ne touchent **jamais** une facture. Pour corriger un montant
  facturé, faites un **avoir** (guide « Facturer et encaisser », étape « Faire un avoir »).

## Vue d'ensemble {#vue-densemble}

```steps
Ligne livrée : la supprimer est refusé
Annuler le reste non livré (motif)
Annuler une ligne de BL (motif)
Reporter une date de livraison
Vérifier si le prix peut encore bouger
```

Chaque correction garde une trace : la ligne annulée reste visible avec son motif, le BL
corrigé rend sa quantité à la commande, et chaque report de date est historisé.

---

## 1. Une ligne livrée ne se supprime plus {#ligne-livree-non-supprimable}

Une ligne de commande déjà **livrée ou facturée, même en partie**, ne peut plus être
supprimée : le bon de livraison ou la facture qui la citent ne pourraient plus s'imprimer.

Ouvrez la commande, onglet « Lignes ».

![Onglet Lignes : la platine est livrée en partie](img/01-lignes-livraison-partielle.png)

1. La platine est commandée à 10 et livrée à 4 : la colonne « Livraison » affiche
   « Partiel (4) ».

Si vous choisissez « Supprimer » dans le menu de cette ligne, l'application refuse.

![Suppression refusée](img/02-suppression-refusee.png)

1. Le message rouge vous oriente vers « Annuler la ligne ».

> 💡 Une ligne qui n'est **ni livrée ni facturée** peut encore être supprimée. Vous pouvez
> aussi l'annuler pour garder la trace du motif.

---

## 2. Annuler le reste non livré d'une ligne {#annuler-le-reste-non-livre}

Le client renonce à ce qui n'est pas encore parti. Ouvrez le menu de la ligne (petite
flèche à droite des boutons de la ligne).

![Menu de la ligne : Annuler la ligne](img/03-menu-annuler-ligne.png)

1. Cliquez sur « Annuler la ligne ».

La fenêtre rappelle ce qui va se passer : ici 6 platines annulées, la quantité commandée
tombe à 4.

![Motif d'annulation obligatoire](img/04-annuler-ligne-motif.png)

1. **Motif** (obligatoire, 3 caractères au moins) : qui a demandé l'annulation, et quand.
   Par exemple « Le client renonce aux 6 platines restantes (mail du 04/12) ».
2. Cliquez sur « Annuler la ligne ».

![Ligne marquée Annulée](img/05-ligne-annulee.png)

1. La ligne reste dans la commande, avec le badge « Annulée ». La quantité vaut maintenant
   ce qui est livré (4) ; il ne reste plus rien à livrer. Survolez le badge pour lire la
   date, la quantité annulée et le motif.

Ce que l'annulation fait aussi :

- les **tâches** encore ouvertes de la ligne passent à l'état terminé : plus rien n'est à
  fabriquer pour cette ligne ;
- ce qui est livré reste **à facturer** ;
- la commande passe « Livré » si toutes ses lignes sont livrées.

Le **total de la commande** baisse d'autant (onglet Informations, carte « Informations »).

![Total de la commande après annulation](img/06-total-commande.png)

1. Le sous-total ne compte plus que les 4 platines livrées et les équerres.

> ⚠️ L'annulation est **définitive** : il n'existe pas de bouton pour la défaire. Si le
> client revient sur sa décision, ajoutez une nouvelle ligne.

> ⚠️ « Annuler la ligne » n'apparaît pas quand tout est déjà livré : pour une pièce rendue,
> faites un **retour client** ; pour un montant, un **avoir**. Une ligne facturée au-delà de
> ce qui est livré demande aussi un avoir d'abord.

> 💡 **Article acheté pour être revendu.** Si vous ajoutez à la commande un article coché
> « Acheté » dans sa fiche et qui n'a pas de gamme, l'application crée seule la tâche de
> fourniture correspondante (coût = prix d'achat de l'article). L'achat peut alors être
> lancé depuis « Demande d'achat », comme pour toute autre tâche. Le prix de vente de la
> ligne n'est pas modifié.

---

## 3. Annuler une ligne de bon de livraison {#annuler-une-ligne-de-bl}

Une ligne du BL n'est pas partie (oubliée à quai, saisie en trop) : retirez-la du BL pour
qu'elle redevienne à livrer. Ouvrez le BL, onglet « Lignes du bon de livraison ».

![Bouton Annuler cette ligne de BL](img/08-bl-bouton-annuler.png)

1. Cliquez sur le bouton gris ✕ « Annuler cette ligne de BL » de la ligne.

> ⚠️ Ne le confondez pas avec le bouton rouge barré juste à sa gauche, « Marquer non
> facturable », qui garde la ligne sur le BL et la retire seulement de la facturation.

![Motif d'annulation de la ligne de BL](img/09-bl-annuler-motif.png)

1. **Motif** (obligatoire) : par exemple « Équerres restées à quai ».
2. Cliquez sur « Annuler cette ligne de BL ».

![La ligne a disparu du BL](img/10-bl-ligne-annulee.png)

1. La ligne est retirée du BL. Si le BL avait sorti les pièces du stock, elles y sont
   remises (le message l'indique), au coût moyen du moment.

De retour sur la commande, la quantité est de nouveau à livrer.

![Les équerres sont de nouveau à livrer](img/11-reste-a-livrer-rendu.png)

1. Les équerres repassent « Non livré » et la commande repasse « Partiellement livré ».
   Elles partiront sur un prochain BL.

> ⚠️ Le bouton ✕ n'existe pas sur une ligne **facturée** : faites un avoir. L'annulation est
> aussi refusée, avec un message, si la ligne a un **retour client**, si elle est rangée dans
> un **colis** (retirez-la d'abord du colis, onglet « Packaging ») ou si une
> **non-conformité** la cite.

> 💡 Les tâches de fabrication ne sont pas rouvertes, et les numéros de série déjà créés ne
> sont pas modifiés.

---

## 4. Reporter une date de livraison {#reporter-une-date-de-livraison}

Menu de la ligne › « Modifier », puis changez la **Date livraison**.

![Nouvelle date et motif du report](img/12-report-motif.png)

1. Saisissez la nouvelle date.
2. Le champ « Motif du report » apparaît. Il est facultatif, mais il explique le retard
   plus tard (client, fournisseur, atelier…).
3. Cliquez sur « Enregistrer ».

![La ligne affiche la date promise](img/13-report-promise.png)

1. « Promise le … » : la date promise au client à la création de la ligne. Elle ne change
   **jamais**, quel que soit le nombre de reports ; c'est elle qui mesure la ponctualité.

![Historique des reports](img/14-report-historique.png)

1. En rouvrant la ligne, « Historique des reports » liste chaque changement : ancienne et
   nouvelle date, motif, date, auteur et origine (saisie manuelle, import…).

Le guide « Revue de contrat, avenants et prix de la commande » détaille la même saisie.

---

## 5. Prix calculé ou prix figé {#prix-calcule-ou-prix-fige}

Une ligne peut suivre un **prix calculé** (relu sur sa gamme à chaque affichage) ou garder
un **prix figé**. Le réglage se trouve dans la fenêtre des tâches de la ligne : bouton jaune
« Tâches » de la ligne.

| Situation de la commande | « Activer prix calculé » |
|---|---|
| En préparation (statut « Ouvert », revue pas encore validée) | Libre |
| Revue validée, ou commande lancée | Motif obligatoire **et** droit « order-price-recalculate » |
| Ligne livrée ou facturée, même en partie | Impossible, quel que soit le droit |

![Prix calculé impossible sur une ligne livrée](img/07-prix-verrouille.png)

1. Sur une ligne livrée, un cadenas explique pourquoi le prix ne peut plus être recalculé.
2. « Activer prix calculé » est grisé.

« Désactiver prix calculé » reste toujours possible : le prix calculé du moment devient le
prix de vente de la ligne, qui ne bouge plus.

> ⚠️ Changer le prix d'une ligne déjà facturée ne corrige pas la facture : faites un avoir.

---

## Le client modifie sa commande : l'avenant {#avenant}

Quand le client change sa commande après l'avoir confirmée (quantité, indice, délai, prix),
créez un **avenant** depuis l'onglet « Revue de contrat » : il rouvre la revue, garde le
montant avant et après, et son visa est tracé. Tout est décrit dans le guide « Revue de
contrat, avenants et prix de la commande », étapes « Créer un avenant » et « Annuler ou
viser l'avenant ».

---

## Et ensuite ? {#et-ensuite}

- Livrer ce qui reste à livrer sur un nouveau BL, puis facturer : guide « Facturer et
  encaisser ».
- Corriger une facture déjà émise : **avoir**, même guide, étape « Faire un avoir ».
- Formaliser un changement demandé par le client : **avenant**, guide « Revue de contrat,
  avenants et prix de la commande ».

## Questions fréquentes {#questions-frequentes}

**Je ne vois pas « Annuler la ligne » dans le menu.**
Tout est déjà livré (faites un retour client ou un avoir), la ligne est déjà annulée, ou
c'est une ligne de présentation (titre, sous-total, texte), qui ne s'annule pas.

**Peut-on annuler une annulation ?**
Non. Ajoutez une nouvelle ligne pour la quantité que le client veut finalement.

**J'ai annulé une ligne de BL déjà facturée par erreur ?**
C'est impossible : le bouton ✕ n'existe pas sur une ligne facturée. Passez par un avoir.

**Le BL annulé a-t-il remis les pièces en stock ?**
Seulement si ce BL les avait sorties du stock. Le message de confirmation indique la
quantité remise.

**Le report de date modifie-t-il la date promise ?**
Non, jamais. Seule la date de livraison change ; la date promise reste celle fixée à la
création de la ligne.

**Où retrouver qui a annulé et pourquoi ?**
Survolez le badge « Annulée » de la ligne : date, quantité annulée et motif s'affichent.
