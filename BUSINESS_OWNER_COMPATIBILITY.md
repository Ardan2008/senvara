# Business Owner Compatibility Requirements

**Purpose:** Document the data-preservation and functional compatibility requirements for introducing platform roles to existing SENVARA Business Owner accounts.

**Assessment boundary:** This assessment is based on the repository's current models, migrations, and role specification. It does not inspect or change any live database records. Role authentication and account-status behavior described below are future requirements, not current implementation behavior.

## 1. Existing business account structure

The current account table is `users`. Each account has an integer primary key, name, unique email, password hash, optional email verification timestamp, remember token, and timestamps. Phase 1A added `role` and `status` string columns through the additive migration `Backend/database/migrations/2026_12_24_000001_add_role_and_status_to_users_table.php`; their defaults are `business_owner` and `active`. `Backend/app/Models/User.php` defines constants for all three roles and both statuses. These fields are stored, but current authentication and authorization do not yet enforce them or return them in auth/profile responses.

SENVARA currently has no separate `businesses` table or business profile model. Business records use `users.id` as their owner/tenant key. For the MVP, the account name stored in `users.name` is also the business display name used in limited platform metadata. Dedicated business profile settings are deferred.

The Phase 1A migration is additive and does not change user IDs or business ownership columns. Its defaults are designed to keep existing accounts classified as active Business Owners when applied. This describes the migration definition; live production data and a production rollout have not been verified here.

## 2. Existing business data relationships

| Business data | Current ownership and relationship | Preservation detail |
|---|---|---|
| Categories | `categories.user_id` references `users.id`; `User::categories()` | Owner-scoped. Category deletion is separate from account lifecycle. |
| Products | `products.user_id` references `users.id`; `User::products()` | Holds current prices and inventory stock. SKU uniqueness is per user. |
| Sales | `sales.user_id` references `users.id`; `User::sales()` | Historical sales are separate records owned by the account. |
| Sale items | `sale_items.sale_id` references `sales.id`; each item may reference a product | Stores product name, SKU, price, quantity, and calculated financial snapshots. Deleting a product nulls `product_id`; it does not remove the sale item snapshot. |
| Expenses | `expenses.user_id` references `users.id`; `User::expenses()` | Owner-scoped historical expense records. |
| Inventory | Current stock and minimum stock are fields on `products`; there is no separate inventory table | Sales update product stock. Approved stock changes are recorded in `stock_adjustments`. |
| Stock adjustment history | `stock_adjustments.user_id` references `users.id`; optional product and approval-request links | Records prior and new stock, product-name snapshot, reason, and timestamps. Product/request links may be nulled without removing the history row. |
| AI conversations and messages | `ai_conversations.user_id` references `users.id`; messages belong to conversations | Conversation deletion cascades to its messages. Conversations are private owner data. |
| Business recommendations | `business_recommendations.user_id` references `users.id`; optional source conversation/message links | Recommendation status and supporting data are stored per owner. Deleting a source conversation/message nulls source links. |
| Approval requests | `approval_requests.user_id` references `users.id`; optional product, recommendation, conversation, and message links | Request values and reasons are snapshots. Product/source deletion can null links; request rows remain while the owning user remains. |
| Other business records | No other owner-level operational model/table was identified in the inspected model and migration set | Laravel sessions, cache, queue, and password-reset tables are infrastructure data, not business records. |

The relevant model relationships are defined in `Backend/app/Models/User.php`, `Sale.php`, `SaleItem.php`, `BusinessRecommendation.php`, `ApprovalRequest.php`, `AIConversation.php`, and `AIMessage.php`. Ownership foreign keys and delete behavior are defined in the corresponding files under `Backend/database/migrations/`.

## 3. Compatibility requirements

