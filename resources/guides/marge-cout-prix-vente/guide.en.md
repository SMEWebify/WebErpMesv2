---
title: Margin on cost or on selling price
summary: Why the quote's "Margin (internal)" card shows two percentages for the same margin, which one to use to set a price or to read a result, and how to convert one into the other.
category: Sales
order: 16
duration: 5
icon: fas fa-percentage
can: quotes-menu
updated: 2026-12-10
---

**Goal**: read the two percentages of a quote's "Margin (internal)" card without mistakes,
and stop confusing "30% margin" said by a salesperson with "30% margin" said by an
accountant.

**Example used**: a quote with a cost price of **€7,679.40** and a selling price excl. VAT
of **€10,752.49**.

## One margin, two percentages {#deux-pourcentages}

The margin in euros is always the same:

> €10,752.49 (selling price) − €7,679.40 (cost) = **€3,073.09**

What changes is the amount **it is divided by**:

| Card row | Calculation | Result | What it says |
|---|---|---|---|
| **Margin / cost** | 3,073.09 ÷ 7,679.40 | **40.02%** | "I sell 40% above what it costs me." |
| **Margin / selling price** | 3,073.09 ÷ 10,752.49 | **28.58%** | "Out of €100 invoiced, €28.58 is left for me." |

Both are right: they are two ways of looking at the same quote.

> 💡 The percentage on cost is **always higher** than the one on selling price, since the
> same margin is divided by a smaller amount.

## Which one to use? {#lequel-utiliser}

**Margin / cost — to set a price.** Start from the cost and add a percentage:
selling price = cost × (1 + rate). Here: 7,679.40 × 1.4002 = €10,752.49.
Also called *markup* or *coefficient* (1.40). It is the one the ERP uses wherever it
calculates a price:

- the margin of **work centres** (Methods);
- the "Recalculate prices" field of the card, which sets all prices of the quote from
  the costs;
- the "Margin" column of the quote lines;
- the **alert threshold** set by your administrator (percentage in red).

**Margin / selling price — to read a result.** It is the share of revenue left once the
cost is paid. Also called *gross margin*. It is the one usually looked at by the
accountant, the manager or the bank, and the one found in income statements.

## The trap to avoid {#piege}

An instruction such as "we must make a **30% margin**" means nothing until you know what
it is calculated on.

- If the instruction is about the **selling price** and you enter 30 in "Recalculate
  prices" (which works on **cost**), you only get **23.08%** of the selling price.
- To really get 30% of the selling price, enter **42.86**.

> ⚠️ Before entering a rate in "Recalculate prices", check that the target is expressed
> **on cost**. Otherwise, convert it with the table below.

## Conversion table {#tableau-de-correspondance}

| Margin / cost (to enter) | Margin / selling price (obtained) | Coefficient |
|---|---|---|
| 10% | 9.09% | 1.10 |
| 20% | 16.67% | 1.20 |
| 25% | 20.00% | 1.25 |
| 30% | 23.08% | 1.30 |
| 40% | 28.57% | 1.40 |
| 42.86% | 30.00% | 1.43 |
| 50% | 33.33% | 1.50 |
| 66.67% | 40.00% | 1.67 |
| 100% | 50.00% | 2.00 |

## Converting one into the other {#passer-de-l-un-a-l-autre}

With rates written as decimals (40% = 0.40):

- **margin / selling price** = margin on cost ÷ (1 + margin on cost)
  → 0.40 ÷ 1.40 = 0.2857, i.e. **28.57%**;
- **margin / cost** = margin on price ÷ (1 − margin on price)
  → 0.30 ÷ 0.70 = 0.4286, i.e. **42.86%**.

## Frequently asked questions {#questions-frequentes}

**Does the customer see these figures?**
No. The card is internal: no document printed or sent to the customer shows the margin.

**Why does the margin look too good?**
A line without a cost price (no routing, no bill of materials) is counted with a zero
cost: it inflates both percentages. The card says so ("2 lines without cost price").
See the "Advanced quote" guide, step "Check the margin".

**Does the selling price take discounts into account?**
Yes: it is the selling price excl. VAT of the lines, each line's discount deducted. With
"Recalculate prices", each line's discount is offset so that the entered rate is met.
