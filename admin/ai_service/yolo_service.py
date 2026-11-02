"""FixMyCity advanced civic-vision service.

The service combines YOLO detections with explainable OpenCV measurements. A
single ordinary photo cannot provide survey-grade metres without calibration,
so the API reports image-relative area/width/height percentages and labels the
measurement basis clearly. A reference width can optionally be supplied by a
future calibrated capture flow.
"""
from __future__ import annotations

import base64
import logging
import os
from datetime import datetime
from typing import Any

import cv2
import numpy as np
from flask import Flask, jsonify, request
from ultralytics import YOLO

logging.basicConfig(level=logging.INFO, format='%(asctime)s [%(levelname)s] %(message)s')
logger = logging.getLogger('fixmycity-ai')
app = Flask(__name__)

CUSTOM_MODEL_PATH = os.path.join(os.path.dirname(__file__), 'model', 'civic_issues_best.pt')
BASE_MODEL_NAME = os.getenv('YOLO_BASE_MODEL', 'yolov8n.pt')
_model: YOLO | None = None
_using_custom_model = False
_model_error: str | None = None

CATEGORY_KEYWORDS = {
    'pothole': ['pothole', 'road', 'damage', 'crack', 'hole'],
    'broken footpath': ['footpath', 'pavement', 'sidewalk', 'road'],
    'water leakage': ['water', 'leak', 'pipe'],
    'no water supply': ['water', 'pipe', 'tap'],
    'streetlight not working': ['streetlight', 'lamp', 'pole', 'light'],
    'exposed wiring': ['wire', 'cable', 'electric', 'pole'],
    'garbage overflow': ['garbage', 'trash', 'waste', 'bin'],
    'blocked drainage': ['drain', 'sewage', 'water', 'gutter'],
    'illegal encroachment': ['building', 'structure', 'tent', 'stall'],
}
ROAD_CATEGORIES = {'pothole', 'broken footpath'}


def get_model() -> YOLO | None:
    global _model, _using_custom_model, _model_error
    if _model is not None or _model_error is not None:
        return _model
    try:
        if os.path.exists(CUSTOM_MODEL_PATH):
            _model = YOLO(CUSTOM_MODEL_PATH)
            _using_custom_model = True
            logger.info('Loaded custom civic-issue model')
        else:
            _model = YOLO(BASE_MODEL_NAME)
            _using_custom_model = False
            logger.info('Loaded general YOLO model with civic heuristics')
    except Exception as exc:  # keep health endpoint alive if a weight is unavailable
        _model_error = str(exc)
        logger.exception('Model loading failed')
    return _model


def analyze_image_features(image_path: str) -> dict[str, float]:
    img = cv2.imread(image_path)
    if img is None:
        return {'edge_density': 0.0, 'dark_ratio': 0.0, 'color_variance': 0.0, 'brightness': 0.0}
    img = cv2.resize(img, (640, 640))
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    edges = cv2.Canny(gray, 80, 160)
    return {
        'edge_density': round(float(np.count_nonzero(edges)) / edges.size, 4),
        'dark_ratio': round(float(np.count_nonzero(gray < 60)) / gray.size, 4),
        'brightness': round(float(np.mean(gray)), 2),
        'color_variance': round(float(np.std(img)), 2),
    }


def run_yolo_detection(image_path: str) -> list[dict[str, Any]]:
    model = get_model()
    if model is None:
        return []
    try:
        results = model.predict(source=image_path, verbose=False, conf=0.20)
    except Exception as exc:
        logger.error('YOLO inference failed: %s', exc)
        return []
    img = cv2.imread(image_path)
    height, width = img.shape[:2] if img is not None else (1, 1)
    image_area = max(1, width * height)
    detections: list[dict[str, Any]] = []
    for result in results:
        names = result.names
        for box in result.boxes:
            cls_id = int(box.cls[0])
            confidence = float(box.conf[0])
            x1, y1, x2, y2 = [float(v) for v in box.xyxy[0].tolist()]
            box_w = max(0.0, x2 - x1)
            box_h = max(0.0, y2 - y1)
            area_px = box_w * box_h
            detections.append({
                'label': names.get(cls_id, str(cls_id)),
                'confidence': round(confidence * 100, 2),
                'bbox': [round(x1, 1), round(y1, 1), round(x2, 1), round(y2, 1)],
                'area_px': round(area_px, 1),
                'area_percent': round(area_px / image_area * 100, 3),
                'width_percent': round(box_w / max(1, width) * 100, 3),
                'height_percent': round(box_h / max(1, height) * 100, 3),
            })
    detections.sort(key=lambda item: item['confidence'], reverse=True)
    return detections


