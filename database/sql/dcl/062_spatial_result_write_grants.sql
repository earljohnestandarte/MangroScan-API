\set ON_ERROR_STOP on

BEGIN;

GRANT INSERT (attempt_number) ON TABLE app.processing_jobs TO mangroscan_api_rw;
GRANT UPDATE (output_summary, started_at, completed_at, error_message, failed_at)
    ON TABLE app.processing_jobs TO mangroscan_api_rw;

GRANT INSERT (
    tree_observation_id, mission_id, flight_session_id, source_dataset_id, tree_code,
    tree_location, bounding_box, detection_confidence, ai_category, ai_confidence,
    requires_manual_verification, final_species_id, final_height_meters,
    final_estimated_age_years, created_at, updated_at
) ON TABLE app.tree_observations TO mangroscan_api_rw;
GRANT UPDATE (bounding_box, ai_category, deleted_at)
    ON TABLE app.tree_observations TO mangroscan_api_rw;

GRANT INSERT (
    height_estimation_id, tree_observation_id, method, height_meters, height_confidence_score,
    source_dataset_id, measurement_notes, is_final, created_at
) ON TABLE app.canopy_height_estimations TO mangroscan_api_rw;
GRANT UPDATE (height_meters, measurement_notes, is_final)
    ON TABLE app.canopy_height_estimations TO mangroscan_api_rw;

COMMIT;
