#!/usr/bin/env python3
"""
Shared image loading, defect-label mapping, and CV feature extraction
for BuildBack Material Quality Inspection (training & inference).
"""

import ctypes
from ctypes import wintypes
import os
import numpy as np


# Canonical label metadata used by both local sklearn training and ONNX CNN training/inference.
# Any folder name in ai/dataset/ matching these keys (or prefixed with material__, e.g. brick__damaged_cracks)
# is automatically mapped to BuildBack's quality_reports schema.
CLASS_METADATA = {
    "good": {
        "condition": "Good",
        "is_good": True,
        "defect_type": None,
        "defect_label": None,
        "base_score": 90.0,
    },
    "average_wear": {
        "condition": "Average",
        "is_good": False,
        "defect_type": "surface_damage",
        "defect_label": "Minor Surface Wear / Weathering",
        "base_score": 62.0,
    },
    "damaged_cracks": {
        "condition": "Damaged",
        "is_good": False,
        "defect_type": "cracks",
        "defect_label": "Visible Cracks / Structural Fractures",
        "base_score": 30.0,
    },
    "damaged_rust": {
        "condition": "Damaged",
        "is_good": False,
        "defect_type": "rust",
        "defect_label": "Surface Rust / Corrosion Patches",
        "base_score": 32.0,
    },
    "damaged_broken": {
        "condition": "Damaged",
        "is_good": False,
        "defect_type": "broken_parts",
        "defect_label": "Broken Edges / Chipping / Spalling",
        "base_score": 25.0,
    },
    "damaged_impure": {
        "condition": "Damaged",
        "is_good": False,
        "defect_type": "contamination",
        "defect_label": "Impurity / Silt / Moisture Staining",
        "base_score": 35.0,
    },
}


def resolve_class_metadata(label_name: str) -> dict:
    """Resolve any folder/class name (including custom names) to BuildBack condition & damage info."""
    norm = label_name.strip().lower().replace("-", "_").replace(" ", "_")
    # Support material-prefixed folders such as brick__damaged_cracks or steel__good
    if "__" in norm:
        norm = norm.split("__", 1)[1]

    if norm in CLASS_METADATA:
        return dict(CLASS_METADATA[norm], canonical_class=norm)

    # Keyword inference for custom user dataset folders (e.g., "cracked", "good_brick", "rusted_steel")
    if any(k in norm for k in ("good", "clean", "intact", "ok", "pass", "normal", "healthy")):
        return dict(CLASS_METADATA["good"], canonical_class=norm)
    if any(k in norm for k in ("crack", "fracture", "split", "crazing")):
        return dict(CLASS_METADATA["damaged_cracks"], canonical_class=norm)
    if any(k in norm for k in ("rust", "corros", "oxid", "scale")):
        return dict(CLASS_METADATA["damaged_rust"], canonical_class=norm)
    if any(k in norm for k in ("broken", "chip", "spall", "pit", "hole", "void", "defect", "damage")):
        return dict(CLASS_METADATA["damaged_broken"], canonical_class=norm)
    if any(k in norm for k in ("impur", "silt", "dirty", "stain", "damp", "wet", "mold", "mud")):
        return dict(CLASS_METADATA["damaged_impure"], canonical_class=norm)
    if any(k in norm for k in ("wear", "average", "minor", "scratch", "fair")):
        return dict(CLASS_METADATA["average_wear"], canonical_class=norm)

    return {
        "canonical_class": norm,
        "condition": "Damaged",
        "is_good": False,
        "defect_type": "surface_damage",
        "defect_label": f"Detected Issue ({label_name})",
        "base_score": 40.0,
    }


def load_image_rgb(image_path: str, max_dim: int = 512) -> np.ndarray:
    """Load an image file as an RGB uint8 NumPy array (downsampled to max_dim)."""
    if not os.path.isfile(image_path):
        raise FileNotFoundError("Image file does not exist.")

    try:
        from PIL import Image
        with Image.open(image_path) as im:
            im = im.convert("RGB")
            im.thumbnail((max_dim, max_dim))
            return np.asarray(im, dtype=np.uint8)
    except ImportError:
        pass

    try:
        import cv2
        bgr = cv2.imread(image_path, cv2.IMREAD_COLOR)
        if bgr is not None:
            h, w = bgr.shape[:2]
            scale = min(1.0, float(max_dim) / max(h, w))
            if scale < 1.0:
                bgr = cv2.resize(bgr, (max(1, int(w * scale)), max(1, int(h * scale))))
            return cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB)
    except ImportError:
        pass

    return _load_image_gdiplus(image_path, max_dim=max_dim)


