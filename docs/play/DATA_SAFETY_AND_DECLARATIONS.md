# Google Play: Data safety form and App content declarations

App: Timberhub (Cameroon Timber Hub), package `com.cameroontimberhub.app`, version 4.4.0 (Expo SDK 57 / React Native 0.86), talking to the Laravel API at `https://www.cameroontimberhub.com/api/v1`.

Prepared from: backend repo (migrations, models, controllers, resources, actions, config, composer.json, PageSeeder privacy text) and the mobile repo at `mobile app/` (package.json, app.json, eas.json, google-services.json, src/services, src/components, and the built `playstore/timberhub-4.4.0-playstore.aab` manifest, read directly).

Confidence labels: **CC** = Confirmed in code or in the built AAB manifest. **INF** = Inferred from code, not directly provable. **OWN** = Needs owner or app-team confirmation.

How to use: paste the answers in section 1 and 3. Read section 4 (risks) first: several items change what you should answer or what the privacy page must say.

---

## 0. Facts established (evidence base)

**Mobile SDK inventory (package.json, exact):** `expo` ~57.0.26, `expo-notifications`, `expo-location`, `expo-image-picker`, `expo-document-picker`, `expo-updates`, `expo-device`, `expo-network`, `expo-secure-store`, `expo-file-system`, `expo-sharing`, `expo-clipboard`, `expo-constants`, `expo-localization`, `expo-haptics`, `expo-image`, `expo-linking`, `expo-router`, `expo-font`, `expo-splash-screen`, `expo-status-bar`, `@react-native-async-storage/async-storage`, `react-native-qrcode-svg`, `react-native-reanimated`, `react-native-svg`, `react-native-screens`, `react-native-safe-area-context`, `react-native-worklets`, `zustand`, `lucide-react-native`, `@expo-google-fonts/{fraunces,inter}`.
- **No analytics, crash-reporting, ads, attribution or social SDK.** Searched package.json and src/ for sentry, firebase (analytics), crashlytics, admob, amplitude, mixpanel, facebook, advertising: no hits except the word "analytics" in a feature label and a comment about FCM in `src/services/push.ts`. CC.
- **Firebase is present only as the FCM push transport** pulled in by `expo-notifications` plus `google-services.json` (project `africa-timber`). The built AAB manifest contains `FirebaseMessagingService`, `FirebaseInstanceIdReceiver`, Firebase Installations and Datatransport registrars, `FirebaseInitProvider`. It does NOT contain Firebase Analytics, Crashlytics or `AD_ID`. CC (AAB manifest).
- **Expo Updates (OTA) is enabled**: `app.json` `updates.url=https://u.expo.dev/...`, `checkAutomatically: ON_LOAD`, `runtimeVersion.policy=fingerprint`; app checks on launch (`src/components/UpdatePrompt.tsx`) and from Settings. CC.
- **Expo push service**: backend sends pushes via `https://exp.host/--/api/v2/push/send` (`app/Notifications/Channels/ExpoPushChannel.php`) with title, body, `screen`, `reference`, `notification_id`. CC.

**Permissions actually in the shipped AAB manifest** (`base/manifest/AndroidManifest.xml`, grep of `android.permission.*`): `ACCESS_COARSE_LOCATION`, `CAMERA`, `POST_NOTIFICATIONS`, `INTERNET`, `ACCESS_NETWORK_STATE`, `ACCESS_WIFI_STATE`, `VIBRATE`, `WAKE_LOCK`, `RECEIVE_BOOT_COMPLETED`, `USE_BIOMETRIC`, `USE_FINGERPRINT`, `READ_APP_BADGE`, `SYSTEM_ALERT_WINDOW`, `DUMP`, `BIND_JOB_SERVICE`, plus launcher-badge permissions and `com.google.android.finsky.permission.BIND_GET_INSTALL_REFERRER_SERVICE`. Absent: `ACCESS_FINE_LOCATION`, `READ_MEDIA_IMAGES`, `READ_MEDIA_VIDEO`, `READ_EXTERNAL_STORAGE`, `WRITE_EXTERNAL_STORAGE`, `RECORD_AUDIO`, `ACCESS_BACKGROUND_LOCATION`, `FOREGROUND_SERVICE*`, `AD_ID`. CC. (`app.json` `blockedPermissions` enforces the removals.) Note `CAMERA` is added by the expo-image-picker plugin, not listed in `app.json` `permissions`.

**On-device storage:** auth access token, refresh token, subject id and identity JSON in `expo-secure-store` (`src/services/auth.ts`; Keystore-backed, `configureAndroidBackup: true`). AsyncStorage: locale, RFQ draft (`rfq-draft.ts`), recent RFQ suggestions, supplier order drafts, offline write queue `cth.offline.queue.v3` (`src/state/offline.ts`; holds queued checkpoint request bodies, including optional latitude/longitude, until sent or discarded on logout). CC.

