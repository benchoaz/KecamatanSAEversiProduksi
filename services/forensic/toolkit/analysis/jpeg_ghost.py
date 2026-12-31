"""
JPEG Ghosts (Farid 2009) adapted from
CodeRafay/Forensic-Image-Analysis-Toolkit (analysis/jpeg_ghost.py).
Uses OpenCV + NumPy + Pillow (zero SciPy/Streamlit overhead) for 4 GB RAM VPS.
"""
import io

import cv2
import numpy as np
from PIL import Image

from toolkit.analysis.quant_table import estimate_jpeg_quality, ijg_table
from toolkit.analysis.util import error_result, make_result

MIN_RANGE = 1.0
DELTA = 0.7
GLOBAL_LR = 1.0
MIN_REGION = 0.025  # Slightly finer for pasted text blocks on KTP/KK
SHIFT_BLOCKS = 1500
SHIFT_ERR = 0.03
SHIFT_MIN_COEFS = 4

LIMITATIONS = [
    "Only finds regions whose earlier compression was at a lower quality than the final save (q1 < q2).",
    "Flat or saturated regions have no measurable difference at any quality and are excluded.",
    "Resizing or filtering after the earlier save erases the ghost.",
]


def _luma(path, max_px=1200):
    """Stored luminance, quantization table, format. Preserves 8x8 grid when not resized."""
    with Image.open(path) as im:
        fmt = im.format
        qt = getattr(im, "quantization", None) or {}
        if fmt == "JPEG" and im.mode != "L":
            im.draft("YCbCr", im.size)
        if im.mode == "YCbCr":
            y = np.asarray(im)[..., 0]
        else:
            y = np.asarray(im.convert("L"))
    # Only downscale above cap to keep 8x8 grid intact on normal document photos while bounding CPU/RAM
    h, w = y.shape[:2]
    cap_px = max(max_px or 1200, 1400)
    if max(h, w) > cap_px:
        scale = float(cap_px) / max(h, w)
        nw = max(64, (int(round(w * scale)) // 8) * 8)
        nh = max(64, (int(round(h * scale)) // 8) * 8)
        y = cv2.resize(y, (nw, nh), interpolation=cv2.INTER_AREA)
    return y, qt, fmt


def _recompress(y8, q):
    buf = io.BytesIO()
    Image.fromarray(y8).save(buf, "JPEG", quality=int(q))
    buf.seek(0)
    with Image.open(buf) as r:
        return np.asarray(r, dtype=np.float32)


def _diff_map(y8, q, dy, dx):
    a = y8[dy:, dx:]
    hb, wb = a.shape[0] // 8, a.shape[1] // 8
    a = np.ascontiguousarray(a[:hb * 8, :wb * 8])
    e = (a.astype(np.float32) - _recompress(a, q)) ** 2
    blk = e.reshape(hb, 8, wb, 8).mean(axis=(1, 3)).astype(np.float32)
    return cv2.boxFilter(blk, ddepth=-1, ksize=(2, 2), normalize=True, borderType=cv2.BORDER_REPLICATE)


_C = np.array(
    [[np.sqrt((1 if k == 0 else 2) / 8) * np.cos((2 * n + 1) * k * np.pi / 16)
      for n in range(8)] for k in range(8)],
    dtype=np.float32,
)
LOWF = [(u, v) for u in range(8) for v in range(8) if 0 < u + v <= 4]


def _offgrid_shift(y8, qualities):
    hb, wb = (y8.shape[0] - 8) // 8, (y8.shape[1] - 8) // 8
    if hb <= 0 or wb <= 0:
        return (4, 4), 0.0
    idx = np.arange(hb * wb)[::max(1, hb * wb // SHIFT_BLOCKS)]
    by, bx = 8 * (idx // wb), 8 * (idx % wb)
    o = np.arange(8)
    cu = _C[[u for u, _ in LOWF]]
    cv_mat = _C[[v for _, v in LOWF]]
    tabs = [
        np.array([ijg_table(q, 0)[u * 8 + v] for u, v in LOWF], np.float32)
        for q in qualities
    ]
    shares = {}
    for dy in range(8):
        for dx in range(8):
            if (dy, dx) == (0, 0):
                continue
            b = y8[(by + dy)[:, None, None] + o[None, :, None],
                   (bx + dx)[:, None, None] + o[None, None, :]].astype(np.float32) - 128.0
            c = np.einsum("nij,fi,fj->nf", b, cu, cv_mat)
            hit = np.zeros(len(idx), bool)
            for Q in tabs:
                r = c / Q
                m = np.abs(r) >= 0.5
                n = m.sum(1)
                e = (((r - np.round(r)) ** 2) * m).sum(1)
                hit |= (n >= SHIFT_MIN_COEFS) & (e < SHIFT_ERR * n)
            shares[(dy, dx)] = float(hit.mean())
    off = max(shares, key=shares.get)
    return off, shares[off] - float(np.median(list(shares.values())))


def _ghost_search(y8, qualities, dy, dx, base=None):
    ry, rx = (dy + 4) % 8, (dx + 4) % 8
    if (dy, dx) != (0, 0) and (ry, rx) == (0, 0):
        ry, rx = (dy + 2) % 8, (dx + 2) % 8
    D, R = [], []
    for q in qualities:
        d_cur = _diff_map(y8, q, dy, dx)
        D.append(d_cur)
        r = _diff_map(y8, q, ry, rx)
        h, w = min(r.shape[0], d_cur.shape[0]), min(r.shape[1], d_cur.shape[1])
        rr = np.empty_like(d_cur)
        rr[:] = float(np.median(r))
        rr[:h, :w] = r[:h, :w]
        R.append(rr)
    D, R = np.array(D, dtype=np.float32), np.array(R, dtype=np.float32)
    lo, hi = D.min(axis=0), D.max(axis=0)
    valid = (hi - lo) >= MIN_RANGE
    best, whole, meds = (0.0, None, None), [], {}
    if valid.mean() < 0.1:
        return D, valid, best, whole, meds

    kernel_open = np.ones((2, 2), dtype=np.uint8)
    for i, q in enumerate(qualities):
        raw_lr = np.log((D[i] + 0.5) / (R[i] + 0.5)).astype(np.float32)
        lr = cv2.boxFilter(raw_lr, ddepth=-1, ksize=(3, 3), normalize=True, borderType=cv2.BORDER_REPLICATE)
        med = meds[q] = float(np.median(lr[valid]))
        if med - (base or {}).get(q, 0.0) < -GLOBAL_LR:
            whole.append((med - (base or {}).get(q, 0.0), q))
            continue
        ghost_bin = (valid & ((med - lr) > DELTA)).astype(np.uint8)
        ghost = cv2.morphologyEx(ghost_bin, cv2.MORPH_OPEN, kernel_open)
        n_labels, lab = cv2.connectedComponents(ghost, connectivity=4)
        if n_labels > 1:
            sizes = np.bincount(lab.ravel())[1:]
            reg = float(sizes.max() / max(int(valid.sum()), 1))
            if reg > best[0]:
                best = (reg, q, lab == int(np.argmax(sizes)) + 1)
    return D, valid, best, whole, meds


def _single_baseline(y8, qualities, primary):
    h, w = y8.shape
    S = min(1024, (h - 8) // 8 * 8, (w - 8) // 8 * 8)
    if S < 64:
        return {}
    r0, c0 = (h - S) // 16 * 8 + 4, (w - S) // 16 * 8 + 4
    crop = np.ascontiguousarray(y8[r0:r0 + S, c0:c0 + S])
    sim = _recompress(crop, primary).astype(np.uint8)
    return _ghost_search(sim, qualities, 0, 0)[4]


def analyze_jpeg_ghost(image_path, qualities=range(55, 100, 10), max_px=1200):
    """
    Farid JPEG Ghost analysis (headless JSON-only, tuned for 4 GB RAM CPU VPS).
    Default qualities step=10 (55, 65, 75, 85, 95) keeps latency < 1.5s while preserving ghost detection.
    """
    try:
        y8, qt, fmt = _luma(image_path, max_px=max_px)
        h, w = y8.shape
        if min(h, w) < 64 or y8.std() < 1.0:
            return make_result(
                "insufficient_data",
                f"{w}x{h} image is too small or flat for ghost analysis.",
                [("info", "Needs at least 64x64 px of textured content.")],
                limitations=LIMITATIONS,
            )
        primary = estimate_jpeg_quality(qt[0], 0) if fmt == "JPEG" and 0 in qt else None
        ceiling = (primary if primary is not None else 101) - 1
        q_list = sorted(int(q) for q in qualities if int(q) <= ceiling)
        if not q_list:
            return make_result(
                "insufficient_data",
                f"No tested quality lies below the final quality {primary}.",
                [("info", "Ghosts can only appear below the final quality.")],
                limitations=LIMITATIONS,
                details={"primary_q": primary, "flagged": False},
            )

        off, share = _offgrid_shift(y8, q_list)
        offsets = [(0, 0), off]
        base = _single_baseline(y8, q_list, primary) if primary is not None else None
        runs = [(o,) + _ghost_search(y8, q_list, *o, base=base) for o in offsets]
        D0, valid0 = runs[0][1], runs[0][2]
        curve = {
            str(q): round(float(D0[i][valid0].mean()), 3) if valid0.any() else 0.0
            for i, q in enumerate(q_list)
        }
        if valid0.mean() < 0.1:
            return make_result(
                "insufficient_data",
                "Almost no textured windows to compare.",
                [("info", "Recompression changes too few pixels for ghosts.")],
                limitations=LIMITATIONS,
                details={"curve": curve, "primary_q": primary, "flagged": False},
            )

        (gy, gx), D, valid, (region, gq, gmask), _, _ = max(runs, key=lambda r: r[3][0])
        whole_raw = runs[0][4]
        whole = min(whole_raw)[1] if whole_raw else None
        found = bool(region >= MIN_REGION)

        bbox = None
        if found and gmask is not None:
            ys, xs = np.nonzero(gmask)
            if ys.size > 0:
                bbox = {
                    "y1": int(gy + 8 * ys.min()),
                    "y2": int(gy + 8 * ys.max() + 15),
                    "x1": int(gx + 8 * xs.min()),
                    "x2": int(gx + 8 * xs.max() + 15),
                }

        metrics = {
            "Primary quality (from table)": primary if primary is not None else "n/a",
            "Tested qualities": f"{q_list[0]}-{q_list[-1]}",
            "Ghost region (% of windows)": round(100.0 * region, 2),
            "Ghost quality": gq if found else "none",
            "Ghost grid offset (dy,dx)": f"({gy},{gx})" if found else "-",
        }
        findings = []
        if whole is not None:
            metrics["Whole-image ghost quality"] = whole
            findings.append((
                "info",
                f"Whole image shows double compression near quality {whole} before final save.",
            ))
        if found:
            where = "" if (gy, gx) == (0, 0) else f" on offset ({gy},{gx})"
            findings.append((
                "warning",
                f"JPEG ghost detected at q={gq}{where}: connected region covers {100.0 * region:.1f}% "
                "of textured windows (indicates spliced/overwritten region with different JPEG history).",
            ))
        else:
            findings.append(("info", "No local JPEG ghost region detected at this sensitivity."))

        return make_result(
            "ok",
            f"Farid JPEG ghost scan across {len(q_list)} qualities on {len(offsets)} grid offset(s).",
            findings,
            metrics,
            limitations=LIMITATIONS,
            details={
                "flagged": found,
                "ghost_q": gq if found else None,
                "whole_image_ghost_q": whole,
                "region": round(float(region), 4),
                "region_pct": round(100.0 * float(region), 2),
                "primary_q": primary,
                "grid_offset": [int(gy), int(gx)] if found else None,
                "tested_offsets": [[int(a), int(b)] for a, b in offsets],
                "offgrid_excess_share": round(float(share), 4),
                "bbox": bbox,
                "curve": curve,
            },
        )
    except Exception as e:
        return error_result(e, LIMITATIONS)