def _load_image_gdiplus(image_path: str, max_dim: int = 512) -> np.ndarray:
    if os.name != "nt":
        raise RuntimeError("No image decoder available (Pillow/OpenCV not installed).")

    gdiplus = ctypes.windll.gdiplus

    class GdiplusStartupInput(ctypes.Structure):
        _fields_ = [
            ("GdiplusVersion", ctypes.c_uint32),
            ("DebugEventCallback", ctypes.c_void_p),
            ("SuppressBackgroundThread", wintypes.BOOL),
            ("SuppressExternalCodecs", wintypes.BOOL),
        ]

    class BitmapData(ctypes.Structure):
        _fields_ = [
            ("Width", ctypes.c_uint32),
            ("Height", ctypes.c_uint32),
            ("Stride", ctypes.c_int32),
            ("PixelFormat", ctypes.c_int32),
            ("Scan0", ctypes.c_void_p),
            ("Reserved", ctypes.c_void_p),
        ]

    class Rect(ctypes.Structure):
        _fields_ = [
            ("X", ctypes.c_int32),
            ("Y", ctypes.c_int32),
            ("Width", ctypes.c_int32),
            ("Height", ctypes.c_int32),
        ]

    token = ctypes.c_void_p()
    startup = GdiplusStartupInput(1, None, False, False)
    if gdiplus.GdiplusStartup(ctypes.byref(token), ctypes.byref(startup), None) != 0:
        raise RuntimeError("GDI+ startup failed.")

    bitmap = ctypes.c_void_p()
    try:
        status = gdiplus.GdipCreateBitmapFromFile(ctypes.c_wchar_p(os.path.abspath(image_path)), ctypes.byref(bitmap))
        if status != 0 or not bitmap:
            raise RuntimeError(f"Unsupported or unreadable image format (GDI+ status {status}).")

        w = ctypes.c_uint32()
        h = ctypes.c_uint32()
        gdiplus.GdipGetImageWidth(bitmap, ctypes.byref(w))
        gdiplus.GdipGetImageHeight(bitmap, ctypes.byref(h))
        width, height = int(w.value), int(h.value)
        if width <= 0 or height <= 0:
            raise RuntimeError("Invalid image dimensions.")

        PixelFormat24bppRGB = 0x21808
        rect = Rect(0, 0, width, height)
        bdata = BitmapData()
        lock_status = gdiplus.GdipBitmapLockBits(
            bitmap, ctypes.byref(rect), 1, PixelFormat24bppRGB, ctypes.byref(bdata)
        )
        if lock_status != 0:
            raise RuntimeError("Failed to lock image pixel buffer.")

        try:
            stride = abs(int(bdata.Stride))
            buf_size = stride * height
            raw = (ctypes.c_uint8 * buf_size).from_address(bdata.Scan0)
            arr = np.frombuffer(raw, dtype=np.uint8).reshape((height, stride))
            bgr = arr[:, : width * 3].reshape((height, width, 3))
            rgb = bgr[:, :, ::-1].copy()
        finally:
            gdiplus.GdipBitmapUnlockBits(bitmap, ctypes.byref(bdata))

        cur_max = max(height, width)
        if cur_max > max_dim:
            step = int(np.ceil(cur_max / float(max_dim)))
            rgb = rgb[::step, ::step, :]
        return rgb
    finally:
        if bitmap:
            gdiplus.GdipDisposeImage(bitmap)
        gdiplus.GdiplusShutdown(token)


def rgb_to_hsv(rgb: np.ndarray):
    arr = rgb.astype(np.float32) / 255.0
    r, g, b = arr[:, :, 0], arr[:, :, 1], arr[:, :, 2]
    cmax = np.max(arr, axis=2)
    cmin = np.min(arr, axis=2)
    delta = cmax - cmin

    h = np.zeros_like(cmax)
    mask = delta > 1e-6
    r_mask = mask & (cmax == r)
    g_mask = mask & (cmax == g)
    b_mask = mask & (cmax == b)

    h[r_mask] = 60.0 * (((g[r_mask] - b[r_mask]) / delta[r_mask]) % 6.0)
    h[g_mask] = 60.0 * (((b[g_mask] - r[g_mask]) / delta[g_mask]) + 2.0)
    h[b_mask] = 60.0 * (((r[b_mask] - g[b_mask]) / delta[b_mask]) + 4.0)

    s = np.where(cmax > 1e-6, delta / (cmax + 1e-6), 0.0)
    v = cmax
    return h, s, v


