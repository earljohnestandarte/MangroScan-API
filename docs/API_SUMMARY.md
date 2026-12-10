> **2026-12-10 Architecture Alignment Note:** Updated to reflect standardized `deleted_at` Laravel `SoftDeletes` (removing dual `is_deleted` boolean flags), `ai_model_versions.training_provenance` JSONB, and removal of decommissioned annotation, training dataset, bidirectional offline sync, saved views, site access permits, battery usages, and environment log endpoints/tables. See [`docs/DATABASE_ARCHITECTURE.md`](../../docs/DATABASE_ARCHITECTURE.md).

# MangroScan API — Consolidated Architecture Reference, Endpoint Inventory & CRUD Specification

> **Document Type:** API Reference & Backend Architecture Specification  
> **Target Audience:** Backend Engineers, Frontend Engineers (Web & Mobile), Technical Reviewers, System Architects  
> **API Version:** `v1` (`/api/v1`)  
> **Status:** Authoritative Architectural Design  

---

## 1. Architectural Foundation & Global Behavioral Rules

### 1.1 Standardized Soft Delete (`deleted_at`) Paradigm

To guarantee regulatory compliance, scientific data provenance, and prevention of accidental operational data loss, the MangroScan API implements a **Universal Soft Delete Architecture** across all 74 database tables.

#### Database State & Schema Invariants
- **Column Definition:** Recoverable domain tables use Laravel `SoftDeletes` (`deleted_at TIMESTAMPTZ NULL`).
- **Default Value:** All newly instantiated rows initialize with `deleted_at = NULL`.
- **Indexing Strategy:** 
  - Standard single-column B-tree index `idx_{table}_is_del` is applied to every table.
  - On PostgreSQL/SQLite, high-throughput tables use **partial composite indexes** (`WHERE deleted_at IS NULL`) to eliminate index bloat and ensure fast query execution across tenant filters.

#### HTTP `DELETE` Operation Semantics
- **Soft Archival Trigger:** A standard HTTP `DELETE /api/v1/{resource}/{id}` request does **not** execute SQL `DELETE FROM`. Instead, it atomically sets `deleted_at = NOW()` and updates `updated_at`.
- **Dependency & Integrity Verification:**
  - Before an entity is marked soft-deleted, the backend checks for blocking active relational dependencies.
  - *Example:* A `survey_site` cannot be soft-deleted if active `survey_missions` are currently in `planned` or `in_progress` status (returns `409 Conflict`).
- **Audit Logging:** Every soft-deletion generates an immutable record in `audit_logs` capturing the executing `user_id`, `table_name`, `record_id`, previous state, client IP address, and timestamp.
- **HTTP Response:** Successful soft-deletion yields `204 No Content` with an empty response body.

#### HTTP `GET` Query Filtering & Scope Behavior
- **Default Isolation:** All `GET` collection endpoints (`index`) and single-entity lookups (`show`) automatically apply a global query constraint:
  ```sql
  WHERE deleted_at IS NULL
  ```
- **Anti-Enumeration on Soft-Deleted Resources:** Requesting a single resource via `GET /api/v1/{resource}/{id}` where `deleted_at IS NOT NULL` responds with `404 Not Found` to prevent identity enumeration.
- **Privileged Historical Queries:** Administrative endpoints or audit-level queries can explicitly pass `?include_deleted=true` (authorized via `system.admin` role or `audit.read` permission) or `?only_deleted=true` to inspect or recover archived assets.
- **Entity Restoration:** Any soft-deleted entity can be restored to active status via a standardized recovery endpoint:
  ```http
  POST /api/v1/{resource}/{id}/restore
  ```
  Executing a restore validates parent lineage (e.g., cannot restore a flight if its parent mission is soft-deleted), restores `deleted_at = NULL`, and logs the recovery event.

---

### 1.2 Resource Mutation Standards: PUT vs PATCH

MangroScan enforces strict HTTP RFC semantics for resource modification:

| Aspect | `PATCH` (Partial Mutation) | `PUT` (Full Replace / Idempotent Sync) |
| :--- | :--- | :--- |
| **Semantic Scope** | Mutates only the fields explicitly provided in the request payload. Unmentioned fields remain unmodified. | Replaces the entire resource state or completely synchronizes an associative relationship. Missing optional fields revert to defaults or `null`. |
| **Validation Rules** | Fields are validated conditionally using `sometimes|string|...`. If omitted, validation is skipped. | Fields are validated strictly using `required|string|...`. Complete payloads must be supplied. |
| **Typical Usage** | Status updates, metadata corrections, toggle flags (e.g. `PATCH /api/v1/missions/{id}`). | Full configuration replacements, associative synchronization (e.g. `PUT /api/v1/missions/{id}/team`, `PUT /api/v1/roles/{id}/permissions`). |
| **Idempotency** | Generally idempotent, though partial transformations must ensure consistency. | Strictly idempotent. Multiple identical PUT requests result in the same server resource state. |

---

### 1.3 Multi-Tenancy & Authorization Rules

- **Organization Scoping:** All resources (except global system metadata and botanical reference species) are strictly isolated by `organization_id`.
- **Tenant Enforcement:** The authenticated user's `organization_id` is extracted from the Sanctum token and enforced via database constraints. Users cannot view or mutate entities belonging to other organizations.
- **Cross-Tenant Access Prevention:** Any attempt to access a resource from another organization returns `404 Not Found` (never `403 Forbidden`) to prevent resource existence enumeration.
- **RBAC Matrix:** Every endpoint is guarded by `auth:sanctum`, `EnsureActiveIdentity`, and granular permissions (e.g., `permission:missions.update`).

---

### 1.4 Global Response & Error Envelope Schemas

#### Standard Success Envelopes
Single Resource (`200 OK`, `201 Created`):
```json
{
  "data": {
    "id": "01919e1a-4c22-7f28-89c0-b88301138801",
    "type": "survey_site",
    "attributes": { ... },
    "relationships": { ... }
  },
  "meta": {
    "request_id": "req_01919e1a-9921",
    "timestamp": "2026-10-02T02:00:00Z"
  }
}
```

Paginated Collection (`200 OK`):
```json
{
  "data": [ ... ],
  "meta": {
    "current_page": 1,
    "last_page": 5,
    "per_page": 25,
    "total": 120,
    "request_id": "req_01919e1a-9922",
    "timestamp": "2026-10-02T02:00:00Z"
  },
  "links": {
    "first": "/api/v1/sites?page=1",
    "last": "/api/v1/sites?page=5",
    "prev": null,
    "next": "/api/v1/sites?page=2"
  }
}
```

#### Standard Error Envelope
All error responses (`400`, `401`, `403`, `404`, `409`, `422`, `429`, `500`) conform to the standard structure:
```json
{
  "error": {
    "code": "RESOURCE_CONFLICT",
    "message": "Cannot delete survey site while active missions are linked to it.",
    "details": [
      {
        "field": "site_id",
        "issue": "Active mission 01919e1a-1123 is currently in progress."
      }
    ]
  },
  "meta": {
    "request_id": "req_01919e1a-9923",
    "timestamp": "2026-10-02T02:00:00Z"
  }
}
```

---

## 2. API Endpoint Analysis & Missing Update / Soft-Delete Specifications

This section audits all system resources and details the proposed specifications for missing `PUT/PATCH` and `DELETE` operations required to achieve comprehensive CRUD capabilities.

---

### Module 1: Organizations & Public Registration Requests

#### 1.1 `DELETE /api/v1/organizations/{organization}` (Soft Delete Organization)
- **Method & Path:** `DELETE /api/v1/organizations/{organization}`
- **Function Summary:** Soft-deletes an organization (`deleted_at = NOW()`). Cascades soft-deletion flags to active child entities (users, drones, sites) or rejects if active missions are executing.
- **Authorization:** `permission:organizations.manage` (System Admin only)
- **Request Payload:** None
- **Response Structure & Status:**
  - `204 No Content` on success.
  - `404 Not Found` if organization does not exist or is already soft-deleted.
  - `409 Conflict` if dependent operations prevent archival.

#### 1.2 `PATCH /api/v1/organization-requests/{id}` (Update Registration Request)
- **Method & Path:** `PATCH /api/v1/organization-requests/{id}`
- **Function Summary:** Updates contact or organizational metadata for a pending registration request before administrator review.
- **Authorization:** `permission:organizations.manage` or public token validation
- **Request Payload Schema:**
  ```json
  {
    "organization_name": "string (optional, max:150)",
    "contact_name": "string (optional, max:150)",
    "contact_email": "string (optional, email, max:150)",
    "contact_phone": "string (optional, max:50)",
    "justification": "string (optional, max:1000)"
  }
  ```
- **Response Structure & Status:**
  - `200 OK` returning updated request object.
  - `400 Bad Request` if request has already been approved or rejected.
  - `422 Unprocessable Entity` on validation failure.

#### 1.3 `DELETE /api/v1/organization-requests/{id}` (Soft Delete Request)
- **Method & Path:** `DELETE /api/v1/organization-requests/{id}`
- **Function Summary:** Soft-deletes/cancels an organization registration request (`deleted_at = NOW()`).
- **Authorization:** `permission:organizations.manage`
- **Response Structure & Status:** `204 No Content`.

---

### Module 2: Identity, User Management & Profiles

#### 2.1 `PUT /api/v1/users/{user}` (Full Profile Replacement)
- **Method & Path:** `PUT /api/v1/users/{user}`
- **Function Summary:** Idempotently replaces complete profile attributes for a user.
- **Authorization:** `permission:users.manage` or self-management
- **Request Payload Schema:**
  ```json
  {
    "first_name": "string (required, max:100)",
    "last_name": "string (required, max:100)",
    "contact_number": "string|null (required, max:50)",
    "position_title": "string|null (required, max:100)"
  }
  ```
- **Response Structure & Status:** `200 OK` with serialized User resource.

#### 2.2 `DELETE /api/v1/users/{user}` (Soft Delete User Account)
- **Method & Path:** `DELETE /api/v1/users/{user}`
- **Function Summary:** Soft-deletes a user (`deleted_at = NOW()`), revokes all active Personal Access Tokens, and sets `is_active = false`.
- **Authorization:** `permission:users.manage`
- **Validation Rules:** Cannot delete own user account; cannot delete the sole administrator of an organization.
- **Response Structure & Status:** `204 No Content`.

#### 2.3 `DELETE /api/v1/users/{user}/avatar` (Remove Avatar)
- **Method & Path:** `DELETE /api/v1/users/{user}/avatar`
- **Function Summary:** Unlinks and removes user avatar image path, resetting to default identicon.
- **Authorization:** Authenticated user or `permission:users.manage`
- **Response Structure & Status:** `200 OK` with updated user attributes.

---

### Module 3: Roles & RBAC Governance

#### 3.1 `POST /api/v1/roles` (Create Custom Tenant Role)
- **Method & Path:** `POST /api/v1/roles`
- **Function Summary:** Creates an organization-scoped custom role.
- **Authorization:** `permission:roles.manage`
- **Request Payload Schema:**
  ```json
  {
    "role_name": "string (required, max:80)",
    "description": "string|null (optional, max:500)",
    "permissions": "array of UUIDs (optional)"
  }
  ```
