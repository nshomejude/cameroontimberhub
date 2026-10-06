# Traceability phases 2 and 3: capture, show, custody, lineage

Drafted 2026-10-06 from a read of the code (nothing was run). Step 1 (public privacy consistency and coordinate validation) is a separate worker and lands first. Estimated effort: Phase 2 about 9 to 11 working days, Phase 3 about 17 to 22 working days.

## Verified current state (key facts)

- `TimberLot` has origin fields (country, region, forest source, harvest block, lat/lng, harvest dates, `origin_boundary` GeoJSON) but only `company_id` as owner; no holder, parent, depletion or verification columns.
- Only two code paths create lots: `ProductObserver` (region only, errors swallowed) and `TransformationRequestService::completeJob` (fabricated, origin-less lots, input never closed). Admin lot screen is read-only; no exporter-panel lot resource; no lot API.
- `lot_events` is append-only and hash-chained; `event_type` and lot `status` are Postgres CHECK constraints, so adding enum cases needs a migration that drops and recreates the constraint.
- Orders never reference lots (`order_items` has no `timber_lot_id`); `OrderDelivered` is recorded to the outbox but nothing listens.
- `RecordLotEventOnShipmentCheckpoint` is queued but swallows every error, so retries and `failed()` never run. The event chain has an unlocked read-then-write race.
- `MassBalanceService::traceSources` exists but is only used in tests. `LotTransformation::recordFor()` does float sums, no ownership/volume validation, no output creation.
- Catalogue region filter uses the supplier's HQ region, not harvest origin. `lot_number` generation is `count()+1` (race-prone). `timber_lots.company_id` cascades on company delete (conflicts with retention).

## Decisions the owner must make (defaults recommended)

1. Who sees exact coordinates: owner company, current holder, staff with `compliance.export`, and the recipient of a transferred lot. Public sees region/country/forest source only.
2. Polygons never public.
3. "Verified origin" badge criteria: staff review of legal documents (recommended).
4. Retention: lot events and custody history cannot be deleted; EUDR needs 5 years; change lot company FK to restrict/anonymise on delete.
5. Foreign-buyer receipt scope: immediate supplier named; earlier holders as "Producer, region" unless they opt in.
6. Loss tolerance per transformation type (config table, logged override).
7. 4 ha rule: compute area server-side and make the polygon mandatory above 4 ha.
8. Transfer consent: automatic on order delivered, with a dispute flag.
9. Who is the operator (Cameroonian exporter or EU importer). The platform produces a data pack and a draft statement; it must not claim to file. Counsel must review the statement wording.
10. Transformation ownership: toll processing (requester keeps ownership; recommended) vs buy-and-sell (today's code makes the provider own the output).
11. Whether delivery should block if custody transfer fails (synchronous, recommended) or never block (queued with replay).

## Phase 2: capture and show origin

- 2.0 Shared `OriginDisclosure` helper and `TimberLotPolicy` (public vs full views; owner/holder/staff abilities). 0.5 day.
- 2.1 Additive migration: `origin_verified_at`, `origin_verified_by`, `origin_area_ha`; fix `lot_number` race with retry-on-unique. 0.5 day.
- 2.2 `TimberLotService` + shared `TimberLotRules` (used by both Filament and API); GeoJSON upload normaliser (Feature/FeatureCollection/Polygon; MultiPolygon rejected in v1), area in hectares, size caps. Lots start draft; publish needs species, volume, country, region and a point or polygon. 1 day.
- 2.3 Exporter Filament lot resource (company-scoped like Products): identity, origin, location (two inputs plus Leaflet preview, no new package), GeoJSON upload/paste, harvest dates, documents relation manager. 2 to 3 days.
- 2.4 Mobile lot API: `GET/POST supplier/lots`, `GET/PATCH supplier/lots/{lot_number}`, `POST .../publish`, cross-company 404, owner-only exact coordinates and polygon. 1.5 to 2 days.
- 2.5 Product-lot linking (multiple lots per product), "origin and lots" section in the product form, soft publish warning, backfill command that never fabricates coordinates. 1 day.
- 2.6 Origin on API and web: public `origin` summary on product responses and cards (no coordinates), constrained eager load to keep query counts bounded. 1.5 days.
- 2.7 Filter and facet products by harvest origin region, with an index; keep supplier-region filter labelled separately. 1 day.

Order: 2.0, 2.1, 2.2, then 2.3 and 2.4 in parallel, then 2.5, then 2.6 and 2.7.

## Phase 3: custody and lineage

- 3.10 first (low risk, high value): stop swallowing errors in the shipment-event listener, make recording idempotent, persist failures with a replay command, lock the lot row in `recordEvent` to stop chain forks, record an actor or `source=system`, add a product-without-lot reconcile command. 1.5 days.
- 3.2 Extend `LotEventType` (custody_transferred, split, received, consumed, produced, origin_updated, document_linked) with a constraint migration; keep the hash payload shape unchanged (new data goes in `evidence`). 0.5 day.
- 3.1 Schema: `current_holder_company_id`, `parent_lot_id`, `closed_at`, `remaining_volume_m3`; status `consumed`; `lot_custody_history` table (unique per lot+order); `order_items.timber_lot_id`. Backfill carefully; lots without `volume_m3` are excluded from mass balance until completed. 1 day.
- 3.3 `LotCustodyService::transfer` (lock, validate holder, full transfer or split into child lot inheriting origin via one `inheritOriginFrom` method). 2 days.
- 3.4 Suppliers allocate lots to order items on fulfilment; custody transfers when the order is delivered (synchronous in the delivery handler, recommended); unallocated delivered orders are reported, never guessed. 2 days.
- 3.5 Fix transformations (riskiest): `input_lot_id` on transformation requests (optional during rollout, then enforced behind a flag), validate holder/volume, bcmath mass balance with per-type loss tolerance, create outputs with parent link and inherited origin (blends must never take a single input's coordinates), close or reduce input lots, update the admin and API callers. Legacy path marks fabricated lots `not_traceable` for one release. 3 days.
- 3.6 Lineage in `MassBalanceService` (depth and node caps, eager loading), shown on passport web and API with per-node disclosure; redact rather than leak. 2 days.
- 3.7 Foreign-buyer receipt page and API for recipients and staff; shared `LotEventChainVerifier`. 1.5 days.
- 3.8 EUDR-style export: operator identity, HS code, species, precise geolocation per upstream plot (polygon above 4 ha, blocking "incomplete" if missing), harvest dates, legality documents (signed expiring links), risk summary stated accurately (per company today), supplier-declared deforestation-free field, draft due-diligence statement with evidence hash, plus a GeoJSON export. 3 to 4 days.
- 3.9 Link documents/certificates to lots (shareable flag), surfaced on receipt and pack only. 1.5 days.

Order: 3.2, 3.10, 3.1, 3.3, then 3.5 and 3.4 in parallel, then 3.6, 3.7, 3.9, 3.8.

## Main risks

Public leakage of exact coordinates (mitigate with one disclosure helper and tests that grep HTML/JSON); catalogue N+1 (bounded query-count test exists); Postgres constraint rewrites (test rollback on a copy); mobile contract compatibility for transformation requests; suppliers must adopt lot allocation or transfers have nothing to move; legal exposure from a generated due-diligence statement; company-deletion cascade vs retention; float arithmetic in mass balance.
