# Backend gap closure status

Assessment date: 2026-12-22. This report covers the working tree after the already-present backend changes and the Pint formatting pass. No frontend, commit, push, migration, or MySQL operation was performed.

## A. Executive summary

**Recommendation: BLOCKED for Final Backend Acceptance Audit.** SQLite feature coverage passes, but Owner integrity constraints and real MySQL migration/concurrency behavior remain unverified. Static analysis has not run because PHPStan/Larastan is not installed. The API contract inventory is documented in [API_CONTRACT.md](API_CONTRACT.md).

Current evidence after the Safe Mode review: 164 tests passed with 1,913 assertions; Laravel Pint `--test` passed; PHP syntax lint passed for 75 files; route list shows 28 API routes and `git diff --check` completed successfully. PDO drivers `mysql` and `sqlite` are present. A PDO driver does not prove a safe, disposable MySQL database exists.

## B. Module completion matrix

| Module | Status | Evidence / remaining gap |
|---|---|---|
| Authentication/JWT | PASS (SQLite) | Registration/login/profile/logout, invalid/expired/signature-invalid and blacklisted tokens, throttling, and Owner token isolation are covered. |
| Category | PARTIAL | CRUD and Owner isolation/backfill tests exist. Cross-Owner integrity is not enforced by database composite FK. |
| Product | PARTIAL | CRUD, validation, category ownership/active behavior, and isolation covered. Composite FK and some explicit delete/search contract cases remain acceptance gaps. |
| Sales/items | PARTIAL | Validation, integer-cent discount allocation, snapshots, rollback cases, ownership, and stock update are covered. Real row locks/concurrent behavior and cross-Owner DB constraint remain unverified. |
| Expense | PARTIAL | CRUD-related create/update validation, dates, limits, and ownership covered. Delete/show/pagination/filter edge coverage is not complete. |
| Inventory | PASS (SQLite) | Index, summary, low/out-of-stock, filters, ownership and consistency checks covered. |
| Dashboard | PASS (SQLite) | Period boundaries, timezone, empty/owner isolation and financial consistency covered. |
| AI chat/tools | PARTIAL | Allowlist, validation, read-only tool behavior, injection handling, limits, provider failures, malformed output and isolation covered. Broader provider timeout/response variants are not fully evidenced. |
| API contract | PASS (documentation) | All 28 SENVARA API routes and shared status/error/pagination behavior are listed in API_CONTRACT.md. |
| MySQL integrity and concurrency | BLOCKED | No verified isolated disposable schema. Existing MySQL PoC is manual only. |

## C. Security audit

JWT blacklist and TTL configuration, invalid token handling, auth throttles, business throttles, and identity switching between Owners have SQLite tests. Business controllers scope reads and mutations through the authenticated Owner. Validation uses explicit validated fields, limiting mass assignment. AI tools are allowlisted, read-only, constrained by arguments/period, and provider details are not returned in errors. Application checks prevent cross-Owner category/product use, but those checks do not replace database enforcement under races or non-HTTP writes.

## D. Database audit

Category and discount backfills have SQLite tests. The product category migration aborts on conflicts and does not silently invent legacy labels; rollback recreates names from currently attached categories and cannot recover category names already removed. Sale item product links are nullable to preserve snapshots after product deletion. Schema currently lacks composite Owner-scoped FKs, so AUD-02 remains open.

`tests/mysql/owner_integrity_poc.sql` specifies a manual composite-FK PoC for owner scoped category, sale, and product references, nullable product snapshots, restrict/detach and cascade behavior. It is not migration verification. MySQL up/down, collation, cascade, and recovery are untested.

## E. Business logic audit

Sale store locks selected products with `lockForUpdate`, validates stock within a DB transaction, and stores snapshot prices/costs, item discount allocations and profit in integer cents. Tests cover snapshot retention, rollback, discount rounding and dashboard/AI agreement. Expense, dashboard, inventory and AI summary use Owner scoped data. SQLite cannot prove MySQL lock behavior.

## F. Concurrency audit

Application structure has row locking inside the sale transaction and the SQLite suite passes. There is no MySQL concurrency evidence or executed concurrency integration test. AUD-04 remains open until a dedicated disposable MySQL instance can run concurrent transactions and assert no oversell/partial sale.

## G. Code quality

Pint initially reported exactly 35 files. `vendor/bin/pint` formatted those 35 files. The edits are Pint rule changes (spacing, imports, braces and line endings); no intentional business logic change was made. Full suite, Pint `--test`, and PHP syntax lint all passed after formatting.

Static analysis is NOT TESTED: no PHPStan/Larastan binary or dependency is present. Installing a dependency was not attempted because it changes Composer manifests/lockfile and dependency access is unavailable in the current sandbox. Add a Laravel/PHP-compatible Larastan version in a controlled dependency-enabled environment, then run it and resolve findings without blanket baseline suppression.

