# 7. Security Design

## 7.1 What we protect and from whom

| Asset | Threat | Main controls |
|---|---|---|
| Sales and VAT records | Staff deleting or altering bills to pocket cash; altering records before an audit | Immutable invoices, database triggers, gap detection, hash-chained audit log, paper anchor on Z reports |
| Cash | Under-ringing, fake refunds, unrecorded discounts | Blind cash count, refund and discount limits with manager PIN, control reports |
| Stock | Theft disguised as damage, transfer shortages | Adjustment approval, transfer variance alerts, stock counts, negative stock report |
| Customer and supplier data | Leakage via a stolen PC, tablet or backup drive | Full-disk encryption, encrypted backups, device revocation |
| The whole system | Ransomware on a Windows PC, a dead server disk, a burglary | Pull-based offsite copy at the other outlet, rotated offline drive, tested restores |
| Accounts | Password guessing, shared passwords, a cashier using a manager's session | Lockouts, personal PINs, auto-lock, 2FA for owner and accountant |
| Network | Snooping on Wi-Fi, an attacker on the guest network | TLS on the LAN, POS VLAN, WireGuard between outlets, nothing exposed to the internet |

## 7.2 Layers

```mermaid
flowchart TB
    U[User] -->|PIN or password, optional 2FA| D[Paired device or browser]
    D -->|TLS from the local CA| N[Nginx on the outlet server]
    N --> M[Laravel middleware: auth, device token, permission, outlet scope, rate limit]
    M --> A[Actions: business rules, limits, approvals]
    A --> DB[(PostgreSQL: least-privilege role, triggers, constraints)]
    DB --> FS[Encrypted disk]
    DB --> BK[Encrypted backups: local, USB, peer outlet]
    A --> L[Audit log, hash-chained, append-only]
```

Each layer assumes the one above it can fail. Even if a bug in a controller lets an
edit through, the database trigger still refuses to change an issued invoice.

## 7.3 Roles and permissions

The existing `roles`, `permissions` and `permission_role` tables and the
`CheckPermission` middleware stay. The permission list grows, and an outlet scope is
added on top.

Legend: ✓ allowed · **own** limited to the user's outlet(s) or own shift · **HQ** only on
the HQ node (master data) · – not allowed.