- **Response Structure & Status:** `201 Created` with Role object.

#### 3.2 `PATCH /api/v1/roles/{role}` (Update Role Attributes)
- **Method & Path:** `PATCH /api/v1/roles/{role}`
- **Function Summary:** Modifies custom role name or description. Protected system roles (`System Admin`, `Drone Pilot`, etc.) cannot be renamed.
- **Authorization:** `permission:roles.manage`
- **Response Structure & Status:** `200 OK` / `403 Forbidden` if modifying system role.

#### 3.3 `DELETE /api/v1/roles/{role}` (Soft Delete Role)
- **Method & Path:** `DELETE /api/v1/roles/{role}`
- **Function Summary:** Soft-deletes custom role (`deleted_at = NOW()`). System roles cannot be deleted.
- **Authorization:** `permission:roles.manage`
- **Response Structure & Status:** `204 No Content`.

---

### Module 4: Survey Sites, Boundaries & Field Plots

#### 4.1 `PUT /api/v1/sites/{site}` (Full Site Replacement)
- **Method & Path:** `PUT /api/v1/sites/{site}`
- **Function Summary:** Full replacement of survey site attributes and coordinates.
- **Authorization:** `permission:sites.manage`
- **Request Payload Schema:**
  ```json
  {
    "site_name": "string (required, max:150)",
    "site_code": "string (required, max:50)",
    "location_description": "string (required)",
    "barangay": "string|null (required, max:100)",
    "municipality": "string (required, max:100)",
    "province": "string (required, max:100)",
    "latitude": "number (required, min:-90, max:90)",
    "longitude": "number (required, min:-180, max:180)",
    "area_hectares": "number|null (required, min:0)",
    "environment_type": "string (required, in:estuarine,coastal,island,riverine)"
  }
  ```
- **Response Structure & Status:** `200 OK`.

#### 4.2 `DELETE /api/v1/sites/{site}` (Soft Delete Site — [SITE-05])
- **Method & Path:** `DELETE /api/v1/sites/{site}`
- **Function Summary:** Soft-deletes a survey site (`deleted_at = NOW()`). Rejects if site contains in-progress survey missions.
- **Authorization:** `permission:sites.manage`
- **Response Structure & Status:**
  - `204 No Content` on success.
  - `409 Conflict` if dependent active flights/missions exist.

#### 4.3 `GET /api/v1/boundaries/{boundary}` (Single Boundary Lookup)
- **Method & Path:** `GET /api/v1/boundaries/{boundary}`
- **Function Summary:** Retrieves specific boundary polygon GeoJSON and metadata.
- **Authorization:** `permission:sites.read`
- **Response Structure & Status:** `200 OK`.

#### 4.4 `PUT /api/v1/boundaries/{boundary}` (Full Boundary Replacement)
- **Method & Path:** `PUT /api/v1/boundaries/{boundary}`
- **Function Summary:** Replaces complete polygon geometry and boundary classification.
- **Authorization:** `permission:boundaries.manage`
- **Request Payload Schema:**
  ```json
  {
    "boundary_name": "string (required, max:100)",
    "boundary_type": "string (required, in:survey_area,buffer_zone,core_zone)",
    "geojson": "object (required GeoJSON Polygon/MultiPolygon)",
    "is_primary": "boolean (required)"
  }
  ```
- **Response Structure & Status:** `200 OK`.

#### 4.5 `DELETE /api/v1/boundaries/{boundary}` (Soft Delete Boundary)
- **Method & Path:** `DELETE /api/v1/boundaries/{boundary}`
- **Function Summary:** Soft-deletes site boundary (`deleted_at = NOW()`).
- **Authorization:** `permission:boundaries.manage`
- **Response Structure & Status:** `204 No Content`.

#### 4.6 `GET /api/v1/plots/{plot}` (Single Plot Lookup)
- **Method & Path:** `GET /api/v1/plots/{plot}`
- **Function Summary:** Retrieves detail of a specific monitoring plot.
- **Authorization:** `permission:sites.read`
- **Response Structure & Status:** `200 OK`.

#### 4.7 `PUT /api/v1/plots/{plot}` (Full Plot Replacement)
- **Method & Path:** `PUT /api/v1/plots/{plot}`
- **Function Summary:** Full replace of monitoring plot dimensions, center coordinate, and target species.
- **Authorization:** `permission:plots.manage`
- **Response Structure & Status:** `200 OK`.

#### 4.8 `DELETE /api/v1/plots/{plot}` (Soft Delete Plot)
- **Method & Path:** `DELETE /api/v1/plots/{plot}`
- **Function Summary:** Soft-deletes monitoring plot (`deleted_at = NOW()`).
- **Authorization:** `permission:plots.manage`
- **Response Structure & Status:** `204 No Content`.

---

### Module 6: Hardware (Drones, Sensors, Batteries)

#### 6.1 `PUT /api/v1/drones/{drone}` (Full Drone Spec Replacement)
- **Method & Path:** `PUT /api/v1/drones/{drone}`
- **Function Summary:** Full replace of drone serial number, model, firmware, and telemetry specs.
- **Authorization:** `permission:drones.manage`
- **Response Structure & Status:** `200 OK`.

#### 6.2 `DELETE /api/v1/drones/{drone}` (Soft Delete Drone)
- **Method & Path:** `DELETE /api/v1/drones/{drone}`
- **Function Summary:** Soft-deletes drone hardware entity (`deleted_at = NOW()`). Rejects if drone is currently assigned to an active flight.
- **Authorization:** `permission:drones.manage`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

#### 6.3 `GET /api/v1/drones/{drone}/sensors` (List Drone Sensors)
- **Method & Path:** `GET /api/v1/drones/{drone}/sensors`
- **Function Summary:** Lists all active sensors attached to a specific drone unit.
- **Authorization:** `permission:sensors.manage`
- **Response Structure & Status:** `200 OK`.

#### 6.4 `GET /api/v1/sensors/{sensor}` (Single Sensor Lookup)
- **Method & Path:** `GET /api/v1/sensors/{sensor}`
- **Function Summary:** Detailed specs and calibration history pointer for a sensor.
- **Authorization:** `permission:sensors.manage`
- **Response Structure & Status:** `200 OK`.

#### 6.5 `PUT /api/v1/sensors/{sensor}` (Full Sensor Replacement)
- **Method & Path:** `PUT /api/v1/sensors/{sensor}`
- **Function Summary:** Full update of sensor model, optical focal length, resolution, and sensor type.
- **Authorization:** `permission:sensors.manage`
- **Response Structure & Status:** `200 OK`.

#### 6.6 `DELETE /api/v1/sensors/{sensor}` (Soft Delete Sensor)
- **Method & Path:** `DELETE /api/v1/sensors/{sensor}`
- **Function Summary:** Soft-deletes drone sensor record (`deleted_at = NOW()`).
- **Authorization:** `permission:sensors.manage`
- **Response Structure & Status:** `204 No Content`.

#### 6.7 `POST /api/v1/batteries` (Register Battery Pack — [BAT-02])
- **Method & Path:** `POST /api/v1/batteries`
- **Function Summary:** Registers a new battery unit with serial number, chemistry, capacity, and cycles.
- **Authorization:** `permission:batteries.read` / hardware management
- **Request Payload Schema:**
  ```json
  {
    "battery_code": "string (required, max:50, unique per org)",
    "battery_type": "string (required, in:LiPo,Li-ion,Solid-State)",
    "capacity_mah": "integer (required, min:500, max:50000)",
    "voltage": "number|null (optional, min:0)",
    "cycle_count": "integer (optional, default:0)",
    "health_percentage": "number (optional, default:100, min:0, max:100)",
    "status": "string (required, in:available,in_use,charging,maintenance,retired)"
  }
  ```
- **Response Structure & Status:** `201 Created`.

#### 6.8 `GET /api/v1/batteries/{battery}` (Single Battery Lookup)
- **Method & Path:** `GET /api/v1/batteries/{battery}`
- **Function Summary:** Retrieves battery cycle status, voltage records, and usage history.
- **Authorization:** `permission:batteries.read`
- **Response Structure & Status:** `200 OK`.

#### 6.9 `PATCH /api/v1/batteries/{battery}` (Update Battery Status)
- **Method & Path:** `PATCH /api/v1/batteries/{battery}`
- **Function Summary:** Updates cycle counts, health percentage, and availability status.
- **Authorization:** `permission:batteries.read`
- **Response Structure & Status:** `200 OK`.

#### 6.10 `DELETE /api/v1/batteries/{battery}` (Soft Delete Battery)
- **Method & Path:** `DELETE /api/v1/batteries/{battery}`
- **Function Summary:** Soft-deletes battery pack (`deleted_at = NOW()`).
- **Authorization:** `permission:batteries.read`
- **Response Structure & Status:** `204 No Content`.

#### 6.11 `GET /api/v1/calibrations/{calibration}` (Single Calibration Detail)
- **Method & Path:** `GET /api/v1/calibrations/{calibration}`
- **Function Summary:** Retrieves sensor calibration matrix and certificate.
- **Authorization:** `permission:sensor_calibrations.manage`
- **Response Structure & Status:** `200 OK`.

#### 6.12 `PATCH /api/v1/calibrations/{calibration}` (Update Calibration)
- **Method & Path:** `PATCH /api/v1/calibrations/{calibration}`
- **Function Summary:** Updates calibration notes, expiry date, or technician identity.
- **Authorization:** `permission:sensor_calibrations.manage`
- **Response Structure & Status:** `200 OK`.

#### 6.13 `DELETE /api/v1/calibrations/{calibration}` (Soft Delete Calibration)
- **Method & Path:** `DELETE /api/v1/calibrations/{calibration}`
- **Function Summary:** Soft-deletes sensor calibration entry (`deleted_at = NOW()`).
- **Authorization:** `permission:sensor_calibrations.manage`
- **Response Structure & Status:** `204 No Content`.

---

### Module 7: Missions & Flight Sessions

#### 7.1 `PUT /api/v1/missions/{mission}` (Full Mission Replacement)
- **Method & Path:** `PUT /api/v1/missions/{mission}`
- **Function Summary:** Complete replacement of survey mission parameters, objective, and schedule.
- **Authorization:** `permission:missions.update`
- **Response Structure & Status:** `200 OK`.

#### 7.2 `DELETE /api/v1/missions/{mission}/team/{user}` (Remove Team Member)
- **Method & Path:** `DELETE /api/v1/missions/{mission}/team/{user}`
- **Function Summary:** Soft-deletes a team member assignment from a survey mission (`deleted_at = NOW()`).
- **Authorization:** `permission:mission_team.manage`
- **Response Structure & Status:** `204 No Content`.

#### 7.3 `PUT /api/v1/flights/{flight}` (Full Flight Spec Replacement)
- **Method & Path:** `PUT /api/v1/flights/{flight}`
- **Function Summary:** Complete replacement of planned flight parameters (altitude, overlap, speed, path).
- **Authorization:** `permission:flights.update`
- **Response Structure & Status:** `200 OK`.

