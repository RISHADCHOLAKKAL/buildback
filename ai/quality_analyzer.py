#!/usr/bin/env python3
"""
BuildBack AI Material Quality Analyzer
Genuine computer-vision defect analysis using NumPy + PIL/cv2 or Windows GDI+ fallback.
Outputs deterministic JSON report (never random or hardcoded).
"""

import ctypes
from ctypes import wintypes
import json
import os
import sys
import numpy as np


def load_image_rgb(image_path: str) -> np.ndarray:
    if not os.path.isfile(image_path):
        raise FileNotFoundError("Image file does not exist.")

    # 1. Try Pillow if installed
    try:
        from PIL import Image
        with Image.open(image_path) as im:
            im = im.convert("RGB")
            im.thumbnail((512, 512))
            return np.asarray(im, dtype=np.uint8)
    except ImportError:
        pass

    # 2. Try OpenCV if installed
    try:
        import cv2
        bgr = cv2.imread(image_path, cv2.IMREAD_COLOR)
        if bgr is not None:
            h, w = bgr.shape[:2]
            scale = min(1.0, 512.0 / max(h, w))
            if scale < 1.0:
                bgr = cv2.resize(bgr, (max(1, int(w * scale)), max(1, int(h * scale))))
            return cv2.cvtColor(bgr, cv2.COLOR_BGR2RGB)
    except ImportError:
        pass

    # 3. Native Windows GDI+ fallback (decodes JPEG, PNG, BMP, GIF, TIFF without external pip packages)
    return load_image_gdiplus(image_path)


def load_image_gdiplus(image_path: str) -> np.ndarray:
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

        # Downsample large images to max 512px via strided sampling
        max_dim = max(height, width)
        if max_dim > 512:
            step = int(np.ceil(max_dim / 512.0))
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

    h[r_mask] = (60.0 * (((g[r_mask] - b[r_mask]) / delta[r_mask]) % 6.0))
    h[g_mask] = (60.0 * (((b[g_mask] - r[g_mask]) / delta[g_mask]) + 2.0))
    h[b_mask] = (60.0 * (((r[b_mask] - g[b_mask]) / delta[b_mask]) + 4.0))

    s = np.where(cmax > 1e-6, delta / (cmax + 1e-6), 0.0)
    v = cmax
    return h, s, v


def analyze_material_image(image_path: str) -> dict:
    rgb = load_image_rgb(image_path)
    h_px, w_px, _ = rgb.shape
    if h_px < 16 or w_px < 16:
        raise ValueError("Image resolution is too small for inspection.")

    # Luminance grayscale [0..1]
    gray = (0.299 * rgb[:, :, 0] + 0.587 * rgb[:, :, 1] + 0.114 * rgb[:, :, 2]) / 255.0

    # 1. Sobel gradients & Laplacian for Crack / Fracture detection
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

    # 2. Rust / Oxidation detection via HSV color band (orange/reddish-brown oxidized iron)
    hue, sat, val = rgb_to_hsv(rgb)
    rust_mask = (hue >= 6.0) & (hue <= 32.0) & (sat >= 0.30) & (val >= 0.15) & (val <= 0.80)
    rust_pct = float(np.mean(rust_mask) * 100.0)

    # 3. Broken Parts / Chipping / Deep Void Cavities (dark structural cavities next to strong edges)
    void_mask = (val < 0.13) & (grad_mag > 0.18)
    void_pct = float(np.mean(void_mask) * 100.0)

    # 4. Surface Damage / Texture Irregularity across 8x8 blocks
    bh = max(4, h_px // 8)
    bw = max(4, w_px // 8)
    block_stds = []
    for r0 in range(0, h_px - bh + 1, bh):
        for c0 in range(0, w_px - bw + 1, bw):
            patch = gray[r0 : r0 + bh, c0 : c0 + bw]
            block_stds.append(float(np.std(patch)))
    texture_variance = float(np.mean(block_stds)) if block_stds else float(np.std(gray))
    hotspot_blocks = float(np.mean(np.array(block_stds) > 0.18) * 100.0) if block_stds else 0.0

    # Score deductions based on real measured image defect indicators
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

    if defects:
        defect_names = ", ".join(d["label"] for d in defects)
        summary = (
            f"Automated visual inspection analyzed {w_px}x{h_px}px pixels and detected: {defect_names}. "
            f"Estimated condition is {condition} with a quality score of {quality_score:.1f}/100."
        )
    else:
        summary = (
            f"Automated visual inspection ({w_px}x{h_px}px) found uniform surface texture with minimal cracks, "
            f"corrosion, or edge voids. Estimated condition: {condition} ({quality_score:.1f}/100)."
        )

    return {
        "status": "completed",
        "estimated_condition": condition,
        "quality_score": round(quality_score, 2),
        "detected_defects": defects,
        "analysis_summary": summary,
        "metrics": {
            "analyzed_resolution": f"{w_px}x{h_px}",
            "sharp_crack_edge_pct": round(sharp_edge_ratio * 100.0, 2),
            "rust_coverage_pct": round(rust_pct, 2),
            "void_chipping_pct": round(void_pct, 2),
            "surface_texture_std": round(texture_variance, 4),
            "mean_edge_gradient": round(mean_grad, 4),
        },
    }


def main():
    if len(sys.argv) < 2:
        print(json.dumps({"status": "unavailable", "analysis_summary": "No image path supplied."}))
        sys.exit(0)

    image_path = sys.argv[1]
    try:
        result = analyze_material_image(image_path)
    except Exception as exc:
        result = {
            "status": "unavailable",
            "estimated_condition": "Unavailable",
            "quality_score": None,
            "detected_defects": [],
            "analysis_summary": f"AI image analysis is currently unavailable for this file: {str(exc)}",
            "metrics": {},
        }
    print(json.dumps(result))


if __name__ == "__main__":
    main()

