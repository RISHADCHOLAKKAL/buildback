#!/usr/bin/env python3
"""
BuildBack Machine Learning Material Price Predictor
Genuine Random Forest Regression implemented in NumPy (CART Decision Trees + Bootstrap Bagging).
Predicts resale value retention ratio across heterogeneous construction units (Bricks, Steel, Cement, Doors, etc.),
trained strictly on real MySQL records passed from PHP.
"""

import json
import math
import sys
import numpy as np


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


def run_prediction(payload: dict) -> dict:
    rows = payload.get("training_rows", [])
    target = payload.get("target", {})
    min_samples = int(payload.get("min_samples", 15))

    clean_rows = []
    for r in rows:
        qty = float(r.get("quantity") or 0)
        price = float(r.get("expected_price") or 0)
        if qty <= 0 or price <= 0:
            continue
        unit_price = price / qty
        orig = float(r.get("original_price") or 0)
        unit_orig = (orig / qty) if orig > 0 else (unit_price * 1.35)
        retention_ratio = min(1.05, max(0.15, unit_price / max(1e-3, unit_orig)))
        age = r.get("age_months")
        clean_rows.append({
            "category_id": int(r["category_id"]),
            "unit_orig": unit_orig,
            "condition": CONDITION_MAP.get(r.get("condition", "Good"), 3.0),
            "quantity": qty,
            "age_months": float(age) if age is not None else None,
            "city": (r.get("city") or "").strip().lower(),
            "unit_price": unit_price,
            "retention_ratio": retention_ratio,
        })

    if len(clean_rows) < min_samples:
        return {
            "status": "insufficient_data",
            "training_samples_count": len(clean_rows),
            "required_samples": min_samples,
            "message": (
                f"Insufficient historical material records ({len(clean_rows)} available, "
                f"minimum {min_samples} required) to train a reliable Random Forest Regression model."
            ),
        }

    ages = [r["age_months"] for r in clean_rows if r["age_months"] is not None]
    median_age = float(np.median(ages)) if ages else 6.0

    cat_ratios = {}
    city_ratios = {}
    global_ratio = float(np.mean([r["retention_ratio"] for r in clean_rows]))

    for r in clean_rows:
        cat_ratios.setdefault(r["category_id"], []).append(r["retention_ratio"])
        if r["city"]:
            city_ratios.setdefault(r["city"], []).append(r["retention_ratio"])

    def encode_row(cat_id, unit_orig, cond_score, qty, age, city):
        cat_vals = cat_ratios.get(cat_id, [])
        cat_enc = (sum(cat_vals) + 2.0 * global_ratio) / (len(cat_vals) + 2.0)
        city_vals = city_ratios.get(city.strip().lower(), [])
        city_enc = (sum(city_vals) + 3.0 * global_ratio) / (len(city_vals) + 3.0)
        age_val = float(age) if age is not None else median_age
        return [
            cond_score,
            age_val,
            math.log1p(max(0.01, qty)),
            math.log1p(max(0.01, unit_orig)),
            cat_enc,
            city_enc,
        ]

    X = np.array([
        encode_row(r["category_id"], r["unit_orig"], r["condition"], r["quantity"], r["age_months"], r["city"])
        for r in clean_rows
    ], dtype=np.float64)
    y = np.array([r["retention_ratio"] for r in clean_rows], dtype=np.float64)

    rf = RandomForestRegressorNP(n_estimators=45, max_depth=6, min_samples_leaf=2, seed=42)
    rf.fit(X, y)

    t_qty = max(0.01, float(target.get("quantity") or 1.0))
    t_ref_total = float(target.get("reference_price") or 0.0)
    if t_ref_total <= 0:
        cat_origs = [r["unit_orig"] for r in clean_rows if r["category_id"] == int(target["category_id"])]
        t_unit_orig = float(np.median(cat_origs)) if cat_origs else float(np.median([r["unit_orig"] for r in clean_rows]))
        t_ref_total = t_unit_orig * t_qty
    else:
        t_unit_orig = t_ref_total / t_qty

    t_cond = CONDITION_MAP.get(target.get("material_condition", "Good"), 3.0)
    t_age = target.get("age_months")
    t_city = target.get("location_city") or ""

    x_target = np.array(
        encode_row(int(target["category_id"]), t_unit_orig, t_cond, t_qty, t_age, t_city),
        dtype=np.float64,
    )

    tree_ratios = np.clip(rf.predict_distribution(x_target), 0.15, 1.0)
    tree_total_preds = np.maximum(1.0, tree_ratios * t_ref_total)

    pred_mean = float(np.mean(tree_total_preds))
    pred_min = float(np.percentile(tree_total_preds, 15))
    pred_max = float(np.percentile(tree_total_preds, 85))

    seller_price = target.get("seller_price")
    comparison = None
    if seller_price is not None and float(seller_price) > 0:
        sp = float(seller_price)
        diff_pct = ((sp - pred_mean) / pred_mean) * 100.0
        if diff_pct < -8.0:
            verdict = "Great Deal (Below Predicted Market Value)"
        elif diff_pct <= 10.0:
            verdict = "Fair Market Price"
        else:
            verdict = "Above Predicted Market Value"
        comparison = {
            "seller_price": round(sp, 2),
            "difference_pct": round(diff_pct, 1),
            "verdict": verdict,
        }

    return {
        "status": "predicted",
        "model": "Random Forest Regression (45 CART Trees, NumPy)",
        "training_samples_count": len(clean_rows),
        "model_r2_score": rf.oob_r2,
        "predicted_price": round(pred_mean, 2),
        "min_price": round(min(pred_min, pred_mean * 0.92), 2),
        "max_price": round(max(pred_max, pred_mean * 1.08), 2),
        "comparison": comparison,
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
