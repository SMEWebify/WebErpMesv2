---
title: Sending parts to a subcontractor
summary: Order an operation from a subcontractor (galvanising, painting, heat treatment…), prepare and print the shipping note, follow the parts while they are away, then record their return.
category: Purchasing
order: 20
duration: 15
icon: fas fa-truck-arrow-right
can: purchases-menu
updated: 2026-12-04
---

**Goal**: know at any time which parts are at which subcontractor, since when and when they
are expected back, with a clean shipping note travelling with the parts.

**Example used**: the sheet metal shop makes 20 guardrails. They must be galvanised at
Galva Bretagne. A first batch of 12 parts leaves with a shipping note; the return is late;
a second note, prepared by mistake, is cancelled; finally the parts come back and the
purchase order is received.

## Before you start {#avant-de-commencer}

- You need the **Purchasing** permission ("Purchase" menu).
- A **service of type "Subcontracting"** must exist (Methods menu, see the Methods guide):
  galvanising, powder coating, heat treatment…
- The **subcontractor** is an active supplier, with a "Default" address and contact (see the
  "From request for quotation to supplier invoice" guide, step 1).
- The **customer order** exists and the **routing** of its line contains the subcontracted
  operation.

<!-- feature: qualified-supplier -->
- Your company requires **qualified suppliers**: the purchase order is only accepted for a
  subcontractor whose latest evaluation is "Approved". Otherwise you need the override right
  and a reason (guide "Qualified suppliers").
<!-- /feature -->

## Overview {#vue-densemble}

```steps
Subcontracted operation in the routing
Purchase order to the subcontractor
Shipping note
PDF and dispatch of the parts
Follow-up of the parts at the subcontractor
Receipt of the purchase order
```

The **shipping note** is not a customer delivery note: it touches neither the quantity left
to deliver on the order nor invoicing. It simply says "these parts went to this
subcontractor, for this purchase order". The **return** is always recorded by the
**receipt** of the purchase order, like any purchase.

---

## 1. The subcontracted operation in the routing {#operation-sous-traitee}

Everything starts from the routing of the order line. An operation on a service of type
"Subcontracting" is an operation entrusted to a supplier: it is not clocked in the
workshop, it is bought.

![Routing with a subcontracted operation](img/01-gamme-operation.png)

1. The "Galvanisation à chaud" (hot-dip galvanising) operation sits on the subcontracting
   service, between laser cutting and packing. Its quantity follows the line (20 parts).

> 💡 The **cost** of the operation (here €9.50 per part) becomes the price proposed on the
> purchase order line. Enter the subcontractor's rate in the routing so you do not have to
> correct it later.

---

## 2. Order the operation from the subcontractor {#commande-achat}

**Purchase › Purchase request** menu. The table lists the operations of customer orders still
to be bought, including subcontracted operations.

**2.1 Tick the operation.** Scroll down to the line of your order.

![Tick the subcontracted operation](img/02-commande-achat-operation.png)

1. Find the operation: order, operation number, label, subcontracting service.
2. Tick "Add to new document".

**2.2 Create the purchase order.** Scroll back to the top of the screen.

![Create the purchase order](img/03-commande-achat-creation.png)

1. **Document type**: "Purchase Order".
2. **Purchase Order — Fournisseur** (supplier): the subcontractor.
3. **Label**: a meaningful name (part, treatment, job).
4. Click "New purchase document". The purchase order opens.

Then send the order to the subcontractor and set it to **"Ordered"**, like any purchase
(guide "From request for quotation to supplier invoice", step 3.4).

> ⚠️ An operation only appears in "Purchase request" while it has **not been bought yet**
> (first status of the routing). Once the purchase order is created, it leaves the list:
> do not look for it there any more.

<!-- feature: qualified-supplier -->
> ⚠️ Subcontractor not qualified: creation is refused. Have it evaluated, or enter an
> override reason if you have the right.
<!-- /feature -->

---

## 3. Prepare the shipping note {#preparer-bon}

The easiest way is to start from the purchase order: the note picks up its subcontracted
operations by itself, with the parts still to be shipped.

![Subcontracting card of the purchase order](img/04-commande-achat-carte.png)

