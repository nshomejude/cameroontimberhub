# Cameroon Timber Hub â€” Mobile App Integration Guide (`/api/v1`)

Everything an Expo / React Native developer needs to build the mobile app â€”
now serving **buyers, suppliers and staff** â€” against the CTH backend. This
is a hand-off summary; the authoritative, always-current contract is the
generated OpenAPI spec.

### Populations

The app now serves three populations from one `/api/v1` surface:

- **buyer** â€” a signed-in `User` who is neither platform staff nor a member
  of a supplier company. Reaches the RFQ/quote/order/trade-assurance/
  dispute/messaging endpoints (`api.buyer` gate).
- **supplier** â€” a signed-in `User` who belongs to at least one company
  (`company_user`). Reaches the shared endpoints (catalogue, search,
  dashboard) plus any route behind the `api.supplier` gate. Cannot reach the
  buyer-only endpoints above â€” a supplier acts as a supplier, not a buyer.
- **staff** â€” a signed-in `User` holding one of the platform staff spatie
  roles (e.g. `super_admin`, `admin`, `verification_officer`,
  `content_manager`, `finance_officer`, `billing_officer`; the seeder is the source of truth). Same shared-endpoint access as a supplier; the admin
  panel itself stays on the web.

`GET /api/v1/auth/me` (and the register response) tells the client which
population it is via `role`, so the client never has to infer it.

| Resource | URL |
|---|---|
| Interactive API docs | `https://www.cameroontimberhub.com/docs/api` |
| OpenAPI spec (machine-readable, generate a client from this) | `https://www.cameroontimberhub.com/docs/api.json` |
| Cross-cutting rules (auth, errors, pagination, versioning) | `docs/api/CONVENTIONS.md` in the repo |
| Generated TypeScript types | `sdks/typescript/` in the repo (`openapi-typescript` output) |

- **Base URL:** `https://www.cameroontimberhub.com/api/v1`
- **Content type:** `application/json` for every request body; every response is JSON.
- **CORS:** `Access-Control-Allow-Origin: *` on `/api/v1` â€” fine for a native app (no browser origin) and for Expo web.
- **Versioning:** the version is the URL prefix `/api/v1`. It is **additive-only** â€” new fields/endpoints can appear, nothing that exists is removed or retyped. A breaking change would ship as `/api/v2` alongside v1. Minimum 6 months' notice (via a `Sunset` response header) before anything is retired. Nothing is deprecated today.

---

## 1. Authentication

Sanctum bearer tokens. Send `Authorization: Bearer <token>` on authenticated calls.

- **Public** (no token): `products`, `products/{slug}`, `species`, `species/{slug}`, `suppliers`, `suppliers/{slug}`, `search`.
- **Any authenticated user**: `dashboard` (shape switches on `role`, see Â§Dashboard).
- **Buyer** (token required, `api.buyer` gate): everything under RFQs, quotes, orders, trade assurance, disputes, messaging. The token holder must be a **buyer** â€” a signed-in `User` who is *not* platform staff and *not* a member of a supplier company. A staff/supplier token gets `403 forbidden`; no token gets `401 unauthenticated`.
- **Supplier** (token required, `api.supplier` gate): reserved for future supplier-only endpoints â€” a signed-in `User` who belongs to at least one company. None of the RFQ/quote/order/trade-assurance/dispute/messaging endpoints are supplier-reachable; those stay buyer-only by design.
- Supplier **onboarding UI** and the exporter dashboard stay on the web; a supplier account can now be *created* from the mobile app (see Register below), but day-to-day supplier operations (product management, quote authoring) remain a web-only follow-up.
- Messaging (`/conversations/*`) is `api.buyer`-only today. Opening it to suppliers (so a supplier can reply to a buyer thread from the app) is a documented follow-up, not yet built â€” see the Messaging section.

### Register

`POST /api/v1/auth/register` &nbsp;Â·&nbsp; rate limit: strict (per IP)

```json
{
  "account_type": "buyer",                 // optional, default "buyer" â€” see accepted values below
  "name": "Amara Okafor",
  "email": "amara@buildright.ng",
  "password": "your-password",
  "terms_accepted": true,                  // REQUIRED â€” must be true (consent to the terms of service)
  "device_name": "amara-pixel-8"           // optional; labels the token, defaults to "mobile"
}
```

`terms_accepted` is **required** (`accepted` rule: `true`, `1`, `"yes"`, `"on"`).
Show your terms screen/checkbox and send it; a missing or false value is a
`422` on `terms_accepted`. The server records the acceptance time and the
current terms version on the account. `email` is stored trimmed and
lower-cased; uniqueness is case-insensitive.

**Email verification.** Registration sends a verification email. The user can
use the app straight away (login is not blocked), but until `email_verified`
is `true`:
- RFQs previously submitted as a guest under that address are **not** attached
  to the account (they are attached automatically when the link is clicked);
- starting a new supplier conversation on the web is refused.

The link in the email is a signed web URL that works without a session, so it
can be opened from the phone's mail app. To resend it:
`POST /api/v1/auth/email/verification-notification` (auth, 6/min) â†’
`202 { "data": { "email_verified": false, "message": "..." } }`.
Re-fetch `GET /auth/me` to pick up `email_verified: true`.

For a company-forming `account_type` (`supplier`, `processor`, `artisan`,
`logistics_partner`), add the company fields (mirrors the web
supplier-registration flow â€” same `RegisterAccount` action, no second write
path):

```json
{
  "account_type": "supplier",
  "name": "Sam Chia",
  "email": "sam@timberco.cm",
  "password": "your-password",
  "terms_accepted": true,                  // required
  "company_name": "Sam Timber Co",         // required for company-forming account types
  "company_phone": "+237...",              // optional
  "company_city": "Douala",                // optional
  "company_country": "CM",                 // optional, defaults to "CM"
  "company_registration_number": "..."     // optional
}
```

`201 Created` â€” the response now carries the same `role`/`roles`/`company`/
`capabilities` fields as `GET /auth/me` (see below), so the client has full
identity info immediately and does not need a second call:

```json
{
  "data": {
    "token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
    "user": {
      "id": 42, "name": "Amara Okafor", "email": "amara@buildright.ng",
      "email_verified": false, "email_verified_at": null,
      "created_at": "2026-09-10T08:00:00+00:00",
      "role": "buyer", "roles": [], "company": null,
      "capabilities": ["rfq.create", "quote.respond", "order.view", "dispute.file", "trade_assurance.confirm", "message.send"]
    }
  }
}
```

**Accepted `account_type` values** (same list as the web register form â€”
both use `RegisterAccount::rules()`):

| Value | Company created? |
|---|---|
| `buyer` (default when omitted/empty) | no |
| `supplier` | yes â€” `company_name` required |
| `processor` | yes â€” `company_name` required |
| `artisan` | yes â€” `company_name` required |
| `logistics_partner` | yes â€” `company_name` required |

`carbon_developer` and `carbon_buyer` are **not accepted at launch** (carbon
credits are not live yet): they return `422` with
`error.details.account_type = ["Carbon accounts are coming soon and cannot be registered yet."]`.
They are re-enabled server-side by `SIGNUP_CARBON_ENABLED=true`
(`config('timber.signup.carbon_enabled')`), after which `carbon_developer`
is company-forming and `carbon_buyer` is not. Any other value is a `422`.
Omitting `account_type` registers a buyer â€” existing clients need no update.

### Log in

`POST /api/v1/auth/login` &nbsp;Â·&nbsp; rate limit: 5/min/IP + 5/min/email

```json
{ "email": "amara@buildright.ng", "password": "your-password", "device_name": "amara-pixel-8" }
```

`200 OK` â€” same `{ data: { token, user } }` shape as register.

> Login failure is **one generic message** on the `email` field for every cause (unknown address, wrong password, â€¦) and the response time is flattened. Do not build UI that distinguishes "no such account" from "wrong password" â€” the backend deliberately won't tell you.

> **Staff accounts must have 2FA.** When `STAFF_REQUIRE_2FA` is on (the
> production default), a staff user (any platform staff role) **without**
> confirmed two-factor authentication gets `403` with
> `error.code = "two_factor_enrollment_required"` from `POST /auth/login` â€”
> after a correct password, and no token is issued. The message points to
> the web enrolment page (`/security/two-factor`). Show it with an "Open in
> browser" button; the app cannot enrol staff itself. Staff with 2FA get the
> normal `two_factor_required` challenge. Every `/api/v1/staff/*` route
> enforces the same rule (same `403` code) for tokens minted earlier.

### Current user / log out

| | |
|---|---|
| `GET /api/v1/auth/me` | `{ "data": { â€¦UserResource } }` â€” see below |
| `POST /api/v1/auth/logout` | `204 No Content`. Revokes **only the calling token** â€” other devices stay signed in. |
| `POST /api/v1/auth/password` | `204`. Changes the password and revokes **every other token** of the user (the calling token stays valid). |
| `POST /api/v1/auth/reset-password` | Revokes **all** tokens of the user (and a web reset does the same) â€” every device must sign in again. |
| `POST /api/v1/auth/two-factor/enable` | When 2FA is already confirmed, `password` (current password) is **required**, otherwise `422` â€” re-enrolling would otherwise silently disable 2FA. `two-factor/confirm` is rate-limited (6/min). |

#### Profile fields and email change

`PATCH /api/v1/auth/me` accepts (all `sometimes|nullable`; `null` clears, omitting leaves unchanged) in addition to `name`, `phone`, `locale`:
`job_title` (max 100), `country` (ISO-3166 alpha-2; input is upper-cased, validated against the real code list), `timezone` (any PHP/IANA identifier, e.g. `Africa/Douala`), `bio` (max 1000, HTML tags stripped). All four are returned on `UserResource` (`/auth/me`, login, register). Validation failures use the standard `422` envelope.

`POST /api/v1/auth/me/email` â€” body `{ email, current_password }`, bearer token, throttled 5/min.
- Wrong password: `422`, `error.details.current_password`. Same as current email: `422`, `error.details.email`.
- Success: `202 { "data": { "pending_email": "new@example.com" } }` (email is lower-cased). A signed link valid 60 minutes is mailed to the NEW address; the email does not change yet.
- Non-enumerating: if the address already belongs to another account the response is the same `202`, but nothing is stored or sent. The app should show "check your inbox".
- The link is a web route (`GET /account/email/confirm/{id}/{hash}`) that opens in a browser and shows a branded result page. On success the email is swapped, marked verified, `pending_email` cleared, every API token except the session that requested the change is revoked, and a notice goes to the old address. Expired/invalid/used links show a "link not valid" page (`403` bad signature, `410` stale/used). Re-fetch `/auth/me` afterwards.

#### Profile photo (avatar)

| | |
|---|---|
| `POST /api/v1/auth/me/avatar` | `multipart/form-data`, field `avatar`. jpg/png/webp only (real content type is checked, not the extension), max **5 MB**. The server centre-crops to a 512x512 square and re-encodes as JPEG (EXIF/metadata stripped), replacing and deleting any previous photo. Returns `{ "data": { â€¦UserResource } }`. Throttled with `throttle:api-upload` (60/hour per user). |
| `DELETE /api/v1/auth/me/avatar` | Removes the photo. Returns `{ "data": { â€¦UserResource } }` with `avatar_url: null`. |

Failures use the standard envelope: `422` with `error.details.avatar = ["..."]`, `401` when unauthenticated.

`avatar_url` (additive) is an absolute URL, or `null` when no photo is set. It
appears on `UserResource` (`/auth/me`, register/login payloads) and on user rows
of `GET /follow/following` / `GET /follow/followers`. The URL changes on every
upload (unguessable filename), so it is safe to cache aggressively.

`UserResource` now carries the RBAC fields every population needs
(plus `avatar_url`, omitted from the sketch below):

```json
{
  "data": {
    "id": 1, "name": "...", "email": "...", "email_verified": true,
    "email_verified_at": "...", "created_at": "...",
    "role": "buyer",           // "buyer" | "supplier" | "staff"
    "account_type": "buyer",   // finer-grained, see below
    "roles": [],                // raw spatie role names, e.g. ["admin"] for staff
    "company": null,            // null for buyer/staff; populated for a supplier â€” see below
    "capabilities": ["rfq.create", "quote.respond", "order.view", "dispute.file", "trade_assurance.confirm", "message.send"]
  }
}
```

`role` resolution: staff first (`hasAnyRole` on the platform staff spatie
roles), then company membership (`supplier`), then plain `buyer`. A user who
is both staff and a company member gets `staff` â€” staff wins.

`account_type` (additive) is the account type chosen at registration, one of
`buyer`, `supplier`, `processor`, `artisan`, `logistics_partner`,
`carbon_developer`, `carbon_buyer`, `staff`. It is read from the
account-capability role assigned at signup; a company member without one
falls back to its company's `type` (`logistics` -> `logistics_partner`),
anything else is `buyer`. `role` stays the coarse population switch
(`buyer`/`supplier`/`staff`) â€” use `account_type` to pick the app's
home-screen flavour. It is returned by `/auth/me`, `register`/`login` (same
`UserResource`) and `GET /dashboard`.

For a **supplier**, `company` is populated with the user's primary company
(the `company_user` pivot row flagged `is_primary`, or the first membership
if none is flagged):

```json
"company": { "id": 5, "slug": "sam-timber-co", "name": "Sam Timber Co", "role": "owner", "status": "verified", "type": "manufacturer" }
```

`company.type` is the real `App\Enums\OrganisationType` value (`supplier`,
`processor`, `manufacturer`, `artisan`, `buyer`, `retailer`, `logistics`,
`carbon_developer`, `financier`, `training_provider`) â€” `null` when there is
no company. Use it to branch on the actual organisation type (e.g. show the
Fleet section below only for `"logistics"`) instead of guessing from
`capabilities`.

`capabilities` is a short, explicit list â€” every entry is either backed by
a real Gate/Policy or is an ad-hoc boolean computed server-side because no
named policy exists yet for that action on the buyer/supplier population
(see `App\Http\Resources\Api\V1\UserResource` for exactly which is which):

| Capability | Role | Backing |
|---|---|---|
| `rfq.create`, `quote.respond`, `order.view`, `dispute.file`, `trade_assurance.confirm`, `message.send` | buyer | Ad-hoc â€” mirrors the `api.buyer` middleware population gate + query-level ownership scoping; no named Policy exists for these yet. |
| `product.manage` | supplier, owner/manager pivot role only | Ad-hoc â€” mirrors `CompanyUserRole::canManage()`. NOT backed by `ProductPolicy`'s `products.manage` permission, which is staff-only in the seeder. |
| `verification.upload` | supplier | Real â€” backed by `CompanyDocumentPolicy::create()`, the same policy the exporter panel's document upload flow authorises against. |
| `admin.access` | staff | Real â€” the exact role list that gates `User::canAccessPanel('admin')`. |

### Token storage in Expo

Store the token in `expo-secure-store` (Keychain / Keystone), not `AsyncStorage`. One token per device; on logout, delete it locally and call `/auth/logout`.

### Demo logins

