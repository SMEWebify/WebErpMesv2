---
title: Leads, follow-ups and sales tracking
summary: Turn a received e-mail into a lead, complete the prospect (Sirene registry), open an opportunity, log calls and meetings, plan a follow-up after a lost quote, write to the customer with your signature and read back what was sent.
category: Sales
order: 12
duration: 20
icon: fas fa-bell
can: [leads-menu, opportunities-menu]
updated: 2026-12-04
---

**Goal**: let no request slip through. A received e-mail becomes a lead in one move,
every call and meeting is logged on the customer record, and a lost quote leaves a
follow-up date behind it.

**Example used**: Chaudronnerie Lemoine e-mails a price request for 40 bent stainless
steel brackets. We turn it into a lead, complete the record, log a call and a meeting,
then the quote is lost (project postponed) and we plan a follow-up.

> 💡 This guide stops at the quote. For what comes next (lines, routing, order, delivery,
> invoice), see the guide "From prospect to invoice".

## Before you start {#avant-de-commencer}

- You need access to the Leads, Third party and Opportunities menus, and to the Quotes
  menu for the "lost quote" part.
- **Loss reasons** are managed in Methods › Loss reasons. With no active reason, the
  window of step 8 does not open.
- To write from the ERP, e-mail sending must be set up by your administrator
  (Your company › Email settings).
- Optional: the **Sirene registry search** (step 3) is on by default; your administrator
  may have turned it off. **Lead dictation** needs an artificial intelligence provider set
  up in Integrations › AI.

## Overview {#vue-densemble}

```steps
E-mail received
Lead and prospect
Record completed
Opportunity
Calls and meetings
Quote
Lost: follow-up planned
E-mail to the customer
```

## 1. Create a lead from an e-mail {#lead-depuis-un-email}

The ERP does not read your mailbox: you hand it the e-mail. It takes the sender, the
subject, the date and the text, and files the original e-mail in the lead.

First save the e-mail on your computer: from Outlook, drag it to the desktop or a folder
(`.msg` file); from Thunderbird or a webmail, "Save as" (`.eml` file).

![Lead list](img/01-leads-boutons.png)

1. **Leads** menu, "Lead list" tab. Click "Drop an e-mail".
2. "Dictate a lead" only shows when artificial intelligence is set up (see the box
   further down).

![Drop window](img/02-depot-email.png)

1. Drag the file into the frame, or click it to choose the file. The lead opens straight
   away.

> 💡 Faster: drop the `.eml` or `.msg` file straight onto the lead list, without opening
> the window.

![Lead created](img/03-piste-creee.png)

1. The lead **subject** is the e-mail subject.
2. When the e-mail was received.
3. The sender's address.

The lead is assigned to you, with the source "E-mail". The ERP looked for the sender in
your contacts, then for a company with contacts on the same domain name. If nothing is
found, it creates a **prospect company** with the contact and an address "to complete".

![Options card](img/04-piste-options.png)

The lead's "Options" card offers:

1. "New opportunity": open the deal without a quote for now;
2. "Create the quote": opportunity and quote in one click (step 7);
3. "E-mail": reply to the contact (step 9).

![Lead documents](img/05-piste-documents.png)

1. The original e-mail is filed in the lead's documents, with its attachments.
2. Click it to display it: sender, recipient, date and text.

> ⚠️ The same e-mail dropped twice does not create two leads: the ERP reopens the lead
> already created.

> ⚠️ For public mail services (Gmail, Outlook.com…), the ERP does not group senders by
> domain name: each new address gives a new prospect. Check it does not already exist
> before completing it.

**Dictate a lead.** After a call, the "Dictate a lead" button lets you tell what was said
(microphone or keyboard). Artificial intelligence prepares the record (company, contact,
need, urgency), you review it, and nothing is saved before "Create the lead". The button
only shows if your administrator has set up an artificial intelligence provider **and**
allowed personal data to be sent to it.

![Dictate a lead](img/06-dictee-piste.png)

## 2. Complete the prospect {#completer-le-prospect}

A prospect created from an e-mail is deliberately incomplete. Open it from the lead
(Third party menu, or click the customer name) before going further.

![Prospect name](img/07-prospect-nom.png)

1. "Detail" tab: the company carries the **sender's name** (here "Paul Lemoine"), not
   the name of their company.

> ⚠️ Always rename the company: this name is printed on the quote, then on the invoice.

![Prospect renamed](img/08-prospect-renomme.png)

1. Type the company name in "Name of third party", then click "Update".

