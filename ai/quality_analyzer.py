#!/usr/bin/env python3
"""
BuildBack AI Material Quality Analyzer
Predicts whether a construction material image (Brick, Steel, Sand, Concrete, Timber, Tile)
is Good, Average, or Damaged, and identifies specific damage types.

Inference priority:
1. Trained Deep Learning ONNX model (ai/models/quality_cnn.onnx) via onnxruntime or OpenCV DNN
2. Trained Local scikit-learn ML model (ai/models/quality_classifier.joblib)
3. Deterministic Computer-Vision Heuristic Fallback (Sobel/Laplacian/HSV/Texture)
"""

import json
import os
import sys
import numpy as np

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
if SCRIPT_DIR not in sys.path:
    sys.path.insert(0, SCRIPT_DIR)

from quality_features import (
    check_construction_relevance,
    compute_blur_score,
    compute_cv_signals,
    compute_dhash,
    extract_ml_features,
    load_image_rgb,
    resolve_class_metadata,
)

DEFAULT_MODELS_DIR = os.path.join(SCRIPT_DIR, "models")


def _softmax(logits: np.ndarray) -> np.ndarray:
    shifted = logits - np.max(logits)
    exp = np.exp(shifted)
    return exp / (np.sum(exp) + 1e-12)


def _predict_onnx(rgb: np.ndarray, models_dir: str):
    onnx_path = os.path.join(models_dir, "quality_cnn.onnx")
    labels_path = os.path.join(models_dir, "quality_cnn_labels.json")
    if not (os.path.isfile(onnx_path) and os.path.isfile(labels_path)):
        return None

    with open(labels_path, "r", encoding="utf-8") as f:
        meta = json.load(f)

    classes = meta["classes"]
    size = int(meta.get("input_size", 224))
    mean = np.array(meta.get("mean", [0.485, 0.456, 0.406]), dtype=np.float32).reshape(1, 1, 3)
    std = np.array(meta.get("std", [0.229, 0.224, 0.225]), dtype=np.float32).reshape(1, 1, 3)

    import cv2
    resized = cv2.resize(rgb, (size, size), interpolation=cv2.INTER_AREA).astype(np.float32) / 255.0
    normed = (resized - mean) / np.maximum(std, 1e-6)
    blob = np.transpose(normed, (2, 0, 1))[None, ...].astype(np.float32)

    raw_out = None
    backend = None
    try:
        import onnxruntime as ort
        sess = ort.InferenceSession(onnx_path, providers=["CPUExecutionProvider"])
        in_name = sess.get_inputs()[0].name
        raw_out = sess.run(None, {in_name: blob})[0][0]
        backend = "onnx_cnn_ort"
    except ImportError:
        net = cv2.dnn.readNetFromONNX(onnx_path)
        net.setInput(blob)
        raw_out = net.forward()[0]
        backend = "onnx_cnn_cvdnn"

    probs = _softmax(np.asarray(raw_out, dtype=np.float64)) if meta.get("output_is_logits", True) else np.asarray(raw_out, dtype=np.float64)
    probs = probs / (np.sum(probs) + 1e-12)
    return {
        "model_used": backend,
        "arch": meta.get("arch", "cnn"),
        "classes": classes,
        "probs": probs,
        "class_metadata": meta.get("class_metadata", {}),
    }


def _predict_sklearn(rgb: np.ndarray, models_dir: str):
    model_path = os.path.join(models_dir, "quality_classifier.joblib")
    if not os.path.isfile(model_path):
        return None

    import joblib
    bundle = joblib.load(model_path)
    pipeline = bundle["pipeline"]
    feats = extract_ml_features(rgb).reshape(1, -1)
    probs = pipeline.predict_proba(feats)[0]
    return {
        "model_used": f"ml_sklearn_{bundle.get('algorithm', 'rf').lower()}",
        "arch": bundle.get("algorithm", "sklearn"),
        "classes": list(bundle["classes"]),
        "probs": np.asarray(probs, dtype=np.float64),
        "class_metadata": bundle.get("class_metadata", {}),
    }


