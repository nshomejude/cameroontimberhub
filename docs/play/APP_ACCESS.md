# Play Console > App content > App access (Sign-in details)

Paste-ready text for the Cameroon Timber Hub Android app. Rule reference:
https://support.google.com/googleplay/android-developer/answer/9859455
(give ALL details for functional access; max 5 instruction sets; reviewers must not
need to create accounts; credentials must not expire).

**What to paste into Play Console:** ONLY section 2 (the five instruction sets) and the
'Any other instructions' block, plus the overview in section 1. Sections 'BLOCKER', 3 and 4
are internal notes for the owner and the app team: do NOT paste them. The pasted text covers
only these demo sign-ins: Buyer, Supplier, Logistics, Processor (transformer), Carbon
developer, plus Carbon buyer and Non-trading in the extra instructions.

## BLOCKER (owner / app team: resolve BEFORE submitting)

The demo-login entry EXISTS in the app source but is **hidden in release builds**.
`mobile app/src/components/AuthScreens.tsx` line 157:

    const DEMO_LOGIN_ENABLED = __DEV__ || process.env.EXPO_PUBLIC_ENABLE_DEMO_LOGIN === 'true';

`mobile app/eas.json` profile `build.production.env` sets only `EXPO_PUBLIC_API_BASE_URL`;
`EXPO_PUBLIC_ENABLE_DEMO_LOGIN` is not set anywhere (also `docs/HANDOVER.md` line 63:
"release builds have none"). So the current production AAB
(`playstore/timberhub-4.4.0-playstore.aab`) almost certainly shows NO demo buttons, and
the instructions below would fail review. Fix: add `"EXPO_PUBLIC_ENABLE_DEMO_LOGIN": "true"`
to the `production` env in eas.json and ship a new build for review (consider reverting after
approval). Until then, paste nothing below.

## 1. Overview (for the form header / first instruction field)

- Cameroon Timber Hub is a B2B marketplace for Cameroon timber (buyers, suppliers, logistics, processors, carbon projects).
- Reviewers need NO credentials: use the built-in "Try a demo account" buttons on the Sign In screen.
- Demo accounts are real seeded accounts on the live production backend, reset automatically, so the data is representative.
- No password, OTP, 2FA or email verification is required for demo accounts; no account creation is needed.

## 2. Instruction sets (paste each; name <= 50 chars)

Visible labels (source: mobile app `src/i18n`):
- Welcome button: `relA.alreadyHaveAccount` = "I already have an account" (opens Sign In)
- Sign In screen header: `common.welcomeBack` = "Welcome back"; demo section heading `auth.tryADemoAccount` = "TRY A DEMO ACCOUNT"
- Demo buttons: accessibility label `core.signInAsDemo` = "Sign in as demo {label}"; visible text = persona label from server
  (`config/demo.php`): "Demo Buyer", "Demo Supplier", "Demo Logistics", "Demo Processor", "Demo Carbon Developer",
  "Demo Carbon Buyer", "Demo Non-Trading"
- Failure banner: `auth.demoSignInFailed` = "Demo sign-in failed"; busy text `auth.signingIn` = "Signing in…"

### Set 1
Name: `Buyer demo`

    No credentials needed.
    1. Open the app. On the welcome screen tap "I already have an account".
    2. On the Sign In screen scroll down to "TRY A DEMO ACCOUNT".
    3. Tap "Demo Buyer" (Requests, quotes and orders). You are signed in with no password.
    4. You land on the buyer home screen. Browse products / the marketplace.
    5. Open an order and the conversations (messages) area to see seeded requests, quotes and orders.
    6. Optional: open a product and start a request for quotation (RFQ).
    Note: wait about one minute before signing in as another demo account.

