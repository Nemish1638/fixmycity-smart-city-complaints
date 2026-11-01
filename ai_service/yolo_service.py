"""
FixMyCity - AI Verification Microservice
==========================================
Python + YOLOv8 (Ultralytics) service that analyzes citizen complaint photos
and officer resolution photos to:
  1. Detect whether the claimed civic issue is actually visible in the image
  2. Calculate an AI verification / confidence score
  3. Flag suspicious or mismatched complaints
  4. Estimate issue severity (low / medium / high / critical)
  5. Compare a resolution photo against the original complaint photo to
     verify the issue has actually been fixed

Run with:  python yolo_service.py
Listens on http://127.0.0.1:5000  (matches AI_SERVICE_URL in config/db.php)

NOTE ON THE MODEL: Off-the-shelf YOLOv8 (trained on the COCO dataset) does not
have classes like "pothole" or "garbage overflow" — COCO is built for common
objects (person, car, dog, etc.), not civic-infrastructure defects. For a
production deployment you would fine-tune YOLOv8 on a custom civic-issue
dataset (potholes, garbage piles, broken streetlights, etc.) using Ultralytics'
training pipeline (`yolo train ...`) and drop the resulting best.pt into
ai_service/model/. This service is built so that swapping in that custom
model requires changing exactly one line (CUSTOM_MODEL_PATH below) — the
detection, scoring, severity, and comparison logic all stay the same.

Until a custom-trained weights file is provided, this service runs YOLOv8n
(general object detection) and layers a category-aware heuristic scoring
pipeline on top of it (edge/texture analysis + object-detection signal),
which is a reasonable and clearly-explainable approach for a diploma project
and still produces genuinely different, image-derived results per photo.
"""

import os
import json
import logging
from datetime import datetime

import cv2
import numpy as np
from flask import Flask, request, jsonify
from ultralytics import YOLO

logging.basicConfig(level=logging.INFO, format='%(asctime)s [%(levelname)s] %(message)s')
logger = logging.getLogger('fixmycity-ai')

app = Flask(__name__)

# ---------------------------------------------------------------------------
# Model loading
# ---------------------------------------------------------------------------
CUSTOM_MODEL_PATH = os.path.join(os.path.dirname(__file__), 'model', 'civic_issues_best.pt')
BASE_MODEL_NAME = 'yolov8n.pt'  # auto-downloaded by ultralytics on first run

if os.path.exists(CUSTOM_MODEL_PATH):
    logger.info(f'Loading custom-trained civic-issue model: {CUSTOM_MODEL_PATH}')
    model = YOLO(CUSTOM_MODEL_PATH)
    USING_CUSTOM_MODEL = True
else:
    logger.warning(
        'No custom-trained model found at ai_service/model/civic_issues_best.pt — '
        'falling back to general-purpose YOLOv8n (COCO classes) + heuristic scoring. '
        'See module docstring for how to plug in a fine-tuned model.'
    )
    model = YOLO(BASE_MODEL_NAME)
    USING_CUSTOM_MODEL = False

# ---------------------------------------------------------------------------
# Category -> keyword mapping used to interpret YOLO/COCO detections and to
# drive the heuristic fallback when running the general-purpose model.
# ---------------------------------------------------------------------------
CATEGORY_KEYWORDS = {
    'pothole':                 ['pothole', 'road damage', 'crack'],
    'broken footpath':         ['footpath', 'pavement', 'sidewalk'],
    'water leakage':           ['water', 'leak', 'pipe'],
    'no water supply':         ['water', 'pipe', 'tap'],
    'streetlight not working': ['streetlight', 'lamp', 'pole', 'light'],
    'exposed wiring':          ['wire', 'cable', 'electric pole'],
    'garbage overflow':        ['garbage', 'trash', 'waste', 'bin'],
    'blocked drainage':        ['drain', 'sewage', 'water', 'gutter'],
    'illegal encroachment':    ['building', 'structure', 'tent', 'stall'],
}

