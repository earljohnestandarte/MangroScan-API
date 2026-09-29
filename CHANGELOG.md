# Changelog

All notable changes to the MangroScan API backend are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to Semantic Versioning.

## [v1.2.0] - 2026-09-23

### Added
- **Scalable Image Upload Architecture**:
  - `POST /api/v1/uploads/image`: Universal image upload endpoint supporting distinct contexts (`avatar`, `drone`, `site`, `general`) with strict MIME validation (JPEG, PNG, WebP, max 10MB) and hash-based unique filenames stored under `public/uploads/{context}/{Y}/{m}/`.
  - `POST /api/v1/users/{user}/avatar`: Direct avatar upload endpoint updating the target user's avatar path.
  - Configured `STORAGE_BASE_URL` in `config/filesystems.php` and `.env` for dynamic resolution of relative storage paths to absolute URLs.
- **User Settings & Preferences**:
  - Introduced `user_settings` table (`2026_09_23_020000_create_user_settings_table.php`) with per-user configuration.
  - `GET /api/v1/user/settings`: Retrieve the current user's preferences (theme, default map layer, email/in-app/drone notifications, auto-save interval).
  - `PUT /api/v1/user/settings`: Update preference key-values with validation.
- **Public & Managed Share Links**:
  - Introduced `share_links` table (`2026_09_23_040000_create_share_links_table.php`) supporting time-bounded, tokenized public sharing of reports and maps.
  - `GET /api/v1/public/share/{token}`: Public view endpoint (rate-limited by `auth.login`) resolving shared resources with view count increments and expiration checks.
  - `GET /api/v1/share-links`: List active and expired share links within tenant scope.
  - `POST /api/v1/share-links`: Generate new share link with optional expiration and access restrictions.
  - `DELETE /api/v1/share-links/{id}`: Revoke a share link immediately.
- **Organization Onboarding & Requests**:
  - Introduced `organization_requests` table (`2026_09_23_030000_create_organization_requests_table.php`).
  - `POST /api/v1/organization-requests`: Public endpoint (rate-limited) allowing prospective organizations to submit tenant registration requests.
  - `GET /api/v1/organization-requests`: Administrative review queue for pending requests (`organizations.manage` permission).
  - `POST /api/v1/organization-requests/{id}/approve`: Approves organization creation, provisions tenant and initial admin user, and audits decision.
  - `POST /api/v1/organization-requests/{id}/reject`: Rejects registration request with recorded reason.
- **Hardware & Field Operations**:
  - `PATCH /api/v1/drones/{id}` (`DRONE-04`): Partial update of drone hardware metadata, status, firmware, and `image_path`.
  - Migration `2026_09_23_010000_add_image_path_to_drones_table.php`: Added `image_path` to `drones` table.
  - `PATCH /api/v1/sensors/{id}` (`SENSOR-02`): Update sensor specifications, status, resolution, and calibration flags.
  - `POST /api/v1/sensors/{sensor}/calibrations` (`CAL-01`): Record sensor calibration results and certificates.
  - `GET /api/v1/sensors/{sensor}/calibrations`: List calibration history for a sensor.
  - `GET /api/v1/batteries` (`BAT-01`): Paginated listing of organization battery inventory with status and health metrics.
  - `POST /api/v1/flights/{flight}/battery-usage` (`BAT-03`): Record battery pack discharge percentages and cycle logs per flight sortie.
  - `POST /api/v1/flights/{flight}/environment-logs` (`ENV-01`): Record ambient field weather observations (wind speed, temperature, humidity, visibility) for flight sorties.
- **Notification Dispatching & Rich-Text Sanitization**:
  - `NotificationDispatcherService`: Automatically dispatches in-app notifications to assigned team members upon mission creation, mission approval, and flight sorties.
  - Migration `2026_09_23_000000_backfill_existing_mission_and_flight_notifications.php`: Backfills notifications for existing records.
  - `POST /api/v1/notifications/read-all` (`NOTIF-04`): Mark all notifications as read in one request.
  - `SanitizesRichTextInput` trait: Applied across FormRequests (`Site`, `Mission`, `Flight`, `Report`, `Validation`) to strip malicious scripts and unsafe tags while preserving safe HTML formatting; expanded max character limits to 20,000 for rich-text fields.
