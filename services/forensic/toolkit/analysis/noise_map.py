"""
Local noise-residual consistency (Splicebuster) adapted from
CodeRafay/Forensic-Image-Analysis-Toolkit (analysis/noise_map.py).
Uses OpenCV + NumPy + Pillow (zero SciPy/Matplotlib overhead) for 4 GB RAM VPS.
"""
import cv2
import numpy as np

from toolkit.analysis.util import error_result, load_array, make_result

Q, T = 2.0, 1
WIN = 128
D = 25
EM_ITERS = 18
MIN_SIDE = 256
MIN_WINDOWS = 64
DARK, BRIGHT = 8, 247
REGION_MIN, REGION_MAX = 0.03, 0.35
COMPACT_MIN = 0.85
LLR_MIN = 5.0

LIMITATIONS = [
    "Sees regions whose noise residual texture differs from the rest; same-source edits may be invisible.",
    "Strong resizing, denoising or heavy JPEG compression weakens residual contrast.",
    "Large flat/saturated/high-texture regions can form a separate cluster on untouched documents.",
]


def _codes(x):
    r = (x[:, 3:] - x[:, :-3]) + 3 * (x[:, 1:-2] - x[:, 2:-1])
    r = np.clip(np.rint(r / Q), -T, T).astype(np.int16) + T
    n = 2 * T + 1
    return (r[:, :-3] + n * r[:, 1:-2] + n * n * r[:, 2:-1] + (n ** 3) * r[:, 3:]).astype(np.uint16)


