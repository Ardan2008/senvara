# SENVARA Workspace Mapping Specification

**Status:** Proposed workspace structure for the planned multi-role platform. Platform routes, layouts, dashboards, and navigation described here are not implemented yet. This specification does not change current application behavior.

## 1. Workspace map

| Role | Login entry | Workspace dashboard | Workspace |
|---|---|---|---|
| Business Owner (`business_owner`) | `/login` | `/app/dashboard` | Business workspace |
| Platform Owner (`platform_owner`) | `/owner` | `/platform/dashboard` | Platform workspace |
| Platform Admin (`platform_admin`) | `/admin` | `/platform/dashboard` | Platform workspace |

Each login entry is intended for its matching role only. Backend authorization determines access. A frontend route guard and hidden navigation are not substitutes for backend enforcement. Role-mismatch responses remain generic and must not disclose account existence or role.

## 2. Business Owner workspace

### Entry and layout

- Login entry: `/login`.
- Default dashboard: `/app/dashboard`.
- Use the existing business application layout and preserve the current navigation, responsive behavior, branding, and business features.
- Business operations and records remain scoped to the authenticated Business Owner. Existing Business Owners retain their current accounts and records; registration is not required again.

### Navigation

Preserve the existing business navigation:

1. Dashboard
2. Products
3. Categories
4. Sales
5. Expenses
6. Inventory
7. AI Assistant
8. Business Recommendations
9. Approval Requests

The business workspace must not show Platform Monitoring, Business Accounts, Admin Management, or Audit History menus. A Business Owner cannot access another owner's records or platform administration by navigating directly to a URL.

## 3. Platform Owner workspace

### Entry and layout

- Login entry: `/owner`.
- Default dashboard: `/platform/dashboard`.
- Use a platform workspace layout separate from the existing business `AppLayout`.
- Platform Owner accounts are provisioned internally; this workspace is not available through public registration.

### Capabilities

- View aggregate platform monitoring.
- View limited Business Owner account metadata.
- Deactivate and reactivate Business Owner accounts. Deactivation must preserve business records and invalidate existing access; reactivation must preserve those records and must not restore old tokens.
- Manage Platform Admin accounts.
- Review platform audit history.

Platform Owner status does not grant automatic access to private business transaction details, product details, AI conversations, recommendations, or business approval actions. Business account management is limited to the approved account metadata and lifecycle controls; it is not a business operations workspace.

## 4. Platform Admin workspace

### Entry and layout

- Login entry: `/admin`.
- Default dashboard: `/platform/dashboard`.
- Use the same platform workspace foundation and branding as Platform Owner, with navigation and available data filtered by role.
- Platform Admin accounts are provisioned internally; there is no public registration.

### Capabilities

- View aggregate platform statistics.
- View limited Business Owner account metadata: the MVP business display name from `users.name`, registration date, and Active/Inactive status.
- Cannot create, update, activate, or deactivate platform accounts or Business Owner accounts.
- Cannot access private business operational records, product details, AI conversations, recommendations, or business approval actions.
- Cannot view Platform Owner audit history unless a future product decision explicitly changes the role boundary.

## 5. Proposed platform navigation by role

| Menu | Platform Owner | Platform Admin | Business Owner | Intended contents |
|---|---:|---:|---:|---|
| Dashboard | Yes | Yes | No | Platform dashboard at `/platform/dashboard`; role-appropriate content. Business Owner uses the existing `/app/dashboard`. |
| Platform Monitoring | Yes | Yes | No | Aggregate platform statistics. No private business transaction records. |
| Business Accounts | Yes | Yes, read-only | No | Limited account metadata. Platform Owner may use approved activate/deactivate controls; Platform Admin cannot change status. |
| Admin Management | Yes | No | No | Platform Owner manages Platform Admin accounts. |
| Audit History | Yes | No | No | Platform-level audit records, including platform account lifecycle events. |

No platform navigation item should appear in the Business Owner workspace. No business operational navigation item should appear in the platform workspace. The Business Accounts view is an account metadata/lifecycle view; it must not become a shortcut to business transaction, product, AI, or approval data.

## 6. Expected workspace experience

