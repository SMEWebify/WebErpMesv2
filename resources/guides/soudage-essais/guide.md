---
title: Soudage, qualifications des soudeurs et essais / CND
summary: Créer un mode opératoire de soudage (DMOS) et y joindre son QMOS, suivre les qualifications et les confirmations semestrielles des soudeurs, rattacher le DMOS à l'opération de la gamme, puis saisir et viser les épreuves et contrôles non destructifs d'une ligne de commande, jusqu'au PV et à la NC.
category: Qualité
order: 20
duration: 25
icon: fas fa-fire
can: [welding-manage, quality-tests-edit, quality-tests-approve]
updated: 2026-12-04
---

**Objectif** : prouver qu'une pièce soudée a été faite selon un mode opératoire qualifié, par
un soudeur qualifié, et qu'elle a passé ses essais, avec un procès-verbal rangé dans le dossier
de la commande.

**Exemple utilisé** : l'atelier fabrique deux cuves de rétention en acier S235, épaisseur 6 mm,
soudées en MAG (procédé 135). On crée le mode opératoire, on enregistre la qualification du
soudeur, on rattache le mode opératoire à l'opération « Soudage cuve » de la gamme, puis on
saisit une épreuve hydraulique conforme et une radiographie non conforme.

## Avant de commencer {#avant-de-commencer}

- Les trois écrans sont dans le menu **Qualité** : « Modes opératoires de soudage »,
  « Soudeurs » et « Essais et CND ». Tout le monde peut les **lire**.
- Pour créer ou modifier un mode opératoire, une qualification ou un poinçon : droit
  **welding-manage**.
- Pour créer et saisir un essai : droit **quality-tests-edit**. Pour le viser : droit
  **quality-tests-approve**.
- Ces trois droits sont donnés au rôle Admin. Les autres rôles les reçoivent dans Votre société
  → Rôles et permissions. Sans le droit, la fiche s'affiche en lecture seule.
- Le soudeur doit exister comme **utilisateur** de l'ERP : c'est à lui qu'on rattache ses
  qualifications.
- L'essai se fait sur une **ligne de commande** d'une commande en cours, et l'opération de
  soudage doit figurer dans la gamme de cette ligne.

> 💡 Rien n'est jamais bloqué par ces écrans : un soudeur non qualifié peut démarrer une
> opération, un essai non conforme n'empêche ni le bon de livraison ni la facture. L'ERP
> **avertit et trace** ; la décision reste à la personne responsable.

## Vue d'ensemble {#vue-densemble}

```steps
Mode opératoire (DMOS) et QMOS
Qualification du soudeur
Confirmation tous les 6 mois
DMOS sur l'opération de la gamme
Atelier : carte Soudage et fiche suiveuse
Essai sur la ligne de commande
Visa et PV
NC si non conforme
```

---

## 1. Créer un mode opératoire {#creer-un-mode-operatoire}

Le mode opératoire de soudage (DMOS) décrit comment souder. Il s'appuie sur un QMOS, le
procès-verbal qui prouve que ce mode opératoire a été qualifié.

Menu **Qualité → Modes opératoires de soudage**. La liste est à gauche, la carte
« Nouveau mode opératoire » à droite :

1. **« Code DMOS »** : la référence de votre mode opératoire (ici `DMOS-135-…`). L'« Indice »
   est à côté.
2. **« Libellé »** : ce que l'on soude, en clair.
3. **« QMOS (n° du PV) »** : le numéro du procès-verbal de qualification.
4. **« Procédé (ISO 4063) »** : le code du procédé (111 électrode, 135 MAG, 141 TIG…). La liste
   propose les codes courants, un autre code reste accepté.
5. Cliquez sur **« Soumettre »**.

![Carte « Nouveau mode opératoire »](img/01-dmos-nouveau.png)

> ⚠️ **Le code ne change plus après la création** : il est cité par les gammes et par les
> pointages. Vérifiez-le avant de cliquer sur « Soumettre ».

### Compléter le domaine de validité

La fiche du mode opératoire s'ouvre. Complétez son domaine :

1. **« Type de joint »** : BW (bout à bout) ou FW (angle).
2. **« Groupe de matériau »** : par exemple FM1.
3. **« Épaisseur min. (mm) »** et
4. **« Épaisseur max. (mm) »**.
5. **« Positions »** : séparées par des espaces, par exemple `PA PF`.
6. Cliquez sur **« Mettre à jour »**.

![Fiche du mode opératoire : domaine de validité](img/02-dmos-domaine.png)

