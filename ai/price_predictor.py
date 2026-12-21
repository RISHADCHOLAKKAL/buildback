#!/usr/bin/env python3
"""
BuildBack Machine Learning Material Price Predictor
Predicts approximate resale prices (total & per-unit, plus min–max range) based on
material category, material sub-type/grade, condition (New/Good/Average/Damaged),
age, quantity, reference price, and city.

Combines:
1. Structured CSV dataset (ai/dataset/material_resale_prices.csv)
2. Live MySQL marketplace listings & completed transactions passed from PHP
"""

import json
import math
import os
import sys
import numpy as np

SCRIPT_DIR = os.path.dirname(os.path.abspath(__file__))
if SCRIPT_DIR not in sys.path:
    sys.path.insert(0, SCRIPT_DIR)

DEFAULT_CSV_PATH = os.path.join(SCRIPT_DIR, "dataset", "material_resale_prices.csv")
DEFAULT_MODEL_PATH = os.path.join(SCRIPT_DIR, "models", "price_predictor.joblib")

CONDITION_MAP = {"New": 4.0, "Good": 3.0, "Average": 2.0, "Damaged": 1.0}


class DecisionTreeRegressorCART:
    def __init__(self, max_depth=6, min_samples_leaf=2, max_features=3, rng=None):
        self.max_depth = max_depth
        self.min_samples_leaf = min_samples_leaf
        self.max_features = max_features
        self.rng = rng or np.random.default_rng(42)
        self.tree = None

    def fit(self, X: np.ndarray, y: np.ndarray, depth: int = 0):
        self.tree = self._build(X, y, depth)
        return self

    def _build(self, X: np.ndarray, y: np.ndarray, depth: int):
        n_samples, n_features = X.shape
        if depth >= self.max_depth or n_samples < 2 * self.min_samples_leaf or np.var(y) < 1e-8:
            return {"leaf": True, "value": float(np.mean(y))}

        feat_indices = self.rng.choice(
            n_features, size=min(self.max_features, n_features), replace=False
        )

        best_feat = None
        best_thresh = None
        best_loss = float("inf")
        best_left_mask = None

        for feat in feat_indices:
            vals = np.unique(X[:, feat])
            if len(vals) <= 1:
                continue
            thresholds = (vals[:-1] + vals[1:]) / 2.0
            if len(thresholds) > 20:
                thresholds = np.quantile(vals, np.linspace(0.1, 0.9, 15))

            for t in thresholds:
                left_mask = X[:, feat] <= t
                n_left = int(np.sum(left_mask))
                n_right = n_samples - n_left
                if n_left < self.min_samples_leaf or n_right < self.min_samples_leaf:
                    continue
                y_left = y[left_mask]
                y_right = y[~left_mask]
                loss = n_left * float(np.var(y_left)) + n_right * float(np.var(y_right))
                if loss < best_loss:
                    best_loss = loss
                    best_feat = int(feat)
                    best_thresh = float(t)
                    best_left_mask = left_mask

        if best_feat is None:
            return {"leaf": True, "value": float(np.mean(y))}

        return {
            "leaf": False,
            "feature": best_feat,
            "threshold": best_thresh,
            "left": self._build(X[best_left_mask], y[best_left_mask], depth + 1),
            "right": self._build(X[~best_left_mask], y[~best_left_mask], depth + 1),
        }

    def predict_one(self, x: np.ndarray) -> float:
        node = self.tree
        while not node["leaf"]:
            if x[node["feature"]] <= node["threshold"]:
                node = node["left"]
            else:
                node = node["right"]
        return node["value"]

    def predict(self, X: np.ndarray) -> np.ndarray:
        return np.array([self.predict_one(row) for row in X], dtype=np.float64)


