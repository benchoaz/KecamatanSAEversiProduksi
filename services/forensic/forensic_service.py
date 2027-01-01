"""
Lightweight Document Forensics Microservice (FastAPI + OpenCV headless + NumPy + pyzbar + pyHanko).
Designed for CPU-only 4 GB RAM VPS (mem_limit 512 MB, zero deep learning frameworks).

Endpoints:
- GET  /health
- POST /analyze              (JSON: {"image_base64": "...", "return_ela_base64": true})
- POST /verify-pdf-signature (JSON: {"pdf_base64": "..."})
"""

from __future__ import annotations

import base64
import hmac
import io
import json
import os
import re
import subprocess
import sys
import tempfile
import threading
from collections import Counter
from pathlib import Path
from typing import Any, Dict, List, Optional
from urllib.parse import urlparse

import cv2
import numpy as np
from fastapi import FastAPI, Header, HTTPException, Request
from fastapi.responses import JSONResponse
from pydantic import BaseModel

try:
    from pyzbar.pyzbar import decode as zbar_decode
    from pyzbar.pyzbar import ZBarSymbol

    HAS_ZBAR = True
except Exception:
    HAS_ZBAR = False

try:
    from pyhanko.pdf_utils.reader import PdfFileReader
    from pyhanko.sign.validation import validate_pdf_signature
    from pyhanko_certvalidator import ValidationContext
    from asn1crypto import pem as asn1_pem
    from asn1crypto import x509 as asn1_x509

    HAS_PYHANKO = True
except Exception:
    HAS_PYHANKO = False

_ENABLE_DOCS = os.getenv("FORENSIC_ENABLE_DOCS", "false").lower() == "true"
app = FastAPI(
    title="BesukSAE Document Forensics",
    version="1.1.0",
    docs_url="/docs" if _ENABLE_DOCS else None,
    redoc_url="/redoc" if _ENABLE_DOCS else None,
    openapi_url="/openapi.json" if _ENABLE_DOCS else None,
)

MAX_REQUEST_BODY_BYTES = 18 * 1024 * 1024  # 18 MB raw JSON body cap
_ANALYZE_SEMAPHORE = threading.BoundedSemaphore(1)
_FORENSIC_API_TOKEN = os.getenv("FORENSIC_API_TOKEN", "").strip()
_REQUIRE_API_TOKEN = os.getenv("FORENSIC_REQUIRE_TOKEN", "false").lower() == "true"
_BSRE_CA_BUNDLE_PATH = os.getenv("BSRE_CA_BUNDLE_PATH", "").strip()


def _verify_forensic_token(x_forensic_token: Optional[str]) -> None:
    if _FORENSIC_API_TOKEN:
        if not x_forensic_token or not hmac.compare_digest(x_forensic_token, _FORENSIC_API_TOKEN):
            raise HTTPException(status_code=401, detail="Unauthorized forensic request")
    elif _REQUIRE_API_TOKEN:
        raise HTTPException(status_code=503, detail="Forensic API token is required but not configured")
_TOOLKIT_CLI_PATH = Path(__file__).resolve().parent / "toolkit_cli.py"
_TOOLKIT_CLI_TIMEOUT_SEC = int(os.getenv("FORENSIC_TOOLKIT_TIMEOUT", "10"))
_TOOLKIT_MAX_DIM = int(os.getenv("FORENSIC_TOOLKIT_MAX_DIM", "1200"))


def _load_ca_bundle() -> tuple[List[Any], List[Any]]:
    if not HAS_PYHANKO or not _BSRE_CA_BUNDLE_PATH or not os.path.isfile(_BSRE_CA_BUNDLE_PATH):
        return [], []
    roots: List[Any] = []
    intermediates: List[Any] = []
    try:
        with open(_BSRE_CA_BUNDLE_PATH, "rb") as fh:
            raw = fh.read()
        certs: List[Any] = []
        if asn1_pem.detect(raw):
            for _type_name, _headers, der_bytes in asn1_pem.unarmor(raw, multiple=True):
                certs.append(asn1_x509.Certificate.load(der_bytes))
        else:
            certs.append(asn1_x509.Certificate.load(raw))
        for cert in certs:
            if cert.subject.dump() == cert.issuer.dump():
                roots.append(cert)
            else:
                intermediates.append(cert)
    except Exception:
        return [], []
    return roots, intermediates


_TRUST_ROOTS, _INTERMEDIATE_CERTS = _load_ca_bundle()


@app.middleware("http")
async def limit_request_body_size(request: Request, call_next):
    content_length = request.headers.get("content-length")
    if content_length:
        try:
            if int(content_length) > MAX_REQUEST_BODY_BYTES:
                return JSONResponse(status_code=413, content={"detail": "Request payload exceeds 18 MB safety limit"})
        except ValueError:
            return JSONResponse(status_code=400, content={"detail": "Invalid Content-Length header"})
    return await call_next(request)

