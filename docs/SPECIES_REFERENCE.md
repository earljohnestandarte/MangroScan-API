# Mangrove Species Reference

## Recovered baseline

The Species Reference continues the current Antigravity working tree. The Web login, mission, operator, validation, analysis and spatial pages have pre-existing local edits. The API also has pre-existing changes for mission permissions, flight listing, E57 reconciliation and age provenance. The first catalog commit incorporates Antigravity's existing `SpeciesGrowthModel` model and leaves its separate active growth-model endpoint and unrelated changes in the working tree.

The Web route already exists under `/environment/species` and currently opens the unavailable-endpoint page. The old context-backed service has empty listing methods. Existing validation selection reads the active species catalog through Laravel. The current application uses React and Laravel. Supabase migrations in the Web repository are historical.

## Read API

`GET /api/v1/species` uses the existing authenticated `results.read` permission. It returns a paginated catalog with optional `search`, `status`, `sort`, `page` and `per_page` parameters. Name searches cover scientific, common and local names. The default listing is active species in alphabetical order. `GET /api/v1/species/{uuid}` includes existing growth models, including archived models, as documentary data. Formulas are returned as strings.

The configured local PostgreSQL connection returned `app.mangrove_species` with nine columns. The UUID primary key, unique scientific name, three nullable text/name fields, nullable numeric(8,2) growth rate, active flag, and two timezone-aware timestamps match the current schema. The original table and relationship migrations remain authoritative. This milestone adds no migrations.

## Research and implementation handover

The catalog design uses the restored application's typography and controls. The selected `charles-unslop` skill guides the Web catalog's hierarchy, with reference images and source attribution grouped with the botanical identity. The skill's rendered review belongs to the Web milestone.

The initial research source is the Philippine mangrove field guide, with the regional Panay handbook as a companion source. Treat the guides as botanical evidence and verify image redistribution separately. [Philippine field guide](https://repository.seafdec.org.ph/handle/10862/6063) · [Panay handbook](https://repository.seafdec.org.ph/handle/10862/3053)

Next implement authorized mutations with UUID and reference preservation, followed by filesystem-backed photo operations, source and license verification, repeatable import, and the browser workflow.

## Mutation API

The read API milestone is `ed3f71d`. `POST /api/v1/species`, `PATCH /api/v1/species/{uuid}` and `DELETE /api/v1/species/{uuid}` require `species.manage` in addition to `results.read`. Archival and restoration use the existing `is_active` flag. Permanent deletion requires an archived record and its exact scientific name in `confirm_name`. PostgreSQL foreign keys reject deletion while scientific records still refer to the UUID. Catalog writes and their audit records share the same transaction. The DCL file grants only existing table privileges.

The configured development catalog contained six active rows before import. It includes legacy genus labels `Ceriops`, `Sonneratia` and `Avicennia spp.` plus three species-level names. The bundled YOLO26 checkpoint stores the foreground labels `Avicennia`, `Bruguiera`, `Ceriops`, `Nypa fruticans`, `Rhizophora` and `Sonneratia`. The remaining label is `Mangrove crown`. Most labels identify a genus. The mutation service protects names used by the current inference lookup without granting species-level model claims to every member of those genera.

Next implement filesystem-backed photograph management and the catalog interface, then import verified records into the local development database.

## Photograph API and storage

The catalog mutation milestone is `0106a5d`. Catalog entries expose a computed `cover_photo` field. `GET /species/{uuid}/photos` returns the gallery and selected cover UUID. `GET /species/{uuid}/photos/{photo}/file` serves the image with Laravel authentication. Paths in photo metadata are relative to the versioned API base.

`POST /species/{uuid}/photos` accepts multipart files up to 10 MiB. Use multipart POST on `/species/{uuid}/photos/{photo}` to replace the photograph and record the new attribution. JSON PATCH at the same URL edits metadata or sets `is_cover`. DELETE removes it from the gallery. The runtime validates JPEG, PNG and WebP file types and dimensions. Files use generated UUID names. A lock serializes changes on the shared local filesystem and a same-directory atomic replacement publishes the new JSON manifest. The audit event and database row lock use the existing Laravel connection.

The existing Compose bind mount maps `./mangroscan-api/storage` to `/app/storage`. Back up `storage/app/private/species-reference` alongside PostgreSQL. Superseded bytes have an hour of grace and are pruned on a subsequent gallery edit. Deletion of a species requires its gallery to be empty. A dedicated maintenance operation for abandoned galleries remains to be implemented.

Six SQLite feature tests passed with 65 assertions, including malformed file rejection, upload, authenticated serving, attribution, replacement, cover selection and removal. Next implement the catalog UI and verified import workflow.