def _stride(h, w):
    for s in (8, 16, 32):
        if ((h - WIN) // s + 1) * ((w - WIN) // s + 1) <= 35000:
            return s
    return 64


def cell_histograms(gray, s):
    ch = _codes(gray)[3:-3]
    cv_codes = _codes(gray.T).T[:, 3:-3]
    h, w = ch.shape
    nr, nc = h // s, w // s
    nb = (2 * T + 1) ** 4
    out = np.zeros((nr, nc, nb), np.uint16)
    col = (np.arange(nc * s) // s * nb)[None, :]
    for i in range(nr):
        for c in (ch, cv_codes):
            band = c[i * s:(i + 1) * s, :nc * s].astype(np.int32) + col
            out[i] += np.bincount(band.ravel(), minlength=nc * nb).reshape(nc, nb).astype(np.uint16)
    return out


def _box(c, k, dtype):
    c = np.cumsum(np.cumsum(c, 0, dtype=dtype), 1, dtype=dtype)
    c = np.pad(c, ((1, 0), (1, 0)) + ((0, 0),) * (c.ndim - 2))
    return c[k:, k:] - c[:-k, k:] - c[k:, :-k] + c[:-k, :-k]


def window_features(cells, k):
    f = _box(cells, k, np.int32).astype(np.float32)
    f /= np.maximum(f.sum(axis=2, keepdims=True), 1)
    return np.sqrt(f, out=f)


def _gauss_ll(z, w):
    w_sum = max(float(w.sum()), 1e-9)
    mu = (w[:, None] * z).sum(0) / w_sum
    xc = z - mu
    S = (w[:, None] * xc).T @ xc / w_sum + 1e-4 * np.eye(z.shape[1])
    L = np.linalg.cholesky(S)
    m2 = np.sum(np.linalg.solve(L, xc.T) ** 2, axis=0)
    return -0.5 * m2 - np.sum(np.log(np.diag(L))), m2


def gaussian_gaussian_em(z, iters=EM_ITERS):
    _, m2 = _gauss_ll(z, np.ones(len(z)))
    w1 = (m2 > np.quantile(m2, 0.9)).astype(np.float64)
    llr = np.zeros(len(z), dtype=np.float64)
    for _ in range(iters):
        l0, _ = _gauss_ll(z, 1 - w1)
        l1, _ = _gauss_ll(z, w1)
        pi = np.clip(w1.mean(), 1e-3, 1 - 1e-3)
        llr = l1 - l0
        w1 = 1.0 / (1.0 + np.exp(np.clip(-(llr + np.log(pi / (1 - pi))), -50, 50)))
    if w1.mean() > 0.5:
        w1, llr = 1 - w1, -llr
    return w1, llr


def splicebuster(gray):
    gray = np.asarray(gray, np.float32)
    h, w = gray.shape
    s = _stride(h, w)
    k = WIN // s
    feats = window_features(cell_histograms(gray, s), k)
    nr, nc = feats.shape[:2]
    R, C = nr + k - 1, nc + k - 1
    m = gray[3:3 + R * s, 3:3 + C * s].reshape(R, s, C, s).mean(axis=(1, 3))
    m = _box(m, k, np.float64) / (k * k)
    valid = (m >= DARK) & (m <= BRIGHT)
    x = feats[valid]
    del feats
    heat = np.zeros((nr, nc), dtype=np.float64)
    post = np.zeros((nr, nc), dtype=np.float64)
    if x.shape[0] >= MIN_WINDOWS:
        x -= x.mean(0)
        _, vec = np.linalg.eigh(x.T @ x)
        z = (x @ vec[:, ::-1][:, :D]).astype(np.float64)
        pu, llr = gaussian_gaussian_em(z)
        heat[valid], post[valid] = llr, pu
    return {"heat": heat, "post": post, "valid": valid, "s": s, "k": k}


def decide(sb):
    valid, post, llr = sb["valid"], sb["post"], sb["heat"]
    nv = max(int(valid.sum()), 1)
    out = valid & (post > 0.5)
    n_labels, lab = cv2.connectedComponents(out.astype(np.uint8), connectivity=8)
    if n_labels <= 1:
        return dict(sel=out, out=out, region=0.0, compact=0.0, llr=0.0, flagged=False)
    sizes = np.bincount(lab.ravel())[1:]
    sel = lab == int(np.argmax(sizes)) + 1
    region = float(sizes.max() / nv)
    compact = float(sizes.max() / max(int(out.sum()), 1))
    m = float(np.median(llr[sel]))
    return dict(
        sel=sel,
        out=out,
        region=region,
        compact=compact,
        llr=m,
        flagged=bool(REGION_MIN <= region <= REGION_MAX and compact >= COMPACT_MIN and m >= LLR_MIN),
    )


def analyze_noise(image_path, max_px=1200):
    """
    Splicebuster noise-residual consistency analysis (headless JSON-only).
    """
    try:
        gray_f64, scale = load_array(image_path, "L", max_px=max_px)
        gray = gray_f64.astype(np.float32)
        del gray_f64
        h, w = gray.shape
        if min(h, w) < MIN_SIDE or gray[::4, ::4].std() < 1.0:
            return make_result(
                "insufficient_data",
                f"{w}x{h} px is below {MIN_SIDE} px minimum or has no texture.",
                limitations=LIMITATIONS,
            )

        sb = splicebuster(gray)
        valid, s, k = sb["valid"], sb["s"], sb["k"]
        nv = int(valid.sum())
        if nv < MIN_WINDOWS:
            return make_result(
                "insufficient_data",
                f"Only {nv} usable {WIN}-px windows (need {MIN_WINDOWS}).",
                metrics={"Usable windows": nv},
                limitations=LIMITATIONS,
            )

        d = decide(sb)
        sel, region, out = d["sel"], d["region"], d["out"]
        big, flagged = int(sel.sum()), d["flagged"]
        outlier_pct = round(100.0 * float(out.sum()) / nv, 2)

        bbox = None
        if big > 0:
            ys, xs = np.nonzero(sel)
            o = 3 + (k // 2) * s - s // 2
            bbox = {
                "y1": int(o + s * ys.min()),
                "y2": int(o + s * ys.max() + s),
                "x1": int(o + s * xs.min()),
                "x2": int(o + s * xs.max() + s),
            }

        metrics = {
            "Usable windows": nv,
            "Window stride (px)": int(s),
            "Outlier windows (%)": outlier_pct,
            "Largest candidate region (% of usable windows)": round(100.0 * region, 2),
            "Region compactness": round(d["compact"], 3),
            "Region median LLR": round(d["llr"], 2),
        }
        findings = []
        if flagged and bbox:
            findings.append((
                "notice",
                f"Connected noise-residual anomaly ({big} windows, {100.0 * region:.1f}% of usable area, "
                f"compactness {d['compact']:.2f}, LLR {d['llr']:.1f}, "
                f"rows {bbox['y1']}-{bbox['y2']}, cols {bbox['x1']}-{bbox['x2']}).",
            ))
        else:
            findings.append(("info", "No compact noise-residual splice region detected at this sensitivity."))

        return make_result(
            "ok",
            f"Splicebuster residual-consistency analysis of {nv} windows (stride {s} px).",
            findings,
            metrics,
            limitations=LIMITATIONS,
            details={
                "flagged": bool(flagged),
                "region": round(region, 4),
                "region_pct": round(100.0 * region, 2),
                "outlier_pct": outlier_pct,
                "compact": round(d["compact"], 4),
                "llr": round(d["llr"], 4),
                "stride": int(s),
                "usable_windows": nv,
                "scale": round(float(scale), 4),
                "bbox": bbox,
            },
        )
    except Exception as e:
        return error_result(e, LIMITATIONS)
