---
title: Leads, relances et suivi commercial
summary: Transformer un e-mail reçu en lead, compléter le prospect (répertoire Sirene), ouvrir une opportunité, noter appels et rendez-vous, relancer après un devis perdu, écrire au client avec votre signature et relire ce qui est parti.
category: Ventes
order: 12
duration: 20
icon: fas fa-bell
can: [leads-menu, opportunities-menu]
updated: 2026-12-04
---

**Objectif** : ne laisser filer aucune demande. Un e-mail reçu devient un lead en un geste,
chaque appel et chaque rendez-vous est noté sur la fiche du client, et un devis perdu
laisse derrière lui une date de relance.

**Exemple utilisé** : la Chaudronnerie Lemoine demande par e-mail le prix de 40 supports
en inox pliés. On en fait un lead, on complète la fiche, on note un appel et un
rendez-vous, puis le devis est perdu (projet repoussé) et on programme une relance.

> 💡 Ce guide s'arrête au devis. Pour la suite (lignes, gamme, commande, livraison,
> facture), voyez le guide « Du prospect à la facture ».

## Avant de commencer {#avant-de-commencer}

- Vous devez avoir accès aux menus Leads, Tiers et Opportunités, et au menu Devis pour
  la partie « devis perdu ».
- Les **motifs de perte** se gèrent dans Méthodes › Motifs de perte. Sans motif actif,
  la fenêtre de l'étape 8 ne s'ouvre pas.
- Pour écrire depuis l'ERP, l'envoi des e-mails doit être réglé par votre administrateur
  (Votre entreprise › Configuration e-mail).
- Facultatif : la **recherche dans le répertoire Sirene** (étape 3) est active par défaut ;
  votre administrateur peut l'avoir coupée. La **dictée de lead** demande un fournisseur
  d'intelligence artificielle réglé dans Intégrations › IA.

## Vue d'ensemble {#vue-densemble}

```steps
E-mail reçu
Lead et prospect
Fiche complétée
Opportunité
Appels et rendez-vous
Devis
Perdu : relance programmée
E-mail au client
```

## 1. Créer un lead depuis un e-mail {#lead-depuis-un-email}

L'ERP ne lit pas votre boîte aux lettres : c'est vous qui lui donnez l'e-mail. Il en tire
l'expéditeur, l'objet, la date et le texte, et range l'e-mail d'origine dans le lead.

Enregistrez d'abord l'e-mail sur votre poste : depuis Outlook, faites-le glisser vers le
bureau ou un dossier (fichier `.msg`) ; depuis Thunderbird ou un webmail, « Enregistrer
sous » (fichier `.eml`).

![Liste des leads](img/01-leads-boutons.png)