def _build_ml_report(rgb: np.ndarray, sig: dict, pred: dict, material_type: str) -> dict:
    classes = pred["classes"]
    probs = pred["probs"]
    meta_map = pred.get("class_metadata") or {}

    resolved = [meta_map.get(c) or resolve_class_metadata(c) for c in classes]
    top_idx = int(np.argmax(probs))
    top_class = classes[top_idx]
    top_meta = resolved[top_idx]
    top_conf = float(probs[top_idx] * 100.0)

    if top_class.lower() in ("non_material", "unrelated", "other", "random") or top_conf < 45.0:
        return {
            "status": "not_material",
            "is_valid_material": False,
            "is_good": False,
            "estimated_condition": "Unavailable",
            "quality_score": None,
            "detected_defects": [],
            "analysis_summary": (
                f"Low confidence ({top_conf:.1f}%): this image does not clearly match a construction material "
                "(bricks, steel, cement, sand, tiles, wood, doors, or windows)."
            ),
            "metrics": {
                "model_used": pred["model_used"],
                "predicted_class": top_class,
                "prediction_confidence_pct": round(top_conf, 1),
                "analyzed_resolution": f"{sig['w_px']}x{sig['h_px']}",
            },
        }

    # Probability-weighted quality score [0..100]
    weighted_score = float(sum(float(p) * float(m.get("base_score", 50.0)) for p, m in zip(probs, resolved)))
    quality_score = max(8.0, min(98.0, weighted_score))

    good_prob = float(sum(p for p, m in zip(probs, resolved) if m.get("condition") == "Good"))
    damaged_prob = float(sum(p for p, m in zip(probs, resolved) if m.get("condition") == "Damaged"))

    if top_meta["condition"] == "Good" and good_prob >= 0.50 and damaged_prob < 0.35:
        condition = "Good"
    elif top_meta["condition"] == "Damaged" or damaged_prob >= 0.45 or quality_score < 48.0:
        condition = "Damaged"
    else:
        condition = "Average"

    is_good = condition == "Good"

    defects = []
    seen_types = set()
    # Add predicted damage/wear classes sorted by probability
    for idx in np.argsort(-probs):
        p = float(probs[idx])
        m = resolved[idx]
        if m.get("condition") == "Good":
            continue
        if idx == top_idx or p >= 0.22:
            dtype = m.get("defect_type") or "surface_damage"
            if dtype in seen_types:
                continue
            seen_types.add(dtype)
            sev = "High" if (m.get("condition") == "Damaged" and p >= 0.45) else "Moderate"
            defects.append({
                "type": dtype,
                "label": m.get("defect_label") or f"Detected {classes[idx]}",
                "severity": sev,
                "confidence_pct": round(p * 100.0, 1),
            })

    # Supplement with physical CV signals when damaged but defect type wasn't specific
    if not is_good and not defects:
        defects.append({
            "type": "surface_damage",
            "label": "Surface Irregularity / Material Wear",
            "severity": "High" if condition == "Damaged" else "Moderate",
            "confidence_pct": round(top_conf, 1),
        })

    mat_prefix = f"{material_type.capitalize()} " if material_type and material_type != "auto" else "Material "
    if is_good:
        summary = (
            f"ML inspection ({pred['arch']}) classified this {mat_prefix.lower()}sample as GOOD "
            f"({top_conf:.1f}% confidence, quality score {quality_score:.1f}/100) with no significant structural damage."
        )
    else:
        defect_names = ", ".join(d["label"] for d in defects)
        summary = (
            f"ML inspection ({pred['arch']}) classified this {mat_prefix.lower()}sample as {condition.upper()} (not good). "
            f"Detected damage: {defect_names}. Quality score: {quality_score:.1f}/100."
        )

    class_probs = {str(c): round(float(p) * 100.0, 2) for c, p in zip(classes, probs)}
    return {
        "status": "completed",
        "is_valid_material": True,
        "is_good": is_good,
        "estimated_condition": condition,
        "quality_score": round(quality_score, 2),
        "detected_defects": defects,
        "analysis_summary": summary,
        "metrics": {
            "model_used": pred["model_used"],
            "predicted_class": top_class,
            "prediction_confidence_pct": round(top_conf, 1),
            "material_type": material_type,
            "class_probabilities_pct": class_probs,
            "analyzed_resolution": f"{sig['w_px']}x{sig['h_px']}",
            "sharp_crack_edge_pct": round(sig["sharp_edge_ratio"] * 100.0, 2),
            "rust_coverage_pct": round(sig["rust_pct"], 2),
            "void_chipping_pct": round(sig["void_pct"], 2),
            "surface_texture_std": round(sig["texture_variance"], 4),
            "mean_edge_gradient": round(sig["mean_grad"], 4),
        },
    }


