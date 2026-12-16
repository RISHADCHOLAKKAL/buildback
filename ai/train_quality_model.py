#!/usr/bin/env python3
"""
BuildBack Local ML Quality Trainer (scikit-learn + OpenCV)
Trains a multi-class material quality & damage classifier from labeled folders in ai/dataset/
and saves the trained model to ai/models/quality_classifier.joblib.

Usage:
    python ai/train_quality_model.py
    python ai/train_quality_model.py --dataset ai/dataset --no-augment
"""

import argparse
from datetime import datetime, timezone
import json
import os
import sys
import joblib
import numpy as np
from sklearn.ensemble import ExtraTreesClassifier, HistGradientBoostingClassifier, RandomForestClassifier
from sklearn.metrics import accuracy_score, classification_report
from sklearn.model_selection import StratifiedKFold, train_test_split
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
if SCRIPT_DIR not in sys.path:
    sys.path.insert(0, SCRIPT_DIR)

from quality_features import extract_ml_features, load_image_rgb, resolve_class_metadata

IMAGE_EXTS = {".jpg", ".jpeg", ".png", ".bmp", ".webp"}


def discover_dataset(dataset_dir: str):
    """Scan dataset_dir/<class_name>/** for valid image files."""
    if not os.path.isdir(dataset_dir):
        raise FileNotFoundError(f"Dataset directory not found: {dataset_dir}")

    samples = []
    class_counts = {}
    for entry in sorted(os.listdir(dataset_dir)):
        class_dir = os.path.join(dataset_dir, entry)
        if not os.path.isdir(class_dir) or entry.startswith("."):
            continue
        files = []
        for root, _, filenames in os.walk(class_dir):
            for fname in sorted(filenames):
                if os.path.splitext(fname)[1].lower() in IMAGE_EXTS:
                    files.append(os.path.join(root, fname))
        if files:
            class_counts[entry] = len(files)
            for fpath in files:
                samples.append((fpath, entry))
    return samples, class_counts


def augment_rgb(rgb: np.ndarray) -> list[np.ndarray]:
    """Generate deterministic orientation & lighting variants for training robustness."""
    variants = [
        np.ascontiguousarray(rgb[:, ::-1, :]),  # Horizontal flip
        np.ascontiguousarray(rgb[::-1, :, :]),  # Vertical flip
    ]
    # Mild brightness/contrast jitter for outdoor/site lighting differences
    bright = np.clip(rgb.astype(np.float32) * 1.12 + 8.0, 0, 255).astype(np.uint8)
    dark = np.clip(rgb.astype(np.float32) * 0.88 - 6.0, 0, 255).astype(np.uint8)
    variants.extend([bright, dark])
    return variants


def build_feature_matrix(samples, use_augment: bool = False):
    X_list = []
    y_list = []
    skipped = 0

    for fpath, label in samples:
        try:
            rgb = load_image_rgb(fpath, max_dim=512)
            if rgb.shape[0] < 16 or rgb.shape[1] < 16:
                skipped += 1
                continue
            X_list.append(extract_ml_features(rgb))
            y_list.append(label)
            if use_augment:
                for aug in augment_rgb(rgb):
                    X_list.append(extract_ml_features(aug))
                    y_list.append(label)
        except Exception:
            skipped += 1

    if not X_list:
        raise RuntimeError("No readable images could be loaded from the dataset.")
    return np.vstack(X_list), np.array(y_list), skipped


def candidate_models(random_state: int = 42):
    return {
        "ExtraTrees": Pipeline([
            ("scaler", StandardScaler()),
            ("clf", ExtraTreesClassifier(
                n_estimators=260,
                max_features="sqrt",
                min_samples_leaf=1,
                class_weight="balanced",
                random_state=random_state,
                n_jobs=-1,
            )),
        ]),
        "RandomForest": Pipeline([
            ("scaler", StandardScaler()),
            ("clf", RandomForestClassifier(
                n_estimators=240,
                max_features="sqrt",
                min_samples_leaf=1,
                class_weight="balanced",
                random_state=random_state,
                n_jobs=-1,
            )),
        ]),
        "HistGradientBoosting": Pipeline([
            ("scaler", StandardScaler()),
            ("clf", HistGradientBoostingClassifier(
                max_iter=180,
                learning_rate=0.07,
                max_depth=6,
                random_state=random_state,
            )),
        ]),
    }