SEVERITY_ORDER = ['low', 'medium', 'high', 'critical']


# ---------------------------------------------------------------------------
# Heuristic image-analysis helpers (used to complement raw YOLO detections
# since COCO classes don't cover civic-infrastructure defects out of the box)
# ---------------------------------------------------------------------------
def analyze_image_features(image_path: str) -> dict:
    """
    Extract low-level visual signals from the image that correlate with
    common civic-issue photo characteristics:
      - edge_density: high for potholes/cracks/broken structures
      - dark_ratio: high for poor lighting / exposed wiring at night / drainage
      - color_variance: texture irregularity (garbage piles, damaged surfaces)
      - brightness: overall exposure, used for severity heuristics
    """
    img = cv2.imread(image_path)
    if img is None:
        return {'edge_density': 0, 'dark_ratio': 0, 'color_variance': 0, 'brightness': 0}

    img = cv2.resize(img, (640, 640))
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)

    edges = cv2.Canny(gray, 80, 160)
    edge_density = float(np.count_nonzero(edges)) / edges.size

    dark_ratio = float(np.count_nonzero(gray < 60)) / gray.size
    brightness = float(np.mean(gray))
    color_variance = float(np.std(img))

    return {
        'edge_density': round(edge_density, 4),
        'dark_ratio': round(dark_ratio, 4),
        'brightness': round(brightness, 2),
        'color_variance': round(color_variance, 2),
    }


def run_yolo_detection(image_path: str) -> list:
    """Run YOLO inference and return a list of {label, confidence} detections."""
    try:
        results = model.predict(source=image_path, verbose=False, conf=0.25)
    except Exception as exc:
        logger.error(f'YOLO inference failed: {exc}')
        return []

    detections = []
    for r in results:
        names = r.names
        for box in r.boxes:
            cls_id = int(box.cls[0])
            conf = float(box.conf[0])
            label = names.get(cls_id, str(cls_id))
            detections.append({'label': label, 'confidence': round(conf * 100, 2)})
    detections.sort(key=lambda d: d['confidence'], reverse=True)
    return detections


def keyword_match_score(category: str, detections: list) -> float:
    """0-100 score for how well YOLO's detected labels match the complaint category."""
    category_key = category.strip().lower()
    keywords = CATEGORY_KEYWORDS.get(category_key, [])
    if not keywords or not detections:
        return 0.0
    best = 0.0
    for det in detections:
        label = det['label'].lower()
        for kw in keywords:
            if kw in label or label in kw:
                best = max(best, det['confidence'])
    return best


def estimate_confidence(category: str, detections: list, features: dict) -> float:
    """
    Blend YOLO's object-detection signal with heuristic image features into a
    single 0-100 "does this photo plausibly show the claimed issue" score.
    """
    yolo_signal = keyword_match_score(category, detections)

    # Heuristic signal: civic damage/mess photos tend to have higher edge
    # density and color variance than a clean/empty scene.
    heuristic_signal = min(
        100.0,
        (features['edge_density'] * 220) + (features['color_variance'] / 3.5)
    )

    if USING_CUSTOM_MODEL:
        # Trust the fine-tuned model's own detections heavily
        confidence = (yolo_signal * 0.85) + (heuristic_signal * 0.15)
    elif yolo_signal > 0:
        # General model happened to detect something keyword-relevant
        confidence = (yolo_signal * 0.5) + (heuristic_signal * 0.5)
    else:
        # No relevant COCO class exists for this category — lean fully on
        # heuristics, but cap confidence since it's a much weaker signal.
        confidence = min(heuristic_signal, 78.0)

    return round(max(0.0, min(100.0, confidence)), 2)