**Where the app sends data:** only to `EXPO_PUBLIC_API_BASE_URL` (default `https://www.cameroontimberhub.com/api/v1`, `eas.json` all profiles) and, via the Android/Google/Expo SDKs, to Expo (push token registration, `u.expo.dev` updates) and Google FCM. Outbound links the user taps open externally and send nothing from the app: `wa.me/...` (WhatsApp), `https://www.google.com/maps/dir/?api=1&destination=...` (Android directions, includes target coordinates of a seller), `geo:` intents. CC (grep of http(s) in src/app).

**Payments:** the app has no card, bank, mobile-money, Stripe or PayPal fields or SDK. Subscription screens are read-only and say "Manage your plan on the web" (i18n key in `src/i18n/extra/launch.ts`). The only payment-adjacent in-app input is the supplier "Record payment" form (amount plus a free-text "Payment method" with placeholder "e.g. bank transfer, mobile money"). Backend: `payments` table (company_id, plan_id, provider, provider_reference, amount, currency, status, metadata), MTN/Orange/Stripe/PayPal config in `config/payments.php`, executed on the web. CC.

---

## 1. DATA SAFETY

### 1.0 Top-level questions

| Question | Answer | Evidence / confidence |
|---|---|---|
| Does the app collect or share any of the required user data types? | **Yes** | See table. CC |
| Is all of the user data collected by your app encrypted in transit? | **Yes** | API base URL is https in `eas.json`/`files.ts`; server sends HSTS on HTTPS (`app/Http/Middleware/SecurityHeaders.php`); no cleartext allowance configured in `app.json`. HTTP-to-HTTPS redirect at the web server is not in this repo: OWN (confirm nginx/Hostinger forces 443). Push goes over TLS to exp.host/FCM. |
| Do you provide a way for users to request that their data is deleted? | **Yes** | In-app Settings > Delete account (`SettingsScreen.tsx` -> `DELETE /api/v1/auth/me`); web `https://www.cameroontimberhub.com/delete-account` (`routes/web.php:318`, `DeleteAccountInfoController`). CC |
| Data deletion URL | `https://www.cameroontimberhub.com/delete-account` | CC (page is public; confirm it also states what is retained, see 2.2) |
| Committed to Play Families Policy | **No** | Adults only. |
| Independent security review | **No** | No evidence of one. OWN |

### 1.1 Summary table (what to select in Play Console)

Legend: Coll = collected; Shared = shared per Play definition; Req = Required (user cannot turn off) or Optional; Eph = processed ephemerally. Purposes: AF app functionality, AM account management, FPS fraud prevention/security/compliance, DC developer communications, AN analytics, AD advertising, PZ personalization.

| Play type / sub-type | Coll | Shared | Req/Opt | Purposes | Eph | Conf |
|---|---|---|---|---|---|---|
| **Location > Approximate location** | Yes | **Yes (conservative, see 1.3)** | Optional | AF | No | CC |
| Location > Precise location | **No** | No | n/a | n/a | n/a | CC (no FINE perm; see risk R2) |
| **Personal info > Name** | Yes | No | Required | AF, AM | No | CC |
| **Personal info > Email address** | Yes | No | Required | AF, AM, DC, FPS | No | CC |
| **Personal info > User IDs** | Yes | No | Required | AF, AM, FPS | No | CC |
| **Personal info > Address** | Yes | No | Optional | AF | No | CC (company address, see 1.2) |
| **Personal info > Phone number** | Yes | No | Optional | AF, AM | No | CC |
| Personal info > Race and ethnicity | No | n/a | n/a | n/a | n/a | CC (no such field) |
| Personal info > Political or religious beliefs | No | n/a | n/a | n/a | n/a | CC |
| Personal info > Sexual orientation | No | n/a | n/a | n/a | n/a | CC |
| **Personal info > Other info** | Yes | No | Optional | AF, AM | No | CC (job title, country, timezone, bio, locale, company reg. and tax numbers) |
| Financial info > User payment info | **No** | n/a | n/a | n/a | n/a | CC for the app; INF for the free-text "payment method" field (see 1.2) |
| **Financial info > Purchase history** | Yes | No | Required for trading | AF | No | CC |
| Financial info > Credit score | No | n/a | n/a | n/a | n/a | CC |
| **Financial info > Other financial info** | Yes | No | Required for trading | AF, FPS | No | INF (recorded payment amounts, invoices, subscription plan) |
| Health and fitness (health, fitness) | No | n/a | n/a | n/a | n/a | CC |
| Messages > Emails | No | n/a | n/a | n/a | n/a | CC (app reads no mail; outbound platform email is not user mail) |
| Messages > SMS or MMS | No | n/a | n/a | n/a | n/a | CC (no SMS permission) |
| **Messages > Other in-app messages** | Yes | No | Required to use chat | AF | No | CC |
| **Photos and videos > Photos** | Yes | No | Optional | AF | No | CC |
| Photos and videos > Videos | No | n/a | n/a | n/a | n/a | CC |
| Audio files (voice, music, other) | No | n/a | n/a | n/a | n/a | CC (RECORD_AUDIO blocked) |
| **Files and docs** | Yes | No | Optional (required to get verified) | AF, FPS | No | CC |
| Calendar | No | n/a | n/a | n/a | n/a | CC |
| Contacts | No | n/a | n/a | n/a | n/a | CC (no contacts perm or module) |
| App activity > App interactions | No (see note) | n/a | n/a | n/a | n/a | INF: no client analytics; see 1.2 |
| App activity > In-app search history | **No** | n/a | n/a | n/a | n/a | INF (search text is sent to the server to run the query; not stored by code found; see 1.2) |
| App activity > Installed apps | No | n/a | n/a | n/a | n/a | CC |
| **App activity > Other user-generated content** | Yes | No | Optional | AF | No | CC |
| **App activity > Other actions** | Yes | No | Optional | AF, FPS | No | CC (favorites, follows, reports, blocks, consents, notification prefs) |
| Web browsing | No | n/a | n/a | n/a | n/a | CC |
| App info and performance > Crash logs | **No** | n/a | n/a | n/a | n/a | CC for the app (no crash SDK); see R7 |
| App info and performance > Diagnostics | No | n/a | n/a | n/a | n/a | INF; OWN to confirm server logging (R7) |
| App info and performance > Other | No | n/a | n/a | n/a | n/a | CC |
| **Device or other IDs** | Yes | No | Required (push optional) | AF, FPS, DC | No | CC |