Mobile mirror of the web `/login` "Explore a demo account" buttons â€” lets a
reviewer sign into every role on their own phone without a password. The
whole feature sits behind `App\Features\DemoLoginsEnabled`
(`DEMO_LOGINS_ENABLED`, default **false**); both endpoints below stay live
regardless, but `demo-personas` returns an empty list and `demo-login/*`
`403`s when the flag is off.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/auth/demo-personas` | none | The available personas. Always `200`; `{ "data": [] }` when demo logins are disabled. |
| POST | `/auth/demo-login/{persona}` | none | Sign in as that persona. `{ persona }` must be one of the keys `demo-personas` returned. Rate-limited (`throttle:demo-login`, same budget as the web route). |

```json
// GET /auth/demo-personas â†’ 200
{
  "data": [
    { "key": "buyer", "label": "Demo Buyer", "description": "Requests, quotes and orders", "icon": "shopping-bag" },
    { "key": "supplier", "label": "Demo Supplier", "description": "A verified exporterâ€™s panel", "icon": "building-office-2" },
    { "key": "processor", "label": "Demo Processor", "description": "A sawmill with capacity and a real transformation", "icon": "cog-6-tooth" },
    { "key": "logistics", "label": "Demo Logistics", "description": "A fleet operator's vehicles and drivers", "icon": "truck" },
    { "key": "carbon_developer", "label": "Demo Carbon Developer", "description": "A carbon project developer with a registered project", "icon": "globe-alt" },
    { "key": "carbon_buyer", "label": "Demo Carbon Buyer", "description": "A buyer of carbon credits", "icon": "currency-dollar" },
    { "key": "non_trading", "label": "Demo Non-Trading", "description": "An organisation that does not trade timber", "icon": "academic-cap" }
  ]
}
```

`POST /auth/demo-login/{persona}` returns the **exact same shape** as
`POST /auth/login` â€” `{ data: { token, user } }` â€” minted through the same
token-issuing code (`AuthController::issueTokenFor()`), so the client can
reuse its normal post-login handling unmodified. An unknown `{persona}` is a
clean `404`.

Personas and what they demonstrate:

| Persona | Role | What's seeded |
|---|---|---|
| `buyer` | buyer | Owns the seeded RFQs/orders/receipts. |
| `supplier` | supplier | Owner of a verified `company.type: "supplier"` exporter company, with fleet, leads and a routed RFQ. |
| `logistics` | supplier | Owner of a `company.type: "logistics"` company with seeded vehicles/drivers â€” exercises the Fleet endpoints. |
| `processor` | supplier | Owner of a transformation-provider company; default `received` box on `transformation/requests`. |
| `carbon_developer` | supplier | Owner of a carbon-developer company (carbon signup is flagged off in production). |
| `carbon_buyer` | buyer | Buyer-side account: `/auth/me` and `/dashboard` return `account_type: "carbon_buyer"`, `role: "buyer"` and `company: null` (the persona holds the `carbon_buyer` + `buyer` roles and has no `company_user` membership; earlier seeds attached it to a `buyer`-type company, which made it a seller - re-seeding detaches it). |
| `non_trading` | buyer | Account owning a `company.type: "training_provider"` company, the closest valid non-trading organisation type; it does not trade timber. |

**Whitelist.** Only keys in `config/demo.php` `whitelist` (`buyer`, `supplier`,
`processor`, `logistics`, `carbon_developer`, `carbon_buyer`, `non_trading`)
are listed by `demo-personas` and accepted by `demo-login/{persona}` (and the
web `/demo-login/{persona}`); any other key is a `404`, even if still defined
in `personas` (e.g. `pending_supplier`, `manufacturer`, `artisan`,
`retailer`). `demo-personas` returns only whitelisted personas that are also
defined in config and actually seeded. There is deliberately **no `admin`
persona**: the demo admin login was removed by the owner and must not be
re-added without their say-so.

The `logistics` persona also carries carrier-side jobs: shipments (one
`carrier_status: pending` booking request, one `in_transit` with two
checkpoints, one `delivered`), a `transport` RFQ routed to it and a
buyer-to-logistics conversation about that RFQ.

Additional seeded demo data (idempotent; re-running `DemoLoginSeeder` also repairs an
already-seeded database):

- `supplier`: `company.type` is `supplier` (the flagship company was previously
  backfilled as `manufacturer`); three open buyer requests on the
  `supplier/rfq-board` (different species/quantities, from the demo buyer and
  other buyers), three capacities and three company documents (two `approved`,
  one `pending`; placeholder files, so `download` will 404 while listing works).
- `logistics`: plan segment `logistics` (plan `logistics-free`) and no
  `product.manage` capability (a logistics company never advertises product
  management; `GET auth/me` `capabilities`).
- `buyer`: the shipped order has a shipment (`DEMO-WB-<last 5 chars of the order
  reference>`) carried by the demo logistics company with two checkpoints. The
  logistics persona therefore sees four shipments (three `accepted`, one `pending`).

**Demo reset.** Every demo login (API and web) first resets that persona's own
state: `users.locale` back to `en`, the company's vehicles/drivers back to
`is_active: true`, and notification preferences back to all-enabled. The same
reset runs for all personas via `php artisan demo:reset` (scheduled daily at
04:10). It only touches users whose email is a configured persona email and
their companies; real users and companies are never modified.

The demo buttons involve no password: `DemoLoginController` resolves the literal
`{persona}` key to a config-defined email and mints a token directly. Google Play
reviewers instead sign in on the normal login screen with the persona's email and a
password the owner sets on the server with the interactive
`php artisan play:set-reviewer-passwords buyer supplier [logistics processor carbon_developer] [--same-password]`
(hidden prompt, min 12 chars, refuses non-interactive use, never prints or stores
the password; also verifies the email and clears 2FA). Password sign-ins on persona
emails (web and `POST /auth/login`) run the same data reset as the demo buttons. The
reset restores the persona's display name and clears job_title/country/timezone/bio/
avatar, but never touches password, 2FA or tokens; `DemoLoginSeeder` sets a random
password only when it first creates a persona.

**Demo account protection.** Because demo accounts are shared (one-click demo or
reviewer password), the following are refused for any user whose email is a
`config('demo.personas')` email, however they signed in: `403` with error code
`demo_account_protected` for `DELETE /auth/me`, `POST /auth/me/email`,
`POST /auth/password`, and `POST /auth/two-factor/enable|confirm|disable` (web
equivalents bounce back with an error; a pending email-change link is refused).
`POST /auth/forgot-password` is a silent no-op for demo emails (same generic 200,
no mail sent) and `reset-password` always fails for them. Logout revokes only the
current token and demo login never revokes other tokens, so concurrent reviewers
do not log each other out. Profile edits (name, phone, bio, ...) are allowed and
are reset on the next login / daily.

---

## 2. Conventions (read once, applies everywhere)

### Success shape

- **Single resource:** `{ "data": { â€¦ } }`
- **List:** `{ "data": [ â€¦ ], "links": { first, last, prev, next }, "meta": { current_page, last_page, per_page, total, â€¦ } }`
- **Multi-entity action:** a keyed object under `data`, e.g. `POST quotes/{ref}/accept` â†’ `{ "data": { "quote": {â€¦}, "order": {â€¦} | null } }`

### Pagination

List endpoints are server-paginated with a **fixed page size** (you cannot page bigger). Pass `?page=N`. `meta.last_page` / `links.next` tell you when to stop. Some list endpoints (`products`, `species`) accept `?per_page=` up to a capped maximum and also return a `meta.facets` object for filter UIs.

### Errors â€” one envelope, always

Every error (any status, any cause) returns:

```json
{
  "error": {
    "code": "quote_not_actionable",
    "message": "This quote is declined and can no longer be actioned.",
    "request_id": "01J8Z9M4K7QH3RQF0P2X5N6ABC",
    "details": { "reason": ["The reason field is required."] }
  }
}
```

- **`code`** â€” stable `snake_case` string. **Branch on this**, never on `message`.
- **`message`** â€” human English, safe to show the user. Not part of the contract (wording may change).
- **`request_id`** â€” always present; also returned as the `X-Request-Id` response header. Log it; quote it in bug reports.
- **`details`** â€” present **only on `422`**: Laravel's `{ "field": ["msg", â€¦] }` validation map. Dotted keys for nested input, e.g. `items.0.species_slug`.

| Status | `code` | When |
|---|---|---|
| `401` | `unauthenticated` | missing / invalid / expired token |
| `403` | `forbidden` | token is staff or supplier, not a buyer |
| `404` | `not_found` | no such resource **or** it belongs to another buyer (deliberately indistinguishable) |
| `409` | `quote_not_actionable`, `dispute_not_actionable`, `milestone_not_actionable`, or `conflict` | legal but not now â€” quote already settled/expired, illegal state transition |
| `422` | `validation_failed` (or `request_rejected` for a silent anti-spam refusal) | bad input â€” see `details` |
| `429` | `rate_limited` | throttled â€” `Retry-After` and `X-RateLimit-*` headers are set |
| `500` | `server_error` | generic message in production; the real exception is never leaked |

### Request correlation (`X-Request-Id`)

Send your own `X-Request-Id` (a ULID or UUID) with each request to tie your client logs to the server's. If you send anything malformed it's ignored and the server mints its own. Either way it comes back on the `X-Request-Id` response header and inside `error.request_id`.

### Rate limiting

- Per-endpoint limiters on the sensitive routes (login, register, RFQ create, quote decisions).
- A whole-`/api/v1` per-token budget (unauthenticated: 60/min/IP).
- On `429`: read `Retry-After` (seconds) and back off. `X-RateLimit-Remaining` is on every response â€” use it to pace bulk reads.

---

## 3. Endpoint reference

Auth column: ðŸŒ public Â· ðŸ”‘ buyer token.

### Catalogue â€” browse

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/products` | ðŸŒ | Product marketplace. Query: `q`, `types[]`, `species_in[]` (slugs), `region`, `supplier` (slug), `certified_only`, `best_sellers`, `sort` (`featured\|price_low\|price_high\|newest\|name`), `per_page`, `page`. Returns `data[]` + `meta.facets` (types/species/regions/flags counts) + `sort_options`. |
| GET | `/products/{slug}` | ðŸŒ | One product, full detail (`ProductDetailResource`). |
| GET | `/species` | ðŸŒ | Species encyclopedia. Query: `q`, category/property/application filters, `sort` (`popularity\|name\|density\|durability`), `per_page`, `page`. `meta.facets` included. |
| GET | `/species/{slug}` | ðŸŒ | One species, full detail. |
| GET | `/suppliers` | ðŸŒ | Verified supplier directory. Query: `q`, `types[]`, `species_in[]`, `region`, `sort`. Paginated. |
| GET | `/suppliers/{slug}` | ðŸŒ | One supplier profile (`SupplierDetailResource`). |
| GET | `/companies/{slug}/certifications` | ðŸŒ | Public certifications of a publicly visible supplier (404 otherwise). `{data: [{id, type: fsc\|pefc\|cites\|flegt\|legality\|iso\|other, type_label, issuer, certificate_number, valid_from, valid_until, status: valid\|expiring\|expired, verify_url, file_url}]}`. Only **approved** company documents of certification-like types (admin-only excluded); expired ones are included, flagged `expired`; `expiring` = within 30 days. `issuer`/`certificate_number` are null unless stored in the document's structured fields. `revoked`/`suspended` are reserved: the platform has no such state yet. A combined FSC/PEFC type is returned as `other` / "FSC / PEFC" (never guessed). `verify_url` is the public company page; `file_url` is always `null` (files are private). |
| GET | `/search` | ðŸŒ | Cross-entity search. Query: `q` (required). Returns grouped product / species / supplier hits. |
| GET | `/search/suggest` | ðŸŒ | Instant (type-ahead) search â€” see below. Query: `q`, `types`, `limit`. |

**Partial-word matching on `GET /search?type=products`:** from 2 characters, `q` matches by *prefix* (start of the product name, or start of any word in it) and by prefix on the product's species common/scientific/French name, trade names, synonyms and local names â€” so `q=sa` and `q=sape` both return Sapele products, and a trade name such as `abou` finds Aboudikro (Sapele). Matching is case- and accent-insensitive when the database has `ct_unaccent()` (falls back to plain `lower()` matching otherwise). Ranking: exact name, then name prefix, then word prefix, then FTS/trigram relevance. A **1-character** `q` returns an empty `data` array (200, not an error), same as `/search/suggest`; do not call before 2 characters. Drafts, hidden products and non-public companies are never returned.

### Instant search (`GET /api/v1/search/suggest`)

Type-ahead suggestions for the search bar. Public, no token needed (a token
is accepted and only changes the throttle key).

**Query**

| Param | Default | Notes |
|---|---|---|
| `q` | â€” | The partial query. Under **2 characters** returns empty groups (200, not an error). Trimmed, lower-cased, capped at 64 chars. |
| `types` | `products,suppliers,species` | Comma-separated subset. Unknown values â†’ 422. |
| `limit` | `5` | Per group, 1â€“5. Over 5 â†’ 422. |

**Matching** â€” case- and accent-insensitive substring match (`ebene` finds
"Ã‰bÃ¨ne", `IROKO` finds "Iroko"). Every space-separated word must match.
A product matches on its own name **or its species' common / scientific /
French name / synonyms, or its supplier's name** â€” so typing "iroko" lists
every Iroko listing even if the seller named it "Sawn beams 50x150".
Names starting with the query rank first. Only public data is returned:
active products of publicly visible suppliers, publicly visible suppliers,
published species.

**Client guidance**

- **Min chars:** don't call below `meta.min_chars` (2) â€” clear the dropdown instead.
- **Debounce 250 ms** after the last keystroke.
- **Cancel the in-flight request** on every new keystroke (`AbortController`
  with `fetch`/axios `signal`), and ignore any response whose `meta.query`
  no longer matches the (normalised) text in the box.
- **Submit / "See all"** â†’ the full paginated `GET /api/v1/search?q=â€¦`
  (`meta.search_url` is the website equivalent).
- Tap a suggestion â†’ `products/{slug}`, `suppliers/{slug}` or `species/{slug}`.
  Each row also carries the website `url` (for share sheets / deep links).
- **Caching:** responses are `Cache-Control: public, max-age=60` with an
  `ETag`; send `If-None-Match` to get a `304`. Server-side results are
  cached 60 s per normalised query.
- **Throttle:** own limiter, **120 requests/min** per user (or per IP when
  anonymous) â€” not the shared 60/min anonymous limit. On `429`, stop
  suggesting until `Retry-After` elapses; the search button still works.

- **RFQ pre-fill:** each product row carries `product_type` and `unit` (the
  same values as `products/{slug}` `product_type` and `price.unit`; either may
  be `null`) so the app can pre-fill the RFQ form. Additive fields.

**Example**

```http
GET /api/v1/search/suggest?q=iroko
Accept: application/json
```

```json
{
  "data": {
    "products": [
      {
        "id": 42,
        "slug": "sawn-beams-50x150",
        "name": "Sawn beams 50x150",
        "species": "Iroko",
        "company_name": "Scierie Nkongsamba",
        "image_url": "https://cameroontimberhub.com/storage/products/abc.jpg",
        "price_label": "650,000 FCFA",
        "product_type": "sawn_timber",
        "unit": "m3",
        "url": "https://cameroontimberhub.com/marketplace/sawn-beams-50x150"
      }
    ],
    "suppliers": [],
    "species": [
      {
        "slug": "iroko",
        "name": "Iroko",
        "scientific_name": "Milicia excelsa",
        "url": "https://cameroontimberhub.com/species/iroko"
      }
    ]
  },
  "meta": {
    "query": "iroko",
    "min_chars": 2,
    "search_url": "https://cameroontimberhub.com/search?q=iroko"
  }
}
```

Supplier rows: `{ "slug", "name", "logo_url", "city", "verified": true, "url" }`.
`image_url` and `price_label` may be `null` (no photo / price on request).

### Dashboard â€” home screen, role-switched

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/dashboard` | ðŸ”‘ any authenticated user | Stats, recent orders/quotes, top suppliers, order-status breakdown, value trend and an activity trail. Shape depends on `data.role`, always the **first key** in the payload. |

Every payload also carries `account_type` (same value as `/auth/me`) and
`company` (the same `{id, slug, name, role, status, type}` object as
`UserResource.company` for a supplier; `null` for buyer/staff).

**`role: "buyer"`** â€” the full feed, server-computed via the same
`BuyerDashboard` service the web `/account` dashboard uses. `stats[]` and
`activity[]` intentionally omit the `url` field the web dashboard's own
payload carries internally â€” a Laravel `route()` URL is meaningless (and
would 404) in a native app or a WebView. `stats[]` items carry a stable
`key` instead (e.g. `active_rfqs`, `quotes_awaiting`, `active_orders`,
`orders_in_progress`, `suppliers`) so the client can map its own icon/action
without parsing `label`. `activity[]` items carry `type`
(`quote_received` | `order_status_changed`) + `reference` instead â€” hand
`reference` to the existing `GET /quotes/{reference}` or
`GET /orders/{reference}` endpoint to navigate; no new mapping table is
needed. `recent_orders`/`recent_quotes`/`top_suppliers` are capped at 5 and
shaped with the same `OrderResource`/`QuoteResource`/`SupplierResource`
used elsewhere. `orders_by_status` and `value_trend` are `null` for a buyer
with no orders yet (empty state), not an error.

**`role: "supplier"`** and **`role: "staff"`** â€” an honest **empty-but-valid**
payload, `200 OK`, not `403`/`404` (a 403 there would be indistinguishable
from a permissions bug to the client):

```json
{
  "data": {
    "role": "supplier",
    "stats": [], "recent_orders": [], "recent_quotes": [],
    "top_suppliers": [], "orders_by_status": null, "value_trend": null,
    "activity": []
  }
}
```

Field names/shapes are identical across all three roles for shared concepts
(e.g. `recent_orders` is always the same `OrderResource` shape) even though
a supplier's/staff's version is `[]` today â€” building the real supplier
dashboard (own RFQ inbox, sales figures, â€¦) is a separate follow-up task.

### RFQs â€” the buyer's request for quotation

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/rfqs` | ðŸ”‘ | The buyer's own RFQs, paginated, newest first. |
| POST | `/rfqs` | ðŸ”‘ | Create an RFQ. Rate-limited (`throttle:api-rfq`). Payload below. â†’ `201`, `{ data: {â€¦RfqResource}, meta: {â€¦} }`. |
| GET | `/rfqs/{reference}` | ðŸ”‘ | One RFQ (by `reference` e.g. `RFQ-2026-000123`), items eager-loaded. |
| POST | `/rfqs/{reference}/resend-verification` | ðŸ”‘ | Re-send the email-verification link for an RFQ still behind the gate. Own rate budget. â†’ `202`. |
| GET | `/rfqs/{reference}/quotes` | ðŸ”‘ | Buyer-visible quotes for that RFQ. |
| POST | `/rfqs/{reference}/cancel` | ðŸ”‘ | Withdraw the buyer's own RFQ. Allowed only while its status is `new`, `in_review` or `approved` **and** no order has been awarded on it; the RFQ moves to `closed` (there is no separate `cancelled` status). Every supplier it was routed to is notified (database + mail, type `rfq_withdrawn`). â†’ `200` `RfqResource`; `409` `rfq_not_cancellable` when already awarded/closed/rejected; another buyer's reference `404`. `throttle:api-decision`. |

