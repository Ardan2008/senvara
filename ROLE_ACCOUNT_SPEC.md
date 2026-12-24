# SENVARA Role and Account Specification

**Status:** Functional specification for the planned multi-role account foundation. The role and account-status columns and model constants are implemented by the Phase 1A additive migration. Role-aware authentication, authorization, platform account operations, and registered platform routes are not implemented.

## 1. Purpose

SENVARA has three platform-level account roles. A role determines which workspace an account may use and which platform or business capabilities are available. Backend authorization is authoritative. Hiding a page or navigation item in the frontend does not grant or deny permission by itself.

## 2. Roles and responsibilities

### Platform Owner (`platform_owner`)

- Long-term responsibility: manages Platform Admin accounts, including their creation and account lifecycle. Full Platform Admin management is deferred from the competition MVP unless essential to the demonstration.
- Is responsible for deactivating and reactivating Business Owner accounts.
- Can view aggregate platform statistics and limited Business Owner account metadata.
- Platform-wide activity and audit review are planned capabilities and are deferred from the competition MVP because no platform-wide event source exists.
- Has no automatic access to private business transaction details, product details, AI conversations, or business approval actions.
- Is provisioned through a controlled internal process. Public registration cannot create this role.

### Platform Admin (`platform_admin`)

- Views aggregate platform statistics.
- Views limited business account metadata: the MVP business display name from `users.name`, registration date, and Active/Inactive status.
- Can search Business Owner accounts by name and filter the list by status in the proposed MVP.
- Cannot create, update, activate, or deactivate Platform Owner or Platform Admin accounts.
- Cannot deactivate or reactivate Business Owner accounts.
- Cannot access private business transactions, product details, AI conversations, or business approval actions.
- Is provisioned internally. Public registration cannot create this role.

### Business Owner (`business_owner`)

- Uses SENVARA’s business workspace to manage their own business operations.
- Can access products, categories, sales, expenses, inventory, dashboard, AI Assistant, recommendations, and business approval workflows within their authorized business scope.
- Cannot access another Business Owner’s records or platform administration functions.
- Is the only role available through public registration.

## 3. Account status and lifecycle

Accounts have one of two statuses:

| Status | Intended behavior |
|---|---|
| **Active** | The account may authenticate and use the workspace and capabilities allowed by its role. |
| **Inactive** | The account cannot authenticate or continue using protected capabilities. Existing sessions must also be rejected after deactivation. |

Platform Owner manages Platform Admin accounts and is responsible for Business Owner deactivation/reactivation. Platform Admin cannot deactivate or reactivate any account.

Deactivation must take effect for existing sessions. Reactivating an account must not make tokens issued before deactivation valid again. The implementation phase must choose and test the server-side session invalidation mechanism.

Deactivation does not delete business records. Reactivation preserves the account's existing business data.

No physical deletion or archival behavior is defined here. Account retention, reactivation policy, and any future archival state remain product decisions.

## 4. Login, registration, and workspace mapping

| Entry point | Intended role | Successful workspace |
|---|---|---|
| `/owner` | Platform Owner only | `/platform/dashboard` |
| `/admin` | Platform Admin only | `/platform/dashboard` |
| `/login` | Business Owner only | `/app/dashboard` |
| `/register` | Creates a Business Owner only | Sign in through `/login`; then `/app/dashboard` |

Each login entry point must reject an account whose role does not match that entry point. A rejected role mismatch must not issue an access token. Authenticated users requesting a workspace outside their role must be denied and directed to their permitted workspace.

There is no public Platform Owner or Platform Admin registration. Platform accounts are provisioned internally. The initial Platform Owner is also provisioned internally.

Role-mismatch responses must be generic and consistent. They must not disclose whether an account exists or which role it has.

## 5. Existing accounts and business data