Select under the data-types screen, for each "Yes" row, the purposes above. Do NOT tick Analytics, Advertising or marketing, or Personalization anywhere: no code does these. (INF/OWN: if the owner uses OTA or email for product announcements to users, "Developer communications" is already ticked for email.)

### 1.2 Details per data type (evidence)

**Name, email, phone, job title, country, timezone, bio, avatar** (user account)
- `users` table: name, email, password hash, phone (`2026_09_24_140000`), locale, job_title, country (char 2), timezone, bio, pending_email (`2026_10_06_110000`), avatar_path (`2026_10_06_100000`), terms_accepted_at, terms_version, two-factor secret columns, login tracking columns (`2026_09_04_170000`). Exposed via `GET/PATCH /api/v1/auth/me`; app: `src/services/live-account.ts`. CC.
- Name, email, phone are Required (email, name) / Optional (phone, per README and form validation OWN for phone). Job title, country, timezone, bio, avatar optional. Declared as Name, Email, Phone, User IDs, Other info (job title, country, timezone, bio, locale), Photos (avatar).
- Purposes: AF and AM (sign-in, profile). Email also DC (verification, transactional) and FPS (login anomaly).
- Not ephemeral: stored in Postgres.

**Company profile, KYC/legal documents, registration numbers**
- `companies`: registration_number, tax_id, address_line, latitude, longitude, etc. (`2026_06_22_100120`); `company_contacts`; `company_gallery`. `company_documents`: original_filename, storage_path, mime_type, file_size, checksum, status, visibility (default private), issue/expiry dates, review notes, uploaded_by (`2026_06_22_110020`). Upload via `src/services/files.ts` -> multipart `POST /company/documents`. Private disk, token-protected download. CC.
- Declared as: Address (company address), Other info (registration and tax numbers), Files and docs. These are business data of a legal entity, but the user (a natural person) enters them in the app; declare them, do not skip.
- Company public profile (name, location, badges) is shown to other users: see 1.3.
- AI note: uploaded company and order documents are dispatched to an AI extraction job (`CompanyDocumentObserver` -> `ExtractDocumentFieldsJob` -> `DocumentExtractionService`) that sends up to 12,000 characters of extracted text to Anthropic (`app/Services/Ai/ClaudeProvider.php`, `https://api.anthropic.com/v1/messages`) when an AI key is configured (stored encrypted in `ai_settings`). Anthropic acts as a service provider (not Play "sharing") ONLY if it is used for the owner's purposes under commercial terms. Privacy page does not mention AI processing: see R5. OWN whether a live key is set.

**Messages**
- `messages` (conversation_id, sender_user_id, sender_company_id, type, body, payload jsonb, related record, reply_to) (`2026_08_18_130030`). Chat carries text and links to records (products, quotes, orders via `ConversationAttachablesController`), not file attachments as far as the schema shows (INF; OWN confirm no file upload in chat). Declared as "Other in-app messages". Required for chat; message bodies are visible to the other conversation party (1.3). Deleted accounts keep messages shown as "Deleted user".

