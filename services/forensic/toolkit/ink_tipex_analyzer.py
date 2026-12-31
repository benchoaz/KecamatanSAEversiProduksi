"""
Lightweight OpenCV CIE Lab / HSV analyzer for:
  1. Correction fluid / tape patches (bekas tip-ex): opaque bright-white smooth patches
     with sharp boundary step-contrast against surrounding paper texture inside document content.
  2. Ink chromaticity & stroke-density overwriting (timpa tulisan tangan / beda tinta):
     divergent ink color clusters in CIE Lab (a*, b*) and localized darker/thicker stroke outliers.

Designed for 4 GB RAM CPU-only VPS (no ML/GPU dependencies).
"""
import cv2
import numpy as np


def _detect_tipex_patches(bgr, lab, hsv, gray, text_mask):
    """
    Detect localized opaque white correction fluid / tape patches on paper documents.
    Tip-ex characteristics:
      - High lightness L* (>= 222) and very low chroma (S <= 24, |a-128|+|b-128| <= 14)
      - Smoother interior texture than surrounding paper/text
      - Noticeable lightness step (delta L* >= 8.0) against its immediate 8px outer ring
      - Located near/within document content (not just empty outer page margins)
    """
    h, w = gray.shape[:2]
    total_px = float(h * w)
    l_ch, a_ch, b_ch = cv2.split(lab)
    s_ch = hsv[:, :, 1]

    chroma = np.abs(a_ch.astype(np.int16) - 128) + np.abs(b_ch.astype(np.int16) - 128)

    # Estimate local paper background lightness using large median/blur
    k_bg = max(31, (min(h, w) // 14) | 1)
    k_bg = min(k_bg, 91)
    local_l_bg = cv2.GaussianBlur(l_ch.astype(np.float32), (k_bg, k_bg), 0)

    # Candidate tip-ex pixels: bright, neutral white, brighter than local paper background
    white_cand = (
        (l_ch >= 218)
        & (s_ch <= 26)
        & (chroma <= 16)
        & ((l_ch.astype(np.float32) - local_l_bg) >= 7.0)
    ).astype(np.uint8)

    # Clean noise & connect brush/tape strokes
    k_close = cv2.getStructuringElement(cv2.MORPH_RECT, (5, 5))
    k_open = cv2.getStructuringElement(cv2.MORPH_RECT, (3, 3))
    white_cand = cv2.morphologyEx(white_cand, cv2.MORPH_CLOSE, k_close)
    white_cand = cv2.morphologyEx(white_cand, cv2.MORPH_OPEN, k_open)

    # Local texture map (Laplacian magnitude)
    lap_abs = np.abs(cv2.Laplacian(gray.astype(np.float32), cv2.CV_32F))

    # Dilated text proximity mask: tip-ex on documents almost always sits near text lines
    k_prox = cv2.getStructuringElement(cv2.MORPH_RECT, (35, 21))
    near_text = cv2.dilate(text_mask, k_prox)

    n_labels, labels, stats, _ = cv2.connectedComponentsWithStats(white_cand, connectivity=8)
    min_area = max(90, int(total_px * 0.0005))   # >= 0.05% of image
    max_area = int(total_px * 0.06)              # <= 6% of image (avoid whole blank header)

    patches = []
    ring_kernel = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (15, 15))
    erode_kernel = cv2.getStructuringElement(cv2.MORPH_ELLIPSE, (5, 5))

    for idx in range(1, n_labels):
        area = int(stats[idx, cv2.CC_STAT_AREA])
        if area < min_area or area > max_area:
            continue
        x = int(stats[idx, cv2.CC_STAT_LEFT])
        y = int(stats[idx, cv2.CC_STAT_TOP])
        bw = int(stats[idx, cv2.CC_STAT_WIDTH])
        bh = int(stats[idx, cv2.CC_STAT_HEIGHT])

        # Skip touches right on the outer border (scanner edge / paper edge)
        if x <= 4 or y <= 4 or (x + bw) >= (w - 4) or (y + bh) >= (h - 4):
            continue

        aspect = max(bw, bh) / max(min(bw, bh), 1)
        if aspect > 10.0:
            continue

        # Work on local ROI for speed & low RAM
        pad = 12
        y0, y1 = max(0, y - pad), min(h, y + bh + pad)
        x0, x1 = max(0, x - pad), min(w, x + bw + pad)

        comp_roi = (labels[y0:y1, x0:x1] == idx).astype(np.uint8)
        # Must be near text content
        if float(near_text[y0:y1, x0:x1][comp_roi > 0].mean()) < 0.25:
            continue

        inner = cv2.erode(comp_roi, erode_kernel)
        if inner.sum() < 25:
            inner = comp_roi

        outer_ring = cv2.dilate(comp_roi, ring_kernel) - comp_roi
        # Exclude dark text pixels from outer ring when measuring surrounding paper L*
        ring_paper = (outer_ring > 0) & (text_mask[y0:y1, x0:x1] == 0)
        if ring_paper.sum() < 30:
            continue

        l_roi = l_ch[y0:y1, x0:x1].astype(np.float32)
        lap_roi = lap_abs[y0:y1, x0:x1]

        inner_l = float(np.median(l_roi[inner > 0]))
        ring_l = float(np.median(l_roi[ring_paper]))
        delta_l = inner_l - ring_l

        inner_tex = float(np.median(lap_roi[inner > 0]))
        ring_tex = float(np.median(lap_roi[ring_paper]))
        smooth_ratio = inner_tex / max(ring_tex, 0.5)

        # Strong tip-ex signature: noticeably brighter than surrounding paper AND smooth interior
        if delta_l >= 9.0 and smooth_ratio <= 0.85:
            patches.append({
                "area_pct": round((area / total_px) * 100.0, 3),
                "delta_l": round(delta_l, 2),
                "smooth_ratio": round(smooth_ratio, 3),
                "bbox": {"x1": x, "y1": y, "x2": x + bw, "y2": y + bh},
            })

    patches.sort(key=lambda p: p["delta_l"], reverse=True)
    max_delta_l = patches[0]["delta_l"] if patches else 0.0
    total_area_pct = round(sum(p["area_pct"] for p in patches), 3)
    suspected = bool(len(patches) >= 1 and (max_delta_l >= 11.5 or len(patches) >= 2))

    return {
        "tipex_suspected": suspected,
        "tipex_patch_count": len(patches),
        "tipex_area_pct": total_area_pct,
        "tipex_max_contrast_l": round(max_delta_l, 2),
        "tipex_patches": patches[:5],
    }


def _detect_ink_anomalies(lab, hsv, gray, text_mask, is_monochrome):
    """
    Detect localized ink color differences (e.g. blue/black pen overwriting printed text)
    and stroke luminance/density outliers (e.g. darker fresh ink overwriting faded print/photocopy).
    """
    h, w = gray.shape[:2]
    total_px = float(h * w)

    # Group nearby characters into word/field blobs
    k_word = cv2.getStructuringElement(cv2.MORPH_RECT, (9, 3))
    word_mask = cv2.dilate(text_mask, k_word)
    n_labels, labels, stats, _ = cv2.connectedComponentsWithStats(word_mask, connectivity=8)

    l_ch, a_ch, b_ch = cv2.split(lab)
    s_ch = hsv[:, :, 1]

    word_samples = []
    min_word_px = max(20, int(total_px * 0.00003))
    max_word_px = int(total_px * 0.025)  # exclude huge photo/logo/border blocks

    for idx in range(1, n_labels):
        area = int(stats[idx, cv2.CC_STAT_AREA])
        if area < min_word_px or area > max_word_px:
            continue
        x = int(stats[idx, cv2.CC_STAT_LEFT])
        y = int(stats[idx, cv2.CC_STAT_TOP])
        bw = int(stats[idx, cv2.CC_STAT_WIDTH])
        bh = int(stats[idx, cv2.CC_STAT_HEIGHT])
        if bh > int(h * 0.12) or bw > int(w * 0.45):
            continue

        roi_text = (labels[y:y + bh, x:x + bw] == idx) & (text_mask[y:y + bh, x:x + bw] > 0)
        n_ink = int(roi_text.sum())
        if n_ink < 15:
            continue

        l_med = float(np.median(l_ch[y:y + bh, x:x + bw][roi_text]))
        a_med = float(np.median(a_ch[y:y + bh, x:x + bw][roi_text]))
        b_med = float(np.median(b_ch[y:y + bh, x:x + bw][roi_text]))
        s_med = float(np.median(s_ch[y:y + bh, x:x + bw][roi_text]))

        # Ignore bright red/purple rubber stamps (high saturation + warm hue) when evaluating text ink
        if not is_monochrome and s_med > 125 and (a_med > 152 or b_med < 95):
            continue

        word_samples.append({
            "l": l_med,
            "a": a_med,
            "b": b_med,
            "s": s_med,
            "n_ink": n_ink,
            "bbox": {"x1": x, "y1": y, "x2": x + bw, "y2": y + bh},
        })

    if len(word_samples) < 8:
        return {
            "ink_anomaly_suspected": False,
            "ink_color_mismatch": False,
            "ink_density_mismatch": False,
            "ink_color_delta_e_max": 0.0,
            "ink_color_outlier_words": 0,
            "ink_density_outlier_words": 0,
            "word_clusters_analyzed": len(word_samples),
        }

    ls = np.array([ws["l"] for ws in word_samples], dtype=np.float32)
    aa = np.array([ws["a"] for ws in word_samples], dtype=np.float32)
    bb = np.array([ws["b"] for ws in word_samples], dtype=np.float32)

    med_l, mad_l = float(np.median(ls)), float(np.median(np.abs(ls - np.median(ls))))
    med_a, med_b = float(np.median(aa)), float(np.median(bb))

    # Chromaticity distance in CIE Lab (a*, b*) from dominant document ink
    delta_ab = np.sqrt((aa - med_a) ** 2 + (bb - med_b) ** 2)
    # Only evaluate chromaticity divergence on non-monochrome documents
    if is_monochrome:
        color_outliers = 0
        max_delta_e = 0.0
    else:
        color_outliers = int(np.sum(delta_ab >= 16.0))
        max_delta_e = float(np.percentile(delta_ab, 98)) if delta_ab.size else 0.0

    # Stroke darkness / density outliers (much darker than median text strokes, e.g. fresh pen over faded print)
    l_threshold = max(24.0, 4.2 * max(mad_l, 3.0))
    darker_outliers = int(np.sum((med_l - ls) >= l_threshold))

    # Require minority cluster (not >35% of words, which would just be bimodal layout/headers)
    total_words = len(word_samples)
    color_ratio = color_outliers / float(total_words)
    density_ratio = darker_outliers / float(total_words)

    color_flagged = bool(not is_monochrome and color_outliers >= 2 and color_ratio <= 0.30 and max_delta_e >= 18.0)
    density_flagged = bool(darker_outliers >= 2 and density_ratio <= 0.25 and med_l >= 65.0)

    return {
        "ink_anomaly_suspected": bool(color_flagged or density_flagged),
        "ink_color_mismatch": color_flagged,
        "ink_density_mismatch": density_flagged,
        "ink_color_delta_e_max": round(max_delta_e, 2),
        "ink_color_outlier_words": color_outliers,
        "ink_density_outlier_words": darker_outliers,
        "word_clusters_analyzed": total_words,
    }


def analyze_ink_tipex(image_path, max_px=1200):
    """
    Entry point for lightweight OpenCV CIE Lab/HSV Tip-Ex & Ink-Overwrite analysis.
    """
    try:
        bgr = cv2.imread(str(image_path), cv2.IMREAD_COLOR)
        if bgr is None:
            return {"status": "error", "error": "Failed to decode image", "flagged": False}

        h, w = bgr.shape[:2]
        if min(h, w) < 120:
            return {"status": "insufficient_data", "flagged": False}

        if max_px and max(h, w) > max_px:
            scale = max_px / float(max(h, w))
            bgr = cv2.resize(
                bgr,
                (max(1, int(round(w * scale))), max(1, int(round(h * scale)))),
                interpolation=cv2.INTER_AREA,
            )

        lab = cv2.cvtColor(bgr, cv2.COLOR_BGR2LAB)
        hsv = cv2.cvtColor(bgr, cv2.COLOR_BGR2HSV)
        gray = cv2.cvtColor(bgr, cv2.COLOR_BGR2GRAY)

        # Global saturation check to avoid false chroma flags on B&W photocopies
        p90_sat = float(np.percentile(hsv[::2, ::2, 1], 90))
        is_monochrome = p90_sat < 22.0

        # Extract dark text/stroke foreground using adaptive thresholding
        text_mask = cv2.adaptiveThreshold(
            gray, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C, cv2.THRESH_BINARY_INV, 25, 15
        )
        # Keep only genuinely dark strokes (ignore faint shadows)
        text_mask = ((text_mask > 0) & (gray < 160)).astype(np.uint8)

        tipex = _detect_tipex_patches(bgr, lab, hsv, gray, text_mask)
        ink = _detect_ink_anomalies(lab, hsv, gray, text_mask, is_monochrome)

        flagged = bool(tipex["tipex_suspected"] or ink["ink_anomaly_suspected"])
        findings = []
        if tipex["tipex_suspected"]:
            findings.append(
                f"Terdeteksi {tipex['tipex_patch_count']} bercak putih rata menyerupai tip-ex/selotip koreksi "
                f"(area {tipex['tipex_area_pct']:.2f}%, kontras L* +{tipex['tipex_max_contrast_l']:.1f})."
            )
        if ink.get("ink_color_mismatch"):
            findings.append(
                f"Terdeteksi {ink['ink_color_outlier_words']} klaster kata dengan warna tinta berbeda "
                f"(deltaE Lab maks {ink['ink_color_delta_e_max']:.1f})."
            )
        if ink.get("ink_density_mismatch"):
            findings.append(
                f"Terdeteksi {ink['ink_density_outlier_words']} klaster goresan tinta jauh lebih pekat/gelap "
                "dibanding teks utama dokumen (indikasi timpa tulisan tangan/bolpoin)."
            )

        return {
            "status": "ok",
            "is_monochrome": is_monochrome,
            "flagged": flagged,
            "findings": findings,
            **tipex,
            **ink,
        }
    except Exception as e:
        return {"status": "error", "error": str(e), "flagged": False}