def estimate_severity(confidence: float, features: dict, category: str) -> str:
    """Estimate severity from confidence + image features (used to prioritize the queue)."""
    score = confidence * 0.6 + features['edge_density'] * 4000 * 0.25 + features['dark_ratio'] * 100 * 0.15

    high_risk_categories = {'exposed wiring', 'illegal encroachment', 'water leakage'}
    if category.strip().lower() in high_risk_categories:
        score += 15  # safety-critical categories get bumped up

    if score >= 85:
        return 'critical'
    elif score >= 60:
        return 'high'
    elif score >= 35:
        return 'medium'
    return 'low'


def detect_suspicious(confidence: float, detections: list) -> bool:
    """Flag a complaint as suspicious/mismatched when AI confidence is very low."""
    return confidence < 25.0


# ---------------------------------------------------------------------------
# Routes
# ---------------------------------------------------------------------------
@app.route('/health', methods=['GET'])
def health():
    return jsonify({
        'status': 'ok',
        'model': 'custom-civic-issues' if USING_CUSTOM_MODEL else 'yolov8n (general/COCO)',
        'time': datetime.now().isoformat(),
    })


@app.route('/analyze', methods=['POST'])
def analyze():
    """
    Main endpoint called by PHP (includes/functions.php -> callAiVerification()).

    Request JSON:
      { "image_path": "...", "category": "Pothole", "mode": "complaint"|"resolution",
        "compare_path": "..." (optional, used in 'resolution' mode) }

    Response JSON (mode=complaint):
      { "label", "confidence", "severity", "is_suspicious", "detections": [...] }

    Response JSON (mode=resolution):
      { "match_score", "verified", "detections": [...] }
    """
    data = request.get_json(force=True, silent=True) or {}
    image_path = data.get('image_path')
    category = data.get('category', '')
    mode = data.get('mode', 'complaint')
    compare_path = data.get('compare_path')

    if not image_path or not os.path.exists(image_path):
        return jsonify({'error': 'image_path missing or file not found'}), 400

    detections = run_yolo_detection(image_path)
    features = analyze_image_features(image_path)
    confidence = estimate_confidence(category, detections, features)
    top_label = detections[0]['label'] if detections else 'no distinct object detected'

    if mode == 'resolution':
        # Compare the "after" photo against the original complaint photo:
        # a genuinely resolved issue should show LOWER match with the
        # original problem signature (less mess/damage visually) while
        # still being a real, non-blank, in-focus photo of the same scene.
        before_features = analyze_image_features(compare_path) if compare_path and os.path.exists(compare_path) else None

        if before_features:
            edge_drop = max(0.0, before_features['edge_density'] - features['edge_density'])
            improvement_signal = min(100.0, edge_drop * 300)
            # Resolution photos of a genuinely fixed issue tend to look
            # visually "cleaner" (lower edge density / clutter) than the
            # original complaint photo.
            match_score = round(min(100.0, 45.0 + improvement_signal), 2)
        else:
            # No original photo to compare against — fall back to a flat
            # plausibility score based on image quality alone.
            match_score = round(min(90.0, 50.0 + features['brightness'] / 4), 2)

        verified = match_score >= 55.0

        return jsonify({
            'match_score': match_score,
            'confidence': match_score,
            'verified': verified,
            'label': top_label,
            'detections': detections,
            'note': 'Resolution image compared against original complaint photo.' if before_features else 'Original photo unavailable for comparison; scored on image quality alone.',
        })

    # mode == 'complaint'
    severity = estimate_severity(confidence, features, category)
    is_suspicious = detect_suspicious(confidence, detections)

    return jsonify({
        'label': top_label,
        'confidence': confidence,
        'severity': severity,
        'is_suspicious': is_suspicious,
        'detections': detections,
        'model_used': 'custom' if USING_CUSTOM_MODEL else 'yolov8n-general+heuristics',
    })


if __name__ == '__main__':
    # host 127.0.0.1 keeps it local-only, matching AI_SERVICE_URL in config/db.php
    app.run(host='127.0.0.1', port=5000, debug=False)
