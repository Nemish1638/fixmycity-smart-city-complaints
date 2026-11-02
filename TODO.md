# FixMyCity Managed Delivery

## Managed application container and database

- [ ] The permanent hosted application runs the existing FixMyCity PHP application in a managed container.
- [ ] The application connects to the managed MySQL database using the runtime `DATABASE_URL` and TLS-aware configuration.
- [ ] Database initialization is idempotent and does not drop existing managed data on restart.
- [ ] An unauthenticated health endpoint returns success for managed readiness checks.

## Citizen experience

- [ ] Citizens can register, log in, submit complaints, choose a category, describe the issue, upload photo evidence, and select a map location.
- [ ] The complaint map renders interactively, is centered around Surat, supports click/drag/zoom, and captures latitude, longitude, and address.
- [ ] Citizens can view complaint history, tracking timelines, resolution evidence, and feedback controls.

## Officer and administrator experience

- [ ] Officers can view assigned complaints, update status, and submit resolution evidence.
- [ ] Administrators can manage complaints, users, departments, assignments, and reports.
- [ ] Role-based access controls remain enforced by the application.

## AI and resilience

- [ ] YOLO verification is used when its configured service is reachable.
- [ ] Unavailable or invalid AI responses fall back to manual review without blocking complaint submission.

## Managed delivery

- [ ] Preview serves the migrated application on the configured runtime port.
- [ ] A container deployment declaration and Dockerfile are committed.
- [ ] The intended checkpoint is published successfully and the final public URL is reported only after publication confirmation.

## Advanced YOLO road-damage intelligence

- [x] The YOLO service returns bounding boxes, confidence, image-relative damaged area, width/height footprint, and an explainable severity score for road and footpath complaints.
- [x] Each successful AI complaint analysis stores a JPEG heatmap overlay beside the evidence image and references it in the complaint AI record.
- [x] Citizens and administrators can view the AI damage footprint and heatmap overlay on complaint detail screens.
- [x] Administrators can view a city-level Leaflet hotspot heatmap weighted by complaint density and AI severity.
- [x] The service falls back to edge/texture geometry when a custom civic model is not installed, and clearly labels the estimate as image-relative rather than survey-grade metres.
