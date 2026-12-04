---
title: Envoyer des pièces en sous-traitance
summary: Commander une opération à un sous-traitant (galvanisation, peinture, traitement thermique…), préparer et imprimer le bon d'envoi, suivre les pièces parties chez lui, puis saisir leur retour.
category: Achats
order: 20
duration: 15
icon: fas fa-truck-arrow-right
can: purchases-menu
updated: 2026-12-04
---

**Objectif** : savoir à tout moment quelles pièces sont chez quel sous-traitant, depuis quand
et pour quand elles sont attendues, avec un bon d'envoi propre qui accompagne les pièces.

**Exemple utilisé** : la tôlerie fabrique 20 garde-corps. Ils doivent être galvanisés chez
Galva Bretagne. Un premier lot de 12 pièces part avec un bon d'envoi ; le retour est en
retard ; un second bon, préparé par erreur, est annulé ; enfin les pièces reviennent et la
commande d'achat est réceptionnée.

## Avant de commencer {#avant-de-commencer}

- Il faut la permission **Achats** (menu « Acheter »).
- Un **service de type « Sous-traitance »** doit exister (menu Méthodes, voir le guide
  Méthodes) : galvanisation, thermolaquage, traitement thermique…
- Le **sous-traitant** est un fournisseur actif, avec une adresse et un contact
  « Par défaut » (voir le guide « De la demande de prix à la facture fournisseur », étape 1).
- La **commande client** existe et la **gamme** de sa ligne contient l'opération
  sous-traitée.

<!-- feature: qualified-supplier -->
- Votre société exige des **fournisseurs qualifiés** : la commande d'achat n'est acceptée que
  pour un sous-traitant dont la dernière évaluation est « Approuvé ». Sinon, il faut le droit
  de passe-droit et un motif (guide « Fournisseurs qualifiés »).
<!-- /feature -->

## Vue d'ensemble {#vue-densemble}

```steps
Opération sous-traitée dans la gamme
Commande d'achat au sous-traitant
Bon d'envoi
PDF et envoi des pièces
Suivi des pièces chez le sous-traitant
Réception de la commande d'achat
```

Le **bon d'envoi** n'est pas un bon de livraison client : il ne touche ni au reste à livrer
de la commande, ni à la facturation. Il dit simplement « ces pièces sont parties chez ce
sous-traitant, pour cette commande d'achat ». Le **retour**, lui, se saisit toujours par la
**réception** de la commande d'achat, comme n'importe quel achat.

---

## 1. L'opération sous-traitée dans la gamme {#operation-sous-traitee}

Tout part de la gamme de la ligne de commande. Une opération posée sur un service de type
« Sous-traitance » est une opération confiée à un fournisseur : elle ne se pointe pas à
l'atelier, elle s'achète.

![Gamme avec une opération sous-traitée](img/01-gamme-operation.png)

1. L'opération « Galvanisation à chaud » est posée sur le service de sous-traitance, entre
   la découpe et l'emballage. Sa quantité suit celle de la ligne (20 pièces).

> 💡 Le **coût** de l'opération (ici 9,50 € par pièce) devient le prix proposé sur la ligne
> de commande d'achat. Renseignez le tarif du sous-traitant dans la gamme pour ne pas avoir à
> le corriger ensuite.

---

## 2. Commander l'opération au sous-traitant {#commande-achat}

Menu **Acheter › Demande d'achat**. Le tableau liste les opérations des commandes clients
qui restent à acheter, dont les opérations sous-traitées.

**2.1 Cocher l'opération.** Descendez jusqu'à la ligne de votre commande.