**Orders, quotes, RFQs (purchase history) and payment records**
- `rfqs` (buyer_name, buyer_company, buyer_email, buyer_phone, destination, incoterm, target_amount, deadline, notes), `quotes`, `orders` (reference, supplier_name, currency, total_amount, payment_status, awarded/cancelled dates), `receipts`, `payments`; all in `ExportAccountData.php`. CC.
- Declared as Purchase history (orders/quotes) and Other financial info (amounts, payment status, recorded payments, invoices, subscription plan).
- User payment info: answer **No**. The app has no field for card number, bank account or mobile-money number, no payment SDK; MTN MoMo, Orange Money, Stripe and PayPal run on the website (`config/payments.php`). Caveat (INF): the supplier "Record payment" method field is free text; if a supplier typed an account number the app would transmit it, but nothing prompts for it. Recommend leaving No and adding a form hint "do not enter card or account numbers" (R9).

**Location** (see also 1.3 and 3.3)
- Permission: only `ACCESS_COARSE_LOCATION` in manifest; foreground only, requested on tap of "Use my location" (`src/services/location.ts`: `requestForegroundPermissionsAsync`, `getCurrentPositionAsync(Balanced)`). CC. With coarse permission only, Android delivers an approximate fix (about 3 km), so the data type is **Approximate location**.
- Use 1, "Sellers near me" (`NearbySellers.tsx`, `NetworkScreens.tsx` -> `GET /api/v1/nearby?lat&lng&radius`): `NearbyController` computes haversine distance in SQL and returns sellers; coordinates are not written to a table or activity log by that code. CC for code; web-server access logs record the query string: OWN (retention). So "ephemeral = Yes" is NOT safe to assert; answer No.
- Use 2, shipment checkpoint (`LiveShipmentScreens.tsx` "Use my location" -> `POST /supplier/shipments/{id}/checkpoints` with latitude, longitude): stored permanently in `checkpoint_updates.latitude/longitude decimal(10,7)` (`2026_08_29_150010`), optional, only when the user taps the button. Also temporarily in the offline queue on device when offline. CC.
- The app also reverse-geocodes the fix to prefill a region name (`Location.reverseGeocodeAsync`). On Android this uses the platform Geocoder (Google Play services); coordinates leave the device to Google through the OS, not through developer code. INF: not counted as the developer collecting or sharing it, but mention in the privacy page (R6). OWN/confirm with Google policy.
- Not collected: precise location, background location, location history.

**Photos and videos**
- Profile photo (`ProfileAvatar.tsx`, `expo-image-picker` camera or library; server `users.avatar_path`, public disk), product/gallery photos (`company_gallery`, product images via `SupplierProductImageController`), dispute evidence files (`dispute_evidence`, PDF/JPEG/PNG/WebP up to 15 MB), shipment checkpoint proof photo (`checkpoint_updates.photo_path`, private local disk, max 5 MB), delivery-proof photos/PDFs on orders. CC.
- Selection uses the Android system photo picker; no READ_MEDIA permission. Camera permission requested when user chooses "take photo". Videos: not collected.

**Files and docs**: `expo-document-picker` (PDF/JPG/PNG, max 10 MB) in `files.ts`: company documents, order documents (commercial invoice, packing list, bill of lading, certificates), dispute evidence. Also downloads (token-protected) cached to device cache and opened via share sheet. CC.

**Device push tokens and device IDs**
- On sign-in, if the user grants notifications, `registerForPush` gets an Expo push token and POSTs `{expo_push_token, platform, device_name: Device.modelName}` to the API (`push.ts`, `DeviceTokenController`, `device_tokens` table: user_id, expo_push_token unique, platform, device_name, last_seen_at). Unregistered on sign-out; deleted on account deletion. CC.
- Third parties: **Expo (Expo Application Services)** receives the token and each push payload (title, body, screen, reference, notification id) to relay; **Google FCM** delivers it to the device and the Firebase Installations SDK creates a Firebase installation ID on the device. Both act as service providers/processors on the owner's behalf (they relay for you; Expo's own terms say it does not use for its own purposes: OWN to check Expo's DPA). Per Play definitions this is not "sharing", but it is collection of "Device or other IDs". Push title/body contain business content (e.g. message received text?): check `MessageReceivedNotification` whether the message body is placed in push (R8). OWN.
- Advertising ID: not collected, no `AD_ID` permission in AAB. CC. No Android ID, IMEI or MAC collected by app code. INF.