def keyword_match_score(category: str, detections: list[dict[str, Any]]) -> float:
    keywords = CATEGORY_KEYWORDS.get(category.strip().lower(), [])
    best = 0.0
    for detection in detections:
        label = detection['label'].lower()
        if any(keyword in label or label in keyword for keyword in keywords):
            best = max(best, float(detection['confidence']))
    return best


def estimate_confidence(category: str, detections: list[dict[str, Any]], features: dict[str, float]) -> float:
    yolo_signal = keyword_match_score(category, detections)
    heuristic_signal = min(100.0, features['edge_density'] * 220 + features['color_variance'] / 3.5)
    if _using_custom_model:
        confidence = yolo_signal * 0.85 + heuristic_signal * 0.15
    elif yolo_signal > 0:
        confidence = yolo_signal * 0.5 + heuristic_signal * 0.5
    else:
        confidence = min(heuristic_signal, 78.0)
    return round(max(0.0, min(100.0, confidence)), 2)


def estimate_severity(confidence: float, features: dict[str, float], category: str) -> str:
    score = confidence * 0.6 + features['edge_density'] * 4000 * 0.25 + features['dark_ratio'] * 100 * 0.15
    if category.strip().lower() in {'exposed wiring', 'illegal encroachment', 'water leakage'}:
        score += 15
    if score >= 85:
        return 'critical'
    if score >= 60:
        return 'high'
    if score >= 35:
        return 'medium'
    return 'low'


def build_damage_metrics(image_path: str, category: str, detections: list[dict[str, Any]], features: dict[str, float], confidence: float) -> dict[str, Any]:
    img = cv2.imread(image_path)
    if img is None:
        return {'available': False, 'note': 'The image could not be decoded.'}
    height, width = img.shape[:2]
    category_key = category.strip().lower()
    relevant = detections if category_key in ROAD_CATEGORIES else []
    basis = 'YOLO bounding boxes' if relevant else 'edge/texture heuristic'

    if relevant:
        x1 = min(d['bbox'][0] for d in relevant)
        y1 = min(d['bbox'][1] for d in relevant)
        x2 = max(d['bbox'][2] for d in relevant)
        y2 = max(d['bbox'][3] for d in relevant)
        area_percent = min(100.0, sum(d['area_percent'] for d in relevant))
    else:
        gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
        edges = cv2.Canny(gray, 80, 160)
        kernel = np.ones((5, 5), np.uint8)
        mask = cv2.dilate(edges, kernel, iterations=1)
        contours, _ = cv2.findContours(mask, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)
        contour = max(contours, key=cv2.contourArea) if contours else None
        if contour is not None and cv2.contourArea(contour) > 80:
            x, y, w, h = cv2.boundingRect(contour)
            x1, y1, x2, y2 = x, y, x + w, y + h
            area_percent = min(100.0, cv2.contourArea(contour) / (width * height) * 100)
        else:
            x1, y1, x2, y2 = 0, 0, 0, 0
            area_percent = 0.0

    box_width = max(0.0, x2 - x1)
    box_height = max(0.0, y2 - y1)
    severity_score = round(min(100.0, confidence * 0.55 + area_percent * 2.0 + features['edge_density'] * 3000), 2)
    if severity_score >= 85:
        size_label = 'critical footprint'
    elif severity_score >= 60:
        size_label = 'large visible footprint'
    elif severity_score >= 35:
        size_label = 'medium visible footprint'
    else:
        size_label = 'small visible footprint'

    return {
        'available': True,
        'basis': basis,
        'area_percent': round(area_percent, 2),
        'width_percent': round(box_width / max(1, width) * 100, 2),
        'height_percent': round(box_height / max(1, height) * 100, 2),
        'bbox': [round(x1, 1), round(y1, 1), round(x2, 1), round(y2, 1)],
        'severity_score': severity_score,
        'size_label': size_label,
        'real_world_size_m': None,
        'note': 'Image-relative estimate. Real-world metres require a calibrated reference in the photo.',
    }


