# FixMyCity AI Verification Service

Python + YOLOv8 microservice that powers the AI Feature described in the
project spec: image-based issue verification, confidence scoring, severity
estimation, suspicious/mismatch flagging, and before/after resolution
comparison.

## Setup

```bash
cd ai_service
pip install -r requirements.txt
python yolo_service.py
```

The service starts on `http://127.0.0.1:5000` (matches `AI_SERVICE_URL` in
`config/db.php`). On first run, Ultralytics will automatically download the
base `yolov8n.pt` weights (~6MB) — this requires internet access once; after
that it's cached locally.

Verify it's running:
```bash
curl http://127.0.0.1:5000/health
```

## How it's used

`includes/functions.php` → `callAiVerification()` calls `POST /analyze`
whenever a citizen submits a complaint photo, and again whenever an officer
uploads a resolution photo. The PHP side never blocks on AI failure — if the
service is down, complaints are still saved and simply flagged for manual
review, so a diploma-project demo never breaks because the AI service isn't
running.

## Upgrading to a custom-trained model (recommended for a real deployment)

The stock YOLOv8n model is trained on COCO (people, cars, animals, furniture
— not potholes or garbage piles), so this service currently blends its
object-detection signal with heuristic image analysis (edge density, color
variance, brightness) to produce a genuinely useful, per-photo confidence
score. This is intentional and clearly documented in `yolo_service.py`.

For higher accuracy, fine-tune YOLOv8 on a labeled civic-issue dataset:

```bash
# 1. Label a dataset (Roboflow, LabelImg, or CVAT) with classes like:
#    pothole, garbage_pile, broken_streetlight, water_leak, exposed_wire, encroachment

# 2. Train
yolo train model=yolov8n.pt data=civic_issues.yaml epochs=100 imgsz=640

# 3. Drop the resulting weights here:
cp runs/detect/train/weights/best.pt ai_service/model/civic_issues_best.pt
```

`yolo_service.py` automatically detects and loads `model/civic_issues_best.pt`
if present, and switches its scoring to trust the fine-tuned model's own
detections directly — no other code changes needed.

## Running in production

The Flask dev server (`app.run(...)`) is fine for a diploma project demo.
For anything beyond that, run it behind a production WSGI server, e.g.:

```bash
pip install gunicorn
gunicorn -w 2 -b 127.0.0.1:5000 yolo_service:app
```
