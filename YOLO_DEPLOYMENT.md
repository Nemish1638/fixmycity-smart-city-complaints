# YOLO AI deployment

FixMyCity includes the YOLO service in `ai_service/yolo_service.py`. It provides:

- YOLO object detections and confidence scores
- Road/footpath damage footprint estimates
- Severity scoring
- Annotated image heatmaps
- Resolution-photo comparison
- `/health` and `/analyze` endpoints

## Run locally

```bash
cd ai_service
python -m venv .venv
. .venv/bin/activate
pip install -r requirements.txt
python yolo_service.py
```

The service listens on `http://127.0.0.1:5000` by default. Point the PHP application at it with `AI_SERVICE_URL=http://127.0.0.1:5000`.

## Run as a worker container

```bash
cd ai_service
docker build -t fixmycity-yolo .
docker run --rm -p 5000:5000 fixmycity-yolo
```

Set `AI_SERVICE_URL` in the PHP web application to the reachable worker URL. The managed PHP website intentionally does not install PyTorch/Ultralytics inside its web container because those heavyweight dependencies caused the web health probe to time out. When `AI_SERVICE_URL` is empty or unavailable, complaints remain usable and are flagged for manual review.

## Custom model

Place a custom model at `ai_service/model/civic_issues_best.pt` and set `YOLO_BASE_MODEL` only when a different fallback weight is required. Model weights are excluded from Git history; the worker downloads `yolov8n.pt` on first use when no custom model is present.

Measurements are image-relative percentages unless the capture includes a calibrated reference. They must not be presented as survey-grade metres without calibration.