- Keep separate business and platform layout roots so platform navigation and business operations cannot be mixed accidentally.
- Use role-specific navigation and route authorization. Direct navigation must be checked just like menu navigation.
- Preserve SENVARA's text-only wordmark, navy, royal-blue, and cyan palette, established component styling, and responsive behavior.
- Keep all user-facing copy in English.
- Show the signed-in user's role-appropriate identity and sign-out controls without exposing sensitive account or business details.
- Keep platform pages usable on desktop, tablet, and mobile. Mobile menus must expose only the current role's authorized destinations.
- Preserve all current Business Owner features and routes. Platform workspace development must not require changes to business records or their ownership.
- Provide clear handling for inactive accounts and role mismatches. Exact inactive-account copy is still deferred in `ROLE_ACCOUNT_SPEC.md`.

## 7. Functional acceptance criteria

Future workspace development is acceptable when:

1. `/login` authenticates Business Owners and the default destination is `/app/dashboard`.
2. `/owner` accepts only Platform Owner accounts and `/admin` accepts only Platform Admin accounts; mismatched accounts receive no usable token.
3. Platform Owner and Platform Admin both land on `/platform/dashboard`, with content and menus restricted by role.
4. `/app/*` routes require an active Business Owner; `/platform/*` routes require an active Platform Owner or Platform Admin. Backend endpoints independently enforce the same authorization.
5. The Business Owner navigation retains Dashboard, Products, Categories, Sales, Expenses, Inventory, AI Assistant, Business Recommendations, and Approval Requests.
6. Platform Owner navigation includes Dashboard, Platform Monitoring, Business Accounts, Admin Management, and Audit History.
7. Platform Admin navigation includes Dashboard, Platform Monitoring, and read-only Business Accounts. Admin Management and Audit History are not available to Platform Admin.
8. Business Accounts displays only the approved metadata fields. Only Platform Owner can deactivate/reactivate Business Owner accounts; neither platform role sees private business operational records from this view.
9. Platform Owner does not receive transaction details, product details, AI conversation data, recommendation contents, or business approval actions by virtue of the platform role.
10. Business Owners cannot see platform menus or access platform pages/endpoints by entering URLs directly.
11. Platform roles cannot see business operational menus or call business endpoints as Business Owners.
12. Inactive accounts cannot enter either workspace using new or previously issued tokens. Reactivation preserves business data but does not revive tokens issued before deactivation.
13. Shared branding, English copy, keyboard access, responsive navigation, loading/error states, and sign-out behavior are consistent across both layouts.
14. Existing Business Owner account IDs, business record ownership, history, and module behavior remain unchanged after workspace integration.

## 8. Unresolved UI and product decisions

1. **Dashboard content:** Define exact cards, charts, metric formulas, time ranges, and differences between Platform Owner and Platform Admin dashboards.
2. **Dedicated business profile settings:** Decide whether to add profile fields or onboarding in a later phase. For the MVP, `users.name` is the business display name and no separate businesses table or business profile model is introduced.
3. **Business Accounts actions:** Define which account metadata Platform Owner can edit beyond activate/deactivate, what confirmation/reason is required, and what feedback follows a status change.
4. **Admin Management fields:** Define create/edit fields, credential setup/reset flow, confirmation behavior, and whether an administrator can see account history.
5. **Audit History UI:** Define event filters, searchable fields, pagination, export, detail visibility, and the MVP retention operations. Formal retention policy remains deferred until production readiness.
6. **Inactive and mismatch states:** Define exact inactive-account message, support path, and visual state. Role mismatch messaging is finalized as generic and non-disclosing.
7. **Navigation presentation:** Decide platform sidebar labels, icons, collapsed behavior, active states, and mobile drawer structure while retaining SENVARA's existing design system.
8. **Profile/header content:** Define which identity fields and role labels appear in each workspace header.
9. **Cross-workspace redirect behavior:** Define whether an authenticated user who opens the wrong workspace is redirected to their own dashboard or shown an access-denied page. Either behavior must preserve the generic role-disclosure policy.

## 9. Implementation boundary

This document maps intended workspaces and navigation only. It does not add routes, layouts, pages, APIs, database fields, or authorization behavior. The current application continues to expose only the existing Business Owner workspace until separate implementation phases are completed.