def _build_heuristic_report(sig: dict, material_type: str) -> dict:
    sharp_edge_ratio = sig["sharp_edge_ratio"]
    rust_pct = sig["rust_pct"]
    void_pct = sig["void_pct"]
    texture_variance = sig["texture_variance"]
    hotspot_blocks = sig["hotspot_blocks"]
    mean_grad = sig["mean_grad"]

    crack_penalty = min(34.0, sharp_edge_ratio * 220.0)
    rust_penalty = min(30.0, rust_pct * 0.95)
    chip_penalty = min(22.0, void_pct * 2.4)
    surface_penalty = min(20.0, max(0.0, (texture_variance - 0.08) * 110.0) + hotspot_blocks * 0.18)

    quality_score = max(12.0, min(98.0, 96.0 - crack_penalty - rust_penalty - chip_penalty - surface_penalty))

    defects = []
    if sharp_edge_ratio > 0.045:
        sev = "High" if sharp_edge_ratio > 0.10 else "Moderate"
        defects.append({
            "type": "cracks",
            "label": "Visible Cracks / Sharp Fractures",
            "severity": sev,
            "confidence_pct": round(min(95.0, sharp_edge_ratio * 650.0), 1),
        })
    if rust_pct > 4.0:
        sev = "High" if rust_pct > 15.0 else "Moderate"
        defects.append({
            "type": "rust",
            "label": "Surface Rust / Oxidation Patches",
            "severity": sev,
            "confidence_pct": round(min(96.0, 45.0 + rust_pct * 1.8), 1),
        })
    if void_pct > 1.8:
        sev = "High" if void_pct > 5.0 else "Moderate"
        defects.append({
            "type": "broken_parts",
            "label": "Chipping / Broken Edges / Voids",
            "severity": sev,
            "confidence_pct": round(min(92.0, 40.0 + void_pct * 6.5), 1),
        })
    if texture_variance > 0.13 or hotspot_blocks > 25.0:
        defects.append({
            "type": "surface_damage",
            "label": "Surface Wear / Staining / Uneven Texture",
            "severity": "Moderate" if hotspot_blocks < 45.0 else "High",
            "confidence_pct": round(min(90.0, 45.0 + hotspot_blocks * 0.7), 1),
        })

    if quality_score >= 72.0:
        condition = "Good"
    elif quality_score >= 46.0:
        condition = "Average"
    else:
        condition = "Damaged"

    is_good = condition == "Good"
    if defects:
        defect_names = ", ".join(d["label"] for d in defects)
        verdict = "GOOD" if is_good else f"{condition.upper()} (not good)"
        summary = (
            f"CV heuristic fallback analyzed {sig['w_px']}x{sig['h_px']}px and rated it {verdict}. "
            f"Detected issues: {defect_names}. Quality score: {quality_score:.1f}/100. "
            f"(Train an ML model via ai/train_quality_model.py for learned predictions.)"
        )
    else:
        summary = (
            f"CV heuristic fallback ({sig['w_px']}x{sig['h_px']}px) found uniform texture with minimal cracks, "
            f"corrosion, or voids. Estimated condition: {condition} ({quality_score:.1f}/100)."
        )

    return {
        "status": "completed",
        "is_valid_material": True,
        "is_good": is_good,
        "estimated_condition": condition,
        "quality_score": round(quality_score, 2),
        "detected_defects": defects,
        "analysis_summary": summary,
        "metrics": {
            "model_used": "cv_heuristic_fallback",
            "material_type": material_type,
            "analyzed_resolution": f"{sig['w_px']}x{sig['h_px']}",
            "sharp_crack_edge_pct": round(sharp_edge_ratio * 100.0, 2),
            "rust_coverage_pct": round(rust_pct, 2),
            "void_chipping_pct": round(void_pct, 2),
            "surface_texture_std": round(texture_variance, 4),
            "mean_edge_gradient": round(mean_grad, 4),
        },
    }