**Email verification gate.** A newly created RFQ is **not routed to suppliers** until the buyer clicks the link emailed to them (signed URL, opens on web). Every RFQ payload carries a `verification` block:

```json
"verification": {
  "required": true, "verified": false, "verified_at": null,
  "resend_path": "/api/v1/rfqs/RFQ-2026-000123/resend-verification"
}
```

Render "check your email â€” tap to resend" whenever `verification.required` is true, from *any* screen (list or detail), not only right after creation.

**Create RFQ payload:**

```json
{
  "type": "export",                                      // optional: export (default) | domestic_manufacturing | transport
  "title": "Azobe decking for marina project",          // required, 3â€“160
  "project_name": "Douala Marina Phase 2",              // optional
  "deadline": "2026-11-30",                              // optional, today or later
  "buyer_company": "BuildRight Nigeria Ltd",             // optional (descriptive, not identity)
  "buyer_country_code": "NG",                            // required, ISO-3166-1 alpha-2
  "destination_country_code": "NG",                      // required, alpha-2
  "shipping_port": "Apapa, Lagos",                       // optional
  "incoterm": "FOB",                                     // optional enum (FOB, CIF, CFR, EXW, â€¦)
  "target_amount": 25000,                                // optional
  "target_currency": "USD",                              // required *if* target_amount sent (USD, EUR, XAF, â€¦)
  "notes": "Marine-grade, KD to 16%. Need MINFOF legal-origin docs.",  // required, 20â€“4000 chars
  "items": [                                             // required, 1â€“N line items
    {
      "species_slug": "azobe",        // preferred â€” the slug from /species. OR species_id (int). OR species_text (free text).
      "form": "decking",              // required enum â€” TimberForm values (sawn_timber, decking, flooring, beams, â€¦)
      "grade": "FAS",                 // optional
      "dimensions": "25 x 145 mm, 3â€“6 m",   // optional
      "quantity": 120,                // required, > 0
      "unit": "m3",                   // required enum â€” RfqUnit values (m3, pcs, m2, kg, â€¦)
      "moisture_content": "KD 16%"    // optional
    }
  ]
}
```

- `type` picks the RFQ flow: `export` (default when omitted), `domestic_manufacturing` (manufacturing / local procurement â€” offered to manufacturers, artisans, processors) or `transport` (offered to logistics companies). Unknown values are a `422`. Every RFQ payload returns `type` and `type_label`.
- Identity (`buyer_name`, `buyer_email`, `buyer_phone`) is **taken from the token** and rejected if sent in the body.
- Species per line: send **`species_slug`** (from `/species`) when the timber is in the catalogue; use `species_text` for anything that isn't. An unknown/unpublished slug is a `422` on `items.N.species_slug`.
- Optional anti-spam fields the client may include: `website` (honeypot â€” leave empty) and `form_rendered_at` (unix seconds when the form was shown).

### Quotes

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/quotes/{reference}` | ðŸ”‘ | One quote (supplier + items eager-loaded). Marks it "viewed". |
| POST | `/quotes/{reference}/accept` | ðŸ”‘ | Accept â†’ **awards the order**. Rate-limited (`throttle:api-decision`). â†’ `{ data: { quote, order } }`. |
| POST | `/quotes/{reference}/decline` | ðŸ”‘ | Decline. Body: `{ "reason": "â€¦" }` (required). Rate-limited. |

`conversation_id` (int|null) is the chat thread the quote was shared into (its quotation card), on both the buyer `QuoteResource` and the supplier `SupplierQuoteResource` â€” use it for `POST /conversations/{id}/quotes/{quote}/counter` (counter-offer) / `accept` / `decline`. `null` means the quote lives only outside chat; use the plain `/quotes/{reference}/accept|decline` endpoints.

Quote payload fields to drive UI: `status` / `status_label`, `is_expired`, `is_actionable` (only show accept/decline when `true`), `valid_until`, `total_amount` + component amounts, `lead_time_days`, `payment_terms`. A `409 quote_not_actionable` means someone raced you (already settled / expired) â€” refetch and re-render.

### Orders

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/orders` | ðŸ”‘ | The buyer's orders, paginated (15/page), newest first (`OrderSummaryResource`). |
| GET | `/orders/{reference}` | ðŸ”‘ | One order with line items (`OrderResource`). |
| GET | `/orders/{reference}/shipments` | ðŸ”‘ | Shipment + checkpoint tracking timeline (`ShipmentTrackingResource`): `id`, `waybill_number`, `carrier_status` / `carrier_status_label` (see Logistics), `current_status`, `checkpoints[]` (`id`, `status`, `location`, `notes`, `has_photo`, `photo_url`, `occurred_at`, `recorded_at`). |
| GET | `/orders/{reference}/shipments/{shipment}/checkpoints/{checkpoint}/photo` | ðŸ”‘ | Streams the checkpoint proof photo (image bytes with its real `Content-Type`, `Cache-Control: private`). Use the `photo_url` from the timeline (only set when `has_photo`). Buyer of the order only; anything else `404`. |

Order lifecycle is in `status` / `status_label` plus the timestamp fields (`awarded_at`, `confirmed_at`, `production_started_at`, `shipped_at`, `delivered_at`, `completed_at`, `cancelled_at`) and `etd` / `eta` / `expected_delivery_at`. `has_trade_assurance` (bool|null) tells you whether to show the trade-assurance tab.

### Trade Assurance (milestone escrow-style protection)

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/orders/{orderReference}/trade-assurance` | ðŸ”‘ | The agreement + its milestones (`TradeAssuranceResource`). |
| POST | `/orders/{orderReference}/trade-assurance/milestones/{milestoneId}/confirm` | ðŸ”‘ | Buyer confirms a milestone met. Rate-limited. `409 milestone_not_actionable` if it isn't the current one. |

### Dispute Resolution

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/orders/{orderReference}/disputes` | ðŸ”‘ | Disputes on that order. |
| GET | `/orders/{orderReference}/disputes/{dispute}` | ðŸ”‘ | One dispute + its message thread. |
| POST | `/orders/{orderReference}/disputes` | ðŸ”‘ | Open a dispute. Body: `{ "category": "...", "subject": "...", "description": "..." }`. Rate-limited. |
| POST | `/orders/{orderReference}/disputes/{dispute}/reply` | ðŸ”‘ | Post a message to the thread. Body: `{ "message": "..." }`. Rate-limited. |
| POST | `/orders/{orderReference}/disputes/{dispute}/evidence` | ðŸ”‘ | **multipart/form-data.** `description` (required, â‰¤2000 chars) + optional `file` (PDF/JPEG/PNG/WebP, â‰¤15 MB â€” same rules as the web form). Allowed while the dispute is `opened`/`evidence_pending`, otherwise `409` `dispute_not_actionable`. â†’ `201` with the refreshed `DisputeResource`. `throttle:order-upload`. |
| POST | `/orders/{orderReference}/disputes/{dispute}/appeal` | ðŸ”‘ | Appeal a **resolved** dispute (no body). â†’ `200` `DisputeResource` with `status: appealed`; any other status `409` `dispute_not_actionable`. Rate-limited. |
| GET | `/disputes` | ðŸ”‘ | All of the buyer's disputes across every order, newest first, paginated (20/page). Each row carries `order_reference` so the client can open `/orders/{orderReference}/disputes/{id}`. |

### Documents

Two independent families â€” don't confuse them:

**A supplier's own company compliance documents** (verification/legal-origin/etc â€” `CompanyDocument`). Gated by `api.supplier` (any signed-in user who belongs to at least one company); a buyer hitting these gets `403`.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/company/documents` | ðŸ”‘ supplier | The caller's company's documents (`CompanyDocumentResource`). Empty company â†’ `{ "data": [] }`, `200`. |
| POST | `/company/documents` | ðŸ”‘ supplier | Upload one. Multipart body: `type` (a real, active `document_types.key` â€” e.g. `business_registration`, `export_permit`; see `DocumentTypeSeeder`), `file`. PDF/JPG/PNG only, 10 MB max â€” the same limits the Filament upload form enforces. Rate-limited (`throttle:api-rfq`, the same write budget RFQ submission uses â€” there was no dedicated upload bucket, and this is a low-frequency write). â†’ `201`. |
| GET | `/company/documents/{id}/download` | ðŸ”‘ supplier | Streams the file. `404` for a document that isn't the caller's company's. |

**An order's documents** (proof of delivery, invoice, packing list, ... â€” `OrderDocument`), visible to both order participants on the web, but **only exposed here to the order's buyer** â€” this route sits inside the same buyer-only `orders/{orderReference}/...` family as Trade Assurance/Disputes above, scoped through the identical `BuyerApiScope::order()` boundary. A supplier's own view of their orders' documents is a separate, larger follow-up (needs its own supplier-scoped orders listing) â€” not covered in this pass.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/orders/{orderReference}/documents` | ðŸ”‘ buyer | That order's documents (`OrderDocumentResource`). No documents â†’ `{ "data": [] }`, `200`. |
| GET | `/orders/{orderReference}/documents/{id}/download` | ðŸ”‘ buyer | Streams the file. `404` for another buyer's order, or a document that isn't on this order. |

**Download mechanism â€” both families stream the bytes directly through this authenticated API response**, rather than handing back a link to the web's signed `documents.download` / `order-documents.download` routes. Those web routes sit behind session (`auth`) middleware on top of their signed-URL check, and a Sanctum-token-only mobile client never carries a web session â€” a signed link to them would just redirect to a login page the app can't complete. `download_url` in both resources points back at these same `/api/v1/...` endpoints (still useful as a stable, bookmarkable reference), and both controllers call straight into the existing `DocumentService`/`OrderDocumentService` â€” the same storage/streaming/access-logging code the web uses, so there is no second download path.

### Receipts

The buyer's own **live (non-voided) receipts** â€” the API counterpart of `/account/receipts` and the printable `orders/{order}/receipt` web view. `Receipt` is a hash-chained, immutable attestation record ("the platform issued this document, for this order, for this amount, on this date") â€” **not** proof of payment, and not the same thing as an `Invoice`. Scoped through the same buyer-owns-the-underlying-order boundary as Orders/Trade Assurance/Disputes/Documents above.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/receipts` | ðŸ”‘ buyer | The buyer's own live receipts, paginated (15/page), newest-issued-first (`ReceiptResource`). No receipts â†’ `{ "data": [] }`, `200`. |
| GET | `/receipts/{receiptNumber}` | ðŸ”‘ buyer | One receipt by its `receipt_number` (the public, opaque identifier â€” not a numeric id). |

A receipt is data, not a file â€” the web "print view" is this same data in a Blade template with `window.print()`, so **there is no download/PDF endpoint**: `ReceiptResource` already carries everything a client needs to render its own receipt screen (`receipt_number`, `amount` as a raw decimal string, `currency`, `issued_at`, `verification_status` â€” always `AUTHENTIC` here, since void ones never reach this API â€” `verification_url`, and a minimal nested `order` reference: `reference`, `supplier_name`, `status`). Need the full order? Follow `order.reference` into `GET /orders/{reference}`.