1. **Role continuity:** Every existing business account remains `business_owner` after role introduction. No existing account is implicitly promoted to a platform role.
2. **Account identity:** Existing `users.id` values remain unchanged. Existing user rows are updated in place; they are not recreated to add roles.
3. **Ownership continuity:** Existing `user_id` values and ownership relationships remain unchanged. No business records are reparented to a new platform or business account.
4. **Initial status:** Existing Business Owner accounts are assigned Active status during migration so current access continues, subject to verifying the production account data and migration plan before rollout.
5. **Record preservation:** Categories, products, sales, sale items, expenses, product stock, stock adjustment history, AI conversations/messages, recommendations, and approval requests remain associated with their current Business Owner.
6. **Historical transaction preservation:** Sales and sale-item snapshots remain available after role migration. Product links may already be nullable; compatibility work must not delete sale or item snapshots or recalculate historical values.
7. **Feature continuity:** Active Business Owners retain their existing business functionality, including products, categories, sales, expenses, inventory, dashboard, AI Assistant, recommendations, approval decisions, history, and exports.
8. **Deactivation is not deletion:** Deactivation changes account status and invalidates access; it must not delete the user or business records. Reactivation restores access to the same account and retained business data.
9. **Authorization continuity:** Platform Owner and Platform Admin accounts must not become Business Owners by default and must not access Business Owner operations or private records. Public registration continues creating Business Owners only.
10. **No ownership-changing side effects:** Role/status migrations and platform account-management operations must not alter product stock, historical sale totals, recommendation state, approval state, or AI history.

## 4. Compatibility risks and unresolved requirements

### Confirmed structural risks

- **Physical user deletion cascades to business data.** Multiple owner foreign keys use `cascadeOnDelete`, including categories, products, sales, expenses, AI conversations, recommendations, approvals, and stock adjustment history. A deactivation path must update status and must not call physical user deletion. This is the primary data-loss risk.
- **No distinct business-name field exists in the inspected schema.** For the MVP, the account display name stored in `users.name` is the business display name. Dedicated business profile settings are deferred.
- **Historical records contain mixed foreign-key and snapshot behavior.** Sale items preserve values even if a product link is cleared; approval and stock-adjustment history preserve snapshot fields. Compatibility changes must not mistake nullable links for disposable history.
- **Stored roles and statuses are not enforced by authentication yet.** The Phase 1A migration defaults existing rows to active Business Owners, but production rollout and role-aware access enforcement remain outstanding.

### Decisions or implementation details still to resolve

- Define any future dedicated business profile fields and onboarding experience. No separate profile structure is required for the MVP, and no businesses table is introduced.
- Define the exact inactive-account experience and support/reactivation process. The role specification establishes that inactive accounts cannot use protected capabilities, while their data remains retained.
- Define handling of in-flight requests when a Platform Owner deactivates an account. Every new protected request must enforce active status; implementation should also consider operations already in progress at the time of deactivation.
- Define migration rollout and rollback for production-scale user data. Confirm row counts, database engine/version, backup, and schema deployment approach before applying a migration.
- Ensure token invalidation is durable across deactivation and reactivation. Old tokens must not regain access when an account is reactivated.

## 5. Functional acceptance criteria

Future compatibility implementation is acceptable only when all of the following are demonstrated:

### Migration and identity

- Existing user IDs before and after migration are identical.
- Every pre-existing business account has role `business_owner` and status Active after migration.
- Counts of categories, products, sales, sale items, expenses, stock adjustment rows, AI conversations, AI messages, recommendations, and approval requests are unchanged by the role migration.
- Sampled and automated relationship checks confirm that each record retains the same owner ID and parent links.
- The migration does not rewrite historical sale/item values, stock values, recommendation statuses, or approval decisions.

### Business functionality

- An active existing Business Owner can still sign in and use each existing business module.
- Business Owner access remains restricted to the same owner-scoped records as before the role change.
- Historical sales and sale-item snapshots remain readable after role migration, including records whose product relationship is null.
- Existing AI conversation history, recommendations, approval requests, stock adjustment history, and supported exports remain available to their owning Business Owner.
- Existing business tests pass without weakening ownership or approval assertions.

### Deactivation and reactivation

- Platform Owner deactivation changes the Business Owner status to Inactive without deleting or reparenting any related business data.
- Platform Admin cannot deactivate or reactivate Business Owner accounts.
- Inactive account login and protected requests are rejected, including requests using tokens issued before deactivation.
- Reactivation restores access to the same user ID and existing business data.
- Tokens issued before deactivation remain rejected after reactivation.
- A data comparison before deactivation, while inactive, and after reactivation confirms business record counts, IDs, owners, history snapshots, and approval states are preserved.

### Registration and role separation

- Public registration creates only an active Business Owner even if a request includes a platform role value.
- Existing Business Owner login entry points and workspace behavior remain compatible.
- Platform accounts cannot access business APIs, AI history, business approvals, or exports unless a future product decision explicitly changes the role boundary.

## 6. Implementation boundary

This document is a compatibility assessment and functional requirement only. It does not change application code, migrations, records, APIs, frontend pages, or business behavior.
