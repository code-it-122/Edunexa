# EduNexa / CASPA School OS — Deployment & Operations Notes

## 1. Requirements
- PHP 8.1+ (tested on PHP 8.2.12 CLI)
- MySQL / MariaDB (InnoDB, utf8mb4)
- Composer 2.x

## 2. Install Dependencies
```bash
composer install
```
Installs `dompdf/dompdf` (`^3.1`) for real A4 PDF certificates and salary slips.

## 3. Configuration (`config/config.php`)
- Set `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`.
- Set `APP_URL` (no trailing slash).
- Set `APP_ENV` to `'production'` in live environments (`APP_ENV=production` blocks demo seeds).
- Set `APP_DEBUG` to `false` in production.
- `APP_SECURE_COOKIE` automatically follows whether `APP_URL` starts with `https://`.

## 4. Database Setup (Fresh Install vs Upgrade)
- **Fresh install:** Import `database/edunexa_schema.sql` into an empty MySQL database (creates all tables, foreign keys, indexes, reference rows, and `schema_migrations` markers with zero demo data).
- **Upgrading an existing database:** Run the idempotent migration runner:
```bash
php database/migrate.php
```
Runs `database/migrations/001_*.sql` through `012_*.sql` in order and tracks them in `schema_migrations`.

## 5. Demo Data Seed (Local / Staging Only)
```bash
php database/seed_v2_demo.php
php database/seed_v2_finance_payroll.php
```
- Refuses to run when `APP_ENV=production`.
- Touches only `is_demo = 1` rows.

## 6. Post-Deploy School Setup
- **School Details (`config/school.php`):** Fill in School Name, Address, Contact, Logo path, and Signatory Name/Designation. Missing values render as blank labelled fields on PDFs.
- **School Calendar (`pages/admin/calendar.php`):** Configure `working`, `exam`, `holiday`, `weekend`, and `event` days. Attendance can only be marked on `working` or `exam` days.

## 7. Automated Checks
```bash
php tests/finance_check.php
php tests/consistency.php
php tests/pdf_smoke.php
```
