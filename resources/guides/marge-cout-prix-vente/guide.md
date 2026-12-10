---
title: Marge sur le coût ou sur le prix de vente
summary: Pourquoi la carte « Marge (interne) » du devis affiche deux pourcentages pour la même marge, lequel utiliser pour fixer un prix ou lire un résultat, et comment passer de l'un à l'autre.
category: Ventes
order: 16
duration: 5
icon: fas fa-percentage
can: quotes-menu
updated: 2026-12-10
---

**Objectif** : lire sans se tromper les deux pourcentages de la carte « Marge (interne) »
d'un devis, et ne plus confondre « 30 % de marge » dit par un commercial et « 30 % de
marge » dit par un comptable.

**Exemple utilisé** : un devis dont le coût de revient est de **7 679,40 €** et le prix de
vente HT de **10 752,49 €**.

## Une seule marge, deux pourcentages {#deux-pourcentages}

La marge en euros est toujours la même :

> 10 752,49 € (prix de vente) − 7 679,40 € (coût) = **3 073,09 €**

Ce qui change, c'est le montant **par lequel on la divise** :

| Ligne de la carte | Calcul | Résultat | Ce qu'elle dit |
|---|---|---|---|
| **Marge / coût** | 3 073,09 ÷ 7 679,40 | **40,02 %** | « Je vends 40 % plus cher que ce que ça me coûte. » |
| **Marge / prix de vente** | 3 073,09 ÷ 10 752,49 | **28,58 %** | « Sur 100 € facturés, 28,58 € me restent. » |

Les deux sont justes : ce sont deux façons de regarder le même devis.

> 💡 Le pourcentage sur le coût est **toujours plus grand** que celui sur le prix de vente,
> puisqu'on divise la même marge par un montant plus petit.

## Lequel utiliser ? {#lequel-utiliser}

**Marge / coût — pour fixer un prix.** On part du coût et on ajoute un pourcentage :
prix de vente = coût × (1 + taux). Ici : 7 679,40 × 1,4002 = 10 752,49 €.
On l'appelle aussi *taux de marge* ou *coefficient* (1,40). C'est celui qu'utilise l'ERP
partout où il calcule un prix :

- la marge des **postes de charge** (Méthodes) ;
- le champ « Recalculer les prix » de la carte, qui fixe tous les prix du devis à partir
  des coûts ;
- la colonne « Marge » des lignes du devis ;
- le **seuil d'alerte** réglé par votre administrateur (pourcentage en rouge).

**Marge / prix de vente — pour lire un résultat.** C'est la part du chiffre d'affaires qui
reste une fois le coût payé. On l'appelle aussi *taux de marque*. C'est celle que regardent
en général le comptable, le dirigeant ou le banquier, et celle des comptes de résultat.

## Le piège à éviter {#piege}

Une consigne du type « on doit faire **30 % de marge** » ne veut rien dire tant qu'on ne
sait pas sur quoi.

- Si la consigne parle du **prix de vente** et que vous saisissez 30 dans « Recalculer les
  prix » (qui travaille sur le **coût**), vous n'obtenez que **23,08 %** du prix de vente.
- Pour obtenir vraiment 30 % du prix de vente, il faut saisir **42,86**.

> ⚠️ Avant de saisir un taux dans « Recalculer les prix », vérifiez que l'objectif est bien
> exprimé **sur le coût**. Sinon, convertissez-le avec le tableau ci-dessous.

## Tableau de correspondance {#tableau-de-correspondance}

| Marge / coût (à saisir) | Marge / prix de vente (obtenue) | Coefficient |
|---|---|---|
| 10 % | 9,09 % | 1,10 |
| 20 % | 16,67 % | 1,20 |
| 25 % | 20,00 % | 1,25 |
| 30 % | 23,08 % | 1,30 |
| 40 % | 28,57 % | 1,40 |
| 42,86 % | 30,00 % | 1,43 |
| 50 % | 33,33 % | 1,50 |
| 66,67 % | 40,00 % | 1,67 |
| 100 % | 50,00 % | 2,00 |

## Passer de l'un à l'autre {#passer-de-l-un-a-l-autre}

Avec les taux écrits en décimal (40 % = 0,40) :

- **marge / prix de vente** = marge sur coût ÷ (1 + marge sur coût)
  → 0,40 ÷ 1,40 = 0,2857, soit **28,57 %** ;
- **marge / coût** = marge sur prix ÷ (1 − marge sur prix)
  → 0,30 ÷ 0,70 = 0,4286, soit **42,86 %**.

## Questions fréquentes {#questions-frequentes}

**Le client voit-il ces chiffres ?**
Non. La carte est interne : aucun document imprimé ni envoyé au client ne montre la marge.

**Pourquoi la marge me paraît-elle trop belle ?**
Une ligne sans coût de revient (ni gamme ni nomenclature) est comptée avec un coût nul :
elle gonfle les deux pourcentages. La carte le signale (« 2 lignes sans coût de revient »).
Voir le guide « Devis avancé », étape « Vérifier la marge ».

**Le prix de vente utilisé tient-il compte des remises ?**
Oui : c'est le prix de vente HT des lignes, remise de chaque ligne déduite. Lors d'un « Recalculer
les prix », la remise de chaque ligne est compensée pour que le taux saisi soit tenu.
