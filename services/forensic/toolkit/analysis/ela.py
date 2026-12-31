"""
Content-normalised Error Level Analysis (ELA) adapted from
CodeRafay/Forensic-Image-Analysis-Toolkit (analysis/ela.py).
Uses OpenCV + NumPy + Pillow (zero SciPy/Streamlit overhead) for 4 GB RAM VPS.
"""
import io

import cv2
import numpy as np
from PIL import Image

from toolkit.analysis.util import error_result, image_format, load_array, make_result

WIN = 16
ERR_FLOOR = 1.0
N_BINS = 16
K_RATIO = 2.0
MIN_REGION_PCT = 0.35  # Slightly finer than 1.0% for small KTP/KK text-field overwrites

LIMITATIONS = [
    "Error is compared only between windows with similar local detail; sharp graphics or stamps can stand out.",
    "Resaving the whole image at low quality equalises error levels and hides pasted regions.",
    "On PNG or lossless files ELA shows how the image reacts to its first JPEG compression, not compression history.",
]

_LAP_KERNEL = np.array([[0.0, 1.0, 0.0],
                        [1.0, -4.0, 1.0],
                        [0.0, 1.0, 0.0]], dtype=np.float32)


def ela_error(rgb, quality):
    """Raw per-pixel ELA error: max_c |rgb - JPEG_q(rgb)|, uint8 array HxW."""
    u8 = np.asarray(rgb, np.uint8)
    buf = io.BytesIO()
    Image.fromarray(u8).save(buf, "JPEG", quality=int(quality))
    with Image.open(io.BytesIO(buf.getvalue())) as im:
        rec = np.asarray(im.convert("RGB"))
    return np.abs(u8.astype(np.int16) - rec).max(axis=2).astype(np.uint8)


def ela_ratio(err, gray):
    """Content-normalised error: WIN-smoothed error divided by the median
    smoothed error of windows with the same local high-pass energy."""
    sm = cv2.boxFilter(
        err.astype(np.float32), ddepth=-1, ksize=(WIN, WIN),
        normalize=True, borderType=cv2.BORDER_REFLECT_101,
    )
    lap = cv2.filter2D(gray, cv2.CV_32F, _LAP_KERNEL, borderType=cv2.BORDER_REFLECT_101)
    tex = cv2.boxFilter(
        np.abs(lap), ddepth=-1, ksize=(WIN, WIN),
        normalize=True, borderType=cv2.BORDER_REFLECT_101,
    )
    ts, ss = tex[::4, ::4].ravel(), sm[::4, ::4].ravel()
    edges = np.unique(np.quantile(ts, np.linspace(0, 1, N_BINS + 1)[1:-1]))
    idx = np.searchsorted(edges, ts)
    med = np.array([
        np.median(ss[idx == i]) if (idx == i).any() else 0.0
        for i in range(edges.size + 1)
    ], np.float32)
    expect = np.maximum(med, ERR_FLOOR)[np.searchsorted(edges, tex)]
    return sm, sm / expect, float(np.median(ss))


def _load_u8(image_path, max_px=None):
    with Image.open(image_path) as im:
        if im.mode in ("I;16", "I;16B", "I;16L", "I"):
            return load_array(image_path, "RGB", max_px=max_px)[0].astype(np.uint8)
        im = im.convert("RGB")
        if max_px and max(im.size) > max_px:
            scale = max_px / max(im.size)
            im = im.resize(
                (max(1, round(im.width * scale)), max(1, round(im.height * scale))),
                Image.Resampling.BOX,
            )
        return np.asarray(im)


def analyze_ela(image_path, quality=90, max_px=1400):
    """
    Content-normalised ELA at one resave quality (headless JSON-only).
    """
    try:
        fmt = image_format(image_path)
        rgb = _load_u8(image_path, max_px=max_px)
        h, w = rgb.shape[:2]
        if min(h, w) < 2 * WIN or rgb[::4, ::4].std() < 1.0:
            return make_result(
                "insufficient_data",
                f"Image is {w}x{h} px or has no texture; ELA needs at least {2 * WIN}x{2 * WIN} px.",
                limitations=LIMITATIONS,
            )

        err = ela_error(rgb, quality)
        gray = cv2.cvtColor(rgb, cv2.COLOR_RGB2GRAY).astype(np.float32)
        sm, ratio, med = ela_ratio(err, gray)
        del gray, sm

        mask = (ratio > K_RATIO).astype(np.uint8)
        n_labels, lab = cv2.connectedComponents(mask, connectivity=4)
        sizes = np.bincount(lab.ravel())[1:] if n_labels > 1 else np.zeros(0, dtype=np.int64)
        big = np.flatnonzero(sizes >= (MIN_REGION_PCT / 100.0) * h * w)
        area_pct = float(mask.mean() * 100.0)
        region_pct = float(sizes[big].sum() / (h * w) * 100.0) if big.size else 0.0
        del lab

        max_ratio = float(ratio.max())
        p95 = float(np.percentile(err[::2, ::2], 95))
        q, k = int(quality), K_RATIO

        metrics = {
            f"Mean error at q{q} (grey levels)": round(float(err.mean()), 2),
            f"95th pct error at q{q} (grey levels)": round(p95, 2),
            "Median smoothed error (grey levels)": round(med, 2),
            f"Area above {k:g}x expected error (%)": round(area_pct, 2),
            "Max error / expected for its texture": round(max_ratio, 2),
        }
        findings = []
        if fmt != "JPEG":
            findings.append(("info", f"File is {fmt}, not JPEG: ELA shows first JPEG compression reaction."))
        if big.size:
            findings.append((
                "notice",
                f"{int(big.size)} region(s) covering {region_pct:.2f}% of the image exceed "
                f"{k:g}x expected texture-normalised error at q{q} (max {max_ratio:.2f}x).",
            ))
        else:
            findings.append((
                "info",
                f"No connected region >= {MIN_REGION_PCT:g}% exceeded {k:g}x expected error at q{q}.",
            ))

        return make_result(
            "ok",
            f"Content-normalised ELA at q{q} (median {med:.2f}, p95 {p95:.1f}, max_ratio {max_ratio:.2f}x).",
            findings,
            metrics,
            limitations=LIMITATIONS,
            details={
                "format": fmt,
                "quality": q,
                "median_error": round(med, 4),
                "mean_error": round(float(err.mean()), 4),
                "p95_error": round(p95, 4),
                "area_above_k_pct": round(area_pct, 4),
                "region_pct": round(region_pct, 4),
                "n_regions": int(big.size),
                "max_ratio": round(max_ratio, 4),
                "k": K_RATIO,
                "flagged": bool(big.size > 0 and max_ratio >= 2.2),
            },
        )
    except Exception as e:
        return error_result(e, LIMITATIONS)
