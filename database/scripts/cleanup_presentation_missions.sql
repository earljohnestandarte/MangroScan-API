-- Presentation cleanup for PostgreSQL.
--
-- Permanently removes every survey mission except MSN-222 and SIIT-001,
-- together with mission-owned dependent data. Run this with a database role
-- that can DELETE from the listed tables.
--
-- Recommended dry run before executing this file:
--   SELECT mission_id, mission_code, mission_title
--   FROM app.survey_missions
--   ORDER BY mission_code;

BEGIN;

-- Resolve dependent tables in the application schema.
SET LOCAL search_path TO app;

-- Prevent concurrent writes to the mission table during cleanup.
LOCK TABLE app.survey_missions IN SHARE ROW EXCLUSIVE MODE;

-- Abort instead of deleting anything if either protected mission is absent.
DO $cleanup_guard$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM app.survey_missions WHERE mission_code = 'MSN-222'
    ) THEN
        RAISE EXCEPTION 'Cleanup aborted: protected mission MSN-222 was not found';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM app.survey_missions WHERE mission_code = 'SIIT-001'
    ) THEN
        RAISE EXCEPTION 'Cleanup aborted: protected mission SIIT-001 was not found';
    END IF;
END
$cleanup_guard$;

CREATE TEMP TABLE cleanup_missions ON COMMIT DROP AS
SELECT mission_id
FROM app.survey_missions
WHERE mission_code NOT IN ('MSN-222', 'SIIT-001');

CREATE UNIQUE INDEX ON cleanup_missions (mission_id);

CREATE TEMP TABLE cleanup_flights ON COMMIT DROP AS
SELECT flight_session_id
FROM flight_sessions
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

CREATE UNIQUE INDEX ON cleanup_flights (flight_session_id);

CREATE TEMP TABLE cleanup_media ON COMMIT DROP AS
SELECT media_asset_id
FROM media_assets
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

CREATE UNIQUE INDEX ON cleanup_media (media_asset_id);

CREATE TEMP TABLE cleanup_jobs ON COMMIT DROP AS
SELECT processing_job_id
FROM processing_jobs
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions)
   OR flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

CREATE UNIQUE INDEX ON cleanup_jobs (processing_job_id);

CREATE TEMP TABLE cleanup_model_runs ON COMMIT DROP AS
SELECT model_run_id
FROM model_runs
WHERE processing_job_id IN (SELECT processing_job_id FROM cleanup_jobs);

CREATE UNIQUE INDEX ON cleanup_model_runs (model_run_id);

CREATE TEMP TABLE cleanup_observations ON COMMIT DROP AS
SELECT tree_observation_id
FROM tree_observations
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions)
   OR flight_session_id IN (SELECT flight_session_id FROM cleanup_flights)
   OR model_run_id IN (SELECT model_run_id FROM cleanup_model_runs)
   OR source_media_id IN (SELECT media_asset_id FROM cleanup_media);

CREATE UNIQUE INDEX ON cleanup_observations (tree_observation_id);

CREATE TEMP TABLE cleanup_validation_sessions ON COMMIT DROP AS
SELECT validation_session_id
FROM validation_sessions
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

CREATE UNIQUE INDEX ON cleanup_validation_sessions (validation_session_id);

CREATE TEMP TABLE cleanup_reports ON COMMIT DROP AS
SELECT report_id
FROM reports
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

CREATE UNIQUE INDEX ON cleanup_reports (report_id);

CREATE TEMP TABLE cleanup_exported_files ON COMMIT DROP AS
SELECT export_file_id
FROM exported_files
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions)
   OR report_id IN (SELECT report_id FROM cleanup_reports);

CREATE UNIQUE INDEX ON cleanup_exported_files (export_file_id);

CREATE TEMP TABLE cleanup_annotation_projects ON COMMIT DROP AS
SELECT annotation_project_id
FROM annotation_projects
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

CREATE UNIQUE INDEX ON cleanup_annotation_projects (annotation_project_id);

-- Report/export graph (all RESTRICT relationships).
DELETE FROM export_jobs
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions)
   OR report_id IN (SELECT report_id FROM cleanup_reports)
   OR exported_file_id IN (SELECT export_file_id FROM cleanup_exported_files);

DELETE FROM report_generation_jobs
WHERE report_id IN (SELECT report_id FROM cleanup_reports);

DELETE FROM exported_files
WHERE export_file_id IN (SELECT export_file_id FROM cleanup_exported_files);

DELETE FROM reports
WHERE report_id IN (SELECT report_id FROM cleanup_reports);

-- Annotation/training references to mission media must be removed before media.
-- Deleting projects cascades to their items, objects, and exports.
DELETE FROM annotation_projects
WHERE annotation_project_id IN (SELECT annotation_project_id FROM cleanup_annotation_projects);

