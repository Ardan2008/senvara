# Platform Owner and Platform Admin MVP Specification

**Status:** Product decisions and proposed API contracts. All API paths and payloads in this document are proposed and are not implemented. This document does not define authentication, authorization, token handling, session invalidation, or access-control implementation.

## 1. Purpose and scope

This specification narrows the Platform Owner and Platform Admin product scope for the January 6, 2027 competition deadline. It preserves existing Business Owner accounts and records, uses the current `users` table, and does not introduce a `businesses` table.

The platform UI and monitoring service currently provide presentation and aggregate data foundations only. `PlatformBusinessAccountsPage.vue` exists as a prepared presentation component, but it is not registered in the router; the sidebar Business Accounts item remains disabled, and its proposed API endpoint is unavailable. The router has no platform routes, and the backend has no platform APIs. The platform workspace is not operational. Do not present proposed endpoints or preview values as live functionality.

## 2. Decided MVP behavior

### Platform Owner

- View the platform dashboard with aggregate Business Owner account statistics.
- View a Business Accounts list with account name, registration date, and Active/Inactive status.
- Search the list by account name and filter it by status.
- View only the listed account metadata; business operational records are outside this view.
- Business Owner lifecycle management remains a separately reviewed dependency and is excluded from this MVP API contract until that review is complete.
- Full Platform Admin management is deferred unless it is essential to the competition demonstration.

### Platform Admin

- View the same aggregate platform dashboard statistics.
- View and search/filter the same limited Business Accounts list.
- Has no account lifecycle actions in this MVP.
- Has no access through these platform views to detailed business operational records.

### Shared dashboard statistics

The only MVP dashboard metrics are integer counts:

- `total_business_accounts`
- `active_business_accounts`
- `inactive_business_accounts`

Counts include Business Owner accounts only. Platform Owner and Platform Admin accounts are excluded. The total equals active plus inactive. No hardcoded or fabricated live statistics are allowed.

### Account metadata and compatibility

- `users.name` remains the account name and temporary business display name.
- `users.created_at` supplies the registration date.
- `users.status` supplies the Active/Inactive status.
- Existing account IDs and business ownership through existing `user_id` relationships remain unchanged.
- No business profile model or separate businesses table is introduced.

## 3. Deferred capabilities

- Platform audit history UI and platform activity feed. There is no platform-wide event source yet.
- Full Platform Admin management, including creation, editing, credentials, and lifecycle.
- Business Owner activate/deactivate actions, pending the separately reviewed lifecycle dependency.
- Advanced analytics, financial aggregates, trends, and custom reporting windows.
- Platform-role inspection of business transactions, products, sales, expenses, inventory, AI conversations, recommendations, or approval details.

## 4. Proposed API conventions

Every endpoint below is **proposed, not implemented**. These examples describe response shapes only and intentionally do not specify authentication, authorization, tokens, sessions, or access-control mechanisms.

Successful responses use the project's common envelope:

```json
{
  "status": "success",
  "message": "...",
  "data": {}
}
```

Error responses use the existing API error envelope where applicable. These examples are proposed contract behavior, not current platform endpoint behavior.

## 5. Proposed aggregate statistics contract

### Request

```http
GET /api/platform/monitoring/statistics
```

No query parameters are proposed.

### Ready response

The non-zero values below are illustrative contract examples only; they are not seeded or live platform data.

```json
{
  "status": "success",
  "message": "Platform statistics retrieved successfully.",
  "data": {
    "total_business_accounts": 12,
    "active_business_accounts": 10,
    "inactive_business_accounts": 2
  }
}
```

Allowed fields in `data` are exactly the three named integer metrics. No account rows, names, emails, or business operational data are returned.

### Empty platform data

An empty dataset is a successful zero-count response, not an unavailable or fabricated state:

```json
{
  "status": "success",
  "message": "Platform statistics retrieved successfully.",
  "data": {
    "total_business_accounts": 0,
    "active_business_accounts": 0,
    "inactive_business_accounts": 0
  }
}
```

### Error response

```json
{
  "status": "error",
  "message": "Platform statistics are temporarily unavailable."
}
```

The proposed error status is `503 Service Unavailable`. Internal exception details are not part of the response.

## 6. Proposed paginated Business Accounts contract

### Request

```http
GET /api/platform/business-accounts?search=coffee&status=active&page=1&per_page=15
```

Proposed query parameters:

| Parameter | Type and behavior |
|---|---|
| `search` | Optional string; case-insensitive partial match against `users.name`. Proposed maximum length: 100 characters. |
| `status` | Optional enum: `active` or `inactive`. Omit for all statuses. |
| `page` | Optional positive integer; defaults to `1`. |
| `per_page` | Optional integer from `1` to `100`; defaults to `15`. |

Only Business Owner accounts are included. Sorting is by `created_at` descending, then `id` descending for stable ordering. The list does not include operational records or email addresses.

### Populated response

```json
{
  "status": "success",
  "message": "Business accounts retrieved successfully.",
  "data": {
    "items": [
      {
        "id": 42,
        "display_name": "Coffee Corner",
        "registered_at": "2026-12-20T08:15:00+07:00",
        "status": "active"
      }
    ],
    "pagination": {
      "current_page": 1,
      "per_page": 15,
      "last_page": 1,
      "total": 1
    }
  }
}
```

Allowed item fields are exactly `id`, `display_name`, `registered_at`, and `status`. `id` is included as the stable account identifier for list rows; it does not grant access to other account data. `display_name` maps to `users.name`; `registered_at` maps to `users.created_at` and is serialized as an ISO 8601 timestamp with offset; status is `active` or `inactive`.

### Empty filtered result

```json
{
  "status": "success",
  "message": "Business accounts retrieved successfully.",
  "data": {
    "items": [],
    "pagination": {
      "current_page": 1,
      "per_page": 15,
      "last_page": 1,
      "total": 0
    }
  }
}
```

### Validation error

```json
{
  "status": "error",
  "message": "Validation failed.",
  "errors": {
    "status": ["The selected status is invalid."]
  }
}
```

The proposed status is `422 Unprocessable Content`. Invalid search length, page, or `per_page` values also return field-level validation errors.

## 7. Proposed account metadata representation

The account metadata representation is the item shape used by the paginated list; it is not a separate detail endpoint.

```json
{
  "id": 42,
  "display_name": "Coffee Corner",
  "registered_at": "2026-12-20T08:15:00+07:00",
  "status": "active"
}
```

No email, credentials, transaction values, product details, inventory, AI content, recommendation details, or approval records are allowed in this representation.

If a future contract introduces a single-account metadata endpoint, a missing account should use a generic `404 Not Found` response without exposing private operational data:

```json
{
  "status": "error",
  "message": "Business account not found."
}
```

That endpoint is not part of the current proposal or implementation scope.

## 8. Relationship to existing specifications and API documentation

- `ROLE_ACCOUNT_SPEC.md` continues to define role responsibilities and account lifecycle requirements; this document narrows which platform functions are included in the MVP.
- `WORKSPACE_MAPPING_SPEC.md` records that platform pages are presentation-only until routes and data integration are implemented.
- `BUSINESS_OWNER_COMPATIBILITY.md` remains authoritative for preservation of user IDs and business ownership relationships.
- `PUBLIC_REGISTRATION_SPEC.md` remains authoritative for Business Owner-only public registration.
- `Backend/API_CONTRACT.md` documents implemented API behavior. The proposed platform endpoints above must not be added to its implemented endpoint list until they exist in source and are tested.