- **Mission Team Candidates & Archiving**:
  - `GET /api/v1/missions/{mission}/team-candidates`: List active organization users available for team assignment.
  - `DELETE /api/v1/missions/{id}` (`MSN-05`): Soft archive permitted survey missions.
  - Migration `2026_09_22_150000_add_flight_mode_to_flight_sessions.php`: Added `flight_mode` field to flight sessions.
- **Mobile Offline Synchronization**:
  - `POST /api/v1/mobile/sync` (`SYNC-04`): Batch sync offline changes from mobile devices and receive server-side deltas and conflict resolutions.
  - `GET /api/v1/mobile/sync/status` (`SYNC-05`): Query synchronization state, cursor, and pending changes for a registered device.
- **Media Private Downloads**:
  - `POST /api/v1/media/{media}/download` (`MEDIA-05`): Issue short-lived, authorized private download URLs for drone imagery and sensor assets.

### Changed
- **Profile Updates & Self-Service Authorization**:
  - Updated `UserUpdatePolicy` and `UserUpdateRequest` to allow users to update their own profile (`first_name`, `last_name`, `middle_name`, `position_title`, `avatar_path`) without requiring `users.manage` administrative permission.
  - Enhanced `GET /api/v1/auth/me` (`EffectiveAccessService`) to expose `position_title`, `avatar_path`, and resolved `avatar_url` in the authenticated user profile payload.
  - Updated `tests/Feature/Auth/AuthenticatedProfileTest.php` and `tests/Feature/User/UserUpdateTest.php` to verify profile fields and self-update permissions.

---

## [v1.1.0] - 2026-09-02

### Added
- **Rotating Refresh Tokens**:
  - `POST /api/v1/auth/refresh` (`AUTH-04`): Rotating hashed refresh tokens with configurable TTL and automatic revocation.
  - Migration `2026_08_28_000300_create_refresh_tokens_table.php` and DCL grants.
- **Dashboard Saved Views**:
  - `GET /api/v1/dashboard/saved-views` (`VIEW-01`)
  - `POST /api/v1/dashboard/saved-views` (`VIEW-02`)
  - `PATCH /api/v1/dashboard/saved-views/{view}` (`VIEW-03`)
  - `DELETE /api/v1/dashboard/saved-views/{view}` (`VIEW-04`)
  - Migration `2026_08_28_000100_create_dashboard_saved_views_table.php`.
- **System Settings Management**:
  - `GET /api/v1/settings` (`SET-01`)
  - `PUT /api/v1/settings/{key}` (`SET-02`)
  - Migration `2026_08_28_000200_create_system_settings_table.php`.
- **Site Access Permissions & Plot Updates**:
  - `GET /api/v1/sites/{site}/access-permissions` (`PERMIT-01`)
  - `POST /api/v1/sites/{site}/access-permissions` (`PERMIT-02`)
  - `PATCH /api/v1/plots/{plot}` (`PLOT-03`)
  - Migration `2026_08_28_000000_create_site_access_permissions_table.php`.
- **Reports & Export Management**:
  - Full report generation and approval pipeline (`RPT-02` through `RPT-06`).
  - Export queueing and download issuance (`EXP-01`, `EXP-02`, `EXP-03`).

---

## [v1.0.0] - 2026-08-25

### Initial Release
- Initial baseline release of MangroScan API on Laravel 12 and PostgreSQL 18 with PostGIS.
- Token-based Sanctum authentication and dynamic RBAC permissions.
- Multi-tenant organization isolation.
- Survey sites, geospatial boundaries (SRID 4326), and monitoring plots.
- Drones registry and sensor attachments.
- Mission planning, flight session sorties, and pre/post-flight checklists.
- Media upload sessions and sensor dataset processing.
- AI service registration, model versioning, and asynchronous processing jobs.
- Tree observation records, species classification, canopy height, and age estimation.
- Field validation sessions, ground truth logging, and accuracy metrics calculation.
- Immutable audit logging on all state mutations.
