---
title: Correct an order or a delivery note already under way
summary: The customer drops part of the order, a delivery note is wrong, delivery slips — cancel the undelivered remainder of a line, cancel a delivery note line, postpone a date while keeping the promised date, and know when a line price can still change.
category: Sales
order: 19
duration: 8
icon: fas fa-pen-to-square
can: orders-menu
updated: 2026-12-04
---

**Goal**: correct an order that is already partly delivered, or a delivery note already
drawn up, without losing track of what was ordered, delivered and invoiced.

**Example used**: Métallerie Durand ordered 10 bent plates and 50 brackets. 4 plates and
the 50 brackets are on a delivery note. The customer drops the 6 remaining plates, then you
realise the brackets did not leave with the truck.

## Before you start {#avant-de-commencer}

- You need access to the **Orders** menu, and to the **Delivery notes** menu to correct a
  delivery note.
- Cancelling a line or a delivery note line **needs no special permission**: a reason is
  enough.
- Re-enabling the **calculated price** on an order that is no longer in preparation needs
  the "order-price-recalculate" permission (Your company › Roles and permissions).
- The corrections described here **never** touch an invoice. To correct an invoiced amount,
  make a **credit note** (guide "Invoice and get paid", step "Make a credit note").

## Overview {#vue-densemble}

```steps
Delivered line: deleting it is refused
Cancel the undelivered remainder (reason)
Cancel a delivery note line (reason)
Postpone a delivery date
Check whether the price can still change
```

Every correction leaves a trace: the cancelled line stays visible with its reason, the
corrected delivery note gives its quantity back to the order, and each date change is
recorded.

---

## 1. A delivered line can no longer be deleted {#ligne-livree-non-supprimable}

An order line already **delivered or invoiced, even partly**, can no longer be deleted: the
delivery note or invoice that refers to it could no longer be printed.

Open the order, "Lines" tab.

![Lines tab: the plate is partly delivered](img/01-lignes-livraison-partielle.png)

1. The plate is ordered 10 times and delivered 4 times: the "Delivery" column shows
   "Partial (4)".

If you choose "Delete" in this line's menu, the application refuses.

![Deletion refused](img/02-suppression-refusee.png)

1. The red message points you to "Cancel line".

> 💡 A line that is **neither delivered nor invoiced** can still be deleted. You can also
> cancel it to keep a record of the reason.

---

## 2. Cancel the undelivered remainder of a line {#annuler-le-reste-non-livre}

The customer drops what has not left yet. Open the line menu (small arrow to the right of
the line buttons).

![Line menu: Cancel line](img/03-menu-annuler-ligne.png)

1. Click "Cancel line".

The window explains what will happen: here 6 plates are cancelled, and the ordered quantity
drops to 4.

![Cancellation reason required](img/04-annuler-ligne-motif.png)

1. **Reason** (required, at least 3 characters): who asked for the cancellation, and when.
   For example "The customer drops the 6 remaining plates (email of 04/12)".
2. Click "Cancel line".

![Line marked Cancelled](img/05-ligne-annulee.png)

1. The line stays in the order, with the "Cancelled" badge. The quantity is now what was
   delivered (4); nothing is left to deliver. Hover over the badge to read the date, the
   cancelled quantity and the reason.

What the cancellation also does:

- the line's open **tasks** are set to finished: nothing is left to make for this line;
- what was delivered remains **to be invoiced**;
- the order becomes "Delivered" if all its lines are delivered.

The **order total** drops accordingly (Information tab, "Information" card).

![Order total after cancellation](img/06-total-commande.png)

1. The subtotal now only counts the 4 delivered plates and the brackets.

> ⚠️ Cancellation is **final**: there is no button to undo it. If the customer changes their
> mind, add a new line.

> ⚠️ "Cancel line" does not appear when everything has already been delivered: for a part
> sent back, make a **customer return**; for an amount, a **credit note**. A line invoiced
> beyond what was delivered also needs a credit note first.

