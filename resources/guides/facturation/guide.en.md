---
title: Invoice and get paid
summary: From finished parts to payment — end-of-manufacturing file, delivery note and packing list, down payment invoice, invoice, payments, chasing unpaid invoices, credit note and passing the entries on to your accountant.
category: Sales
order: 20
duration: 25
icon: fas fa-file-invoice-dollar
can: invoices-menu
updated: 2026-12-04
---

**Goal**: deliver an order with its packing list, ask for a down payment, invoice it,
follow the payment until it is fully paid, chase it if needed, and pass the entries on to
your accountant.

> 💡 Screenshots show the French interface; button names are given as they appear in the English interface.

**Starting point**: an **order** whose parts are ready to ship (see the "From prospect to
invoice" guide for creating the quote and the order).

## Before you start {#avant-de-commencer}

- You need the **Invoices** permission. Sending reminders also needs its own
  permission (Admin role by default), and the accounting export needs access to the **Your company** menu.
- Validating an **end-of-manufacturing file** needs its own permission (Admin role by
  default). Without it, the "File" menu does not appear on the order.
- For the electronic invoice (Factur-X) and for sending by e-mail: the **SIREN**, the
  **VAT number** and the **address** of your company (Your company › Factory settings) and
  of the customer must be filled in.
- Under the totals, the invoice PDF prints the SIREN and VAT number of both companies, and
  the **IBAN** and **BIC** of your company: fill them in under Your company › Factory
  settings. Whatever is empty is not printed.
- The **payment terms**, the **Payment Methods** and the **Accounting allocations**
  (Accounting menu) decide the invoice due date and which accounts the entries go to.

## Overview {#vue-densemble}

```steps
File validated (if required)
Delivery note and packages
Down payment (if asked)
Draft invoice
Issue
Payments
Reminders
Accounting export
```

---

## 1. The end-of-manufacturing file (if required) {#le-dossier-de-fin-de-fabrication-si-exige}

Some parts may only leave with a complete file (inspection records, certificates, reports)
checked by an authorised person. If your company has set this up, an order line can
**require this file**: until it is validated, the line goes neither on a delivery note nor
on an invoice.

The requirement comes:

- either from the **business category** of the order (menu Methods › Business categories,
  "End-of-manufacturing file required" switch): it applies to lines created afterwards;
- or from a **line by line** choice, on the order.

To require the file on a line: "Lines" tab of the order, tick the line, then menu
**"Dossier" (File)** › **"Exiger le dossier" (Require the file)**.

![Require the file](img/01-dossier-exiger.png)

1. Tick the line concerned.
2. Open the **"Dossier" (File)** menu (the number in brackets shows how many ticked lines
   each action applies to).
3. Click **"Exiger le dossier" (Require the file)**.

The line then shows the red **"Dossier à valider" (File to validate)** badge.

![File to validate](img/02-dossier-a-valider.png)

As long as this badge is shown, creating the delivery note is refused, with a message
naming the order and the line:

![Delivery note refused](img/03-dossier-bl-refuse.png)

The same badge warns you in the **Delivery notes › Deliverys notes request** and
**Invoices › Invoices request** screens, before you try to create the document.

![Badge in the delivery notes request](img/04-dossier-attente-bl.png)

Once the file has been checked: tick the line, menu **"Dossier" (File)** › **"Valider le
dossier" (Validate the file)**.

![Validate the file](img/05-dossier-valider.png)

The badge turns green, **"Dossier validé" (File validated)** (the date and the author of
the validation appear when you hover over the badge). The line can be delivered and invoiced.

![File validated](img/06-dossier-valide.png)

> ⚠️ The block applies to **every** path: delivery note from the order or from the
> delivery notes request, direct "New invoice" from the order, invoices request,
> "Generate pending invoices", converting a proforma into an invoice. The proforma itself
> is not blocked (it is paid before manufacturing).
>
> ⚠️ A validation **can no longer be cancelled** once the line is delivered or invoiced,
> even partly. And a line delivered before the file was required stays blocked at
> invoicing until the file is validated.
>
> 💡 "No longer require the file" lifts the requirement on the ticked lines (after
> confirmation): they can then be delivered and invoiced without it.

Another possible block when creating the delivery note: a line covered by an **external
concession** awaiting the customer's decision does not ship until the concession is decided
(see the "Quality — non-conformities and inspection" guide).

---

## 2. Deliver: delivery note and packing list {#livrer-bon-de-livraison-et-liste-de-colisage}

"Lines" tab of the order: tick the lines to deliver, then **"Nouveau BL" (New delivery
note)** and confirm. The delivery note page opens.

To print a **packing list** (content of each package, weights, dimensions), first enter
the packages. **Packaging** tab of the delivery note, **New packaging** card: package
reference, type (pallet, crate…), gross and net weight, dimensions, then at the bottom the
**Content** section: the quantity of each delivery note line packed in this package.

![Package content](img/07-colis-contenu.png)

1. Quantity of the line in this package (empty = none). Under each line, the "already
   packed elsewhere" reminder shows what is already in another package.
2. Click "Submit". Repeat for each package.

The packages are added to the list of the tab; the button on each row lets you change them,
content included.

![Packages of the delivery note](img/08-colis-liste.png)

"Delivery info" tab, **Options** card: choose the **Packing list** print layout (and the
language), then **PDF**.

![Delivery note print menu](img/09-colis-impression.png)

1. "Packing list" layout (the "Delivery note" layout prints the usual delivery note).
2. **PDF** button.

The list shows, package by package, the dimensions, the weights and the packed lines, with
the number of packages and the total weights at the top. It contains **no price**.

![Packing list](img/10-colis-pdf.png)

> ⚠️ A line cannot be packed beyond its delivered quantity, all packages together: the
> package is then refused with a message.
>
> 💡 Whatever is in no package appears in a "Not packed" block of the list. The total
> weights are those **entered on the packages**, not the weight of the items.

---

## 3. Ask for a down payment {#demander-un-acompte}

A customer may pay a down payment on the order (30 % on confirmation, for example). The
down payment is billed with a **down payment invoice**, then **deducted** from the
following invoices of the order. It changes no quantity: deliveries and "left to invoice"
stay those of the order.

Order page, information tab ("i" icon), **Down payments** card in the right-hand column:

![Down payments card](img/11-acompte-creation.png)

1. Enter the **Amount**…
2. …as a **%** of the order total excl. VAT, or in **€ excl. VAT**.
3. Click **Down payment invoice**.

The down payment invoice opens as a **draft**. Its banner shows the order, the amount
excl. VAT, what is already deducted and what is left to deduct.

![Down payment invoice](img/12-acompte-facture.png)

It is then handled like an ordinary invoice: **"Émettre la facture" (Issue the invoice)**
(step 6), sending by e-mail, then the customer's payment in the "Règlements" (Payments) tab
(step 7). The Down payments card of the order lists each down payment invoice with what is
paid and what is already deducted.

> ⚠️ A down payment is only deducted **once it is issued and paid**, and only up to what
> is paid. A down payment still in draft or unpaid is not deducted: the next invoice says
> so (step 5).
>
> ⚠️ The down payments together cannot exceed the order total excl. VAT. No down payment on
> an internal order or a cancelled order.
>
> 💡 The down payment invoice uses the same numbering as invoices. It is not turnover: the
> final invoice counts for its full amount.

---

## 4. Create the invoice {#creer-la-facture}

Menu **Invoices › Invoices request**: the delivered lines not yet invoiced.

![Invoices request](img/13-demande-facture.png)

1. Choose the **customer**: their delivery note lines to invoice are shown.
2. Tick "Add to new document" on the first line to invoice…
3. …then on each of the others.
4. Click **New invoice**: the draft invoice opens.

> 💡 "Generate pending invoices" creates in one go the invoices of all the pending lines
> of the customer. The "New invoice" button on the delivery note page invoices the whole
> delivery note.

---

## 5. Check the draft {#verifier-le-brouillon}

### If the order has a down payment

When the invoice is created, the **paid** down payments of the order are deducted
automatically. A down payment still unpaid is shown in a banner, and **nothing is
deducted**:

![Unpaid down payment](img/14-acompte-non-paye.png)

1. The banner names the unpaid down payment.

Once the down payment is paid, go back to the draft invoice and click **Recompute down
payment deduction**. The banner then names the deducted down payment.

![Down payment deducted](img/15-acompte-deduit.png)

1. The deducted down payment (link to its invoice).
2. The **Recompute down payment deduction** button, shown while the invoice is a draft.

The deduction appears as an invoice line, **"Down payment deduction"**, with quantity −1:

![Deduction line](img/16-acompte-ligne.png)

1. The deduction line. Only its **price** can be changed, never above the paid part of the
   down payment.

> 💡 The deduction follows what is invoiced: an invoice carrying half of the order deducts
> half of the down payment; the invoice that completes the order deducts all the rest. A
> down payment unpaid at the time of an invoice is caught up on the next invoice.

### Lines, customer reference and due date

A draft invoice (status **In Progress**) can still be fully changed: quantities, prices
and discounts are corrected directly in the "Invoice lines" tab.

![Draft](img/17-brouillon-lignes.png)

1. The banner reminds you that the invoice is a **draft** ("Brouillon").
2. The **"Émettre la facture" (Issue the invoice)** button locks it (step 6).

To invoice something that was not ordered (shipping costs, handling fees), fill in
"Ajouter une ligne" (Add a line): **"Désignation" (Description)**, **"Qté" (Qty)**, **"P.U HT" (Unit price excl. VAT)**, then "Ajouter" (Add).

![Add a line](img/18-brouillon-ajout-ligne.png)

"Invoice info" tab: check the **customer reference**, the **due date**, the customer, the
address and the contact, then "Update" (at the bottom of the form).

![Customer reference and due date](img/19-brouillon-echeance.png)

1. **Customer reference**: your customer's order number. It goes into the Factur-X. The
   one of the order is not always copied: enter it if it is missing.
2. **Due date**.

The due date is computed when the invoice is created, from the **payment terms of the
order**: first the months, then the days, then the end of month if the terms say so.
Example: "30 days end of month" for an invoice dated 4 December gives 31 January. An order
without payment terms uses the default terms; without any terms at all, the due date is
30 days.

> ⚠️ The invoice **number** is given to the invoice as soon as it is created, even as a draft.
> Make all your corrections **before** issuing it: customer, address, contact, customer
> reference and due date can no longer be changed afterwards.
>
> 💡 An invoice grouping several orders uses the payment terms of the first one.

---

## 6. Issue the invoice {#emettre-la-facture}

"Invoice lines" tab: click **"Émettre la facture" (Issue the invoice)** and confirm. The invoice
moves to the **Send** status: its lines are locked, and the **PDF** and
**E-mail** buttons appear in the Options card.

![Invoice issued](img/20-emise.png)

1. The **Send** status.
2. The **PDF** button.

An issued invoice is **locked**: in the "Invoice info" tab, the customer, address,
contact, customer reference and due date are read-only, with a padlock.

![Issued invoice locked](img/21-emise-figee.png)

1. Customer reference and due date: they go into the Factur-X.
2. Customer, address and contact.

To correct an issued invoice, make a **credit note** (step 9) then a new invoice. The
label, the incoterm and the comment can still be changed.

**The invoice PDF** shows the invoice date (not the day it is printed) and the due date in
its header. Under the totals, it prints the **mandatory notices**:

![Invoice PDF](img/22-facture-pdf.png)

1. The notices: SIREN and VAT number of your company and of the customer, legal notice of
   the VAT rates used (exemption, reverse charge…), bank details (IBAN, BIC), late payment
   penalties, recovery fee and early payment discount. On the screenshot, the company's
   identifiers are masked.

The **Factur-X** version (the PDF that holds the structured data of the electronic
invoice) is downloaded from the invoice list, with the yellow button.

![Factur-X button](img/23-liste-facturx.png)

> ⚠️ An invoice **without any line** cannot be issued: the button shows an error message.
>
> ⚠️ The steps in the banner at the top of the invoice (In Progress, Send, Paid…) **change the
> status immediately, without confirmation**. Do not use them to issue or settle
> an invoice: use "Émettre la facture" (Issue the invoice) and the "Règlements" (Payments)
> tab. The **Paid** step is refused anyway as long as payments and credit notes do not
> cover the total: the invoice moves to "Paid" by itself when the last payment is recorded.
>
> 💡 If the Factur-X shows an error, some identification information is missing
> (SIREN, VAT number, address, country) on your company or on the customer: the message
> lists what is missing.
>
> 💡 The texts of the penalties, recovery fee and discount are the default legal ones.
> Have them aligned with your general terms of sale.

**Send the invoice**: the **E-mail** button in the Options card prepares a message to the
invoice contact, with the PDF attached.

---

## 7. Record payments {#enregistrer-les-reglements}

"Règlements" (Payments) tab: enter each payment received.

![Enter a payment](img/24-reglement-saisie.png)

1. **"Montant" (Amount)**: the amount still due is suggested; a partial payment is accepted.
2. **"Méthode" (Method)**: bank transfer, cheque… (it decides the bank/cash account).
3. **"Référence" (Reference)**: transfer or cheque number.
4. Click "Enregistrer" (Save).

The banner shows what has been paid and the **amount still due**. A first partial payment moves
the invoice to **Pending**.

![Partial payment](img/25-reglement-partiel.png)

When the amount due drops to zero, the invoice moves to **Paid** and the tab shows **"Soldée" (Settled)**.

![Settled invoice](img/29-soldee.png)

> ⚠️ A payment can only be recorded on an **issued** invoice: on a draft, it is refused
> with a message asking you to issue the invoice first.
>
> 💡 Each payment creates its cash receipt entry (ENCAIS journal).

---

## 8. Chase unpaid invoices {#relancer-les-impayes}

Menu **Invoices › Invoices to chase**: the invoices and down payment invoices that are
**issued, overdue and not fully paid**, grouped by customer. **Nothing is sent
automatically**: each reminder starts from your decision.

![Invoices to chase](img/26-relances-liste.png)

1. The customer's **Log a call / letter** button.

The **suggested level** follows how late the invoice is, without ever skipping a step:

| Level | Time after the due date |
|---|---|
| "Rappel" (Reminder) | D+1 |
| "Relance" (Follow-up) | D+15 |
| "Mise en demeure" (Formal notice) | D+30 |

The **amount due** takes off the payments and credit notes of the invoice. The "To chase
only" filter hides the invoices already chased at the level their delay calls for; "All
overdue invoices" shows them all.

Two ways to chase a customer:

- **Send a reminder e-mail**: one message per customer, with the PDF of each late invoice;
- **Log a call / letter**: to keep a record of a call or a letter, without
  e-mail. Choose the **Channel**, write down what was said (promise to pay…), then
  "Save the reminder".

![Log a call](img/27-relance-appel.png)

![Reminder saved](img/28-relance-enregistree.png)

Each reminder raises the invoice level and is shown in the **Reminders** card
of the invoice.

![Reminder history](img/30-historique-relances.png)

> 💡 The texts of the reminder e-mails are set in "Reminder levels" (button at the
> top right). A logged reminder cannot be deleted.
>
> 💡 A reminder e-mail that fails is logged but does not raise the level. An invoice paid
> between display and sending makes the sending refused.

---

## 9. Make a credit note {#faire-un-avoir}

A credit note cancels all or part of an **issued** invoice (return, goodwill gesture, mistake).
"Invoice lines" tab, **Create a credit note** card: each line shows what is invoiced and
what is still creditable.

![Create a credit note](img/31-avoir-creation.png)

1. Tick the line concerned.
2. **Qty to credit**: the whole quantity by default; lower it for a partial credit note
   (2 scrapped parts out of 10).
3. **Credited unit price**: the invoiced price by default; lower it for a goodwill gesture
   (here 26 € per part, i.e. 10 %).
4. **Put these quantities back into "left to invoice"** box: keep it ticked if the parts
   come back or will be remade and invoiced again; untick it for a goodwill gesture or
   scrap that will not be remade (here, unticked).
5. Click **Create the credit note**.

The credit note opens with the **Pending** status. Set it to **Approved** once validated, or to
**Rejected** if it must not count. Its PDF is in the Options card; it names the corrected
invoice and its date.

![Credit note](img/32-avoir-fiche.png)

> ⚠️ You never credit more than the invoice carries, earlier credit notes included, nor at
> a price above the invoiced price. A credit note covers a single invoice and cannot be
> deleted: check your selection before clicking.
>
> ⚠️ A **Down payment deduction** line cannot be credited (it is greyed out). And a down
> payment already deducted from an invoice is corrected with a credit note on the final
> invoice, not on the down payment invoice.
>
> 💡 Set to **Rejected**, the credit note takes back the quantities it had put back to
> invoice. Not possible if they have been invoiced again since.
>
> 💡 A "Pending" or "Approved" credit note is deducted from the amount due on the invoice in
> the reminders and the customer outstanding; a "Rejected" credit note is not.

---

## 10. Follow the customer outstanding {#suivre-lencours-client}

Company page, **Dashboard** tab, **Customer outstanding** card: what the customer owes you
(invoices not fully paid, drafts included) and what they have ordered but not yet been
invoiced for.

![Customer outstanding](img/33-encours.png)

> 💡 In the "Detail" tab of the company page, a **credit limit** can trigger a warning or
> block new orders and delivery notes above a set amount. Invoicing itself is
> never blocked by the credit limit.
>
> 💡 Down payments still to be deducted reduce the "orders not invoiced" part.

---

## 11. Pass on to your accountant {#transmettre-au-comptable}

Menu **Your company › Imports/Exports**, **Export FEC** tab (FEC: French accounting entries file):

![FEC export](img/34-export-fec.png)

1. Tick the **journals**: sales (VENT), purchases (ACHAT) and cash receipts (ENCAIS,
   unticked by default).
2. Choose the **period**, then "Submit": the entries to export are shown.
3. Tick the entries, then **CSV**, **XLS** or **PDF**.

> ⚠️ The export is **final**: exported entries leave the list and cannot be
> exported again. Make only one export per period and keep the file.
>
> 💡 A down payment invoice and its deduction go to the customer down payment account
> (4191 by default), not to revenue.
>
> 💡 The "Invoice lines export" tab produces the list of invoiced lines, for
> a spreadsheet or another software.

---

## Electronic invoicing {#la-facturation-electronique}

Menu **Your company › "Intégrations" (Integrations)**, **"Facturation électronique (PDP)" (Electronic invoicing (PDP))** card:
the e-invoicing platform (PDP) used to send the invoices, and its status.

![Integrations](img/35-integrations-pdp.png)

When a platform is set up, each invoice and down payment invoice shows a **"Facturation
électronique" (Electronic invoicing)** card with its status (filed, received, accepted,
paid…) and a filing button.

