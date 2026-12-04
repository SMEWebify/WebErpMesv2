---
title: Welding, welder qualifications and tests / NDT
summary: Create a welding procedure specification (WPS) and attach its WPQR, follow welder qualifications and their six-monthly confirmations, link the WPS to the routing operation, then record and approve the pressure tests and non-destructive tests of an order line, up to the test report and the NC.
category: Quality
order: 20
duration: 25
icon: fas fa-fire
can: [welding-manage, quality-tests-edit, quality-tests-approve]
updated: 2026-12-04
---

**Goal**: prove that a welded part was made according to a qualified procedure, by a qualified
welder, and that it passed its tests, with a test report filed in the order's records.

**Example used**: the workshop builds two S235 steel drip trays, 6 mm thick, MAG welded
(process 135). We create the welding procedure, record the welder's qualification, link the
procedure to the "Soudage cuve" (tray welding) operation of the routing, then record a passed
hydrostatic test and a failed radiographic test.

## Before you start {#avant-de-commencer}

- The three screens are in the **Quality** menu: "Welding procedures", "Welders" and
  "Tests and NDT". Everyone can **read** them.
- To create or change a welding procedure, a qualification or a stamp: **welding-manage**
  permission.
- To create and fill in a test: **quality-tests-edit** permission. To approve it:
  **quality-tests-approve** permission.
- These three permissions are given to the Admin role. Other roles receive them in Your company
  → Roles and permissions. Without the permission, the page is read-only.
- The welder must exist as an ERP **user**: qualifications are attached to that user.
- A test is made on an **order line** of an open order, and the welding operation must be part of
  that line's routing.

> 💡 These screens never block anything: an unqualified welder can start an operation, a failed
> test prevents neither the delivery note nor the invoice. The ERP **warns and records**; the
> decision stays with the person in charge.

## Overview {#vue-densemble}

```steps
Welding procedure (WPS) and WPQR
Welder qualification
Confirmation every 6 months
WPS on the routing operation
Workshop: Welding card and production sheet
Test on the order line
Approval and test report
NC if rejected
```

---

## 1. Create a welding procedure {#creer-un-mode-operatoire}

The welding procedure specification (WPS) describes how to weld. It rests on a WPQR, the record
proving that this procedure has been qualified.

Menu **Quality → Welding procedures**. The list is on the left, the "New welding procedure" card
on the right:

1. **"WPS code"**: your procedure's reference (here `DMOS-135-…`). The "Revision" is next to it.
2. **"Label"**: what is welded, in plain words.
3. **"WPQR (record no.)"**: the number of the qualification record.
4. **"Process (ISO 4063)"**: the process code (111 stick, 135 MAG, 141 TIG…). The list offers
   the usual codes; any other code is accepted.
5. Click **"Submit"**.

![New welding procedure card](img/01-dmos-nouveau.png)

> ⚠️ **The code cannot be changed after creation**: it is quoted by routings and time entries.
> Check it before clicking "Submit".

### Complete the range

The procedure page opens. Complete its range:

1. **"Joint type"**: BW (butt weld) or FW (fillet weld).
2. **"Material group"**: for example FM1.
3. **"Min. thickness (mm)"** and
4. **"Max. thickness (mm)"**.
5. **"Positions"**: separated by spaces, for example `PA PF`.
6. Click **"Update"**.

![Welding procedure page: range](img/02-dmos-domaine.png)

These fields are used to find the welders whose qualification covers the procedure (section 7).
The "Filler material" is displayed but not compared.

> 💡 A welding procedure is never deleted. When it is no longer used, untick **"Active"** then
> "Update": it is no longer offered in routings, but stays readable on past operations.

## 2. Attach the WPQR {#joindre-le-qmos}

At the bottom of the page, the **"Documents (WPQR, WPS, certificates)"** card stores the
procedure's files:

1. choose the **document type** (here "Quality control");
2. drop the file in the area, or click it to pick the file.

![Attach the WPQR](img/03-dmos-ged.png)

The file appears in the list, under its type:

![The WPQR is stored with the procedure](img/04-dmos-ged-depose.png)

> 💡 Also file the signed WPS. When the WPQR gets a new version, use the file's replace button:
> the previous version remains available.