#### 7.4 `DELETE /api/v1/flights/{flight}` (Soft Delete Flight Session)
- **Method & Path:** `DELETE /api/v1/flights/{flight}`
- **Function Summary:** Soft-deletes a flight session (`deleted_at = NOW()`). Rejects if flight is active or has ingested media assets.
- **Authorization:** `permission:flights.update`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

#### 7.5 `GET /api/v1/flights/{flight}/waypoints` (Retrieve Flight Waypoints)
- **Method & Path:** `GET /api/v1/flights/{flight}/waypoints`
- **Function Summary:** Retrieves the ordered GPS waypoint array for autonomous flight navigation.
- **Authorization:** `permission:flights.read`
- **Response Structure & Status:** `200 OK`.

#### 7.6 `GET /api/v1/flights/{flight}/checklists` (Retrieve Checklists)
- **Method & Path:** `GET /api/v1/flights/{flight}/checklists`
- **Function Summary:** Retrieves pre-flight and post-flight checklists submitted for a flight.
- **Authorization:** `permission:checklists.submit` or `permission:flights.read`
- **Response Structure & Status:** `200 OK`.

#### 7.7 `PATCH /api/v1/flights/{flight}/checklists/{checklist}` (Update Checklist)
- **Method & Path:** `PATCH /api/v1/flights/{flight}/checklists/{checklist}`
- **Function Summary:** Updates checklist responses prior to takeoff lock.
- **Authorization:** `permission:checklists.submit`
- **Response Structure & Status:** `200 OK`.

### Module 8: Media Assets & Raw Ingestion

#### 8.1 `PUT /api/v1/media/{media}` (Full Media Metadata Replacement)
- **Method & Path:** `PUT /api/v1/media/{media}`
- **Function Summary:** Full replace of image capture attributes, EXIF tags, and coordinates.
- **Authorization:** `permission:media.upload`
- **Response Structure & Status:** `200 OK`.

#### 8.2 `DELETE /api/v1/media/{media}` (Soft Delete Media — [MEDIA-07])
- **Method & Path:** `DELETE /api/v1/media/{media}`
- **Function Summary:** Soft-deletes a media asset (`deleted_at = NOW()`). Rejects if the image is currently referenced in an active AI processing run or published report.
- **Authorization:** `permission:media.upload`
- **Response Structure & Status:**
  - `204 No Content` on success.
  - `409 Conflict` if dependent inference pipeline or training dataset references asset.

#### 8.3 `DELETE /api/v1/media/uploads/{upload}` (Abort Upload Session)
- **Method & Path:** `DELETE /api/v1/media/uploads/{upload}`
- **Function Summary:** Cancels an uncompleted multipart upload session and flags associated staging storage for cleanup.
- **Authorization:** `permission:media.upload`
- **Response Structure & Status:** `204 No Content`.

#### 8.4 `GET /api/v1/flights/{flight}/sensor-datasets` (List Flight Sensor Datasets)
- **Method & Path:** `GET /api/v1/flights/{flight}/sensor-datasets`
- **Function Summary:** Lists all LiDAR, multispectral, and stereo depth files attached to a flight sortie.
- **Authorization:** `permission:media.read`
- **Response Structure & Status:** `200 OK`.

#### 8.5 `GET /api/v1/sensor-datasets/{id}` (Single Sensor Dataset Detail)
- **Method & Path:** `GET /api/v1/sensor-datasets/{id}`
- **Function Summary:** Detailed metadata and authorized short-lived download token for raw sensor datasets.
- **Authorization:** `permission:media.read`
- **Response Structure & Status:** `200 OK`.

#### 8.6 `PATCH /api/v1/sensor-datasets/{id}` (Update Sensor Dataset Metadata)
- **Method & Path:** `PATCH /api/v1/sensor-datasets/{id}`
- **Function Summary:** Updates point cloud density, projection datum, or sensor calibration link.
- **Authorization:** `permission:media.upload`
- **Response Structure & Status:** `200 OK`.

#### 8.7 `DELETE /api/v1/sensor-datasets/{id}` (Soft Delete Sensor Dataset)
- **Method & Path:** `DELETE /api/v1/sensor-datasets/{id}`
- **Function Summary:** Soft-deletes raw sensor dataset record (`deleted_at = NOW()`).
- **Authorization:** `permission:media.upload`
- **Response Structure & Status:** `204 No Content`.

#### 8.8 `GET /api/v1/sensor-datasets` & `/api/v1/missions/{mission}/sensor-datasets` (List Accessible Sensor Datasets)
- **Method & Path:** `GET /api/v1/sensor-datasets`, `GET /api/v1/missions/{mission}/sensor-datasets`
- **Function Summary:** Lists organization-scoped sensor datasets (including LiDAR `.e57` uploads, processing status/progress, and profile match state).
- **Authorization:** `permission:media.read`
- **Response Structure & Status:** `200 OK`.

#### 8.9 Spatial Intelligence Endpoints for E57 Datasets (`/api/v1/sensor-datasets/{id}/spatial/...`)
- **Dispatch / Retry Processing (`POST /api/v1/sensor-datasets/{id}/spatial/process`):** Queues asynchronous E57 spatial processing on the Python spatial service (`permission:media.upload`).
- **Status Polling (`GET /api/v1/sensor-datasets/{id}/spatial/status`):** Reads persisted worker stage, percentage progress, profile match info, and error details (`permission:media.read`). `ready` is published with the persisted analysis results.
- **Manifest & Analysis (`GET .../spatial/manifest`, `GET .../spatial/analysis`):** Returns the dataset-scoped spatial manifest and authoritative parity analysis summary without internal storage paths (`permission:media.read`; returns `409 Conflict` while dataset is not yet `ready`).
- **Scenes & Observations (`GET .../spatial/scenes`, `GET .../spatial/scenes/{sceneId}/tree-observations`):** Returns panoramic cubemap scenes and 2D/3D projected tree overlays (`permission:media.read`).
- **Point Cloud & Trees (`GET .../spatial/point-cloud`, `GET .../spatial/trees`, `GET .../spatial/trees/{treeId}`, `GET .../spatial/tree-instances-preview`):** Returns point cloud descriptors, segmented tree records (predefined simulation segments for `realsee_site_001_v3` or empty array for unsupported scans), and instance overlays (`permission:media.read`).
- **Authenticated Asset Proxy (`GET .../spatial/assets/{asset}`):** Streams dataset-scoped cubemap JPEGs, PLY point clouds, and manifests under bearer or short-lived query token authorization without exposing the internal spatial service directly.
- **Interactive Tree Measurement & Enrichment (`POST .../spatial/trees/{treeId}/measure-height`, `POST .../measure-diameter`, `PUT .../species`, `POST .../age`):** Runs full-resolution point-cloud measurement or provisional species/demo age updates via the Python spatial service (`permission:media.upload`).
- **Scientific persistence boundary:** E57 trees remain ungeoreferenced (`tree_location = null`) until a persisted ENU-to-EPSG:4326 transform exists. Lower-bound heights, experimental trunk sections, provisional species, and demo/presentation ages remain provenance metadata rather than canonical `final_*` values. Only complete heights, operator/field-verified confirmed species, and individually approved scientific ages may populate final research fields.
- **Reprocessing:** Matching E57 observations keep their IDs, so linked research evidence survives retries. Reviewed and manually archived observations are retained. A confirmed species must exist in the active species catalog before the worker can populate its canonical ID. Use the spatial DCL scripts when deploying with the restricted API role.
- **Internal service authentication:** `SPATIAL_SERVICE_API_KEY` is required and has no built-in default. Missing configuration fails closed with `SPATIAL_CONFIGURATION_ERROR`; browsers must continue to use the tenant-scoped Laravel proxy.
- **Upload integrity:** Chunked local sensor uploads must use the session-declared total, chunks of at most 32 MiB, and one contiguous ordered write sequence. Repeated processing requests return the active job while a dataset is queued or processing, including forced requests.

---

### Module 9: AI Pipeline, Models & Processing Jobs

#### 9.1 `POST /api/v1/ai-models` (Register AI Model)
- **Method & Path:** `POST /api/v1/ai-models`
- **Function Summary:** Registers a new AI architecture entry in the registry (e.g. YOLOv11 Tree Detector, ResNet Species Classifier, UNet Canopy Segmenter).
- **Authorization:** `permission:ai_models.manage`
- **Request Payload Schema:**
  ```json
  {
    "model_name": "string (required, max:100)",
    "model_type": "string (required, in:detection,classification,segmentation,height_estimation,age_estimation)",
    "description": "string (optional, max:1000)",
    "task_target": "string (required, max:100)"
  }
  ```
- **Response Structure & Status:** `201 Created`.

#### 9.2 `PATCH /api/v1/ai-models/{model}` (Update AI Model)
- **Method & Path:** `PATCH /api/v1/ai-models/{model}`
- **Function Summary:** Modifies AI model metadata, active status, or documentation link.
- **Authorization:** `permission:ai_models.manage`
- **Response Structure & Status:** `200 OK`.

#### 9.3 `DELETE /api/v1/ai-models/{model}` (Soft Delete AI Model)
- **Method & Path:** `DELETE /api/v1/ai-models/{model}`
- **Function Summary:** Soft-deletes AI model registry entity (`deleted_at = NOW()`). Rejects if versions of this model are currently deployed in production.
- **Authorization:** `permission:ai_models.manage`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

#### 9.4 `POST /api/v1/ai-models/{model}/versions` (Register Model Version)
- **Method & Path:** `POST /api/v1/ai-models/{model}/versions`
- **Function Summary:** Registers a new trained weights checkpoint, architecture hyperparameters, and validation benchmark scores.
- **Authorization:** `permission:ai_models.manage`
- **Request Payload Schema:**
  ```json
  {
    "version_tag": "string (required, max:50, e.g. v2.1.0)",
    "weights_uri": "string (required, max:500)",
    "framework": "string (required, in:onnx,pytorch,tensorrt)",
    "input_resolution": "integer (required, default:640)",
    "metrics": "object (required, containing map50, precision, recall, f1)",
    "training_provenance": "object|null (optional, external dataset provenance metadata)"
  }
  ```
- **Response Structure & Status:** `201 Created`.

#### 9.5 `PATCH /api/v1/ai-models/{model}/versions/{version}` (Update Version Details)
- **Method & Path:** `PATCH /api/v1/ai-models/{model}/versions/{version}`
- **Function Summary:** Updates version release notes, benchmark evaluations, or deprecation notices.
- **Authorization:** `permission:ai_models.manage`
- **Response Structure & Status:** `200 OK`.

#### 9.6 `DELETE /api/v1/ai-models/{model}/versions/{version}` (Soft Delete Version)
- **Method & Path:** `DELETE /api/v1/ai-models/{model}/versions/{version}`
- **Function Summary:** Soft-deletes model version (`deleted_at = NOW()`). Active deployed version cannot be deleted.
- **Authorization:** `permission:ai_models.manage`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