- Every existing business account remains a Business Owner (`business_owner`).
- Existing user IDs and business records must be preserved. Role introduction must not recreate accounts, transfer ownership, or alter business records.
- Phase 1A added role and status columns with `business_owner` and `active` defaults so existing accounts retain their intended classification and current access. Verify production data and the rollout plan before applying the migration outside testing.
- Public registration must assign Business Owner on the server. A submitted role value must never grant Platform Owner or Platform Admin access.
- Platform accounts must not be treated as Business Owners merely because they share the user account infrastructure.

## 6. Platform data boundaries

Platform monitoring should return only data needed for the stated platform functions:

- Aggregate platform statistics for Platform Owner and Platform Admin.
- Limited business account metadata for Platform Owner and Platform Admin: the MVP business display name from `users.name`, registration date, and Active/Inactive status.
- Platform audit records for Platform Owner (deferred from the competition MVP; no platform-wide event source exists).
- Platform Admin account management for Platform Owner (full management deferred from the competition MVP unless essential to the demonstration).

Platform monitoring does not include business-level transaction rows, product details, AI conversation content, recommendation contents, or business approval actions. Platform Owner status does not bypass this boundary.

## 7. Finalized product decisions

- **Business display name for the MVP:** The account name remains stored in `users.name` and is used as the temporary business display name. Business ownership continues to use existing `user_id` relationships. No separate businesses table or business profile model is introduced for the MVP; dedicated business profile settings are deferred. The display name does not grant access to private business operational records.
- **Business Owner deactivation:** Platform Owner is responsible for deactivating and reactivating Business Owner accounts. Platform Admin cannot change Business Owner status. Deactivation does not delete business records, and reactivation preserves existing business data.
- **Initial Platform Owner and registration:** The initial Platform Owner is provisioned internally. Public registration is exclusively for Business Owners. Platform Owner and Platform Admin accounts have no public registration flow.
- **Platform monitoring MVP:** Platform Owner and Platform Admin use the three aggregate Business Owner account counts and a read-only Business Accounts list containing account name (`users.name`), registration date (`users.created_at`), and status (`users.status`). The list supports simple name search and status filtering. It excludes email and operational records.
- **Platform Admin MVP:** Platform Admin has read-only access to the aggregate dashboard and limited Business Accounts list; lifecycle actions are excluded.
- **Platform Owner MVP:** Business Owner lifecycle management remains a separately reviewed dependency and is excluded from the proposed MVP API contract until reviewed. Full Platform Admin management is deferred unless essential to the competition demonstration.
- **MVP analytics boundary:** The three account counts are the only MVP statistics; total equals active plus inactive. No advanced analytics, financial aggregates, or fabricated live statistics are included.
- **Platform activity and audit:** The activity feed and audit history are deferred from the competition MVP because no platform-wide event source exists. If a source is introduced, retain its history during the MVP; formal retention policy remains deferred until production readiness.
- **Role-mismatch messaging:** Use generic, consistent messages that do not disclose account existence or account role.

## 8. Deferred product decisions

1. **Initial Platform Owner operations:** Choose authorized provisioning operators, recovery procedure, and whether the platform permits one or multiple Platform Owners.
2. **Platform Admin lifecycle details:** Full account creation, editing, credential setup, and lifecycle are deferred unless essential to the competition demonstration.
3. **Inactive account experience:** Decide exact user-facing copy and whether inactive users can contact support or request reactivation.
4. **Business Owner lifecycle dependency:** Review whether activate/deactivate actions are essential for the competition MVP, including required confirmation, reason, and user feedback. No proposed endpoint is defined until that review is complete.
5. **Audit details and retention:** Audit history/feed is deferred because no event source exists. Define event fields and formal retention policy during production readiness if the capability proceeds.
6. **Additional protections:** Decide whether platform accounts require MFA, stronger password policy, or shorter session lifetime.
7. **Registration verification:** Decide whether Business Owner registration requires email verification or additional abuse controls beyond current rate limiting.

## 9. Implementation boundary

This specification does not change authentication, authorization, database migrations, business features, frontend pages, or API behavior. Those changes require separate implementation phases and regression tests.
