---
title: Facturer et encaisser
summary: Des pièces prêtes au paiement — dossier de fin de fabrication, bon de livraison et liste de colisage, facture d'acompte, facture, règlements, relances des impayés, avoir et transmission des écritures au comptable.
category: Ventes
order: 20
duration: 25
icon: fas fa-file-invoice-dollar
can: invoices-menu
updated: 2026-12-04
---

**Objectif** : livrer une commande avec sa liste de colisage, demander un acompte, la
facturer, suivre le paiement jusqu'au solde, relancer si besoin, et transmettre les
écritures au comptable.

**Point de départ** : une **commande** dont les pièces sont prêtes à partir (voir le guide
« Du prospect à la facture » pour la création du devis et de la commande).

## Avant de commencer {#avant-de-commencer}

- Il faut la permission **Factures**. L'envoi des relances demande en plus la permission
  dédiée (rôle Admin par défaut), et l'export comptable l'accès au menu **Votre entreprise**.
- Valider un **dossier de fin de fabrication** demande la permission dédiée (rôle Admin par
  défaut). Sans elle, le menu « Dossier » n'apparaît pas sur la commande.
- Pour la facture électronique (Factur-X) et l'envoi par e-mail : le **SIREN**, le
  **n° de TVA** et l'**adresse** de votre société (Votre entreprise › Réglage société) et
  du client doivent être renseignés.
- Le PDF de la facture imprime sous les totaux le SIREN et le n° de TVA des deux sociétés,
  l'**IBAN** et le **BIC** de votre société : renseignez-les dans Votre entreprise ›
  Réglage société. Ce qui est vide n'est pas imprimé.
- Les **conditions de paiement**, les **modes de paiement** et les **affectations
  comptables** (menu Comptabilité) déterminent l'échéance des factures et les comptes des
  écritures.

## Vue d'ensemble {#vue-densemble}

```steps
Dossier validé (si exigé)
BL et colis
Acompte (si demandé)
Facture brouillon
Émission
Règlements
Relances
Export comptable
```

---

## 1. Le dossier de fin de fabrication (si exigé) {#le-dossier-de-fin-de-fabrication-si-exige}

Certaines pièces ne doivent partir qu'avec un dossier complet (relevés de contrôle,
certificats, PV) vérifié par une personne habilitée. Si votre entreprise l'a prévu, une
ligne de commande peut **exiger ce dossier** : tant qu'il n'est pas validé, la ligne ne passe
ni sur un bon de livraison, ni sur une facture.

L'exigence vient :

- soit de la **catégorie d'affaire** de la commande (menu Méthodes › Catégories d'affaire,
  case « Dossier de fin de fabrication exigé ») : elle s'applique aux lignes créées ensuite ;
- soit d'un choix **ligne par ligne**, sur la commande.

Pour exiger le dossier sur une ligne : onglet « Lignes » de la commande, cochez la ligne,
puis menu **Dossier** › **Exiger le dossier**.

![Exiger le dossier](img/01-dossier-exiger.png)

1. Cochez la ligne concernée.
2. Ouvrez le menu **Dossier** (le nombre entre parenthèses indique combien de lignes
   cochées chaque action concerne).
3. Cliquez sur **Exiger le dossier**.

La ligne porte alors le badge rouge **Dossier à valider**.

![Dossier à valider](img/02-dossier-a-valider.png)

Tant que ce badge est affiché, la création du BL est refusée, avec un message qui cite la
commande et la ligne :

![BL refusé](img/03-dossier-bl-refuse.png)

Le même badge prévient dans les écrans **Bons de livraison › Attente de bons de livraison**
et **Factures › Attente de facture**, avant que vous ne tentiez de créer le document.