| Permission | Owner | Accountant | Manager | Cashier | Storekeeper | Auditor |
|---|---|---|---|---|---|---|
| `dashboard.view` | ✓ | ✓ | own | own shift | own | ✓ |
| `pos.sell` | ✓ | – | ✓ | ✓ | – | – |
| `pos.refund` | ✓ | – | ✓ | ✓ within limits | – | – |
| `pos.cash-movement` | ✓ | – | ✓ | ✓ | – | – |
| Discount limit | unlimited | – | 20 % | 5 % | – | – |
| `invoices.reprint` | ✓ | ✓ | ✓ | same day, own bills | – | – |
| `approve.discount`, `approve.refund`, `approve.credit` | ✓ | – | ✓ | – | – | – |
| `sales.view` | ✓ | ✓ | own | own shift | – | ✓ |
| `customers.view`, `customers.manage` | ✓ | ✓ | ✓ | view + quick-add | – | view |
| `receivables.view`, `receivables.manage` | ✓ | ✓ | own | – | – | view |
| `catalog.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `catalog.manage` | ✓ | – | HQ | – | HQ | – |
| `prices.manage` | ✓ | – | HQ | – | – | – |
| `labels.print` | ✓ | – | ✓ | – | ✓ | – |
| `stock.view` | ✓ | ✓ | ✓ | lookup only | ✓ | ✓ |
| `stock.adjust`, `stock.count`, `transfers.manage`, `goods.receive` | ✓ | – | own | – | own | – |
| `stock.approve` | ✓ | – | own | – | – | – |
| `suppliers.manage`, `purchases.manage` | ✓ | ✓ | create PO | – | – | view |
| `purchases.approve` | ✓ | – | – | – | – | – |
| `payables.view`, `payables.manage` | ✓ | ✓ | – | – | – | view |
| `expenses.manage` | ✓ | ✓ | petty cash, own | – | – | view |
| `accounts.manage`, `journals.post`, `bank.reconcile`, `opening.manage` | ✓ | ✓ | – | – | – | – |
| `journals.view` | ✓ | ✓ | – | – | – | ✓ |
| `periods.lock` | ✓ | ✓ | – | – | – | – |
| `periods.unlock`, `fiscal-year.close` | ✓ | – | – | – | – | – |
| `reports.sales`, `reports.stock`, `reports.purchases` | ✓ | ✓ | own | – | stock only | ✓ |
| `reports.profit`, `reports.vat`, `reports.financial`, `reports.ledgers` | ✓ | ✓ | – | – | – | ✓ |
| `reports.controls` | ✓ | ✓ | own | – | – | ✓ |
| `users.manage`, `roles.manage`, `settings.manage` | ✓ | – | – | – | – | – |
| `audit.view` | ✓ | ✓ | – | – | – | ✓ |
| `backups.manage` | ✓ | – | ✓ | – | – | – |
| `backups.restore` | ✓ | – | – | – | – | – |
| `system.view` | ✓ | – | ✓ | – | – | – |

**Segregation of duties.** The cashier sells but cannot adjust stock or see costs. The
storekeeper moves stock but cannot sell or see sales totals. The accountant posts
journals but cannot sell or move stock. The manager approves but cannot change the
books. The owner can do everything, but every owner action is audited, and restore,
period unlock and year close require re-entering the password.

**Mapping from today's permissions.** `products.manage` → `catalog.manage`;
`clients.manage` → `customers.manage`; `invoices.manage` → `sales.view` + `pos.sell`;
`payments.manage` → `receivables.manage` + `payables.manage`;
`purchase-orders.manage` → `purchases.manage`; `reports.view` → the `reports.*` set;
`dashboard.view`, `expenses.manage`, `users.manage`, `roles.manage` and `audit.view`
are kept as they are.

**Outlet scope.** `user_outlets` lists the outlets each user may work at. An
`OutletScope` global scope on every outlet-owned model filters queries automatically,
and actions refuse to write to an outlet outside the list. Owner and Accountant roles
get all outlets.

## 7.4 Authentication

| Topic | Design |
|---|---|
| Password storage | Hashed with bcrypt at cost 12 (the current `BCRYPT_ROUNDS`), or Argon2id where PHP supports it. Hashing is one-way: nobody, including the owner or a database administrator, can read a password. |
| Password policy | At least 10 characters, checked against a bundled list of common passwords. Laravel's `uncompromised()` rule needs the internet, so it is not used. No forced periodic changes; change on suspicion. |
| Lockout | 5 failed attempts lock the account for 15 minutes; every failure is audited (the existing `LogAuthentication` listener). |
| POS PIN | 6 digits, separate from the password, stored hashed, valid only on paired terminals at the user's outlets, with the same lockout. A manager's PIN also signs approvals. |
| Two-factor | TOTP (authenticator app; works offline) is required for Owner and Accountant, and for anyone signing in over the VPN from outside an outlet. Ten one-time recovery codes. |
| Devices | Terminals are paired with a one-time code and hold a device token bound to one outlet and series. A lost device is revoked in one click, and its token stops working immediately. |
| Default accounts | The seeded development accounts in the README are never created in production. A first-run wizard makes the owner set a password and 2FA. |
| Break-glass | If the owner is locked out: `php artisan erp:owner-reset` on the server console only (not over the network), audited, and the action shows on the dashboard for 30 days. |

## 7.5 Authorization and approvals

1. Route middleware checks the permission (as today).
2. The outlet scope limits data to the user's outlets.
3. Policies check record-level rules: a cashier sees only their own shift; a reprint
   by a cashier is allowed only on the same day.
4. Actions enforce limits (discount %, refund amount, credit limit, adjustment value).
   Above a limit the action returns `APPROVAL_REQUIRED`. A manager enters their PIN
   on the same device, giving a one-use approval token bound to that action and
   amount. The `approvals` table records who asked, who approved, why, and the
   document it was used on.

## 7.6 Session management

| Setting | Value |
|---|---|
| Driver | Database (as today) |
| `SESSION_ENCRYPT` | `true` (currently `false`) |
| Cookies | `Secure`, `HttpOnly`, `SameSite=Strict` |
| Idle timeout | Back office 30 minutes; POS auto-lock after 3 minutes idle (PIN to resume, cart kept) |
| Absolute timeout | 12 hours; POS user tokens also end at shift close |
| On sign-in | Session ID regenerated (Laravel default) |
| On password change or role change | All other sessions and tokens of that user are revoked |
| Visibility | "Active sessions" page per user, with device, IP and last activity; the owner can revoke any session |
| POS concurrency | One open shift per cashier; a second sign-in on another terminal asks to close or hand over the first |

## 7.7 Encryption and keys

| Layer | Approach |
|---|---|
| Browser to server | HTTPS with certificates from a local certificate authority (step-ca or mkcert) installed on every device; TLS 1.2 and 1.3 only; HSTS |
| Between outlets | WireGuard tunnel; the sync API additionally requires a node token and accepts only the peer's tunnel address |
| Database at rest | Full-disk encryption of the server: LUKS2 on Ubuntu (unlocked by TPM2 at boot) or BitLocker on Windows. This covers the data files, write-ahead log, temporary files and logs. Community PostgreSQL has no built-in transparent data encryption, so disk encryption is the standard way to meet "database encryption". |
| Sensitive columns | Laravel `encrypted` cast for secrets only: wallet API keys, SMTP password, supplier bank account numbers. Data that must be searched or printed (names, phone, PAN) relies on disk encryption. |
| Backups | Encrypted with `age` to the owner's public key before they leave PostgreSQL's directory. Only the private key can restore them. |
| Printers | Raw ESC/POS on TCP 9100 is not encrypted; printers sit on the POS VLAN only |

| Key or secret | Where it lives | Backup of the key |
|---|---|---|
| `APP_KEY` (encrypts sessions and encrypted columns) | `.env` on each node | Sealed envelope in the safe and in the owner's password manager. Without it, encrypted columns in a restored backup cannot be read. |
| Backup private key (`age`) | Never on the servers | Printed copy in the safe, plus a USB copy held by a second trusted person |
| Disk encryption recovery key | Never on the servers | Printed copy in the safe |
| Local CA root key | Offline USB, used only to issue or renew certificates | Second offline USB |
| Database password, WireGuard keys, node tokens | `.env` and WireGuard config on each node | Re-creatable; rotate on staff changes or suspicion |

## 7.8 Audit trail and tamper evidence

The existing `audit_logs` table, `Auditable` trait and `AuditRecorder` are kept and
extended.

- **What is logged:** sign-ins and failures; every create, update and delete on
  audited models (already done); and these business events: invoice issued, printed,
  reprinted; credit note; discount, refund and credit approvals; drawer opened without
  a sale; price change; stock adjustment, count and transfer; period lock and unlock;
  year close; user, role and settings changes; device pair and revoke; backup and
  restore; sync rejections.
- **Context on every row:** user, outlet, terminal, IP, user agent, route, old and new
  values (already captured), and a timestamp from the server clock.
- **Append-only:** triggers on MySQL and SQLite exist; a PostgreSQL trigger and
  `REVOKE UPDATE, DELETE, TRUNCATE` are added ([02-database.md](02-database.md#audit-log-on-postgresql)).
- **Hash chain:** each row stores `row_hash = sha256(prev_hash + row)`. A nightly job
  verifies the chain and alerts on the first broken link.
- **Paper anchor:** the Z report printed at every shift close shows the current chain
  hash (first 12 characters). Rewriting history in the database would no longer match
  the paper in the drawer.
- **Second copy:** audit rows sync to the HQ node, so a tampered chain on one node can
  be compared with the other.
- **Retention:** never purged automatically. Keep at least the statutory period for
  accounting records (confirm with your auditor).

## 7.9 Retail fraud controls

| Risk | Control |
|---|---|
| Bill deleted after the customer pays cash | Invoices cannot be deleted; numbering gaps are alerted |
| Bill "edited" to a lower amount | Invoices cannot be edited; corrections only by credit note, which is logged and reported |
| Fake refund | Refund needs the original bill, goes back to the original method by default, and needs manager approval above Rs 2,000 or after 7 days |
| Unauthorised discounts | Role limits; approval by PIN; "discounts over limit" and "discount by cashier" reports |
| Reprint used as a second bill | Every reprint says "COPY OF ORIGINAL (n)" and is logged |
| Drawer opened without a sale | "No sale" needs a reason and is reported |
| Cash skimming | Blind count at shift close; over/short posted and reported per cashier |
| Stock theft hidden as damage | Damage and loss need a note and photo, approval above threshold, and their own report |
| Transfer shortages | Receiving outlet scans every item; variances alert the owner |
| Price manipulation | Prices change only at HQ, with price history and audit |
| Back-dated entries | Only accountant and owner can choose a past date; locked periods reject postings |

## 7.10 Backup security and ransomware

- **3-2-1-1:** three copies (live, local backup disk, peer outlet), on two kinds of
  media, one offsite (the other outlet), one offline (a USB drive rotated weekly and
  stored away from the shop).
- **Pull, not push:** each node pulls the other's backups through a read-only account.
  Ransomware on Outlet A cannot delete Outlet A's backups stored at Outlet B.
- **Immutable copies:** pulled files are made immutable (`chattr +i`) on the
  receiving server, and only a dedicated retention job can remove them.
- **Tested:** a weekly automatic restore into a scratch database checks that backups
  actually work (balanced journals, row counts, audit chain).

## 7.11 Host, network and application hardening

| Area | Measures |
|---|---|
| Server | Minimal Ubuntu install; automatic security updates when online; `ufw` allowing only 443 from the LAN and the tunnel, and SSH with keys from the admin laptop only; PostgreSQL listening only on the local Docker network; NUT for clean shutdown on UPS battery |
| Internet exposure | No port forwarding except WireGuard's UDP port at the HQ outlet. The ERP is never reachable from the internet. |
| Wi-Fi | Separate SSID and VLAN for POS devices (WPA2-AES or WPA3, long passphrase), guest Wi-Fi isolated from both, WPS and UPnP off, router admin password changed |
| Windows terminals | Standard (non-admin) user, Chrome in kiosk mode, Microsoft Defender on, automatic updates, BitLocker where available |
| Android tablets | Dedicated to the POS (screen pinning or a kiosk/MDM app), screen lock, encryption on (default on modern Android), no personal apps |
| Application | `APP_ENV=production`, `APP_DEBUG=false`; CSRF (already on); security headers (CSP, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`); validated input; Eloquent's parameterised queries; uploads limited by type and size and stored outside the web root; rate limiting; `composer audit` and `npm audit` in CI |