> 💡 **Item bought for resale.** If you add to the order an item ticked "Purchased" on its
> product sheet and with no routing, the application creates the matching supply task on
> its own (cost = the item's purchase price). The purchase can then be started from
> "Purchase request", like any other task. The line's selling price is not changed.

---

## 3. Cancel a delivery note line {#annuler-une-ligne-de-bl}

A delivery note line did not leave (left on the dock, entered by mistake): remove it from the
delivery note so it becomes to be delivered again. Open the delivery note, "Delivery lines"
tab.

![Cancel this delivery note line button](img/08-bl-bouton-annuler.png)

1. Click the grey ✕ button "Cancel this delivery note line" on the line.

> ⚠️ Do not mix it up with the red crossed-out button just to its left, "Mark as not
> chargeable", which keeps the line on the delivery note and only removes it from invoicing.

![Reason for cancelling the delivery note line](img/09-bl-annuler-motif.png)

1. **Reason** (required): for example "Brackets left on the dock".
2. Click "Cancel this delivery note line".

![The line has gone from the delivery note](img/10-bl-ligne-annulee.png)

1. The line is removed from the delivery note. If the delivery note had taken the parts out
   of stock, they are put back (the message says so), at the average cost of the moment.

Back on the order, the quantity is to be delivered again.

![The brackets are to be delivered again](img/11-reste-a-livrer-rendu.png)

1. The brackets go back to "Not delivered" and the order back to "Partly delivered". They
   will leave on a later delivery note.

> ⚠️ The ✕ button does not exist on an **invoiced** line: make a credit note. Cancellation is
> also refused, with a message, if the line has a **customer return**, if it is packed in a
> **package** (remove it from the package first, "Packaging" tab) or if a
> **non-conformity** refers to it.

> 💡 Manufacturing tasks are not reopened, and serial numbers already created are not
> changed.

---

## 4. Postpone a delivery date {#reporter-une-date-de-livraison}

Line menu › "Edit", then change the **delivery date**.

![New date and reason for the change](img/12-report-motif.png)

1. Enter the new date.
2. The "Reason for the change" field appears. It is optional, but it explains the delay
   later on (customer, supplier, workshop…).
3. Click "Save".

![The line shows the promised date](img/13-report-promise.png)

1. "Promised on …": the date promised to the customer when the line was created. It
   **never** changes, however many times the date is postponed; it is the one used to
   measure on-time delivery.

![Date changes history](img/14-report-historique.png)

1. When you reopen the line, "Date changes" lists each change: old and new date, reason,
   date, author and origin (manual entry, import…).

The guide "Contract review, amendments and order pricing" details the same entry.

---

## 5. Calculated price or frozen price {#prix-calcule-ou-prix-fige}

A line can follow a **calculated price** (read again from its routing each time it is
displayed) or keep a **frozen price**. The setting is in the line's task window: yellow
"Tasks" button of the line.

| Order situation | "Enable calculated price" |
|---|---|
| In preparation ("Open" status, review not yet approved) | Free |
| Review approved, or order launched | Reason required **and** "order-price-recalculate" permission |
| Line delivered or invoiced, even partly | Impossible, whatever the permission |

![Calculated price impossible on a delivered line](img/07-prix-verrouille.png)

1. On a delivered line, a padlock explains why the price can no longer be recalculated.
2. "Enable calculated price" is greyed out.

"Disable calculated price" is always possible: the calculated price of the moment becomes
the line's selling price, which no longer changes.

> ⚠️ Changing the price of a line already invoiced does not correct the invoice: make a
> credit note.

---

## The customer changes the order: the amendment {#avenant}

When the customer changes the order after confirming it (quantity, revision, lead time,
price), create an **amendment** from the "Contract review" tab: it reopens the review, keeps
the amount before and after, and its sign-off is recorded. Everything is described in the
guide "Contract review, amendments and order pricing", steps "Create an amendment" and
"Cancel or sign off the amendment".

---

## What next? {#et-ensuite}

- Deliver what is left to deliver on a new delivery note, then invoice: guide "Invoice and
  get paid".
- Correct an invoice already issued: **credit note**, same guide, step "Make a credit note".
- Formalise a change requested by the customer: **amendment**, guide "Contract review,
  amendments and order pricing".

## Frequently asked questions {#questions-frequentes}

**I cannot see "Cancel line" in the menu.**
Everything is already delivered (make a customer return or a credit note), the line is
already cancelled, or it is a layout line (heading, subtotal, text), which cannot be
cancelled.

**Can a cancellation be undone?**
No. Add a new line for the quantity the customer finally wants.

**I cancelled an invoiced delivery note line by mistake?**
That cannot happen: the ✕ button does not exist on an invoiced line. Use a credit note.

**Did the cancelled delivery note line put the parts back in stock?**
Only if that delivery note had taken them out of stock. The confirmation message shows the
quantity put back.

**Does postponing the date change the promised date?**
No, never. Only the delivery date changes; the promised date stays the one set when the line
was created.

**Where can I see who cancelled and why?**
Hover over the line's "Cancelled" badge: date, cancelled quantity and reason are shown.
