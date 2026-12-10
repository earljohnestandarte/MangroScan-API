\set ON_ERROR_STOP on
BEGIN;
GRANT SELECT, INSERT, UPDATE (
    checksum_sha256,
    file_size_bytes,
    processing_status,
    processing_stage,
    progress_percent,
    processing_profile,
    spatial_dataset_id,
    active_processing_job_id,
    processing_error,
    processed_at,
    metadata,
    quality_status,
    updated_at
) ON TABLE app.sensor_datasets TO mangroscan_api_rw;
GRANT SELECT, INSERT, UPDATE ON TABLE app.photogrammetry_products TO mangroscan_api_rw;
GRANT SELECT, INSERT, UPDATE ON TABLE app.geospatial_layers TO mangroscan_api_rw;
COMMIT;

