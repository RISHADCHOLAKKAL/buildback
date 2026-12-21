#!/usr/bin/env python3
"""
BuildBack Resale Price ML Trainer (scikit-learn)
Trains a Random Forest / Extra Trees model on ai/dataset/material_resale_prices.csv
to predict material resale retention ratio & approximate resale price from category,
material sub-type/grade, condition, age, quantity, reference price, and city.

Usage:
    python ai/train_price_model.py
    python ai/train_price_model.py --csv ai/dataset/material_resale_prices.csv
"""

import argparse
import csv
from datetime import datetime, timezone
import json
import math
import os
import joblib
import numpy as np
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import ExtraTreesRegressor, RandomForestRegressor
from sklearn.metrics import mean_absolute_error, r2_score, root_mean_squared_error
from sklearn.model_selection import train_test_split
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
DEFAULT_CSV = os.path.join(SCRIPT_DIR, "dataset", "material_resale_prices.csv")
DEFAULT_OUT = os.path.join(SCRIPT_DIR, "models", "price_predictor.joblib")

CONDITION_MAP = {"New": 4.0, "Good": 3.0, "Average": 2.0, "Damaged": 1.0}


def load_csv_records(csv_path: str) -> list[dict]:
    if not os.path.isfile(csv_path):
        raise FileNotFoundError(f"Price CSV dataset not found: {csv_path}")

    records = []
    with open(csv_path, "r", encoding="utf-8", newline="") as f:
        reader = csv.DictReader(f)
        for row in reader:
            qty = float(row.get("quantity") or 0)
            exp_price = float(row.get("expected_price") or 0)
            if qty <= 0 or exp_price <= 0:
                continue
            unit_price = exp_price / qty
            orig = float(row.get("original_price") or 0)
            unit_orig = (orig / qty) if orig > 0 else float(row.get("original_unit_price") or (unit_price * 1.35))
            retention = min(1.05, max(0.15, unit_price / max(1e-3, unit_orig)))
            age = row.get("age_months")
            subtype = (row.get("material_subtype") or row.get("material_title") or "Standard").strip()
            records.append({
                "category_id": int(row.get("category_id") or 0),
                "category_name": (row.get("category_name") or "").strip(),
                "material_subtype": subtype,
                "condition_label": (row.get("material_condition") or "Good").strip(),
                "condition": CONDITION_MAP.get((row.get("material_condition") or "Good").strip(), 3.0),
                "quantity": qty,
                "unit_orig": unit_orig,
                "age_months": float(age) if age not in (None, "") else 6.0,
                "city": (row.get("city") or "Other").strip(),
                "expected_price": exp_price,
                "retention_ratio": retention,
            })
    return records


def records_to_features(records: list[dict]):
    """Build structured feature matrix [num + cat(category_name, material_subtype, city)]."""
    rows = []
    targets = []
    orig_totals = []
    for r in records:
        cat_key = r.get("category_name") or str(r.get("category_id", 0))
        subtype = (r.get("material_subtype") or "Standard").strip() or "Standard"
        city = (r.get("city") or "Other").strip().title() or "Other"
        rows.append([
            float(r["condition"]),
            float(r["age_months"]),
            math.log1p(max(0.01, float(r["quantity"]))),
            math.log1p(max(0.01, float(r["unit_orig"]))),
            cat_key,
            subtype,
            city,
        ])
        targets.append(float(r["retention_ratio"]))
        orig_totals.append(float(r["unit_orig"]) * float(r["quantity"]))
    return np.array(rows, dtype=object), np.array(targets, dtype=np.float64), np.array(orig_totals, dtype=np.float64)


def build_pipeline(algo: str = "RandomForest"):
    pre = ColumnTransformer(
        transformers=[
            ("num", "passthrough", [0, 1, 2, 3]),
            ("cat", OneHotEncoder(handle_unknown="ignore", sparse_output=False), [4, 5, 6]),
        ]
    )
    if algo == "ExtraTrees":
        reg = ExtraTreesRegressor(
            n_estimators=150,
            max_depth=14,
            min_samples_leaf=2,
            bootstrap=True,
            oob_score=True,
            random_state=42,
            n_jobs=-1,
        )
    else:
        reg = RandomForestRegressor(
            n_estimators=150,
            max_depth=14,
            min_samples_leaf=2,
            oob_score=True,
            random_state=42,
            n_jobs=-1,
        )
    return Pipeline([("prep", pre), ("reg", reg)])


