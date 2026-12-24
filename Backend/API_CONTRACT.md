# SENVARA API contract (implemented behavior)

Base path: `/api`. Requests and JSON responses use `application/json` unless an endpoint returns a file. Protected endpoints require `Authorization: Bearer <JWT>`. Business records and AI conversations are scoped to the authenticated Owner. No token refresh endpoint is implemented.

## Shared behavior

- Most business responses have `{ "status": "success"|"error", "message": "...", "data": ... }`. Authentication responses use top-level `user`, `access_token`, `token_type`, and `expires_in`; profile returns top-level `user`.
- Validation failures normally return 422 with `{ "status": "error", "message": "Validation failed.", "errors": { "field": ["..."] } }`. Some endpoints return their own 404, 409, 422, or 503 messages as described below.
- Authentication failures return 401. Resource lookups are scoped to the Owner and return 404 when the record is not owned by that user.
- Paged list responses use Laravel pagination fields including `current_page`, `data`, `per_page`, `last_page`, and `total`.
- Routes marked “business throttle” use the configured `throttle:business` limiter. Authentication registration is limited to 3 requests/minute, login to 5/minute, and AI chat to 10/minute. The exact business-throttle rate is defined by application configuration and is not repeated here.
- Monetary fields are stored with two decimal places and returned in resource payloads as decimal values/strings according to their casts. Sale calculation uses integer cents internally. Large monetary JSON numbers at or above `100000000000` are rejected where the controller applies the precision guard; send precise large values as decimal strings.
- Business dates/periods use the application `Asia/Jakarta` timezone where the controller computes periods. Persisted dates are returned using the resource’s serialized date format.

## Authentication

| Method and URL | Auth / limit | Request | Result and effect |
|---|---|---|---|
| `POST /auth/register` | Guest; 3/min | `name` required string max 100; `email` required valid email max 255; `password` required string 8–128 and confirmed with `password_confirmation` | 201 with `status`, `message`, `user` (`id`, `name`, `email`), `access_token`, `token_type: "bearer"`, and `expires_in` seconds. Duplicate email returns generic 202 `{status,message}` without a token. Validation 422; other registration/token errors can return generic 500. |
| `POST /auth/login` | Guest; 5/min | `email` required valid email max 255; `password` required string max 128 | 200 with user and bearer token fields. Invalid credentials return 401; validation returns 422; token/auth failure returns generic 500. |
| `GET /auth/profile` | JWT | None | 200 `{status, user:{id,name,email}}`. |
| `POST /auth/logout` | JWT | None | 200 `{status,message}` and invalidates the presented JWT. A JWT invalidation failure returns generic 500. There is no refresh endpoint. |

Example authenticated header:

```http
Authorization: Bearer eyJ...
```

## Business resources

All endpoints below require JWT authentication and the business throttle. Resource creation, update, and delete operations persist business data.

