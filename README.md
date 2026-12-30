# FixMyCity — Smart City Complaint System

FixMyCity is a PHP and MySQL complaint-management platform for civic issues such as potholes, broken footpaths, garbage overflow, water leakage, drainage problems, and streetlight failures.

## Features

- Citizen registration, login, complaint submission, photo evidence, and map location
- Department and officer assignment
- Complaint status tracking and resolution workflow
- Resolution-photo uploads and citizen feedback
- Administrator dashboards, reports, charts, and location hotspot analytics
- Role-based access control, CSRF protection, prepared SQL statements, and upload validation
- Manual staff review of complaint evidence

## Technology

- PHP 8 and Apache
- MySQL or MariaDB
- HTML, CSS, Bootstrap, JavaScript
- Leaflet.js and OpenStreetMap
- Chart.js
- PHPMailer for optional email notifications

## Setup with XAMPP

1. Copy the project into `C:\xampp\htdocs\fixmycity`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin and import `database/schema.sql`.
4. Configure `config/db.php` for the local database.
5. Open `http://localhost/fixmycity/`.

The default local database is `fixmycity` with user `root` and an empty password on a standard XAMPP installation. Configure SMTP in `config/mail.php` only if email notifications are required; the core complaint workflow works without SMTP.

## Project structure

```text
admin/       Administrator pages and reports
citizen/     Citizen registration, complaints, tracking, and feedback
officer/     Officer assignments, updates, and resolutions
includes/    Shared authentication, helpers, layout, and validation
config/      Database and mail configuration
database/    SQL schemas and managed migration script
assets/      CSS and JavaScript
uploads/     Runtime complaint and resolution photos
vendor/      PHPMailer library
```

## Demo accounts

| Role | Email | Password |
|---|---|---|
| Admin | `admin@fixmycity.local` | `Admin@123` |
| Officer | `ramesh.roads@fixmycity.local` | `Officer@123` |
| Officer | `sunita.water@fixmycity.local` | `Officer@123` |
| Officer | `kiran.electricity@fixmycity.local` | `Officer@123` |
| Officer | `meena.sanitation@fixmycity.local` | `Officer@123` |

Citizens register through `citizen/register.php`.

## Database

Import `database/schema.sql` for offline XAMPP use. The main tables are `users`, `departments`, `categories`, `complaints`, `complaint_status_log`, `resolutions`, `feedback`, and `notifications`.

The managed Docker image runs only the PHP website and initializes the schema in the background while Apache remains available for health checks.
