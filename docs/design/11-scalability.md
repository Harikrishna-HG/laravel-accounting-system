# 11. Scalability Plan

## 11.1 Headroom today

Two outlets at about 300 bills a day each produce roughly 2–3 million ledger and
stock rows a year ([02-database.md](02-database.md#25-indexes-and-volume)). A
PostgreSQL server on the recommended hardware handles that with a very large margin:
the database will be a few gigabytes after five years, and the busiest moment (a
festival Saturday, perhaps one bill every 20 seconds per counter) is a tiny load.
Nothing in the first years needs scaling work; the plan below is about growing the
*business*, not the hardware.

## 11.2 Growth scenarios

| Scenario | What changes | What stays |
|---|---|---|
| **3rd to 10th outlet** | A new node per outlet, bootstrapped from HQ. Sync becomes hub-and-spoke: every outlet syncs with HQ only, and HQ relays events onward. | Ownership model, IDs, outbox and inbox, posting, reports |
| **Central warehouse** | An outlet with `type = warehouse`: no POS, receives purchases and transfers to stores. Reorder suggestions start from warehouse stock. | Stock ledger and transfers already support it |
| **More counters per outlet** | Pair more terminals; each gets its own series | Nothing else |
| **Dedicated HQ office** | Above about four outlets, move HQ to its own server in the office, so that Outlet A's node becomes an ordinary outlet node | Code unchanged; HQ is a role (`ERP_NODE_ROLE`), not a place |
| **Online shop or marketplace** | An online channel is modelled as an outlet that sells from the warehouse's stock; orders arrive through the API and become invoices from an "online" series | VAT engine, posting, stock |
| **Owner's mobile app** | A read-mostly app on the existing API, reached through WireGuard | API, permissions |
| **CBMS becomes mandatory** | Switch on the `CbmsClient` adapter ([08-tax-invoice.md](08-tax-invoice.md#812-ird-bill-view-and-cbms)) | Invoice model already carries the flags |
| **Franchise or second company** | Add `company_id` to master data and documents and a company switcher. Do this only when needed: outlets already separate operations within one company. | Everything else |
| **Payroll, HR, attendance** | New modules posting salary journals through `PostingService` | Accounting core |
| **SMS and marketing** | Optional outbound gateway for receipts, offers and dues reminders, using the existing consent flag | Customer model |
| **Demand forecasting** | Reorder suggestions from sales velocity by style, size and season, then forecasting on the same history | Data is already captured at variant and outlet level |

## 11.3 Technical levers, in the order they would be needed

| Lever | Trigger | Effort |
|---|---|---|
| Summary tables (already in the design) | From day one | – |
| More indexes and query tuning | Any report slower than 2 seconds | Small |
| Redis for cache and queues | Queue lag over 5 seconds at peak, or many concurrent dashboard users | Small: Laravel drivers swap by configuration |
| Read replica at HQ for reports | Heavy reports slow the POS at HQ | Medium: PostgreSQL streaming replication; reports connect to the replica |
| Partition `journal_lines`, `stock_movements` and `audit_logs` by fiscal year | Over about 10 million rows in any of them | Medium: native declarative partitioning; old years become read-only partitions |
| Archive closed years | More than 7 closed years online | Small: detach old partitions to an archive database that stays queryable |
| Faster PHP runtime (Laravel Octane with FrankenPHP) | API p95 above 300 ms at peak with the database idle | Medium |
| Sync relay at HQ for many outlets | More than four nodes | Built into the hub-and-spoke design; mostly configuration |

## 11.4 Design choices that keep growth cheap

- **UUIDv7 everywhere.** New nodes and terminals never need ID coordination.
- **`outlet_id` on every document and journal line.** A new outlet needs no schema
  change, and outlet reports work immediately.
- **Single-writer ownership.** Adding nodes adds no new conflict cases.
- **Business rules in one domain layer.** The back office, POS, API and any future
  channel run the same actions.
- **Tax isolated in `Domain/Tax`.** A VAT rate change, a new invoice rule or CBMS
  touches one module and its templates.
- **Event outbox.** Today it feeds sync; later the same events can feed integrations
  (e-commerce stock updates, SMS, accounting exports) without touching the actions.

## 11.5 Upgrades with many nodes

- Nodes accept events from the current and the previous schema version, so outlets can
  be upgraded on consecutive nights rather than all at once.
- Migrations are written to be additive within a release (add columns or tables,
  backfill, then remove old ones a release later), so a node one version behind can
  still apply new events.
- The release bundle and the update command stay the same for every node; HQ shows
  which version each node runs.

## 11.6 What not to build early

To protect the go-live date, these stay out of scope until there is a real need:
multi-currency, multi-company, a cloud deployment option, a native mobile POS, and
CBMS integration while turnover is below the threshold. The design leaves room for
each, and none of them is needed to run two clothing outlets well.
