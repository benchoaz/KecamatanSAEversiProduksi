"""
Shared helpers adapted from CodeRafay/Forensic-Image-Analysis-Toolkit (analysis/util.py).
Headless CPU-only version without Streamlit/Matplotlib/SciPy dependencies.
"""
import numpy as np
from PIL import Image

STATUSES = ("ok", "insufficient_data", "not_applicable", "error")
LEVELS = ("info", "notice", "warning")


def make_result(status, summary, findings=(), metrics=None, images=None,
                tables=None, limitations=(), details=None):
    if status not in STATUSES:
        raise ValueError(f"bad status {status!r}")
    norm = []
    for f in findings:
        level, text = (f["level"], f["text"]) if isinstance(f, dict) else f
        if level not in LEVELS:
            raise ValueError(f"bad finding level {level!r}")
        norm.append({"level": level, "text": str(text)})
    return {
        "status": status,
        "summary": str(summary),
        "findings": norm,
        "metrics": dict(metrics or {}),
        "images": dict(images or {}),
        "tables": dict(tables or {}),
        "limitations": [str(x) for x in limitations],
        "details": dict(details or {}),
    }


def error_result(exc, limitations=()):
    return make_result("error", f"Analysis failed: {exc}", limitations=limitations)


def load_array(image_path, mode="RGB", max_px=None):
    """
    Decode an image to a float64 array in [0, 255] without re-encoding it.
    EXIF orientation is NOT applied so forensic traces remain in stored pixel order.
    """
    with Image.open(image_path) as img:
        if img.mode in ("I;16", "I;16B", "I;16L", "I"):
            arr = np.asarray(img, dtype=np.float64)
            arr = arr * (255.0 / max(float(arr.max()), 1.0))
            img = Image.fromarray(arr.astype(np.uint8))
        img = img.convert(mode)
        scale = 1.0
        if max_px and max(img.size) > max_px:
            scale = max_px / max(img.size)
            size = (max(1, round(img.width * scale)),
                    max(1, round(img.height * scale)))
            img = img.resize(size, Image.Resampling.BOX)
        return np.asarray(img, dtype=np.float64), scale


def image_format(image_path):
    with Image.open(image_path) as img:
        return img.format
