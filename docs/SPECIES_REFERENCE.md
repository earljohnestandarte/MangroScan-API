# Mangrove Species Reference

## Recovered baseline

The Species Reference continues the current Antigravity working tree. The Web login, mission, operator, validation, analysis and spatial pages have pre-existing local edits. The API also has pre-existing changes for mission permissions, flight listing, E57 reconciliation and age provenance. The first catalog commit incorporates Antigravity's existing `SpeciesGrowthModel` model and leaves its separate active growth-model endpoint and unrelated changes in the working tree.

Before the species implementation, `/environment/species` opened the unavailable-endpoint page, and the old context-backed service had empty listing methods. Existing validation selection reads the active species catalog through Laravel. The current application uses React and Laravel. Supabase migrations in the Web repository are historical.

## Read API

`GET /api/v1/species` uses the existing authenticated `results.read` permission. It returns a paginated catalog with optional `search`, `status`, `sort`, `page` and `per_page` parameters. Name searches cover scientific, common and local names. The default listing is active species in alphabetical order. `GET /api/v1/species/{uuid}` includes existing growth models, including archived models, as documentary data. Formulas are returned as strings.

`GET /api/v1/growth-models` uses the same permission. It lists active growth models with species names, height limits, references and confidence notes for analysis provenance. Apply the read grant in `database/sql/dcl/063_growth_model_read_grant.sql` with the standard database provisioning scripts.

The configured local PostgreSQL connection returned `app.mangrove_species` with nine columns. The UUID primary key, unique scientific name, three nullable text/name fields, nullable numeric(8,2) growth rate, active flag, and two timezone-aware timestamps match the current schema. The original table and relationship migrations remain authoritative. This milestone adds no migrations.

## Research and implementation handover

The catalog design uses the restored application's typography and controls. The selected `charles-unslop` skill guides the Web catalog's hierarchy, with reference images and source attribution grouped with the botanical identity. The skill's rendered review belongs to the Web milestone.