## 7.12 Privacy

Nepal's Individual Privacy Act, 2075 applies to customer data. The system collects
only what selling needs (name, phone, optional PAN, address and birthday), records
marketing consent separately, and lets a customer be anonymised on request once
they owe nothing. Issued invoices keep the buyer name printed on them, because tax
records must be retained.

## 7.13 Incident runbooks

| Incident | Steps |
|---|---|
| Tablet lost or stolen | Revoke the terminal in Settings. Its tokens stop working. Check the invoice gap report for bills it had not synced. Pair a replacement, which inherits the series position. |
| Staff member leaves | Disable the user (this revokes sessions, tokens and PIN); review their last 30 days in the control reports |
| Suspected fraud | Export the audit log and control reports for the period; verify the hash chain; compare with the Z report printouts |
| Server stolen | The disk is encrypted. Restore the latest backup to a spare PC, rotate `APP_KEY`-dependent secrets, WireGuard keys and node tokens, and re-pair terminals. |
| Ransomware on a PC | Disconnect it; the servers are separate machines. If a server is hit, rebuild it and restore from the peer copy or the offline drive. |
| Hash chain broken | Freeze the node (maintenance mode), compare with the peer's copy, restore from the last good backup if needed, report to the owner |

## 7.14 Security tests before go-live

- Every route returns 403 for every role that lacks its permission (extend the
  existing `RoleAccessTest`).
- Database refuses: updating or deleting an issued invoice, an unbalanced journal, a
  posting into a locked period, updating the audit log.
- Concurrent invoice issue from 10 parallel requests yields 10 consecutive numbers
  and no duplicates.
- Revoked device token is rejected; an expired user token is rejected.
- Restore drill completed from the offline drive with only the printed `age` key.
- TLS checked on every device; no plain HTTP served.
- `composer audit` and `npm audit` clean.