## 3. Record a welder's qualification {#enregistrer-une-qualification}

Menu **Quality → Welders**. Each welder has a card with their qualifications; the "New
qualification" card is on the right:

1. **"Welder"**: the user concerned.
2. **"Standard"**: ISO 9606-1 is suggested.
3. **"Process (ISO 4063)"**: required.
4. **"Qualified on"**: required.
5. **"Valid until"**: the certificate's end date. Leave it empty when there is none (validity
   is then maintained by the confirmations).
6. Fill in the **"Certificate no."**, then click **"Submit"**.

![New qualification card](img/05-qualif-nouvelle.png)

The qualification page opens. Complete its range, as for the procedure:

1. **"Product (P plate / T pipe)"**;
2. **"Joint type"**;
3. **"Material group"**;
4. the covered **thicknesses**;
5. the qualified **"Positions"**.

Add the **"Examiner / body"**, then click **"Update"**. Attach the certificate in the
"Documents" card at the bottom of the page.

![Qualification page: range](img/06-qualif-domaine.png)

> 💡 Leave **"Designation"** empty: the ERP builds it from the fields
> (`ISO 9606-1 135 P BW FM1 …`). Fill it only to copy the exact designation of the certificate.

> ⚠️ The welder of a qualification cannot be changed: a qualification is issued to a person. In
> case of mistake, untick "Active" and create a new one.

## 4. Confirm the qualification every six months {#confirmer-tous-les-six-mois}

The standard requires the employer to confirm every **6 months** that the welder has welded
within the range of the qualification. On the qualification page, the **"Six-monthly
confirmations"** card records it.

Right after creation, the header shows **"Confirmation due"** (1) here: the **"Next
confirmation"** (2) is less than 30 days away.

!["Confirmation due" status](img/07-qualif-a-confirmer.png)

To confirm:

1. the **date** is today's (you can change it);
2. add a **comment**, for example the work that proves it;
3. click **"Confirm"**.

![Confirm the qualification](img/08-qualif-confirmer.png)

The qualification is **"Valid"** again (1), the confirmation is recorded with its author (2) and
the next due date moves 6 months later. The **"Covered procedures"** card (3) lists the
procedures this qualification covers.

![Valid qualification, confirmation recorded](img/09-qualif-valide.png)

> ⚠️ The confirmation date can be **neither in the future nor before the qualification date**,
> and an inactive qualification cannot be confirmed: the ERP refuses with a message.

## 5. Read a qualification's status {#etats-des-qualifications}

The status is computed every day, never typed in:

| Status | Meaning |
|---|---|
| **Valid** (green) | Within its dates, confirmation up to date |
| **Expiring soon** (orange) | The end of validity is less than 30 days away |
| **Confirmation due** (orange) | The next confirmation is less than 30 days away |
| **Confirmation overdue** (red) | The next confirmation date has passed |
| **Expired** (red) | The "Valid until" date has passed |
| **Withdrawn** (grey) | The qualification has been deactivated |

The **next confirmation** = date of the last confirmation (or, if none, qualification date)
+ 6 months.

> 💡 A welder can weld under a "Valid", "Expiring soon" or "Confirmation due" qualification. With
> "Confirmation overdue", "Expired" or "Withdrawn", the workshop screen warns them (section 9).

## 6. Stamp and list of welders {#poincon-et-liste-des-soudeurs}

The **stamp** is the mark the welder strikes next to the weld. In the **Welders** list, it is
entered in the header of the welder's card:

1. type the stamp (here `S07`);
2. click the **floppy disk**.

![Enter the stamp](img/10-soudeur-poincon.png)

The card then lists each qualification with its **"Next confirmation"** (1) and its
**"Status"** (2): this is the screen to check when preparing upcoming confirmations.