Ces champs servent à retrouver les soudeurs dont la qualification couvre ce mode opératoire
(section 7). Le « Métal d'apport » est affiché, mais il n'est pas comparé.

> 💡 Un mode opératoire ne se supprime pas. S'il n'est plus utilisé, décochez **« Actif »** puis
> « Mettre à jour » : il n'est plus proposé dans les gammes, mais reste lisible sur les
> anciennes opérations.

## 2. Joindre le QMOS {#joindre-le-qmos}

En bas de la fiche, la carte **« Documents (PV, DMOS, certificats) »** range les pièces du mode
opératoire :

1. choisissez le **« Type de document »** (ici « Contrôle qualité ») ;
2. déposez le fichier dans la zone, ou cliquez dessus pour le choisir.

![Joindre le QMOS](img/03-dmos-ged.png)

Le fichier apparaît dans la liste, sous son type :

![Le QMOS est rangé avec le mode opératoire](img/04-dmos-ged-depose.png)

> 💡 Déposez aussi le DMOS signé. Si le QMOS change de version, utilisez le bouton de
> remplacement du fichier : l'ancienne version reste consultable.

## 3. Enregistrer la qualification d'un soudeur {#enregistrer-une-qualification}

Menu **Qualité → Soudeurs**. Chaque soudeur a une carte avec ses qualifications ; la carte
« Nouvelle qualification » est à droite :

1. **« Soudeur »** : l'utilisateur concerné.
2. **« Norme »** : ISO 9606-1 est proposée.
3. **« Procédé (ISO 4063) »** : obligatoire.
4. **« Qualifié le »** : obligatoire.
5. **« Valable jusqu'au »** : la fin de validité du certificat. Laissez vide s'il n'a pas de
   date de fin (sa validité est alors maintenue par les confirmations).
6. Renseignez le **« N° de certificat »**, puis cliquez sur **« Soumettre »**.

![Carte « Nouvelle qualification »](img/05-qualif-nouvelle.png)

La fiche de la qualification s'ouvre. Complétez son domaine, comme pour le mode opératoire :

1. **« Produit (P tôle / T tube) »** ;
2. **« Type de joint »** ;
3. **« Groupe de matériau »** ;
4. les **épaisseurs** couvertes ;
5. les **« Positions »** qualifiées.

Ajoutez l'**« Examinateur / organisme »**, puis cliquez sur **« Mettre à jour »**. Joignez le
certificat dans la carte « Documents » en bas de page.

![Fiche de la qualification : domaine de validité](img/06-qualif-domaine.png)

> 💡 Laissez **« Désignation »** vide : l'ERP l'écrit lui-même à partir des champs
> (`ISO 9606-1 135 P BW FM1 …`). Remplissez-la seulement pour recopier la désignation exacte
> du certificat.

> ⚠️ Le soudeur d'une qualification ne se change pas : une qualification est délivrée à une
> personne. En cas d'erreur, décochez « Actif » et créez-en une nouvelle.

## 4. Confirmer la qualification tous les six mois {#confirmer-tous-les-six-mois}

La norme demande que l'employeur confirme tous les **6 mois** que le soudeur a bien soudé dans le
domaine de sa qualification. Sur la fiche de la qualification, la carte **« Confirmations
semestrielles »** l'enregistre.

Juste après la création, l'en-tête affiche ici **« Confirmation à faire »** (1) : la
**« Prochaine confirmation »** (2) tombe dans moins de 30 jours.

![État « Confirmation à faire »](img/07-qualif-a-confirmer.png)

Pour confirmer :

1. la **date** est celle du jour (vous pouvez la changer) ;
2. ajoutez un **commentaire**, par exemple les travaux qui le prouvent ;
3. cliquez sur **« Confirmer »**.

![Confirmer la qualification](img/08-qualif-confirmer.png)

La qualification repasse **« Valide »** (1), la confirmation est tracée avec son auteur (2) et la
prochaine échéance est repoussée de 6 mois. La carte **« Modes opératoires couverts »** (3)
liste les modes opératoires que cette qualification couvre.

![Qualification valide, confirmation tracée](img/09-qualif-valide.png)

> ⚠️ La date de confirmation ne peut être **ni dans le futur, ni avant la date de
> qualification**, et une qualification désactivée ne se confirme pas : l'ERP refuse avec un
> message.

## 5. Lire l'état d'une qualification {#etats-des-qualifications}

L'état est recalculé chaque jour, il n'est jamais saisi :