![Badge dans l'attente de BL](img/04-dossier-attente-bl.png)

Une fois le dossier vérifié : cochez la ligne, menu **Dossier** › **Valider le dossier**.

![Valider le dossier](img/05-dossier-valider.png)

Le badge passe au vert, **Dossier validé** (la date et l'auteur de la validation
s'affichent en survolant le badge). La ligne peut être livrée et facturée.

![Dossier validé](img/06-dossier-valide.png)

> ⚠️ Le blocage vaut pour **tous** les chemins : BL depuis la commande ou depuis l'attente
> de BL, « Nouvelle facture » directe depuis la commande, attente de facture, « Générer les
> factures en attente », conversion d'une proforma en facture. La proforma elle-même n'est
> pas bloquée (elle se paie avant fabrication).
>
> ⚠️ Une validation **ne s'annule plus** dès que la ligne est livrée ou facturée, même en
> partie. Et une ligne déjà livrée avant qu'on exige le dossier reste bloquée à la
> facturation tant qu'il n'est pas validé.
>
> 💡 « Ne plus exiger le dossier » lève l'exigence sur les lignes cochées (après
> confirmation) : elles peuvent alors être livrées et facturées sans lui.

Autre blocage possible au moment du BL : une ligne visée par une **dérogation externe**
en attente de la décision du client ne part pas tant que la dérogation n'est pas tranchée
(voir le guide « Qualité — non-conformités et contrôle »).

---

## 2. Livrer : bon de livraison et liste de colisage {#livrer-bon-de-livraison-et-liste-de-colisage}

Onglet « Lignes » de la commande : cochez les lignes à livrer, puis **Nouveau BL** et
confirmez. La fiche du bon de livraison s'ouvre.

Pour imprimer une **liste de colisage** (contenu de chaque colis, poids, dimensions),
saisissez d'abord les colis. Onglet **Packaging** du BL, carte **Nouveau packaging** :
référence du colis, type (palette, caisse…), poids brut et net, dimensions, puis en bas la
rubrique **Contenu** : la quantité de chaque ligne du BL rangée dans ce colis.

![Contenu d'un colis](img/07-colis-contenu.png)

1. Quantité de la ligne dans ce colis (vide = aucune). Sous chaque ligne, le rappel « déjà
   colisé ailleurs » indique ce qui est déjà rangé dans un autre colis.
2. Cliquez sur « Soumettre ». Recommencez pour chaque colis.

Les colis s'ajoutent à la liste de l'onglet ; le bouton de chaque ligne permet de les
modifier, contenu compris.

![Colis du BL](img/08-colis-liste.png)

Onglet « Bon de livraison info », carte **Options** : choisissez le modèle d'impression
**Liste de colisage** (et la langue), puis **PDF**.

![Menu d'impression du BL](img/09-colis-impression.png)

1. Modèle « Liste de colisage » (le modèle « Bon de livraison » imprime le BL habituel).
2. Bouton **PDF**.

La liste reprend, colis par colis, les dimensions, les poids et les lignes rangées, avec le
nombre de colis et les poids totaux en tête. Elle ne contient **aucun prix**.

![Liste de colisage](img/10-colis-pdf.png)

> ⚠️ Une ligne ne peut pas être colisée au-delà de sa quantité livrée, tous colis
> confondus : le colis est alors refusé avec un message.
>
> 💡 Ce qui n'est rangé dans aucun colis apparaît dans un bloc « Hors colis » de la liste.
> Les poids totaux sont ceux **saisis sur les colis**, pas le poids des articles.

---

## 3. Demander un acompte {#demander-un-acompte}

Un client peut verser un acompte à la commande (30 % à la confirmation, par exemple).
L'acompte fait l'objet d'une **facture d'acompte**, puis il est **déduit** des factures
suivantes de la commande. Il ne change aucune quantité : livraisons et reste à facturer
restent ceux de la commande.

Fiche de la commande, onglet d'information (icône « i »), carte **Acomptes** dans la colonne
de droite :

![Carte Acomptes](img/11-acompte-creation.png)

1. Saisissez le **Montant**…
2. …en **%** du total HT de la commande, ou en **€ HT**.
3. Cliquez sur **Facture d'acompte**.

La facture d'acompte s'ouvre en **brouillon**. Son bandeau rappelle la commande, le montant
HT, ce qui est déjà déduit et ce qui reste à déduire.

![Facture d'acompte](img/12-acompte-facture.png)

Elle se traite ensuite comme une facture ordinaire : **Émettre la facture** (étape 6), envoi
par e-mail, puis règlement du client dans l'onglet « Règlements » (étape 7). La carte
Acomptes de la commande liste chaque facture d'acompte avec ce qui est payé et ce qui est
déjà déduit.

> ⚠️ Un acompte n'est déduit que **s'il est émis et payé**, et seulement à hauteur de ce qui
> est payé. Un acompte encore en brouillon ou impayé n'est pas déduit : la facture suivante
> le signale (étape 5).
>
> ⚠️ Le total des acomptes ne peut pas dépasser le total HT de la commande. Pas d'acompte
> sur une commande interne ni sur une commande annulée.
>
> 💡 La facture d'acompte suit la même numérotation que les factures. Elle n'est pas du
> chiffre d'affaires : c'est la facture finale qui compte pour son montant plein.

---

## 4. Créer la facture {#creer-la-facture}

Menu **Factures › Attente de facture** : les lignes livrées qui ne sont pas encore
facturées.

![Attente de facture](img/13-demande-facture.png)

1. Choisissez le **client** : ses lignes de BL à facturer s'affichent.
2. Cochez « Ajouter au nouveau document » sur la première ligne à facturer…
3. …puis sur chacune des autres.
4. Cliquez sur **Nouvelle facture** : la facture brouillon s'ouvre.

> 💡 « Générer les factures en attente » crée en une fois les factures de toutes les
> lignes en attente du client. Le bouton « Nouvelle facture » de la fiche BL facture le BL
> entier.

---

## 5. Vérifier le brouillon {#verifier-le-brouillon}

### Si la commande a un acompte

À la création de la facture, les acomptes **payés** de la commande sont déduits tout seuls.
Un acompte encore impayé est signalé par un bandeau, et **rien n'est déduit** :

![Acompte non payé](img/14-acompte-non-paye.png)

1. Le bandeau cite l'acompte non payé.

Une fois l'acompte réglé, revenez sur la facture brouillon et cliquez sur **Recalculer la
déduction d'acompte**. Le bandeau cite alors l'acompte déduit.

![Acompte déduit](img/15-acompte-deduit.png)

1. L'acompte déduit (lien vers sa facture).
2. Le bouton **Recalculer la déduction d'acompte**, présent tant que la facture est un
   brouillon.

La déduction apparaît comme une ligne de la facture, **« Déduction acompte »**, en quantité
−1 :

![Ligne de déduction](img/16-acompte-ligne.png)

1. La ligne de déduction. Seul son **prix** se modifie, sans dépasser la part payée de
   l'acompte.

> 💡 La déduction suit ce qui est facturé : une facture qui porte la moitié de la commande
> déduit la moitié de l'acompte ; la facture qui solde la commande déduit tout le reste. Un
> acompte impayé au moment d'une facture est rattrapé à la facture suivante.

### Lignes, référence client et échéance

Une facture brouillon (statut **En cours**) reste entièrement modifiable : quantités, prix
et remises se corrigent directement dans l'onglet « Lignes de facture ».

![Brouillon](img/17-brouillon-lignes.png)

1. Le bandeau rappelle que la facture est un **brouillon**.
2. Le bouton **Émettre la facture** la verrouille (étape 6).

Pour facturer un élément non commandé (frais de port, frais de dossier), remplissez
« Ajouter une ligne » : **Désignation**, **Qté**, **P.U HT**, puis « Ajouter ».

![Ajouter une ligne](img/18-brouillon-ajout-ligne.png)

Onglet « Facture info » : vérifiez la **référence client**, la **date d'échéance**, le
client, l'adresse et le contact, puis « Mettre à jour » (en bas du formulaire).

![Référence client et échéance](img/19-brouillon-echeance.png)

1. **Référence client** : le numéro de commande de votre client. Elle part dans le
   Factur-X. Celle de la commande n'est pas toujours reprise : saisissez-la si elle manque.
2. **Date d'échéance**.

L'échéance est calculée à la création de la facture avec la **condition de paiement de la
commande** : d'abord les mois, puis les jours, puis la fin de mois si la condition le
prévoit. Exemple : « 30 jours fin de mois » pour une facture du 4 décembre donne le
31 janvier. Une commande sans condition prend la condition par défaut ; sans aucune
condition, l'échéance est à 30 jours.

> ⚠️ Le **numéro** de la facture lui est attribué dès sa création, brouillon compris.
> Faites toutes vos corrections **avant** l'émission : client, adresse, contact, référence
> client et échéance ne se modifient plus ensuite.
>
> 💡 Une facture qui regroupe plusieurs commandes prend la condition de paiement de la
> première.

---

## 6. Émettre la facture {#emettre-la-facture}

Onglet « Lignes de facture » : cliquez sur **Émettre la facture** et confirmez. La facture
passe au statut **Envoyé** : ses lignes sont verrouillées, et les boutons **PDF** et
**E-mail** apparaissent dans la carte Options.

![Facture émise](img/20-emise.png)

1. Le statut **Envoyé**.
2. Le bouton **PDF**.

Une facture émise est **figée** : onglet « Facture info », le client, l'adresse, le contact,
la référence client et l'échéance sont en lecture seule, avec un cadenas.

![Facture émise figée](img/21-emise-figee.png)

1. Référence client et échéance : elles partent dans le Factur-X.
2. Client, adresse et contact.

Pour corriger une facture émise, faites un **avoir** (étape 9) puis une nouvelle facture.
Le libellé, l'incoterm et le commentaire restent modifiables.

**Le PDF de la facture** porte la date de la facture (pas la date du jour d'impression) et
l'échéance en en-tête. Sous les totaux, il imprime les **mentions obligatoires** :

![PDF de la facture](img/22-facture-pdf.png)

1. Les mentions : SIREN et n° de TVA de votre société et du client, mention légale des
   taux de TVA utilisés (exonération, autoliquidation…), coordonnées bancaires (IBAN, BIC),
   pénalités de retard, indemnité de recouvrement et escompte. Sur la capture, les
   identifiants de la société sont masqués.

La version **Factur-X** (le PDF qui contient les données structurées de la facture
électronique) se télécharge depuis la liste des factures, avec le bouton jaune.

![Bouton Factur-X](img/23-liste-facturx.png)

> ⚠️ Une facture **sans ligne** ne s'émet pas : le bouton affiche un message d'erreur.
>
> ⚠️ Les étapes du bandeau en haut de la fiche (En cours, Envoyé, Payé…) **changent le
> statut immédiatement, sans confirmation**. Ne vous en servez pas pour émettre ou solder
> une facture : utilisez « Émettre la facture » et l'onglet « Règlements ». L'étape
> **Payé** est d'ailleurs refusée tant que les règlements et les avoirs ne couvrent pas le
> total : la facture passe seule à « Payé » quand le dernier règlement est enregistré.
>
> 💡 Si le Factur-X affiche une erreur, il manque une information d'identification
> (SIREN, n° de TVA, adresse, pays) sur votre société ou sur le client : le message liste
> ce qui manque.
>
> 💡 Les textes des pénalités, de l'indemnité et de l'escompte sont ceux du régime légal
> par défaut. Faites-les aligner sur vos conditions générales de vente.

**Envoyer la facture** : le bouton **E-mail** de la carte Options prépare un message au
contact de la facture, avec le PDF joint.

---

## 7. Enregistrer les règlements {#enregistrer-les-reglements}

Onglet « Règlements » : saisissez chaque paiement reçu.

![Saisir un règlement](img/24-reglement-saisie.png)

1. **Montant** : le reste dû est proposé ; un paiement partiel est accepté.
2. **Méthode** : virement, chèque… (elle détermine le compte de trésorerie).
3. **Référence** : n° de virement ou de chèque.
4. Cliquez sur « Enregistrer ».

Le bandeau affiche ce qui est réglé et le **reste dû**. Un premier règlement partiel fait
passer la facture à **En attente**.

![Règlement partiel](img/25-reglement-partiel.png)

Quand le reste dû tombe à zéro, la facture passe à **Payé** et l'onglet affiche **Soldée**.

![Facture soldée](img/29-soldee.png)

> ⚠️ Un règlement ne s'enregistre que sur une facture **émise** : sur un brouillon, il est
> refusé avec le message « Émettez la facture avant d'enregistrer un règlement ».
>
> 💡 Chaque règlement génère son écriture d'encaissement (journal ENCAIS).

---

## 8. Relancer les impayés {#relancer-les-impayes}

Menu **Factures › Factures à relancer** : les factures et factures d'acompte **émises,
échues et non soldées**, regroupées par client. **Rien n'est envoyé automatiquement** :
chaque relance part de votre décision.

![Factures à relancer](img/26-relances-liste.png)

1. Le bouton **Tracer un appel / courrier** du client.

Le **niveau proposé** suit le retard, sans jamais sauter d'étape :

| Niveau | Délai après l'échéance |
|---|---|
| Rappel | J+1 |
| Relance | J+15 |
| Mise en demeure | J+30 |

Le **reste dû** déduit les règlements et les avoirs de la facture. Le filtre « À relancer
seulement » masque les factures déjà relancées au niveau que justifie leur retard ;
« Toutes les factures échues » les montre toutes.

Deux façons de relancer un client :

- **Relancer par e-mail** : un message par client, avec le PDF de chaque facture en retard ;
- **Tracer un appel / courrier** : pour garder la trace d'un appel ou d'une lettre, sans
  e-mail. Choisissez le **canal**, notez ce qui a été dit (promesse de paiement…), puis
  « Enregistrer la relance ».

![Tracer un appel](img/27-relance-appel.png)

![Relance enregistrée](img/28-relance-enregistree.png)

Chaque relance fait monter le niveau de la facture et s'affiche dans la carte **Relances**
de sa fiche.

![Historique des relances](img/30-historique-relances.png)

> 💡 Les textes des e-mails de relance se règlent dans « Niveaux de relance » (bouton en
> haut à droite). Une relance tracée ne se supprime pas.
>
> 💡 Un e-mail de relance en échec est tracé mais ne fait pas monter le niveau. Une facture
> soldée entre l'affichage et l'envoi fait refuser l'envoi.

---

## 9. Faire un avoir {#faire-un-avoir}

Un avoir annule tout ou partie d'une facture **émise** (retour, geste commercial, erreur).
Onglet « Lignes de facture », carte **Faire un avoir** : chaque ligne affiche ce qui est
facturé et ce qui reste créditable.

![Créer un avoir](img/31-avoir-creation.png)

1. Cochez la ligne concernée.
2. **Qté à créditer** : toute la quantité par défaut ; réduisez-la pour un avoir partiel
   (2 pièces rebutées sur 10).
3. **P.U HT crédité** : le prix facturé par défaut ; baissez-le pour un geste commercial
   (ici 26 € par pièce, soit 10 %).
4. Case **Remettre ces quantités dans le reste à facturer** : laissez-la cochée si les
   pièces reviennent ou seront refaites et refacturées ; décochez-la pour un geste
   commercial ou un rebut qui ne sera pas refait (ici, décochée).
5. Cliquez sur **Créer l'avoir**.

L'avoir s'ouvre au statut **En attente**. Passez-le à **Approuvée** une fois validé, ou à
**Refusée** s'il ne doit pas compter. Son PDF se trouve dans la carte Options ; il cite la
facture corrigée et sa date.

![Fiche avoir](img/32-avoir-fiche.png)

> ⚠️ On ne crédite jamais plus que ce que la facture porte, avoirs précédents compris, ni à
> un prix supérieur au prix facturé. Un avoir porte sur une seule facture et ne se supprime
> pas : vérifiez la sélection avant de cliquer.
>
> ⚠️ Une ligne **Déduction d'acompte** ne se reprend pas par avoir (elle est grisée). Et un
> acompte déjà déduit d'une facture se corrige par un avoir sur la facture finale, pas sur
> la facture d'acompte.
>
> 💡 Passé à **Refusée**, l'avoir reprend les quantités qu'il avait remises à facturer.
> Impossible si elles ont été refacturées entre-temps.
>
> 💡 Un avoir « En attente » ou « Approuvée » est déduit du reste dû de la facture dans
> les relances et l'encours client ; un avoir « Refusée » ne l'est pas.

---

## 10. Suivre l'encours client {#suivre-lencours-client}

Fiche société, onglet **Tableau de bord**, carte **Encours client** : ce que le client vous
doit (factures non soldées, brouillons compris) et ce qu'il a commandé sans être encore
facturé.

![Encours client](img/33-encours.png)

> 💡 Onglet « Détail » de la fiche, un **plafond d'encours** peut déclencher une alerte ou
> bloquer les nouvelles commandes et BL au-delà d'un montant. La facturation, elle, n'est
> jamais bloquée par le plafond.
>
> 💡 Les acomptes encore à déduire diminuent la part « commandes non facturées ».

---

## 11. Transmettre au comptable {#transmettre-au-comptable}

Menu **Votre entreprise › Imports/Exports**, onglet **Export FEC** :

![Export FEC](img/34-export-fec.png)

1. Cochez les **journaux** : ventes (VENT), achats (ACHAT) et encaissements (ENCAIS,
   décoché par défaut).
2. Choisissez la **période**, puis « Soumettre » : les écritures à exporter s'affichent.
3. Cochez les écritures, puis **CSV**, **XLS** ou **PDF**.

> ⚠️ L'export est **définitif** : les écritures exportées sortent de la liste et ne se
> réexportent pas. Faites un seul export par période et conservez le fichier.
>
> 💡 Une facture d'acompte et sa déduction sont passées au compte d'acompte client (4191
> par défaut) et non en produit.
>
> 💡 L'onglet « Exporter ligne de facture » produit la liste des lignes facturées, pour
> un tableur ou un autre logiciel.

---

## La facturation électronique {#la-facturation-electronique}

Menu **Votre entreprise › Intégrations**, carte **Facturation électronique (PDP)** :
la plateforme utilisée pour transmettre les factures et son état.

![Intégrations](img/35-integrations-pdp.png)

Quand une plateforme est configurée, chaque facture et facture d'acompte affiche une carte
**Facturation électronique** avec son statut (déposée, reçue, acceptée, payée…) et un
bouton de dépôt.

> ⚠️ Un numéro de facture déposé sur la plateforme est **consommé**, même si la facture
> est rejetée : une facture rejetée se corrige par une nouvelle facture, pas par un
> nouveau dépôt.

## Et ensuite ? {#et-ensuite}

- Régler les **conditions de paiement**, les comptes et les journaux : guide
  « Comptabilité — paramétrage et lien avec l'expert-comptable ».
- Traiter un **retour client** ou une non-conformité après livraison : guide « Qualité —
  non-conformités et contrôle ».

## Questions fréquentes {#questions-frequentes}

**Le BL ou la facture est refusé : « Dossier de fin de fabrication non validé ».**
La ligne citée exige un dossier qui n'est pas encore validé. Faites-le valider par une
personne habilitée (étape 1), ou levez l'exigence si elle n'a pas lieu d'être.

**Je ne vois pas le menu « Dossier » sur la commande.**
Il faut la permission de valider le dossier de fin de fabrication (rôle Admin par défaut).

**L'acompte n'est pas déduit de ma facture.**
Il n'est pas encore émis ou pas encore payé. Une fois le règlement enregistré, cliquez sur
« Recalculer la déduction d'acompte » tant que la facture est un brouillon ; sinon, il
sera déduit de la facture suivante.

**Je ne vois ni « PDF » ni « E-mail ».**
La facture est encore un brouillon : émettez-la (étape 6).

**Je ne peux plus changer le client ou l'échéance d'une facture.**
Elle est émise : ces informations partent chez le client et dans le Factur-X. Faites un
avoir, puis une nouvelle facture.

**L'étape « Payé » est refusée.**
Les règlements et les avoirs ne couvrent pas le total. Enregistrez le règlement dans
l'onglet « Règlements » : la facture passe seule à « Payé ».

**Ma facture n'apparaît pas dans les relances.**
Elle n'est pas échue, pas émise, ou déjà soldée. Avec le filtre « À relancer seulement »,
une facture déjà relancée au niveau de son retard n'apparaît pas non plus.

**L'échéance n'est pas celle que j'attendais.**
Elle suit la condition de paiement de la commande (onglet d'information de la commande).
Corrigez-la si besoin dans l'onglet « Facture info » tant que la facture est un brouillon.

**L'IBAN n'apparaît pas sur le PDF.**
Il n'est pas renseigné dans Votre entreprise › Réglage société. Rien n'est imprimé de ce
qui est vide.

**« Le champ code a déjà été pris » en créant la facture.**
Le numéro proposé dans « ID externe » est déjà utilisé : saisissez le numéro suivant et
recommencez.

**Le Factur-X ou l'e-mail est refusé.**
Il manque le SIREN, le n° de TVA ou l'adresse de votre société ou du client.

**Je veux facturer sans bon de livraison.**
Depuis la commande, cochez les lignes et cliquez sur « Nouvelle facture » : un BL est créé
automatiquement. Ne le faites pas si un BL existe déjà pour ces lignes.

**Une proforma, c'est quoi ?**
Un document de demande de paiement avant livraison (menu Factures › Proformas). Elle n'est
pas une facture : convertie, elle devient une facture brouillon avec son propre numéro, et
les acomptes payés de la commande y sont déduits.