def train(dataset_dir: str, model_out: str, meta_out: str, use_augment: bool = True):
    samples, class_counts = discover_dataset(dataset_dir)
    if len(class_counts) < 2:
        raise RuntimeError(
            f"Need at least 2 labeled class folders with images in '{dataset_dir}'. "
            f"Found: {class_counts}. See ai/dataset/README.md for setup instructions."
        )

    min_count = min(class_counts.values())
    if min_count < 3:
        raise RuntimeError(
            f"Each class folder needs at least 3 images for train/validation splitting. Counts: {class_counts}"
        )

    print(f"Discovered {len(samples)} images across {len(class_counts)} classes: {class_counts}")

    paths = [s[0] for s in samples]
    labels = [s[1] for s in samples]

    # Split BEFORE augmenting so validation images are strictly unseen originals
    val_size = 0.2 if len(samples) >= 25 else max(len(class_counts), int(round(len(samples) * 0.25)))
    train_idx, val_idx = train_test_split(
        np.arange(len(samples)),
        test_size=val_size,
        stratify=labels,
        random_state=42,
    )
    train_samples = [samples[i] for i in train_idx]
    val_samples = [samples[i] for i in val_idx]

    print("Extracting training features" + (" (with augmentation)..." if use_augment else "..."))
    X_train, y_train, skipped_tr = build_feature_matrix(train_samples, use_augment=use_augment)
    X_val, y_val, skipped_val = build_feature_matrix(val_samples, use_augment=False)

    best_name = None
    best_model = None
    best_val_acc = -1.0
    model_scores = {}

    for name, pipe in candidate_models().items():
        pipe.fit(X_train, y_train)
        preds = pipe.predict(X_val)
        acc = float(accuracy_score(y_val, preds))
        model_scores[name] = round(acc, 4)
        print(f"  {name} validation accuracy: {acc * 100:.2f}%")
        if acc > best_val_acc:
            best_val_acc = acc
            best_name = name
            best_model = pipe

    val_preds = best_model.predict(X_val)
    report_dict = classification_report(y_val, val_preds, output_dict=True, zero_division=0)
    print(f"\nSelected best model: {best_name} ({best_val_acc * 100:.2f}% val accuracy)")
    print(classification_report(y_val, val_preds, zero_division=0))

    # Optional cross-validation estimate on unaugmented originals when dataset is large enough
    cv_acc = None
    if min_count >= 5:
        X_orig, y_orig, _ = build_feature_matrix(samples, use_augment=False)
        skf = StratifiedKFold(n_splits=min(5, min_count), shuffle=True, random_state=42)
        fold_accs = []
        for tr_i, te_i in skf.split(X_orig, y_orig):
            m = candidate_models()[best_name]
            m.fit(X_orig[tr_i], y_orig[tr_i])
            fold_accs.append(float(accuracy_score(y_orig[te_i], m.predict(X_orig[te_i]))))
        cv_acc = float(np.mean(fold_accs))
        print(f"Original-only {len(fold_accs)}-fold CV accuracy: {cv_acc * 100:.2f}%")

    # Refit selected model on 100% of available labeled images for production deployment
    X_full, y_full, _ = build_feature_matrix(samples, use_augment=use_augment)
    final_model = candidate_models()[best_name]
    final_model.fit(X_full, y_full)

    classes = list(final_model.classes_)
    class_meta = {cls: resolve_class_metadata(cls) for cls in classes}

    os.makedirs(os.path.dirname(model_out), exist_ok=True)
    bundle = {
        "pipeline": final_model,
        "classes": classes,
        "class_metadata": class_meta,
        "feature_dim": int(X_full.shape[1]),
        "algorithm": best_name,
        "trained_at": datetime.now(timezone.utc).isoformat(),
        "val_accuracy": round(best_val_acc, 4),
        "cv_accuracy": round(cv_acc, 4) if cv_acc is not None else None,
        "raw_image_count": len(samples),
        "augmented_train_samples": int(X_full.shape[0]),
    }
    joblib.dump(bundle, model_out, compress=3)

    meta_summary = {
        "algorithm": best_name,
        "classes": classes,
        "class_counts": class_counts,
        "class_metadata": class_meta,
        "val_accuracy": round(best_val_acc, 4),
        "cv_accuracy": round(cv_acc, 4) if cv_acc is not None else None,
        "candidate_val_scores": model_scores,
        "classification_report": report_dict,
        "skipped_images": skipped_tr + skipped_val,
        "trained_at": bundle["trained_at"],
    }
    with open(meta_out, "w", encoding="utf-8") as f:
        json.dump(meta_summary, f, indent=2)

    print(f"\nSaved trained model to: {model_out}")
    print(f"Saved training metadata to: {meta_out}")
    return meta_summary


def main():
    parser = argparse.ArgumentParser(description="Train BuildBack local ML quality classifier.")
    parser.add_argument("--dataset", default=os.path.join(SCRIPT_DIR, "dataset"), help="Path to labeled dataset folder")
    parser.add_argument(
        "--output",
        default=os.path.join(SCRIPT_DIR, "models", "quality_classifier.joblib"),
        help="Output .joblib model path",
    )
    parser.add_argument("--no-augment", action="store_true", help="Disable training image augmentation")
    args = parser.parse_args()

    meta_path = os.path.splitext(args.output)[0] + "_meta.json"
    try:
        train(args.dataset, args.output, meta_path, use_augment=not args.no_augment)
    except Exception as exc:
        print(f"Training failed: {exc}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