| Method and URL | Request and validation | Result and effect |
|---|---|---|
| `GET /categories` | None | 200 `data` is an array of the Owner’s categories with `products_count`, ordered by name. |
| `POST /categories` | `name` required string max 100 and unique for Owner; optional nullable `description` string max 16000; optional boolean `is_active` | 201 created category in `data`. |
| `GET /categories/{id}` | Numeric ID | 200 category with product count; otherwise 404. |
| `PUT/PATCH /categories/{id}` | Optional `name` (when present, required string max 100 unique for Owner except itself), nullable `description` max 16000, boolean `is_active` | 200 updated category; otherwise 404/422. |
| `DELETE /categories/{id}` | Numeric ID | 200 `{status,message}`. Deletes the category; product category links are nullable and become null. |
| `GET /products` | Optional nullable `search` string max 150; nullable positive integer `category_id`; boolean `is_active`; `per_page` integer 1–100 (default 15) | 200 paginated Owner products with category relation. |
| `POST /products` | `name` required string max 150; `sku` required string max 100 unique for Owner; optional nullable active Owner `category_id`; nullable `description` max 16000; `cost_price` and `selling_price` required numeric, 0–9999999999999.99, 0–2 decimals; optional integer `stock`/`minimum_stock` 0–4294967295; optional `unit` string max 30; nullable `image` string max 255; optional boolean `is_active` | 201 created product with category relation. |
| `GET /products/{id}` | Numeric ID | 200 own product with category; otherwise 404. |
| `PUT/PATCH /products/{id}` | Optional product fields. Supplied `name` and `sku` are required strings when present; `sku` remains unique per Owner. A changed `category_id` must be an active category owned by the same user; the existing category may remain when inactive. Other field constraints match create. | 200 updated product; otherwise 404/422. |
| `DELETE /products/{id}` | Numeric ID | 200 `{status,message}`. Deletes own product; sale-item snapshots remain and nullable product references are cleared. |
| `GET /sales` | Optional nullable `search` string max 100; `per_page` integer 1–100 (default 15) | 200 paginated own sales with item counts. |
| `POST /sales` | `items` required array of 1–100; each item needs a positive integer `product_id` and integer `quantity` 1–10000; product IDs must be distinct and owned by caller. Optional `discount` 0–9999999999999.99 with at most 2 decimals; optional nullable `sold_at` date, `payment_method` string max 50, `notes` string max 1000. | 201 sale with item/product and financial snapshots. In one transaction, validates/locks products and deducts stock. Insufficient stock or invalid/foreign products return validation errors and do not partially record the sale. |
| `GET /sales/{id}` | Numeric ID | 200 own sale with items; otherwise 404. Sales have no update/delete routes. |
| `GET /expenses` | Optional nullable `search` and `category` strings max 100; optional nullable `start_date`, `end_date` dates with end not before start; `per_page` integer 1–100 (default 15) | 200 paginated own expenses. |
| `POST /expenses` | `name` required string max 150; `category` required string max 100; `amount` required positive numeric up to 9999999999999.99 with at most 2 decimals; `expense_date` required date; optional nullable `description` max 16000, `payment_method` max 50, `receipt_image` max 255 | 201 created expense. |
| `GET /expenses/{id}` | Numeric ID | 200 own expense; otherwise 404. |
| `PUT/PATCH /expenses/{id}` | Optional fields with create constraints; supplied name/category/amount/date are required and validated when present | 200 updated expense; otherwise 404/422. |
| `DELETE /expenses/{id}` | Numeric ID | 200 `{status,message}`; deletes own expense. |
| `GET /inventory` | Optional nullable `search` string max 150; nullable `status` in `in_stock`, `low_stock`, `out_of_stock`; nullable `per_page` integer 1–100 (default 15) | 200 paginated active own products with computed inventory status. `in_stock` means above minimum; `low_stock` means positive and at/below minimum; out of stock means zero. Read-only. |
| `GET /inventory/summary` | None | 200 summary counts for active own products, total units, in-stock, low-stock, and out-of-stock. Read-only. |
| `GET /inventory/low-stock` | Optional nullable `per_page` integer 1–100 (default 15) | 200 paginated active own products with positive stock at/below minimum. Read-only. |
| `GET /inventory/out-of-stock` | Optional nullable `per_page` integer 1–100 (default 15) | 200 paginated active own products with zero stock. Read-only. |
| `GET /dashboard` | Optional nullable `period` in `today`, `7days`, `30days` (default `7days`) | 200 owner-scoped sales, gross profit, expense, inventory, and product summary data. Invalid period returns 422. Read-only. |

## AI chat and conversation APIs

### Chat request lifecycle

`POST /ai/chat` requires JWT and is limited to 10 requests/minute. It accepts:

```json
{
  "message": "Summarize my sales for the last 7 days",
  "conversation_id": 12,
  "client_message_id": "5d501412-1789-46d2-adfe-a85069d850dc"
}
```

`message` is required, trimmed, and non-empty; the API does not impose a character-count maximum. `conversation_id` is optional nullable positive integer and must identify an Owner conversation. `client_message_id` is optional nullable UUID and supports idempotent replay; reusing it with different content produces 422. If omitted, the server generates an ID. Requests remain subject to server HTTP-body limits, the `ai_messages.content` database column capacity, and the Gemini request/context limits described below.