| État | Signification |
|---|---|
| **Valide** (vert) | Dans ses dates, confirmation à jour |
| **Échéance proche** (orange) | La fin de validité arrive dans moins de 30 jours |
| **Confirmation à faire** (orange) | La prochaine confirmation arrive dans moins de 30 jours |
| **Confirmation en retard** (rouge) | La date de prochaine confirmation est passée |
| **Échue** (rouge) | La date « Valable jusqu'au » est passée |
| **Retirée** (gris) | La qualification a été désactivée |

La **prochaine confirmation** = date de la dernière confirmation (à défaut, date de
qualification) + 6 mois.

> 💡 Un soudeur peut souder sous une qualification « Valide », « Échéance proche » ou
> « Confirmation à faire ». Avec « Confirmation en retard », « Échue » ou « Retirée », l'écran de
> l'atelier l'avertit (section 9).

## 6. Poinçon et liste des soudeurs {#poincon-et-liste-des-soudeurs}

Le **poinçon** est la marque que le soudeur frappe près de sa soudure. Dans la liste
**Soudeurs**, il se saisit dans l'en-tête de la carte du soudeur :

1. tapez le poinçon (ici `S07`) ;
2. cliquez sur la **disquette**.

![Saisir le poinçon](img/10-soudeur-poincon.png)

La carte liste ensuite chaque qualification avec sa **« Prochaine confirmation »** (1) et son
**« État »** (2) : c'est l'écran à consulter pour préparer les confirmations à venir.