> ⚠️ An invoice number filed on the platform is **used up**, even if the invoice
> is rejected: a rejected invoice is corrected with a new invoice, not with a
> new filing.

## What next? {#et-ensuite}

- Set up **payment terms**, accounts and journals: "Accounting — setup and link with the
  accountant" guide.
- Handle a **customer return** or a non-conformity after delivery: "Quality —
  non-conformities and inspection" guide.

## Frequently asked questions {#questions-frequentes}

**The delivery note or the invoice is refused: "End-of-manufacturing file not validated".**
The line named in the message requires a file that is not validated yet. Have it validated
by an authorised person (step 1), or lift the requirement if it does not apply.

**I do not see the "File" menu on the order.**
You need the permission to validate the end-of-manufacturing file (Admin role by default).

**The down payment is not deducted from my invoice.**
It is not issued or not paid yet. Once the payment is recorded, click "Recompute down
payment deduction" while the invoice is a draft; otherwise it will be deducted from the
next invoice.

**I see neither "PDF" nor "E-mail".**
The invoice is still a draft: issue it (step 6).

**I can no longer change the customer or the due date of an invoice.**
It has been issued: this information goes to the customer and into the Factur-X. Make a
credit note, then a new invoice.

**The "Paid" step is refused.**
Payments and credit notes do not cover the total. Record the payment in the "Règlements"
(Payments) tab: the invoice moves to "Paid" by itself.

**My invoice does not appear in the reminders.**
It is not overdue, not issued, or already fully paid. With the "To chase only" filter, an
invoice already chased at the level of its delay does not appear either.

**The due date is not the one I expected.**
It follows the payment terms of the order (information tab of the order). Correct it if
needed in the "Invoice info" tab while the invoice is still a draft.

**The IBAN does not appear on the PDF.**
It is not filled in under Your company › Factory settings. Nothing empty is printed.

**"The code has already been taken" when creating the invoice.**
The number suggested in "External ID" is already used: enter the next number and try again.

**The Factur-X or the e-mail is refused.**
The SIREN, the VAT number or the address of your company or of the customer is missing.

**I want to invoice without a delivery note.**
From the order, tick the lines and click "New invoice": a delivery note is created
automatically. Do not do this if a delivery note already exists for these lines.

**What is a proforma?**
A document asking for payment before delivery (menu Invoices › Proformas). It is
not an invoice: once converted, it becomes a draft invoice with its own number, and the
paid down payments of the order are deducted from it.