The request persists the Owner message and generated assistant response in the conversation. Gemini may answer directly or select one allowlisted business tool. Tool arguments are checked against per-tool allowlists and supported periods (`today`, `7days`, `30days`). Available analysis tools are `get_sales_summary`, `get_top_products`, `calculate_profit`, `generate_promotion_idea`, `get_low_stock_products`, `get_expense_summary`, and `render_business_chart`. Tool results use the authenticated Owner’s data. The implementation performs a bounded tool execution followed by a Gemini response; it is not an unrestricted multi-step planner.

After a completed assistant tool result, deterministic recommendations may also be captured and persisted from verified result data. These recommendation records are advisory and do not change business records.

For an explicit supported request to adjust a product’s selling price or stock, chat may create a **pending approval request** if the owner’s message provides the required product, exact proposed value, action, and reason. The proposal tool is not enabled for ordinary informational questions. This creates a database record, but does not change the product. The Owner must approve the request through the approval endpoint for the business change to execute. AI cannot approve or reject requests.

Successful chat response shape:

```json
{
  "status": "success",
  "message": "AI response generated successfully.",
  "data": {
    "answer": "Recorded sales total ...",
    "tool_used": "get_sales_summary",
    "tool_data": {},
    "approval_proposal": null,
    "charts": [],
    "conversation_id": 12,
    "client_message_id": "5d501412-1789-46d2-adfe-a85069d850dc",
    "user_message_id": 31,
    "assistant_message_id": 32
  }
}
```

The exact keys in `tool_data` depend on the selected tool. `approval_proposal` and `charts` may be absent/null or populated when applicable. A proposal response reports its request/status information; pending status means `requires_owner_approval` is true and `product_changed` is false. A replay with the same client message ID and content returns the existing result rather than creating another chat message.

Errors: 422 validation or oversized catalog prompt; 404 unknown/foreign conversation; 413 when the local prompt-size guard is exceeded or the provider rejects a prompt request it cannot process; 503 generic temporary AI failure. Error response data may contain `conversation_id`, `client_message_id`, and message IDs when available. Provider details are not returned. Submitted message content is not silently truncated.

### Conversation endpoints

All require JWT, are Owner-scoped, and use the business throttle.

| Method and URL | Request | Result and effect |
|---|---|---|
| `GET /ai/conversations` | Optional `per_page` integer 1–100 (default 30), `page` integer >=1 | 200 paginated own conversation records ordered by recent update. |
| `GET /ai/conversations/search` | Optional nullable `query` string max 150; optional `per_page` integer 1–50, `page` integer >=1 | 200 paginated matching own conversations. |
| `GET /ai/conversations/{conversation}` | Numeric ID | 200 conversation and its message data; otherwise 404. |
| `PATCH /ai/conversations/{conversation}` | `title` required string 1–100; trimmed | 200 updated conversation summary. Persists title. |
| `PATCH /ai/conversations/{conversation}/pin` | `is_pinned` required boolean | 200 conversation summary. Persists pin state. |
| `DELETE /ai/conversations/{conversation}` | None | 200 with deleted conversation ID. Deletes own conversation and its dependent conversation data according to model relationships. |
| `POST /ai/conversations/{conversation}/messages/{message}/edit` | `message` required, trimmed, non-empty with no character-count maximum; `edit_request_id` required UUID; `discard_subsequent` required boolean | 200 regenerated response data. Edits an Owner message and may remove following messages when requested. Replays with the same edit ID/content are idempotent; conflicting/reused IDs or concurrent/stale edits return 409; validation returns 422; oversized AI prompt returns 413; other regeneration failure returns generic 503. An edited message cannot create an action proposal. |
| `GET /ai/conversations/{conversation}/messages/{message}/export/{format}` | `format` is `pdf` or `xlsx` | 200 file download for a supported complete report snapshot. Unsupported format or incomplete snapshot returns 422; generation failure returns generic 500. Owner-scoped; response is a private attachment, not JSON. |

## Recommendations

Recommendation generation is deterministic and uses owner-scoped business summaries; it does not call Gemini. It creates advisory recommendation records from verified business data. Recommendations are not approval requests and do not mutate products, stock, sales, or expenses.