1. On the purchase order, the **"Subcontracting"** card lists the shipping notes already
   made for this order.
2. Click **"Prepare a shipping note"**.

The note opens **"Being prepared"**, with one line per operation.

![Shipping note being prepared](img/05-bon-preparation.png)

Each line shows the customer order and work order (OF), the operation (and its current
status), the purchase order, the number of **parts** (everything left to ship, here 20) and
the **weight**, computed from the weight of one part when known (here 20 × 6.5 kg = 130 kg).

> 💡 The button only appears while parts remain to be shipped on this purchase order. Once
> everything has left, the card only shows the list of notes.

---

## 4. Adjust the lines and the header {#lignes-bon}

**4.1 The lines.** Not all parts necessarily leave together. Here only 12 parts are ready.

![Edit a line of the note](img/06-bon-ligne.png)

1. **Parts**: the number of parts leaving (12).
2. **Weight (kg)**: correct it (12 × 6.5 = 78 kg).
3. Enter a **note** if useful ("First batch"), then click the line's **floppy disk** to save
   it. The red cross removes the line from the note.

> ⚠️ Changing the number of parts **does not recompute the weight**: correct it yourself. A
> weight left empty is not recomputed either, it stays empty on the note.
>
> ⚠️ You cannot ship more than ordered: the note refuses a quantity above what is left to
> ship on the purchase order line (notes being prepared included).

**4.2 The header.** On the right, fill in what goes with the shipment.

![Header of the shipping note](img/07-bon-entete.png)

1. **Expected return**: the date you expect the parts back. It triggers the overdue alert
   (step 7).
2. **Number of packages**.
3. **Carrier** (and **Tracking number** if already known).
4. Add a **comment** (standard, return instructions), then click **"Submit"**.

Address and contact are taken from the purchase order; you can change them.

> 💡 The note's **Documents** card holds a photo of the parts before departure or the
> treatment certificate on return.

---

## 5. Print the shipping note {#pdf-bon}

![PDF button](img/08-bon-pdf-bouton.png)

1. Click **"PDF"** at the top right. The note opens in a new tab.

![PDF of the shipping note](img/09-bon-pdf.png)

The note shows the sender, the subcontractor and, for each line, the purchase order, the
work order, the item, the operation, parts and weight, then the carrier, the expected return
and three signature boxes (handed over by, carrier, received by the subcontractor).

> 💡 The note carries **no price** and **never names your customer**: only the work order,
> the item and your purchase order. You can safely hand it to the driver.

---

## 6. Ship {#envoyer-bon}

When the parts leave, record the shipment.

![Ship button](img/10-bon-envoyer.png)

1. Click **"Ship"** and confirm.

![Note shipped](img/11-bon-envoye.png)

1. The green banner shows the date and author of the shipment. The note becomes
   **"Shipped"**.
2. The operation moves to the **"Outsourced"** status: on the Kanban and the task list,
   everyone sees that the parts are away.

> ⚠️ A shipped note has its **lines frozen**: no more change of parts or weight. Carrier,
> tracking number, expected return and comment remain editable (the tracking number often
> arrives after departure).

---

## 7. Follow the parts at the subcontractor {#pieces-chez-sous-traitant}

**Purchase › Subcontracting** menu. The "Subcontracting shipments" screen answers the
question "what is away?".

![Parts at subcontractors](img/12-pieces-chez-sous-traitant.png)

1. The **"Parts at subcontractors"** card gives, per operation: the subcontractor, the order
   and work order, the parts **sent**, **returned** and still **at supplier**, and the date of
   the first shipment.
2. The **expected return** date turns **red** once it has passed: time to chase the
   subcontractor.

Below, the **"Subcontracting shipments"** list shows every note with its status. The lists
at the top filter by subcontractor and status ("Filter").

> 💡 "At supplier" = parts sent − parts returned. Nothing is entered by hand: the figure goes
> down by itself with the receipts of the purchase order.

---

## 8. Create a note from the Subcontracting screen {#nouveau-bon-index}

You can also prepare a note without going through the purchase order, for instance to ship
the rest of the parts.

![New shipping note](img/13-nouveau-bon.png)

1. In the **"New shipping note"** card, choose the **subcontractor**. Only those with parts to
   ship are offered, with their number of operations.