### Set 2
Name: `Supplier demo`

    No credentials needed.
    1. Open the app. Tap "I already have an account".
    2. Scroll to "TRY A DEMO ACCOUNT" and tap "Demo Supplier" (A verified exporter's panel).
    3. You land on the supplier dashboard (verified exporter company).
    4. Open Products, Orders, Quotes, the RFQ board, Documents and Gallery from the menu/workspace.
    5. Seeded leads, fleet and a routed RFQ are present.
    Note: wait about one minute before signing in as another demo account.

### Set 3
Name: `Logistics demo`

    No credentials needed.
    1. Open the app. Tap "I already have an account".
    2. Scroll to "TRY A DEMO ACCOUNT" and tap "Demo Logistics" (A fleet operator's vehicles and drivers).
    3. Open Shipments (carrier-side jobs), Fleet (vehicles and drivers) and the pending booking.

### Set 4
Name: `Processor demo`

    No credentials needed.
    1. Open the app. Tap "I already have an account".
    2. Scroll to "TRY A DEMO ACCOUNT" and tap "Demo Processor" (A sawmill with capacity and a real transformation).
    3. Open Transformation requests to see the seeded request and the sawmill capacity.

### Set 5
Name: `Carbon developer demo`

    No credentials needed.
    1. Open the app. Tap "I already have an account".
    2. Scroll to "TRY A DEMO ACCOUNT" and tap "Demo Carbon Developer" (A carbon project developer with a registered project).
    3. Open Carbon projects to see the registered project.

### "Any other instructions" field

    Sign-in is optional for browsing but the app's account features need it. No credentials are required:
    the Sign In screen shows "TRY A DEMO ACCOUNT" buttons that sign in instantly (no password, OTP, 2FA or
    email verification). Two more demo accounts are available on the same list: "Demo Carbon Buyer" and
    "Demo Non-Trading". The persona is chosen on that demo screen, not via credentials.
    Demo accounts are real seeded accounts on our production backend and reset automatically.
    The app needs an internet connection. Permission prompts (location, notifications, camera/photos)
    can be denied without losing access to any reviewed feature. No account creation is required;
    email confirmation applies only to new real accounts, never to demo accounts.
    Account deletion: Settings > "Delete account" exists (web page also at /delete-account); demo
    accounts cannot be deleted (a server-side guard is being added). If you see "Demo sign-in failed"
    (rate limit), wait one minute and retry.

## 3. Pre-submission checklist (owner: app team, on a FRESH install of the exact production build)

- [ ] Fresh install; Welcome > "I already have an account" > Sign In shows "TRY A DEMO ACCOUNT" with 7 buttons (BLOCKER above resolved).
- [ ] Persona list loads (GET /auth/demo-personas non-empty) on mobile data and wifi; no network errors.
- [ ] Each persona used in Sets 1-5 lands on a populated dashboard/home (no empty state or error).
- [ ] Carbon Buyer and Non-Trading also sign in.
- [ ] Nobody is asked for a password, OTP, 2FA or email verification.
- [ ] Denying location, notification and camera permissions still allows full navigation.
- [ ] Settings > "Delete account" is reachable; confirm the demo-account guard behaviour once shipped.
- [ ] Step labels above match the build (the screens named in Sets 2-5 such as Quotes, Documents,
      Gallery, Fleet, Transformation requests, Carbon projects were NOT verified against the app menus; adjust names to the real labels).

Known risks:
- Demo-login rate limit (`AppServiceProvider` `RateLimiter::for('demo-login')`): **6 per minute AND 30 per hour, per IP**.
  Reviewers on one IP signing into several personas quickly can hit HTTP 429 (shown as "Demo sign-in failed").
  Instructions tell them to wait a minute between personas. If reviewers report it, raise the limit or whitelist.
- `DEMO_LOGINS_ENABLED` must stay `true` on production for the whole review window (false = empty persona list, no buttons, 403).
- The persona whitelist in `config/demo.php` is fixed to the seven personas above; do not add any other persona for review.
- Demo data reset: confirm the scheduled reset keeps all 7 personas populated.

## 4. Do not

- Do NOT enter real user credentials, the owner's password, or any staff account in the form.
- Do NOT use accounts that need OTP/2FA/email verification, or that expire.
- Do NOT ask reviewers to register an account.
- Do NOT describe any staff or back-office sign-in in the pasted text: it is not part of the app review.