## H. API contract

See [API_CONTRACT.md](API_CONTRACT.md). Route inventory confirms 28 business API routes. No refresh-token route exists. Pagination, auth, response shapes, validation fields, status codes and documented database effects are captured from current controllers/routes.

## I. Residual risks and prerequisites

1. AUD-02: design and validate composite FK migrations on MySQL, including preflight invalid-row checks, index ordering, nullable product link semantics, delete restrictions/detach, and rollback. Do not claim closure based on SQLite or the SQL PoC.
2. AUD-03: operator must provide a dedicated disposable MySQL schema with an approved name/purpose, separate from `senvara_db` and production. No database was created or modified by this work.
3. AUD-04: run a concurrency test against that approved MySQL schema using separate connections/processes and verify stock never goes negative and failed sales leave no rows.
4. Run a compatible Larastan/PHPStan setup in dependency-enabled environment.
5. Add remaining resource-level edge coverage for category/product/sales/expense delete/show/filter behavior and MySQL migration recovery.

## J. Final recommendation

Do not mark the backend ready for Final Backend Acceptance Audit yet. SQLite business/security evidence is healthy and code formatting is addressed, but database-level Owner integrity, MySQL migration compatibility, MySQL concurrency, and static analysis remain material open items. Reopen acceptance only after the listed environment prerequisites are met and evidence is recorded.

## K. Static code review follow-up (2026-12-22)

The safe-mode review found and corrected one input precision issue: product price and expense amount validators now reject large JSON floating-point values at the shared `Money::MAX_SAFE_FLOAT` boundary, matching the sale discount safeguard. Large precise values remain accepted as decimal strings. Focused SQLite feature tests were added for create and update. API contract entries were corrected for registration/login/profile envelopes, duplicate registration status, inventory filters and summary fields, and AI response/error fields.

The AI promotion context precision issue was fixed in the final acceptance review: `generatePromotionIdea()` now serializes DECIMAL price casts as strings. This preserves field names and object shape and does not change promotion rules. The focused SQLite test uses values SQLite can preserve; SQLite numeric affinity cannot reliably retain cents at the top of DECIMAL(15,2), so this test does not claim MySQL precision verification. No database constraints were changed; composite Owner foreign keys and MySQL/concurrency proof remain outstanding.

### Review findings

| ID | Severity | Finding and evidence | Resolution |
|---|---|---|---|
| REV-01 | Medium | Product price and expense amount accepted large JSON floats despite a monetary precision guard in `SaleController`; conversion can discard cents before persistence. | Fixed with request validation using `Money::MAX_SAFE_FLOAT`; create/update feature tests now assert 422 for large JSON numbers. Decimal strings remain the lossless input. |
| REV-02 | Low | AI promotion context previously cast DECIMAL prices to float in `BusinessToolsService::generatePromotionIdea()`, which could misrepresent large values in AI tool output/prompt. | Fixed by preserving decimal strings under the same `cost_price` and `selling_price` fields; a focused SQLite test checks type and cents at values SQLite can store reliably. MySQL precision remains unverified. |
| REV-03 | High (database integrity) | Schema has no composite Owner-scoped foreign keys for product/category and sale item/product relations. Application queries validate ownership, but direct writes and race conditions are not structurally prevented. | Not changed per Safe Mode; requires reviewed MySQL migration and isolated MySQL verification. |
| REV-04 | Medium (verification) | MySQL migration behavior and concurrent stock locking cannot be proved by static review or SQLite tests. | Not tested; requires an explicitly disposable isolated MySQL environment. |

The API contract was corrected to match actual registration/login/profile shapes, duplicate-registration response, inventory filters/summary, and AI `answer` field/error status. Product/expense float guards and exact AI price serialization are covered by focused tests. The previous full safe suite result was 164 tests/1,913 assertions on SQLite in-memory. For the final AI change, the targeted test passed (1 test, 2 assertions), Pint `--test` passed for the two changed PHP files, PHP syntax lint passed for both, and `git diff --check` passed. The full suite was not repeated after this isolated AI serialization change. No migration or real database connection was run.

Files changed during the Safe Mode review: `app/Http/Controllers/Api/ProductController.php`, `app/Http/Controllers/Api/ExpenseController.php`, `tests/Feature/ProductControllerTest.php`, `tests/Feature/ExpenseControllerTest.php`, `API_CONTRACT.md`, and this report. The final acceptance review additionally changed `app/Services/AI/BusinessToolsService.php` and `tests/Feature/BusinessToolsServiceTest.php`. All other modified/untracked backend files listed by `git status` were already present before these reviews and were retained.

### Frontend readiness

The application-level request/response and business flows are stable enough for frontend work to proceed against `API_CONTRACT.md`, provided REV-03 and REV-04 remain visible as backend acceptance blockers. This is not a claim of database-integrity or concurrency acceptance, nor production readiness.
