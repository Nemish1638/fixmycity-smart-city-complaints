# FixMyCity — Smart City Complaint System

A final-year diploma engineering project (GTU SBTP) — a role-based web platform
where citizens report civic issues (potholes, garbage, water leaks, broken
streetlights, etc.), department officers resolve them, and admins manage the
whole workflow — with a Python + YOLO AI service that verifies complaint and
resolution photos automatically.

**Tech stack:** HTML5, CSS3, Bootstrap 5, JavaScript, AJAX, PHP 8, MySQL,
PHPMailer, Leaflet.js + OpenStreetMap, Chart.js, Python + YOLOv8 (Ultralytics).

---

## 1. Project Structure

```
fixmycity/
├── admin/              Admin panel (users, departments, assignment, analytics)
├── officer/             Officer panel (assigned complaints, resolution upload)
├── citizen/             Citizen panel (register/login/OTP, submit, track)
├── includes/            Shared PHP: auth.php, functions.php, header/footer
├── config/               db.php, mail.php (EDIT THESE before running)
├── database/             schema.sql — import this first
├── assets/               css/style.css, js/main.js
├── uploads/               complaint & resolution photos (created at runtime)
├── vendor/PHPMailer/     PHPMailer library (already included, no Composer needed)
├── ai_service/            Python + YOLOv8 AI microservice (yolo_service.py)
├── index.php              Landing page
└── logout.php
```

## 2. Requirements

- PHP 8.0+ with `mysqli`, `curl`, `fileinfo`, `mbstring` extensions
- MySQL 8 / MariaDB 10.4+
- A local server stack — XAMPP / WAMP / Laragon (Windows) or plain Apache+PHP+MySQL (Linux/Mac)
- Python 3.9+ (for the AI service)
- Internet access on first AI-service run (to auto-download YOLOv8n weights, ~6MB)

## 3. Setup — Web App (PHP + MySQL)

1. Copy the `fixmycity/` folder into your server's web root
   (e.g. `C:\xampp\htdocs\fixmycity` or `/var/www/html/fixmycity`).
2. Create the database: open phpMyAdmin (or the `mysql` CLI) and import
   **`database/schema.sql`**. This creates the `fixmycity` database, all
   tables, seed departments/categories, and demo accounts.
3. Edit **`config/db.php`**: set `DB_HOST`, `DB_USER`, `DB_PASS`, and `BASE_URL`
   to match your environment (defaults match a stock XAMPP install).
4. Edit **`config/mail.php`**: set your SMTP credentials (e.g. a Gmail address
   + [App Password](https://myaccount.google.com/apppasswords)) so OTP and
   notification emails actually send. If you skip this, registration still
   works — the OTP is written to the PHP error log as a fallback
   (`error_log`, visible in XAMPP's `php_error_log`), so you can still test
   the flow without real SMTP.
5. Visit `http://localhost/fixmycity/` in your browser.

### Demo accounts (from schema.sql seed data)

| Role    | Email                              | Password    |
|---------|-------------------------------------|-------------|
| Admin   | admin@fixmycity.local               | Admin@123   |
| Officer | ramesh.roads@fixmycity.local        | Officer@123 |
| Officer | sunita.water@fixmycity.local        | Officer@123 |
| Officer | kiran.electricity@fixmycity.local   | Officer@123 |
| Officer | meena.sanitation@fixmycity.local    | Officer@123 |

Citizens self-register via `citizen/register.php` (email OTP verification).

## 4. Setup — AI Verification Service (Python + YOLO)

On Windows/XAMPP, double-click `ai_service/start_yolo_service.bat`. It creates a local virtual environment, installs the requirements, and starts the service. Keep its terminal window open while using FixMyCity.

Manual alternative:
```bash
cd ai_service
python -m venv .venv
.venv\Scripts\activate
pip install -r requirements.txt
python yolo_service.py
```

Verify the service by opening `http://127.0.0.1:5000/health`. This starts a Flask API on `http://127.0.0.1:5000`, matching `AI_SERVICE_URL`
in `config/db.php`. **Keep this running alongside your PHP server** — the
citizen "submit complaint" and officer "upload resolution" pages call it
automatically over HTTP. If it's offline, the app still works normally; the
complaint is just flagged for manual review instead of an AI score.

See **`ai_service/README.md`** for details on how the AI feature works, and
how to swap in a custom-trained civic-issue model instead of the general
YOLOv8n fallback.

## 5. How the Roles Work

- **Citizen** — registers with email OTP, submits complaints (category,
  photo, map-picked location), tracks status on a timeline, gets email
  notifications, leaves feedback once resolved.
- **Officer** — sees complaints assigned to their department, updates status,
  adds remarks, uploads a resolution photo (auto-analyzed by AI to check the
  issue is actually fixed), views their own performance reports.
- **Admin** — manages users & departments, assigns complaints to officers,
  views/manages all complaints, and gets full analytics: trends, category
  breakdowns, officer performance, and AI-effectiveness stats (Chart.js).

## 6. AI Feature Summary

For every complaint photo, `ai_service/yolo_service.py` runs YOLO object
detection plus image-feature analysis to produce:
- **Confidence score** (0–100%) — how well the photo matches the selected category
- **Severity estimate** (low/medium/high/critical) — used to set initial priority
- **Suspicious flag** — very low confidence photos are flagged for manual review
- **Resolution match score** — compares the officer's "after" photo against the
  citizen's "before" photo to verify the issue was actually fixed

See `ai_service/README.md` for the full explanation, including how it behaves
with the general-purpose model vs. a custom-trained one.

## 7. Notes for Your Report / Presentation

- All data lives in **MySQL only** (no other database used).
- Locations use **Leaflet.js + OpenStreetMap** (free, no API key required). The map and address lookup require internet access; if address lookup is unavailable, coordinates still work and the address can be entered manually.
- **PHPMailer** (vendored in `vendor/PHPMailer/`, no Composer needed) sends OTP
  and status-update emails over SMTP.
- **Chart.js** powers the admin/officer analytics dashboards.
- Role-based access control is centralized in `includes/auth.php`
  (`requireRole()`), and all database queries use prepared statements.


## Advanced YOLO Road-Damage Intelligence

The hosted AI service now returns YOLO detections with bounding boxes and confidence, estimates the visible damaged footprint for Pothole and Broken Footpath complaints, generates a JPEG heatmap overlay, and assigns an explainable damage score. The citizen tracking and admin complaint pages show the footprint and overlay. Admin Reports includes a Leaflet heatmap weighted by road/footpath complaint density and AI severity.

The service supports a custom `ai_service/model/civic_issues_best.pt` model. When that model is not present, it uses YOLOv8 plus an OpenCV edge/texture fallback and explicitly reports image-relative percentages. Survey-grade metres require a calibrated reference in the capture; the current UI intentionally avoids presenting uncalibrated pixels as real-world measurements.


## YOLO worker deployment

The repository includes the advanced YOLO source in `ai_service/yolo_service.py`, its pinned dependencies, and a standalone worker `ai_service/Dockerfile`. See [`YOLO_DEPLOYMENT.md`](YOLO_DEPLOYMENT.md) for local and container setup. The managed PHP website keeps YOLO optional so heavyweight PyTorch startup cannot block the web health check.