class RandomForestRegressorNP:
    def __init__(self, n_estimators=45, max_depth=6, min_samples_leaf=2, seed=42):
        self.n_estimators = n_estimators
        self.max_depth = max_depth
        self.min_samples_leaf = min_samples_leaf
        self.rng = np.random.default_rng(seed)
        self.trees = []
        self.oob_r2 = None

    def fit(self, X: np.ndarray, y: np.ndarray):
        n_samples, n_features = X.shape
        max_feat = max(2, int(math.sqrt(n_features)) + 1)
        self.trees = []

        oob_sum = np.zeros(n_samples, dtype=np.float64)
        oob_cnt = np.zeros(n_samples, dtype=np.int32)

        for _ in range(self.n_estimators):
            idx = self.rng.integers(0, n_samples, size=n_samples)
            in_bag = np.zeros(n_samples, dtype=bool)
            in_bag[idx] = True
            oob_mask = ~in_bag

            tree = DecisionTreeRegressorCART(
                max_depth=self.max_depth,
                min_samples_leaf=self.min_samples_leaf,
                max_features=max_feat,
                rng=self.rng,
            )
            tree.fit(X[idx], y[idx])
            self.trees.append(tree)

            if np.any(oob_mask):
                preds = tree.predict(X[oob_mask])
                oob_sum[oob_mask] += preds
                oob_cnt[oob_mask] += 1

        valid_oob = oob_cnt > 0
        if np.sum(valid_oob) >= 5:
            y_true = y[valid_oob]
            y_pred = oob_sum[valid_oob] / oob_cnt[valid_oob]
            ss_res = float(np.sum((y_true - y_pred) ** 2))
            ss_tot = float(np.sum((y_true - np.mean(y_true)) ** 2))
            self.oob_r2 = round(1.0 - (ss_res / ss_tot), 4) if ss_tot > 1e-8 else 0.0
        return self

    def predict_distribution(self, x: np.ndarray) -> np.ndarray:
        row = x.reshape(1, -1)
        return np.array([t.predict(row)[0] for t in self.trees], dtype=np.float64)


def _normalize_rows(rows: list[dict], cat_id_to_name: dict) -> list[dict]:
    clean = []
    for r in rows:
        qty = float(r.get("quantity") or 0)
        price = float(r.get("expected_price") or 0)
        if qty <= 0 or price <= 0:
            continue
        unit_price = price / qty
        if r.get("unit_orig") is not None:
            unit_orig = float(r["unit_orig"])
        else:
            orig = float(r.get("original_price") or 0)
            unit_orig = (orig / qty) if orig > 0 else float(r.get("original_unit_price") or (unit_price * 1.35))
        retention_ratio = min(1.05, max(0.15, unit_price / max(1e-3, unit_orig)))
        age = r.get("age_months")
        cat_id = int(r.get("category_id") or 0)
        cat_name = (r.get("category_name") or cat_id_to_name.get(cat_id) or str(cat_id)).strip()
        subtype = (r.get("material_subtype") or r.get("title") or "Standard").strip() or "Standard"
        raw_cond = r.get("condition_label") or r.get("material_condition") or r.get("condition") or "Good"
        if isinstance(raw_cond, (int, float)):
            cond_val = float(raw_cond)
        else:
            cond_val = CONDITION_MAP.get(str(raw_cond).strip(), 3.0)
        clean.append({
            "category_id": cat_id,
            "category_name": cat_name,
            "material_subtype": subtype,
            "unit_orig": unit_orig,
            "condition": cond_val,
            "quantity": qty,
            "age_months": float(age) if age not in (None, "") else None,
            "city": (r.get("city") or "").strip(),
            "unit_price": unit_price,
            "retention_ratio": retention_ratio,
        })
    return clean


def _build_comparison(seller_price, pred_mean: float):
    if seller_price is None or float(seller_price) <= 0:
        return None
    sp = float(seller_price)
    diff_pct = ((sp - pred_mean) / max(1e-6, pred_mean)) * 100.0
    if diff_pct < -8.0:
        verdict = "Great Deal (Below Predicted Market Value)"
    elif diff_pct <= 10.0:
        verdict = "Fair Market Price"
    else:
        verdict = "Above Predicted Market Value"
    return {
        "seller_price": round(sp, 2),
        "difference_pct": round(diff_pct, 1),
        "verdict": verdict,
    }