| Method and URL | Request | Result and effect |
|---|---|---|
| `GET /recommendations` | Optional `status` in `pending,reviewed,dismissed`; `priority` in `low,medium,high`; `type` in `low_stock,top_products,sales_performance,profit_review,expense_management,promotion_opportunity`; `per_page` 1–50 (default 20); `page` >=1 | 200 paginated owner recommendations. |
| `POST /recommendations/generate` | No body | 200 `{status,message,data:{created_count}}`. Persists only newly generated findings; matching existing findings are left unchanged. If no new findings or insufficient data, `created_count` is zero. |
| `GET /recommendations/{recommendation}` | Numeric ID | 200 own recommendation; otherwise 404. |
| `PATCH /recommendations/{recommendation}/review` | No body | 200 updated record with status `reviewed` and timestamp. Only pending records can transition; otherwise 409. Does not execute a business action. |
| `PATCH /recommendations/{recommendation}/dismiss` | No body | 200 updated record with status `dismissed` and timestamp. Only pending records can transition; otherwise 409. Does not execute a business action. |

## Approval requests

Approval requests represent a proposed product price or stock change. Creating a request persists a pending record only. **Approval is the operation that applies the change.** Rejection changes request state and leaves product data unchanged. All records and target products are scoped to the authenticated Owner.

Example price request:

```http
POST /api/approval-requests
Authorization: Bearer eyJ...
Content-Type: application/json
```

```json
{
  "product_id": 42,
  "action_type": "price_adjustment",
  "target_field": "selling_price",
  "proposed_value": "25000.00",
  "reason": "Align the price with current supplier costs"
}
```

The endpoint returns 201 with `data` containing the persisted request, including its `id`, `product_id`, `action_type`, `target_field`, captured `current_value`, `proposed_value`, `reason`, and `status: "pending"`. The product price remains unchanged until `POST /api/approval-requests/{approvalRequest}/approve` succeeds.

| Method and URL | Request | Result and effect |
|---|---|---|
| `GET /approval-requests` | Optional `status` in `pending,approved,rejected`; `action_type` in `price_adjustment,stock_adjustment`; `per_page` 1–100 (default 20); `page` >=1 | 200 paginated requests with limited product relation. |
| `POST /approval-requests` | `product_id` positive integer; `action_type` required allowed value; `target_field` required string max 32; `proposed_value` required and validated by action; `reason` required string 1–2000; optional nullable positive `source_recommendation_id`. Stock value is integer 0–4294967295. Price value is numeric 0–9999999999999.99, at most 2 decimals, with large-value precision protection. Service enforces supported action/field combinations and owner-scoped product/source. | 201 with request in `data`, status initially pending. Does not change product data. Invalid fields/value return 422; missing/foreign product or source returns 404; conflicting/duplicate pending request returns 409. |
| `GET /approval-requests/{approvalRequest}` | Numeric ID | 200 own request with limited product relation; otherwise 404. |
| `POST /approval-requests/{approvalRequest}/approve` | No body | 200 with approved request. In a transaction, locks the owner request and target product, verifies the request is still pending and the product’s current value still matches the captured value, applies the proposed price or stock, records stock adjustment when applicable, then marks approved. Conflict, stale value, or finalized request returns 409. |
| `POST /approval-requests/{approvalRequest}/reject` | Optional nullable `decision_note` string max 1000 | 200 with rejected request. Saves the decision note and does not alter product data. Validation returns 422; non-pending/already-final request returns 409. |

Approval and rejection are not automatically retried by the API. A recommendation’s review/dismiss status is separate from an approval request’s pending/approved/rejected status.

## Important limitations

- AI proposal support is limited to product selling-price and stock adjustments with explicit owner-provided details. AI chat cannot approve/reject requests and does not directly apply a proposal.
- Recommendation generation is rule-based/deterministic from available business data; it is not a general AI-generated plan.
- Sales support create/list/show only; no sale update/delete route is registered.
- Inventory endpoints are read-only. Stock writes occur through product update, sale transaction, or an approved stock adjustment request.
- No token refresh endpoint is registered.
- Laravel infrastructure routes (`/`, `/up`, `/sanctum/csrf-cookie`, and local storage routes) are outside this SENVARA API contract.
