---
title: "The workshop tablet: station, receipt, documents, cuts, NC"
summary: The workshop tablet screens beyond the operation tracking screen — a machine's queue, receiving a supplier delivery and putting it into stock with its heat number, production sheets and shipping notes, reporting a non-conformity at the station, declaring a sheet cut and the scan screen.
category: Production
order: 11
duration: 20
icon: fas fa-tablet-alt
updated: 2026-12-04
---

**Goal**: do in the workshop, on a tablet, what used to need a trip to the office: see a
machine's work, receive a delivery, open a document, report a defect, declare a cut.

> 💡 Screenshots show the French interface; button names are given as they appear in the English interface.

**Who is it for**: **operators**, **storekeepers** and the **workshop manager** who sets up
the tablets (sections 1 and 9).

## Before you start {#avant-de-commencer}

- The **operation tracking screen** (Play, Pause, End, good parts and scrap, material taken
  from stock) is covered by the guide "Workshop and production": this guide does not repeat it.
- **Machines** (resources) must be created and linked to their work centre (guide
  "Methods, the workshop dictionary").
- **Receiving** requires purchase orders that have been placed (guide "From request for
  quotation to supplier invoice").
- The **Declare a cut** tile only shows with the "stock-cut-declare" permission (Admin role
  by default; give it to the operators who cut).

## Overview {#vue-densemble}

```steps
Open the workshop home
Choose your station
Receive a delivery
Put into stock
Open a document
Report a defect
Declare a cut
Scan
```

---

## 1. The workshop home {#accueil-atelier}

On the tablet, open your instance address followed by **/workshop** and bookmark it. The
screen is designed for fingers: large tiles, no side menu.

![Workshop home](img/01-accueil-tuiles.png)

1. **Scan**: the scan screen for production sheets (section 8).
2. **Station**: the operations of the machine (section 2).
3. **Receipt**: receive a supplier delivery (sections 3 and 4).
4. **Documents**: production sheets and subcontracting shipping notes (section 5).
5. **Declare a cut**: sheet or remnant used, remnants returned (section 7).

The other tiles (tasks list, production declaration, stock, reports, Andon) are described in
the guide "Workshop and production".

---

## 2. The Station screen: a machine's queue {#ecran-poste}

A tablet mounted on a machine shows the work of **that machine**, without searching.

**The first time**, the **Station** tile asks "Which station is this?". Tap the machine.

![Choosing the station](img/02-poste-choix.png)

1. The machine of this tablet.

The choice is **kept by the tablet**: afterwards, the Station tile opens its queue directly.

![Station queue](img/03-poste-file.png)

1. The operation **in progress** comes first, with the name of the operator who started it.
2. The next ones, marked **Up next**, in planning order (start date, then end date). A
   passed date turns red with "Late".
3. **Change station**: to attach the tablet to another machine.

Each card shows the part, the order, the **good parts out of the quantity to make** and the
due date. Tap a card to open the operation tracking screen.

> 💡 Operations of this work centre **with no machine assigned** are listed too: they are
> waiting for the first free machine.

> 💡 The queue **refreshes by itself every minute**. Only operations of open, in-progress or
> partly delivered orders are shown.

---

## 3. Receive a supplier delivery {#reception}

When the truck arrives, the storekeeper records the receipt without going to the office.

**Step 1: the supplier.** **Receipt** tile: the screen lists the suppliers that still have
purchase order lines to receive.

![Choosing the supplier](img/04-reception-fournisseur.png)

1. Tap the **supplier** who is delivering (the badge counts its lines to receive).
2. **Receipts to put away**: receipts from the last 30 days with an item still waiting to
   be put into stock (section 4).

**Step 2: what has arrived.**

![Received lines and delivery note](img/05-reception-lignes.png)

1. **Tick** each line that has arrived ("Tick all" for the whole delivery).
2. Enter the supplier's **Delivery note number**.
3. **Delivery note photo**: the tablet opens the camera (a PDF is accepted too). Optional;
   the photo is filed with the receipt.
4. Click **"Receive"**.

The receipt is created with an automatic number, then the screen moves on to putting into
stock.

> ⚠️ Each ticked line is received for its **whole remaining quantity**. Partial delivery:
> leave the line unticked and record the receipt at the office ("Waiting for receipt" screen of the
> Purchase menu), where the quantity can be entered.

> 💡 **Receipt inspection** (accepted and rejected parts, certificate) is done at the office,
> on the receipt record.

---

## 4. Put into stock, with the heat number {#mise-en-stock}

The **Put into stock** screen lists each item received. Lines without an item (carriage,
services) show "No item: not put into stock".

![Put into stock](img/06-mise-en-stock.png)

1. **Location**: where the item is already in stock, or a **new location**.
2. **Heat number**: read from the material certificate or the sheet.
3. **Supplier batch**: optional.
4. Click **"Put away"**.

![Item put away](img/07-mise-en-stock-rangee.png)

1. The line switches to "Put away", with its location.
2. **Finish later**: the remaining lines wait in "Receipts to put away" on the Receipt screen.

> 💡 A **batch** is created when the item is batch-tracked (the form says so: "Batch-tracked
> item: a batch is created") or as soon as a heat number or supplier batch is entered. That
> batch and its heat number are what the workshop will consume and then find on the
> production sheet.

> ⚠️ A line is never put away twice: a double tap on "Put away" has no effect. A wrong
> location is fixed at the office with a stock transfer.

---

## 5. Workshop documents {#documents}

**Documents** tile: documents to print or read at the station, read-only.

![Documents](img/08-documents.png)

1. **Search**: order number, label or note number. If the production sheet carries the scan
   codes (section 9), scanning an operation code finds its order.
2. **Production sheets** of open, in-progress or partly delivered orders: "Open" shows the
   PDF in a new tab.
3. **Subcontracting shipping notes** being prepared or shipped: the list of parts sent to the
   subcontractor (treatment, painting…), without prices.

The operation tracking screen also offers the **Production sheet** button of its order:

![Production sheet from the operation](img/09-tache-fiche-suiveuse.png)

1. **Production sheet** followed by the order number.

---

## 6. Report a non-conformity at the station {#non-conformite-au-poste}

A part out of tolerance, a surface defect, doubtful material: the operator reports it from
the operation screen, **Quality** card.

![Quality card](img/10-tache-nc.png)

1. Click **"New non conformity"**.

![Report a non-conformity](img/11-nc-formulaire.png)

1. **Parts affected**: the number of parts.
2. **Defect**: pick from the quality team's list (optional).
3. **What is wrong**: describe what you see (dimension, finish, material, machine…).
   Required.
4. **Photos**: up to 5, taken with the tablet. Optional.
5. Click **"Report"**.

The non-conformity is created, linked to the operation and the order, and **the quality team
is notified**. The screen goes back to the operation with the message "Non-conformity …
reported".

> 💡 "Cancel" goes back to the operation without creating anything. The follow-up (analysis,
> actions, cost) is handled at the office, in the Quality module.

---

## 7. Declare a sheet cut {#declarer-une-decoupe}

A sheet (or a remnant) goes through the cutting machine: the declaration **takes it out of
stock**, spreads the parts over the order operations and **puts the remnants back in stock**.

**The source.** **Declare a cut** tile:

![Source of the cut](img/12-decoupe-source.png)

The **Programs of the open orders** card lists the cutting programs (.bvc, .lxds) filed in the
orders' documents: tap one, then choose the nest that was cut. Otherwise:

1. **Upload a program**: a .bvc or .lxds file from a USB stick or the computer (it is read,
   not kept);
2. **No program: enter the cut**: you choose the sheet and enter everything.

> 💡 From the tracking screen of a **material** operation (a sheet), the "Remove from stock"
> card offers the **Declare a cut** link: the sheet and the operation are then already filled
> in. That is the case in the next screenshot.

**Entering the cut.**

![Entering the cut](img/13-decoupe-saisie.png)

1. **Piece taken out of stock**: the screen **proposes** a piece (★ Proposed). Standard
   format: the oldest full sheet. Smaller format: the remnant that fits with the least waste.
   You can pick another one.
2. **Number of sheets** cut; then, if needed, the usage (%), the program name and a comment.
3. **Parts cut**: for each order operation, the quantity cut. "Add a task" for another order
   nested on the same sheet.
4. **Remnants put back in stock**: X × Y dimensions and number ("Add a remnant"). A remnant
   planned by the program is proposed: untick it if it went to scrap.
5. Click **"Confirm the cut"**.

![Cut recorded](img/14-decoupe-validee.png)

1. The cut is recorded; "View" opens the nest, "Declare another cut" starts again.

> ⚠️ **Nothing is saved before "Confirm the cut"**, but then the sheet leaves stock
> **immediately**. A given nest of a program can only be declared **once**: it then shows
> "Already declared".

> ⚠️ The **"Also declare the good parts on the tasks"** box is unticked by default. Only tick
> it if nobody records these parts on the operation screen: otherwise they would be counted
> twice.

> 💡 A part left **without a task** is kept on the nest, with no order: the sheet still leaves
> stock.

---

## 8. The scan screen {#ecran-de-scan}

**Scan** tile: the operator scans an operation code printed on the production sheet (barcode
scanner, or the "Camera" button when the tablet's browser can read codes).

![Scan screen](img/15-scan.png)

1. The **scan field**: it receives the code read by the scanner.

What a scan does depends on the **mode**, shown at the top right and set for the whole
instance (section 9):

- **Open the task**: the scan opens the operation tracking screen;
- **Start / finish**: first scan = start, next scan = finish (a paused operation resumes);
- **Start / finish with quantities**: at the finishing scan, the screen asks for the good
  quantity and the scrap, then finishes.

The centre of the screen shows the result of the last scan (green: started, blue: finished,
red: refused, with the reason), and the bottom the last scans.

> 💡 **Badges**: if operators have a badge code (user record, "Badge code (scan screen)"
> field), they scan their badge first and the clocking is recorded in their name. Without a
> badge, it is recorded under the signed-in account.

> ⚠️ In "Start / finish" mode, **every scan records** a start or a finish. A second scan of the
> same code right after is ignored ("Duplicate scan ignored").

---

## 9. Setting up the tablets: permissions and settings {#reglages-atelier}

**Operator limited to the workshop.** Give an "Operator" role the **"workshop-only"**
permission: at login the operator lands on the workshop home, and desktop pages send them back
to the workshop. The screens of this guide stay open to them. An account without this
permission keeps the desktop / workshop choice.

**Shared station with badges.** The **"workshop-kiosk"** permission locks a station account
on the scan screen: every clocking then requires an operator's badge.

**Settings** (Your company, **Manufacturing information** card):

- **Scan screen mode** (section 8);
- **Scan codes on the production sheet**: prints for each operation the code read by the scan
  screen;
- **Hide times and progress on the task screen**: operators no longer see planned times,
  logged time or OEE. Clocking and part declaration do not change, and times are still
  recorded for the office. The "production-times-view" permission keeps the full display.

> 💡 The Station screen **never** shows times, only quantities, whether times are hidden or
> not.

## What next? {#et-ensuite}

- Operations are recorded on the tracking screen: guide "Workshop and production".
- Receipts are inspected and invoiced at the office: guide "From request for quotation to
  supplier invoice".
- Non-conformities reported at the station are handled in the Quality module: guide
  "Quality — non-conformities and inspection".
- Parts sent to a subcontractor leave with their shipping note, prepared at the office
  (Purchase › Subcontracting).

## Frequently asked questions {#questions-frequentes}

**The "Declare a cut" tile does not show.**
Your account does not have the "stock-cut-declare" permission: ask your administrator.

**The Station tile always opens the same machine.**
The tablet has kept its station. Open the queue, then "Change station".

**My operation is not in the station queue.**
It is assigned to another machine, its order is not in progress, or it is finished. Check the
operation's resource ("Scheduling" card of the tracking screen).

**The supplier does not appear in Receipt.**
It has no purchase order line left to receive: the order may not be placed yet, or already
received.

**The supplier delivered only part of a line.**
Do not tick the line in the workshop: record the receipt at the office, where the quantity can
be entered.

**I forgot the heat number when putting away.**
Once the line is put away, the workshop can no longer enter it: tell the office before the
material is consumed.

**"This nest has already been declared".**
Someone has already confirmed it: the sheet is already out of stock. Open the nest with
"View" to check.

**The scan answers "No task matches this code".**
The code comes from an old production sheet or another instance: reprint the order's
production sheet.
