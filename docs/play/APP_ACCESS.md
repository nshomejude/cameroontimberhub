# Play Console > App content > App access (Sign-in details)

Paste-ready text for the Cameroon Timber Hub Android app. Rule reference:
https://support.google.com/googleplay/android-developer/answer/9859455
(give ALL details for functional access; max 5 instruction sets; reviewers must not
need to create accounts; credentials must not expire).

**Decision (owner, 2026-10-06):** reviewers sign in with a NORMAL email and password on the
app's regular Sign In screen. The demo buttons are not used for review and stay hidden in the
release app. No app rebuild is needed.

**Play Console limit: every instruction text must be 500 characters or fewer.** Each text below
was counted: Set 1 = 368, Set 2 = 378, Set 3 = 311, Set 4 = 307, Set 5 = 278, "Any other
instructions" = 424 characters. Keep them as they are; if you add anything, recount.

**What to paste:** ONLY section 1. Use one Play Console instruction set per block: copy the
Name, put the email in the Username field, put the password YOU chose (section 2) in the
Password field, and paste the Instructions text. Sections 2 to 5 are internal notes for the
owner and the app team: do NOT paste them. Never put passwords in this file or anywhere in the
repository.

## 1. Instruction sets (paste each)

### Set 1
Name: `Buyer`
Username: `demo.buyer@cameroontimberhub.com`
Password: (the password you chose)
Instructions (368 characters):

    1. Open the app and tap "I already have an account".
    2. Enter the email and password above, then tap Sign in.
    3. You land on the buyer home. Browse the marketplace and open a product.
    4. Open Orders and Messages to see seeded requests, quotes and orders.
    No code, 2FA or email verification is needed. Permission prompts (location, notifications, camera) can be denied.

### Set 2
Name: `Supplier`
Username: `demo.supplier@cameroontimberhub.com`
Password: (the password you chose)
Instructions (378 characters):

    1. Open the app and tap "I already have an account".
    2. Enter the email and password above, then tap Sign in.
    3. You land on the supplier dashboard (a verified exporter company).
    4. Open Products, Orders, Quotes, the RFQ board, Documents and Gallery from the menu.
    No code, 2FA or email verification is needed. Permission prompts (location, notifications, camera) can be denied.

### Set 3
Name: `Logistics`
Username: `demo.logistics@cameroontimberhub.com`
Password: (the password you chose)
Instructions (311 characters):

    1. Open the app and tap "I already have an account".
    2. Enter the email and password above, then tap Sign in.
    3. Open Shipments (carrier jobs), Fleet (vehicles and drivers) and the pending booking.
    No code, 2FA or email verification is needed. Permission prompts (location, notifications, camera) can be denied.

### Set 4
Name: `Processor (transformer)`
Username: `demo.processor@cameroontimberhub.com`
Password: (the password you chose)
Instructions (307 characters):

    1. Open the app and tap "I already have an account".
    2. Enter the email and password above, then tap Sign in.
    3. Open Transformation requests to see the seeded request and the sawmill capacity.
    No code, 2FA or email verification is needed. Permission prompts (location, notifications, camera) can be denied.

### Set 5
Name: `Carbon developer`
Username: `demo.carbon_developer@cameroontimberhub.com`
Password: (the password you chose)
Instructions (278 characters):

    1. Open the app and tap "I already have an account".
    2. Enter the email and password above, then tap Sign in.
    3. Open Carbon projects to see the registered project.
    No code, 2FA or email verification is needed. Permission prompts (location, notifications, camera) can be denied.

### "Any other instructions" field (424 characters)

    All accounts sign in with the email and password shown on the normal Sign In screen. No one-time code, two-factor step, email verification or account creation is needed. They are real pre-filled accounts on our live backend and reset automatically. The app needs internet. Account deletion exists in Settings > Delete account (also at cameroontimberhub.com/delete-account); these review accounts are protected from deletion.

## 2. Owner: how to set the reviewer passwords (internal; never paste)

The demo accounts already exist and are populated. You choose the passwords; they never go
through me, this repository or any log. After the next deploy, run on the server (SSH):

    cd /home/timberhub/htdocs/www.cameroontimberhub.com && sudo -u timberhub php8.3 artisan play:set-reviewer-passwords buyer supplier

It asks for each password at a hidden prompt (minimum 12 characters, asked twice), sets it,
marks the email verified and makes sure two-factor is off. Add `logistics processor
carbon_developer` to the command to set those too (you can use `--same-password` for one shared
password). Then enter the same emails and passwords in the Play Console fields above.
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

## 3. Pre-submission checklist (owner / app team, on a FRESH install of the exact production build)

- [ ] The command in section 2 has been run on production (the sets use passwords you chose).
- [ ] Fresh install; Welcome > "I already have an account" > Sign In accepts each email and password; no code, 2FA or email verification step appears.
- [ ] Each account lands on a populated dashboard/home (no empty state or error).
- [ ] Denying location, notification and camera permissions still allows full navigation.
- [ ] Settings > "Delete account" is reachable; deleting a review account is refused (protection deployed).
- [ ] Step labels above match the build: the screens named in Sets 2-5 (Quotes, Documents, Gallery, Fleet, Transformation requests, Carbon projects) were NOT verified against the app menus; adjust names to the real labels, keeping each text under 500 characters.
- [ ] Do not change the passwords during the review window.

## 4. Known risks

- The normal login is rate limited and repeated wrong passwords lock the sign-in briefly. Give reviewers the exact passwords.
- Do not rotate the passwords or disable the accounts while the review is open: a failed review sign-in is a rejection reason.
- These are shared, public-facing accounts: reviewer edits are cleared by the automatic reset on each sign-in and daily at 04:10; the protections block deletion, email change, password change and enabling two-factor.
- If you later publish a new app version for another review, re-check that the passwords still work.

## 5. Do not

- Do NOT put passwords in this file, the repository, chat or email: only in Play Console and your password manager.
- Do NOT use real customer accounts, the owner's account, or any staff account in the form.
- Do NOT use accounts that need a one-time code, two-factor step or email verification, or that expire.
- Do NOT ask reviewers to register an account.
- Do NOT describe any back-office sign-in in the pasted text: it is not part of the app review.