#### 9.7 `PATCH /api/v1/admin/ai-services/{service}` (Update AI Service Config)
- **Method & Path:** `PATCH /api/v1/admin/ai-services/{service}`
- **Function Summary:** Updates FastAPI backend endpoint URL, timeout limit, or concurrency threshold.
- **Authorization:** `permission:ai_services.manage`
- **Response Structure & Status:** `200 OK`.

#### 9.8 `DELETE /api/v1/admin/ai-services/{service}` (Soft Delete AI Service)
- **Method & Path:** `DELETE /api/v1/admin/ai-services/{service}`
- **Function Summary:** Soft-deletes registered AI service worker (`deleted_at = NOW()`).
- **Authorization:** `permission:ai_services.manage`
- **Response Structure & Status:** `204 No Content`.

#### 9.9 `DELETE /api/v1/processing-jobs/{job}` (Soft Delete Processing Job)
- **Method & Path:** `DELETE /api/v1/processing-jobs/{job}`
- **Function Summary:** Soft-deletes a completed or cancelled processing job record (`deleted_at = NOW()`). Running jobs must be cancelled before deletion.
- **Authorization:** `permission:processing_jobs.manage`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

---

### Module 10: Botanical Taxonomy, Tree Observations & Measurements

#### 10.1 `GET /api/v1/mangrove-species` (Taxonomic Catalog)
- **Method & Path:** `GET /api/v1/mangrove-species`
- **Function Summary:** Catalog of all scientific mangrove species supported by the classification engine (Rhizophora apiculata, Avicennia marina, Bruguiera gymnorhiza, Sonneratia alba, etc.).
- **Authorization:** `auth:sanctum`
- **Query Parameters:** `search`, `family`, `iucn_status`, `page`, `per_page`
- **Response Structure & Status:** `200 OK`.

#### 10.2 `POST /api/v1/mangrove-species` (Add Species Entry)
- **Method & Path:** `POST /api/v1/mangrove-species`
- **Function Summary:** Extends taxonomic catalog with scientific name, local name, family, IUCN status, and allometric growth formulas.
- **Authorization:** `permission:settings.manage`
- **Request Payload Schema:**
  ```json
  {
    "scientific_name": "string (required, max:150, unique)",
    "common_name": "string (required, max:150)",
    "local_name": "string (optional, max:150)",
    "family": "string (required, max:100)",
    "iucn_status": "string (required, in:LC,NT,VU,EN,CR,EW,EX,DD)",
    "growth_rate_cm_year": "number (optional, min:0)",
    "allometric_formula": "object (optional JSON formula params)"
  }
  ```
- **Response Structure & Status:** `201 Created`.

#### 10.3 `PATCH /api/v1/mangrove-species/{id}` (Update Species Entry)
- **Method & Path:** `PATCH /api/v1/mangrove-species/{id}`
- **Function Summary:** Updates species common name, conservation status, or allometric coefficients.
- **Authorization:** `permission:settings.manage`
- **Response Structure & Status:** `200 OK`.

#### 10.4 `DELETE /api/v1/mangrove-species/{id}` (Soft Delete Species)
- **Method & Path:** `DELETE /api/v1/mangrove-species/{id}`
- **Function Summary:** Soft-deletes species taxonomy record (`deleted_at = NOW()`). Rejects if referenced in active survey results.
- **Authorization:** `permission:settings.manage`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

#### 10.5 `PATCH /api/v1/tree-observations/{tree}` (Field Correction of Tree Record)
- **Method & Path:** `PATCH /api/v1/tree-observations/{tree}`
- **Function Summary:** Field researcher manual adjustment of GPS point, crown diameter, health status, or verification flag for an AI-detected tree.
- **Authorization:** `permission:results.manage` or `permission:validation.decide`
- **Request Payload Schema:**
  ```json
  {
    "latitude": "number (optional, min:-90, max:90)",
    "longitude": "number (optional, min:-180, max:180)",
    "crown_diameter_m": "number (optional, min:0.1, max:50.0)",
    "health_status": "string (optional, in:healthy,stressed,dead,degraded)",
    "notes": "string (optional, max:500)"
  }
  ```
- **Response Structure & Status:** `200 OK`.

#### 10.6 `DELETE /api/v1/tree-observations/{tree}` (Soft Delete False Observation)
- **Method & Path:** `DELETE /api/v1/tree-observations/{tree}`
- **Function Summary:** Soft-deletes false detection / artifact observation (`deleted_at = NOW()`). Automatically decrements the active mission tree count summary.
- **Authorization:** `permission:results.manage`
- **Response Structure & Status:** `204 No Content`.

---

### Module 11: Geospatial Layers & Photogrammetry Products

#### 11.1 `GET /api/v1/geospatial-layers/{id}` (Single Layer Metadata)
- **Method & Path:** `GET /api/v1/geospatial-layers/{id}`
- **Function Summary:** Retrieves tile server URL, bounding box, color ramp, and legend for a published layer.
- **Authorization:** `permission:results.read`
- **Response Structure & Status:** `200 OK`.

#### 11.2 `PATCH /api/v1/geospatial-layers/{id}` (Update Layer Style)
- **Method & Path:** `PATCH /api/v1/geospatial-layers/{id}`
- **Function Summary:** Updates opacity, color ramp palette, layer order, or display title.
- **Authorization:** `permission:processing_jobs.manage`
- **Response Structure & Status:** `200 OK`.

#### 11.3 `DELETE /api/v1/geospatial-layers/{id}` (Soft Delete Layer)
- **Method & Path:** `DELETE /api/v1/geospatial-layers/{id}`
- **Function Summary:** Soft-deletes geospatial layer (`deleted_at = NOW()`).
- **Authorization:** `permission:processing_jobs.manage`
- **Response Structure & Status:** `204 No Content`.

#### 11.4 `GET /api/v1/missions/{mission}/photogrammetry` (List Photogrammetry Outputs)
- **Method & Path:** `GET /api/v1/missions/{mission}/photogrammetry`
- **Function Summary:** Lists orthomosaics, DSM, DTM, CHM, and 3D point cloud assets produced for a mission.
- **Authorization:** `permission:results.read`
- **Response Structure & Status:** `200 OK`.

#### 11.5 `DELETE /api/v1/photogrammetry/{id}` (Soft Delete Photogrammetry Product)
- **Method & Path:** `DELETE /api/v1/photogrammetry/{id}`
- **Function Summary:** Soft-deletes orthomosaic or surface model asset (`deleted_at = NOW()`).
- **Authorization:** `permission:processing_jobs.manage`
- **Response Structure & Status:** `204 No Content`.

---

### Module 12: Field Validation Sessions & Ground Truth

#### 12.1 `PATCH /api/v1/validation-sessions/{session}` (Update Validation Session)
- **Method & Path:** `PATCH /api/v1/validation-sessions/{session}`
- **Function Summary:** Updates field validation sampling strategy, notes, or assigned validators.
- **Authorization:** `permission:validation.create`
- **Response Structure & Status:** `200 OK`.

#### 12.2 `DELETE /api/v1/validation-sessions/{session}` (Soft Delete Validation Session)
- **Method & Path:** `DELETE /api/v1/validation-sessions/{session}`
- **Function Summary:** Soft-deletes validation session (`deleted_at = NOW()`). Completed validation sessions cannot be deleted if referenced in certified reports.
- **Authorization:** `permission:validation.create`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

#### 12.3 `PATCH /api/v1/ground-truth/{id}` (Update Ground Truth Record)
- **Method & Path:** `PATCH /api/v1/ground-truth/{id}`
- **Function Summary:** Corrects field-measured DBH, tree height, species identification, or GPS point.
- **Authorization:** `permission:validation.record_ground_truth`
- **Response Structure & Status:** `200 OK`.

#### 12.4 `DELETE /api/v1/ground-truth/{id}` (Soft Delete Ground Truth Record)
- **Method & Path:** `DELETE /api/v1/ground-truth/{id}`
- **Function Summary:** Soft-deletes field ground truth measurement (`deleted_at = NOW()`).
- **Authorization:** `permission:validation.record_ground_truth`
- **Response Structure & Status:** `204 No Content`.

#### 12.5 `DELETE /api/v1/validation-decisions/{id}` (Retract Validation Decision)
- **Method & Path:** `DELETE /api/v1/validation-decisions/{id}`
- **Function Summary:** Retracts and soft-deletes a matched/corrected validation decision, returning the AI tree observation to unverified status.
- **Authorization:** `permission:validation.decide`
- **Response Structure & Status:** `204 No Content`.

---

### Module 13: Reports, Audited Exports & Governance

#### 13.1 `PUT /api/v1/reports/{report}` (Full Report Replacement)
- **Method & Path:** `PUT /api/v1/reports/{report}`
- **Function Summary:** Full replace of report title, executive summary, methodology text, and included metric widgets.
- **Authorization:** `permission:reports.create`
- **Response Structure & Status:** `200 OK`.

#### 13.2 `DELETE /api/v1/reports/{report}` (Soft Delete Report)
- **Method & Path:** `DELETE /api/v1/reports/{report}`
- **Function Summary:** Soft-deletes a report document (`deleted_at = NOW()`). Officially certified / locked reports cannot be deleted.
- **Authorization:** `permission:reports.create`
- **Response Structure & Status:** `204 No Content` / `409 Conflict`.

#### 13.3 `DELETE /api/v1/exported-files/{exportedFile}` (Soft Delete Export Artifact)
- **Method & Path:** `DELETE /api/v1/exported-files/{exportedFile}`
- **Function Summary:** Soft-deletes exported file metadata record (`deleted_at = NOW()`) and invalidates download URLs.
- **Authorization:** `permission:exports.download`
- **Response Structure & Status:** `204 No Content`.

---

### Module 14: Dashboards, Shares, Notifications & System Settings

#### 14.2 `PATCH /api/v1/share-links/{id}` (Update Share Link)
- **Method & Path:** `PATCH /api/v1/share-links/{id}`
- **Function Summary:** Updates expiration date, access restrictions, or notes for an existing public share link.
- **Authorization:** `permission:results.read`
- **Response Structure & Status:** `200 OK`.

#### 14.3 `DELETE /api/v1/notifications/{notification}` (Dismiss/Soft Delete Notification)
- **Method & Path:** `DELETE /api/v1/notifications/{notification}`
- **Function Summary:** Soft-deletes a notification entry from the user's inbox (`deleted_at = NOW()`).
- **Authorization:** `permission:notifications.read`
- **Response Structure & Status:** `204 No Content`.

#### 14.4 `PATCH /api/v1/settings/{key}` (Partial System Setting Update)
- **Method & Path:** `PATCH /api/v1/settings/{key}`
- **Function Summary:** Updates specific nested keys in a JSON configuration setting without replacing the entire configuration tree.
- **Authorization:** `permission:settings.manage`
- **Response Structure & Status:** `200 OK`.

#### 14.5 `DELETE /api/v1/settings/{key}` (Reset Setting to Default)
- **Method & Path:** `DELETE /api/v1/settings/{key}`
- **Function Summary:** Soft-deletes tenant setting override (`deleted_at = NOW()`), reverting to system default values.
- **Authorization:** `permission:settings.manage`
- **Response Structure & Status:** `204 No Content`.