![A welder's qualifications](img/11-soudeurs-liste.png)

> ⚠️ A stamp is **unique**: two welders cannot share it. The stamp is shown next to the welder's
> name on tests.

## 7. Who can weld this procedure? {#soudeurs-qualifies-dun-mode-operatoire}

Go back to the procedure page. The **"Welders qualified for this procedure"** card (1) lists the
welders with an active qualification that covers it, with their stamp and status.

![Welders qualified for the procedure](img/12-dmos-soudeurs.png)

A qualification **covers** a procedure when:

- the process is the same;
- the joint type fits (a BW qualification also covers FW);
- the material group is the same;
- the procedure's thicknesses (and diameter) are within those of the qualification;
- every position of the procedure is on the qualification.

> ⚠️ This check is **simplified**: an empty field on either side is not compared, filler
> material and the standard's equivalence tables are not checked. The welding coordinator
> remains the judge.

## 8. Link the procedure to the routing operation {#dmos-sur-la-gamme}

Open the routing of the order line (order page, "Lines" tab, line menu → "Tasks", then "Manage
tasks"). On the welding operation, open the **⋮** menu then **"Edit"**:

1. in **"Welding procedure (WPS)"**, choose the procedure;
2. click **"Update"**.

![Choose the procedure on the operation](img/13-gamme-dmos.png)

> ⚠️ The field only appears when **at least one active procedure** exists. It is not offered on
> template routings (Methods): choose the procedure on the line's routing.

> 💡 The procedure follows the routing: it is copied when the routing is copied (duplication,
> quote converted into an order). On every time entry, the ERP keeps the procedure and the
> welder who clocked in.

## 9. In the workshop: the "Welding" card {#ecran-tache-soudage}

On the operation's tracking screen, the **"Welding"** card (1) recalls the procedure, the WPQR,
the process, the positions and the filler material.

When **the logged-in person** has no usable qualification covering this procedure, an orange
**warning** is shown in the card. When clicking **"Play"** (2), the ERP asks again: "Start
anyway?".

!["Welding" card and warning](img/14-tache-soudage.png)

> ⚠️ It is a **warning, never a block**: the welder can start. The warning concerns the person
> logged in on the station; if an operator clocks in for someone else, the check is not made on
> the right welder.

## 10. The production sheet {#fiche-suiveuse}

The **"Production sheet"** button (1) of the tracking screen prints the order's sheet. It is
also on the order page, information tab ("i" icon), "Job traveler" row, "Print" button.

!["Production sheet" button](img/15-tache-fiche-suiveuse.png)

Under the welding operation, a **"Welding procedure"** row (1) recalls the procedure and leaves
a box for the **welder's stamp**.

![Production sheet: procedure row](img/16-fiche-suiveuse-dmos.png)

> 💡 An operation without a procedure prints exactly as before. If your company uses a
> customised production sheet, this row does not appear until the layout has been adapted.

---

## 11. Create a test {#creer-un-essai}

Menu **Quality → Tests and NDT**. A test is about an order line: hydrostatic test, pneumatic
test, leak test, visual testing (VT), penetrant testing (PT), magnetic particle testing (MT),
radiographic testing (RT) or ultrasonic testing (UT). In the **"New test"** card:

1. **"Order line"**: the lines of open orders, grouped by order;
2. **"Type"**;
3. click **"Submit"**.

!["New test" card](img/17-essai-nouveau.png)

The test gets an `ESS-…` number and its page opens, with the **test standard** suggested by the
type (EN 13445-5 for a hydrostatic test, EN ISO 17636-1 for radiography…).

## 12. Fill in the test {#saisir-lessai}

The page is filled from top to bottom. **"Test object"** card:

1. **"Operation"**: the inspected routing operation (here "Soudage cuve");
2. **"Weld / area reference"** and the part reference;
3. **"Welder"**: the stamp is shown in brackets.

![Test object](img/18-essai-objet.png)

**"Method"** card: acceptance criterion, extent ("100 %", "10 % of welds"…) and, for a pressure
test, the **test conditions** (pressures, unit, hold time, temperature, medium). For a
non-destructive test, the card asks for the **technique** instead.

Then:

1. **"Operator (employee)"**, or an **external contractor** with their certification;
2. **"Equipment"**: pressure gauge, detector… The calibration due date is shown in the list;
3. **"Test date"**;
4. **"Result"**: "Pending", "Accepted" or "Rejected".

Write down the **findings**, then click **"Save"** at the bottom of the page.

![Operator, equipment, date and result](img/19-essai-resultat.png)

> ⚠️ The **operation** must belong to the test's order line, otherwise saving is refused.

> 💡 Yellow warnings, never blocking, appear at the top of the page: equipment whose calibration
> had expired on the test date, external operator without certification, rejected test without
> an NC. The calibration due date is **kept as it was** at the time of the test.

Attach films, photos or the external operator's report in the "Documents" card at the bottom of
the page.

## 13. Approve the test and get the report {#viser-lessai}

While the result, the date or the operator is missing, the **"Approval"** card lists them and
the button is greyed out. Once the test is complete, click **"Approve the test"** (1), then
confirm.

![Approve the test](img/20-essai-viser.png)

After approval:

1. a banner shows who approved it and when: **the test can no longer be changed**;
2. the **"Report"** button opens the test report.

![Approved test and report button](img/21-essai-vise.png)

The report shows the customer, order, line, operation, references, welder, method, operator,
equipment, result and signatures. It is filed in the documents of **the order line** (type
"Quality control") and in those of the test.

![The test report](img/22-essai-pv.png)

> ⚠️ **Approval is final**: the test is frozen and its report is never regenerated. Read the page
> again before approving. To correct an approved test, record a new test.

## 14. Rejected test: open an NC {#essai-non-conforme}

Here, the radiography of weld S3 shows a lack of penetration. The result is set to
**"Rejected"** and the page is saved:

1. a warning recalls "Rejected test without an open NC";
2. the **"Linked NC"** card offers **"Open a NC"**.

![Rejected test](img/23-essai-non-conforme.png)

One click creates the non-conformity (code `NC-ESS-…`), prefilled with the test, standard,
criterion, findings, operator, order and operation. People subscribed to non-conformity
notifications are informed.

![NC created and linked to the test](img/24-essai-nc.png)

The NC is then handled in **Quality → Non-conformities** (see the guide "Quality —
non-conformities and inspection").

> 💡 A test opens **only one NC**. The button remains available after approval: you can approve
> the rejected report and open the NC afterwards.

## 15. Follow the tests {#liste-des-essais}

The **Tests and NDT** list can be filtered by type, result, text (test number, reference, order)
and by the **"To approve"** box (1), which keeps only tests not yet approved. Each row shows the
result and, once approved, the date and author of the approval (2, 3).

![List of tests](img/25-essais-liste.png)

---

## What next? {#et-ensuite}

- Handle the NC opened from the test: analysis, rework, possibly a derogation (guide "Quality —
  non-conformities and inspection").
- Record a new test on the repaired weld, then approve it.
- Check the **Welders** list regularly to confirm "Confirmation due" qualifications on time.
- Find the reports in the order line's documents, to build the file handed to the customer.

## Frequently asked questions {#questions-frequentes}

**I don't see the "New welding procedure" (or "New qualification") card.**
You lack the **welding-manage** permission: the screens are read-only.

**The "Welding procedure (WPS)" field does not appear in the routing.**
No procedure is active, or you are on a template routing (Methods). Create or reactivate a
procedure, then edit the operation on the line's routing.

**The welder is qualified but does not appear in "Welders qualified for this procedure".**
One criterion does not match: process, joint, material group, thicknesses, diameter or
positions. Compare both pages. Also check that the qualification is active.

**The workshop screen warns a welder who is qualified.**
The warning concerns the logged-in person. If the welder clocks in under someone else's account,
that account is checked. Also check the status of their qualification (confirmation overdue,
expired).

**The ERP refuses my confirmation.**
The date is in the future, before the qualification, or the qualification is inactive.

**The order line is not offered for a new test.**
Only article lines of open orders are offered (not titles, subtotals or texts, nor delivered or
cancelled orders).

**The "Approve the test" button is greyed out or missing.**
Greyed out: the result is "Pending", or the date or operator is missing. Missing: you lack the
**quality-tests-approve** permission, or the test is already approved.

**I made a mistake after approval.**
An approved test can no longer be changed and its report is not regenerated. Record a new test
that replaces the previous one, and explain it in its comment.

**Does a rejected test block delivery?**
No. Neither the delivery note nor the invoice reads the tests. The NC and, if needed, a
derogation govern what happens next.
