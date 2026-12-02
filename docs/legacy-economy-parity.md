# Legacy economy parity

Scope: company administration, goods, trade, employment, and the financial
connections found in the modified WBB board. This is a workflow comparison,
not a commitment to reproduce every old endpoint. Feudal administration and
other legacy subsystems need their own audit.

| Legacy workflow | Current treatment | Decision |
| --- | --- | --- |
| Found and edit a business; associate it with a location and an owner | A company and its Hauptstandort are created together; companies can have multiple sites, co-owners, and delegated roles. | **Replaced.** Keep the site and role model. |
| Pay a founding licence fee based on sector to the local treasury | Company creation does not charge a fee or credit a territory treasury. The old fee is explicit in the `open == 1` branch of [shop administration](../old_wbboard/main_shopadmin.php). | **Missing; defer.** Design the fee with treasury ownership and tax rules, not as a currency sink with no recipient. |
| Deposit and withdraw company money; keep a business book | Money is an item denominated internally in Ten. Authorized characters can hand it over in a scene; site history and company-wide transfers replace the shop-specific book. | **Replaced.** Retain site-local balances and audit records. |
| Reclassify goods, set a sale price, and allocate production output | Each site's inventory retains production, reserved, and sale categories. Jobs can route their outputs to those categories. | **Preserved.** No public stock disclosure is needed. |
| Assign a shop to a thread and show the shop's stock there | Scenes are tied to world locations. Representatives hand over eligible stock on behalf of nearby sites; ordinary characters can deposit goods. | **Deliberately dropped:** fixed shop threads and automatic catalogues. Players negotiate, then payment and delivery remain separate handovers. |
| Buy system-supplied goods from shop administration | The older `open == 2` branch also drew on the old system catalogue. Normal production and trade replace some of its uses, but there is no equivalent supplier workflow. | **Unresolved.** Audit which essential goods have no modern source before considering any controlled supplier. Do not revive automatic checkout as the general trade model. |
| Propose or report a product | The old shop administration inserted product proposals and sent an administrator a message; reporting likewise went by message. There is no equivalent company workflow now. | **Missing; defer.** If needed, use an explicit moderated proposal/report rather than inserting live items and messaging a hardcoded account. |
| Hire, dismiss, assign jobs, and process production and wages | Site-local workers, recipes, tools, stock, wage periods, and strike handling exist. Pending working-calendar activation adds daily shifts and preserves progress across pauses. | **Preserved and extended.** Verify activation before changing recipe durations or wages. |
| Settle dismissal wages from business funds and partly from the owner's pocket; automatically dismiss sufficiently unpaid workers | Dismissal settles site funds and records shortfall; strike recovery keeps assignments and progress. | **Do not copy automatically.** Keep voluntary personal deposits and resumable strikes. Explicit personal liability or dismissal rules would be separate policy decisions. |
| A missing or striking Schreiber disables the old shop payroll UI | The current company UI offers payout when wages are owed and a Schreiber is employed; it does not hide payout because that Schreiber is on strike. | **Preserve recovery.** Do not reintroduce a strike-related lockout. |
| Employ Lieferanten | The old files identify the worker class and show assignment text, but the reviewed code does not establish a complete dispatch-and-delivery workflow. The new roster calls them Fuhrleute and supports internal freight trips. | **Replaced for internal trips.** Treat transport as a modernization, not a reconstruction of verified legacy shipment rules. |

Primary legacy sources: [shop administration](../old_wbboard/main_shopadmin.php),
[shop list](../old_wbboard/main_shop.php), [catalogue](../old_wbboard/shop_look.php),
[thread shop integration](../old_wbboard/thread.php), [worker assignment](../old_wbboard/taetigkeiten.php),
and [legacy helpers](../old_wbboard/_functions.php) (`killworker`).

## Release gate

1. Run the company, calendar, payroll, and transfer regressions on the dedicated test database.
2. Run the company browser workflow on desktop and mobile, with and without JavaScript.
3. Rehearse the documented activation on a fresh private restore before deployment. An older local export is useful for exercising migration, but does not replace a current production-like restore.
4. Require the activation to reconcile successfully, a second run to be a no-op, and the post-element verifier to pass. Keep the compatible database backup for recovery; do not rely on code-only rollback after activation.

## Internal freight and future stops

An available Fuhrperson carries goods between resolved sites of the same company.
Each leg takes eight elapsed simulation hours, independently of workshop shifts.
Cargo is held in the trip's inventory and becomes available at the destination
at arrival. A worker returns empty by default, or stays at the destination when
asked to wait for return cargo. The worker's employment stays at the home site.
The same bounded catch-up that processes production also processes freight arrivals.

Trips use ordered legs, so later stops can reuse the same in-transit inventory.
Before allowing inter-company stops, add explicit handover consent at each stop
and preserve independent payment. Keep route planning, freight contracts, taxes,
recipe balancing, and the labour-market remodel separate.