1. Menu **Leads**, onglet « Liste des leads ». Cliquez sur « Déposer un e-mail ».
2. « Dicter une piste » n'apparaît que si l'intelligence artificielle est réglée (voir
   l'encadré plus bas).

![Fenêtre de dépôt](img/02-depot-email.png)

1. Glissez le fichier dans le cadre, ou cliquez dedans pour le choisir. Le lead s'ouvre
   aussitôt.

> 💡 Plus rapide : lâchez le fichier `.eml` ou `.msg` directement sur la liste des leads,
> sans ouvrir la fenêtre.

![Lead créé](img/03-piste-creee.png)

1. L'**objet** du lead reprend celui de l'e-mail.
2. La date de réception de l'e-mail.
3. L'adresse de l'expéditeur.

Le lead est à votre nom, avec la source « E-mail ». L'ERP a cherché l'expéditeur dans vos
contacts, puis une société qui a des contacts sur le même nom de domaine. S'il ne trouve
rien, il crée une **société prospect** avec le contact et une adresse « à compléter ».

![Carte Options](img/04-piste-options.png)

La carte « Options » du lead propose :

1. « Nouvelle opportunité » : ouvrir l'affaire sans devis pour l'instant ;
2. « Créer le devis » : opportunité et devis d'un seul clic (étape 7) ;
3. « E-mail » : répondre au contact (étape 9).

![Documents du lead](img/05-piste-documents.png)

1. L'e-mail d'origine est rangé dans les documents du lead, avec ses pièces jointes.
2. Un clic dessus l'affiche : expéditeur, destinataire, date et texte.

> ⚠️ Un même e-mail déposé deux fois ne crée pas deux leads : l'ERP rouvre le lead déjà
> créé.

> ⚠️ Pour les messageries grand public (Gmail, Orange, Outlook.com…), l'ERP ne regroupe
> pas les expéditeurs par nom de domaine : chaque nouvelle adresse donne un nouveau
> prospect. Vérifiez qu'il n'existe pas déjà avant de le compléter.

**Dicter un lead.** Après un appel, le bouton « Dicter une piste » permet de raconter
l'échange (au micro ou au clavier). L'intelligence artificielle prépare la fiche (société,
contact, besoin, urgence), vous la relisez, et rien n'est enregistré avant « Créer la
piste ». Le bouton n'apparaît que si votre administrateur a réglé un fournisseur
d'intelligence artificielle **et** autorisé l'envoi de données personnelles.

![Dicter une piste](img/06-dictee-piste.png)

## 2. Compléter le prospect {#completer-le-prospect}

Le prospect créé par un e-mail est volontairement incomplet. Ouvrez-le depuis le lead
(menu Tiers, ou clic sur le nom du client) avant d'aller plus loin.

![Nom du prospect](img/07-prospect-nom.png)

1. Onglet « Détail » : la société porte le **nom de l'expéditeur** (ici « Paul Lemoine »),
   pas celui de son entreprise.

> ⚠️ Renommez toujours la société : c'est ce nom qui sera imprimé sur le devis, puis sur la
> facture.

![Prospect renommé](img/08-prospect-renomme.png)

1. Saisissez la raison sociale dans « Nom du tiers », puis cliquez sur « Mettre à jour ».

Dans la même page, la carte « Informations administratives » propose « Préremplir depuis le
répertoire Sirene » : tapez le SIRET ou le nom pour reprendre SIREN, code NAF et numéro de
TVA (voir l'étape 3). Complétez enfin l'adresse « à compléter » dans l'onglet « Adresse ».

> ⚠️ L'adresse « à compléter » est vide : sans adresse réelle, le devis puis la facture
> partiraient sans adresse.

## 3. Créer une société avec le répertoire Sirene {#societe-sirene}

Pour une société que vous saisissez vous-même, inutile de recopier ses informations
légales : l'ERP les cherche dans le répertoire Sirene de l'État.

![Recherche Sirene](img/09-sirene-recherche.png)

1. Menu **Tiers**, onglet « Liste des Tiers », « Ajouter un tiers ». En haut de la
   fenêtre, tapez un SIRET, un SIREN ou au moins 3 lettres du nom, puis « Rechercher ».
2. Choisissez le bon établissement et cliquez sur « Reprendre ». Le badge « Siège » ou
   « Établissement » indique lequel ; « Fermée » signale une entreprise ou un établissement
   fermé.

![Fiche préremplie](img/10-sirene-repris.png)

1. Le bandeau rappelle que rien n'est encore enregistré.
2. Le nom du tiers est repris…
3. … ainsi que le SIREN, le code NAF et le numéro de TVA intracommunautaire.
4. L'adresse sera créée comme adresse par défaut (la croix permet de ne pas la créer).
5. Relisez, choisissez l'utilisateur responsable, puis « Enregistrer ».

> ⚠️ Le numéro de TVA est **calculé** à partir du SIREN : le répertoire ne dit pas si
> l'entreprise est assujettie. Vérifiez-le en cas de doute.

> 💡 Si le répertoire ne répond pas, un message le signale : saisissez les informations à
> la main, rien n'est bloqué.

## 4. Ouvrir une opportunité depuis la fiche société {#opportunite-depuis-la-societe}

Une opportunité regroupe tout ce qui concerne une affaire : devis, activités, rendez-vous,
documents. Sans passer par un lead, vous pouvez l'ouvrir depuis la fiche du client.

![Nouvelle opportunité](img/11-societe-nouvelle-opportunite.png)

1. Fiche de la société, onglet « Détail » : cliquez sur « Nouvelle opportunité ».
   L'opportunité s'ouvre, avec le contact et l'adresse par défaut de la société.

> ⚠️ La société doit avoir au moins un contact et une adresse, sinon un message vous
> demande de les ajouter d'abord.

![Responsable de l'opportunité](img/12-opportunite-responsable.png)

1. Onglet « Opportunité info » : le **Responsable** est celui qui crée l'opportunité. Pour
   confier l'affaire à un collègue, choisissez-le ici puis « Mettre à jour » en bas de la
   carte.

Le nouveau responsable est prévenu (cloche, et e-mail s'il l'a demandé dans les
notifications de son profil). Personne n'est prévenu quand vous vous désignez vous-même.

## 5. Noter les activités et les rendez-vous {#activites-commerciales}

L'onglet « Activités commerciales » de la fiche société garde tout le suivi du client :
appels à passer, e-mails, rendez-vous, **avec ou sans opportunité**. Une relance de client
fidèle n'a pas besoin d'affaire en cours.

![Nouvelle activité](img/13-activite-nouvelle.png)

1. Onglet « Activités commerciales », carte « Nouvelle activité » : un libellé clair
   (« Rappeler l'acheteur pour le plan »).
2. « Opportunité » : laissez « Aucune (relance du client) » pour un suivi du client seul,
   ou choisissez l'affaire concernée.
3. Le type : appel téléphonique, envoi d'e-mail, avant-vente…
4. La date d'échéance. Choisissez aussi la priorité et le responsable, puis cliquez sur
   « Soumettre » en bas de la carte.

![Nouvel événement](img/14-evenement-nouveau.png)

Plus bas, la carte « Nouvel événement » sert aux rendez-vous :

1. Le libellé du rendez-vous.
2. L'opportunité, si le rendez-vous concerne une affaire.
3. Le type : rendez-vous commercial, visite sur site, réunion interne…
4. Les dates de début et de fin, puis « Soumettre ».

![Liste des activités](img/15-activites-liste.png)

1. L'activité apparaît dans la liste. La colonne « Opportunité » affiche « Client seul »
   quand elle n'est rattachée à aucune affaire. Le bouton de modification, en fin de
   ligne, permet de la passer à « Fermé » une fois faite.

> 💡 Les activités et événements d'une opportunité se retrouvent aussi dans ses onglets
> « Activités » et « Événements » : c'est la même liste, vue depuis l'affaire.

## 6. Le calendrier commercial {#calendrier-commercial}

Le calendrier rassemble les activités et rendez-vous de tous les clients.

![Accès au calendrier](img/16-opportunites-calendrier-bouton.png)

1. Menu **Opportunités** : bouton « Calendrier commercial » en haut à droite.

![Calendrier commercial](img/17-calendrier-commercial.png)

1. Filtrez par commercial (« Tous les utilisateurs » par défaut)…
2. … et par nature : activités, événements, ou les deux.
3. Chaque couleur correspond à un type (légende en haut). Un clic sur une entrée ouvre la
   fiche concernée : l'opportunité, ou l'onglet « Activités commerciales » du client.

## 7. Faire le devis d'un clic {#devis-depuis-le-lead}

Quand la demande est claire, inutile de créer l'opportunité puis le devis à la main.

Sur le lead, carte « Options », cliquez sur « Créer le devis ».

![Devis créé](img/18-devis-cree.png)

1. Le devis s'ouvre à l'état **Ouvert**. Une opportunité a été créée au passage (libellé =
   objet de l'e-mail), et le lead passe « Converti ». Le fil en haut de la fiche relie
   lead, opportunité et devis.

Vous pouvez maintenant saisir les lignes : voyez le guide « Du prospect à la facture »,
étape 5.

## 8. Devis perdu : motif et relance {#devis-perdu-relance}

Un devis refusé n'est pas une affaire finie : le client reviendra peut-être. Au moment de
le passer « Perdu », l'ERP propose de programmer la relance.

![Motif et relance](img/19-motif-relance.png)

Sur le devis, cliquez sur la flèche « Perdu ». La fenêtre « Devis perdu : pourquoi ? »
s'ouvre :

1. Le **motif** (obligatoire) et, si besoin, un commentaire (concurrent retenu, écart de
   prix…).
2. « **Relancer le client le** » : facultatif. Choisissez la date de la relance.
3. Cliquez sur « Enregistrer ».

![Relance créée](img/20-relance-creee.png)

1. Un **appel téléphonique** « Relance devis … » est créé à la date choisie, sur la fiche
   du client, rattaché à l'opportunité du devis et confié au commercial du devis. Il
   apparaît aussi dans le calendrier commercial.

> ⚠️ La date de relance ne peut pas être passée.

> 💡 Oublié de programmer la relance ? Le motif affiché sous les flèches du devis perdu
> se modifie avec « Modifier », et la fenêtre propose de nouveau la date de relance.
> Une opportunité passée « Perdue » offre la même fenêtre.

## 9. Écrire au client depuis l'ERP {#ecrire-au-client}

Depuis un lead, une opportunité ou un document (devis, commande, facture…), le bouton
« E-mail » ouvre un message déjà rempli. L'envoi est gardé dans l'historique du client.

### 9.1 Votre signature

Une fois pour toutes, enregistrez votre signature.

![Signature](img/21-signature.png)

1. Cliquez sur votre nom en haut à droite, puis sur « Profil », onglet « E-mail ».
   Saisissez votre signature.
2. Cliquez sur « Mettre à jour ».

> 💡 Un logo collé dans l'éditeur est souvent bloqué par Gmail et Outlook : préférez une
> image insérée par son adresse web (https://…).

### 9.2 Les modèles et leurs variables

Les textes proposés viennent des modèles d'e-mail (Votre entreprise › Template de mail),
un par type de document. Dans un modèle, des **variables** sont remplacées à l'ouverture
de l'écran d'envoi.

![Variables](img/22-variables.png)

1. `{client}`, `{contact}`, `{code}` (numéro du document), `{libelle}`, `{utilisateur}`,
   `{entreprise}`, `{signature}`. Sans `{signature}` dans le modèle, votre signature est
   ajoutée à la fin du message.

### 9.3 L'écran d'envoi

![Écran d'envoi](img/23-email-piste.png)

1. L'objet : pour un lead ou une opportunité, son libellé (ici l'objet de l'e-mail reçu).
2. Le message, avec votre signature. Vous pouvez tout modifier.
3. Cliquez sur « Soumettre » pour envoyer.

> ⚠️ Ce que vous voyez est ce qui part : les variables sont remplacées à l'ouverture, rien
> n'est recalculé à l'envoi. Si vous changez le contact du document, rouvrez l'écran.

> 💡 Un lead ou une opportunité n'a pas de PDF : seul votre message part (avec la pièce
> jointe facultative). Depuis un devis ou une facture, le PDF est joint.

## 10. Relire un e-mail envoyé {#relire-un-email}

Chaque fiche (lead, opportunité, devis, commande, facture…) garde la carte « Email
attachés » : la liste de ce qui est parti depuis cette fiche.

![Email attachés](img/24-emails-attaches.png)

1. Dépliez la carte « Email attachés » (le « + » de son en-tête) et cliquez sur un envoi.
   Le trombone signale une pièce jointe ; une enveloppe rouge, un envoi en échec.

![Message relu](img/25-email-relu.png)

1. Le destinataire, la date, l'expéditeur et le message tel qu'il est parti. Le **PDF
   joint est celui qui a été envoyé**, pas une réimpression du document d'aujourd'hui :
   en cas de litige, c'est la preuve de ce que le client a reçu.

> 💡 Les envois antérieurs au 1er décembre 2026 affichent « PDF non archivé » : le
> document n'était pas encore gardé à l'envoi.

## Et ensuite ? {#et-ensuite}

- **Chiffrer le devis** (lignes, gamme, prix) puis le transformer en commande : guide
  « Du prospect à la facture ».
- **Réviser ou décliner un devis**, analyser les pertes commerciales par motif : guide
  « Devis avancé ».
- **Suivre l'affaire** sur l'onglet « Synthèse » de l'opportunité : devis, commandes,
  points bloquants.
- **Relancer les factures échues** : menu Factures › Relances.

## Questions fréquentes {#questions-frequentes}

**Le bouton « Déposer un e-mail » refuse mon fichier.**
Seuls les fichiers `.eml` et `.msg` sont acceptés. Depuis Outlook, faites d'abord glisser
l'e-mail vers le bureau, puis déposez le fichier obtenu.

**Le lead s'est rattaché à la mauvaise société.**
L'ERP a reconnu l'adresse de l'expéditeur chez un contact existant, ou son nom de domaine.
Corrigez le tiers, l'adresse et le contact dans la carte « Informations » du lead, puis
« Mettre à jour ».

**Je ne vois pas « Dicter une piste ».**
Aucun fournisseur d'intelligence artificielle n'est réglé, ou l'envoi de données
personnelles ne lui est pas autorisé (Intégrations › IA). Voyez votre administrateur.

**« Nouvelle opportunité » affiche « Ajoutez d'abord un contact et une adresse ».**
La société n'a pas encore de contact ou d'adresse : ajoutez-les dans les onglets
« Contacts » et « Adresse » de sa fiche.

**La fenêtre de motif ne propose pas « Relancer le client le ».**
Elle ne s'ouvre que si au moins un motif de perte est actif (Méthodes › Motifs de perte).

**Mon collègue n'a pas reçu l'e-mail de la nouvelle opportunité.**
La cloche le prévient toujours ; l'e-mail seulement s'il l'a demandé dans ses préférences
de notification (son profil).

**Ma signature n'apparaît pas dans le message.**
Elle s'ajoute à l'ouverture de l'écran d'envoi : enregistrez-la d'abord (étape 9.1), puis
rouvrez l'écran.
