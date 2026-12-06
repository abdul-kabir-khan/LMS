#!/bin/bash
# Restore the dev Postgres DB (ims) from scratch
# Usage: ./database/restore-dev-db.sh
# This resets all tables and re-seeds with the default data.

set -e

echo "🔄 Resetting database via migrate:fresh..."
docker compose exec -T app sh -c '
  DB_CONNECTION=pgsql
  DB_HOST=postgres
  DB_PORT=5432
  DB_DATABASE=ims
  DB_USERNAME=ims
  DB_PASSWORD=secret
  php artisan migrate:fresh --force
'

echo "🌱 Re-seeding database..."
docker compose exec -T app sh -c '
  DB_CONNECTION=pgsql
  DB_HOST=postgres
  DB_PORT=5432
  DB_DATABASE=ims
  DB_USERNAME=ims
  DB_PASSWORD=secret
  php artisan db:seed --force
'

echo "✅ Dev DB restored."
echo ""
echo "Expected data after restore:"
echo "  - 10 roles (super_admin, institute_owner, branch_admin, admission_officer, accountant, course_coordinator, instructor, support, student, applicant)"
echo "  - 44 permissions (module.entity.action coverage)"
echo "  - 1 branch (default branch from config:institute.default_branch_code)"
echo "  - 1 super admin user (from config:institute.super_admin.email)"
echo "  - 12 students (Ayesha, Bilal, Fatima, Hamza, Zainab, Usman, Mariam, Saad, Hina, Imran, Rabia, Danish)"