MAX_DIMENSION = 1800
MAX_DECODED_BYTES = 12 * 1024 * 1024  # 12 MB cap
MAX_BASE64_CHARS = int(MAX_DECODED_BYTES * 1.4) + 128
MAX_PIXELS = 25_000_000  # 25 MP decompression-bomb guard
OFFICIAL_QR_DOMAINS = (
    "dukcapil.kemendagri.go.id",
    "tte.kominfo.go.id",
    "bsre.bssn.go.id",
    "disdukcapil.probolinggokab.go.id",
    "kemdikbud.go.id",
    "kemdiktisaintek.go.id",
    "kemenag.go.id",
)


class AnalyzeRequest(BaseModel):
    image_base64: str
    return_ela_base64: bool = True
    source_mime: Optional[str] = None


class VerifyPdfRequest(BaseModel):
    pdf_base64: str


def _decode_request_bytes(req: AnalyzeRequest) -> bytes:
    b64 = req.image_base64.split(",", 1)[-1].strip()
    if not b64:
        raise HTTPException(status_code=400, detail="Empty image_base64 payload")
    if len(b64) > MAX_BASE64_CHARS:
        raise HTTPException(status_code=413, detail="Image payload exceeds 12 MB limit")

    try:
        raw = base64.b64decode(b64, validate=True)
    except Exception:
        raise HTTPException(status_code=400, detail="Invalid base64 image payload")

    if not raw:
        raise HTTPException(status_code=400, detail="Empty image binary")
    if len(raw) > MAX_DECODED_BYTES:
        raise HTTPException(status_code=413, detail="Decoded image exceeds 12 MB limit")
    return raw


def _load_image_from_bytes(raw: bytes) -> np.ndarray:
    arr = np.frombuffer(raw, dtype=np.uint8)
    img = cv2.imdecode(arr, cv2.IMREAD_COLOR)
    if img is None:
        raise HTTPException(status_code=400, detail="Unable to decode image binary")

    h, w = img.shape[:2]
    if (h * w) > MAX_PIXELS:
        raise HTTPException(status_code=413, detail="Image resolution exceeds 25 MP safety limit")

    return img


def _run_toolkit_cli(raw_bytes: bytes, source_mime: str, mode_fisik: bool) -> Dict[str, Any]:
    """
    Run lightweight headless `toolkit_cli.py` in a bounded subprocess so memory
    is returned cleanly to the OS on completion (critical for 4 GB RAM VPS).
    """
    if not _TOOLKIT_CLI_PATH.is_file():
        return {"available": False, "error": "toolkit_cli.py not found"}

    mime_lower = (source_mime or "").lower()
    if "png" in mime_lower:
        suffix = ".png"
    elif "webp" in mime_lower:
        suffix = ".webp"
    else:
        suffix = ".jpg"

    tmp_path = None
    try:
        with tempfile.NamedTemporaryFile(prefix="bsae_fk_", suffix=suffix, delete=False) as tf:
            tf.write(raw_bytes)
            tmp_path = tf.name

        cmd = [
            sys.executable,
            str(_TOOLKIT_CLI_PATH),
            tmp_path,
            "--source-mime",
            source_mime or "image/jpeg",
            "--max-dim",
            str(_TOOLKIT_MAX_DIM),
        ]
        if mode_fisik:
            cmd.append("--mode-fisik")

        proc = subprocess.run(
            cmd,
            capture_output=True,
            text=True,
            timeout=_TOOLKIT_CLI_TIMEOUT_SEC,
            check=False,
        )
        stdout = (proc.stdout or "").strip()
        if not stdout:
            return {
                "available": False,
                "error": f"toolkit_cli empty output (rc={proc.returncode}): {(proc.stderr or '')[:200]}",
            }
        data = json.loads(stdout)
        if not isinstance(data, dict):
            return {"available": False, "error": "toolkit_cli returned non-object JSON"}
        return data
    except subprocess.TimeoutExpired:
        return {"available": False, "timed_out": True, "error": f"toolkit_cli timeout after {_TOOLKIT_CLI_TIMEOUT_SEC}s"}
    except Exception as exc:
        return {"available": False, "error": str(exc)[:200]}
    finally:
        if tmp_path:
            try:
                os.unlink(tmp_path)
            except OSError:
                pass


def _load_image(req: AnalyzeRequest) -> np.ndarray:
    return _load_image_from_bytes(_decode_request_bytes(req))


def _resize_cap(img: np.ndarray, max_dim: int = MAX_DIMENSION) -> np.ndarray:
    h, w = img.shape[:2]
    longest = max(h, w)
    if longest <= max_dim:
        return img
    scale = max_dim / float(longest)
    return cv2.resize(img, (max(1, int(w * scale)), max(1, int(h * scale))), interpolation=cv2.INTER_AREA)