2. Click **"Create note"**.

The note opens empty: add the operations one by one.

![Add an operation](img/14-ajouter-operation.png)

1. **Operation**: the purchase order line, the order, the work order and the operation, with
   what is left to ship.
2. **Parts**: proposed at the remainder (here the 8 remaining parts).
3. Click **"Add an operation"**. Empty weight = weight of one part × number of parts.

Then ship the note as in step 6.

> ⚠️ The subcontractor of a note cannot be changed. Wrong subcontractor? Delete the note
> being prepared ("Delete" button) and start again.

---

## 9. Cancel a shipment {#annuler-bon}

A shipped note cannot be deleted: it is cancelled, with a reason. Example: the carrier did
not come, the parts stayed in the workshop.

![Cancel the shipment](img/15-annuler-envoi.png)

1. In the **"Cancel shipment"** card, enter the **reason** (at least 3 characters).
2. Click **"Cancel shipment"**.

![Note cancelled](img/16-bon-annule.png)

1. The grey banner keeps the date, author and reason. The note can still be viewed but no
   longer edited.

The parts of the cancelled note become "to ship" again: they will be offered on the next
note. The operations go back to their status before the shipment, **unless other parts are
still at the subcontractor** (here the 12 parts of the first note are still there: the
operation stays "Outsourced").

> 💡 A note **being prepared** is not cancelled, it is **deleted** ("Delete" button).

---

## 10. Record the return: the receipt {#reception-retour}

The parts come back with the subcontractor's delivery note. The return is recorded like any
receipt: **Purchase › Waiting to receipt** menu.

![Receipt of the purchase order](img/17-reception.png)

1. **Sort third party**: the subcontractor.
2. **Delivery note number**: the number of the subcontractor's delivery note.
3. Tick the purchase order line.
4. Click **"New receipt document"**. The supplier rating window then opens (optional,
   "Later" closes it without saving anything).

The receipt finishes the subcontracted operation (status "Finished") and the parts disappear
from "At supplier".

![No more parts at the subcontractor](img/18-apres-reception.png)

1. After the receipt, the "Parts at subcontractors" card is empty for this subcontractor.

> ⚠️ The receipt takes **the whole remaining quantity** of the purchase order line and
> finishes the operation. So receive once **all the parts are back**. If only a first batch
> comes back, note it on the shipping note (comment or document) and wait for the rest
> before receiving.

---

## What next? {#et-ensuite}

- **Inspect the parts** received and check the treatment certificate: receipt note (guide
  "From request for quotation to supplier invoice", step 5.3).
- **Record the subcontractor's invoice**: **Purchase › Waiting to invoice** menu (same guide,
  step 6).
- **Resume production**: the next operation of the routing (here packing) can start in the
  workshop.
- **Follow the subcontractor**: its receipt rating and on-time delivery rate appear on its
  record (evaluation tab).

## Frequently asked questions {#questions-frequentes}

**"No subcontractor has parts to ship".**
No subcontracted operation has been ordered, or everything is already on a note. Order the
operation first (step 2). A finished operation, a purchase line already received or a
cancelled purchase order are not offered either.

**The "Subcontracting" card does not appear on my purchase order.**
None of its lines carries an operation of type "Subcontracting": it is a material purchase or
a line entered by hand, without an operation.

**My operation is not in "Purchase request".**
It has already been bought (it left the first status), or its service is not of type
"Subcontracting".

**"At most N part(s) remain to be shipped for this purchase line".**
Some parts are already on another note, being prepared or shipped. Open the subcontractor's
list of notes to find it.

**I want to correct the number of parts on a note already shipped.**
That is not possible: cancel the note with a reason (step 9) and make a new one.

**The weight on the note is wrong.**
It is not recomputed when you change the number of parts: correct it on the line, before
shipping.

**The operation stayed "Outsourced" after the note was cancelled.**
Other parts of the same operation are still at the subcontractor, on another shipped note.
It will get its status back at the receipt.

**The note number ("SUBCONTRACT-SHIPMENT-…") does not suit me.**
Its numbering template is set in **Your company**, "Document code templates" tab, type
"Subcontracting shipments", like the other documents.