The initial research source is the Philippine mangrove field guide, with the regional Panay handbook as a companion source. Treat the guides as botanical evidence and verify image redistribution separately. [Philippine field guide](https://repository.seafdec.org.ph/handle/10862/6063) · [Panay handbook](https://repository.seafdec.org.ph/handle/10862/3053)

## Mutation API

The read API milestone is `ed3f71d`. `POST /api/v1/species`, `PATCH /api/v1/species/{uuid}` and `DELETE /api/v1/species/{uuid}` require `species.manage` in addition to `results.read`. Archival and restoration use the existing `is_active` flag. Permanent deletion requires an archived record and its exact scientific name in `confirm_name`. PostgreSQL foreign keys reject deletion while scientific records still refer to the UUID. Catalog writes and their audit records share the same transaction. The DCL file grants only existing table privileges.

The configured development catalog contained six active rows before import. It includes legacy genus labels `Ceriops`, `Sonneratia` and `Avicennia spp.` plus three species-level names. The bundled YOLO26 checkpoint stores the foreground labels `Avicennia`, `Bruguiera`, `Ceriops`, `Nypa fruticans`, `Rhizophora` and `Sonneratia`. The remaining label is `Mangrove crown`. Most labels identify a genus. The mutation service protects names used by the current inference lookup without granting species-level model claims to every member of those genera.

## Photograph API and storage

The catalog mutation milestone is `0106a5d`. Catalog entries expose a computed `cover_photo` field. `GET /species/{uuid}/photos` returns the gallery and selected cover UUID. `GET /species/{uuid}/photos/{photo}/file` serves the image with Laravel authentication. Paths in photo metadata are relative to the versioned API base.

`POST /species/{uuid}/photos` accepts multipart files up to 10 MiB. Use multipart POST on `/species/{uuid}/photos/{photo}` to replace the photograph and record the new attribution. JSON PATCH at the same URL edits metadata or sets `is_cover`. DELETE removes it from the gallery. The runtime validates JPEG, PNG and WebP file types and dimensions. Files use generated UUID names. A lock serializes changes on the shared local filesystem and a same-directory atomic replacement publishes the new JSON manifest. The audit event and database row lock use the existing Laravel connection.

The existing Compose bind mount maps `./mangroscan-api/storage` to `/app/storage`. Back up `storage/app/private/species-reference` alongside PostgreSQL. Superseded bytes have an hour of grace and are pruned on a subsequent gallery edit. Deletion of a species requires its gallery to be empty. Run `php artisan species:photos:prune --dry-run` to inspect abandoned files or omit `--dry-run` to remove eligible files. This command locks each UUID gallery and leaves current manifest files in place.

The initial six SQLite feature tests passed with 65 assertions, including malformed file rejection, upload, authenticated serving, attribution, replacement, cover selection and removal.

The photo milestone `0e0ccc3` was verified on the Laravel feature branch. The first reviewed media source is Bernard DUPONT's photograph of *Nypa fruticans* fruit in Sarawak, offered under CC BY-SA 2.0. The downloaded original matched the Commons SHA-1 `277ad443ab8ec2300a4e1b72a46d3b7d4523ce94`. Its SHA-256 is `e9eea30afbdd8f06be6a81c3800253babfd71c41a9b951db3ac6442fdf560362`. Its temporary copy is under `mangroscan-species-research`. [Commons file and license](https://commons.wikimedia.org/wiki/File:Nypa_fruticans_fruit.jpg) · [Kew species profile](https://powo.science.kew.org/taxon/urn:lsid:ipni.org:names:668507-1)

The Philippine guide and GBIF name matches revealed two important taxonomic differences. The guide's Philippine `Ceriops decandra` account needs the Philippine checklist's clarification around `Ceriops zippeliana`. Kew treats `Avicennia rumphiana` under the accepted name `Avicennia marina var. rumphiana`. Review the accepted taxon and the older local account together before import. [Philippine Rhizophoraceae checklist](https://philippineplants.org/Families/Rhizophoraceae.html) · [Kew variety profile](https://powo.science.kew.org/taxon/urn:lsid:ipni.org:names:77188535-1)

## Verified reference import

`database/reference/species-philippines.json` lists 36 taxa, using the Philippine field guide and direct Kew or GBIF taxon records. The Ceriops and Kandelia entries cite the later regional taxonomic evidence. Older spelling and rank variants are recorded as aliases. Growth rates were left empty where the reviewed material offered no transferable annual value. No growth model was imported.

Stage the files from the manifest `download_url` entries in a local directory under the corresponding `local_file` names. The command checks SHA-256 before opening each image and records its source, attribution and license. The catalog uses CC BY 4.0, CC BY-SA 2.0, 3.0 and 4.0, and CC0 1.0. Commons originals matched the individual file SHA-1 values. For iNaturalist, each observation matched the taxon or its documented synonym at research grade, and the individual photograph carried a compatible license. The reviewed 1024-pixel renditions are stored unchanged. [iNaturalist Open Data documentation](https://github.com/inaturalist/inaturalist-open-data) · [iNaturalist's photo license definitions](https://github.com/inaturalist/inaturalist/blob/main/app/models/shared/license_module.rb)

```powershell
php artisan species:import --dry-run --photo-dir <local-photo-directory>
php artisan species:import --actor=<active-specialist-uuid> --photo-dir <local-photo-directory>
```

The import ran against the loopback development database. It preserved six pre-existing UUIDs, added 33 taxa and enriched three original entries. A later revision added regional evidence to 31 authored profiles, including published Negros Oriental records for 23 taxa. It revises a pre-existing description only if `description_supersedes_sha256` matches the exact prior content, in addition to the original empty-field and known-template rules. Curated edits and archival status are preserved. The occurrence notes describe the published regional inventory. [Visayas proceedings, Table 3](https://mangroveecology.com/wp-content/uploads/2019/03/mangrove-summit-proceedings-central-and-eastern-visayas_final_for-web.pdf#page=114)

The gallery contains 36 verified photographs. Ten came from Commons and 23 from iNaturalist. Naturalis supplied three CC0 photographs of preserved vouchers for `Acanthus volubilis`, `Aegiceras floridum`, and `Brownlowia tersa`. Their captions identify the preserved material and voucher numbers. The three legacy genus-level entries have no representative species photographs. The repeated import skipped all 36 manifest entries and retained all 36 photographs. The final audit matched every stored photo's bytes, license, attribution and source with the research manifest. [Naturalis voucher for Acanthus](https://api.gbif.org/v1/occurrence/2514629815) · [Naturalis voucher for Aegiceras](https://api.gbif.org/v1/occurrence/2515134998) · [Naturalis voucher for Brownlowia](https://api.gbif.org/v1/occurrence/2516983010)

The catalog protects the bundled model's foreground labels. The inference resolver accepts exact labels and existing genus placeholders such as `Avicennia spp.`; it does not choose an arbitrary species within a genus from the expanded catalog. A species display name can remain visible in historical predictions even when the catalog entry is archived. Existing growth formulas are shown as documentary data.

The PostgreSQL before-and-after catalog snapshots matched byte for byte. They contained 59 tables, 746 columns including views, and 627 constraints. The comparison included primary keys, foreign keys, precision, nullable columns and defaults. The unchanged schema hash is `bf95edb19089111bd10bea98b72c36d374264775c13eacb7f94ba3c19f17da30`. The local catalog contained 39 records after import and retained the one existing growth model. SQLite species, YOLO reliability, validation and E57 suites passed 104 tests with 1,045 assertions and three PostgreSQL-only skips. The PostgreSQL/PostGIS run passed 107 tests and 1,056 assertions, including protective deletion after handling PostgreSQL's RESTRICT violation SQLSTATE. The subsequent focused SQLite run passed seven tests and 80 assertions, including orphan pruning.

The workspace's `mangroscan_backup_10_12_2026.sql` records the same nine catalog fields, UUID primary key, scientific-name unique constraint, nonnegative growth-rate check, and restricted growth-model reference. The before-and-after comparison used the live catalog snapshots.

Four further Commons candidates have individual Creative Commons license metadata, but Commons returned HTTP 429 for both the original and documented thumbnail. These files were excluded because the image bytes could not be reviewed and checked. [Excoecaria agallocha](https://commons.wikimedia.org/wiki/File:Excoecaria_agallocha.jpg) · [Lumnitzera racemosa](https://commons.wikimedia.org/wiki/File:Lumnitzera_racemosa_%E6%AC%96%E6%9D%8E.jpg) · [Sonneratia alba](https://commons.wikimedia.org/wiki/File:Sonneratia_alba_%287204619714%29.jpg) · [Xylocarpus granatum](https://commons.wikimedia.org/wiki/File:Xylocarpus_granatum_SF26093-07.jpg).
