# Public Registration Specification

**Status:** Functional specification for Business Owner registration in the planned multi-role platform. This document distinguishes the existing flow from intended role-aware behavior. It does not change application behavior.

## 1. Current public registration experience

The current frontend exposes `/register` as a guest-only route. The form requests a full name, email address, password, and password confirmation. It has no role selector. The form performs basic password length and match checks and shows registration validation or request feedback in English. See `Frontend/src/router/index.ts` and `Frontend/src/pages/auth/RegisterPage.vue`.

The frontend submits those values to `POST /api/auth/register`. The backend validates name, email, password length, and confirmation, then explicitly creates a user from those fields. The current registration endpoint has a three-requests-per-minute throttle. Since Phase 1A, the `users` table has role and status columns defaulting to `business_owner` and `active`; registration does not accept or mass-assign either field. However, the current login and protected-route behavior does not enforce role or status, and auth/profile responses do not expose them. See `Backend/routes/api.php`, `Backend/app/Http/Controllers/Api/AuthController.php`, `Backend/app/Models/User.php`, and the additive role/status migration.

On a normal successful registration, the API returns a user and token, but the frontend does not store that token or automatically authenticate the new account. It redirects to `/login?registered=1`; the login page displays an English success message. After the user signs in, the default destination is `/app/dashboard`.

For a duplicate email, the API returns a generic 202 response without creating a second user or returning a token. The current auth store treats a response without a token as a possible existing account, and the registration page displays “An account with this email may already exist.” This duplicate-account message remains a product decision.

The successful registration API response currently includes an access token, although the frontend does not store it and directs the user to `/login`. This is the current implementation detail; the intended registration experience remains manual sign-in after registration.

## 2. Intended registration behavior

- Public registration is exclusively for Business Owners (`business_owner`).
- A new Business Owner starts with Active status.
- Platform Owner (`platform_owner`) and Platform Admin (`platform_admin`) are internal roles and cannot be created through public registration.
- The public registration form has no role selection. The server assigns the role and status; submitted role/status values must not grant platform access.
- Registration entry point: `/register`.
- Business login entry point: `/login`.
- Business workspace: `/app/dashboard`.
- Successful registration confirms account creation and directs the user to sign in at `/login`. Registration itself does not silently authenticate the user. A successful Business Owner login opens `/app/dashboard` unless a valid supported redirect applies.
- Registration validation, success, rate-limit, and failure feedback use clear, consistent English copy.

## 3. Existing-account compatibility

- Existing Business Owners do not need to register again.
- Existing accounts retain their original IDs and become Business Owners with Active status when the role foundation is introduced, subject to the migration verification in `BUSINESS_OWNER_COMPATIBILITY.md`.
- Existing business records remain associated with their original account. Registration must not copy, recreate, transfer, or delete existing records.
- Users who already have an account should use `/login`; a duplicate registration attempt must not create another account or issue a second account’s credentials.

## 4. Registration and onboarding boundaries

Registration creates the Business Owner account only. The existing form asks for account name and credentials; the account name remains stored in `users.name` and serves as the temporary business display name for the MVP. Business ownership continues through existing `user_id` relationships. No separate businesses table or business profile model is introduced for the MVP. Dedicated business profile settings and any additional onboarding fields are deferred.

No platform registration approval workflow exists in the current registration flow. New Business Owners are intended to start Active; any future approval requirement must be decided explicitly and reconciled with that status rule before implementation.

## 5. Functional acceptance criteria

Future role-aware registration and onboarding are acceptable when all of the following are demonstrated:

1. `/register` is reachable publicly and is presented as Business Owner registration.
2. The public form contains no role selector and does not offer Platform Owner or Platform Admin registration.
3. The backend assigns `business_owner` and Active status. Attempts to submit platform roles or status values cannot elevate privileges.
4. A valid registration creates exactly one new Business Owner account and does not automatically treat the user as signed in unless product behavior is deliberately changed and documented.
5. Registration success is clearly communicated in English and leads to `/login`; successful Business Owner login leads to `/app/dashboard`.
6. Invalid name, email, password, or password confirmation receives clear English validation feedback and does not create an account.
7. Rate-limited and general request failures receive clear English feedback without exposing internal exception details.
8. Duplicate registration does not create another account or issue an authentication token. Its user-facing message follows the product decision recorded below and does not expose account information beyond the approved policy.
9. Existing Business Owners continue signing in through `/login` without registering again.
10. Existing users retain their IDs, and all existing business records remain attached to their original accounts after role migration.
11. Platform Owner and Platform Admin accounts can only be provisioned through the approved internal process.

## 6. Unresolved product decisions

1. **Email verification:** The users table has an `email_verified_at` column, but the current registration flow does not send or require email verification. Decide whether verification is required, when an account becomes Active, and what happens when verification expires.
2. **Registration approval:** Decide whether Business Owner registrations require manual or automated approval. If approval is required, define how that interacts with the requirement that new Business Owners start Active and which capabilities are available while awaiting approval.
3. **Dedicated business profile settings:** Decide whether future profile settings should collect a business name or other details and whether they belong in registration or later onboarding. For the MVP, `users.name` remains the display-name source and there is no separate business profile model.
4. **Duplicate-account messaging:** Decide the exact response and copy for an email that is already registered. The current API response is generic, but the frontend says an account may already exist. Choose a consistent anti-enumeration policy and apply it to the API and UI.

## 7. Scope boundary

This document describes intended public registration behavior only. It does not modify authentication or authorization, database migrations or records, API behavior, frontend pages, business features, or existing account behavior.
