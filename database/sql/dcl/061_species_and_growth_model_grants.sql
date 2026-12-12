\set ON_ERROR_STOP on

BEGIN;

GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE app.mangrove_species TO mangroscan_api_rw;
GRANT SELECT, INSERT, UPDATE ON TABLE app.species_growth_models TO mangroscan_api_rw;
GRANT SELECT, INSERT, UPDATE ON TABLE app.age_estimations TO mangroscan_api_rw;

GRANT SELECT ON TABLE app.mangrove_species, app.species_growth_models TO mangroscan_report_ro;
GRANT SELECT ON TABLE app.mangrove_species, app.species_growth_models TO mangroscan_worker;

COMMIT;