def create_heatmap_base64(image_path: str, damage_metrics: dict[str, Any], detections: list[dict[str, Any]]) -> str | None:
    img = cv2.imread(image_path)
    if img is None:
        return None
    original_height, original_width = img.shape[:2]
    img = cv2.resize(img, (640, 640))
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    edges = cv2.Canny(gray, 60, 140)
    heat = cv2.applyColorMap(cv2.normalize(edges, None, 0, 255, cv2.NORM_MINMAX), cv2.COLORMAP_JET)
    overlay = cv2.addWeighted(img, 0.62, heat, 0.38, 0)
    for detection in detections:
        x1, y1, x2, y2 = detection['bbox']
        x1 = int(x1 * 640 / max(1, original_width)); x2 = int(x2 * 640 / max(1, original_width))
        y1 = int(y1 * 640 / max(1, original_height)); y2 = int(y2 * 640 / max(1, original_height))
        cv2.rectangle(overlay, (max(0, x1), max(0, y1)), (min(639, x2), min(639, y2)), (0, 255, 255), 2)
        cv2.putText(overlay, f"{detection['label']} {detection['confidence']:.0f}%", (max(0, x1), max(18, y1 - 5)), cv2.FONT_HERSHEY_SIMPLEX, 0.45, (0, 255, 255), 1, cv2.LINE_AA)
    ok, encoded = cv2.imencode('.jpg', overlay, [int(cv2.IMWRITE_JPEG_QUALITY), 78])
    return base64.b64encode(encoded.tobytes()).decode('ascii') if ok else None


def fallback_response(message: str = 'AI service unavailable — flagged for manual review.') -> dict[str, Any]:
    return {'success': False, 'label': None, 'confidence': None, 'severity': 'medium', 'is_suspicious': 0, 'match_score': None, 'verified': 0, 'message': message}


@app.get('/health')
def health():
    return jsonify({'status': 'ok', 'model': 'custom-civic-issues' if _using_custom_model else 'yolov8n + geometry heuristics', 'model_ready': get_model() is not None, 'model_error': _model_error, 'time': datetime.now().isoformat()})


@app.post('/analyze')
def analyze():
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
        before_features = analyze_image_features(compare_path) if compare_path and os.path.exists(compare_path) else None
        if before_features:
            edge_drop = max(0.0, before_features['edge_density'] - features['edge_density'])
            match_score = round(min(100.0, 45.0 + edge_drop * 300), 2)
        else:
            match_score = round(min(90.0, 50.0 + features['brightness'] / 4), 2)
        return jsonify({'success': True, 'match_score': match_score, 'confidence': match_score, 'verified': match_score >= 55.0, 'label': top_label, 'detections': detections, 'note': 'Resolution image compared against original complaint photo.' if before_features else 'Original photo unavailable; scored on image quality alone.'})

    damage_metrics = build_damage_metrics(image_path, category, detections, features, confidence)
    heatmap = create_heatmap_base64(image_path, damage_metrics, detections)
    severity = estimate_severity(confidence, features, category)
    return jsonify({
        'success': True,
        'label': top_label,
        'confidence': confidence,
        'severity': severity,
        'is_suspicious': confidence < 25.0,
        'detections': detections,
        'features': features,
        'damage_metrics': damage_metrics,
        'heatmap_base64': heatmap,
        'model_used': 'custom-civic-issues' if _using_custom_model else 'yolov8n-general+geometry-heuristics',
    })


if __name__ == '__main__':
    app.run(host='127.0.0.1', port=int(os.getenv('AI_PORT', '5000')), debug=False)
