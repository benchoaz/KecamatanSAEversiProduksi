#!/usr/bin/env python3
"""
Lightweight Headless CLI Wrapper for Selected Forensic-Image-Analysis-Toolkit Modules
+ OpenCV CIE Lab/HSV Ink & Tip-Ex Analyzer.

Usage:
    python toolkit_cli.py <image_path> [--source-mime image/jpeg] [--mode-fisik] [--max-dim 1400]

Outputs a single compact JSON object to stdout. Designed to run as a bounded subprocess
inside the 512 MB RAM `kecamatan-forensic` container (no Streamlit, no SciPy, no GPU).
"""
import argparse
import gc
import json
import sys
import time
from pathlib import Path

# Ensure sibling `toolkit/` package is importable regardless of current working directory
_THIS_DIR = Path(__file__).resolve().parent
if str(_THIS_DIR) not in sys.path:
    sys.path.insert(0, str(_THIS_DIR))

from toolkit.analysis.ela import analyze_ela  # noqa: E402
from toolkit.analysis.jpeg_ghost import analyze_jpeg_ghost  # noqa: E402
from toolkit.analysis.metadata_analysis import analyze_metadata  # noqa: E402
from toolkit.analysis.noise_map import analyze_noise  # noqa: E402
from toolkit.ink_tipex_analyzer import analyze_ink_tipex  # noqa: E402


def _compact_module(res):
    """Strip heavy/redundant fields (images, tables, limitations) to keep IPC JSON tiny."""
    if not isinstance(res, dict):
        return {"status": "error", "flagged": False}
    details = res.get("details") or {}
    findings = [
        f["text"] for f in (res.get("findings") or [])
        if isinstance(f, dict) and f.get("level") in ("notice", "warning")
    ]
    return {
        "status": res.get("status", "error"),
        "summary": res.get("summary", ""),
        "flagged": bool(details.get("flagged", False)),
        "findings": findings[:5],
        "details": details,
    }


def run_toolkit(image_path: str, source_mime: str = "image/jpeg", mode_fisik: bool = False, max_dim: int = 1200) -> dict:
    t0 = time.monotonic()
    mime_lower = (source_mime or "").lower()
    is_jpeg = ("jpeg" in mime_lower) or ("jpg" in mime_lower) or str(image_path).lower().endswith((".jpg", ".jpeg"))

    # 1. Metadata + C2PA (fast, low memory)
    meta_res = _compact_module(analyze_metadata(image_path))
    gc.collect()

    # 2. Content-normalised ELA (skip on non-JPEG and B&W photocopy mode to save CPU & avoid false positives)
    if mode_fisik:
        ela_res = {
            "status": "not_applicable",
            "summary": "ELA dilewati pada mode fotokopi hitam-putih (menghemat CPU dan menghindari false positive).",
            "flagged": False,
            "findings": [],
            "details": {"skipped_photocopy": True, "flagged": False},
        }
    elif is_jpeg:
        ela_res = _compact_module(analyze_ela(image_path, quality=90, max_px=max_dim))
    else:
        ela_res = {
            "status": "not_applicable",
            "summary": f"ELA dilewati untuk format non-JPEG ({source_mime}).",
            "flagged": False,
            "findings": [],
            "details": {"skipped_non_jpeg": True, "flagged": False},
        }
    gc.collect()

    # 3. JPEG Ghost (multi-quality compression history mismatch — JPEG only, skipped on B&W photocopy mode)
    if mode_fisik:
        ghost_res = {
            "status": "not_applicable",
            "summary": "JPEG Ghost dilewati pada mode fotokopi hitam-putih (menghemat CPU dan menghindari false positive).",
            "flagged": False,
            "findings": [],
            "details": {"skipped_photocopy": True, "flagged": False},
        }
    elif is_jpeg:
        ghost_res = _compact_module(analyze_jpeg_ghost(image_path, qualities=range(55, 100, 10), max_px=max_dim))
    else:
        ghost_res = {
            "status": "not_applicable",
            "summary": f"JPEG Ghost dilewati untuk format non-JPEG ({source_mime}).",
            "flagged": False,
            "findings": [],
            "details": {"skipped_non_jpeg": True, "flagged": False},
        }
    gc.collect()

    # 4. Splicebuster Local Noise Map (works on BOTH JPEG and PNG/WebP/scanned PDFs!)
    noise_res = _compact_module(analyze_noise(image_path, max_px=max_dim))
    gc.collect()

    # 5. OpenCV CIE Lab / HSV Tip-Ex & Ink-Overwrite Detector (works on all formats)
    ink_tipex_res = analyze_ink_tipex(image_path, max_px=max_dim)
    gc.collect()

    elapsed_ms = int((time.monotonic() - t0) * 1000)

    # Aggregate high-level flags
    flags = []
    if ela_res.get("flagged"):
        flags.append("ELA_CONTENT_NORMALISED_ANOMALY")
    if ghost_res.get("flagged"):
        flags.append("JPEG_GHOST_SPLICE_DETECTED")
    if noise_res.get("flagged"):
        flags.append("NOISE_RESIDUAL_SPLICE_ANOMALY")
    if meta_res.get("details", {}).get("has_editor_trace"):
        flags.append("METADATA_EDITOR_TRACE")
    if meta_res.get("details", {}).get("thumbnail_mismatch"):
        flags.append("EXIF_THUMBNAIL_MISMATCH")
    if meta_res.get("details", {}).get("c2pa", {}).get("tampered"):
        flags.append("C2PA_HASH_MISMATCH")
    if meta_res.get("details", {}).get("ai_generated_metadata"):
        flags.append("METADATA_AI_GENERATED_TAG")
    if ink_tipex_res.get("tipex_suspected"):
        flags.append("TIPEX_PATCH_DETECTED")
    if ink_tipex_res.get("ink_color_mismatch"):
        flags.append("INK_COLOR_MISMATCH")
    if ink_tipex_res.get("ink_density_mismatch"):
        flags.append("INK_DENSITY_OVERWRITE")

    return {
        "available": True,
        "elapsed_ms": elapsed_ms,
        "mode_fisik": bool(mode_fisik),
        "flags": flags,
        "ela_toolkit": ela_res,
        "jpeg_ghost": ghost_res,
        "noise_map": noise_res,
        "metadata_c2pa": meta_res,
        "ink_tipex": ink_tipex_res,
    }


def main():
    parser = argparse.ArgumentParser(description="BesukSAE Lightweight Forensic Toolkit CLI")
    parser.add_argument("image_path", help="Path to image file to analyze")
    parser.add_argument("--source-mime", default="image/jpeg", help="Original MIME type")
    parser.add_argument("--mode-fisik", action="store_true", help="Physical camera/scan mode")
    parser.add_argument("--max-dim", type=int, default=1200, help="Max dimension px for memory bound")
    args = parser.parse_args()

    try:
        result = run_toolkit(
            image_path=args.image_path,
            source_mime=args.source_mime,
            mode_fisik=args.mode_fisik,
            max_dim=max(400, min(args.max_dim, 2000)),
        )
        sys.stdout.write(json.dumps(result, ensure_ascii=False))
        sys.stdout.flush()
    except Exception as exc:
        sys.stdout.write(json.dumps({"available": False, "error": str(exc)}, ensure_ascii=False))
        sys.stdout.flush()
        sys.exit(1)


if __name__ == "__main__":
    main()
