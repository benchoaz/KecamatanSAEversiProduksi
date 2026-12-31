"""
JPEG quantization-table helpers adapted from CodeRafay/Forensic-Image-Analysis-Toolkit
(analysis/quant_table.py). Used by analysis/jpeg_ghost.py.
"""
import numpy as np

STANDARD_LUMINANCE = np.array([
    16, 11, 10, 16, 24, 40, 51, 61,
    12, 12, 14, 19, 26, 58, 60, 55,
    14, 13, 16, 24, 40, 57, 69, 56,
    14, 17, 22, 29, 51, 87, 80, 62,
    18, 22, 37, 56, 68, 109, 103, 77,
    24, 35, 55, 64, 81, 104, 113, 92,
    49, 64, 78, 87, 103, 121, 120, 101,
    72, 92, 95, 98, 112, 100, 103, 99,
])

STANDARD_CHROMINANCE = np.array([
    17, 18, 24, 47, 99, 99, 99, 99,
    18, 21, 26, 66, 99, 99, 99, 99,
    24, 26, 56, 99, 99, 99, 99, 99,
    47, 66, 99, 99, 99, 99, 99, 99,
    99, 99, 99, 99, 99, 99, 99, 99,
    99, 99, 99, 99, 99, 99, 99, 99,
    99, 99, 99, 99, 99, 99, 99, 99,
    99, 99, 99, 99, 99, 99, 99, 99,
])


def _standard_table(table_id):
    return STANDARD_LUMINANCE if table_id == 0 else STANDARD_CHROMINANCE


def ijg_table(quality, table_id=0):
    q = min(100, max(1, int(quality)))
    scale = 5000 // q if q < 50 else 200 - 2 * q
    return np.clip((_standard_table(table_id) * scale + 50) // 100, 1, 255)


_IJG = {t: [ijg_table(q, t) for q in range(1, 101)] for t in (0, 1)}


def estimate_jpeg_quality(qtable, table_id=0):
    q = np.asarray(qtable, dtype=np.float64).ravel()
    if q.size != 64:
        return 50
    exact = [i + 1 for i, t in enumerate(_IJG[0 if table_id == 0 else 1])
             if np.array_equal(t, q)]
    if exact:
        return exact[-1]

    standard = _standard_table(table_id).astype(np.float64)
    usable = (q > 1) & (q < 255)
    if not usable.any():
        return 100 if q.max() <= 1 else 1

    scales = (100.0 * q[usable] - 50.0) / standard[usable]
    scale = float(np.median(scales))
    if scale <= 0:
        return 100
    quality = 5000.0 / scale if scale > 100 else (200.0 - scale) / 2.0
    return int(round(min(100.0, max(1.0, quality))))


def is_standard_table(qtable, table_id=0, tolerance=0.02):
    q = np.asarray(qtable, dtype=np.float64).ravel()
    if q.size != 64:
        return False
    standard = _standard_table(table_id).astype(np.float64)
    usable = (q > 1) & (q < 255)
    if usable.sum() < 8:
        return True
    ratios = q[usable] / standard[usable]
    median = np.median(ratios)
    if median <= 0:
        return False
    allowed = tolerance + (0.5 / standard[usable]) / median
    return bool(np.mean(np.abs(ratios - median) / median <= allowed) >= 0.9)