def _detect_physical_mode(img: np.ndarray) -> Dict[str, Any]:
    hsv = cv2.cvtColor(img, cv2.COLOR_BGR2HSV)
    sat = hsv[:, :, 1].astype(np.float32)
    val = hsv[:, :, 2].astype(np.float32)

    mean_sat = float(np.mean(sat))
    p90_sat = float(np.percentile(sat, 90))
    p98_sat = float(np.percentile(sat, 98))
    color_pixel_ratio = float(np.mean(sat > 35.0))

    # Exclude bright white paper background so official white-paper color docs
    # (KK, Akta, Surat with blue/red stamp/logo) are not misclassified as photocopy.
    non_white_mask = (val < 215.0) | (sat > 25.0)
    if np.any(non_white_mask):
        nw_sat = sat[non_white_mask]
        nw_p95_sat = float(np.percentile(nw_sat, 95))
        nw_color_ratio = float(np.mean(nw_sat > 40.0))
    else:
        nw_p95_sat = p90_sat
        nw_color_ratio = color_pixel_ratio

    # Photocopies / B&W scans have near-zero colored ink even on non-white regions
    is_photocopy = (
        color_pixel_ratio < 0.008
        and nw_color_ratio < 0.025
        and p98_sat < 42.0
        and nw_p95_sat < 35.0
    )
    mode = "fotokopi" if is_photocopy else "berwarna"

    return {
        "mode_fisik": mode,
        "mean_saturation": round(mean_sat, 2),
        "p90_saturation": round(p90_sat, 2),
        "p98_saturation": round(p98_sat, 2),
        "non_white_p95_saturation": round(nw_p95_sat, 2),
        "color_pixel_ratio": round(color_pixel_ratio, 4),
        "non_white_color_ratio": round(nw_color_ratio, 4),
    }


