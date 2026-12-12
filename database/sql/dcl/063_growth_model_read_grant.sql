\set ON_ERROR_STOP on

BEGIN;

GRANT SELECT ON TABLE app.species_growth_models TO mangroscan_api_rw;

COMMIT;