![Liste des qualifications d'un soudeur](img/11-soudeurs-liste.png)

> ⚠️ Un poinçon est **unique** : deux soudeurs ne peuvent pas avoir le même. Le poinçon apparaît
> à côté du nom du soudeur dans les essais.

## 7. Qui peut souder ce mode opératoire ? {#soudeurs-qualifies-dun-mode-operatoire}

Revenez sur la fiche du mode opératoire. La carte **« Soudeurs qualifiés pour ce mode
opératoire »** (1) liste les soudeurs dont une qualification active le couvre, avec leur
poinçon et leur état.

![Soudeurs qualifiés pour le mode opératoire](img/12-dmos-soudeurs.png)

Une qualification **couvre** un mode opératoire quand :

- le procédé est le même ;
- le type de joint convient (une qualification BW couvre aussi le FW) ;
- le groupe de matériau est le même ;
- les épaisseurs (et le diamètre) du mode opératoire sont dans celles de la qualification ;
- chaque position du mode opératoire figure sur la qualification.

> ⚠️ Ce contrôle est **simplifié** : un champ vide d'un côté n'est pas comparé, le métal
> d'apport et les tables d'équivalence de la norme ne sont pas vérifiés. La personne qualifiée
> en soudage reste juge.

## 8. Rattacher le mode opératoire à l'opération de la gamme {#dmos-sur-la-gamme}

Ouvrez la gamme de la ligne de commande (fiche commande, onglet « Lignes », menu de la ligne
→ « Tâches », puis « Gérer les tâches »). Sur l'opération de soudage, ouvrez le menu **⋮** puis
**« Modifier »** :

1. dans **« Mode opératoire de soudage (DMOS) »**, choisissez le mode opératoire ;
2. cliquez sur **« Mettre à jour »**.

![Choisir le mode opératoire sur l'opération](img/13-gamme-dmos.png)

> ⚠️ Le champ n'apparaît que s'il existe **au moins un mode opératoire actif**. Il n'est pas
> proposé sur les gammes de modèle (Méthodes) : choisissez le mode opératoire sur la gamme de
> la ligne.

> 💡 Le mode opératoire suit la gamme : il est recopié quand la gamme est copiée (duplication,
> conversion du devis en commande). À chaque pointage, l'ERP garde le mode opératoire et le
> soudeur qui a pointé.

## 9. À l'atelier : la carte « Soudage » {#ecran-tache-soudage}

Sur l'écran de suivi de l'opération, la carte **« Soudage »** (1) rappelle le mode opératoire,
le QMOS, le procédé, les positions et le métal d'apport.

Quand **la personne connectée** n'a aucune qualification utilisable qui couvre ce mode
opératoire, un **avertissement** orange s'affiche dans la carte. Au clic sur **« Play »** (2),
l'ERP redemande : « Démarrer quand même ? ».

![Carte « Soudage » et avertissement](img/14-tache-soudage.png)

> ⚠️ C'est un **avertissement, jamais un blocage** : le soudeur peut démarrer. L'avertissement
> concerne celui qui est connecté sur le poste ; si un opérateur pointe pour un autre, la
> vérification ne porte pas sur le bon soudeur.

## 10. La fiche suiveuse {#fiche-suiveuse}

Le bouton **« Fiche suiveuse »** (1) de l'écran de suivi imprime la fiche de la commande. On la
trouve aussi sur la fiche commande, onglet d'informations (icône « i »), ligne « Fiche
suiveuse », bouton « Print ».

![Bouton « Fiche suiveuse »](img/15-tache-fiche-suiveuse.png)

Sous l'opération de soudage, une ligne **« Mode opératoire de soudage »** (1) rappelle le mode
opératoire et laisse une case pour le **poinçon du soudeur**.

![Fiche suiveuse : ligne du mode opératoire](img/16-fiche-suiveuse-dmos.png)

> 💡 Une opération sans mode opératoire s'imprime exactement comme avant. Si votre société
> utilise une fiche suiveuse personnalisée, cette ligne n'y figure pas tant que le modèle n'a
> pas été adapté.

---

## 11. Créer un essai {#creer-un-essai}

Menu **Qualité → Essais et CND**. Un essai porte sur une ligne de commande : épreuve
hydraulique, épreuve pneumatique, étanchéité, contrôle visuel (VT), ressuage (PT),
magnétoscopie (MT), radiographie (RT) ou ultrasons (UT). Dans la carte **« Nouvel essai »** :

1. **« Ligne de commande »** : les lignes des commandes en cours, regroupées par commande ;
2. **« Type »** ;
3. cliquez sur **« Soumettre »**.

![Carte « Nouvel essai »](img/17-essai-nouveau.png)

L'essai reçoit un numéro `ESS-…` et sa fiche s'ouvre, avec la **norme d'essai** proposée selon
le type (EN 13445-5 pour une épreuve hydraulique, EN ISO 17636-1 pour une radiographie…).

## 12. Saisir l'essai {#saisir-lessai}

La fiche se remplit de haut en bas. Carte **« Objet de l'essai »** :

1. **« Opération »** : l'opération de la gamme contrôlée (ici « Soudage cuve ») ;
2. **« Repère de soudure / zone »** et le repère de la pièce ;
3. **« Soudeur »** : son poinçon est affiché entre parenthèses.

![Objet de l'essai](img/18-essai-objet.png)

Carte **« Méthode »** : critère d'acceptation, étendue (« 100 % », « 10 % des soudures »…) et,
pour une épreuve, les **conditions d'épreuve** (pressions, unité, maintien, température,
fluide). Pour un contrôle non destructif, la carte demande la **technique** à la place.

Puis :

1. **« Opérateur (salarié) »**, ou un **intervenant extérieur** avec sa certification ;
2. **« Appareil »** : manomètre, détecteur… L'échéance d'étalonnage est affichée dans la liste ;
3. **« Date de l'essai »** ;
4. **« Résultat »** : « À rendre », « Conforme » ou « Non conforme ».

Notez le **constat**, puis cliquez sur **« Enregistrer »** en bas de la fiche.

![Intervenant, appareil, date et résultat](img/19-essai-resultat.png)

> ⚠️ L'**opération** doit appartenir à la ligne de commande de l'essai, sinon l'enregistrement
> est refusé.

> 💡 Des avertissements jaunes, jamais bloquants, s'affichent en haut de la fiche : appareil
> dont l'étalonnage était échu à la date de l'essai, intervenant extérieur sans certification,
> essai non conforme sans NC. L'échéance d'étalonnage est **gardée telle qu'elle était** au
> moment de l'essai.

Joignez les films, photos ou le rapport de l'intervenant dans la carte « Documents » en bas de
la fiche.

## 13. Viser l'essai et obtenir le PV {#viser-lessai}

Tant qu'il manque le résultat, la date ou l'opérateur, la carte **« Visa »** les liste sous
« À compléter avant le visa » et le bouton est grisé. Une fois l'essai complet, cliquez sur
**« Viser l'essai »** (1), puis confirmez.

![Viser l'essai](img/20-essai-viser.png)

Après le visa :

1. un bandeau rappelle qui a visé et quand : **l'essai ne se modifie plus** ;
2. le bouton **« PV »** ouvre le procès-verbal.

![Essai visé et bouton PV](img/21-essai-vise.png)

Le PV reprend le client, la commande, la ligne, l'opération, les repères, le soudeur, la
méthode, l'intervenant, l'appareil, le résultat et les visas. Il est rangé dans les documents
de **la ligne de commande** (type « Contrôle qualité ») et dans ceux de l'essai.

![Le procès-verbal d'essai](img/22-essai-pv.png)

> ⚠️ **Le visa est définitif** : l'essai est figé et son PV n'est jamais refait. Relisez la
> fiche avant de viser. Pour corriger un essai visé, saisissez un nouvel essai.

## 14. Essai non conforme : ouvrir une NC {#essai-non-conforme}

Ici, la radiographie de la soudure S3 révèle un manque de pénétration. Le résultat est passé à
**« Non conforme »** et la fiche est enregistrée :

1. un avertissement rappelle « Essai non conforme sans NC ouverte » ;
2. la carte **« NC liée »** propose **« Ouvrir une NC »**.

![Essai non conforme](img/23-essai-non-conforme.png)

Un clic crée la non-conformité (code `NC-ESS-…`), préremplie avec l'essai, la norme, le critère,
le constat, l'opérateur, la commande et l'opération. Les personnes abonnées aux notifications
de non-conformité sont prévenues.

![NC créée et liée à l'essai](img/24-essai-nc.png)

La NC se traite ensuite dans **Qualité → Non conformités** (voir le guide « Qualité —
non-conformités et contrôle »).

> 💡 Un essai n'ouvre qu'**une seule NC**. Le bouton reste disponible après le visa : vous
> pouvez viser le PV non conforme et ouvrir la NC ensuite.

## 15. Suivre les essais {#liste-des-essais}

La liste **Essais et CND** se filtre par type, par résultat, par texte (numéro d'essai, repère,
commande) et par la case **« À viser »** (1), qui ne garde que les essais pas encore visés.
Chaque ligne montre le résultat et, une fois visé, la date et l'auteur du visa (2, 3).

![Liste des essais](img/25-essais-liste.png)

---

## Et ensuite ? {#et-ensuite}

- Traiter la NC ouverte depuis l'essai : analyse, retouche, dérogation éventuelle (guide
  « Qualité — non-conformités et contrôle »).
- Relancer un nouvel essai sur la soudure reprise, puis le viser.
- Consulter régulièrement la liste **Soudeurs** pour confirmer à temps les qualifications
  « Confirmation à faire ».
- Retrouver les PV dans les documents de la ligne de commande, pour constituer le dossier
  remis au client.

## Questions fréquentes {#questions-frequentes}

**Je ne vois pas la carte « Nouveau mode opératoire » (ou « Nouvelle qualification »).**
Il vous manque le droit **welding-manage** : les écrans s'affichent en lecture seule.

**Le champ « Mode opératoire de soudage (DMOS) » n'apparaît pas dans la gamme.**
Aucun mode opératoire n'est actif, ou vous êtes sur une gamme de modèle (Méthodes). Créez ou
réactivez un mode opératoire, puis modifiez l'opération sur la gamme de la ligne.

**Le soudeur est qualifié mais n'apparaît pas dans « Soudeurs qualifiés pour ce mode
opératoire ».**
Un des critères ne correspond pas : procédé, joint, groupe de matériau, épaisseurs, diamètre ou
positions. Comparez les deux fiches. Vérifiez aussi que la qualification est active.

**L'écran de l'atelier avertit un soudeur pourtant qualifié.**
L'avertissement porte sur la personne connectée. Si le soudeur pointe sous le compte d'un autre,
c'est ce compte qui est vérifié. Vérifiez aussi l'état de sa qualification (confirmation en
retard, échue).

**L'ERP refuse ma confirmation.**
La date est dans le futur, antérieure à la qualification, ou la qualification est désactivée.

**La ligne de commande n'est pas proposée pour un nouvel essai.**
Seules les lignes article des commandes en cours sont proposées (pas les titres, sous-totaux ou
textes, ni les commandes livrées ou annulées).

**Le bouton « Viser l'essai » est grisé ou absent.**
Grisé : le résultat est « À rendre », ou la date ou l'opérateur manquent. Absent : il vous
manque le droit **quality-tests-approve**, ou l'essai est déjà visé.

**Je me suis trompé après le visa.**
Un essai visé ne se modifie plus et son PV n'est pas refait. Saisissez un nouvel essai qui
remplace le précédent, et expliquez-le dans son commentaire.

**Un essai non conforme bloque-t-il la livraison ?**
Non. Ni le bon de livraison ni la facture ne lisent les essais. C'est la NC et, si besoin, une
dérogation qui encadrent la suite.