def analyze_material_image(image_path: str, material_type: str = "auto", models_dir: str = DEFAULT_MODELS_DIR) -> dict:
    rgb = load_image_rgb(image_path, max_dim=512)
    h_px, w_px, _ = rgb.shape
    if h_px < 16 or w_px < 16:
        raise ValueError("Image resolution is too small for inspection.")

    sig = compute_cv_signals(rgb)
    dhash_hex = compute_dhash(rgb)
    blur_score = compute_blur_score(sig)

    is_relevant, reject_reason, diag = check_construction_relevance(rgb, sig)
    if not is_relevant:
        return {
            "status": "not_material",
            "is_valid_material": False,
            "is_good": False,
            "estimated_condition": "Unavailable",
            "quality_score": None,
            "detected_defects": [],
            "analysis_summary": reject_reason,
            "metrics": {
                "model_used": "relevance_gate",
                "material_type": material_type,
                "analyzed_resolution": f"{w_px}x{h_px}",
                "dhash": dhash_hex,
                "blur_score": blur_score,
                "is_blurry": blur_score < 12.0,
                **diag,
            },
        }

    # 1. Try trained ONNX Deep Learning CNN if present
    try:
        onnx_pred = _predict_onnx(rgb, models_dir)
        if onnx_pred is not None:
            rep = _build_ml_report(rgb, sig, onnx_pred, material_type)
            rep.setdefault("metrics", {}).update({"dhash": dhash_hex, "blur_score": blur_score, "is_blurry": blur_score < 12.0})
            return rep
    except Exception:
        pass

    # 2. Try trained local scikit-learn classifier if present
    try:
        sk_pred = _predict_sklearn(rgb, models_dir)
        if sk_pred is not None:
            rep = _build_ml_report(rgb, sig, sk_pred, material_type)
            rep.setdefault("metrics", {}).update({"dhash": dhash_hex, "blur_score": blur_score, "is_blurry": blur_score < 12.0})
            return rep
    except Exception:
        pass

    # 3. Fallback to deterministic CV heuristic checks
    rep = _build_heuristic_report(sig, material_type)
    rep.setdefault("metrics", {}).update({"dhash": dhash_hex, "blur_score": blur_score, "is_blurry": blur_score < 12.0})
    return rep


def main():
    if len(sys.argv) < 2:
        print(json.dumps({"status": "unavailable", "analysis_summary": "No image path supplied."}))
        sys.exit(0)

    image_path = sys.argv[1]
    material_type = sys.argv[2] if len(sys.argv) >= 3 else "auto"
    models_dir = sys.argv[3] if len(sys.argv) >= 4 else DEFAULT_MODELS_DIR

    try:
        result = analyze_material_image(image_path, material_type=material_type, models_dir=models_dir)
    except Exception as exc:
        result = {
            "status": "unavailable",
            "is_good": False,
            "estimated_condition": "Unavailable",
            "quality_score": None,
            "detected_defects": [],
            "analysis_summary": f"AI image analysis is currently unavailable for this file: {str(exc)}",
            "metrics": {},
        }
    print(json.dumps(result))


if __name__ == "__main__":
    main()
