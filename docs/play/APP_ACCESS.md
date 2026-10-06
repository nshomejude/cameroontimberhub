# Play Console > App content > App access (Sign-in details)

Paste-ready text for the Cameroon Timber Hub Android app. Rule reference:
https://support.google.com/googleplay/android-developer/answer/9859455
(give ALL details for functional access; max 5 instruction sets; reviewers must not
need to create accounts; credentials must not expire).

**Decision (owner, 2026-10-06):** reviewers sign in with a NORMAL email and password on the
app's regular Sign In screen. The demo buttons are not used for review and stay hidden in the
release app. No app rebuild is needed.

**What to paste into Play Console:** ONLY section 1 (overview), section 2 (the five instruction
sets) and the 'Any other instructions' block. Fill the `<password>` placeholders with the
passwords YOU choose in section 3. Sections 3 to 6 are internal notes for the owner and the
app team: do NOT paste them. Never put passwords in this file or anywhere in the repository.

## 1. Overview (for the form header / first instruction field)

- Cameroon Timber Hub is a B2B marketplace for Cameroon timber (buyers, suppliers, logistics, processors, carbon projects).
- Sign in with the email and password given in each instruction set below, on the normal Sign In screen.
- The accounts are real, pre-filled accounts on the live production backend and are reset automatically, so the data is representative.
- No one-time code, two-factor step or email verification is needed for these accounts, and no account creation is required.

## 2. Instruction sets (paste each; name <= 50 chars)

Visible labels (source: mobile app `src/i18n`, to be confirmed on the build):
- Welcome screen button: "I already have an account" (opens Sign In)
- Sign In screen header: "Welcome back"
- The Sign In screen asks for an email and a password; use the Sign in button.

### Set 1
Name: `Buyer`

    1. Open the app. On the welcome screen tap "I already have an account".
    2. Email: demo.buyer@cameroontimberhub.com
       Password: <password>
       Tap Sign in.
    3. You land on the buyer home screen. Browse products and the marketplace.
    4. Open Orders and the Messages area to see seeded requests, quotes and orders.
    5. Optional: open a product and start a request for quotation (RFQ).

### Set 2
Name: `Supplier`

    1. Open the app. Tap "I already have an account".
    2. Email: demo.supplier@cameroontimberhub.com
       Password: <password>
       Tap Sign in.
    3. You land on the supplier dashboard (a verified exporter company).
    4. Open Products, Orders, Quotes, the RFQ board, Documents and Gallery from the menu.
    5. Seeded leads, fleet and requests are present.

### Set 3
Name: `Logistics`

    1. Open the app. Tap "I already have an account".
    2. Email: demo.logistics@cameroontimberhub.com
       Password: <password>
       Tap Sign in.
    3. Open Shipments (carrier jobs), Fleet (vehicles and drivers) and the pending booking.

### Set 4
Name: `Processor (transformer)`

    1. Open the app. Tap "I already have an account".
    2. Email: demo.processor@cameroontimberhub.com
       Password: <password>
       Tap Sign in.
    3. Open Transformation requests to see the seeded request and the sawmill capacity.

### Set 5
Name: `Carbon developer`

    1. Open the app. Tap "I already have an account".
    2. Email: demo.carbon_developer@cameroontimberhub.com
       Password: <password>
       Tap Sign in.
    3. Open Carbon projects to see the registered project.

### "Any other instructions" field

    Every account above signs in with the email and password shown, on the normal Sign In screen.
    No one-time code, two-factor step or email verification is needed, and no account creation
    is required. The accounts are real pre-filled accounts on our production backend and reset
    automatically. The app needs an internet connection. Permission prompts (location,
    notifications, camera/photos) can be denied without losing access to any reviewed feature.
    Account deletion exists in Settings > "Delete account" (also at
    https://www.cameroontimberhub.com/delete-account); these review accounts are protected and
    cannot be deleted or have their email or password changed.

## 3. Owner: how to set the reviewer passwords (internal; never paste)

The demo accounts already exist and are populated. You choose the passwords; they never go
through me, this repository or any log. After the next deploy, run on the server (SSH):

    cd /home/timberhub/htdocs/www.cameroontimberhub.com && sudo -u timberhub php8.3 artisan play:set-reviewer-passwords buyer supplier

It asks for each password at a hidden prompt (minimum 12 characters, asked twice), sets it,
marks the email verified and makes sure two-factor is off. Add `logistics processor
carbon_developer` to the command to set those too (you can use `--same-password` for one shared
password). Then paste the same emails and passwords into the five instruction sets above.
The passwords survive demo resets, re-seeding and demo logins. Use long random passwords and
store them in your password manager, not in a file.

Accounts used (emails are not secret):

| Set | Email | Company |
|---|---|---|
| Buyer | demo.buyer@cameroontimberhub.com | none |
| Supplier | demo.supplier@cameroontimberhub.com | Sangha Forest |
| Logistics | demo.logistics@cameroontimberhub.com | Bantu Freight |
| Processor | demo.processor@cameroontimberhub.com | Sanaga Sawmill |
| Carbon developer | demo.carbon_developer@cameroontimberhub.com | Dja Forest Carbon |

## 4. Pre-submission checklist (owner / app team, on a FRESH install of the exact production build)

- [ ] The command in section 3 has been run on production (the sets use passwords you chose).
- [ ] Fresh install; Welcome > "I already have an account" > Sign In accepts each email and password; no code, 2FA or email verification step appears.
- [ ] Each account lands on a populated dashboard/home (no empty state or error).
- [ ] Denying location, notification and camera permissions still allows full navigation.
- [ ] Settings > "Delete account" is reachable; deleting a review account is refused (protection deployed).
- [ ] Step labels above match the build: the screens named in Sets 2-5 (Quotes, Documents, Gallery, Fleet, Transformation requests, Carbon projects) were NOT verified against the app menus; adjust names to the real labels.
- [ ] Do not change the passwords during the review window.

## 5. Known risks

- The normal login is rate limited and repeated wrong passwords lock the sign-in briefly. Give reviewers the exact passwords and warn them to wait a minute after failed attempts.
- Do not rotate the passwords or disable the accounts while the review is open: a failed review sign-in is a rejection reason.
- These are shared, public-facing accounts: reviewer edits are cleared by the automatic reset on each sign-in and daily at 04:10; the protections block deletion, email change, password change and enabling two-factor.
- If you later publish a new app version for another review, re-check that the passwords still work.

## 6. Do not

- Do NOT put passwords in this file, the repository, chat or email: only in Play Console and your password manager.
- Do NOT use real customer accounts, the owner's account, or any staff account in the form.
- Do NOT use accounts that need a one-time code, two-factor step or email verification, or that expire.
- Do NOT ask reviewers to register an account.
- Do NOT describe any back-office sign-in in the pasted text: it is not part of the app review.