On the same page, the "Administrative information" card offers "Prefill from the Sirene
registry": type the SIRET or the name to take the SIREN, NAF code and VAT number (see
step 3). Finally complete the address "to complete" in the "Address" tab.

> ⚠️ The address "to complete" is empty: without a real address, the quote and then the
> invoice would go out without one.

## 3. Create a company with the Sirene registry {#societe-sirene}

For a company you enter yourself, no need to copy its legal details: the ERP looks them
up in the French state's Sirene registry.

![Sirene search](img/09-sirene-recherche.png)

1. **Third party** menu, "Third party list" tab, "New third party". At the top of the
   window, type a SIRET, a SIREN or at least 3 letters of the name, then "Search".
2. Pick the right establishment and click "Use". The "Head office" or "Establishment"
   badge tells which one; "Closed" flags a closed company or establishment.

![Prefilled record](img/10-sirene-repris.png)

1. The banner reminds you that nothing is saved yet.
2. The third party name is taken…
3. … as well as the SIREN, the NAF code and the intra-community VAT number.
4. The address will be created as the default address (the cross skips it).
5. Check, choose the user in charge, then "Save".

> ⚠️ The VAT number is **computed** from the SIREN: the registry does not say whether the
> company is VAT-registered. Check it if in doubt.

> 💡 If the registry does not answer, a message says so: enter the details by hand,
> nothing is blocked.

## 4. Open an opportunity from the company record {#opportunite-depuis-la-societe}

An opportunity gathers everything about a deal: quotes, activities, meetings, documents.
Without going through a lead, you can open it from the customer record.

![New opportunity](img/11-societe-nouvelle-opportunite.png)

1. Company record, "Detail" tab: click "New opportunity". The opportunity opens with the
   company's default contact and address.

> ⚠️ The company needs at least one contact and one address, otherwise a message asks you
> to add them first.

![Opportunity owner](img/12-opportunite-responsable.png)

1. "Opportunity info" tab: the owner ("Assigned to") is whoever creates the opportunity.
   To hand the deal to a colleague, choose them here, then "Update" at the bottom of the
   card.

The new owner is notified (bell, and e-mail if they asked for it in the notifications of
their profile). Nobody is notified when you assign yourself.

## 5. Log activities and meetings {#activites-commerciales}

The "Sales activities" tab of the company record keeps the whole customer follow-up:
calls to make, e-mails, meetings, **with or without an opportunity**. Following up a
regular customer does not need an open deal.

![New activity](img/13-activite-nouvelle.png)

