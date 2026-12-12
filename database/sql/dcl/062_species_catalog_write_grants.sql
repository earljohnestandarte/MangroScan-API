\set ON_ERROR_STOP on

BEGIN;

GRANT INSERT, UPDATE, DELETE ON TABLE app.mangrove_species TO mangroscan_api_rw;

COMMIT;