def train_from_csv(csv_path: str, model_out: str, meta_out: str):
    records = load_csv_records(csv_path)
    if len(records) < 15:
        raise RuntimeError(f"Need at least 15 rows in {csv_path}, found {len(records)}.")

    X, y, orig_totals = records_to_features(records)
    cond_labels = [r["condition_label"] for r in records]

    idx = np.arange(len(records))
    tr_i, te_i = train_test_split(idx, test_size=0.2, stratify=cond_labels, random_state=42)

    best_name = None
    best_r2 = -999.0
    scores = {}

    for name in ("RandomForest", "ExtraTrees"):
        pipe = build_pipeline(name)
        pipe.fit(X[tr_i], y[tr_i])
        pred_ret = np.clip(pipe.predict(X[te_i]), 0.15, 1.0)
        r2 = float(r2_score(y[te_i], pred_ret))
        mae_ret = float(mean_absolute_error(y[te_i], pred_ret))
        rmse_price = float(root_mean_squared_error(
            y[te_i] * orig_totals[te_i],
            pred_ret * orig_totals[te_i],
        ))
        scores[name] = {
            "test_r2": round(r2, 4),
            "test_retention_mae": round(mae_ret, 4),
            "test_price_rmse_inr": round(rmse_price, 2),
        }
        print(f"  {name}: R2={r2:.4f} | Retention MAE={mae_ret:.4f} | Price RMSE=₹{rmse_price:,.2f}")
        if r2 > best_r2:
            best_r2 = r2
            best_name = name

    final_pipe = build_pipeline(best_name)
    final_pipe.fit(X, y)
    oob_r2 = round(float(final_pipe.named_steps["reg"].oob_score_), 4)

    cat_unit_orig_medians = {}
    subtype_unit_orig_medians = {}
    cat_id_to_name = {}
    by_cat = {}
    by_subtype = {}

    for r in records:
        cname = r["category_name"]
        stype = r["material_subtype"]
        if r["category_id"] > 0 and cname:
            cat_id_to_name[int(r["category_id"])] = cname
        by_cat.setdefault(cname, []).append(r["unit_orig"])
        by_subtype.setdefault(stype, []).append(r["unit_orig"])

    for cname, vals in by_cat.items():
        cat_unit_orig_medians[cname] = round(float(np.median(vals)), 2)
    for stype, vals in by_subtype.items():
        subtype_unit_orig_medians[stype] = round(float(np.median(vals)), 2)

    os.makedirs(os.path.dirname(model_out), exist_ok=True)
    bundle = {
        "pipeline": final_pipe,
        "algorithm": best_name,
        "oob_r2": oob_r2,
        "test_metrics": scores[best_name],
        "csv_samples_count": len(records),
        "cat_unit_orig_medians": cat_unit_orig_medians,
        "subtype_unit_orig_medians": subtype_unit_orig_medians,
        "cat_id_to_name": cat_id_to_name,
        "global_unit_orig_median": round(float(np.median([r["unit_orig"] for r in records])), 2),
        "trained_at": datetime.now(timezone.utc).isoformat(),
    }
    joblib.dump(bundle, model_out, compress=3)

    meta = {
        "algorithm": best_name,
        "oob_r2": oob_r2,
        "candidate_scores": scores,
        "csv_samples_count": len(records),
        "categories": sorted(by_cat.keys()),
        "subtypes_count": len(by_subtype),
        "trained_at": bundle["trained_at"],
    }
    with open(meta_out, "w", encoding="utf-8") as f:
        json.dump(meta, f, indent=2)

    print(f"\nSelected {best_name} | OOB R2={oob_r2:.4f} | Samples={len(records)} | Subtypes={len(by_subtype)}")
    print(f"Saved model bundle: {model_out}")
    print(f"Saved metadata:     {meta_out}")
    return meta


def main():
    parser = argparse.ArgumentParser(description="Train BuildBack ML Resale Price Predictor from CSV.")
    parser.add_argument("--csv", default=DEFAULT_CSV, help="Path to material_resale_prices.csv")
    parser.add_argument("--output", default=DEFAULT_OUT, help="Output .joblib bundle path")
    args = parser.parse_args()

    meta_out = os.path.splitext(args.output)[0] + "_meta.json"
    train_from_csv(args.csv, args.output, meta_out)


if __name__ == "__main__":
    main()