A **voided receipt never appears** here â€” neither in the list nor by its number (`404`, same as another buyer's) â€” even though the underlying hash-chain row is immutable and stays on record. This differs from the public, unauthenticated `/verify` web page, which deliberately still reports a voided receipt's status as `VOID` (a paper-copy holder needs to be able to confirm a revocation); this authenticated buyer API instead treats a void as "not a valid receipt to show any more."

### Reorder â€” repeating a past purchase

Buyer-initiated only. A reorder does **not** clone the order â€” it re-enters the same audited path a fresh RFQ takes (buyer requests -> admin triages/routes -> supplier quotes with today's prices -> buyer accepts -> a brand-new `Order`). See `App\Services\ReorderService`'s class docblock for the full model; this API exposes only the buyer's first step, same boundary as Messaging above â€” the supplier's confirmation step stays web-only for now.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/orders/{orderReference}/reorder` | ðŸ”‘ buyer | Eligibility + prefill check. Always `200`. `data.eligible` (bool); when `false`, `data.reason` carries the real refusal text. `data.in_progress` + `data.existing_rfq_reference` say whether a reorder for this order is already open. `data.lines` (prefillable line items, `null` when not eligible). |
| POST | `/orders/{orderReference}/reorder` | ðŸ”‘ buyer | Raise the request. Body: `{ "quantities": { "<order_item_id>": 80 }, "shipping_port": "...", "deadline": "YYYY-MM-DD", "notes": "..." }` (all optional). â†’ `201` with `data.message` (the `reorder_request` card, `MessageResource`) and `data.conversation.id` to open the thread. Rate-limited (`throttle:api-decision`). |

No price field exists on the request body, and none is read â€” a buyer never sets the price of their own reorder (see `ReorderService`, "Pricing â€” the crux"). The previous unit price rides along in `data.lines[].previous_unit_price` as reference only.

`POST` is idempotent for the ordinary case: while a reorder is already open, a second call returns the **same** `data.message.id` rather than creating a duplicate â€” mirrors `GET .../reorder`'s `in_progress` flag, so there is no state where the client needs to guess. Only the genuine concurrent-request race (two POSTs landing at once) surfaces as `409 reorder_already_open`; any other domain refusal (order not eligible after all, no line items to repeat) is `422 reorder_not_eligible`.

### Reviews â€” rating a supplier on a completed order

Buyer-initiated only. A review is anchored to a specific order (`App\Services\CompanyReviewService`): to review a supplier a buyer must own the order and the order's status must be `completed`. One review per order â€” a database UNIQUE index on `order_id` backs the rule the service already checks.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/orders/{orderReference}/review` | ðŸ”‘ buyer | Eligibility check. Always `200`. `data.eligible` (bool); when `false`, `data.reason` carries the real refusal text (e.g. "You can review a supplier once the order is completed." or "You have already reviewed this order."). `data.existing_review` is the buyer's own prior review on this order (`id`, `rating`, `body`, `status`, `status_label`, `created_at`), or `null`. |
| POST | `/orders/{orderReference}/review` | ðŸ”‘ buyer | Submit the review. Body: `{ "rating": 1-5 (required), "body": "..." (optional, up to 5000 chars) }`. â†’ `201` with the created review (`CompanyReviewResource`). Rate-limited (`throttle:api-decision`). |

A review is **published immediately** â€” there is no pending-moderation state on creation (`CompanyReviewService::create()` always writes `status: published`); `status`/`status_label` are still surfaced honestly in case moderation later takes it down. Publishing a review recomputes the supplier's `rating_avg`/`rating_count` automatically (`CompanyReviewService::recompute()`, called from inside `create()`).

A second `POST` on the same order â€” by the same buyer or a race between two requests â€” is blocked by the service's real guard (the eligibility check, or the UNIQUE index catching a concurrent write) and surfaces as `422 review_not_eligible`, never a silent duplicate.

### Messaging â€” buyer and supplier chat, with in-thread commerce

Both sides of a conversation use the same endpoints (`auth:sanctum`). A caller who is not a participant gets `404` (never `403`) for a conversation id, so ids cannot be enumerated. Source of truth: `routes/api.php` ("conversations" block) and `MessagingService::find()`.

| Method | Path | Who | Purpose |
|---|---|---|---|
| GET | `/conversations` | buyer or supplier | The caller's inbox (threads where they are the buyer, or where their company is the supplier), paginated. Query: `q` (subject/company/name/message body). |
| POST | `/conversations` | buyer only (`api.buyer`) | Start or reuse a thread with a supplier company. Body: `{ "company": slug\|id` (alias `company_slug`), `body?`, `product_id?` (alias `product_slug`), `order?`, `topic?`, `subject?` }`. `201` new thread, `200` reused. `422 company_unavailable` for a non-public company; `403 email_unverified` for a new thread from an unverified email. Throttle `message-start`. Suppliers reply in existing threads; they cannot start one. |
| GET | `/conversations/{id}` | participant | One conversation. |
| GET | `/conversations/{id}/messages` | participant | Thread, oldest-first (`limit`, max 200). |
| POST | `/conversations/{id}/messages` | participant | Plain-text message `{ "body": "..." }` (1â€“4000 chars). `201`. |
| POST | `/conversations/{id}/read` | participant | Mark read. `{ data: { unread_count: 0 } }`. |
| GET | `/conversations/{id}/attachables?type=` | participant | The caller's own `order\|quote\|rfq\|receipt\|shipment` records involving the counterparty (max 30). |

**Commerce inside the thread (now exposed; previously web-only).** These create structured message cards and drive the order lifecycle through `ChatCommerceService` / `OrderLifecycleService`. The service layer, not middleware, decides which party may act; a wrong-side call is rejected. Throttles: `chat-rfq`, `chat-decision`, `order-upload`, `order-review`.

| Method | Path | Purpose |
|---|---|---|
| POST | `/conversations/{id}/rfq` | Buyer starts an RFQ from chat. |
| POST | `/conversations/{id}/quotes/{quote}/accept`, `/decline`, `/withdraw`, `/counter` | Accept/decline (buyer), withdraw/counter (supplier). |
| POST | `/conversations/{id}/counter-offers/{offer}/respond` | Answer a counter-offer. |
| GET | `/conversations/{id}/orders/{order}/proforma` | Proforma sheet. |
| POST | `/conversations/{id}/orders/{order}/proforma`, `/payment-request`, `/payment-record`, `/confirm`, `/production`, `/ship`, `/tracking`, `/deliver`, `/complete`, `/review` | Order lifecycle steps from chat. A **shipped** order cannot be cancelled; it can only be disputed. |
| POST / GET | `/conversations/{id}/orders/{order}/documents`, `.../documents/{document}/download` | Attach and download order documents. |
| POST | `/conversations/{id}/reorders/{rfq}/quote` | Quote a reorder request. |

Every message has a `kind` from `App\Enums\MessageType` (`text`, `system`, `order_reference`, `order_status`, `product_reference`, `rfq_reference`, `quotation`, `counter_offer`, `contract_acceptance`, `proforma_invoice`, `payment_request`, `payment_confirmed`, `shipment_update`, `order_delivered`, `order_documents`, `transaction_completed`, `company_review`, `reorder_request`). Only `text` has a `body`; every other kind carries an immutable snapshot in `payload`. Render a generic fallback card for kinds the client has no view for.

### Chat commerce request rules (confirmed from `routes/api.php` + controllers)

Read-only confirmation of the exact request rules of the in-thread commerce endpoints, taken from `routes/api.php`, `Api\V1\ChatCommerceController`, `Api\V1\ChatOrderController`, `Api\V1\ConversationAttachablesController`, `ChatCommerceService` and `OrderLifecycleService` on this branch. Nothing in this section was changed by the seller-parity work.

**Common to every endpoint below**

- Base `/api/v1`, `Authorization: Bearer <token>`, group `auth:sanctum` only (no `api.buyer`/`api.supplier` gate â€” the party is decided inside the service). The global `throttle:api-key` (per token, by plan tier) also applies on top of the named throttles.
- `{id}` = **numeric conversation id**. `{quote}`, `{offer}`, `{order}`, `{document}`, `{rfq}` are **numeric database ids, not reference codes** (the buyer-side `quotes/{reference}` / `orders/{reference}` routes take `reference_code`; these do not).
- A caller who is not a participant of `{id}` gets `404 not_found` (never 403). An order/offer/quote id that does not belong to this thread is also `404`. A participant on the wrong side of the thread gets `403 forbidden` (message e.g. "Only the buyer on this conversation can do that."). Check order: participant (404) â†’ role (403) â†’ thread-ownership of the quote/order (404) â†’ validation (422) â†’ state (409).
- A domain refusal ("already accepted", "expired", illegal transitionâ€¦) is **`409`** with a narrow `error.code` (given per row) â€” not 422. Validation errors are `422 validation_failed` with `error.details`.
- Successful writes return `{ "data": <MessageResource|null> }` â€” the card the action posted into the thread (`kind`, `payload`, `state`, `actions[]`, â€¦). They do **not** return the quote/order resource; refetch it if you need it.
- Throttles: `chat-decision` = 10/min and 120/h per user; `chat-rfq` = 12/h; `order-upload` = 6/min and 60/h; `order-review` = 5/min. A throttled call is `429 rate_limited` with `Retry-After`.
- `actions[]` (on a message in `GET /conversations/{id}/messages` or in a write response) carry `{key, label, method, path, fields[], confirm?, tone?}`. **`path` is relative to `/api/v1` with no leading slash** (e.g. `conversations/7/quotes/12/accept`); prefix it yourself. Prefer the server's `actions[]` over hard-coding paths.

| Endpoint | Throttle | Who | Fields | Success | Errors |
|---|---|---|---|---|---|
| `POST /conversations/{id}/rfq` | `chat-rfq` | **Buyer** only (supplier `403`) | required: `species_text` (â‰¤180), `quantity` (numeric 0.01â€“99,999,999), `unit` (`m3\|ton\|pcs\|container`). optional: `title` â‰¤170, `form` (`logs\|sawn\|veneer\|plywood\|other`), `grade` â‰¤60, `dimensions` â‰¤255, `moisture_content` â‰¤60, `incoterm` (`EXW\|FOB\|CFR\|CIF\|DAP\|other`), `shipping_port` â‰¤120, `destination_country_code` (2 letters), `deadline` (date â‰¥ today), `notes` â‰¤500, `website` (honeypot â€” must be empty), `form_rendered_at` (int). | `201` `{data: rfq_reference card}` | `409 rfq_not_submitted` (honeypot tripped); `422`; `403`; `404` |
| `POST /conversations/{id}/quotes/{quote}/accept` | `chat-decision` | **Buyer** only | **none** (empty body). IP/user-agent are recorded server-side as the contract acceptance. | `201` `{data: contract_acceptance card}` (declines the other quotes, creates the order) | `409 quote_not_actionable` (expired / already settled); `403`; `404` (quote not issued in this thread / not for this buyer) |
| `POST /conversations/{id}/quotes/{quote}/decline` | `chat-decision` | **Buyer** only | `reason` **required**, â‰¤500 | `200` `{data: newest card in thread}` | `409 quote_not_actionable`; `422`; `403`; `404` |
| `POST /conversations/{id}/quotes/{quote}/withdraw` | `chat-decision` | **Supplier** only (not in the brief's list; included because `actions[]` offers it) | `reason` optional â‰¤500 | `200` `{data: newest card}` | `409 quote_not_actionable`; `403`; `404` |
| `POST /conversations/{id}/quotes/{quote}/counter` | `chat-decision` | **Either party** (the side is recorded as `party`) | required: `unit_price` (numeric 0.01â€“99,999,999). optional: `quantity` (0.01â€“99,999,999), `unit` (RfqUnit), `incoterm`, `lead_time_days` (int 0â€“3650), `payment_terms` â‰¤255, `note` â‰¤1000. Omitted terms default to the quote's. | `201` `{data: counter_offer card}` | `409 counter_offer_not_actionable`: quote not open/expired, quote has more than one line ("single-line quotation" only), your own previous counter still awaits a reply, or 20 rounds reached; `422`; `404` |
| `POST /conversations/{id}/counter-offers/{offer}/respond` | `chat-decision` | The party the offer is **awaiting** (the proposer gets `403`) | `decision` **required**: `accept\|decline` (field is `decision`, not `action`/`status`) | `200` (not 201) `{data: newest card}` â€” accept posts a revised quotation card, decline a system note | `409 counter_offer_not_actionable` (already answered); `422`; `403`; `404` (offer not in this thread) |
| `GET /conversations/{id}/orders/{order}/proforma` | none | Any participant | â€” | `200` `{data: {reference_code, currency, subtotal_amount, shipping_amount, tax_amount, total_amount, supplier_name, buyer_name, buyer_company, incoterm, payment_terms, lead_time_days, shipping_port, status, items[]}}` (amounts are strings) | `404` |
| `POST /conversations/{id}/orders/{order}/proforma` | `chat-decision` | **Supplier** only (buyer `403`) | none | `201` `{data: proforma_invoice card}` | `409 order_action_not_allowed`; `403`; `404` |
| `POST /conversations/{id}/orders/{order}/payment-record` | `chat-decision` | **Supplier** only | `amount` **required** (numeric, 0â€“999,999,999 â€” `0` passes validation), `method` optional â‰¤80 (free text; never card/bank data) | `201` `{data: payment_confirmed card}` | `409 order_action_not_allowed` (order cancelled); `422`; `403`; `404` |
| `POST /conversations/{id}/orders/{order}/confirm` | `chat-decision` | **Supplier** only | none | `201` `{data: shipment_update card}` | `409 order_transition_not_allowed` (only from `awarded`); `403`; `404` |
| `POST /conversations/{id}/orders/{order}/complete` | `chat-decision` | **Buyer** only (supplier `403`) | none | `201` `{data: transaction_completed card}` | `409 order_transition_not_allowed` (only from `delivered`); `403`; `404` |
| `POST /conversations/{id}/orders/{order}/documents` | `order-upload` | **Supplier** only | multipart: `documents[]` **required**, 1â€“10 files, each PDF/JPG/PNG/WEBP â‰¤15 MB; `kind` optional (`proof_of_delivery\|commercial_invoice\|packing_list\|bill_of_lading\|certificate\|other`, default `other`); `label` optional â‰¤160 | `201` `{data: order_documents card}` (one card per order, updated live) | `409 order_action_not_allowed` (no files / not allowed); `422` per-file; `403`; `404` |
| `GET /conversations/{id}/attachables?type=` | none | Any participant | `type` = `order\|quote\|rfq\|receipt\|shipment` (plural forms accepted; default `order`) | `200` `{data: [{type, id, reference, title, status, status_label, total_amount, currency, created_at, â€¦}]}` â€” max 30, newest first, **no pagination/search** | `422 validation_failed` for an unknown `type`; `404` |

`attachables` is side-aware: a **buyer** gets `order`, `shipment`, `rfq`, `receipt` and an empty list for `quote`; a **supplier** gets `order`, `shipment`, `rfq`, `quote` and an empty list for `receipt`. `shipment` returns the thread's orders that are `shipped`/`delivered`.

**`actions[]` the server provides (quote and order cards)**

- `quotation` card, only while the quote is actionable â€” buyer: `counter`, `decline` (field `reason` required), `accept`; supplier: `withdraw` (field `reason`). Settled/expired quotes have no actions.
- `counter_offer` card, only while pending and only for the awaiting party: `decline` and `accept` (both POST `â€¦/counter-offers/{offer}/respond`, each with a preset `decision` field) and `counter` (POST `â€¦/quotes/{quote_id}/counter`).
- Supplier order cards (`shipment_update`, `payment_request`, `order_documents`): `confirm`, `production`, `ship`, `deliver`, `tracking` (all POST `â€¦/orders/{order}/â€¦`), `record_payment` (`payment-record`), `add_documents` (`documents`, multipart). Buyer `order_delivered` card: `complete`. `reorder_request`: supplier `quote`.
- Order **detail** `actions[]` (`GET supplier/orders/{reference}`) point at the same thread paths when the order has a conversation, else at the thread-less `supplier/orders/{reference}/â€¦` routes.

**Surprises worth knowing (deviations from what a client would guess)**

1. Ids, not references: `{order}`, `{quote}`, `{offer}` in these paths are numeric ids. The reference codes shown in the UI will 404.
2. `accept` takes no body; `decline` **requires** `reason`; `withdraw`'s `reason` is optional.
3. `counter` is **not** buyer-only or supplier-only â€” either participant may counter (the server records the side). The older table above ("Accept/decline (buyer), withdraw/counter (supplier)") understated this.
4. `respond` uses the field name `decision` with values `accept|decline`, and answers `200` while every other write here answers `201`.
5. Domain refusals are `409` (with codes `quote_not_actionable`, `counter_offer_not_actionable`, `order_action_not_allowed`, `order_transition_not_allowed`, `rfq_not_submitted`, `review_not_eligible`), not `422`. Only field validation is `422`.
6. Upload field names differ across the API: order documents in chat use `documents[]`; the supplier-side seller endpoints use `documents[]` (`supplier/orders/{reference}/documents`), `files[]` (dispute evidence) and `file` (product documents, company documents). Do not share one uploader that hard-codes a single field name.
7. `payment-record` accepts `amount: 0`.
8. `decline`/`withdraw`/`respond` return the *newest card in the thread*, not necessarily the one the action produced if another message lands in between; refetch the message list after a write.
9. `attachables` returns `[]` (200) for a type that does not apply to the caller's side, instead of a 4xx.

### Supplier â€” seller-app parity endpoints (carrier assignment, milestones, disputes, documents, gallery)

All behind `auth:sanctum` + `api.supplier` (a signed-in user with no company gets `403`; no token `401`). Routes live in `routes/api_seller_parity.php`. A resource of another company is `404`, never `403`, except the explicit wrong-side `403`s noted.

| Method | Path | Notes |
|---|---|---|
| PATCH | `/supplier/shipments/{id}/carrier-assignment` | **Booked carrier only.** Body `{ "vehicle_id": int, "driver_id": int }`, both required. The booking must be `carrier_status: accepted` (`422 booking_not_accepted` for pending/assigned/none); vehicle and driver must be **active and belong to the carrier company** (`422` field errors `vehicle_id`/`driver_id`). The order's supplier gets `403 not_shipment_carrier`; anyone who cannot see the shipment `404`. Returns `200` + shipment resource. `api-decision` throttle. |
| GET | `/supplier/shipments?q=` | New `q` (â‰¤64 chars): case-insensitive *contains* on waybill number or order reference (`%`/`_` are literal). Combines (AND) with `carrier_status` and `order_reference`; still limited to shipments the caller can see; `meta.pending_count` is unaffected by filters. |
| GET | `/supplier/orders/{reference}/milestones` | Seller's own order only (`404` otherwise). `{data:[{id, title, status, status_label, amount, currency, due_at, confirmed_at, can_start, actions[]}]}`: exactly these keys plus the additive `actions[]` (holds `start` while `pending`). `amount` is the informational share of the order total (`total_amount x amount_share_percent / 100`, 2-decimal string, `null` without a share), `currency` the order currency, `due_at` the expected completion date (`YYYY-MM-DD`). Empty array when no agreement exists. (`sequence`, `description`, `amount_share_percent`, `can_confirm` were removed from the seller payload.) |
| POST | `/supplier/orders/{reference}/milestones/{id}/start` | `pending â†’ in_progress` only (`422 milestone_invalid_transition` otherwise). Writes an activity-log entry (`trade-assurance` / `milestone_started`). Returns `{data: milestone}`. The buyer confirms afterwards via the buyer endpoint. |
| GET | `/supplier/orders/{reference}/disputes`, `/{id}` | Disputes of the seller's own order (shape = buyer `DisputeResource`, incl. `can_reply`, `evidence[]`, `messages[]` on show). |
| POST | `/supplier/orders/{reference}/disputes/{id}/messages` | `{ "body": string â‰¤4000 }` â†’ `201` + dispute. Allowed only while `can_reply` (status `counterparty_response_pending`); the buyer is notified (`DisputeReplyNotification`). |
| POST | `/supplier/orders/{reference}/disputes/{id}/evidence` | Multipart `files[]` (1â€“5 files, PDF/JPG/PNG/WEBP, â‰¤15 MB each) + optional `description` â‰¤2000. One evidence row per file, one lifecycle step; stored on the private `documents` disk; evidence resources never expose paths. Allowed only while the dispute is `opened`/`evidence_pending`. `throttle:order-upload`. **Deviation from the buyer API:** a refused write (closed, wrong status, not a party) is `422 dispute_not_actionable`, whereas the buyer endpoints answer `409`. |
| GET / POST / DELETE | `/supplier/products/{id}/documents` (+ `/{document}`; `GET /{document}/download`) | Per-product compliance documents. POST multipart `file` (PDF/JPG/PNG, â‰¤10 MB) + `kind` (accepted: `datasheet\|legal_origin\|fsc_pefc\|phytosanitary\|other\|legality\|certificate`; the aliases `legality` -> stored as `legal_origin` and `certificate` -> stored as `fsc_pefc`, responses always return the canonical kind; `meta.aliases` lists the map), optional `issued_at` (â‰¤ today), `expires_at` (â‰¥ `issued_at`), `issuer` â‰¤190. List returns `{data:[{id, kind, kind_label, original_filename, mime_type, file_size, issuer, issued_at, expires_at, is_expired, verification_status, uploaded_at, download_path}], meta:{kinds}}`. `download_path` is an authenticated API route (stream with the bearer token); storage paths are never returned. `verification_status` is staff-only. POST/DELETE need an owner/manager role (`403 product_management_forbidden` for `member`); DELETE is a soft delete. |
| GET | `/company/gallery` | The caller company's gallery (company scoped, `position` order, capped at 100): `{data:[{id, url, image_url, caption, description, is_portfolio, materials_used, completed_on, position, created_at}]}`. `url` and `image_url` are identical; `position`/`created_at` are also returned by POST. Same auth as POST (`403` without a company). |
| POST / DELETE | `/company/gallery`, `/company/gallery/{id}` | Add / remove one gallery (portfolio) image of the caller's company. POST multipart `image` (jpg/png/webp â‰¤5 MB) + optional `caption` â‰¤255, `description` â‰¤2000, `is_portfolio` (bool), `completed_on` (date â‰¤ today), `materials_used` â‰¤255. Re-encoded with GD (â‰¤1600 px long side, JPEG, EXIF stripped), stored on the `public` disk under a random 40-character name. `422 gallery_limit_reached` at the plan's `max_gallery_images` (see `GET /company`). Returns `201 {data:{id, url, image_url, caption, description, is_portfolio, materials_used, completed_on}}`. DELETE removes the row and its file (`404` for another company's image). |
| PATCH | `/supplier/products/{id}` `{ "status": "active\|draft" }` | Existing publish/unpublish toggle (verified by tests, both directions). Publishing runs the publishing rules: incomplete listing (name, species unless charcoal, description â‰¥30 chars, primary image) is `422 validation_failed` with per-field `details`; a suspended/rejected/archived company is **`409 company_cannot_publish`**; an archived product is `409 product_archived`. `member` role `403`. Unpublishing (`draft`) has no preconditions. Note `status` also accepts the other `ProductStatus` values on this endpoint. |

### Supplier â€” RFQ inbox, quotes, sales orders & fulfilment

All under `/supplier/...` behind `api.supplier` (company membership). Another
company's reference is always a `404`.

| Method | Path | Purpose |
|---|---|---|
| GET | `/supplier/rfqs` | RFQs routed to the caller's company. Query: `status` (`sent\|viewed\|responded\|declined`), `type` (`export\|domestic_manufacturing\|transport`). Each item carries `type`. |
| GET | `/supplier/rfqs/{reference}` | One routed RFQ. |
| POST | `/supplier/rfqs/{reference}/quote` | Submit a quote (`throttle:api-decision`). Also accepts an RFQ from the caller's open-requests board (below): it is self-routed to the caller's company first, then quoted. |
| GET | `/supplier/rfq-board` | Open buyer requests: approved, open RFQs matching the caller's company (species handled + RFQ type targeting) that are **not** routed to it yet. Paginated (15). Query: `type` (`export\|domestic_manufacturing\|transport`), `species` (species slug). Buyer name/company/email, notes and attachments are **omitted**. Shown to verified **and pending-verification** companies; empty for draft/suspended/rejected/archived companies or when the plan has `leads_receive` off. Each item carries `can_respond` and `contact_locked: true`. |
| POST | `/supplier/rfq-board/{reference}/express-interest` | Self-route a board RFQ to the caller's company (`throttle:api-decision`). Returns the routed RFQ (`SupplierRfqResource`, as `/supplier/rfqs/{reference}`). `404` if the RFQ is not on the caller's board. Optional: quoting a board RFQ directly does the same. |
| GET | `/supplier/quotes`, `/supplier/quotes/{reference}` | The caller's quotes; each carries `conversation_id` (see Quotes). |
| GET | `/supplier/orders`, `/supplier/orders/{reference}` | Sales orders (`SupplierOrderResource`), with `conversation_id` and `actions[]`. List query: `status` (`OrderStatus`) and `payment_status=unpaid\|partially_paid\|paid` (anything else is `422`); `meta.awaiting_payment_count` = the caller company's orders whose `payment_status` is not `paid`, independent of filters and pagination. |
| GET | `/supplier/orders/{reference}/documents` | The order's documents (`OrderDocumentResource`, same shape as the buyer's). |
| GET | `/supplier/orders/{reference}/documents/{document}/download` | Stream one document. |
| GET | `/supplier/orders/{reference}/shipments` | Shipment + checkpoint timeline (`ShipmentTrackingResource`). |
| POST | `/supplier/orders/{reference}/confirm` | `awarded` -> `confirmed`. |
| POST | `/supplier/orders/{reference}/production` | `confirmed` -> `in_production`. |
| POST | `/supplier/orders/{reference}/ship` | -> `shipped`. Optional tracking fields: `carrier`, `tracking_number`, `tracking_url`, `shipping_method`, `vessel_name`, `voyage_number`, `container_number`, `port_of_loading`, `port_of_discharge`, `etd`, `eta`. |
| POST | `/supplier/orders/{reference}/tracking` | Update the same tracking fields without moving the status (at least one required). |
| POST | `/supplier/orders/{reference}/deliver` | `shipped` -> `delivered`. Optional `received_by`, `location`, `proof[]` (multipart, up to 5 PDF/JPG/PNG/WEBP). |
| POST | `/supplier/orders/{reference}/documents` | Attach shipping papers. Multipart: `documents[]` (1â€“10 PDF/JPG/PNG/WEBP), optional `kind` (`OrderDocumentKind`, default `other`), `label`. Buyer is notified. `throttle:api-upload`. |
| POST | `/supplier/orders/{reference}/payments` | Record an OFF-platform payment: `amount` (cumulative total received to date, >= 0), optional `method` (free-text name only â€” never account details). `409 order_action_not_allowed` when above the order total or the order is cancelled. |
| POST | `/supplier/orders/{reference}/cancel` | Cancel with a required `reason` (max 500). `409 order_transition_not_allowed` for completed/cancelled orders. |

**Pending verification â€” receive, but cannot respond.** Buyer requests are
routed (and the routing notification sent) to companies whose status is
`verified` **or** `pending`, but only a `verified` company may act on them.
While `can_respond` is `false`:

- `/supplier/rfqs*` and `/supplier/leads*` items return `buyer_name`,
  `buyer_company`, `buyer_email` (and on RFQs `notes`/`attachments`) as
  `null`/`[]` with `contact_locked: true`; the commercial spec is still shown.
- `POST /supplier/rfqs/{reference}/quote`, `POST /supplier/rfq-board/{reference}/express-interest`
  and `PATCH /supplier/leads/{id}` return `403` with error code
  `company_verification_required` and message "Complete your company
  verification to respond to buyer requests."
- `GET /auth/me` exposes `company.can_respond_to_buyers` so the app can show
  a "complete verification" banner and disable Quote/Express interest up
  front. The `rfq_routed` notification payload also carries `can_respond`.

Every supplier RFQ / board / lead item carries `can_respond` (bool) and
`contact_locked` (bool; always `true` on the board).

**Fulfilment and chat.** Accepting a quote does **not** create a conversation,
so an order may have `conversation_id: null` (e.g. accepted from the buyer's
e-mail link, or a guest buyer). The `/supplier/orders/{reference}/*` actions
above work either way and return the refreshed `SupplierOrderResource`
(`200`): when the order has a conversation they go through the same path as
`conversations/{id}/orders/{order}/*` (the buyer sees the card in the thread);
when it has none they go through the same path as the web exporter panel's
Orders table. Prefer these reference-based endpoints in the app; the
`conversations/{id}/orders/{order}/*` routes (and `actions[]` paths) remain for
in-thread UI and for the actions only available there (`proforma`,
`payment-request`). An illegal transition
is `409` `order_transition_not_allowed` (`order_action_not_allowed` for
`tracking`, `documents`, `payments`). Rate-limited (`throttle:api-decision`;
`documents` uses `throttle:api-upload`).

### Supplier â€” leads, capacities, lot transformations

| Method | Path | Purpose |
|---|---|---|
| GET | `/supplier/leads` | The lead pipeline of the caller's companies (same scope as the web "Leads" page), newest first, 15/page. Query: `status` (`new\|contacted\|won\|lost\|dormant`), `source` (`rfq\|inquiry\|manual`), `rfq_type` (`export\|domestic_manufacturing\|transport`). Item: `id`, `source`, `status {value,label}`, `buyer_name`, `buyer_email`, `buyer_country_code`, `value_amount`, `value_currency`, `notes` (private to the company), `rfq {reference_code,type,title}\|null`, `last_activity_at`, `created_at`. |
| GET | `/supplier/leads/{id}` | One lead (`404` if not yours). |
| PATCH | `/supplier/leads/{id}` | Any of `status` (any value above â€” no transition restrictions, same as the web form), `notes`, `value_amount`. Stamps `last_activity_at`. No create/delete (leads come from RFQs/inquiries). |
| GET / POST | `/supplier/capacities` | Declared capacities of the caller's company (any company type). POST body: `capability` (free text, max 150 â€” e.g. "Kiln drying", "Trucking â€” Douala corridor"), `quantity` (>= 0.01), `unit` (max 30, e.g. `m3`, `ton`, `TEU`), `period` (`day\|week\|month\|quarter\|year`) â€” all required. `201`. |
| GET / PATCH / DELETE | `/supplier/capacities/{id}` | One capacity; PATCH takes any subset of the fields above; DELETE `204`. `404` if not yours. |
| GET | `/supplier/lot-transformations` | Read-only mass-balance ledger where the caller's company is the PROCESSOR (written when a transformation job completes), newest `processed_at` first. Item: `id`, `transformation_type`, `input_volume_m3`, `output_volume_m3`, `loss_volume_m3`, `transformation_ratio`, `processed_at`, `notes`, `created_at`. |
| GET | `/supplier/lot-transformations/{id}` | Same plus `input_lots[]` / `output_lots[]` (`id`, `lot_number`, `quantity_m3`). |

### Company context â€” organisation type, plan & subscription

`GET /company`, `GET /auth/me` (`data.company`) and `GET /dashboard`
(`data.company`) all carry:

- `organisation_type`: `{ "value": "processor", "label": "Processor" }` (or `null`).
- `plan`: the plan whose features apply **right now** (`null` when none):
  `{ slug, name, segment, features: {...raw map, e.g. leads_receive, max_gallery, verified_badge, featured, api}, leads_receive: bool, max_gallery: int, is_free: bool, expires_at: ISO-8601|null }`.
  Gate UI on these (e.g. hide the Leads tab when `plan.leads_receive` is false).

`GET /company/subscription` (read-only, mirrors the web "Subscription" page):
`{ company_id, organisation_type, plan: {slug,name,segment,price_amount,price_currency,billing_period,features}|null, subscription: {id,status,starts_at,ends_at,renews_at,trial_ends_at,on_trial}|null, effective_plan: (as above), pricing_url }`.
Upgrading stays on the web (`pricing_url`).

**Artisan portfolio.** `PATCH /company` `gallery[]` items accept, besides
`image_path`/`caption`: `description` (max 2000), `is_portfolio` (bool),
`materials_used` (max 255), `completed_on` (date, not in the future). Items
with `is_portfolio: true` appear on the public `/companies/{slug}/portfolio`
page (artisan companies). `GET /company` returns the same fields per item.

### Fleet (logistics) â€” a company's own vehicles + drivers

All routes are under `/supplier/fleet/...`, behind the same `api.supplier`
gate as the rest of `supplier/*` (**ðŸ”‘** = requires a company membership), and
**additionally require fleet eligibility**: the caller's `company.type` must
be `"logistics"`, or the account must hold the `logistics_partner` role â€”
the exact gate `Filament\Exporter\Resources\Vehicles\VehicleResource` /
`Drivers\DriverResource` use on the web (`currentUserManagesFleet()`). A
company member who is not fleet-eligible gets a hard **`403`** on every
route below, not an empty list â€” check `company.type` from `auth/me` before
showing the Fleet section in the client at all.

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/supplier/fleet/vehicles` | ðŸ”‘ | The caller's company's vehicles, paginated (15/page). |
| POST | `/supplier/fleet/vehicles` | ðŸ”‘ | Create a vehicle. Body: `{ "registration_number": "...", "type": "truck\|trailer\|pickup\|van\|flatbed\|container_chassis\|other", "capacity_tonnes": 12.5, "is_active": true }` (`registration_number`, `type` required; `capacity_tonnes`/`is_active` optional). |
| GET | `/supplier/fleet/vehicles/{id}` | ðŸ”‘ | One vehicle. `404` if not the caller's company's. |
| PATCH | `/supplier/fleet/vehicles/{id}` | ðŸ”‘ | Partial update, same body fields, all optional. Rate-limited (`throttle:api-decision`). |
| GET | `/supplier/fleet/drivers` | ðŸ”‘ | The caller's company's drivers, paginated (15/page). |
| POST | `/supplier/fleet/drivers` | ðŸ”‘ | Create a driver. Body: `{ "name": "...", "license_number": "...", "phone": "...", "is_active": true }` (`name`, `license_number` required; `phone`/`is_active` optional). |
| GET | `/supplier/fleet/drivers/{id}` | ðŸ”‘ | One driver. `404` if not the caller's company's. |
| PATCH | `/supplier/fleet/drivers/{id}` | ðŸ”‘ | Partial update, same body fields, all optional. Rate-limited. |
| DELETE | `/supplier/fleet/vehicles/{id}` | ðŸ”‘ | Delete a vehicle (hard delete). `204`; `404` if not yours; **`409` `fleet_in_use`** while it is assigned to a shipment whose order is not yet delivered/completed/cancelled. |
| DELETE | `/supplier/fleet/drivers/{id}` | ðŸ”‘ | Delete a driver. Same rules as vehicles. |

Both resources ride the shared polymorphic Document store for compliance
paperwork (registration, insurance, driving licence, medical certificate) â€”
there is no separate expiry-tracking API yet; that rides the same
`/company/documents` family above.

### Logistics â€” shipments, waybills and checkpoints

A **shipment** is a trackable, waybill-bearing consignment of an order. It is
created explicitly (below, or the web "Create shipment / waybill" order
action) or **automatically when the order is marked shipped** if it has none
yet. The buyer sees it at `GET /orders/{reference}/shipments`.

Who sees/writes a shipment: members of its **carrier company**
(`carrier_company_id`, derived from the chosen vehicle/driver) **or** of the
order's **supplier company**. Anyone else gets `404`. All routes sit behind
`api.supplier` (any company member, including logistics companies).

**Carrier booking (`carrier_status`).** A supplier can give a third-party
logistics carrier a shipment in two ways, chosen with `"mode"` on create /
PATCH (default `assign`, so existing clients are unchanged):

| `carrier_status` | Meaning |
|---|---|
| `null` | Own fleet, or no carrier yet. |
| `assigned` | `mode: "assign"` â€” direct assignment; carrier notified, no action needed. |
| `pending` | `mode: "request"` â€” booking request; the carrier must accept or decline. |
| `accepted` | The carrier accepted the request. |
| `declined` | The carrier declined: carrier (and its vehicle/driver) cleared; `carrier_decline_reason` set. Re-book by PATCHing a carrier. |

A carrier member can see a `pending` shipment (to answer it) but can record
checkpoints only while `carrier_status` is `assigned`/`accepted` (`403
carrier_booking_not_active` otherwise; the supplier side can always record).
PATCH with the same carrier and `"mode": "assign"` turns a pending request into
a direct assignment.

| Method | Path | Auth | Notes |
|---|---|---|---|
| POST | `/supplier/orders/{reference}/shipments` | ðŸ”‘ | Supplier only (own sales order). Body (all optional): `{ "vehicle_id": 1, "driver_id": 2, "carrier_company_id": 3, "mode": "assign\|request", "origin": "Douala", "destination": "Le Havre" }`. Vehicle/driver/carrier must be the supplier's own or a logistics company's (`type = logistics`), active, and all from the same company â€” else `422`. `422 order_not_shippable` for delivered/completed/cancelled orders. Returns `201` + shipment. Rate-limited (`api-decision`). |
| GET | `/supplier/shipments` | ðŸ”‘ | Shipments visible to the caller (carrier or supplier), newest first, 15/page. Optional filters: `carrier_status=assigned\|pending\|accepted\|declined` (`422` otherwise) and `order_reference=ORD-â€¦` (that order's shipments where the caller is carrier or supplier; an unknown or foreign reference returns an empty list with `200`, like every other list filter). The paginator `meta` also carries `pending_count`: the caller's shipments with `carrier_status: pending`, independent of the filters and of pagination (for a "booking requests" badge). |
| GET | `/supplier/shipments/{id}` | ðŸ”‘ | One shipment incl. `checkpoints[]` (ordered by `occurred_at`). |
| PATCH | `/supplier/shipments/{id}` | ðŸ”‘ | Edit assignment/route â€” e.g. give the bare shipment auto-created on ship a carrier. Body (any subset, `null` clears): `{ "vehicle_id", "driver_id", "carrier_company_id", "mode", "origin", "destination" }` (`mode` as on create). Only keys sent change; the resulting vehicle/driver/carrier set is validated exactly like creation (`422`). **Supplier side only:** a carrier member gets `403 not_shipment_supplier`, others `404`. Returns `200` + shipment. Rate-limited (`api-decision`). |
| POST | `/supplier/shipments/{id}/checkpoints` | ðŸ”‘ | Record a checkpoint. Body: `{ "status": "dispatched\|in_transit\|delayed\|delivered", "location": "...", "latitude": 4.05, "longitude": 9.7, "notes": "...", "occurred_at": "ISO-8601 device time", "client_event_id": "uuid" }` (`status` required). Optional proof photo: send as `multipart/form-data` with an image file in `photo` (max 5 MB, `422` otherwise); it is stored privately and exposed as `has_photo: true` + `photo_url` (never the storage path). A carrier on a `pending` booking gets `403 carrier_booking_not_active`. **Offline replay:** mint one `client_event_id` per captured checkpoint and resend it on every retry â€” a repeat returns `200` with `"replayed": true` and the original row instead of a duplicate (`201`, `"replayed": false`). Rate-limited (`api-decision`). |
| POST | `/supplier/shipments/{id}/accept` | ðŸ”‘ | **Carrier members only** (`403 not_shipment_carrier` for the supplier side): accept a `pending` booking request â†’ `carrier_status: accepted`; supplier members notified. `409 booking_not_pending` if there is nothing to answer. Returns `200` + shipment. Rate-limited (`api-decision`). |
| POST | `/supplier/shipments/{id}/decline` | ðŸ”‘ | Carrier members only: decline a `pending` booking. Body: `{ "reason": "optional, max 500" }`. Clears the carrier (and its vehicle/driver), sets `carrier_status: declined`, notifies supplier members. After this the carrier no longer sees the shipment. Same errors as accept. |
| GET | `/supplier/shipments/{id}/checkpoints/{checkpoint}/photo` | ðŸ”‘ | Streams a checkpoint proof photo (`Content-Type` of the image, `Cache-Control: private`) to anyone who can see the shipment; `404` otherwise or without a photo. Linked as `photo_url`. |

Shipment shape: `id`, `waybill_number`, `order_reference`, `origin`,
`destination`, `carrier_company {id,name}`, `carrier_status`,
`carrier_status_label`, `carrier_decline_reason`, `carrier_responded_at`, `vehicle {id,registration_number}`,
`driver {id,name}`, `waybill_url` (public printable waybill + QR, always set),
`tracking_url` (public `/track/{token}` link â€” `null` until the first
checkpoint exists), `current_status` / `current_status_label` /
`current_status_updated_at`, `checkpoints[]` (show only: `id`,
`client_event_id`, `status`, `status_label`, `location`, `latitude`,
`longitude`, `notes`, `has_photo`, `photo_url`, `occurred_at`, `recorded_at`), `created_at`.

Notifications (mail + in-app `database`; type keys in parentheses):

- **Carrier assigned** (`shipment_assigned`, `screen: "shipment"`): when a
  supplier creates or edits a shipment so that a *third-party* logistics
  company becomes its carrier, every user of that company is told (deep link:
  the exporter Shipments view). Own-fleet assignments notify nobody. For a
  booking request (`mode: "request"`) the same type carries
  `booking_request: true` and "accept or decline" copy.
- **Booking accepted / declined** (`shipment_booking_accepted` /
  `shipment_booking_declined`, `screen: "shipment"`): the order's supplier
  company users when the carrier answers a request (declined includes
  `reason`).
- **Delivered** (`shipment_delivered`): a `delivered` checkpoint (API or web
  capture page) notifies the order's supplier company users (minus the
  recorder; `screen: "shipment"`) and the buyer ("goods delivered â€” please
  confirm", `screen: "order"`). The **order status is NOT changed** â€” the
  supplier still marks the order delivered and the buyer confirms as usual.
- **In transit** (`shipment_update`, `screen: "order"`): an `in_transit`
  checkpoint notifies the buyer at most once per shipment per 6 hours.

Web: the offline-capable capture page `/logistics/shipments/{waybill}/checkpoint`
now requires login (guests are redirected to login and back) and the same
carrier-or-supplier membership (carriers only once the booking is
assigned/accepted); the public waybill and `/track/{token}` pages stay open
(and never show checkpoint photos). Web pages that already authorised the
viewer (buyer order page, exporter shipment view) show photo thumbnails via a
30-minute temporary signed URL (`/shipments/{id}/checkpoints/{checkpoint}/photo`).

### Transformation â€” requests to processors, manufacturers & artisans

Read-only directory (public): `GET /transformation/providers`,
`GET /transformation/providers/{slug}`, `GET /transformation/match`. Eligible
providers are verified companies whose `type` is `processor`,
`manufacturer` or `artisan` (`OrganisationType::transformationProviders()`).

Request pipeline (authenticated, any company member):

| Method | Path | Purpose |
|---|---|---|
| GET | `/transformation/requests` | Paginated list. Query: `box` = `sent` (requests your company made) or `received` (requests made to your company). **Default:** `received` when your company's `type` is a provider type (processor/manufacturer/artisan), otherwise `sent`. `status` = `pending\|quoted\|accepted\|in_progress\|completed\|declined\|cancelled` (optional; unknown values are ignored). `per_page` 1â€“50 (default 15). |
| POST | `/transformation/requests` | Create. Body: `provider_slug`, `service` (`sawing\|drying\|planing\|moulding\|veneer\|other`), `volume_m3`, optional `species_slug`, `input_description`, `target_spec`, `deadline`, `notes`. |
| GET | `/transformation/requests/{reference}` | One request (`404` for non-participants). Every payload (`TransformationRequestResource`) carries `input_description`, `target_spec`, `notes` and `lot_transformation_id` (null until a completed job linked one). Each `actions[]` entry has a stable machine `key` (`accept`, `decline`, `quote`, `startJob`, `completeJob`, `acceptQuote`, `declineQuote`, `cancel`) next to the English `label`: translate on `key`, not `label`. |
| POST | `.../{reference}/accept`, `/decline` (`reason`), `/quote` (`amount`, `currency` = `XAF\|EUR\|USD`, case-insensitive, `lead_time_days?`, `notes?`), `/start`, `/complete` (`input_volume_m3?`, `output_volume_m3?`, `notes?`) | Provider side. |
| POST | `.../{reference}/accept-quote`, `/decline-quote`, `/cancel` | Requester side. |

All `POST` routes above (create and every decision) share the `api-decision` rate limiter (`429` when exceeded), like the other decision endpoints.

Each item carries server-computed `actions[]` for the caller â€” render only those.

### Personal-data export

| Method | Path | Purpose |
|---|---|---|
| GET | ``/auth/me/export`` | The caller's own data as JSON, `{data}` envelope. Throttled 5/min (``429``). Sent with ``Content-Disposition: attachment``. |

``data`` keys: ``exported_at``, ``profile`` (no password / 2FA secret / tokens), ``companies`` (name + role), ``rfqs``, ``quotes`` (on your RFQs and your companies' quotes: reference, status, totals), ``orders`` (summary of orders where you are the buyer), ``messages_sent``, ``favorites``, ``follows``, ``notifications``, ``consents``. Never contains other users' data. Web equivalent: ``GET /account/export`` (button on Account settings, "Your data").

### Account deletion (App Store / Play requirement)

| Method | Path | Purpose |
|---|---|---|
| DELETE | `/auth/me` | Body: `password` (current) and, when 2FA is enabled, `code` (TOTP) or `recovery_code`. `204` on success. Throttled 5/min. |

Effects: every Sanctum token and Expo device token is revoked; the user row is
**kept but anonymised** (`name` â†’ `Deleted user`, `email` â†’
`deleted-{id}@deleted.invalid`, `phone` null, 2FA cleared, random password) so
orders/quotes/messages keep their links; favorites/follows/roles removed;
company memberships detached. A company where the user was the **only member**
is archived (`status=archived`) together with its products. Logged to the
activity log as `account_deleted`.

Errors: `422` wrong/missing password (`error.details.password`) or, with 2FA on, a missing/invalid `code` (`error.details.code`); `409 resolve_open_obligations_first` when the user is the sole owner of a company with open orders, unresolved disputes or an active subscription (the message lists what to resolve); `403
staff_cannot_self_delete`; `409 transfer_ownership_first` when the user is the
sole owner of a company that still has other members.

Web: `GET /account/delete` (route `account.delete`, confirmation page for
settings pages to link to) and `POST /account/delete` (`password`, `confirm`)
do the same through `App\Actions\Account\DeleteAccount`.

### Staff admin â€” companies, documents, dashboard, moderation

Mobile twin of the admin panel's work queues, all under `/api/v1/staff/*`.
Every endpoint sits behind, in order: `auth:sanctum` (401 `unauthenticated`),
`api.staff` (buyer/supplier tokens get **403 `staff_only`**),
`api.staff.2fa` (staff without confirmed 2FA get **403
`two_factor_enrollment_required`**), then a per-action permission check
(**403 `permission_denied`**). Mutations use the `api-decision` throttle
(10/min, 120/h per user). Business rules are the same services/actions the
Filament resources call; every mutation writes the activity log with the staff
user as causer.

Common errors: `404` unknown id; `422 validation_failed` (`error.details.reason`
etc.; `reason` is required, 10-500 chars where listed); `422
invalid_transition` when the action is not legal from the record's current
state (same source states the admin buttons are visible for).

Paginated lists return `{data:[...], meta:{current_page,last_page,per_page,total}, links:{next,prev}}`;
`?per_page=` (1-50, default 15).

| Endpoint | Permission |
|---|---|
| `GET staff/dashboard` | per section, see below |
| `GET staff/companies`, `GET staff/companies/{id}` | `companies.view` |
| `POST staff/companies/{id}/approve` Â· `reject` Â· `return-to-draft` | `companies.manage` |
| `POST staff/companies/{id}/suspend` Â· `reinstate` | `companies.suspend` |
| `GET staff/documents`, `GET staff/documents/{id}/download`, `POST .../approve` Â· `reject` Â· `needs-correction` | `documents.review` |
| `GET staff/moderation/inquiries`, `POST staff/moderation/inquiries/{id}/approve` Â· `reject` Â· `spam` | `inquiries.review` |
| `GET staff/moderation/rfqs`, `POST staff/moderation/rfqs/{id}/approve` Â· `reject` Â· `spam` | `rfqs.triage` |
| `GET staff/moderation/reports`, `GET .../reports/{id}`, `POST .../reports/{id}/dismiss` Â· `action` | `inquiries.review` |
| `GET staff/moderation/products`, `POST staff/moderation/products/{id}/publish` Â· `unpublish` | `products.manage` (or `agent-submissions.moderate` for agent-sourced products) |

#### `GET /staff/dashboard`
Response `{data:{pending_verifications, pending_documents, open_tickets,
open_disputes, expiring_badges, rfqs_to_triage, open_reports}}`. Each value is an integer, or
**`null` when the caller lacks the permission for that section** (distinct from
a real `0`): `pending_verifications` and `expiring_badges` need
`companies.view`; `pending_documents` `documents.review`; `open_tickets`
`support.manage`; `open_disputes` `disputes.manage`; `rfqs_to_triage`
`rfqs.triage`; `open_reports` `inquiries.review`. Definitions: open verification requests (pending + in review);
pending documents; support tickets with status `open`; disputes not
resolved/closed; active badges expiring within 30 days; e-mail-verified RFQs
with status `new`; user reports with status `open`.

#### Companies
- `GET /staff/companies?status=draft|pending|verified|suspended|rejected|archived&per_page=`
  â†’ rows `{id, legal_name, trade_name, status, region, needs_review, source, products_count, created_at}`.
- `GET /staff/companies/{id}` â†’ the same plus `slug, verified_at,
  verification_stage` (polymorphic Verification stage or null), `documents:[{id,type,status,expiry}]`,
  `badges:[{type,valid_until}]` (active badges).
- `POST /staff/companies/{id}/approve` (no body) â€” only from `pending`.
- `POST .../reject` `{reason}` â€” only from `pending`.
- `POST .../return-to-draft` `{reason}` â€” only from `pending`.
- `POST .../suspend` `{reason}` â€” only from `verified`. **Two-person control:
  this only records a pending suspension request** (same as the admin
  "Request suspension"); a different staff member approves it in the admin.
  Returns **202** with `suspension_request:{id,status:"pending"}` and the company
  still `verified`. A second request while one is pending is `422 invalid_transition`.
- `POST .../reinstate` `{reason}` â€” only from `suspended`, back to `verified`.

Mutations (except suspend) return `{message, data:<company detail>}`.

#### Documents
- `GET /staff/documents?status=pending` (default `pending`; also
  `approved|rejected|needs_correction`) â†’ `{id, company_id, company, type,
  status, expiry, original_filename, mime_type, file_size, rejection_reason, uploaded_at}`, oldest first.
- `GET /staff/documents/{id}/download` â€” streams the file and records the
  access in `document_access_logs` via `DocumentService`. **404
  `document_file_missing`** if the file is gone from storage (no access logged).
- `POST .../approve` `{expiry_date?}` â€” required (`422`, `details.expiry_date`)
  for document types that require an expiry and have none.
- `POST .../reject` `{reason}`; `POST .../needs-correction` `{reason}` (the
  reason is the correction instructions shown to the supplier).

All three only from `pending`; they return `{message, data:<document>}`.

#### Moderation
- `GET /staff/moderation/{products|inquiries|rfqs}?status=&per_page=` â€” status
  is `draft|active|archived` for products, `new|in_review|approved|rejected|spam|closed`
  for inquiries/rfqs. Rows: products `{id,name,company_id,company,species,product_type,status,needs_review,source,created_at}`;
  inquiries `{id,company_id,company,buyer_name,buyer_email,message(300 chars),email_verified,status,created_at}`;
  rfqs `{id,reference_code,buyer_name,buyer_company,buyer_country_code,type,requested,status,spam_score,is_spam,email_verified,created_at}`.
- `POST /staff/moderation/{inquiries|rfqs}/{id}/approve` Â· `spam` (no body),
  `reject` `{reason}` â€” `InquiryTriageService` / `RfqTriageService` transitions
  (RFQ approve also auto-routes, as in the admin; the response adds `auto_routed_to`).
- `POST /staff/moderation/products/{id}/publish` â€” draft â†’ active through
  `ProductPublishingRules` (same gate as the supplier API: `409
  company_cannot_publish` for suspended/rejected/archived companies; `422` field
  errors for the listing-quality minimum) and `PublishProductCommand`; clears `needs_review`.
  `POST .../unpublish` â€” active â†’ draft. The admin has no product "reject" flow,
  so none is exposed.

### Staff: reports

Moderation queue for user reports (messages, listings, companies, users,
conversations), the twin of the admin "Reports" resource. Permission
`inquiries.review` (checked before validation); same middleware chain as the
rest of `/staff/*`; mutations use `throttle:api-decision`. Both endpoints and
the admin buttons call one service (`ContentReportModerationService`), which
activity-logs with the staff user as causer.

- `GET /staff/moderation/reports?status=open|dismissed|actioned&reason=spam|harassment|fraud|illegal|inappropriate|other&kind=message|product|company|user|conversation&per_page=`
  -> paginated rows `{id, kind, reportable_id, reason, status, reporter, reported_user_id, reported_user, created_at}`, newest first.
- `GET /staff/moderation/reports/{id}` -> the row plus `note` (reporter's note),
  `content:{source: live|snapshot|unavailable, fields:{...}}` (the live record
  when it still exists, else the snapshot taken at report time; plain text,
  escape when rendering), `other_open_reports_about_user`, `reviewed_by`,
  `reviewed_at`, `resolution`, `resolution_note`.
- `POST .../{id}/dismiss` `{note?}` -> status `dismissed`, resolution `dismissed`.
- `POST .../{id}/action` `{resolution, note?}` with `resolution` one of
  `unpublish_listing` (product reports; active -> draft), `request_suspension`
  (maps company/product/user/message/conversation to the company; **only records
  a pending suspension request** for a different staff member to approve),
  `warn_user` (queues a neutral warning mail + in-app notification to the
  reported user; **note required**), `other` (**note required**). Notes are
  10-1000 chars. Stored resolutions: `listing_unpublished`,
  `suspension_requested`, `user_warned`, `other`; status becomes `actioned`.

Responses `{message, data:<detail>}`. A report that is no longer open, or whose
target cannot take the action (listing gone / not active, company not verified,
suspension already pending), is `422 invalid_transition` and the report stays open.

### Released-app compatibility notes

- **Supplier orders without a conversation**: `GET /supplier/orders/{ref}`
  `actions[]` is no longer empty for threadless orders â€” it carries the same
  `{key,label,method,path,fields?}` objects (`confirm`, `production`, `ship`,
  `deliver`, `tracking`) with `path` = `supplier/orders/{ref}/{action}`,
  plus `add_documents` (`POST supplier/orders/{ref}/documents`, multipart
  `documents[]` + optional `kind`/`label`) and `record_payment`
  (`POST supplier/orders/{ref}/payments`, `{amount, method?}`). `proforma`
  and `request_payment` appear only when a thread exists (threaded paths stay
  `conversations/{id}/orders/{order}/â€¦`; each key appears at most once).
- **Supplier order `cancel` action**: emitted on any order (threaded or not)
  whose status may still move to `cancelled` (`awarded`, `confirmed`,
  `in_production`), always at `POST supplier/orders/{ref}/cancel` with a
  required `reason` field (â‰¤500 chars). A **shipped** order can never be
  cancelled (`409 order_transition_not_allowed`); problems after shipping go
  through a dispute.
- **Notification deep links**: `company_verified` (company approved by staff)
  now also lands in the notification centre and as an Expo push (both gated
  by the user's notification preferences; email always goes) with
  `{type, title, body, company_id, screen: "verification"}`. Dispute
  notifications (`dispute_opened`, `dispute_reply`) now carry `dispute_id`
  next to `reference` (the order reference) so the app can open
  `/orders/{reference}/disputes/{dispute_id}` directly.
- **Product images (multi-photo gallery)**: every photo is a gallery row;
  `SupplierProductResource.images[]` =
  `[{id, url (absolute), is_primary, position, alt}]` in position order
  (`primary_image_url` / `gallery` are unchanged; `primary_image_path` always
  equals the primary photo). Endpoints (all supplier-scoped, other company's
  product or image -> `404`):
  - `POST /supplier/products/{product}/images` (multipart `image`, optional
    `alt`, optional `is_primary=1`; jpg/png/webp, max 5 MB) **adds** a photo;
    the first photo becomes primary, later uploads never replace it. When the
    plan's `max_gallery` is reached (default 3 on Free) the call returns
    `422 {"error": {"code": "gallery_limit_reached", ...}}` â€” show an upgrade
    prompt. Validation errors use `422 validation_failed` with
    `error.details.image`.
  - `DELETE /supplier/products/{product}/images/{id}` removes one (file
    deleted too). Deleting the primary promotes the next photo (or clears the
    primary when none is left). The legacy id `primary` still works.
  - `POST /supplier/products/{product}/images/{id}/primary` makes that photo
    primary.
  - `PATCH /supplier/products/{product}/images/reorder` (alias `.../order`)
    body `{ids: [...]}` sets positions in the given order (`"primary"` is
    accepted as an alias; unlisted photos follow; `422` for foreign ids).
  All return the updated product in `data`. Legacy products with only
  `primary_image_path` appear as a single image (id `primary` until the first
  gallery write materialises its row).
- **`POST /conversations`** also accepts `company_slug` (alias of `company`)
  and `product_slug` (must belong to that company), and `body` is optional â€”
  without it the thread is started/reused and no message is posted.
- **`POST /rfqs`**: an unknown `items.N.species_slug` is dropped (not `422`)
  when the item also has `species_text` or `species_id`.
- **`GET /conversations/{id}/attachables?type=`** â€” `order|quote|rfq|receipt|shipment`
  (plural accepted). The caller's own records involving the thread's
  counterparty (buyer: orders/shipments/RFQs/receipts with that company;
  supplier: that buyer's orders/quotes/RFQs). Rows:
  `{type, id, reference, title, status, status_label, total_amount?, currency?, created_at}`
  (max 30, newest first). Kinds not applicable to the caller's side â†’ `data: []`.
- **`GET /supply-chain/relationships?status=active|pending`** â€” read-only,
  derived from **completed orders** only: `supplier` (a company you bought
  from) and `customer` (a company whose member bought from your company).
  Rows: `{id, relationship, status:"active", direction:null, source, orders_count, last_order_at, company:{id,slug,name,type}, actions:[]}`.
  `pending` is always empty; `POST` (invitations) is **coming soon** â€” not
  routed (`405`), which the app renders as "coming soon".
- **Demo logins** (`/auth/demo-personas`, `/auth/demo-login/{persona}`) are
  gated by `DEMO_LOGINS_ENABLED` (Pennant `DemoLoginsEnabled`): when off,
  personas returns `200 {data: []}` and login `403`.

### Reporting content

Any authenticated user can report a message, listing, company, user or
conversation to staff. Required for apps with user-generated content.

- `GET /reports/reasons` -> `200 {data: [{key, label}]}`. Render this as the
  picker; `label` follows `Accept-Language` (en/fr). Keys: `spam`,
  `harassment`, `fraud`, `illegal`, `inappropriate`, `other`.
- `POST /reports` body `{type, id, reason, note?}` where `type` is one of
  `message|product|company|user|conversation` and `note` is optional text, max
  1000 chars (HTML tags are stripped).
  - `201 {data: {id, status: "open"}}` new report.
  - `200` same shape: you already have an OPEN report on that target (no
    duplicate is created; after staff dismiss it you may report again).
  - `404 report_target_not_found`: it does not exist or you cannot see it
    (messages/conversations: you must be a participant; listings and
    companies: publicly visible; users: you share a conversation or they
    belong to a public company).
  - `422 cannot_report_self`: your own message, listing, company or account.
  - `422 validation_failed` (bad `type`/`reason`/`note`, with `details`).
  - `429`: limit of 10 reports per hour and 30 per day per account.
  - The outcome of a report is never sent back to the reporter.
### Blocking users

Any authenticated user can block another user (App Store / Play UGC requirement). All routes are `auth:sanctum`; writes share a `30/min` per-user throttle (`429 rate_limited`).

| Method | Path | Result |
|---|---|---|
| `POST` | `/api/v1/users/{id}/block` | `201 {data:{user_id, blocked:true}}`; a repeat call is idempotent and returns `200` with the same body |
| `DELETE` | `/api/v1/users/{id}/block` | `200 {data:{user_id, blocked:false}}` (idempotent) |
| `GET` | `/api/v1/me/blocks` | `{data:[{user_id, name, company_name\|null, blocked_at}]}`, newest first, capped at 100 |

Errors: `404 not_found` for an unknown user; `422 cannot_block` for blocking yourself or a platform staff account.

**Enforcement rules** (a block is stored one-way but enforced in both directions for contact):

1. **Writes are refused.** A conversation is blocked when its buyer and any member of its supplier company have a block between them in either direction. Starting a conversation (`POST /conversations`), posting a message, and every chat-commerce / order action in that thread (quote accept, decline, withdraw, counter, counter-offer respond, RFQ-from-chat, proforma, payment, shipping, reorder...) return `403` with code `conversation_blocked` and the same neutral message, `This conversation is unavailable.`, whichever side blocked. The text never reveals who blocked whom. Treat `conversation_blocked` as terminal and show the message as-is.
2. **Hidden from the blocker's lists.** The user who blocked disappears from `GET /conversations` (and the web inbox) and from unread counters. The blocked user's list is unchanged, but writes fail as above.
3. **Read-only access remains.** `GET /conversations/{id}` and `/messages` still work for both sides so the blocker can open the thread, report content or unblock. `ConversationResource` (list and detail) gains two booleans: `blocked` (a block exists in either direction) and `blocked_by_me` (the caller did the blocking). Use `blocked` to disable the composer; use `blocked_by_me` to offer an "Unblock" action. A blocked user only sees `blocked: true, blocked_by_me: false`.
4. **RFQ routing.** When an RFQ is routed to supplier companies, any company where a member has blocked the RFQ's buyer is skipped (staff see a neutral "supplier unavailable for this buyer" reason; the buyer is not told). Those RFQs also drop off that company's open-requests board.
5. **History is kept.** Messages already sent stay stored. No notification or email is produced for a refused message; a recipient who has blocked the sender is never notified.

Unblocking restores everything immediately.

---

## 3a. Endpoint map by group (from `routes/api.php`, 2026-10-06)

The per-resource sections above go deep on the original surface. This map lists every group that exists in the router today so nothing is missed; the OpenAPI spec at `/docs/api.json` is authoritative for shapes. Gates: *public* (no token), *auth* (`auth:sanctum`), *buyer* (`api.buyer`), *supplier* (`api.supplier`, any company member), *staff* (`api.staff.2fa`), *agent* (machine key).

| Group | Paths (under `/api/v1`) | Gate |
|---|---|---|
| Auth | `auth/register`, `login`, `forgot-password`, `reset-password`, `two-factor/challenge`; `auth/logout`, `me` (GET/PATCH/DELETE), `password`, `email/verification-notification`, `two-factor` (show/enable/confirm/disable) | public / auth |
| Demo personas | `auth/demo-personas`, `auth/demo-login/{persona}` (flag `DEMO_LOGINS_ENABLED`) | public |
| Catalogue | `products`, `species`, `suppliers` (+ `{slug}`), `search`, `search/suggest`, `nearby`, `announcements`, `contact` | public |
| Local market | `local/listings`, `local/listings/{id}`, `local/yards/{slug}` | public |
| Transformation directory | `transformation/providers`, `providers/{slug}`, `match` | public |
| Certificates and passports | `certificates`, `certificates/{number}`, `lots/{lot_number}/passport` (traceability) | public |
| Dashboard and feed | `dashboard` (role-switched), `feed` | auth |
| Notifications and devices | `notifications` (list, `unread-count`, `read-all`, `{id}`, `{id}/read`, `preferences` GET/PATCH), `devices` (POST register push token, DELETE `{token}`) | auth |
| Favorites and follows | `favorites` (GET/POST/DELETE), `follow` (POST/DELETE), `following`, `followers`, `supply-chain/relationships` | auth |
| Referrals | `referrals`, `referrals/me`, `referrals/earnings` | auth |
| Support | `support/tickets` (list/create), `{reference}`, `{reference}/reply`; staff mirror `staff/support/tickets` (list, show, reply) | auth / staff |
| Staff admin | `staff/dashboard`, `staff/companies` (+ `{id}`, `approve`, `reject`, `return-to-draft`, `suspend`, `reinstate`), `staff/documents` (+ `{id}/download`, `approve`, `reject`, `needs-correction`), `staff/moderation/{products,inquiries,rfqs}` (+ `{id}/approve`, `reject`, `spam`, `publish`, `unpublish`) | staff + 2FA + permission |
| Messaging | see the Messaging section | auth |
| Transformation requests | `transformation/requests` + `{reference}` and `accept`, `decline`, `quote`, `start`, `complete`, `accept-quote`, `decline-quote`, `cancel` | auth |
| Buyer: RFQs, quotes, orders | `rfqs` (+ `{reference}`, `quotes`, `cancel`, `resend-verification`), `quotes/{reference}` (+ `accept`, `decline`), `orders` (+ shipments, trade-assurance, disputes, documents, reorder, review), `disputes`, `receipts` | buyer |
| Supplier: company | `company` (GET/PATCH), `company/images/{field}`, `company/documents`, `company/verification` (+ `submit`), `company/onboarding`, `company/subscription` | supplier |
| Supplier dashboard | `supplier/rfqs`, `rfq-board` (+ `express-interest`), `rfqs/{reference}/quote`, `quotes`, `orders` (+ confirm, production, ship, tracking, deliver, payments, cancel, documents, shipments), `leads`, `capacities`, `lot-transformations`, `products` (+ `options`, `submit`, images upload/reorder/delete) | supplier |
| Fleet and shipments | `supplier/fleet/vehicles`, `fleet/drivers`, `supplier/shipments` (+ checkpoints, `accept`, `decline`), `supplier/carriers`, `supplier/orders/{reference}/shipments` | supplier |
| Agent gateway | `agent/reference`, `agent/suppliers` (lookup, show, store, batch, logo), `agent/suppliers/{id}/products`, `agent/products/{id}/image`; scoped keys `agent:read` / `agent:ingest`, idempotency header; see `docs/api/AGENT_INGESTION.md` | agent |

**Personas.** The `buyer`, `supplier`, `admin` (staff) populations above plus the seeded demo personas `buyer`, `supplier`, `admin`, `logistics`, `pending_supplier`, `processor`, `manufacturer`, `artisan`, `retailer`, `carbon_developer` (`config/demo.php`; `demo-personas` lists only those actually seeded). Company `type` (supplier, logistics, processor, manufacturer, artisan, retailer, ...) decides which supplier-gate features make sense (fleet for logistics, `transformation/requests` `received` box for processor/manufacturer/artisan).

**Certificates and passports** are read-only and public so a buyer can verify a lot or certificate by number or QR; supplier-side issuance is web/admin only.

**Passport / product origin privacy (contract change).** Field names are unchanged, but precision is. For anonymous callers, `GET /lots/{lot_number}/passport` returns `origin_latitude`/`origin_longitude` rounded to 1 decimal (~11 km) and `origin_boundary: null`; two new fields describe the boundary without exposing it: `origin_boundary_recorded` (bool) and `origin_boundary_point_count` (int|null). `GET /products/{slug}` `traceability.harvest_location.latitude/longitude` is likewise always 1-decimal. Exact coordinates and the GeoJSON polygon are returned on the passport only when the request carries a Sanctum bearer token belonging to a member of the lot's owning company or to staff holding `compliance.export`. Origin writes are validated server-side (latitude -90..90, longitude -180..180, CM points inside Cameroon's bounding box, boundary rings closed/in range/non-self-intersecting, point inside or within ~100 m of the polygon) and rejected with a 422 `ValidationException`.

---

## 4. A full transaction flow

```
1. POST /auth/login                         â†’ { token, user }
2. POST /rfqs        (Bearer token)          â†’ 201  RFQ created, verification.required = true
   â†’ buyer opens the emailed link (web)      â†’ RFQ routed to matching suppliers
3. GET  /rfqs/{ref}/quotes  (poll / on open) â†’ quotes appear as suppliers respond
4. GET  /quotes/{ref}                        â†’ full quote; check is_actionable
5. POST /quotes/{ref}/accept                 â†’ { data: { quote (accepted), order (awarded) } }
6. GET  /orders/{order.reference}            â†’ track status
7. GET  /orders/{ref}/shipments              â†’ checkpoint timeline once shipped
8. GET  /orders/{ref}/trade-assurance        â†’ confirm milestones as they're met
```

There is **no second write path**: every mutation goes through the same domain
services the website uses, so anti-spam, the email-verification gate, the
state machines and authorization behave identically to the web.

---

## 5. Live sample responses

### `GET /api/v1/dashboard`

```json
{
  "data": {
    "role": "buyer",
    "stats": [
      { "key": "active_rfqs", "label": "Active requests", "value": 0, "hint": "Open RFQs still collecting quotes", "delta": null, "icon": "document-text" },
      { "key": "quotes_awaiting", "label": "Quotes to review", "value": 0, "hint": "Live offers you can still accept or decline", "delta": null, "icon": "tag" },
      { "key": "active_orders", "label": "Active orders", "value": 1, "hint": "Awarded and not yet completed or cancelled", "delta": null, "icon": "clipboard-document-check" },
      { "key": "orders_in_progress", "label": "In progress", "value": 0, "hint": "Confirmed, in production or shipped", "delta": null, "icon": "cube" },
      { "key": "suppliers", "label": "Suppliers engaged", "value": 1, "hint": "Distinct suppliers that have quoted for you", "delta": null, "icon": "user-group" }
    ],
    "recent_orders": [ { "reference": "ORD-2026-FJP7S", "status": "awarded", "status_label": "Awarded", "total_amount": "18500.00", "â€¦": "â€¦rest is OrderResource, see Â§3 Orders" } ],
    "recent_quotes": [ { "reference": "QTE-2026-V7PRN", "status": "accepted", "status_label": "Accepted", "total_amount": "18500.00", "supplier": { "slug": "armstrong-ohara-sarl", "name": "Armstrong-O'Hara Sarl", "â€¦": "â€¦rest is SupplierResource" }, "â€¦": "â€¦rest is QuoteResource, see Â§3 Quotes" } ],
    "top_suppliers": [ { "id": 1, "slug": "armstrong-ohara-sarl", "name": "Armstrong-O'Hara Sarl", "city": "Parkerport", "country_code": "CM", "â€¦": "â€¦rest is SupplierResource" } ],
    "orders_by_status": { "total": 1, "slices": [ { "status": "awarded", "label": "Awarded", "count": 1 } ] },
    "value_trend": null,
    "activity": [
      { "type": "quote_received", "label": "Quote received", "detail": "From Armstrong-O'Hara Sarl on RFQ-2026-DKOMJ", "at": "2026-09-11T07:29:25+01:00", "reference": "QTE-2026-V7PRN", "icon": "document-text", "tone": "timber" },
      { "type": "order_status_changed", "label": "Order awarded", "detail": "ORD-2026-FJP7S Â· Armstrong-O'Hara Sarl", "at": "2026-09-11T07:29:25+01:00", "reference": "ORD-2026-FJP7S", "icon": "clipboard-document-check", "tone": "forest" }
    ]
  }
}
```

Note: `url` was intentionally omitted from `stats`/`activity` (the web dashboard's own copy of these arrays carries `route()` URLs for the Blade UI, which are meaningless â€” and would 404 â€” inside a native app or WebView) in favor of `key` (stats) and `type` + `reference` (activity) navigation, using the existing per-resource endpoints (`GET /rfqs/{reference}`, `/quotes/{reference}`, `/orders/{reference}`) â€” no new mapping table needed. A buyer with no activity at all gets empty arrays and `orders_by_status`/`value_trend: null`, not an error.

#### Company-account `type_stats` (v2) and `location`

For company (supplier-role) dashboards the payload now carries `type_stats_version: 2`, a `location` object and a normalised `type_stats` list:

```json
"type_stats_version": 2,
"location": { "region": "Littoral", "city": "Douala" },
"type_stats": [
  { "key": "capacities", "label": "Declared capacities", "value": 3, "kind": "count", "icon": "cog-6-tooth" },
  { "key": "local_market_visible", "label": "Visible on local market", "value": true, "kind": "bool", "icon": "eye" }
]
```

- `kind` is one of `count | bool | text | money`; `key` is unique within the list. `label` is localised and optional for clients (render your own from `key` if preferred).
- Keys per type: processor `capacities, transformations, output_volume_m3`; manufacturer `capacities, active_products`; artisan `active_products`; retailer `active_products, local_market_visible`; carbon_developer `carbon_projects, area_hectares, estimated_credits_per_year`; logistics `shipments_assigned`; plain supplier `[]`.
- **Changes from v1** (v1 clients lacked `type_stats_version`): `region` and `city` are no longer stat entries (use `location`; both are `null` when unset); `local_market_visible` is now a boolean (was `1`/`0`); every entry has `kind`; logistics now returns `shipments_assigned`.
- `stats[]` labels for company accounts are seller-worded (`open_rfqs` = "RFQs awaiting your quote", `quotes_awaiting` = "Quotes awaiting buyer decision", `active_orders` = "Active orders"); keys are unchanged.

### `GET /api/v1/conversations` (inbox)

```json
{
  "data": [
    {
      "id": 7,
      "subject": "Azobe decking for marina project",
      "topic": "rfq",
      "status": "open",
      "counterparty": { "id": 3, "slug": "armstrong-ohara-sarl", "name": "Armstrong-O'Hara Sarl", "â€¦": "â€¦rest is SupplierResource" },
      "last_message": { "body": "We can ship within 4 weeks of deposit.", "kind": "text", "at": "2026-09-11T09:12:03+01:00", "sender": { "id": 3, "name": "Armstrong-O'Hara Sarl", "is_own": false } },
      "unread_count": 1,
      "updated_at": "2026-09-11T09:12:03+01:00"
    }
  ],
  "links": { "first": "â€¦", "last": "â€¦", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1, "â€¦": "â€¦standard Laravel paginator meta" }
}
```

### `POST /api/v1/conversations/7/messages`

Request: `{ "body": "Can you confirm the delivery port?" }`

```json
{
  "data": {
    "id": 42,
    "kind": "text",
    "body": "Can you confirm the delivery port?",
    "payload": null,
    "sender": { "id": 101, "name": "Jane Buyer", "company_name": null, "is_own": true },
    "is_read": false,
    "created_at": "2026-09-11T09:15:44+01:00"
  }
}
```

### `GET /api/v1/company/documents`

```json
{
  "data": [
    {
      "id": 5,
      "type": "export_permit",
      "label": "Export permit",
      "status": "approved",
      "status_label": "Approved",
      "original_filename": "export-permit-2026.pdf",
      "file_size": 284112,
      "issue_date": "2026-01-10",
      "expiry_date": "2027-01-10",
      "is_expired": false,
      "uploaded_at": "2026-01-12T08:03:11+00:00",
      "reviewed_at": "2026-01-14T10:00:00+00:00",
      "download_url": "https://www.cameroontimberhub.com/api/v1/company/documents/5/download"
    }
  ]
}
```

A company with no documents yet: `{ "data": [] }`, `200`.

### `GET /api/v1/orders/ORD-2026-001/documents`

```json
{
  "data": [
    {
      "id": 21,
      "kind": "bill_of_lading",
      "label": "Bill of lading",
      "original_filename": "BL_ORD-2026-001.pdf",
      "file_size": 190532,
      "uploaded_at": "2026-05-02T14:22:01+00:00",
      "download_url": "https://www.cameroontimberhub.com/api/v1/orders/ORD-2026-001/documents/21/download"
    }
  ]
}
```

An order with no documents yet: `{ "data": [] }`, `200`.

### `GET /api/v1/products?per_page=1`

```json
{
  "data": [{
    "id": 7, "slug": "azobe-decking", "name": "Azobe Decking",
    "product_type": "decking", "product_type_label": "Decking",
    "grade": "FAS", "origin": "Cameroon", "certification": "Legal Origin Verified",
    "price": { "amount": "890000.00", "currency": "XAF", "currency_label": "FCFA",
               "unit": "m3", "unit_label": "mÂ³", "label": "890,000 FCFA", "indicative_usd": null },
    "moq": { "quantity": "20.00", "unit": "m3", "label": "20 mÂ³" },
    "is_featured": true, "is_best_seller": true,
    "rating": { "average": 4.9, "count": 15 },
    "primary_image_url": "https://www.cameroontimberhub.com/img/products/azobe-decking.jpg",
    "created_at": "2026-08-18T12:29:33+00:00",
    "species": { "slug": "azobe", "common_name": "Azobe" },
    "supplier": {
      "id": 2, "slug": "sangha-forest", "name": "Sangha Forest",
      "legal_name": "Sangha Forest Products Sarl", "trade_name": "Sangha Forest",
      "city": "Bertoua", "region": "East", "country_code": "CM",
      "logo_url": "https://www.cameroontimberhub.com/brand/icon-96.png",
      "supplier_type": "manufacturer", "is_featured": false,
      "verified_at": "2026-08-18T12:29:33+00:00",
      "years_experience": 12, "response_rate_percent": 88, "orders_completed": 145,
      "rating": { "average": 5, "count": 1 }
    }
  }],
  "links": { "first": "...page=1", "last": "...page=22", "prev": null, "next": "...page=2" },
  "meta": {
    "current_page": 1, "from": 1, "last_page": 22, "per_page": 1, "to": 1, "total": 22,
    "path": "https://www.cameroontimberhub.com/api/v1/products",
    "facets": {
      "types":   [ { "value": "decking", "label": "Decking", "count": 3 }, â€¦ ],
      "species": [ { "value": "ayous", "label": "Ayous", "count": 4 }, â€¦ ],
      "regions": [ { "value": "East", "label": "East", "count": 4 }, â€¦ ],
      "flags":   { "certifiedOnly": 4, "bestSellers": 1 }
    },
    "sort_options": { "featured": "Featured", "price_low": "Price (low to high)",
                      "price_high": "Price (high to low)", "newest": "Newest listings",
                      "name": "Name (Aâ€“Z)" }
  }
}
```

### `GET /api/v1/species?per_page=1`

```json
{
  "data": [{
    "id": 1, "slug": "ayous", "common_name": "Ayous",
    "scientific_name": "Triplochiton scleroxylon", "family": "Malvaceae",
    "trade_names": ["Obeche", "Wawa", "Abachi", "Samba", "African whitewood"],
    "commercial_category": "primary_hardwood",
    "commercial_category_label": "Primary / Principal Hardwood",
    "is_cites_listed": false, "is_promoted": false,
    "log_export_status": "unknown",
    "log_export_status_label": "Unknown / not verified",
    "density_kg_m3_min": 320, "density_kg_m3_max": 450, "density_range": "320â€“450 kg/mÂ³",
    "durability_class": "Class 5 (Not Durable)", "janka_hardness": 1900,
    "is_premium": false, "products_count": 4
  }],
  "links": { "first": "...page=1", "last": "...page=52", "prev": null, "next": "...page=2" },
  "meta": { "current_page": 1, "last_page": 52, "per_page": 1, "total": 52,
            "facets": { "categories": [...], "properties": [...], "applications": [...], "regions": [...] },
            "sort_options": { "popularity": "Popularity", "name": "Name (Aâ€“Z)",
                              "density": "Density (heaviest)", "durability": "Durability" } }
}
```

### A `422` validation error

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The given data was invalid.",
    "request_id": "01JBX8...",
    "details": {
      "notes": ["The requirement details must be at least 20 characters."],
      "items.0.quantity": ["The quantity must be greater than 0."]
    }
  }
}
```

---

## 6. Suggested Expo client setup

```ts
// api.ts
const BASE = "https://www.cameroontimberhub.com/api/v1";

async function api(path: string, init: RequestInit = {}, token?: string) {
  const res = await fetch(`${BASE}${path}`, {
    ...init,
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      "X-Request-Id": crypto.randomUUID(),          // ties your logs to the server's
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...init.headers,
    },
  });

  const body = res.status === 204 ? null : await res.json();

  if (!res.ok) {
    // body.error = { code, message, request_id, details? }
    throw Object.assign(new Error(body?.error?.message ?? "Request failed"), {
      status: res.status,
      code: body?.error?.code,
      details: body?.error?.details,
      requestId: body?.error?.request_id,
    });
  }
  return body;                                       // { data, links?, meta? }
}
```

- Generate typed models from `https://www.cameroontimberhub.com/docs/api.json` with `openapi-typescript` (already wired in the repo under `sdks/typescript/` â€” point your app at that package or regenerate).
- On `401`, clear the stored token and send the user to the login screen.
- On `429`, respect `Retry-After`.
- Treat `404` as "not found or not yours" â€” don't imply the resource exists.


### Carrier picker â€” `GET /api/v1/supplier/carriers?q=`

Lists logistics companies a supplier can choose as a shipment carrier (verified first, then pending; suspended/rejected/archived excluded; the caller's own company excluded). `q` matches legal name, trade name or city. Response: `{data:[{id, name, city, region, verified}], meta:{current_page,last_page,total}}`, 20 per page. Pass the chosen `id` as `carrier_company_id` with `mode: assign|request` to `POST supplier/orders/{reference}/shipments` or `PATCH supplier/shipments/{id}`.


### Carbon projects

API counterpart of the exporter panel's Carbon Projects resource and the public carbon pages. Routes live in `routes/api_carbon.php`.

**Company side** (`auth:sanctum` + supplier membership; caller's first company must be a `carbon_developer` organisation, or the user holds the `carbon_developer` role; otherwise `403 forbidden`). Another company's project is `404`.

| Method | Path | Notes |
|---|---|---|
| GET | `company/carbon-projects` | own projects, 15/page, newest first |
| POST | `company/carbon-projects` | creates in registry `draft`; `403 carbon_disabled` when `timber.signup.carbon_enabled` is off |
| GET / PATCH / DELETE | `company/carbon-projects/{id}` | numeric id, company scoped. PATCH is partial |
| POST | `company/carbon-projects/{id}/submit` | registry transition to `submitted`; `422 invalid_registry_transition` otherwise |

Like the web resource, only **creation** is gated by the carbon flag; existing projects stay listable, editable, deletable and submittable when it is off. The Filament resource applies no registry-status lock to edit/delete, so neither does the API.

Fields: `name` (required, max 200), `project_type` (required: `reforestation|afforestation|avoided_deforestation|agroforestry`), `status` (required, listing visibility: `draft|active|archived`), `region` (max 150), `area_hectares` (>= 0), `estimated_credits_per_year` (>= 0), `description`, `boundary` (GeoJSON Polygon as object or JSON string, validated by `GeoJsonPolygon`). Response: `{id, public_id, name, project_type, status, region, area_hectares, estimated_credits_per_year, description, boundary, registry_status:{value,label}, can_submit, verification_url, created_at, updated_at}`. The verification token and `company_id` are never returned.

Registry transition table (`CarbonRegistryStatus`): draft -> submitted; submitted -> under_review, rejected; under_review -> registered, rejected, submitted; registered -> active, suspended; active -> suspended; suspended -> active; rejected -> submitted. The app can only trigger `submit` (draft, rejected and under_review may submit); every other move is staff-side.

**Public** (no auth; not gated by the carbon flag, same as the web pages, which stay reachable when the flag is off):

- `GET carbon-projects` : `active` listings of publicly visible carbon-developer companies, 12/page, optional `project_type[]` filter. Items carry `public_id`, no numeric id.
- `GET carbon-projects/{publicId}` : same visibility rules, looked up by `public_id` (e.g. `CTH-CARB-00012`); numeric ids 404. `developer: {slug, name, region}`.
- Web page `/carbon-projects/{x}` accepts the `public_id` (preferred) or a numeric id; an unknown or malformed value is `404`, never `500`.
- `GET carbon/verify/{publicId}` : only `registered`/`active` projects resolve (others 404). Returns `{public_id, name, project_type, region, area_hectares, registry_status, boundary, developer:{name, verified, slug|null}, verification_url}`. Throttled by `carbon-verify` (10/min per IP).

### Verification payload and translation keys

`GET /company/verification` -> `{data:{status, status_label, badges[], missing_documents[], next_step, next_step_key}}`.

- **Verified company** (`status: "verified"`): `next_step` is `null`, `next_step_key` is `null` and `missing_documents` is always `[]` (never omitted). Other statuses are unchanged.
- Stable keys for client-side translation (English text fields are kept): `status` (already a key; `status_label` is English), `missing_documents[].key`, `badges[].type_key` (same value as `badges[].type`), `next_step_key` in `upload_missing_documents`, `verification_under_review`, `verification_rejected_resubmit`, `company_suspended_contact_support`, `submit_verification_request`.
- The English strings are passed through `__()`, so `Accept-Language` is honoured once a locale file defines them; none were added.
- `GET /supplier/shipments` and `/{id}` carry `can_assign_carrier_fleet` (bool): true only for a member of the booked carrier company whose booking is `carrier_status: accepted` (the gate of `PATCH supplier/shipments/{id}/carrier-assignment`); false for the supplier side and for pending/declined bookings.

### Contact details and data-deletion requests

- `GET /contact` (public) gains the additive field `data_deletion_url` (`<site>/contact?topic=data_deletion`). Open it in the browser or an in-app web view: it is the public web contact form with the new category `data_deletion` ("Request deletion of my data") preselected. No sign-in is needed, so it also works for people without an account.
- The web contact form is the only submit path (`POST /contact`, throttled 6/min); there is no API endpoint for it. Category `data_deletion` is stored as a `[Data deletion request]` subject prefix on `contact_messages` (no schema change) and staff are mailed with that prefix. For deleting a whole account, use the existing account deletion flow (see above; public info page `/delete-account`).
