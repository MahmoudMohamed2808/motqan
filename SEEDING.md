# Arvil Seeding System

Production-grade, large-scale Egyptian Arabic seed data for every Eloquent model.

## Commands

```powershell
# Full reset + seed (uses SEED_SCALE from .env, default: large)
php artisan migrate:fresh --seed

# Small scale smoke test (~2 min)
$env:SEED_SCALE='small'; php artisan migrate:fresh --seed; Remove-Item Env:\SEED_SCALE

# Verify integrity (counts, orphans, duplicates, phones, journals, money)
php artisan arvil:verify-seed
```

> `SEED_SCALE` as a real environment variable overrides `.env` for that process only.

## Scale options (`SEED_SCALE`)

| scale  | teams | users | products | customers | sales   | journals* | time (approx) |
|--------|-------|-------|----------|-----------|---------|-----------|---------------|
| small  | 2     | 300   | 120      | 300       | ~1.6k   | ~4k       | ~2 min        |
| medium | 3     | 1,500 | 450      | 2,400     | ~15k    | ~38k      | ~8 min        |
| large  | 4     | 5,200 | 880      | 6,400     | ~48k    | ~120k     | ~25 min       |

`journal*` = entries (lines ≈ 2×). Also configure: `SEED_FAKE_SEED` (determinism,
default `12345` — same seed ⇒ same dataset), `SEED_CHUNK` (bulk batch size,
default `800`), `SEED_TRADE_DAYS` (trade window, default `900`),
`SEED_PASSWORD` (password for all seeded users, default `password`).

## Test credentials (password: `password` or `$SEED_PASSWORD`)

| email                  | role     | purpose                              |
|------------------------|----------|--------------------------------------|
| admin@arvil.test       | admin    | system administration                |
| merchant@arvil.test    | merchant | flagship team owner (arvil-cairo)    |
| accountant@arvil.test  | user     | team admin (accounting)              |
| cashier@arvil.test     | user     | team member (POS seller)             |
| user@arvil.test        | user     | customer portal (linked debtor)      |
| owner.alex1@arvil.test | merchant | regional branch owner, etc.          |

Plus thousands of generated Egyptian users (`firstname-N@…`, 010/011/012/015 phones).

## Seeding order (parents → children)

1. `ArvilUsersSeeder` – fixed accounts, teams, bulk users, `team_user` pivots
2. `ArvilChartSeeder` – base chart of accounts per team (via app service)
3. `ArvilMasterSeeder` – payment accounts, suppliers, distributors, products,
   sub-ledger leaves (nested-set math), opening journals + movements
4. `ArvilCustomerSeeder` – customers, `1241xxxx` leaves, portal-user links
5. `ArvilTradeSeeder` – purchases, sales, customer payments, returns/exchanges
   with balanced journals + running stock/balance ledgers
6. `ArvilInventorySeeder` – counts (incl. approved w/ gain-loss journals),
   draft fiscal closings computed from posted journals
7. `ArvilBudgetSeeder` – budget/category shells with base spending
8. `ArvilLegacySeeder` – user-merchant chain (orders move balances)
9. `ArvilEngagementSeeder` – statement shares, transfers (+linked payments),
   feedback, notifications
10. `ArvilFinalizeSeeder` – budget spent/remaining + alerts from order sums

## Data pools (`database/seeders/data/`)

- `EgyptianNames.php` – male/female (Muslim + Coptic) first/father/family names
  + Latin transliteration map for unique English emails
- `EgyptianPlaces.php` – governorates → cities → districts → streets
- `ArabicTexts.php` – sale/payment/return notes, feedback, notifications, …
- `EgyptianCatalog.php` – 12 suppliers, 10 distributor notes, 6 payment
  accounts, ~200 products with EGP prices/costs/units, budget categories

## Factories (`database/factories/`, 35)

One factory per model with Egyptian defaults and status states
(`active/inactive`, `posted/draft/void`, `completed/pending/cancelled`, …).
Factories are for tests and ad-hoc use; the Arvil seeders use the faster
bulk path (chunked `insert()`, no per-row events) with the same pools.

## Design decisions & assumptions

- **All money math is enforced in PHP ledgers**: sale total = Σ items;
  payment = applied + surplus; every journal debits = credits; stock never
  negative; customer/supplier/merchant balances never negative.
- **Chronology**: entry/sale/return numbers are assigned in date order;
  `created_at == updated_at` on generated rows; Africa/Cairo timezone.
- **No soft deletes** exist in the schema — ~5% of masters are `is_active=false`
  instead; voided/cancelled/failed docs cover the cancelled share.
- **Voided returns** are document-only (no stock/financial effect), matching
  the app's "only completed counts" logic.
- **Completed counts** carry no journal until approval (real workflow);
  **approved counts** post gain/loss journals + movements.
- **Fiscal closings are drafts** with real computed revenue/expense.
- **No FK checks are disabled** — ordering alone guarantees integrity.
- **Idempotency**: fixed accounts/teams use `updateOrCreate`; bulk data
  requires a fresh database (`migrate:fresh --seed` is the truncate path).
- Superseded legacy seeders (`MerchantSystemSeeder`, `EgyptianBusinessSeeder`,
  `MerchantDataSeeder`) are retained but **not** called by `DatabaseSeeder`.