def run_prediction(payload: dict, csv_path: str = DEFAULT_CSV_PATH, model_path: str = DEFAULT_MODEL_PATH) -> dict:
    db_raw_rows = payload.get("training_rows", [])
    target = payload.get("target", {})
    min_samples = int(payload.get("min_samples", 15))

    csv_records = []
    if os.path.isfile(csv_path):
        try:
            from train_price_model import load_csv_records
            csv_records = load_csv_records(csv_path)
        except Exception:
            csv_records = []

    cat_id_to_name = {}
    for cr in csv_records:
        if cr.get("category_id") and cr.get("category_name"):
            cat_id_to_name[int(cr["category_id"])] = cr["category_name"]
    if target.get("category_id") and target.get("category_name"):
        cat_id_to_name[int(target["category_id"])] = str(target["category_name"]).strip()

    db_clean = _normalize_rows(db_raw_rows, cat_id_to_name)
    csv_clean = _normalize_rows(csv_records, cat_id_to_name)
    combined_rows = csv_clean + db_clean

    if len(combined_rows) < min_samples:
        return {
            "status": "insufficient_data",
            "training_samples_count": len(combined_rows),
            "csv_samples_count": len(csv_clean),
            "db_samples_count": len(db_clean),
            "required_samples": min_samples,
            "message": (
                f"Insufficient historical material records ({len(combined_rows)} available, "
                f"minimum {min_samples} required) to train a reliable Random Forest Regression model."
            ),
        }

    ages = [r["age_months"] for r in combined_rows if r["age_months"] is not None]
    median_age = float(np.median(ages)) if ages else 6.0
    for r in combined_rows:
        if r["age_months"] is None:
            r["age_months"] = median_age

    t_cat_id = int(target.get("category_id") or 0)
    t_cat_name = (target.get("category_name") or cat_id_to_name.get(t_cat_id) or str(t_cat_id)).strip()
    t_subtype = (target.get("material_subtype") or "Standard").strip() or "Standard"
    t_qty = max(0.01, float(target.get("quantity") or 1.0))
    t_ref_total = float(target.get("reference_price") or 0.0)

    if t_ref_total <= 0:
        # Prefer exact sub-type unit median first (e.g. Teak vs Pine, OPC 53 vs White Cement, AAC vs Fly-Ash)
        subtype_origs = [
            r["unit_orig"] for r in combined_rows
            if t_subtype.lower() != "standard" and r["material_subtype"].lower() == t_subtype.lower()
        ]
        if subtype_origs:
            t_unit_orig = float(np.median(subtype_origs))
        else:
            cat_origs = [
                r["unit_orig"] for r in combined_rows
                if (r["category_name"].lower() == t_cat_name.lower() or (t_cat_id > 0 and r["category_id"] == t_cat_id))
            ]
            t_unit_orig = float(np.median(cat_origs)) if cat_origs else float(np.median([r["unit_orig"] for r in combined_rows]))
        t_ref_total = t_unit_orig * t_qty
    else:
        t_unit_orig = t_ref_total / t_qty

    t_cond_str = (target.get("material_condition") or "Good").strip()
    t_cond = CONDITION_MAP.get(t_cond_str, 3.0)
    t_age = float(target["age_months"]) if target.get("age_months") not in (None, "") else median_age
    t_city = (target.get("location_city") or "Other").strip().title() or "Other"

    used_sklearn = False
    try:
        from train_price_model import build_pipeline, records_to_features
        import joblib

        if len(db_clean) == 0 and os.path.isfile(model_path):
            bundle = joblib.load(model_path)
            pipe = bundle["pipeline"]
            oob_r2 = bundle.get("oob_r2")
            model_label = f"scikit-learn {bundle.get('algorithm', 'RandomForest')} (CSV Dataset)"
        else:
            X_all, y_all, _ = records_to_features(combined_rows)
            pipe = build_pipeline("RandomForest")
            pipe.fit(X_all, y_all)
            oob_r2 = round(float(pipe.named_steps["reg"].oob_score_), 4)
            model_label = "scikit-learn RandomForestRegressor (CSV + Live DB)"

        x_target_obj = np.array([[
            t_cond,
            t_age,
            math.log1p(max(0.01, t_qty)),
            math.log1p(max(0.01, t_unit_orig)),
            t_cat_name,
            t_subtype,
            t_city,
        ]], dtype=object)

        X_enc = pipe.named_steps["prep"].transform(x_target_obj)
        reg = pipe.named_steps["reg"]
        tree_ratios = np.clip(
            np.array([est.predict(X_enc)[0] for est in reg.estimators_], dtype=np.float64),
            0.15,
            1.0,
        )
        used_sklearn = True
    except Exception:
        used_sklearn = False

    if not used_sklearn:
        cat_ratios = {}
        city_ratios = {}
        global_ratio = float(np.mean([r["retention_ratio"] for r in combined_rows]))
        for r in combined_rows:
            cat_ratios.setdefault(r["category_name"].lower(), []).append(r["retention_ratio"])
            if r["city"]:
                city_ratios.setdefault(r["city"].lower(), []).append(r["retention_ratio"])

        def encode_row(cat_name, unit_orig, cond_score, qty, age, city):
            cat_vals = cat_ratios.get(cat_name.lower(), [])
            cat_enc = (sum(cat_vals) + 2.0 * global_ratio) / (len(cat_vals) + 2.0)
            city_vals = city_ratios.get(city.lower(), [])
            city_enc = (sum(city_vals) + 3.0 * global_ratio) / (len(city_vals) + 3.0)
            return [cond_score, age, math.log1p(max(0.01, qty)), math.log1p(max(0.01, unit_orig)), cat_enc, city_enc]

        X = np.array([
            encode_row(r["category_name"], r["unit_orig"], r["condition"], r["quantity"], r["age_months"], r["city"])
            for r in combined_rows
        ], dtype=np.float64)
        y = np.array([r["retention_ratio"] for r in combined_rows], dtype=np.float64)
        rf = RandomForestRegressorNP(n_estimators=45, max_depth=6, min_samples_leaf=2, seed=42)
        rf.fit(X, y)
        oob_r2 = rf.oob_r2
        model_label = "Random Forest Regression (45 CART Trees, NumPy)"
        x_target = np.array(encode_row(t_cat_name, t_unit_orig, t_cond, t_qty, t_age, t_city), dtype=np.float64)
        tree_ratios = np.clip(rf.predict_distribution(x_target), 0.15, 1.0)

    tree_total_preds = np.maximum(1.0, tree_ratios * t_ref_total)
    pred_mean = float(np.mean(tree_total_preds))
    pred_unit = pred_mean / t_qty
    pred_min = float(np.percentile(tree_total_preds, 15))
    pred_max = float(np.percentile(tree_total_preds, 85))
    retention_pct = round(float(np.mean(tree_ratios)) * 100.0, 1)

    return {
        "status": "predicted",
        "model": model_label,
        "material_subtype": t_subtype,
        "training_samples_count": len(combined_rows),
        "csv_samples_count": len(csv_clean),
        "db_samples_count": len(db_clean),
        "model_r2_score": oob_r2,
        "predicted_price": round(pred_mean, 2),
        "predicted_unit_price": round(pred_unit, 2),
        "reference_total_price": round(t_ref_total, 2),
        "retention_pct": retention_pct,
        "min_price": round(min(pred_min, pred_mean * 0.92), 2),
        "max_price": round(max(pred_max, pred_mean * 1.08), 2),
        "comparison": _build_comparison(target.get("seller_price"), pred_mean),
    }


def main():
    raw = sys.stdin.read()
    try:
        payload = json.loads(raw)
        res = run_prediction(payload)
    except Exception as exc:
        res = {"status": "insufficient_data", "message": f"Model execution failed: {str(exc)}"}
    print(json.dumps(res))


if __name__ == "__main__":
    main()
