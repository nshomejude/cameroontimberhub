# Premium identity spec: letter, card, certificate, emails

Status: DRAFT for owner decisions (2026-10-06). Nothing here is built until the decisions in section 9 are made.

## 1. Gaps found in the first mockups (to fix in the spec, not by patching)

1. Two different greens (#254f35 in the email theme, #0f2e1f in the later mockups). Resolved: the single platform green is the footer green #21362b (see docs/design/BRAND-GREEN.md).
2. The crest, laurel, crown and tree were invented in the mockup. No approved logo or crest exists. A crown also implies royalty or state; decide whether to keep it.
3. The certificate line "REPUBLIC OF CAMEROON" can read as government endorsement. It must be removed unless an authority actually issues or endorses it. Legal wording needs the owner's sign-off.
4. QR codes and barcodes in the mockups were fake patterns. The product already has real services (CertificateQrCodeService, BarcodeService, Ed25519 CertificateSigningService, public verify route). The designs must use those, never decoration.
5. Holograms, UV ink and embossing cannot exist on screen or in email. Each needs a digital equivalent and a print specification (section 7).
6. The card showed a payment-style chip and NFC icon. A membership card with a chip looks like a bank card; keep only if it does something.
7. Fonts: mockups used Georgia and Arial. PDFs (DomPDF) and email clients need fonts that actually embed or fall back safely.
8. Data fields were invented (member number format, tiers, validity). They must match the data model.
9. Email cannot stack image layers; only HTML plus one or two images work reliably. The letter needs a different build than the print artifacts.
10. No dark-mode, narrow-screen (320px), print-bleed or accessibility specs.

## 2. Shared design tokens

| Token | Value | Use |
|---|---|---|
| forest-700 | #21362b | THE green: headers, card base, text on ivory, buttons, email buttons |
| forest-900 | #12251b | darkest band, text on ivory where extra depth is needed |
| forest-600 | #2c4a3a | secondary ink, watermark tint, hover |
| gold-500 | #b8923a | foil lines, rules |
| gold-300 | #d9bb62 | foil fill, wordmark on forest |
| ivory-100 | #f4ecd8 | paper |
| ivory-50 | #fbf9f4 | email canvas |
| ink-700 | #3a362e | body text |
| ink-500 | #5b554a | secondary text |
| ink-400 | #8a8372 | captions |
| sand-line | #ebe3d2 | hairlines |
| uv-violet | #8a64c8 | UV marking in proofs only (not in production art) |

Typography: serif display (Georgia in email; an embeddable serif such as a licensed Playfair or Cormorant for PDFs, to be chosen), sans small caps for labels, monospace for numbers and codes.

## 3. Common identity elements (design once, reuse everywhere)

- Wordmark: "Cameroon Timber Hub", serif, letter-spaced. Tagline "Verified timber, traded with confidence".
- Emblem: one tree-in-shield mark, drawn properly as a vector by a designer (owner decides crown/laurel).
- Pattern set: (a) guilloche line field, (b) rosette, (c) CTH lattice, (d) canopy silhouette band.
- Verification: every artifact carries a unique serial, a QR to the public verify page, and a signed payload.

## 4. Welcome letter (email)

- Medium: HTML email, 600px, table layout, plain-text twin. Built on the existing mail design system (LETTER layout).
- Layers (email-safe): forest header band with wordmark and canopy silhouette (one image), ivory paper, live text, gold rule, steps list, forest button, signature block, verification strip with short code and verify link, forest footer.
- Not possible in email: foil, hologram, layered watermark. Watermark allowed only as a very light background image with solid-colour fallback.
- Content: date, reference, personalised greeting, 3 steps (buyer vs supplier variants), button, sign-off "The Membership Office", support address, why-you-received-this, notification settings, privacy, terms.
- Icons: none inline (client support); decorative marks live in the header image only.
- Acceptance: renders in Gmail, Outlook (desktop + web), Apple Mail, mobile at 320px; dark-mode safe; 4.5:1 contrast; every image has alt text; text version complete.

## 5. Membership card

- Medium: ISO CR80 (85.6 x 54 mm), 3 mm bleed, 4 mm safe area, print PDF plus digital wallet-style image in the app.
- Layers front: 1 base, 2 guilloche, 3 watermark, 4 foil frame and emblem, 5 text (member number, name, company, since, valid thru), 6 hologram patch, 7 microtext, 8 UV marks.
- Layers back: base, guilloche, signature panel, 1D barcode (Code128 of the member number), QR (signed verify URL), terms text, hologram, microtext, UV.
- Icons: emblem, hologram motif, QR. No chip or NFC icon unless the card truly has NFC.
- Digital card (app and web): same art without foil and hologram, plus an animated light sweep as the digital security cue, live validity status from the API.
- Data: member number format, tier names, validity period (owner decision).

## 6. Membership certificate

- Medium: A4 landscape PDF (297 x 210 mm), 3 mm bleed; digital PDF and print versions.
- Layers: 1 paper, 2 guilloche, 3 watermark and lattice, 4 frame and rosettes, 5 emblem, jurisdiction line (only if approved) and title, 6 personalised text, 7 gold foil seal, hologram, 8 QR, barcode, serial, 9 signature, 10 microtext and UV.
- Content: legal company name, representative, membership level, issue and expiry dates, certificate number, signature and title of the issuing officer.
- Digital security (real): Ed25519 signature over the payload, QR to the public verify page showing live status (valid, expired, revoked), serial number, hash in the footer, DomPDF watermarking already exists in the codebase.
- Acceptance: serial unique and verifiable; revoked certificates show revoked on the verify page; PDF/A or print-safe fonts embedded.

## 7. Security features: digital equivalent and print spec

| Feature | Digital (what we build) | Print (printer specification) |
|---|---|---|
| Guilloche | vector line field, unique seed per serial | fine line, split fountain ink |
| Watermark | faint vector tree and lattice | paper watermark or ghost image |
| Hologram | animated light sweep in app only | custom DOVID foil, numbered |
| UV | none (proof overlay only) | UV-fluorescent emblem and serial |
| Microtext | live text under 4 pt | 0.15 mm microprint |
| Embossing | none | blind emboss on seal |
| Serial and QR | signed, live status | same, laser-numbered |
| Barcode | Code128 of the number | same |

## 8. Build approach

1. Tokens and patterns as a shared Blade/SVG partial set and PHP service (seeded generators so each serial has a unique guilloche).
2. Email letter: extend existing mail design system; one header image, one footer image.
3. Certificate and card: PDF generators on the existing certificate services; separate print-ready export mode.
4. Preview route and tests: each artifact renders with sample data in tests; serial and signature verified end to end.

## 9a. Decisions made (2026-10-06)

- Jurisdiction line: REMOVED. No government endorsement is implied; the platform is the sole issuer.
- Print: DIGITAL ONLY at launch. Print specs in section 7 stay as a later-phase reference.
- Tiers: Member, Verified, Premium.
- Still open: emblem approval (crown/laurel), member number format, validity period, PDF font.

## 9. Decisions needed from the owner

1. Approve or replace the emblem (tree-in-shield), and keep or drop the crown and laurel.
2. Jurisdiction line: remove, or confirm an authority endorses the certificate.
3. Member number format, tier names (for example Member, Verified, Premium) and validity period.
4. Will physical cards and certificates be printed and mailed, or digital only at launch?
5. Which font for the PDFs (licensed or open).