---

## 3. Comprehensive API Endpoint Inventory

The following table categorizes all current and proposed endpoints across the system:

| Endpoint ID | Method | Path | Function Summary | Auth / Permission | Soft Delete Handling |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **SYS-01** | `GET` | `/api/v1/health` | Service health status | Public | N/A |
| **SYS-02** | `GET` | `/api/v1/meta/capabilities` | API capabilities & versions | Public | N/A |
| **AUTH-01** | `POST` | `/api/v1/auth/login` | Email/password login | Public (Throttled) | Rejects soft-deleted users |
| **AUTH-02** | `GET` | `/api/v1/auth/me` | Authenticated profile | `auth:sanctum` | Active users only |
| **AUTH-03** | `POST` | `/api/v1/auth/logout` | Revoke current token | `auth:sanctum` | N/A |
| **AUTH-04** | `POST` | `/api/v1/auth/refresh` | Refresh Sanctum session | `auth:sanctum` | Active users only |
| **AUTH-05** | `PUT` | `/api/v1/auth/password` | Change user password | `auth:sanctum` | Active users only |
| **AUTH-06** | `POST` | `/api/v1/auth/password/forgot` | Issue reset password token | Public (Throttled) | Active users only |
| **AUTH-07** | `POST` | `/api/v1/auth/password/reset` | Complete password reset | Public (Throttled) | Active users only |
| **AUTH-08** | `GET` | `/api/v1/auth/permissions` | Effective RBAC permissions | `auth:sanctum` | Active users only |
| **USER-SET-01**| `GET` | `/api/v1/user/settings` | Retrieve user preferences | `auth:sanctum` | Active users only |
| **USER-SET-02**| `PUT` | `/api/v1/user/settings` | Save user preferences | `auth:sanctum` | Active users only |
| **AVATAR-01**| `POST` | `/api/v1/users/{user}/avatar` | Upload profile avatar | `auth:sanctum` | Active users only |
| **AVATAR-02**| `DELETE`| `/api/v1/users/{user}/avatar` | *(New)* Remove profile avatar | `auth:sanctum` | Unlinks avatar |
| **ORG-01** | `GET` | `/api/v1/organizations` | List organizations | `organizations.manage` | Filters `deleted_at IS NULL` |
| **ORG-02** | `POST` | `/api/v1/organizations` | Create organization | `organizations.manage` | Initializes `deleted_at IS NULL` |
| **ORG-03** | `GET` | `/api/v1/organizations/{id}` | Organization detail | `organizations.manage` | Filters `deleted_at IS NULL` |
| **ORG-04** | `PATCH` | `/api/v1/organizations/{id}` | Update organization | `organizations.manage` | Active organizations only |
| **ORG-05** | `DELETE`| `/api/v1/organizations/{id}` | *(New)* Soft-delete organization | `organizations.manage` | Sets `deleted_at IS NOT NULL` |
| **ORG-REQ-01**| `POST`| `/api/v1/organization-requests` | Public registration request | Public (Throttled) | Initializes `deleted_at IS NULL` |
| **ORG-REQ-02**| `GET` | `/api/v1/organization-requests` | List registration requests | `organizations.manage` | Filters `deleted_at IS NULL` |
| **ORG-REQ-03**| `POST`| `/api/v1/organization-requests/{id}/approve` | Approve registration request | `organizations.manage` | Active requests only |
| **ORG-REQ-04**| `POST`| `/api/v1/organization-requests/{id}/reject` | Reject registration request | `organizations.manage` | Active requests only |
| **ORG-REQ-05**| `PATCH`| `/api/v1/organization-requests/{id}` | *(New)* Update request info | `organizations.manage` | Active requests only |
| **ORG-REQ-06**| `DELETE`| `/api/v1/organization-requests/{id}` | *(New)* Cancel request | `organizations.manage` | Sets `deleted_at IS NOT NULL` |
| **USR-01** | `GET` | `/api/v1/users` | List tenant users | `users.manage` | Filters `deleted_at IS NULL` |
| **USR-02** | `POST` | `/api/v1/users` | Register tenant user | `users.manage` | Initializes `deleted_at IS NULL` |
| **USR-03** | `GET` | `/api/v1/users/{id}` | User profile detail | `users.manage` | Filters `deleted_at IS NULL` |
| **USR-04** | `PATCH` | `/api/v1/users/{id}` | Update user attributes | `users.manage` | Active users only |
| **USR-05** | `POST` | `/api/v1/users/{id}/activation` | Toggle active status | `users.manage` | Active users only |
| **USR-06** | `PUT` | `/api/v1/users/{id}` | *(New)* Full profile replace | `users.manage` | Active users only |
| **USR-07** | `DELETE`| `/api/v1/users/{id}` | *(New)* Soft-delete user | `users.manage` | Sets `deleted_at IS NOT NULL` |
| **RBAC-01** | `GET` | `/api/v1/roles` | List available roles | `roles.manage` | Filters `deleted_at IS NULL` |
| **RBAC-02** | `GET` | `/api/v1/permissions` | List system permissions | `permissions.manage` | Filters `deleted_at IS NULL` |
| **RBAC-03** | `PUT` | `/api/v1/users/{id}/roles` | Assign roles to user | `roles.manage` | Active users only |
| **RBAC-04** | `PUT` | `/api/v1/roles/{id}/permissions` | Assign permissions to role | `roles.manage` | Active roles only |
| **RBAC-05** | `GET` | `/api/v1/roles/{id}/permissions` | View role permissions | `roles.manage` | Active roles only |
| **RBAC-06** | `POST` | `/api/v1/roles` | *(New)* Create custom role | `roles.manage` | Initializes `deleted_at IS NULL` |
| **RBAC-07** | `PATCH` | `/api/v1/roles/{id}` | *(New)* Update role attributes | `roles.manage` | Active roles only |
| **RBAC-08** | `DELETE`| `/api/v1/roles/{id}` | *(New)* Soft-delete custom role | `roles.manage` | Sets `deleted_at IS NOT NULL` |
| **SITE-01** | `GET` | `/api/v1/sites` | List survey sites | `sites.read` | Filters `deleted_at IS NULL` |
| **SITE-02** | `POST` | `/api/v1/sites` | Register survey site | `sites.manage` | Initializes `deleted_at IS NULL` |
| **SITE-03** | `GET` | `/api/v1/sites/{id}` | Site detail & stats | `sites.read` | Filters `deleted_at IS NULL` |
| **SITE-04** | `PATCH` | `/api/v1/sites/{id}` | Partial site update | `sites.manage` | Active sites only |
| **SITE-05** | `DELETE`| `/api/v1/sites/{id}` | Soft-delete survey site | `sites.manage` | Sets `deleted_at IS NOT NULL` |
| **SITE-06** | `PUT` | `/api/v1/sites/{id}` | *(New)* Full site replace | `sites.manage` | Active sites only |
| **BOUND-01**| `GET` | `/api/v1/sites/{id}/boundaries`| List boundaries for site | `sites.read` | Filters `deleted_at IS NULL` |
| **BOUND-02**| `POST` | `/api/v1/sites/{id}/boundaries`| Create site boundary | `boundaries.manage` | Initializes `deleted_at IS NULL` |
| **BOUND-03**| `PATCH` | `/api/v1/boundaries/{id}` | Update boundary polygon | `boundaries.manage` | Active boundaries only |
| **BOUND-04**| `GET` | `/api/v1/boundaries/{id}` | *(New)* Boundary detail | `sites.read` | Filters `deleted_at IS NULL` |
| **BOUND-05**| `PUT` | `/api/v1/boundaries/{id}` | *(New)* Full boundary replace | `boundaries.manage` | Active boundaries only |
| **BOUND-06**| `DELETE`| `/api/v1/boundaries/{id}` | *(New)* Soft-delete boundary | `boundaries.manage` | Sets `deleted_at IS NOT NULL` |
| **PLOT-01** | `GET` | `/api/v1/sites/{id}/plots` | List monitoring plots | `sites.read` | Filters `deleted_at IS NULL` |
| **PLOT-02** | `POST` | `/api/v1/sites/{id}/plots` | Create monitoring plot | `plots.manage` | Initializes `deleted_at IS NULL` |
| **PLOT-03** | `PATCH` | `/api/v1/plots/{id}` | Update monitoring plot | `plots.manage` | Active plots only |
| **PLOT-04** | `GET` | `/api/v1/plots/{id}` | *(New)* Plot detail | `sites.read` | Filters `deleted_at IS NULL` |
| **PLOT-05** | `PUT` | `/api/v1/plots/{id}` | *(New)* Full plot replace | `plots.manage` | Active plots only |
| **PLOT-06** | `DELETE`| `/api/v1/plots/{id}` | *(New)* Soft-delete plot | `plots.manage` | Sets `deleted_at IS NOT NULL` |
| **DRONE-01**| `GET` | `/api/v1/drones` | List drone hardware | `drones.read` | Filters `deleted_at IS NULL` |
| **DRONE-02**| `POST` | `/api/v1/drones` | Register drone unit | `drones.manage` | Initializes `deleted_at IS NULL` |
| **DRONE-03**| `GET` | `/api/v1/drones/{id}` | Drone detail & specs | `drones.read` | Filters `deleted_at IS NULL` |
| **DRONE-04**| `PATCH` | `/api/v1/drones/{id}` | Update drone specs | `drones.manage` | Active drones only |
| **DRONE-05**| `PUT` | `/api/v1/drones/{id}` | *(New)* Full drone replace | `drones.manage` | Active drones only |
| **DRONE-06**| `DELETE`| `/api/v1/drones/{id}` | *(New)* Soft-delete drone | `drones.manage` | Sets `deleted_at IS NOT NULL` |
| **SENSOR-01**| `POST`| `/api/v1/drones/{id}/sensors`| Attach sensor to drone | `sensors.manage` | Initializes `deleted_at IS NULL` |
| **SENSOR-02**| `PATCH`| `/api/v1/sensors/{id}` | Update sensor specs | `sensors.manage` | Active sensors only |
| **SENSOR-03**| `GET` | `/api/v1/drones/{id}/sensors`| *(New)* List drone sensors | `sensors.manage` | Filters `deleted_at IS NULL` |
| **SENSOR-04**| `GET` | `/api/v1/sensors/{id}` | *(New)* Sensor detail | `sensors.manage` | Filters `deleted_at IS NULL` |
| **SENSOR-05**| `PUT` | `/api/v1/sensors/{id}` | *(New)* Full sensor replace | `sensors.manage` | Active sensors only |
| **SENSOR-06**| `DELETE`| `/api/v1/sensors/{id}` | *(New)* Soft-delete sensor | `sensors.manage` | Sets `deleted_at IS NOT NULL` |
| **CAL-01** | `POST` | `/api/v1/sensors/{id}/calibrations` | Log calibration | `sensor_calibrations.manage` | Initializes `deleted_at IS NULL` |
| **CAL-02** | `GET` | `/api/v1/sensors/{id}/calibrations` | List sensor calibrations | `sensor_calibrations.manage` | Filters `deleted_at IS NULL` |
| **CAL-03** | `GET` | `/api/v1/calibrations` | Global calibrations index | `sensor_calibrations.manage` | Filters `deleted_at IS NULL` |
| **CAL-04** | `GET` | `/api/v1/calibrations/{id}` | *(New)* Calibration detail | `sensor_calibrations.manage` | Filters `deleted_at IS NULL` |
| **CAL-05** | `PATCH` | `/api/v1/calibrations/{id}` | *(New)* Update calibration | `sensor_calibrations.manage` | Active calibrations only |
| **CAL-06** | `DELETE`| `/api/v1/calibrations/{id}` | *(New)* Soft-delete calibration | `sensor_calibrations.manage` | Sets `deleted_at IS NOT NULL` |
| **BAT-01** | `GET` | `/api/v1/batteries` | List battery units | `batteries.read` | Filters `deleted_at IS NULL` |
| **BAT-02** | `POST` | `/api/v1/batteries` | Register battery pack | `batteries.read` | Initializes `deleted_at IS NULL` |
| **BAT-04** | `GET` | `/api/v1/batteries/{id}` | *(New)* Battery detail | `batteries.read` | Filters `deleted_at IS NULL` |
| **BAT-05** | `PATCH` | `/api/v1/batteries/{id}` | *(New)* Update battery health | `batteries.read` | Active batteries only |
| **BAT-06** | `DELETE`| `/api/v1/batteries/{id}` | *(New)* Soft-delete battery | `batteries.read` | Sets `deleted_at IS NOT NULL` |
| **MSN-01** | `GET` | `/api/v1/missions` | List survey missions | `missions.read` | Filters `deleted_at IS NULL` |
| **MSN-02** | `POST` | `/api/v1/missions` | Create survey mission | `missions.create` | Initializes `deleted_at IS NULL` |
| **MSN-03** | `GET` | `/api/v1/missions/{id}` | Mission detail & summary | `missions.read` | Filters `deleted_at IS NULL` |
| **MSN-04** | `PATCH` | `/api/v1/missions/{id}` | Update mission details | `missions.update` | Active missions only |
| **MSN-05** | `DELETE`| `/api/v1/missions/{id}` | Soft-delete mission | `missions.delete` | Sets `deleted_at IS NOT NULL` |
| **MSN-06** | `POST` | `/api/v1/missions/{id}/approve`| Approve planned mission | `missions.approve` | Active missions only |
| **MSN-07** | `POST` | `/api/v1/missions/{id}/start` | Start survey mission | `missions.update` | Active missions only |
| **MSN-08** | `POST` | `/api/v1/missions/{id}/complete`| Complete mission | `missions.complete` | Active missions only |
| **MSN-09** | `PUT` | `/api/v1/missions/{id}` | *(New)* Full mission replace | `missions.update` | Active missions only |
| **TEAM-01** | `PUT` | `/api/v1/missions/{id}/team` | Sync mission team members | `mission_team.manage` | Replaces active list |
| **TEAM-02** | `GET` | `/api/v1/mission-team-candidates` | List eligible pilots/researchers | `missions.create` | Active users only |
| **TEAM-03** | `DELETE`| `/api/v1/missions/{id}/team/{user}` | *(New)* Remove team member | `mission_team.manage` | Sets `deleted_at IS NOT NULL` |
| **FLT-01** | `GET` | `/api/v1/missions/{id}/flights` | List mission flight sorties | `flights.read` | Filters `deleted_at IS NULL` |
| **FLT-02** | `POST` | `/api/v1/missions/{id}/flights` | Create flight sortie | `flights.create` | Initializes `deleted_at IS NULL` |
| **FLT-03** | `GET` | `/api/v1/flights/{id}` | Flight sortie detail | `flights.read` | Filters `deleted_at IS NULL` |
| **FLT-04** | `PATCH` | `/api/v1/flights/{id}` | Update flight sortie | `flights.update` | Active flights only |
| **FLT-05** | `POST` | `/api/v1/flights/{id}/start` | Mark flight airborne | `flights.start` | Active flights only |
| **FLT-06** | `POST` | `/api/v1/flights/{id}/complete` | Mark flight completed | `flights.complete` | Active flights only |
| **FLT-07** | `POST` | `/api/v1/flights/{id}/fail` | Record flight failure | `flights.complete` | Active flights only |
| **FLT-08** | `PUT` | `/api/v1/flights/{id}` | *(New)* Full flight replace | `flights.update` | Active flights only |
| **FLT-09** | `DELETE`| `/api/v1/flights/{id}` | *(New)* Soft-delete flight | `flights.update` | Sets `deleted_at IS NOT NULL` |
| **WPT-01** | `PUT` | `/api/v1/flights/{id}/waypoints` | Sync flight waypoint route | `flights.update` | Replaces active path |
| **WPT-02** | `GET` | `/api/v1/flights/{id}/waypoints` | *(New)* Retrieve waypoints | `flights.read` | Filters `deleted_at IS NULL` |
| **CHK-01** | `POST` | `/api/v1/flights/{id}/checklists` | Submit pre/post checklist | `checklists.submit` | Initializes `deleted_at IS NULL` |
| **CHK-02** | `GET` | `/api/v1/flights/{id}/checklists` | *(New)* View checklists | `flights.read` | Filters `deleted_at IS NULL` |
| **CHK-03** | `PATCH` | `/api/v1/flights/{id}/checklists/{chk}` | *(New)* Update checklist | `checklists.submit` | Active checklists only |
| **MEDIA-01**| `GET` | `/api/v1/flights/{id}/media` | List flight media assets | `media.read` | Filters `deleted_at IS NULL` |
| **MEDIA-02**| `POST` | `/api/v1/flights/{id}/media/uploads` | Initiate media upload | `media.upload` | Initializes `deleted_at IS NULL` |
| **MEDIA-03**| `POST` | `/api/v1/media/uploads/{id}/complete` | Finalize media upload | `media.upload` | Registers asset |
| **MEDIA-04**| `GET` | `/api/v1/media/{id}` | Media metadata | `media.read` | Filters `deleted_at IS NULL` |
| **MEDIA-05**| `POST` | `/api/v1/media/{id}/download` | Issue audited download URL | `media.read` | Active media only |
| **MEDIA-06**| `PATCH` | `/api/v1/media/{id}/quality` | Quality review & rating | `media.quality_review`| Active media only |
| **MEDIA-07**| `DELETE`| `/api/v1/media/{id}` | Soft-delete media asset | `media.upload` | Sets `deleted_at IS NOT NULL` |
| **MEDIA-08**| `PUT` | `/api/v1/media/{id}` | *(New)* Full media replace | `media.upload` | Active media only |
| **MEDIA-09**| `DELETE`| `/api/v1/media/uploads/{id}` | *(New)* Cancel upload session | `media.upload` | Cleans up session |
| **SDS-01** | `POST` | `/api/v1/flights/{id}/sensor-datasets/uploads` | Initiate raw sensor upload | `media.upload` | Initializes `deleted_at IS NULL` |
| **SDS-02** | `POST` | `/api/v1/sensor-datasets/uploads/{id}/complete` | Finalize sensor dataset | `media.upload` | Registers dataset |
| **SDS-03** | `GET` | `/api/v1/flights/{id}/sensor-datasets` | *(New)* List sensor files | `media.read` | Filters `deleted_at IS NULL` |
| **SDS-04** | `GET` | `/api/v1/sensor-datasets/{id}` | *(New)* Sensor dataset detail | `media.read` | Filters `deleted_at IS NULL` |
| **SDS-05** | `PATCH` | `/api/v1/sensor-datasets/{id}` | Planned metadata update | — | Route not implemented |
| **SDS-06** | `DELETE`| `/api/v1/sensor-datasets/{id}` | Planned dataset soft delete | — | Route not implemented |
| **SDS-07** | `GET` | `/api/v1/sensor-datasets` | List accessible datasets | `media.read` | Org-scoped E57 + sensor files |
| **SDS-08** | `GET` | `/api/v1/missions/{id}/sensor-datasets` | List mission datasets | `media.read` | Org-scoped mission view |
| **SDS-09** | `POST` | `/api/v1/sensor-datasets/{id}/spatial/process` | Dispatch/retry E57 processing | `media.upload` | Queues `ExecuteSpatialProcessingJob` |
| **SDS-10** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/status` | Poll spatial job progress | `media.read` | Syncs status from spatial engine |
| **SDS-11** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/manifest` | Dataset spatial manifest | `media.read` | Dataset-scoped paths & profile |
| **SDS-12** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/analysis` | Authoritative spatial analysis | `media.read` | Scans, points, species, stats |
| **SDS-13** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/scenes` | Panorama cubemap scenes | `media.read` | Scene poses & asset URLs |
| **SDS-14** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/scenes/{scene}/tree-observations` | Scene projected overlays | `media.read` | Bbox & ray projection per tree |
| **SDS-15** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/point-cloud` | Point-cloud metadata & bounds | `media.read` | Preview stride & bounds |
| **SDS-16** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/trees` | Segmented tree records | `media.read` | Active trees & measurements |
| **SDS-17** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/trees/{tree}` | Single tree detail | `media.read` | Height, DBH, age, provenance |
| **SDS-18** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/tree-instances-preview` | 3D overlay hulls/points | `media.read` | Normalized overlay geometries |
| **SDS-19** | `GET` | `/api/v1/sensor-datasets/{id}/spatial/assets/{asset}` | Authenticated artifact stream | Signed / `media.read` | Proxies PLY, JPG, JSON cleanly |
| **SDS-20** | `POST/PUT` | `/api/v1/sensor-datasets/{id}/spatial/trees/{tree}/{measure-height\|measure-diameter\|species\|age}` | Interactive spatial updates | `media.upload` | Proxies to Python spatial service |
| **JOB-01** | `GET` | `/api/v1/processing-jobs` | List AI batch jobs | `processing_jobs.manage` | Filters `deleted_at IS NULL` |
| **JOB-02** | `POST` | `/api/v1/processing-jobs` | Dispatch batch AI job | `processing_jobs.create` | Initializes `deleted_at IS NULL` |
| **JOB-03** | `GET` | `/api/v1/processing-jobs/{id}` | Job progress & logs | `processing_jobs.manage` | Filters `deleted_at IS NULL` |
| **JOB-04** | `POST` | `/api/v1/processing-jobs/{id}/retry` | Retry failed job | `processing_jobs.create` | Active jobs only |
| **JOB-05** | `POST` | `/api/v1/processing-jobs/{id}/cancel` | Abort running job | `processing_jobs.manage` | Active jobs only |
| **JOB-06** | `DELETE`| `/api/v1/processing-jobs/{id}` | *(New)* Soft-delete job record | `processing_jobs.manage` | Sets `deleted_at IS NOT NULL` |
| **MODEL-01**| `GET` | `/api/v1/ai-models` | List registered AI models | `ai_models.read` | Filters `deleted_at IS NULL` |
| **MODEL-02**| `GET` | `/api/v1/ai-models/{id}` | Model detail & versions | `ai_models.read` | Filters `deleted_at IS NULL` |
| **MODEL-03**| `POST` | `/api/v1/ai-models/{id}/versions/{v}/deploy` | Deploy version to prod | `ai_models.manage` | Active models only |
| **MODEL-04**| `POST` | `/api/v1/ai-models` | *(New)* Register AI model | `ai_models.manage` | Initializes `deleted_at IS NULL` |
| **MODEL-05**| `PATCH` | `/api/v1/ai-models/{id}` | *(New)* Update model details | `ai_models.manage` | Active models only |
| **MODEL-06**| `DELETE`| `/api/v1/ai-models/{id}` | *(New)* Soft-delete AI model | `ai_models.manage` | Sets `deleted_at IS NOT NULL` |
| **MODEL-07**| `POST` | `/api/v1/ai-models/{id}/versions` | *(New)* Register model weights | `ai_models.manage` | Initializes `deleted_at IS NULL` |
| **MODEL-08**| `PATCH` | `/api/v1/ai-models/{id}/versions/{v}` | *(New)* Update version metrics| `ai_models.manage` | Active versions only |
| **MODEL-09**| `DELETE`| `/api/v1/ai-models/{id}/versions/{v}` | *(New)* Soft-delete version | `ai_models.manage` | Sets `deleted_at IS NOT NULL` |
| **AISVC-01**| `GET` | `/api/v1/admin/ai-services` | AI inference server status | `ai_services.manage` | Filters `deleted_at IS NULL` |
| **AISVC-02**| `POST` | `/api/v1/admin/ai-services` | Register AI service worker | `ai_services.manage` | Initializes `deleted_at IS NULL` |
| **AISVC-03**| `POST` | `/api/v1/admin/ai-services/{id}/test` | Health-check worker ping | `ai_services.manage` | Active services only |
| **AISVC-04**| `POST` | `/api/v1/admin/ai-services/{id}/synchronize` | Sync worker capabilities | `ai_services.manage` | Active services only |
| **AISVC-05**| `POST` | `/api/v1/admin/ai-services/{id}/credentials` | Rotate worker API secret | `ai_services.manage` | Active services only |
| **AISVC-06**| `PATCH` | `/api/v1/admin/ai-services/{id}` | *(New)* Update service config | `ai_services.manage` | Active services only |
| **AISVC-07**| `DELETE`| `/api/v1/admin/ai-services/{id}` | *(New)* Soft-delete service | `ai_services.manage` | Sets `deleted_at IS NOT NULL` |
| **TREE-01** | `GET` | `/api/v1/tree-observations` | Paginated detected trees | `results.read` | Filters `deleted_at IS NULL` |
| **TREE-02** | `GET` | `/api/v1/tree-observations/{id}` | Single tree observation | `results.read` | Filters `deleted_at IS NULL` |
| **TREE-03** | `GET` | `/api/v1/missions/{id}/trees.geojson` | GeoJSON FeatureCollection | `results.read` | Filters `deleted_at IS NULL` |
| **TREE-04** | `PATCH` | `/api/v1/tree-observations/{id}` | *(New)* Field correct tree | `results.manage` | Active trees only |
| **TREE-05** | `DELETE`| `/api/v1/tree-observations/{id}` | *(New)* Soft-delete false tree | `results.manage` | Sets `deleted_at IS NOT NULL` |
| **COUNT-01**| `GET` | `/api/v1/missions/{id}/tree-counts` | Aggregated counts by species | `results.read` | Computes active only |
| **RESULT-01**| `GET`| `/api/v1/tree-observations/{id}/species` | Species predictions | `results.read` | Filters `deleted_at IS NULL` |
| **RESULT-02**| `GET`| `/api/v1/tree-observations/{id}/heights` | Canopy height predictions | `results.read` | Filters `deleted_at IS NULL` |
| **RESULT-03**| `GET`| `/api/v1/tree-observations/{id}/ages` | Estimated age predictions | `results.read` | Filters `deleted_at IS NULL` |
| **TAXON-01**| `GET` | `/api/v1/mangrove-species` | *(New)* Botanical catalog | `auth:sanctum` | Filters `deleted_at IS NULL` |
| **TAXON-02**| `POST` | `/api/v1/mangrove-species` | *(New)* Add mangrove species | `settings.manage` | Initializes `deleted_at IS NULL` |
| **TAXON-03**| `PATCH`| `/api/v1/mangrove-species/{id}` | *(New)* Update species info | `settings.manage` | Active species only |
| **TAXON-04**| `DELETE`| `/api/v1/mangrove-species/{id}` | *(New)* Soft-delete species | `settings.manage` | Sets `deleted_at IS NOT NULL` |
| **LAYER-01**| `GET` | `/api/v1/missions/{id}/layers` | List mission map layers | `results.read` | Filters `deleted_at IS NULL` |
| **LAYER-02**| `POST` | `/api/v1/missions/{id}/layers/build` | Queue durable layer build | `processing_jobs.manage` | Active missions only |
| **LAYER-03**| `GET` | `/api/v1/geospatial-layers/{id}` | *(New)* Layer tile config | `results.read` | Filters `deleted_at IS NULL` |
| **LAYER-04**| `PATCH`| `/api/v1/geospatial-layers/{id}` | *(New)* Update layer styling | `processing_jobs.manage` | Active layers only |
| **LAYER-05**| `DELETE`| `/api/v1/geospatial-layers/{id}` | *(New)* Soft-delete map layer | `processing_jobs.manage` | Sets `deleted_at IS NOT NULL` |
| **PHOTO-01**| `GET` | `/api/v1/missions/{id}/photogrammetry` | *(New)* List orthomosaics/DSM | `results.read` | Filters `deleted_at IS NULL` |
| **PHOTO-02**| `DELETE`| `/api/v1/photogrammetry/{id}` | *(New)* Soft-delete surface model| `processing_jobs.manage` | Sets `deleted_at IS NOT NULL` |
| **CONF-01** | `GET` | `/api/v1/confidence-review` | Low-confidence review queue | `results.read` | Active observations only |
| **CONF-02** | `PUT` | `/api/v1/confidence-review/{id}` | Create/update review flag | `validation.decide` | Active observations only |
| **VAL-01** | `GET` | `/api/v1/validation/scopes` | Validation scope selectors | `validation.read` | Active entities only |
| **VAL-02** | `GET` | `/api/v1/validation-sessions` | List field validation runs | `validation.read` | Filters `deleted_at IS NULL` |
| **VAL-03** | `POST` | `/api/v1/validation-sessions` | Create validation session | `validation.create` | Initializes `deleted_at IS NULL` |
| **VAL-04** | `GET` | `/api/v1/validation-sessions/{id}` | Session context & evidence | `validation.read` | Filters `deleted_at IS NULL` |
| **VAL-05** | `POST` | `/api/v1/validation-sessions/{id}/complete` | Finalize & lock validation | `validation.complete` | Active sessions only |
| **VAL-06** | `PATCH` | `/api/v1/validation-sessions/{id}` | *(New)* Update session scope | `validation.create` | Active sessions only |
| **VAL-07** | `DELETE`| `/api/v1/validation-sessions/{id}` | *(New)* Soft-delete session | `validation.create` | Sets `deleted_at IS NOT NULL` |
| **GT-01** | `POST` | `/api/v1/validation-sessions/{id}/ground-truth` | Log manual tree ground truth | `validation.record_ground_truth` | Initializes `deleted_at IS NULL` |
| **GT-02** | `PATCH` | `/api/v1/ground-truth/{id}` | *(New)* Update ground truth | `validation.record_ground_truth` | Active records only |
| **GT-03** | `DELETE`| `/api/v1/ground-truth/{id}` | *(New)* Soft-delete ground truth | `validation.record_ground_truth` | Sets `deleted_at IS NOT NULL` |
| **MATCH-01**| `POST` | `/api/v1/validation-sessions/{id}/decisions` | Submit tree match decision | `validation.decide` | Initializes `deleted_at IS NULL` |
| **MATCH-02**| `DELETE`| `/api/v1/validation-decisions/{id}` | *(New)* Retract decision | `validation.decide` | Sets `deleted_at IS NOT NULL` |
| **ACC-01** | `POST` | `/api/v1/validation-sessions/{id}/accuracy/recompute` | Recompute metrics | `accuracy.recompute` | Active decisions only |
| **RPT-01** | `GET` | `/api/v1/reports` | List generated reports | `reports.read` | Filters `deleted_at IS NULL` |
| **RPT-02** | `POST` | `/api/v1/reports` | Create report draft | `reports.create` | Initializes `deleted_at IS NULL` |
| **RPT-03** | `GET` | `/api/v1/reports/{id}` | View report details | `reports.read` | Filters `deleted_at IS NULL` |
| **RPT-04** | `PATCH` | `/api/v1/reports/{id}` | Partial update report draft | `reports.create` | Draft reports only |
| **RPT-05** | `POST` | `/api/v1/reports/{id}/generate` | Trigger PDF/DOCX render | `reports.generate` | Active reports only |
| **RPT-06** | `POST` | `/api/v1/reports/{id}/approve` | Sign & certify report | `reports.approve` | Active reports only |
| **RPT-07** | `PUT` | `/api/v1/reports/{id}` | *(New)* Full report replace | `reports.create` | Draft reports only |
| **RPT-08** | `DELETE`| `/api/v1/reports/{id}` | *(New)* Soft-delete report | `reports.create` | Sets `deleted_at IS NOT NULL` |
| **EXP-01** | `POST` | `/api/v1/reports/{id}/exports` | Queue dataset export | `results.export` | Active reports only |
| **EXP-02** | `GET` | `/api/v1/exported-files` | List completed exports | `exports.download` | Filters `deleted_at IS NULL` |
| **EXP-03** | `POST` | `/api/v1/exported-files/{id}/download` | Issue audited download link | `exports.download` | Active exports only |
| **EXP-04** | `DELETE`| `/api/v1/exported-files/{id}` | *(New)* Soft-delete export | `exports.download` | Sets `deleted_at IS NOT NULL` |
| **DASH-01** | `GET` | `/api/v1/dashboard/overview` | Platform KPI metrics | `results.read` | Filters `deleted_at IS NULL` |
| **DASH-02** | `GET` | `/api/v1/dashboard/missions/{id}` | Mission KPI summary | `results.read` | Filters `deleted_at IS NULL` |
| **SHARE-01**| `GET` | `/api/v1/share-links` | List active public shares | `results.read` | Filters `deleted_at IS NULL` |
| **SHARE-02**| `POST` | `/api/v1/share-links` | Generate public share token | `results.read` | Initializes `deleted_at IS NULL` |
| **SHARE-03**| `DELETE`| `/api/v1/share-links/{id}` | Revoke/soft-delete link | `results.read` | Sets `deleted_at IS NOT NULL` |
| **SHARE-04**| `PATCH` | `/api/v1/share-links/{id}` | *(New)* Update expiry/notes | `results.read` | Active shares only |
| **PUBLIC-SHARE-01**| `GET`| `/api/v1/public/share/{token}` | Public read-only view | Public (Throttled) | Validates `deleted_at IS NULL` |
| **NOTIF-01**| `GET` | `/api/v1/notifications` | User notifications index | `notifications.read` | Filters `deleted_at IS NULL` |
| **NOTIF-02**| `GET` | `/api/v1/notifications/unread-count`| Unread notification badge | `notifications.read` | Computes unread active |
| **NOTIF-03**| `POST` | `/api/v1/notifications/{id}/read` | Mark notification read | `notifications.read` | Active notifications only |
| **NOTIF-04**| `POST` | `/api/v1/notifications/read-all` | Mark all notifications read | `notifications.read` | Active notifications only |
| **NOTIF-05**| `DELETE`| `/api/v1/notifications/{id}` | *(New)* Soft-delete notification| `notifications.read` | Sets `deleted_at IS NOT NULL` |
| **SET-01** | `GET` | `/api/v1/settings` | List system settings | `settings.manage` | Filters `deleted_at IS NULL` |
| **SET-02** | `PUT` | `/api/v1/settings/{key}` | Save full setting payload | `settings.manage` | Active settings only |
| **SET-03** | `PATCH` | `/api/v1/settings/{key}` | *(New)* Partial setting update | `settings.manage` | Active settings only |
| **SET-04** | `DELETE`| `/api/v1/settings/{key}` | *(New)* Revert setting default | `settings.manage` | Sets `deleted_at IS NOT NULL` |
| **AUD-01** | `GET` | `/api/v1/audit-logs` | List audit log entries | `audit.read` | Immutable historical log |
| **AUD-02** | `GET` | `/api/v1/audit-logs/{id}` | Audit log detail | `audit.read` | Immutable historical log |
| **SYNC-02**| `GET` | `/api/v1/mobile/bootstrap` | Offline sync baseline bundle | `missions.read` | Filters `deleted_at IS NULL` |
| **SYNC-03**| `GET` | `/api/v1/mobile/missions/{id}/bundle`| Full mission offline package | `missions.read` | Filters `deleted_at IS NULL` |

---

## 4. Summary Log of All Newly Specified Endpoints

| Category | Endpoint Identifier | Method | Path | Required Permission |
| :--- | :--- | :--- | :--- | :--- |
| **Avatar** | `AVATAR-02` | `DELETE` | `/api/v1/users/{user}/avatar` | `auth:sanctum` |
| **Organizations** | `ORG-05` | `DELETE` | `/api/v1/organizations/{organization}` | `organizations.manage` |
| **Org Requests** | `ORG-REQ-05` | `PATCH` | `/api/v1/organization-requests/{id}` | `organizations.manage` |
| **Org Requests** | `ORG-REQ-06` | `DELETE` | `/api/v1/organization-requests/{id}` | `organizations.manage` |
| **Users** | `USR-06` | `PUT` | `/api/v1/users/{user}` | `users.manage` |
| **Users** | `USR-07` | `DELETE` | `/api/v1/users/{user}` | `users.manage` |
| **Roles** | `RBAC-06` | `POST` | `/api/v1/roles` | `roles.manage` |
| **Roles** | `RBAC-07` | `PATCH` | `/api/v1/roles/{role}` | `roles.manage` |
| **Roles** | `RBAC-08` | `DELETE` | `/api/v1/roles/{role}` | `roles.manage` |
| **Sites** | `SITE-06` | `PUT` | `/api/v1/sites/{site}` | `sites.manage` |
| **Boundaries** | `BOUND-04` | `GET` | `/api/v1/boundaries/{boundary}` | `sites.read` |
| **Boundaries** | `BOUND-05` | `PUT` | `/api/v1/boundaries/{boundary}` | `boundaries.manage` |
| **Boundaries** | `BOUND-06` | `DELETE` | `/api/v1/boundaries/{boundary}` | `boundaries.manage` |
| **Plots** | `PLOT-04` | `GET` | `/api/v1/plots/{plot}` | `sites.read` |
| **Plots** | `PLOT-05` | `PUT` | `/api/v1/plots/{plot}` | `plots.manage` |
| **Plots** | `PLOT-06` | `DELETE` | `/api/v1/plots/{plot}` | `plots.manage` |
| **Drones** | `DRONE-05` | `PUT` | `/api/v1/drones/{drone}` | `drones.manage` |
| **Drones** | `DRONE-06` | `DELETE` | `/api/v1/drones/{drone}` | `drones.manage` |
| **Sensors** | `SENSOR-03` | `GET` | `/api/v1/drones/{drone}/sensors` | `sensors.manage` |
| **Sensors** | `SENSOR-04` | `GET` | `/api/v1/sensors/{sensor}` | `sensors.manage` |
| **Sensors** | `SENSOR-05` | `PUT` | `/api/v1/sensors/{sensor}` | `sensors.manage` |
| **Sensors** | `SENSOR-06` | `DELETE` | `/api/v1/sensors/{sensor}` | `sensors.manage` |
| **Calibrations** | `CAL-04` | `GET` | `/api/v1/calibrations/{calibration}` | `sensor_calibrations.manage` |
| **Calibrations** | `CAL-05` | `PATCH` | `/api/v1/calibrations/{calibration}` | `sensor_calibrations.manage` |
| **Calibrations** | `CAL-06` | `DELETE` | `/api/v1/calibrations/{calibration}` | `sensor_calibrations.manage` |
| **Batteries** | `BAT-04` | `GET` | `/api/v1/batteries/{battery}` | `batteries.read` |
| **Batteries** | `BAT-05` | `PATCH` | `/api/v1/batteries/{battery}` | `batteries.read` |
| **Batteries** | `BAT-06` | `DELETE` | `/api/v1/batteries/{battery}` | `batteries.read` |
| **Missions** | `MSN-09` | `PUT` | `/api/v1/missions/{mission}` | `missions.update` |
| **Mission Team** | `TEAM-03` | `DELETE` | `/api/v1/missions/{mission}/team/{user}` | `mission_team.manage` |
| **Flights** | `FLT-08` | `PUT` | `/api/v1/flights/{flight}` | `flights.update` |
| **Flights** | `FLT-09` | `DELETE` | `/api/v1/flights/{flight}` | `flights.update` |
| **Waypoints** | `WPT-02` | `GET` | `/api/v1/flights/{flight}/waypoints` | `flights.read` |
| **Checklists** | `CHK-02` | `GET` | `/api/v1/flights/{flight}/checklists` | `flights.read` |
| **Checklists** | `CHK-03` | `PATCH` | `/api/v1/flights/{flight}/checklists/{chk}` | `checklists.submit` |
| **Media** | `MEDIA-08` | `PUT` | `/api/v1/media/{media}` | `media.upload` |
| **Media** | `MEDIA-09` | `DELETE` | `/api/v1/media/uploads/{upload}` | `media.upload` |
| **Sensor Datasets** | `SDS-03` | `GET` | `/api/v1/flights/{flight}/sensor-datasets` | `media.read` |
| **Sensor Datasets** | `SDS-04` | `GET` | `/api/v1/sensor-datasets/{id}` | `media.read` |
| **Jobs** | `JOB-06` | `DELETE` | `/api/v1/processing-jobs/{job}` | `processing_jobs.manage` |
| **AI Models** | `MODEL-04` | `POST` | `/api/v1/ai-models` | `ai_models.manage` |
| **AI Models** | `MODEL-05` | `PATCH` | `/api/v1/ai-models/{model}` | `ai_models.manage` |
| **AI Models** | `MODEL-06` | `DELETE` | `/api/v1/ai-models/{model}` | `ai_models.manage` |
| **AI Models** | `MODEL-07` | `POST` | `/api/v1/ai-models/{model}/versions` | `ai_models.manage` |
| **AI Models** | `MODEL-08` | `PATCH` | `/api/v1/ai-models/{model}/versions/{v}` | `ai_models.manage` |
| **AI Models** | `MODEL-09` | `DELETE` | `/api/v1/ai-models/{model}/versions/{v}` | `ai_models.manage` |
| **AI Services** | `AISVC-06` | `PATCH` | `/api/v1/admin/ai-services/{service}` | `ai_services.manage` |
| **AI Services** | `AISVC-07` | `DELETE` | `/api/v1/admin/ai-services/{service}` | `ai_services.manage` |
| **Trees** | `TREE-04` | `PATCH` | `/api/v1/tree-observations/{tree}` | `results.manage` |
| **Trees** | `TREE-05` | `DELETE` | `/api/v1/tree-observations/{tree}` | `results.manage` |
| **Taxonomy** | `TAXON-01` | `GET` | `/api/v1/mangrove-species` | `auth:sanctum` |
| **Taxonomy** | `TAXON-02` | `POST` | `/api/v1/mangrove-species` | `settings.manage` |
| **Taxonomy** | `TAXON-03` | `PATCH` | `/api/v1/mangrove-species/{id}` | `settings.manage` |
| **Taxonomy** | `TAXON-04` | `DELETE` | `/api/v1/mangrove-species/{id}` | `settings.manage` |
| **Layers** | `LAYER-03` | `GET` | `/api/v1/geospatial-layers/{id}` | `results.read` |
| **Layers** | `LAYER-04` | `PATCH` | `/api/v1/geospatial-layers/{id}` | `processing_jobs.manage` |
| **Layers** | `LAYER-05` | `DELETE` | `/api/v1/geospatial-layers/{id}` | `processing_jobs.manage` |
| **Photogrammetry** | `PHOTO-01` | `GET` | `/api/v1/missions/{mission}/photogrammetry` | `results.read` |
| **Photogrammetry** | `PHOTO-02` | `DELETE` | `/api/v1/photogrammetry/{id}` | `processing_jobs.manage` |
| **Validation** | `VAL-06` | `PATCH` | `/api/v1/validation-sessions/{session}` | `validation.create` |
| **Validation** | `VAL-07` | `DELETE` | `/api/v1/validation-sessions/{session}` | `validation.create` |
| **Ground Truth** | `GT-02` | `PATCH` | `/api/v1/ground-truth/{id}` | `validation.record_ground_truth` |
| **Ground Truth** | `GT-03` | `DELETE` | `/api/v1/ground-truth/{id}` | `validation.record_ground_truth` |
| **Decisions** | `MATCH-02` | `DELETE` | `/api/v1/validation-decisions/{id}` | `validation.decide` |
| **Reports** | `RPT-07` | `PUT` | `/api/v1/reports/{report}` | `reports.create` |
| **Reports** | `RPT-08` | `DELETE` | `/api/v1/reports/{report}` | `reports.create` |
| **Exports** | `EXP-04` | `DELETE` | `/api/v1/exported-files/{exportedFile}` | `exports.download` |
| **Share Links** | `SHARE-04` | `PATCH` | `/api/v1/share-links/{id}` | `results.read` |
| **Notifications** | `NOTIF-05` | `DELETE` | `/api/v1/notifications/{notification}` | `notifications.read` |
| **Settings** | `SET-03` | `PATCH` | `/api/v1/settings/{key}` | `settings.manage` |
| **Settings** | `SET-04` | `DELETE` | `/api/v1/settings/{key}` | `settings.manage` |

---
*Reference document generated for MangroScan Backend Architecture & API Roadmap.*
