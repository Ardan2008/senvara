# SENVARA API contract (implemented routes)

Base path: `/api`. JSON requests use `Content-Type: application/json`. Protected endpoints require `Authorization: Bearer <JWT>`. All business data is scoped to the authenticated Owner. No refresh-token endpoint is implemented.

## Shared responses

Most successful business resource responses use `{ "status": "success", "message": "...", "data": ... }`; authentication responses use top-level `user` and token fields, and profile has top-level `user`. Create operations return 201 except duplicate registration, which returns a generic 202 response. Reads/updates return 200. Deletes return the success status and message without a `data` member. Validation errors return 422 with `{ "status": "error", "message": "Validation failed.", "errors": { "field": ["..."] } }`. Unauthenticated requests return 401. A resource outside the Owner's scope is returned as 404. List `data` values are Laravel paginator objects (`current_page`, `data`, `first_page_url`, `from`, `last_page`, `last_page_url`, `links`, `next_page_url`, `path`, `per_page`, `prev_page_url`, `to`, `total`).

## Endpoint inventory

| Method and URL | Auth / throttle | Request and validation | Result and database effect |
|---|---|---|---|
| `POST /auth/register` | Guest; 3/min | `name` required string max 100; `email` required valid email max 255; `password` required string min 8/max 128 and confirmed (`password_confirmation`) | 201 top-level `user`, `access_token`, `token_type`, `expires_in`; duplicate email returns generic 202 without token. |
| `POST /auth/login` | Guest; 5/min | `email` required valid email max 255; `password` required string max 128 | 200 top-level `user`, `access_token`, `token_type`, `expires_in`; 401 invalid credentials; 500 generic auth error. |
| `GET /auth/profile` | JWT | None | 200 top-level `status` and `user`. |
| `POST /auth/logout` | JWT | None | 200; invalidates current JWT. No refresh operation. |
| `GET /categories` | JWT; business throttle | None | 200 array of own categories, with product counts. |
| `POST /categories` | JWT; business throttle | `name` required unique per Owner max 100; optional nullable `description` max 16000; optional boolean `is_active` | 201 created category. |
| `GET /categories/{id}` | JWT; business throttle | Integer route id | 200 category with product count; 404 outside Owner scope. |
| `PUT/PATCH /categories/{id}` | JWT; business throttle | Optional `name`, `description`, `is_active`, with create constraints | 200 updated category; 404 outside scope. |
| `DELETE /categories/{id}` | JWT; business throttle | Integer route id | 200; deletes category and nulls product category links under current schema. |
| `GET /products` | JWT; business throttle | Optional `search` max 150, `category_id` nullable positive integer, `is_active` boolean, `per_page` 1..100 (default 15) | 200 paginated own products, category included. |
| `POST /products` | JWT; business throttle | `name` max 150; `sku` max 100 unique per Owner; nullable active own `category_id`; nullable `description` max 16000; `cost_price` and `selling_price` 0..9999999999999.99 with <=2 decimals; optional `stock`/`minimum_stock` 0..4294967295; optional `unit` max 30, nullable `image` max 255, boolean `is_active` | 201 created product with category. |
| `GET /products/{id}` | JWT; business throttle | Integer route id | 200 own product with category; otherwise 404. |
| `PUT/PATCH /products/{id}` | JWT; business throttle | Optional product fields and constraints from create; existing same category can remain after deactivation | 200 updated product; otherwise 404/422. |
| `DELETE /products/{id}` | JWT; business throttle | Integer route id | 200; deletes product while sale item snapshots remain and product links become null. |
| `GET /sales` | JWT; business throttle | Optional `search` invoice substring max 100, `per_page` 1..100 (default 15) | 200 paginated own sales with item counts. |
| `POST /sales` | JWT; business throttle | `items` required array, 1..100; each item requires positive distinct `product_id` and `quantity` 1..10000; optional `discount` 0..9999999999999.99 with <=2 decimals; optional nullable `sold_at`, `payment_method` max 50, and `notes` max 1000 | 201 sale with financial and product snapshots; stock is reduced transactionally. Invalid/foreign products or insufficient stock reject the operation. |
| `GET /sales/{id}` | JWT; business throttle | Integer route id | 200 own sale with items; otherwise 404. |
| `GET /expenses` | JWT; business throttle | Optional `search` max 100, `category` max 100, `start_date`, `end_date >= start_date`, `per_page` 1..100 (default 15) | 200 paginated own expenses. |
| `POST /expenses` | JWT; business throttle | `name` max 150, `category` max 100, positive `amount` <=9999999999999.99 with <=2 decimals, `expense_date`; optional nullable description max 16000, payment method max 50, receipt image max 255 | 201 expense. |
| `GET /expenses/{id}` | JWT; business throttle | Integer route id | 200 own expense; otherwise 404. |
| `PUT/PATCH /expenses/{id}` | JWT; business throttle | Optional expense fields with create constraints | 200 updated expense; otherwise 404/422. |
| `DELETE /expenses/{id}` | JWT; business throttle | Integer route id | 200; deletes own expense. |
| `GET /inventory` | JWT; business throttle | Optional `search` max 150, `status` (`in_stock`, `low_stock`, `out_of_stock`), `per_page` 1..100 (default 15) | 200 paginated active own products with computed `inventory_status`. `in_stock` means stock above minimum; `low_stock` means positive stock at or below minimum. |
| `GET /inventory/summary` | JWT; business throttle | None | 200 counts of active own products, total units, in-stock, low-stock and out-of-stock; no monetary value field. |
| `GET /inventory/low-stock` | JWT; business throttle | Optional `per_page` 1..100 (default 15) | 200 paginated active own products with positive stock at or below minimum. |
| `GET /inventory/out-of-stock` | JWT; business throttle | Optional `per_page` 1..100 (default 15) | 200 paginated active own products with zero stock. |
| `GET /dashboard` | JWT; business throttle | Optional `period`: `today`, `7days`, or `30days` (default `7days`) | 200 sales, expenses, profit and inventory aggregates for the Owner. |
| `POST /ai/chat` | JWT; 10/min | `message` required string min 3/max 2000; server accepts only its allowlisted read tools and supported periods | 200 `{status,message,data:{answer,tool_used,tool_data}}`; 422 invalid input/oversized catalog prompt; generic provider/tool failure returns 503. No business writes. |

## Notes

- Dates are interpreted using the application's `Asia/Jakarta` timezone for business periods; persisted expense dates use the submitted date value.
- Monetary database fields use `DECIMAL(15,2)`; sale calculations use integer cents. Monetary values in API/AI tool data are decimal strings to preserve precision.
- For product prices and expense amounts, JSON numeric values at or above `100000000000` are rejected to avoid PHP float precision loss; provide large precise monetary inputs as decimal strings. Sale discount applies the same protection.
- The route list also contains Laravel infrastructure routes (`/`, `/up`, `/sanctum/csrf-cookie`, and local storage routes). They are not SENVARA business API endpoints.
- Exact validation and field-specific error messages are implemented in the corresponding controller. This document follows those rules as currently implemented; update it with any future contract change.