**IP address, user agent, security logging (server-side)**
- `users.last_login_ip`, `last_login_user_agent`, `last_login_at`, `known_login_ips` jsonb (rolling list), written by `DetectLoginAnomaly` listener; cleared on account deletion. `fraud_signals` (subject, signal_type, severity, details jsonb, status, reviewed_by) raised by `FraudDetectionService`; `risk_assessments` (`2026_09_04_100020`) reviewable by admins only, never auto-blocks. `document_access_logs`: company_document_id, user_id, action (view/download/signed_url_issued), `ip_address`, `user_agent`, created_at (append-only; user_id nulled on user delete, rows kept). `activity_log` (Spatie) records admin and system actions, including `account_deleted`. `api_key_usage_dailies` records request_count per personal access token per day (no content). CC. Rate limiters key on IP (in-memory/cache). CC.
- Declared under **Device or other IDs** (IP, device model, push token) with purpose FPS plus AF. Not analytics, not advertising. Required (login IP logged for every sign-in).
- Server-side error logging (`errors` channel, e.g. ExpoPushChannel logs user_id and status). Extent unknown: R7 / OWN.

**Search queries**: `GET /search/suggest` (`SearchSuggestController`) only builds suggestions and a search URL; no search-log table or model found in `app/` or migrations. Recent RFQ searches are local to the device (AsyncStorage `RfqSuggest.tsx`). Answer In-app search history: No (INF; OWN confirm no saved-search feature stores queries server-side: a "saved_searches" plan feature label exists in `GrowthScreens.tsx`, no table found).

**App interactions / other actions**: no client analytics. Server stores favorites, follows, notification preferences, notification read state, consents (`consents` table with granted/revoked timestamps), content reports and user blocks (`content_reports.snapshot`, `user_blocks`). Declared as Other actions (and Other user-generated content for reports, reviews, bio, listings, dispute text). CC.

**Crash logs and diagnostics**: no client crash reporter. Expo Updates sends the runtime version and platform to `u.expo.dev` to fetch updates: this is update-delivery metadata, not diagnostics data you collect (INF; OWN decide). Answer No for crash logs and diagnostics.

### 1.3 "Sharing" and user-to-user display

Play's definition: "sharing" is transferring user data to a **third party**. Not counted as sharing: (a) transfer to a service provider processing on your behalf, (b) transfers the user directs through a user-initiated action they reasonably expect, (c) legal requirements, (d) anonymized data. Google's guidance treats an app that exists to let users send content to each other (chat, posting a listing) as the app's core function: content a user sends to another user at their direction is not "sharing" with a third party. INF (based on Play Data Safety help; confirm the current wording in Play Console help before final submit).

Applied here:
- Service providers acting on your behalf (NOT sharing): Expo (push relay, OTA), Google FCM, Anthropic (AI document extraction, if enabled), hosting/email delivery provider (OWN: names not in repo; `config/mail.php` default mailer is env-driven, supported drivers smtp/postmark/resend/ses).
- User-to-user within the marketplace: RFQ contact details to routed suppliers (`rfq_company`, recorded as consent), chat messages, company profile/listings/location of company, reviews. This is user-directed core functionality, so Shared = **No**. The privacy policy must keep saying this (section 3 of privacy text does).
- **Shipment checkpoint coordinates are the exception to flag.** Code facts: `SupplierShipmentResource::checkpoint` returns raw `latitude`/`longitude` to authorised shipment parties through the supplier endpoints: members of the order's supplier company and members of the assigned carrier company (`ShipmentService::visibleTo`). The buyer app endpoint (`ShipmentTrackingResource`) and the public `/track/{token}` page deliberately NEVER return raw coordinates; buyers see only the typed location text and status (the app pre-fills that text with a region name when the user taps Use my location). So precise-looking coordinates (stored at 7 decimals, but approximate in accuracy) go to a different company (the carrier or supplier) on user action, and are retained.
- **Recommendation (conservative):** declare Approximate location **Shared = Yes**, purpose App functionality, with the in-app disclosure that already exists on the button ("Use my location", user-initiated). Rationale: it is stored and visible to another legal entity. The defensible alternative is No under the user-initiated exemption; choose Yes if unsure, because over-disclosure cannot cause a rejection while under-disclosure can. Do NOT mark any other type as shared.
- Suggested wording for the Play "describe" field if asked: "Location is only read when you tap 'Use my location'. For nearby sellers it is used to rank results. When recording a shipment checkpoint it is saved with that checkpoint and visible to the supplier and carrier on that shipment."

### 1.4 Required vs optional (Play wording)
- Collection is **required** for: name, email, user ID, device/IP security data, purchase history and other financial info (to trade), messages (to chat).
- **Optional** (user can choose to use the app without): approximate location, phone, photos, files and docs (needed only to get verified or attach evidence), address/other info beyond the minimum, push token (user can deny notifications).
- Account registration itself is required to use almost all features. No guest checkout of data.

---

## 2. SECURITY PRACTICES AND DELETION

