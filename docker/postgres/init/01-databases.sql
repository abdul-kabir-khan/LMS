-- Runs once on first cluster initialisation.
-- Separate database and role per application: same instance, no shared schema.

CREATE DATABASE moodle_db;
CREATE ROLE moodle WITH LOGIN PASSWORD 'secret';
GRANT ALL PRIVILEGES ON DATABASE moodle_db TO moodle;

\connect moodle_db
GRANT ALL ON SCHEMA public TO moodle;