![Cocher l'opération sous-traitée](img/02-commande-achat-operation.png)

1. Repérez l'opération : commande, n° de l'opération, libellé, service de sous-traitance.
2. Cochez « Ajouter au nouveau document ».

**2.2 Créer la commande d'achat.** Remontez en haut de l'écran.

![Créer la commande d'achat](img/03-commande-achat-creation.png)

1. **Type de document** : « Commande achat ».
2. **Commande achat — Fournisseur** : le sous-traitant.
3. **Libellé** : un nom parlant (pièce, traitement, affaire).
4. Cliquez « Nouvelle commande d'achat ». La fiche de la commande d'achat s'ouvre.

Envoyez ensuite la commande au sous-traitant et passez-la à **« En commande »**, comme tout
achat (guide « De la demande de prix à la facture fournisseur », étape 3.4).

> ⚠️ Une opération n'apparaît dans « Demande d'achat » que tant qu'elle n'a **pas encore
> été achetée** (premier statut de la gamme). Une fois la commande d'achat créée, elle en
> sort : ne la cherchez plus là.

<!-- feature: qualified-supplier -->
> ⚠️ Sous-traitant non qualifié : la création est refusée. Faites-le évaluer, ou saisissez
> un motif de passe-droit si vous en avez le droit.
<!-- /feature -->

---

## 3. Préparer le bon d'envoi {#preparer-bon}

Le plus simple est de partir de la commande d'achat : le bon reprend tout seul ses
opérations sous-traitées, avec les pièces qui restent à envoyer.

![Carte Sous-traitance de la commande d'achat](img/04-commande-achat-carte.png)

1. Sur la fiche de la commande d'achat, la carte **« Sous-traitance »** liste les bons
   d'envoi déjà faits pour cette commande.
2. Cliquez **« Préparer un bon d'envoi »**.

Le bon s'ouvre **« En préparation »**, avec une ligne par opération.

![Bon d'envoi en préparation](img/05-bon-preparation.png)

Chaque ligne indique la commande client et l'OF, l'opération (et son statut actuel), la
commande d'achat, le nombre de **pièces** (tout le reste à envoyer, ici 20) et le **poids**,
calculé à partir du poids d'une pièce s'il est connu (ici 20 × 6,5 kg = 130 kg).

> 💡 Le bouton n'apparaît que s'il reste des pièces à envoyer sur cette commande d'achat.
> Quand tout est parti, la carte ne montre plus que la liste des bons.

---

## 4. Ajuster les lignes et l'en-tête {#lignes-bon}

**4.1 Les lignes.** Toutes les pièces ne partent pas forcément ensemble. Ici, seules 12
pièces sont prêtes.

![Modifier une ligne du bon](img/06-bon-ligne.png)

1. **Pièces** : le nombre de pièces qui partent (12).
2. **Poids (kg)** : corrigez-le (12 × 6,5 = 78 kg).
3. Saisissez une **précision** si utile (« Premier lot »), puis cliquez la **disquette** de
   la ligne pour l'enregistrer. La croix rouge retire la ligne du bon.

> ⚠️ Changer le nombre de pièces **ne recalcule pas le poids** : corrigez-le vous-même. Un
> poids laissé vide n'est pas recalculé non plus, il reste vide sur le bon.
>
> ⚠️ Impossible d'envoyer plus que le commandé : le bon refuse une quantité supérieure à ce
> qui reste à envoyer sur la ligne de commande d'achat (bons en préparation compris).

**4.2 L'en-tête.** À droite, renseignez ce qui accompagne l'envoi.

![En-tête du bon d'envoi](img/07-bon-entete.png)

1. **Retour prévu** : la date à laquelle vous attendez les pièces. C'est elle qui déclenche
   l'alerte de retard (étape 7).
2. **Nombre de colis**.
3. **Transporteur** (et **N° de suivi** s'il est déjà connu).
4. Ajoutez un **commentaire** (norme, consigne de retour), puis cliquez **« Soumettre »**.

L'adresse et le contact sont repris de la commande d'achat ; vous pouvez les changer.

> 💡 La carte **Documents** du bon accueille une photo des pièces avant départ ou le
> certificat de traitement au retour.

---

## 5. Imprimer le bon d'envoi {#pdf-bon}

![Bouton PDF](img/08-bon-pdf-bouton.png)

1. Cliquez **« PDF »** en haut à droite. Le bon s'ouvre dans un nouvel onglet.

![PDF du bon d'envoi](img/09-bon-pdf.png)

Le bon reprend l'expéditeur, le sous-traitant, et pour chaque ligne la commande d'achat,
l'OF, l'article, l'opération, les pièces et le poids, puis le transporteur, le retour prévu
et trois cases de signature (remis par, transporteur, reçu par le sous-traitant).

> 💡 Le bon ne porte **aucun prix** et ne cite **jamais votre client** : seulement l'OF,
> l'article et votre commande d'achat. Vous pouvez le remettre au chauffeur sans risque.

---

## 6. Envoyer {#envoyer-bon}

Quand les pièces partent, enregistrez l'envoi.

![Bouton Envoyer](img/10-bon-envoyer.png)

1. Cliquez **« Envoyer »** et confirmez.

![Bon envoyé](img/11-bon-envoye.png)

1. Le bandeau vert indique la date et l'auteur de l'envoi. Le bon passe **« Envoyé »**.
2. L'opération passe au statut **« Outsourced »** (sous-traitée) : sur le Kanban et la liste
   des tâches, chacun voit que les pièces sont dehors.

> ⚠️ Un bon envoyé a ses **lignes figées** : plus de changement de pièces ni de poids. Le
> transporteur, le n° de suivi, le retour prévu et le commentaire restent modifiables (le
> n° de suivi arrive souvent après le départ).

---

## 7. Suivre les pièces chez le sous-traitant {#pieces-chez-sous-traitant}

Menu **Acheter › Sous-traitance**. L'écran « Envois en sous-traitance » répond à la question
« qu'est-ce qui est dehors ? ».

![Pièces chez les sous-traitants](img/12-pieces-chez-sous-traitant.png)

1. La carte **« Pièces chez les sous-traitants »** donne, par opération : le sous-traitant,
   la commande et l'OF, les pièces **envoyées**, **revenues** et encore **chez lui**, la date
   du premier envoi.
2. La date de **retour prévu** passe **en rouge** quand elle est dépassée : c'est le moment
   de relancer le sous-traitant.

En dessous, la liste **« Envois en sous-traitance »** reprend tous les bons avec leur statut.
Les listes du haut filtrent par sous-traitant et par statut (« Filtrer »).

> 💡 « Chez lui » = pièces envoyées − pièces revenues. Rien n'est saisi à la main : le
> chiffre baisse tout seul avec les réceptions de la commande d'achat.

---

## 8. Créer un bon depuis l'écran Sous-traitance {#nouveau-bon-index}

Vous pouvez aussi préparer un bon sans passer par la commande d'achat, par exemple pour
envoyer le reste des pièces.

![Nouveau bon d'envoi](img/13-nouveau-bon.png)

1. Dans la carte **« Nouveau bon d'envoi »**, choisissez le **sous-traitant**. Seuls ceux
   qui ont des pièces à envoyer sont proposés, avec le nombre d'opérations.
2. Cliquez **« Créer le bon »**.

Le bon s'ouvre vide : ajoutez les opérations une à une.

![Ajouter une opération](img/14-ajouter-operation.png)

1. **Opération** : la ligne de commande d'achat, la commande, l'OF et l'opération, avec le
   reste à envoyer.
2. **Pièces** : proposé au reste (ici les 8 pièces restantes).
3. Cliquez **« Ajouter une opération »**. Poids vide = poids d'une pièce × nombre de pièces.

Envoyez ensuite le bon comme à l'étape 6.

> ⚠️ Le sous-traitant d'un bon ne se change pas. Trompé de sous-traitant ? Supprimez le bon
> en préparation (bouton « Supprimer ») et recommencez.

---

## 9. Annuler un envoi {#annuler-bon}

Un bon envoyé ne se supprime pas : il s'annule, avec un motif. Exemple : le transporteur
n'est pas passé, les pièces sont restées à l'atelier.

![Annuler l'envoi](img/15-annuler-envoi.png)

1. Dans la carte **« Annuler l'envoi »**, saisissez le **motif** (3 caractères au moins).
2. Cliquez **« Annuler l'envoi »**.

![Bon annulé](img/16-bon-annule.png)

1. Le bandeau gris garde la date, l'auteur et le motif. Le bon reste consultable mais ne se
   modifie plus.

Les pièces du bon annulé redeviennent « à envoyer » : elles seront proposées sur le prochain
bon. Les opérations reprennent leur statut d'avant l'envoi, **sauf s'il reste d'autres pièces
chez le sous-traitant** (ici, les 12 pièces du premier bon y sont toujours : l'opération
reste « Outsourced »).

> 💡 Un bon **en préparation** ne s'annule pas, il se **supprime** (bouton « Supprimer »).

---

## 10. Saisir le retour : la réception {#reception-retour}

Les pièces reviennent avec le bon de livraison du sous-traitant. Le retour se saisit comme
toute réception : menu **Acheter › En attente de réception**.

![Réception de la commande d'achat](img/17-reception.png)

1. **Trie Tiers** : le sous-traitant.
2. **Nom du bon de livraison** : le n° du BL du sous-traitant.
3. Cochez la ligne de la commande d'achat.
4. Cliquez **« Nouveau reçu »**. La fenêtre de notation du fournisseur s'ouvre ensuite
   (facultative, « Plus tard » ferme sans rien enregistrer).

La réception termine l'opération sous-traitée (statut « Finished ») et les pièces
disparaissent de « Chez lui ».

![Plus de pièces chez le sous-traitant](img/18-apres-reception.png)

1. Après la réception, la carte « Pièces chez les sous-traitants » est vide pour ce
   sous-traitant.

> ⚠️ La réception prend **toute la quantité restante** de la ligne de commande d'achat, et
> termine l'opération. Réceptionnez donc quand **toutes les pièces sont revenues**. Si vous
> recevez un premier lot seulement, notez-le sur le bon d'envoi (commentaire ou document) et
> attendez le reste avant de réceptionner.

---

## Et ensuite ? {#et-ensuite}

- **Contrôler les pièces** reçues et viser le certificat de traitement : fiche du bon de
  réception (guide « De la demande de prix à la facture fournisseur », étape 5.3).
- **Enregistrer la facture** du sous-traitant : menu **Acheter › En attente de facturation**
  (même guide, étape 6).
- **Reprendre la production** : l'opération suivante de la gamme (ici l'emballage) peut
  démarrer à l'atelier.
- **Suivre le sous-traitant** : sa note de réception et son taux de livraison à l'heure
  apparaissent sur sa fiche (onglet évaluation).

## Questions fréquentes {#questions-frequentes}

**« Aucun sous-traitant n'a de pièces à envoyer ».**
Aucune opération sous-traitée n'est commandée, ou tout est déjà sur un bon. Commandez d'abord
l'opération (étape 2). Une opération déjà terminée, une ligne d'achat déjà reçue ou une
commande d'achat annulée ne sont pas proposées non plus.

**La carte « Sous-traitance » n'apparaît pas sur ma commande d'achat.**
Aucune de ses lignes ne porte une opération de type « Sous-traitance » : c'est un achat de
matière ou une ligne saisie à la main, sans opération.

**Mon opération n'est pas dans « Demande d'achat ».**
Elle a déjà été achetée (elle a quitté le premier statut), ou son service n'est pas de type
« Sous-traitance ».

**« Au plus N pièce(s) restent à envoyer pour cette ligne d'achat ».**
Une partie des pièces est déjà sur un autre bon, en préparation ou envoyé. Ouvrez la liste
des bons du sous-traitant pour la retrouver.

**Je veux corriger le nombre de pièces d'un bon déjà envoyé.**
Ce n'est pas possible : annulez le bon avec un motif (étape 9) et faites-en un nouveau.

**Le poids du bon est faux.**
Il n'est pas recalculé quand vous changez le nombre de pièces : corrigez-le sur la ligne,
avant l'envoi.

**L'opération est restée « Outsourced » après l'annulation du bon.**
D'autres pièces de la même opération sont encore chez le sous-traitant, sur un autre bon
envoyé. Elle reprendra son statut à la réception.

**Le numéro du bon (« SUBCONTRACT-SHIPMENT-… ») ne me convient pas.**
Son modèle de numérotation se règle dans **Votre société**, onglet « Document code
templates », type « Envois en sous-traitance », comme celui des autres documents.