def _analyze_color_ela(img: np.ndarray, return_b64: bool) -> Dict[str, Any]:
    """Error Level Analysis (ELA) + block-level JPEG noise variance for color documents."""
    ok, enc = cv2.imencode(".jpg", img, [int(cv2.IMWRITE_JPEG_QUALITY), 90])
    if not ok:
        return {"ela_score": 0.0, "noise_variance_ratio": 0.0, "suspicious_regions": 0, "ela_heatmap_base64": None}

    resaved = cv2.imdecode(enc, cv2.IMREAD_COLOR)
    if resaved is None:
        return {"ela_score": 0.0, "noise_variance_ratio": 0.0, "suspicious_regions": 0, "ela_heatmap_base64": None}
    diff = cv2.absdiff(img, resaved).astype(np.float32)

    # Measure raw error energy before visual amplification
    diff_gray = np.mean(diff, axis=2)
    mean_err = float(np.mean(diff_gray))
    std_err = float(np.std(diff_gray))
    p99_err = float(np.percentile(diff_gray, 99))

    # Divide into 8x8 coarse grid to spot localized high-anomaly pasted regions (photo/signature/NIK)
    h, w = diff_gray.shape[:2]
    gh, gw = max(1, h // 8), max(1, w // 8)
    grid_means: List[float] = []
    for r in range(8):
        for c in range(8):
            patch = diff_gray[r * gh : (r + 1) * gh, c * gw : (c + 1) * gw]
            if patch.size > 0:
                grid_means.append(float(np.mean(patch)))

    global_med = float(np.median(grid_means)) if grid_means else 0.0
    threshold = max(global_med * 2.4, global_med + 4.5)
    suspicious_blocks = sum(1 for v in grid_means if v > threshold)

    # Local Laplacian noise variance across grid
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    lap = np.abs(cv2.Laplacian(gray, cv2.CV_32F))
    lap_vars: List[float] = []
    for r in range(6):
        for c in range(6):
            lh, lw = max(1, h // 6), max(1, w // 6)
            patch = lap[r * lh : (r + 1) * lh, c * lw : (c + 1) * lw]
            if patch.size > 0:
                lap_vars.append(float(np.var(patch)))
    noise_ratio = 0.0
    if lap_vars:
        med_var = max(1.0, float(np.median(lap_vars)))
        noise_ratio = round(float(np.max(lap_vars) / med_var), 2)

    # Normalize anomaly score into 0.0 - 1.0 (conservative to avoid false alarms on crisp scans)
    block_factor = min(1.0, suspicious_blocks / 12.0)
    spike_factor = min(1.0, max(0.0, (p99_err - (mean_err + 2.5 * std_err)) / 18.0))
    noise_factor = min(1.0, max(0.0, (noise_ratio - 4.0) / 10.0))
    ela_score = round(min(1.0, 0.50 * block_factor + 0.30 * spike_factor + 0.20 * noise_factor), 3)

    heatmap_b64: Optional[str] = None
    if return_b64:
        amplified = np.clip(diff_gray * 12.0, 0, 255).astype(np.uint8)
        heatmap = cv2.applyColorMap(amplified, cv2.COLORMAP_JET)
        # Keep heatmap compact for Cloud AI upload (max 1024px)
        hm_small = _resize_cap(heatmap, 1024)
        ok_hm, hm_enc = cv2.imencode(".jpg", hm_small, [int(cv2.IMWRITE_JPEG_QUALITY), 82])
        if ok_hm:
            heatmap_b64 = base64.b64encode(hm_enc.tobytes()).decode("ascii")

    return {
        "ela_score": ela_score,
        "mean_error": round(mean_err, 3),
        "p99_error": round(p99_err, 3),
        "noise_variance_ratio": noise_ratio,
        "suspicious_regions": suspicious_blocks,
        "ela_heatmap_base64": heatmap_b64,
    }


def _analyze_photocopy_tampering(img: np.ndarray) -> Dict[str, Any]:
    """
    Anti-Photocopy Edit Attack:
    Detects mismatched edge sharpness (fresh printed overlay vs degraded photocopy text)
    and rectangular paste-up shadow borders.
    """
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    h, w = gray.shape[:2]

    # 1. Edge sharpness variance across text-bearing tiles
    lap = cv2.Laplacian(gray, cv2.CV_64F)
    rows, cols = 6, 8
    th, tw = max(1, h // rows), max(1, w // cols)
    sharpness_tiles: List[float] = []
    for r in range(rows):
        for c in range(cols):
            patch = gray[r * th : (r + 1) * th, c * tw : (c + 1) * tw]
            lap_patch = lap[r * th : (r + 1) * th, c * tw : (c + 1) * tw]
            if patch.size == 0:
                continue
            # Only consider patches that contain ink/text strokes (avoid flat white margins)
            dark_ratio = float(np.mean(patch < 150))
            if 0.02 < dark_ratio < 0.65:
                sharpness_tiles.append(float(np.var(lap_patch)))

    sharpness_ratio = 1.0
    if len(sharpness_tiles) >= 4:
        med_s = max(1.0, float(np.median(sharpness_tiles)))
        p95_s = float(np.percentile(sharpness_tiles, 95))
        sharpness_ratio = round(p95_s / med_s, 2)

    # 2. Detect paste-up shadow rectangles (thin straight gray boxes around pasted text/signature)
    edges = cv2.Canny(gray, 50, 150)
    contours, _ = cv2.findContours(edges, cv2.RETR_LIST, cv2.CHAIN_APPROX_SIMPLE)
    img_area = float(h * w)
    paste_boxes = 0
    for cnt in contours:
        area = cv2.contourArea(cnt)
        if area < img_area * 0.002 or area > img_area * 0.35:
            continue
        peri = cv2.arcLength(cnt, True)
        if peri <= 0:
            continue
        approx = cv2.approxPolyDP(cnt, 0.03 * peri, True)
        if len(approx) == 4:
            _, _, bw, bh = cv2.boundingRect(approx)
            if bw > 25 and bh > 12 and 0.12 <= (bh / float(bw)) <= 4.0:
                paste_boxes += 1

    # 3. Toner scatter / local background darkness anomaly
    blur_bg = cv2.GaussianBlur(gray, (31, 31), 0)
    bg_diff = np.abs(gray.astype(np.float32) - blur_bg.astype(np.float32))
    high_scatter_ratio = float(np.mean((bg_diff > 12.0) & (gray > 160)))

    sharp_factor = min(1.0, max(0.0, (sharpness_ratio - 2.6) / 6.0))
    box_factor = min(1.0, paste_boxes / 6.0)
    scatter_factor = min(1.0, max(0.0, (high_scatter_ratio - 0.06) / 0.18))
    tamper_score = round(min(1.0, 0.45 * sharp_factor + 0.35 * box_factor + 0.20 * scatter_factor), 3)

    return {
        "photocopy_tamper_score": tamper_score,
        "edge_sharpness_ratio": sharpness_ratio,
        "suspicious_paste_boxes": paste_boxes,
        "toner_scatter_ratio": round(high_scatter_ratio, 4),
    }


def _decode_qr_single(img: np.ndarray) -> List[str]:
    results: List[str] = []
    if HAS_ZBAR:
        try:
            decoded = zbar_decode(img, symbols=[ZBarSymbol.QRCODE])
            for obj in decoded:
                txt = obj.data.decode("utf-8", errors="ignore").strip()
                if txt and txt not in results:
                    results.append(txt)
        except Exception:
            pass

    if not results:
        try:
            detector = cv2.QRCodeDetector()
            ok, decoded_info, _, _ = detector.detectAndDecodeMulti(img)
            if ok and decoded_info:
                for txt in decoded_info:
                    t = (txt or "").strip()
                    if t and t not in results:
                        results.append(t)
            else:
                txt, _, _ = detector.detectAndDecode(img)
                if txt and txt.strip():
                    results.append(txt.strip())
        except Exception:
            pass

    return results


def _detect_qr_tte(img: np.ndarray) -> Dict[str, Any]:
    """
    Multi-pass QR TTE BSrE detector:
    - Pass 1: Direct pyzbar -> cv2.QRCodeDetector
    - Pass 2: Grayscale + CLAHE + Adaptive Threshold + 2x upscale on full image & bottom/right corners
    - Pass 3: Detect square QR-like finder contour when decoding fails (anti false-positive for old KTP/KK)
    """
    decoded = _decode_qr_single(img)
    pass_used = 1 if decoded else 0

    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    h, w = gray.shape[:2]

    if not decoded:
        clahe = cv2.createCLAHE(clipLimit=2.2, tileGridSize=(8, 8))
        enhanced = clahe.apply(gray)
        adaptive = cv2.adaptiveThreshold(
            enhanced, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C, cv2.THRESH_BINARY, 31, 9
        )

        # Full image enhanced & thresholded
        decoded = _decode_qr_single(enhanced) or _decode_qr_single(adaptive)
        if decoded:
            pass_used = 2

        # Corner crops (typical BSrE QR placement on Indonesian KK / Akta)
        if not decoded:
            crops = [
                enhanced[int(h * 0.55) : h, int(w * 0.55) : w],  # bottom-right
                enhanced[0 : int(h * 0.45), int(w * 0.55) : w],  # top-right
                adaptive[int(h * 0.55) : h, int(w * 0.55) : w],
                adaptive[int(h * 0.55) : h, 0 : int(w * 0.45)],  # bottom-left
            ]
            for crop in crops:
                if crop.size == 0:
                    continue
                up = cv2.resize(crop, None, fx=2.0, fy=2.0, interpolation=cv2.INTER_CUBIC)
                decoded = _decode_qr_single(up)
                if decoded:
                    pass_used = 2
                    break

    # Validate official government TTE domains
    qr_entries: List[Dict[str, Any]] = []
    any_official = False
    for raw_val in decoded:
        is_url = bool(re.match(r"^https?://", raw_val, flags=re.IGNORECASE))
        domain = ""
        is_official = False
        if is_url:
            try:
                parsed = urlparse(raw_val)
                scheme = (parsed.scheme or "").lower()
                domain = (parsed.hostname or "").lower()
                # Require HTTPS for official government TTE verification links
                is_official = scheme == "https" and any(
                    domain == d or domain.endswith("." + d) for d in OFFICIAL_QR_DOMAINS
                )
            except Exception:
                pass
        if is_official:
            any_official = True
        qr_entries.append(
            {
                "raw": raw_val[:400],
                "is_url": is_url,
                "domain": domain,
                "is_official_domain": is_official,
            }
        )

    # Pass 3: Heuristic detection of QR finder pattern when QR failed to decode
    blurry_qr_suspected = False
    if not decoded:
        try:
            thresh = cv2.adaptiveThreshold(gray, 255, cv2.ADAPTIVE_THRESH_MEAN_C, cv2.THRESH_BINARY_INV, 21, 7)
            contours, hierarchy = cv2.findContours(thresh, cv2.RETR_TREE, cv2.CHAIN_APPROX_SIMPLE)
            nested_squares = 0
            if hierarchy is not None and len(hierarchy) > 0:
                hier = hierarchy[0]
                img_area = float(h * w)
                for idx, cnt in enumerate(contours):
                    area = cv2.contourArea(cnt)
                    if area < img_area * 0.00015 or area > img_area * 0.05:
                        continue
                    _, _, bw, bh = cv2.boundingRect(cnt)
                    ratio = bw / float(max(1, bh))
                    if 0.78 <= ratio <= 1.28:
                        # Count contour nesting depth (QR finder patterns have >= 2 nested children)
                        depth = 0
                        child = hier[idx][2]
                        while child != -1 and depth < 4:
                            depth += 1
                            child = hier[child][2]
                        if depth >= 2:
                            nested_squares += 1
            blurry_qr_suspected = nested_squares >= 2
        except Exception:
            pass

    if decoded:
        status = "valid_official" if any_official else "decoded_non_official"
    elif blurry_qr_suspected:
        status = "qr_blurry_unreadable"
    else:
        status = "not_detected"

    return {
        "engine": "pyzbar+opencv" if HAS_ZBAR else "opencv_only",
        "qr_status": status,
        "pass_used": pass_used,
        "qr_count": len(qr_entries),
        "has_official_domain": any_official,
        "blurry_qr_suspected": blurry_qr_suspected,
        "codes": qr_entries,
    }


def _analyze_copy_move(img: np.ndarray) -> Dict[str, Any]:
    """
    Lightweight OpenCV ORB Copy-Move (clone region) detection.
    Clusters spatial displacement vectors (dx, dy) between distant matching keypoints
    to avoid false positives from repetitive text characters or clean borders.
    """
    try:
        work = _resize_cap(img, 1600)
        gray = cv2.cvtColor(work, cv2.COLOR_BGR2GRAY)
        h, w = gray.shape[:2]

        orb = cv2.ORB_create(nfeatures=2000, scaleFactor=1.2, nlevels=8)
        keypoints, descriptors = orb.detectAndCompute(gray, None)
        if descriptors is None or len(keypoints) < 20:
            return {
                "copy_move_score": 0.0,
                "copy_move_matches": 0,
                "copy_move_clusters": 0,
                "copy_move_best_cluster": 0,
                "copy_move_suspected": False,
            }

        matcher = cv2.BFMatcher(cv2.NORM_HAMMING)
        raw_matches = matcher.knnMatch(descriptors, descriptors, k=4)

        min_spatial_dist = max(40.0, 0.06 * float(min(h, w)))
        bin_size = max(12.0, 0.015 * float(max(h, w)))
        vector_bins: Counter[tuple[int, int]] = Counter()
        kept_pairs = 0

        for neighbors in raw_matches:
            if not neighbors:
                continue
            q_idx = neighbors[0].queryIdx
            qx, qy = keypoints[q_idx].pt
            for m in neighbors[1:]:
                if m.trainIdx == q_idx:
                    continue
                if m.distance > 32:
                    continue
                tx, ty = keypoints[m.trainIdx].pt
                dx = tx - qx
                dy = ty - qy
                dist = (dx * dx + dy * dy) ** 0.5
                if dist < min_spatial_dist:
                    continue
                # Canonicalize direction so (A->B) and (B->A) fold into the same cluster
                if dx < 0 or (dx == 0 and dy < 0):
                    dx, dy = -dx, -dy
                bx = int(round(dx / bin_size))
                by = int(round(dy / bin_size))
                vector_bins[(bx, by)] += 1
                kept_pairs += 1
                break

        strong_clusters = [cnt for cnt in vector_bins.values() if cnt >= 6]
        best_cluster = max(vector_bins.values()) if vector_bins else 0
        # Require at least 8 matching keypoints sharing the exact same translation vector
        suspected = best_cluster >= 8
        score = round(min(1.0, max(0.0, (best_cluster - 5) / 15.0)), 3) if best_cluster >= 6 else 0.0

        return {
            "copy_move_score": score,
            "copy_move_matches": kept_pairs,
            "copy_move_clusters": len(strong_clusters),
            "copy_move_best_cluster": int(best_cluster),
            "copy_move_suspected": suspected,
        }
    except Exception:
        return {
            "copy_move_score": 0.0,
            "copy_move_matches": 0,
            "copy_move_clusters": 0,
            "copy_move_best_cluster": 0,
            "copy_move_suspected": False,
        }


def _verify_pdf_signatures(raw_pdf: bytes) -> Dict[str, Any]:
    if not HAS_PYHANKO:
        return {
            "checked": False,
            "engine": "pyhanko_unavailable",
            "has_signature": False,
            "signature_count": 0,
            "intact": None,
            "modified_after_signing": False,
            "trust_chain_verified": False,
            "validation_mode": "unavailable",
            "signers": [],
            "signing_time": None,
            "summary": "Modul pyHanko belum tersedia di layanan forensik lokal.",
            "errors": ["pyhanko_not_installed"],
        }

    errors: List[str] = []
    try:
        reader = PdfFileReader(io.BytesIO(raw_pdf), strict=False)
        embedded_sigs = list(reader.embedded_signatures)
    except Exception as exc:
        return {
            "checked": False,
            "engine": "pyhanko",
            "has_signature": False,
            "signature_count": 0,
            "intact": None,
            "modified_after_signing": False,
            "trust_chain_verified": False,
            "validation_mode": "pyhanko_offline",
            "signers": [],
            "signing_time": None,
            "summary": "Gagal membaca struktur tanda tangan PDF dengan pyHanko.",
            "errors": [str(exc)[:200]],
        }

    if not embedded_sigs:
        return {
            "checked": True,
            "engine": "pyhanko",
            "has_signature": False,
            "signature_count": 0,
            "intact": None,
            "modified_after_signing": False,
            "trust_chain_verified": False,
            "validation_mode": "pyhanko_offline_with_ca" if _TRUST_ROOTS else "pyhanko_offline_no_ca",
            "signers": [],
            "signing_time": None,
            "summary": "Tidak ditemukan tanda tangan digital kriptografis (PAdES/CMS) pada file PDF.",
            "errors": [],
        }

    vc_kwargs: Dict[str, Any] = {"allow_fetching": False}
    if _TRUST_ROOTS:
        vc_kwargs["trust_roots"] = _TRUST_ROOTS
    else:
        vc_kwargs["trust_roots"] = []
    if _INTERMEDIATE_CERTS:
        vc_kwargs["other_certs"] = _INTERMEDIATE_CERTS

    all_intact = True
    any_modified = False
    all_trusted = True
    signers: List[str] = []
    signing_time: Optional[str] = None
    details: List[Dict[str, Any]] = []

    for sig in embedded_sigs:
        signer_name = ""
        try:
            vc = ValidationContext(**vc_kwargs)
            status = validate_pdf_signature(sig, vc)

            is_intact = bool(getattr(status, "intact", False))
            is_valid = bool(getattr(status, "valid", False))
            is_trusted = bool(getattr(status, "trusted", False))
            docmdp_ok = getattr(status, "docmdp_ok", None)
            coverage_obj = getattr(status, "coverage", None)
            coverage_str = str(coverage_obj) if coverage_obj is not None else None

            if not is_intact or docmdp_ok is False:
                all_intact = False
                any_modified = True
            if not is_trusted:
                all_trusted = False

            signing_cert = getattr(status, "signing_cert", None)
            if signing_cert is not None:
                try:
                    signer_name = str(signing_cert.subject.human_friendly)[:160]
                except Exception:
                    signer_name = ""
            if not signer_name:
                try:
                    raw_name = sig.sig_object.get("/Name")
                    if raw_name:
                        signer_name = str(raw_name)[:160]
                except Exception:
                    pass
            if signer_name and signer_name not in signers:
                signers.append(signer_name)

            rep_dt = getattr(status, "signer_reported_dt", None)
            if rep_dt is not None and signing_time is None:
                signing_time = rep_dt.isoformat()

            details.append(
                {
                    "field_name": str(getattr(sig, "field_name", "")),
                    "signer": signer_name or None,
                    "intact": is_intact,
                    "valid_crypto": is_valid,
                    "trusted": is_trusted,
                    "docmdp_ok": docmdp_ok,
                    "coverage": coverage_str,
                    "signing_time": rep_dt.isoformat() if rep_dt is not None else None,
                }
            )
        except Exception as exc:
            all_intact = False
            all_trusted = False
            errors.append(str(exc)[:200])
            details.append(
                {
                    "field_name": str(getattr(sig, "field_name", "")),
                    "signer": signer_name or None,
                    "intact": False,
                    "valid_crypto": False,
                    "trusted": False,
                    "error": str(exc)[:200],
                }
            )

    sig_count = len(embedded_sigs)
    signer_label = ", ".join(signers[:3]) if signers else "Penanda tangan tidak tercantum"
    if any_modified or not all_intact:
        summary = (
            f"Tanda tangan digital PDF ({sig_count}) terdeteksi RUSAK / file dimodifikasi setelah ditandatangani "
            f"({signer_label})."
        )
    elif _TRUST_ROOTS and all_trusted:
        summary = (
            f"Terdeteksi {sig_count} tanda tangan digital PDF utuh & rantai sertifikat X.509 terpercaya ({signer_label})."
        )
    else:
        summary = (
            f"Terdeteksi {sig_count} tanda tangan digital PDF utuh secara kriptografis ({signer_label}), "
            "namun rantai sertifikat X.509 BSrE/Komdigi belum diverifikasi terhadap Root CA lokal."
        )

    return {
        "checked": True,
        "engine": "pyhanko",
        "has_signature": True,
        "signature_count": sig_count,
        "intact": all_intact,
        "modified_after_signing": any_modified,
        "trust_chain_verified": bool(_TRUST_ROOTS and all_trusted),
        "validation_mode": "pyhanko_offline_with_ca" if _TRUST_ROOTS else "pyhanko_offline_no_ca",
        "signers": signers,
        "signing_time": signing_time,
        "summary": summary,
        "details": details,
        "errors": errors,
    }


@app.get("/health")
def health() -> Dict[str, Any]:
    return {
        "status": "ok",
        "service": "forensic-opencv",
        "has_zbar": HAS_ZBAR,
        "has_pyhanko": HAS_PYHANKO,
        "has_bsre_ca_bundle": bool(_TRUST_ROOTS),
        "has_toolkit_cli": _TOOLKIT_CLI_PATH.is_file(),
    }


@app.post("/verify-pdf-signature")
def verify_pdf_signature(
    req: VerifyPdfRequest,
    x_forensic_token: Optional[str] = Header(default=None, alias="X-Forensic-Token"),
) -> Dict[str, Any]:
    _verify_forensic_token(x_forensic_token)

    b64 = req.pdf_base64.split(",", 1)[-1].strip()
    if not b64:
        raise HTTPException(status_code=400, detail="Empty pdf_base64 payload")
    if len(b64) > MAX_BASE64_CHARS:
        raise HTTPException(status_code=413, detail="PDF payload exceeds 12 MB limit")

    try:
        raw = base64.b64decode(b64, validate=True)
    except Exception:
        raise HTTPException(status_code=400, detail="Invalid base64 PDF payload")

    if not raw or not raw.lstrip().startswith(b"%PDF"):
        raise HTTPException(status_code=400, detail="Payload is not a valid PDF document")
    if len(raw) > MAX_DECODED_BYTES:
        raise HTTPException(status_code=413, detail="Decoded PDF exceeds 12 MB limit")

    acquired = _ANALYZE_SEMAPHORE.acquire(timeout=15)
    if not acquired:
        raise HTTPException(status_code=503, detail="Forensic worker busy, please retry")

    try:
        result = _verify_pdf_signatures(raw)
        result["success"] = True
        return result
    finally:
        _ANALYZE_SEMAPHORE.release()


@app.post("/analyze")
def analyze(
    req: AnalyzeRequest,
    x_forensic_token: Optional[str] = Header(default=None, alias="X-Forensic-Token"),
) -> Dict[str, Any]:
    _verify_forensic_token(x_forensic_token)

    acquired = _ANALYZE_SEMAPHORE.acquire(timeout=15)
    if not acquired:
        raise HTTPException(status_code=503, detail="Forensic worker busy, please retry")

    try:
        return _run_analyze(req)
    finally:
        _ANALYZE_SEMAPHORE.release()


def _run_analyze(req: AnalyzeRequest) -> Dict[str, Any]:
    raw_bytes = _decode_request_bytes(req)
    raw_img = _load_image_from_bytes(raw_bytes)
    img = _resize_cap(raw_img, MAX_DIMENSION)
    h, w = img.shape[:2]

    mode_info = _detect_physical_mode(img)
    qr_info = _detect_qr_tte(img)

    source_mime = (req.source_mime or "").strip().lower()
    ela_skipped_reason: Optional[str] = None
    toolkit_result: Dict[str, Any] = {"available": False}

    if source_mime == "application/pdf":
        # Vector PDFs (e.g. SIAK KK/Akta monochrome TTE) should not run JPEG ELA or photocopy box heuristics,
        # because clean table grids trigger false-positive paste boxes.
        ela_skipped_reason = (
            "Analisis piksel/ELA dilewati untuk dokumen PDF digital (bukan foto kamera/scan)."
        )
        forensic = {
            "ela_score": None,
            "ela_skipped": True,
            "ela_skipped_reason": ela_skipped_reason,
            "noise_variance_ratio": 0.0,
            "suspicious_regions": 0,
        }
        anomaly_score = None
        ela_b64 = None
    elif mode_info["mode_fisik"] == "berwarna":
        if source_mime in ("image/png", "image/webp"):
            fmt_label = "PNG lossless" if source_mime == "image/png" else "WebP (kompresi non-JPEG)"
            ela_skipped_reason = (
                f"ELA dilewati karena sumber gambar adalah {fmt_label} (ELA 8x8 DCT hanya relevan untuk JPEG)."
            )
            forensic = {
                "ela_score": None,
                "ela_skipped": True,
                "ela_skipped_reason": ela_skipped_reason,
                "noise_variance_ratio": 0.0,
                "suspicious_regions": 0,
            }
            anomaly_score = None
            ela_b64 = None
        else:
            # Run ELA on unresized JPEG when dimensions are within safe cap to preserve 8x8 DCT grid
            ela_input = raw_img if max(raw_img.shape[:2]) <= 2400 else img
            forensic = _analyze_color_ela(ela_input, req.return_ela_base64)
            anomaly_score = forensic["ela_score"]
            ela_b64 = forensic.pop("ela_heatmap_base64", None)

        # Lightweight ORB Copy-Move (clone region) check for color raster images (JPEG/PNG/WebP)
        forensic.update(_analyze_copy_move(img))

        # Run lightweight headless Forensic-Image-Analysis-Toolkit CLI + OpenCV Lab/HSV Tip-Ex/Ink
        toolkit_result = _run_toolkit_cli(raw_bytes, source_mime, mode_fisik=False)
    else:
        forensic = _analyze_photocopy_tampering(img)
        anomaly_score = forensic["photocopy_tamper_score"]
        ela_b64 = None

        # Run toolkit CLI in photocopy mode (Noise Map + Metadata/C2PA + Tip-Ex/Ink density)
        toolkit_result = _run_toolkit_cli(raw_bytes, source_mime, mode_fisik=True)

    return {
        "success": True,
        "dimensions": {"width": int(w), "height": int(h)},
        "mode": mode_info,
        "qr": qr_info,
        "anomaly_score": anomaly_score,
        "ela_skipped_reason": ela_skipped_reason,
        "metrics": forensic,
        "toolkit": toolkit_result,
        "ela_heatmap_base64": ela_b64,
    }