def compute_cv_signals(rgb: np.ndarray) -> dict:
    """Compute core computer-vision defect indicators used by both ML features and heuristic fallback."""
    h_px, w_px, _ = rgb.shape
    gray = (0.299 * rgb[:, :, 0] + 0.587 * rgb[:, :, 1] + 0.114 * rgb[:, :, 2]) / 255.0

    padded = np.pad(gray, 1, mode="edge")
    gx = (
        -padded[:-2, :-2] + padded[:-2, 2:]
        - 2.0 * padded[1:-1, :-2] + 2.0 * padded[1:-1, 2:]
        - padded[2:, :-2] + padded[2:, 2:]
    )
    gy = (
        -padded[:-2, :-2] - 2.0 * padded[:-2, 1:-1] - padded[:-2, 2:]
        + padded[2:, :-2] + 2.0 * padded[2:, 1:-1] + padded[2:, 2:]
    )
    grad_mag = np.sqrt(gx * gx + gy * gy)
    laplacian = np.abs(
        padded[:-2, 1:-1] + padded[2:, 1:-1] + padded[1:-1, :-2] + padded[1:-1, 2:] - 4.0 * gray
    )

    sharp_edge_ratio = float(np.mean((grad_mag > 0.35) & (laplacian > 0.14)))
    mean_grad = float(np.mean(grad_mag))

    hue, sat, val = rgb_to_hsv(rgb)
    rust_mask = (hue >= 6.0) & (hue <= 32.0) & (sat >= 0.30) & (val >= 0.15) & (val <= 0.80)
    rust_pct = float(np.mean(rust_mask) * 100.0)

    void_mask = (val < 0.13) & (grad_mag > 0.18)
    void_pct = float(np.mean(void_mask) * 100.0)

    moisture_mask = (val < 0.32) & (sat < 0.25) & (grad_mag < 0.12)
    moisture_pct = float(np.mean(moisture_mask) * 100.0)

    efflorescence_mask = (val > 0.82) & (sat < 0.14)
    efflorescence_pct = float(np.mean(efflorescence_mask) * 100.0)

    bh = max(4, h_px // 8)
    bw = max(4, w_px // 8)
    block_stds = []
    for r0 in range(0, h_px - bh + 1, bh):
        for c0 in range(0, w_px - bw + 1, bw):
            patch = gray[r0 : r0 + bh, c0 : c0 + bw]
            block_stds.append(float(np.std(patch)))
    texture_variance = float(np.mean(block_stds)) if block_stds else float(np.std(gray))
    texture_max = float(np.max(block_stds)) if block_stds else float(np.std(gray))
    hotspot_blocks = float(np.mean(np.array(block_stds) > 0.18) * 100.0) if block_stds else 0.0

    return {
        "h_px": h_px,
        "w_px": w_px,
        "gray": gray,
        "grad_mag": grad_mag,
        "laplacian": laplacian,
        "hue": hue,
        "sat": sat,
        "val": val,
        "sharp_edge_ratio": sharp_edge_ratio,
        "mean_grad": mean_grad,
        "rust_pct": rust_pct,
        "void_pct": void_pct,
        "moisture_pct": moisture_pct,
        "efflorescence_pct": efflorescence_pct,
        "texture_variance": texture_variance,
        "texture_max": texture_max,
        "hotspot_blocks": hotspot_blocks,
    }


def _load_face_cascade():
    try:
        import cv2
        xml = os.path.join(getattr(getattr(cv2, "data", None), "haarcascades", ""), "haarcascade_frontalface_default.xml")
        if not os.path.isfile(xml):
            return None
        if hasattr(cv2, "CascadeClassifier"):
            return cv2.CascadeClassifier(xml)
        if hasattr(cv2, "objdetect") and hasattr(cv2.objdetect, "CascadeClassifier"):
            return cv2.objdetect.CascadeClassifier(xml)
    except Exception:
        pass
    return None


def check_construction_relevance(rgb: np.ndarray, sig: dict) -> tuple[bool, str, dict]:
    """
    Verify whether an image looks like a real construction material photo rather than a
    random unrelated image (UI screenshot, document, blank frame, portrait/selfie, nature/foliage,
    deep sky/ocean, or neon/synthetic graphic).
    Returns (is_relevant, reason_if_rejected, diagnostics_dict).
    """
    h, sat, val = sig["hue"], sig["sat"], sig["val"]
    gray = sig["gray"]

    gray_std = float(np.std(gray))
    dyn_range = float(np.percentile(gray, 98) - np.percentile(gray, 2))
    white_flat = float(np.mean((val > 0.94) & (sat < 0.08) & (sig["grad_mag"] < 0.05)))
    black_flat = float(np.mean((val < 0.06) & (sig["grad_mag"] < 0.05)))
    green_foliage = float(np.mean((h >= 70.0) & (h <= 165.0) & (sat > 0.28) & (val > 0.18)))
    blue_sky = float(np.mean((h >= 185.0) & (h <= 255.0) & (sat > 0.35) & (val > 0.25)))
    magenta_neon = float(np.mean((h >= 265.0) & (h <= 338.0) & (sat > 0.28) & (val > 0.20)))
    # Exclude natural warm earth/brick/terracotta/wood hues (0..42, 345..360) from hyper-saturation check
    non_earth_hyper_sat = float(np.mean((sat > 0.68) & (h > 42.0) & (h < 345.0)))

    quant = ((rgb // 16) * 16).reshape(-1, 3)
    uniq_colors = int(len(np.unique(quant, axis=0)))

    face_count = 0
    cascade = _load_face_cascade()
    if cascade is not None:
        try:
            gray_u8 = (gray * 255.0).astype(np.uint8)
            faces = cascade.detectMultiScale(gray_u8, scaleFactor=1.15, minNeighbors=6, minSize=(42, 42))
            face_count = int(len(faces)) if faces is not None else 0
        except Exception:
            face_count = 0

    diag = {
        "gray_std": round(gray_std, 4),
        "unique_quant_colors": uniq_colors,
        "white_flat_pct": round(white_flat * 100.0, 2),
        "black_flat_pct": round(black_flat * 100.0, 2),
        "foliage_green_pct": round(green_foliage * 100.0, 2),
        "sky_blue_pct": round(blue_sky * 100.0, 2),
        "neon_magenta_pct": round(magenta_neon * 100.0, 2),
        "detected_faces": face_count,
    }

    if gray_std < 0.035 or dyn_range < 0.12 or uniq_colors < 20:
        return False, "Image is too blank, uniform, or low-detail to inspect a construction material.", diag
    if face_count > 0:
        return False, "Human portrait/face detected — please upload a photo of a construction material instead.", diag
    if white_flat > 0.30 or black_flat > 0.38:
        return False, "Image appears to be a UI screenshot, document, or dark backdrop rather than a building material.", diag
    if uniq_colors < 55 and sig["texture_variance"] < 0.045:
        return False, "Image looks like a flat graphic, diagram, or synthetic illustration rather than a real material photo.", diag
    if green_foliage > 0.22:
        return False, "Image appears to show plants, grass, or outdoor foliage rather than a construction material.", diag
    if blue_sky > 0.32:
        return False, "Image is dominated by bright sky/water or non-material blue tones.", diag
    if magenta_neon > 0.12 or non_earth_hyper_sat > 0.30:
        return False, "Image contains vivid non-construction colors (e.g., flowers, artwork, or synthetic graphics).", diag

    return True, "", diag


def compute_dhash(rgb: np.ndarray) -> str:
    """Compute a 64-bit perceptual difference hash (16 hex chars) in pure NumPy."""
    gray = (0.299 * rgb[:, :, 0] + 0.587 * rgb[:, :, 1] + 0.114 * rgb[:, :, 2])
    h, w = gray.shape
    ys = np.linspace(0, h - 1, 8).astype(int)
    xs = np.linspace(0, w - 1, 9).astype(int)
    small = gray[np.ix_(ys, xs)]
    bits = (small[:, 1:] > small[:, :-1]).flatten()
    val = 0
    for b in bits:
        val = (val << 1) | int(bool(b))
    return f"{val:016x}"


def compute_blur_score(sig: dict) -> float:
    """Estimate sharpness via Laplacian variance (higher = sharper)."""
    lap = sig.get("laplacian")
    if lap is None:
        return 0.0
    return round(float(np.var(lap)) * 10000.0, 2)


def extract_ml_features(rgb: np.ndarray) -> np.ndarray:
    """
    Extract a fixed-length (54-dim) feature vector from an RGB image for scikit-learn training & inference.
    Combines color distribution (RGB/HSV), Sobel/Laplacian crack descriptors, Canny edge density,
    block texture irregularity, and 2D FFT high-frequency grain energy.
    """
    try:
        import cv2
        work_rgb = cv2.resize(rgb, (224, 224), interpolation=cv2.INTER_AREA)
    except ImportError:
        work_rgb = rgb

    sig = compute_cv_signals(work_rgb)
    gray = sig["gray"]
    grad_mag = sig["grad_mag"]
    lap = sig["laplacian"]
    hue = sig["hue"]
    sat = sig["sat"]
    val = sig["val"]

    feats = []

    # 1. RGB normalized channel stats (6)
    rgb_f = work_rgb.astype(np.float32) / 255.0
    for ch in range(3):
        feats.append(float(np.mean(rgb_f[:, :, ch])))
        feats.append(float(np.std(rgb_f[:, :, ch])))

    # 2. HSV quantiles & stats (9)
    for arr in (hue / 360.0, sat, val):
        feats.append(float(np.mean(arr)))
        feats.append(float(np.std(arr)))
        feats.append(float(np.percentile(arr, 90) - np.percentile(arr, 10)))

    # 3. Hue 8-bin histogram + Saturation 4-bin histogram (12)
    hue_hist, _ = np.histogram(hue.ravel(), bins=8, range=(0.0, 360.0), density=True)
    sat_hist, _ = np.histogram(sat.ravel(), bins=4, range=(0.0, 1.0), density=True)
    feats.extend((hue_hist * 45.0).tolist())
    feats.extend((sat_hist * 0.25).tolist())

    # 4. Crack & Edge descriptors (9)
    feats.extend([
        sig["sharp_edge_ratio"],
        sig["mean_grad"],
        float(np.std(grad_mag)),
        float(np.percentile(grad_mag, 95)),
        float(np.mean(lap)),
        float(np.percentile(lap, 95)),
        float(np.mean(grad_mag > 0.20)),
        float(np.mean(grad_mag > 0.45)),
        float(np.mean(lap > 0.20)),
    ])

    # 5. OpenCV Canny multi-scale edge density & dark-contour ratio (4)
    try:
        import cv2
        gray_u8 = (gray * 255.0).astype(np.uint8)
        edges_fine = cv2.Canny(gray_u8, 60, 150)
        edges_coarse = cv2.Canny(cv2.GaussianBlur(gray_u8, (5, 5), 0), 80, 200)
        feats.append(float(np.mean(edges_fine > 0)))
        feats.append(float(np.mean(edges_coarse > 0)))
        # Lab a*/b* color shift (helps distinguish rust/red-brick/clean-sand/cement)
        lab = cv2.cvtColor(work_rgb, cv2.COLOR_RGB2LAB).astype(np.float32) / 255.0
        feats.append(float(np.mean(lab[:, :, 1])))
        feats.append(float(np.mean(lab[:, :, 2])))
    except ImportError:
        feats.extend([sig["sharp_edge_ratio"], sig["mean_grad"], 0.5, 0.5])

    # 6. Texture, granularity & FFT frequency descriptors (10)
    feats.extend([
        sig["texture_variance"],
        sig["texture_max"],
        sig["hotspot_blocks"] / 100.0,
        sig["rust_pct"] / 100.0,
        sig["void_pct"] / 100.0,
        sig["moisture_pct"] / 100.0,
        sig["efflorescence_pct"] / 100.0,
    ])

    # Local horizontal/vertical pixel difference + FFT high-freq energy (3)
    dx = np.abs(gray[:, 1:] - gray[:, :-1])
    dy = np.abs(gray[1:, :] - gray[:-1, :])
    feats.append(float(np.mean(dx) + np.mean(dy)) * 0.5)
    feats.append(float(np.std(dx) + np.std(dy)) * 0.5)

    fft = np.abs(np.fft.fftshift(np.fft.fft2(gray - np.mean(gray))))
    cy, cx = fft.shape[0] // 2, fft.shape[1] // 2
    r_inner = min(cy, cx) // 4
    yy, xx = np.ogrid[: fft.shape[0], : fft.shape[1]]
    high_mask = ((yy - cy) ** 2 + (xx - cx) ** 2) > (r_inner ** 2)
    total_energy = float(np.sum(fft)) + 1e-8
    feats.append(float(np.sum(fft[high_mask]) / total_energy))

    return np.asarray(feats, dtype=np.float32)
