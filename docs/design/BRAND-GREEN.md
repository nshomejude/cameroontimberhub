# Brand green

The platform has one green: the footer green, **#21362b**. It is clean and mature rather than loud. Buttons, headers, links, badges, emails, PDFs, icons and the footer all use it or a step of its ladder.

## Scale

Defined once in `resources/css/app.css` (`--color-forest-*`). `--color-bark-*` are aliases of the same values (footer, utility bar). The Filament theme (`resources/css/filament/theme.css`) and `AppliesHubBranding.php` mirror it.

| Step | Hex | Used for |
|---|---|---|
| forest-50 | #eef3f0 | soft tinted panels, hover wash |
| forest-100 | #d9e4de | success pills, chips, soft fills |
| forest-200 | #b5c9bf | borders on tinted panels, text on dark bands |
| forest-300 | #8aa89a | muted text on dark (5.0:1 on 700), decorative |
| forest-400 | #5f8573 | decorative only; below 4.5:1 on white, never text on light |
| forest-500 | #436b58 | links and icons on light (6.0:1 on white) |
| forest-600 | #2c4a3a | button hover, secondary ink, gradients |
| forest-700 | #21362b | THE green: primary buttons, headers, footer, theme-color |
| forest-800 | #1a2c22 | dark accents, pressed state, utility bar (bark-800) |
| forest-900 | #12251b | darkest bands, sidebar, deep text (bark-900) |
| forest-950 | #0b1a12 | near-black green for dark surfaces |

Primary buttons use `bg-forest-700` with `hover:bg-forest-600` (lighter on hover, because 700 to 800 is too subtle to see). Hex is used only where a hex is required: meta tags, manifest, SVG attributes, emails, PDFs, generated images (`ops/generate-pwa-icons.php`, `ops/generate-og-default.php`).

## Rule

No new green hex outside the `app.css` tokens. In markup use the Tailwind tokens. `tests/Feature/BrandGreenTest.php` fails if a retired green returns to `resources/views`, `resources/css` or `resources/js`.

## Mobile app

Adopt this scale in the app theme:

| Role | Hex |
|---|---|
| primary | #21362b |
| dark | #12251b |
| mid | #2c4a3a |
| light | #eef3f0 |

The app's old #07533D should be retired the same way.
