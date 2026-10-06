# Email design system

Formal "letter" look on Laravel's markdown mail pipeline (theme `timber`). Components live in
`resources/views/vendor/mail/html/*.blade.php` (HTML) and `.../text/*.blade.php` (plain text); every
component exists in both. Brand constants and footer links: `App\Support\Mail\MailLinks`.

## Build an email

```php
return (new MailMessage)
    ->subject(__('Quote received'))
    ->markdown('emails.quote-received', ['quote' => $q]);   // also works in a Mailable's Content(markdown:)
```

```blade
<x-mail::message layout="notice" :subject="__('New quote on :ref', ['ref' => $ref])"
    :reason="__('You are receiving this because you posted this request.')">
{{ __('A supplier has responded.') }}

<x-mail::facts :rows="[__('Supplier') => $company, __('Volume') => $volume]" />

<x-mail::button :url="$url">{{ __('View the quote') }}</x-mail::button>
</x-mail::message>
```

Rules: always write user values with `{{ }}` (escaped, including inside component props); leave a
blank line between components and text; no 4-space indents inside the slot; no blank lines inside
one component's markup. Plain text is generated from the same view.

## `<x-mail::message>` props

| Prop | Default | Notes |
|---|---|---|
| `layout` | `notice` | `letter` (date, "Dear {name}," greeting, sign-off), `notice` (activity), `security` (lock badge, expiry line, automatic "If this wasn't you" callout, no notification-settings link) |
| `subject` | null | Rendered as the real `<h1>`. Not the email subject line (set that on the message). |
| `name` | null | letter only: greeting name (falls back to "valued member") |
| `reason` | generic | footer "why you received this" sentence |
| `preheader` | null | hidden inbox preview text |
| `settings` | `true` except security | show "Notification settings" footer link |
| `expires` | null | security only, e.g. `"60 minutes"` -> "This link expires in 60 minutes." |
| `notYou` | default text | security only: custom body of the "If this wasn't you" block |

Header (forest band, Georgia wordmark, tagline) and footer (support address, reason, Notification
settings / Privacy / Terms, company line) are added automatically.

## Components

| Component | Props | Usage |
|---|---|---|
| `x-mail::button` | `url`, `color` (`primary`\|`danger`), `align` | `<x-mail::button :url="$url">Open</x-mail::button>` bulletproof table button, one per mail |
| `x-mail::facts` | `rows` (label => value array) | `<x-mail::facts :rows="['Order' => $ref, 'Total' => $total]" />` |
| `x-mail::callout` | `title` (optional); slot is markdown | `<x-mail::callout title="Note">Text</x-mail::callout>` left-bordered box |
| `x-mail::steps` | `items`: strings or `[title, body]` pairs | `<x-mail::steps :items="[['Do A','Why'], 'Do B']" />` numbered, left-bordered |
| `x-mail::link` | `url` | `<x-mail::link :url="$u">Open in browser</x-mail::link>` secondary text link |
| `x-mail::divider` | none | `<x-mail::divider />` |
| `x-mail::panel` | none | amber left-border panel (legacy Laravel component, restyled) |
| `x-mail::subcopy` | none | muted small print, e.g. "button not working" fallback URL |

Markdown inside a slot (paragraphs, lists, bold) is inlined with the theme CSS
(`themes/timber.css`). Everything structural is inline-styled for Outlook/Gmail.

## Previewing and testing

* `php artisan mail:preview [name]` writes `storage/app/mail-previews/{name}.html|.txt` with fake data.
* Register each new email in `App\Support\Mail\MailPreviewRegistry::definitions()`; the dataset-driven
  `tests/Feature/MailDesignSystemTest.php` then checks brand header/footer, escaping, footer links,
  and the absence of the string "Laravel" in html and text.

Palette: forest `#1b3425` / button `#254f35`, sand `#fbf9f4`, border `#ebe3d2`, text `#5b554a`,
muted `#6f685b`. Body is Georgia 15px/1.7; layout max width 600px.

## Existing emails

* `WelcomeNotification` (letter), `Auth\ResetPasswordNotification` and `Auth\PasswordChangedNotification`
  (security; the latter is sent by `App\Listeners\SendPasswordChangedNotice` on `PasswordReset`).
* Notification settings link currently points at `account.index` (no dedicated settings page exists yet).