### 2.1 Answers
- Encrypted in transit: **Yes** (CC for app and push; web-server redirect OWN).
- Users can request deletion: **Yes**, in app and at URL above.
- Families policy: **No**. Independent security review: **No**.
- Other protections in code worth knowing (not asked on the form): bearer tokens in Keystore-backed SecureStore, 2FA (TOTP) for accounts, re-authentication with password (plus 2FA code) for account deletion, private disk for KYC documents, HSTS and CSP headers.

### 2.2 Deleted vs retained on account deletion (`app/Actions/Account/DeleteAccount.php`, `DELETE /api/v1/auth/me` and web `POST /account/delete`; needs current password and 2FA code if enabled)

**Deleted or cleared:** Sanctum tokens, device tokens (`device_tokens`), in-app notifications and notification preferences, favorites, follows, roles, web sessions; avatar file (deleted from public disk); `users.name` replaced by "Deleted user"; email replaced by `deleted-{id}@deleted.invalid`; phone, avatar_path, 2FA secret and recovery codes, `last_login_ip`, `last_login_user_agent`, `known_login_ips` set to null; password randomised; company membership detached.
**Retained (anonymised link to the user row):** orders, quotes, RFQs, invoices/receipts, payments and disputes (financial and legal records); messages, which the counterparties keep and which show "Deleted user"; the company record and its documents/products when others remain (a sole-member company is archived with its products, not deleted); `document_access_logs` rows (user_id nulled by FK, ip/user_agent kept); `activity_log` entries (including an `account_deleted` entry with detached/archived company ids); fraud signals and risk assessments already raised; consents history.
**Not cleared by the code reviewed (R4):** `users.job_title`, `bio`, `country`, `timezone`, `locale`, `pending_email`, `terms_*` (they are not in the anonymisation list). RFQ rows keep `buyer_name/buyer_company/buyer_email/buyer_phone` copied at submission, and `checkpoint_updates` keep recorded_by (FK) and coordinates.
**Blocked:** staff accounts (403); sole owner with open orders/disputes/active subscription (409 `resolve_open_obligations_first`); sole owner of a company with other members (409 `transfer_ownership_first`).
Suggested text for Play "data retention" explanation: "When you delete your account we remove your sign-in, name, email, phone, profile photo, device tokens, notifications and preferences. Orders, invoices, payments, disputes and messages exchanged with other businesses are kept, linked to an anonymised account, because they are legal and financial records and the other party keeps their copy."

---

## 3. OTHER APP CONTENT DECLARATIONS

| Declaration | Recommended answer | Evidence | Conf |
|---|---|---|---|
| Privacy policy URL | `https://www.cameroontimberhub.com/privacy` | `PageSeeder.php` slug `privacy`; CMS-managed, so the live text may differ from the seeder: it must match this document (R5) | CC for URL; OWN for live text |
| Ads | **No ads** | No ad SDK in package.json or AAB; no AD_ID permission | CC |
| Advertising ID | **Not used** ("No" to "Does your app use advertising ID") | No `AD_ID`, no ad/analytics SDK; AAB manifest | CC |
| App access | Restricted; supply reviewer credentials | `docs/play/` access doc, `mobile app/APP_ACCESS.md` | OWN |
| Target audience | **18 and over only**; not designed for children | B2B marketplace; terms acceptance on signup | CC |
| Appeals to children | No | | CC |
| News app | **No** | | CC |
| COVID-19 contact tracing/status | **No** | | CC |
| Government app | **No** | | CC |
| Health apps / health features | **No** (no health data, no Health Connect) | | CC |
| Financial features | See 3.1 | | |
| Data safety | Section 1 | | |
| Account deletion | URL `https://www.cameroontimberhub.com/delete-account`; in-app path Settings > Delete account (password required) | CC | CC |
| Photos and videos permissions declaration | **Not required**: manifest has no READ_MEDIA_IMAGES/VIDEO or storage permissions; image selection uses the system photo picker | AAB manifest | CC |
| Location permission declaration | Foreground only; approximate only (see 3.3) | | CC |
| Exact alarms, full-screen intent, SMS/call log, VPN, accessibility, all-files access, background location | Not used / not declared | AAB manifest | CC |
| Content rating (consistent with chat summary) | User-generated content: **Yes**; users can interact: **Yes**; shares user location: **Yes** (narrow: only on user action, "Use my location"); digital goods purchases: **No**; violence/sex/gambling/drugs: No; unrestricted web access: No | Keep identical in IARC questionnaire | OWN (matches earlier chat answers) |

### 3.1 Financial features declaration
Select none of the specialised categories (personal loans, banking, trading, crypto, insurance, cash advance). The app does not lend, hold funds, execute trades, or move money. It records and displays trade payments between businesses: suppliers record payment amounts/status against an order, buyers see receipts and invoices; actual MTN MoMo/Orange Money/Stripe/PayPal payments happen on the website, not in the app. If the form has "Other / none of the above", choose that; if an "App provides financial services" question is unavoidable, answer: "No. The app displays and records payments made between businesses on an external website; it does not process, hold, or transfer money." CC for code facts (`payments` table, `config/payments.php`, no payment code in the app). See R3 on subscriptions.