DELETE FROM annotation_items
WHERE media_asset_id IN (SELECT media_asset_id FROM cleanup_media)
   OR dataset_item_id IN (
       SELECT dataset_item_id
       FROM training_dataset_items
       WHERE media_asset_id IN (SELECT media_asset_id FROM cleanup_media)
   );

DELETE FROM training_dataset_items
WHERE media_asset_id IN (SELECT media_asset_id FROM cleanup_media);

-- Validation and tree-result graph.
DELETE FROM validation_matches
WHERE validation_session_id IN (SELECT validation_session_id FROM cleanup_validation_sessions)
   OR tree_observation_id IN (SELECT tree_observation_id FROM cleanup_observations)
   OR ground_truth_id IN (
       SELECT ground_truth_id
       FROM ground_truth_tree_records
       WHERE validation_session_id IN (
           SELECT validation_session_id FROM cleanup_validation_sessions
       )
   );

DELETE FROM ground_truth_tree_records
WHERE validation_session_id IN (SELECT validation_session_id FROM cleanup_validation_sessions);

DELETE FROM validation_sessions
WHERE validation_session_id IN (SELECT validation_session_id FROM cleanup_validation_sessions);

DELETE FROM accuracy_metrics
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

-- These detail tables ultimately depend on tree observations. Cascades would
-- cover most rows, but explicit deletion also clears their RESTRICT edges.
DELETE FROM age_estimations
WHERE tree_observation_id IN (SELECT tree_observation_id FROM cleanup_observations)
   OR height_estimation_id IN (
       SELECT height_estimation_id FROM canopy_height_estimations
       WHERE tree_observation_id IN (SELECT tree_observation_id FROM cleanup_observations)
   );

DELETE FROM canopy_height_estimations
WHERE tree_observation_id IN (SELECT tree_observation_id FROM cleanup_observations);

DELETE FROM species_classification_results
WHERE tree_observation_id IN (SELECT tree_observation_id FROM cleanup_observations);

DELETE FROM tree_observations
WHERE tree_observation_id IN (SELECT tree_observation_id FROM cleanup_observations);

DELETE FROM tree_count_summaries
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

-- A tree entity can be observed by several missions. Preserve the entity and
-- detach only its optional "first detected" pointer from removed missions.
UPDATE mangrove_tree_entities
SET first_detected_mission_id = NULL
WHERE first_detected_mission_id IN (SELECT mission_id FROM cleanup_missions);

-- Processing graph. Products must go before jobs; model runs cascade from jobs.
DELETE FROM photogrammetry_products
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions)
   OR processing_job_id IN (SELECT processing_job_id FROM cleanup_jobs);

DELETE FROM geospatial_layers
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

DELETE FROM processing_jobs
WHERE processing_job_id IN (SELECT processing_job_id FROM cleanup_jobs);

-- Media and flight graph.
DELETE FROM media_upload_sessions
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights)
   OR media_asset_id IN (SELECT media_asset_id FROM cleanup_media);

DELETE FROM sensor_dataset_upload_sessions
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

DELETE FROM sensor_datasets
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

DELETE FROM media_assets
WHERE media_asset_id IN (SELECT media_asset_id FROM cleanup_media);

DELETE FROM environment_logs
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

DELETE FROM battery_usages
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

-- Waypoints/checklists use ON DELETE CASCADE, but explicit statements make the
-- cleanup intent clear and keep it portable if those constraints change.
DELETE FROM flight_waypoints
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

DELETE FROM flight_checklists
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

DELETE FROM flight_sessions
WHERE flight_session_id IN (SELECT flight_session_id FROM cleanup_flights);

-- Remaining direct mission dependencies.
DELETE FROM confidence_flags
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

DELETE FROM dashboard_saved_views
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

DELETE FROM share_links
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

DELETE FROM mission_team_members
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

DELETE FROM app.survey_missions
WHERE mission_id IN (SELECT mission_id FROM cleanup_missions);

-- Refresh the PostgreSQL dashboard materialized view after its source rows go.
REFRESH MATERIALIZED VIEW app.mv_dashboard_mission_metrics;

-- Final invariant: only the two requested mission codes may remain.
DO $cleanup_verify$
BEGIN
    IF EXISTS (
        SELECT 1
        FROM app.survey_missions
        WHERE mission_code NOT IN ('MSN-222', 'SIIT-001')
    ) THEN
        RAISE EXCEPTION 'Cleanup verification failed: an unprotected mission remains';
    END IF;
END
$cleanup_verify$;

COMMIT;

-- Expected result: rows only for MSN-222 and SIIT-001.
SELECT mission_id, mission_code, mission_title
FROM app.survey_missions
ORDER BY mission_code;
