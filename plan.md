# FixMyCity Managed Hosting Migration Plan

## Product scope

FixMyCity is a civic complaint management system with citizen, officer, and administrator roles. The managed version preserves complaint creation, category routing, photo evidence, OpenStreetMap-based location selection centered on Surat, complaint tracking, officer resolution workflows, admin dashboards, notifications, and AI-assisted verification with a safe manual-review fallback.

## Implementation approach

- Reuse the repaired PHP/MySQL application as the application layer so the existing role-based workflows and map experience remain intact.
- Run the PHP application in a managed container using Apache and PHP 8.3.
- Adapt the database connector to the managed `DATABASE_URL` MySQL DSN, including TLS support, without embedding credentials.
- Add an idempotent managed migration entrypoint that initializes the managed database only when the application schema is absent.
- Keep URLs root-relative for Preview and published proxy compatibility.
- Keep AI verification optional at runtime: when the YOLO service is configured it is used; when it is unavailable, submissions are marked for manual review instead of failing.
- Preserve the existing Bootstrap/Leaflet visual language and map interaction fix.

## Project structure

- `index.php`, `citizen/`, `officer/`, `admin/`: rendered application routes and role workflows.
- `includes/`, `config/`: shared authentication, database, mail, and helper logic.
- `assets/`: shared CSS and JavaScript, including Leaflet map behavior.
- `database/`: schema and idempotent managed migration script.
- `uploads/`: local temporary upload compatibility paths; production storage integration remains isolated for follow-up hardening.
- `Dockerfile`, `docker-entrypoint.sh`: managed container build and startup contract.
- `health.php`: unauthenticated readiness endpoint.
- `manus-routes.json`: route manifest for managed website discovery.

## Design direction

Three candidate styles: civic-modern teal/amber interface (0.06); monochrome municipal dashboard (0.07); warm neighborhood service portal (0.05). Chosen style: civic-modern teal/amber, inherited from the repaired source.

- **Design movement:** civic-modern public-service dashboard.
- **Core principles:** clear status visibility, trustworthy forms, responsive density, and calm operational hierarchy.
- **Color philosophy:** deep teal signals institutional trust; amber highlights action and attention; soft gray keeps long forms readable.
- **Layout paradigm:** role-aware dashboard shell with wide work surfaces and focused action cards.
- **Signature elements:** teal navigation bar, amber action accents, and map-first location cards.
- **Interaction philosophy:** every action gives visible state feedback and never depends on AI availability.
- **Animation:** restrained transitions only; no motion that obscures civic data.
- **Typography system:** system sans stack with strong weight contrast for headings and compact labels.
- **Brand essence:** a dependable civic issue pipeline for residents and city teams; clear, practical, accountable.
- **Brand voice:** direct and reassuring. Example CTAs: “Report a New Issue” and “Track Resolution”.
- **Signature brand color:** FixMyCity deep teal `#0d3b3e`.