### 3.2 Notifications permission (POST_NOTIFICATIONS)
Not a restricted/sensitive declaration; no form. Runtime ask in `push.ts` only after sign-in on a physical device. Justification if asked: "To alert users to new messages, quote responses, order and shipment status changes and dispute replies." Notification content is generated server-side by `MessageReceivedNotification`, `QuoteReceivedNotification`, `OrderStatusChangedNotification`, `DisputeReplyNotification`, `CompanyVerifiedNotification`, honoring per-user `notification_preferences`.

### 3.3 Location permission (ACCESS_COARSE_LOCATION)
- Declared: coarse only, foreground only (`isAndroidBackgroundLocationEnabled: false`), fine blocked in `app.json` and confirmed absent in the AAB. Recommendation: **keep coarse only**; this is already the minimum.
- Justification text to paste: "Timberhub uses your approximate location only while the app is open and only after you tap 'Use my location'. It is used to list the sawmills, processors and suppliers nearest to you and, if you choose, to add your approximate position to a shipment checkpoint. It is not collected in the background and not used for advertising."
- Prominent in-app disclosure: the button label and the system dialog, plus permission string `locationWhenInUsePermission`. Play does not require a separate foreground-location declaration form for foreground approximate location.

### 3.4 Camera (CAMERA)
Added by expo-image-picker; used only when the user taps Take photo for a profile picture, product photos, delivery proof, documents (`ProfileAvatar.tsx`, `live-shipments.ts` `pickCheckpointPhoto`). Not a restricted permission; no form. Text: "To photograph products, delivery proof, documents and your profile photo when you choose to." Camera is not a hardware requirement: confirm `uses-feature camera required=false` so the app installs on devices without cameras (INF; the expo-image-picker plugin does not set `required`; check AAB for `android.hardware.camera`: OWN).

### 3.5 Other permissions that may raise review questions (all from libraries)
- `SYSTEM_ALERT_WINDOW`, `DUMP`: present in the AAB manifest although the app does not use overlays or dump. `SYSTEM_ALERT_WINDOW` is normally debug/dev-client only: check the production build config (R10). Not a Play declaration form, but it can trigger a policy warning and look suspicious to users. Recommend adding both to `blockedPermissions`.
- `USE_BIOMETRIC`, `USE_FINGERPRINT`: from expo-secure-store; no app code uses biometrics (`requireAuthentication` not used). Harmless, optional to block.
- `RECEIVE_BOOT_COMPLETED`, `WAKE_LOCK`, `VIBRATE`, badge permissions: expo-notifications. Normal.
- `com.google.android.finsky.permission.BIND_GET_INSTALL_REFERRER_SERVICE`: the install referrer client from a library (Expo Updates/Play services). INF; Play lists the install referrer API as an install-attribution source: no data is sent by app code. OWN to verify no attribution is configured.

---

## 4. RISK LIST (contradictions and fixes)

R1. **Shipment location is shared with another company and stored, while earlier summary said "stored and shown to shipment parties".** Raw coordinates are returned only to the supplier and carrier sides, never to buyers or the public tracking page (comment in `ShipmentTrackingResource`). Fix: answer Approximate location Shared = Yes (1.3); keep the code rule that buyers never see raw coordinates; privacy page must say so.

R2. **Coordinates stored at 7-decimal precision while only approximate permission is held.** If a future build adds FINE, or if the OS gives a fine fix, stored data would be precise. Today the AAB has COARSE only, so Android returns approximate fixes. Fix (hard guarantee): round to 2 decimals (about 1 km) in `location.ts` before sending and validate `round(...,2)` server-side in `SupplierShipmentController::storeCheckpoint`; keep FINE in `blockedPermissions` permanently.

R3. **Subscriptions managed on the web but reflected in the app.** In-app text "Manage your plan on the web. Plans, billing and invoices are managed on the website" and plan features (buyer leads) unlock in-app. Play's payments policy covers digital features unlocked in the app; steering users to an external site to buy is a known review risk. Mitigation: state in the Play listing and reviewer notes that the subscription is a B2B service sold and invoiced offline/on the web; keep the app read-only; avoid in-app prices, "upgrade" buttons and links to the pricing/checkout page (the i18n string "Upgrade on the site to receive them" is borderline: reword). OWN decision.

R4. **Account deletion leaves some personal columns and copied contact data.** `DeleteAccount` does not null `users.job_title`, `bio`, `country`, `timezone`, `locale`, `pending_email`, nor RFQ `buyer_*` copies. Play requires that data tied to the account is deleted unless disclosed as retained. Fix: add these to the anonymisation list (and the pending-email column), anonymise `buyer_name/buyer_email/buyer_phone` on the user's RFQs (or disclose), and state retained categories on `/delete-account`.