1. "Sales activities" tab, "New activity" card: a clear label ("Call the buyer back about
   the drawing").
2. "Opportunity": leave "None (customer follow-up)" to follow the customer only, or pick
   the deal concerned.
3. The type: sales telephone call, e-mail sent, pre-sales…
4. The due date. Also choose the priority and the person in charge, then click "Submit"
   at the bottom of the card.

![New event](img/14-evenement-nouveau.png)

Further down, the "New event" card is for meetings:

1. The meeting label.
2. The opportunity, if the meeting is about a deal.
3. The type: sales meeting, onsite visit, internal meeting…
4. The start and end dates, then "Submit".

![Activity list](img/15-activites-liste.png)

1. The activity shows in the list. The "Opportunity" column reads "Customer only" when it
   is tied to no deal. The edit button at the end of the row lets you set it to "Closed"
   once done.

> 💡 An opportunity's activities and events also appear in its "Activities" and "Events"
> tabs: same list, seen from the deal.

## 6. The sales calendar {#calendrier-commercial}

The calendar brings together the activities and meetings of all customers.

![Calendar access](img/16-opportunites-calendrier-bouton.png)

1. **Opportunities** menu: "Sales calendar" button at the top right.

![Sales calendar](img/17-calendrier-commercial.png)

1. Filter by salesperson ("All users" by default)…
2. … and by kind: activities, events, or both.
3. Each colour is a type (legend at the top). Clicking an entry opens the record
   concerned: the opportunity, or the customer's "Sales activities" tab.

## 7. Make the quote in one click {#devis-depuis-le-lead}

When the request is clear, no need to create the opportunity then the quote by hand.

On the lead, "Options" card, click "Create the quote".

![Quote created](img/18-devis-cree.png)

1. The quote opens in the **Open** state. An opportunity was created along the way
   (label = e-mail subject), and the lead turns "Converted". The trail at the top of the
   record links lead, opportunity and quote.

You can now enter the lines: see the guide "From prospect to invoice", step 5.

## 8. Lost quote: reason and follow-up {#devis-perdu-relance}

A rejected quote is not a closed deal: the customer may come back. When you set it to
"Lost", the ERP offers to plan the follow-up.

![Reason and follow-up](img/19-motif-relance.png)

On the quote, click the "Lost" arrow. The "Quote lost: why?" window opens:

1. The **reason** (required) and, if needed, a comment (competitor chosen, price gap…).
2. "**Follow up with the customer on**": optional. Pick the follow-up date.
3. Click "Save".

![Follow-up created](img/20-relance-creee.png)

1. A **telephone call** "Follow-up quote …" is created on the chosen date, on the
   customer record, tied to the quote's opportunity and assigned to the quote's
   salesperson. It also appears in the sales calendar.

> ⚠️ The follow-up date cannot be in the past.

> 💡 Forgot to plan the follow-up? The reason shown under the arrows of the lost quote can
> be changed with "Edit", and the window offers the follow-up date again. An opportunity
> set to "Lost" offers the same window.

## 9. Write to the customer from the ERP {#ecrire-au-client}

From a lead, an opportunity or a document (quote, order, invoice…), the "E-mail" button
opens a message already filled in. Each sending is kept in the customer history.

### 9.1 Your signature

Once and for all, save your signature.

![Signature](img/21-signature.png)

1. Click your name at the top right, then "Profile", "E-mail" tab. Type your signature.
2. Click "Update".

> 💡 A logo pasted into the editor is often blocked by Gmail and Outlook: prefer an image
> inserted by its web address (https://…).

### 9.2 Templates and their variables

The suggested texts come from the e-mail templates (Your company › Mail template), one
per document type. In a template, **variables** are replaced when the sending screen
opens.

![Variables](img/22-variables.png)

1. `{client}`, `{contact}`, `{code}` (document number), `{libelle}`, `{utilisateur}`,
   `{entreprise}`, `{signature}`. Without `{signature}` in the template, your signature is
   added at the end of the message.

### 9.3 The sending screen

![Sending screen](img/23-email-piste.png)

1. The subject: for a lead or an opportunity, its label (here the subject of the received
   e-mail).
2. The message, with your signature. You can change everything.
3. Click "To submit" to send.

> ⚠️ What you see is what goes out: variables are replaced when the screen opens, nothing
> is recomputed on sending. If you change the document's contact, reopen the screen.

> 💡 A lead or an opportunity has no PDF: only your message goes out (with the optional
> attachment). From a quote or an invoice, the PDF is attached.

## 10. Read back a sent e-mail {#relire-un-email}

Every record (lead, opportunity, quote, order, invoice…) keeps the "Attached mail" card:
the list of what was sent from that record.

![Attached mail](img/24-emails-attaches.png)

1. Expand the "Attached mail" card (the "+" in its header) and click a sending. The paper
   clip flags an attachment; a red envelope, a failed sending.

![Message read back](img/25-email-relu.png)

1. The recipient, the date, the sender and the message as it went out. The **attached PDF
   is the one that was sent**, not a reprint of today's document: in a dispute, it proves
   what the customer received.

> 💡 Sendings before 1 December 2026 show "PDF not archived": the document was not yet
> kept at sending time.

## What next? {#et-ensuite}

- **Price the quote** (lines, routing, prices), then turn it into an order: guide "From
  prospect to invoice".
- **Revise or vary a quote**, analyse sales losses by reason: guide "Advanced quotes".
- **Follow the deal** on the opportunity's "Summary" tab: quotes, orders, blocking points.
- **Chase overdue invoices**: Invoices › Reminders menu.

## Frequently asked questions {#questions-frequentes}

**"Drop an e-mail" refuses my file.**
Only `.eml` and `.msg` files are accepted. From Outlook, first drag the e-mail to the
desktop, then drop the resulting file.

**The lead was attached to the wrong company.**
The ERP recognised the sender's address on an existing contact, or its domain name.
Correct the third party, address and contact in the lead's "Information" card, then
"Update".

**I don't see "Dictate a lead".**
No artificial intelligence provider is set up, or sending personal data to it is not
allowed (Integrations › AI). Ask your administrator.

**"New opportunity" says "Add a contact and an address to this company first".**
The company has no contact or address yet: add them in the "Contacts" and "Address" tabs
of its record.

**The reason window does not offer "Follow up with the customer on".**
It only opens if at least one loss reason is active (Methods › Loss reasons).

**My colleague did not get the e-mail about the new opportunity.**
The bell always notifies them; the e-mail only if they asked for it in their
notification preferences (their profile).

**My signature does not show in the message.**
It is added when the sending screen opens: save it first (step 9.1), then reopen the
screen.