R5. **Privacy policy (CMS) does not match this form.** Seeder text omits: approximate location and checkpoint coordinates; push tokens and device model; Expo and Google FCM; Expo OTA updates; AI document extraction by Anthropic; IP/user-agent in `document_access_logs` and login history; shipment photos; account deletion link names the in-app path only partially. It names "analytics cookies" while the app has none. Fix: update the CMS privacy page (section 1 add device/location data; section 9 list Expo, Google/Firebase Cloud Messaging, AI provider, email host; section 7 link `/delete-account`; add "no ads, no advertising ID"). Play compares the form against the policy.

R6. **Reverse geocoding on Android via system Geocoder.** Coordinates go to Google through the OS to name the region. Not developer code, but not disclosed. Fix: mention in privacy page, or drop reverse geocode and let the user type the location (the field already exists).

R7. **Server logs and diagnostics unknown.** Laravel `errors` channel logs include `user_id`; web-server access logs include client IP and the nearby query string (lat,lng). Retention not in repo. If logs are kept more than a short operational window, consider declaring Diagnostics (Other) or at least shorten retention (config `LOG_DAILY_DAYS` default 14) and strip lat/lng from access logs. OWN.

R8. **Push content (confirmed).** `MessageReceivedNotification::toArray` puts the first 140 characters of the chat message in the push `body` (line 101), so message text transits Expo and Google FCM. Fix: use a generic body ("New message from X") or disclose it in the privacy page. Other notification classes not reviewed line by line.

R9. **Free-text payment method field** could receive account numbers. Add a hint and server max length; keep the "No payment info" answer.

R10. **Unneeded manifest permissions** `SYSTEM_ALERT_WINDOW`, `DUMP` (and optionally `USE_BIOMETRIC`, `USE_FINGERPRINT`) in the release AAB. Fix: add to `blockedPermissions` in `app.json` and rebuild.

R11. **OTA updates (expo-updates, `checkAutomatically: ON_LOAD`)** can change app behaviour after review. Play requires OTA changes to stay within policy and the declared Data safety. Fix: do not ship OTA updates that add new data collection or permissions; any such change needs a new store release and an updated form. `runtimeVersion` fingerprint policy already ties OTA to the same native build.

R12. **Earlier README Data safety table (`mobile app/playstore/README.md`) is incomplete**: it omits Device or other IDs (push token, device model, IP), Purchase history, Other financial info, Other actions, and says Shared = None for location. Replace it with section 1 of this document.

R13. **AI document extraction sends document text to Anthropic** (see 1.2) only when a key is set. Without disclosure, a regulator or reviewer may treat it as unlisted sharing. Fix: disclose in privacy page; keep out-of-scope for Play "sharing" only if Anthropic acts as processor under commercial terms with no training use. OWN.

R14. **Data minimisation risk of "Required" on IP/UA logging**: login and document-access IPs are required to use the app; confirm users are told (privacy page "Technical data" item does cover IP and device type).

---

## 5. QUESTIONS FOR THE OWNER / APP TEAM

1. Does the web server redirect all HTTP to HTTPS (Hostinger/nginx config)? Is HSTS live on the apex and `www`?
2. Which email delivery provider and hosting provider are used in production (names go in the privacy page)? Is any other third-party service used (SMS, WhatsApp API, geocoding, S3)? `config/services.php` lists Postmark, Resend, SES, Slack: which are live?
3. Is an Anthropic API key configured in production (`ai_settings`)? If yes, is document extraction on for all company and order documents?
4. Is `MessageReceivedNotification` (and the others) putting message text or amounts in the push body?
5. How long are web-server access logs and `storage/logs` kept, and do access logs record query strings (nearby lat/lng)?
6. Do any releases or planned releases include Sentry/Crashlytics/analytics? (The answer "No" depends on it.)
7. Does the chat allow file attachments? (Schema suggests only linked records and text.)
8. Is there a server-side saved-searches feature that stores query text?
9. Will you accept the conservative answer "Approximate location: Shared = Yes", or prefer No under the user-initiated exemption? (Recommended: Yes.)
10. Is `CAMERA` marked `required=false` in the manifest, and are `SYSTEM_ALERT_WINDOW`/`DUMP` in the release build because of a plugin or a debug flag?
11. Does Expo's DPA/terms confirm it does not use push tokens or payloads for its own purposes (needed to treat it as a service provider)?
12. Who is the contact for deletion requests and the legal entity name to put on the Play listing and privacy page?
13. Subscriptions: will you keep them read-only in the app (R3), and are any plan prices or upgrade links shown in the app?
14. Should the shipment checkpoint coordinates be rounded to 2 decimals (R2) before the next release?
