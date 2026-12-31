"""
Metadata consistency checks and C2PA Content Credentials adapted from
CodeRafay/Forensic-Image-Analysis-Toolkit (analysis/metadata_analysis.py).
Headless CPU-only version using OpenCV + NumPy + Pillow, with graceful fallback
when optional `piexif` or `c2pa` packages are not installed.
"""
import io
import json
import re
import warnings
import xml.etree.ElementTree as ET
from datetime import datetime, timedelta, timezone

import cv2
import numpy as np
from PIL import ExifTags, Image

from toolkit.analysis.util import error_result, make_result

LIMITATIONS = [
    "Metadata can be edited or stripped; absence of EXIF/XMP/C2PA is common on messaging apps and scans.",
    "C2PA validation runs offline without a trust list.",
]

RAW_DEVELOPERS = [
    "lightroom", "camera raw", "darktable", "rawtherapee",
    "capture one", "dxo", "on1 photo raw", "silkypix",
]
EDITORS = [
    "photoshop", "gimp", "affinity", "pixelmator", "snapseed",
    "picsart", "paint.net", "pixlr", "canva", "luminar", "facetune",
    "photopea", "fotor", "vsco", "acdsee", "corel", "paintshop",
    "krita", "inkscape", "photoscape", "meitu", "airbrush", "lensa",
    "foxit", "nitro", "pdfelement", "wps",
]
MAKERNOTE_MAKES = [
    "canon", "nikon", "sony", "fujifilm", "olympus",
    "om digital", "panasonic", "pentax", "ricoh", "leica", "apple",
]
AI_TEXT_KEYS = [
    "parameters", "prompt", "workflow", "dream",
    "sd-metadata", "invokeai_metadata", "negative_prompt",
]

THUMB_SIGMA = 1.0
THUMB_MAX_BLOCK_RATIO = 9.0
THUMB_MIN_CORR = 0.90
TAG_TEXT_MAX = 200

_NS = {
    "rdf": "http://www.w3.org/1999/02/22-rdf-syntax-ns#",
    "xmp": "http://ns.adobe.com/xap/1.0/",
    "xmpMM": "http://ns.adobe.com/xap/1.0/mm/",
    "stEvt": "http://ns.adobe.com/xap/1.0/sType/ResourceEvent#",
    "stRef": "http://ns.adobe.com/xap/1.0/sType/ResourceRef#",
    "photoshop": "http://ns.adobe.com/photoshop/1.0/",
    "Iptc4xmpExt": "http://iptc.org/std/Iptc4xmpExt/2008-02-29/",
}

_DATE_TAGS = [
    ("DateTime (modified)", "DateTime", "OffsetTime", "SubsecTime", "IFD0"),
    ("DateTimeOriginal (capture)", "DateTimeOriginal", "OffsetTimeOriginal", "SubsecTimeOriginal", "Exif"),
    ("DateTimeDigitized", "DateTimeDigitized", "OffsetTimeDigitized", "SubsecTimeDigitized", "Exif"),
]
_OFFSET_RE = re.compile(r"^([+-])(\d\d):(\d\d)$")
EARLIEST_PLAUSIBLE = datetime(1839, 1, 1)


def _text(v):
    if isinstance(v, bytes):
        s = v.rstrip(b"\x00")
        if len(s) <= 64 and all(32 <= c < 127 for c in s):
            return s.decode("ascii")
        return f"<{len(v)} bytes>"
    if isinstance(v, tuple):
        return ", ".join(_text(x) for x in v)
    if isinstance(v, float) or type(v).__name__ == "IFDRational":
        f = float(v)
        return f"{f:g}" if np.isfinite(f) else "undefined"
    s = str(v).strip("\x00 ")
    return s if len(s) <= TAG_TEXT_MAX else s[:TAG_TEXT_MAX] + "..."


def _clean(v):
    if isinstance(v, bytes):
        v = v.decode("latin-1", "ignore")
    if not isinstance(v, str):
        return None
    v = v.strip("\x00 ")
    return v or None


_IFDS = [
    ("Exif", ExifTags.IFD.Exif),
    ("GPS", ExifTags.IFD.GPSInfo),
    ("Interop", ExifTags.IFD.Interop),
    ("IFD1", ExifTags.IFD.IFD1),
]


def read_exif(img):
    exif = img.getexif()
    out = {}
    ifd0 = {
        ExifTags.TAGS.get(k, hex(k)): v
        for k, v in exif.items()
        if k not in (ExifTags.IFD.Exif, ExifTags.IFD.GPSInfo)
    }
    if ifd0:
        out["IFD0"] = ifd0
    for name, ifd in _IFDS:
        try:
            with warnings.catch_warnings():
                warnings.simplefilter("ignore", UserWarning)
                tags = exif.get_ifd(ifd)
        except Exception:
            continue
        names = ExifTags.GPSTAGS if name == "GPS" else ExifTags.TAGS
        tags = {
            names.get(k, hex(k)): v
            for k, v in tags.items()
            if k != ExifTags.IFD.Interop
        }
        if tags:
            out[name] = tags
    return out


def parse_exif_date(value, offset=None, subsec=None):
    s = _clean(value)
    if not s or set(s) <= set("0: -"):
        return None, None
    try:
        dt = datetime.strptime(s[:19], "%Y:%m:%d %H:%M:%S")
    except ValueError:
        return None, f"'{s}' is not a valid date/time"
    sub = _clean(subsec)
    if sub and sub.isdigit():
        dt += timedelta(seconds=float("0." + sub))
    m = _OFFSET_RE.match(_clean(offset) or "")
    if m:
        sign = 1 if m.group(1) == "+" else -1
        dt = dt.replace(tzinfo=timezone(sign * timedelta(hours=int(m.group(2)), minutes=int(m.group(3)))))
    naive = dt.replace(tzinfo=None)
    if naive < EARLIEST_PLAUSIBLE:
        return dt, f"{s} is before photography existed"
    if naive > datetime.now() + timedelta(days=1):
        return dt, f"{s} is in the future"
    return dt, None


def _diff_seconds(a, b):
    if (a.tzinfo is None) != (b.tzinfo is None):
        a, b = a.replace(tzinfo=None), b.replace(tzinfo=None)
    return (a - b).total_seconds()


def _human(sec):
    for unit, n in (("days", 86400), ("hours", 3600), ("minutes", 60)):
        if sec >= n:
            return f"{sec / n:.1f} {unit}"
    return f"{sec:.0f} s"


def check_dates(exif):
    findings, rows, parsed = [], [], {}
    for label, tag, off_tag, sub_tag, ifd in _DATE_TAGS:
        src = exif.get(ifd, {})
        extra = exif.get("Exif", {}) if tag == "DateTime" else src
        raw = src.get(tag)
        if raw is None:
            continue
        dt, problem = parse_exif_date(raw, extra.get(off_tag), extra.get(sub_tag))
        rows.append({"tag": label, "value": _text(raw)})
        if problem:
            findings.append(("warning", f"Impossible {tag}: {problem}."))
        elif dt is not None:
            parsed[tag] = dt

    orig, digi, mod = (parsed.get(k) for k in ("DateTimeOriginal", "DateTimeDigitized", "DateTime"))
    if orig and digi and _diff_seconds(digi, orig) < -1:
        findings.append(("warning", "DateTimeDigitized is earlier than DateTimeOriginal."))
    if orig and mod:
        d = _diff_seconds(mod, orig)
        if d < -1:
            findings.append(("warning", f"DateTime (modified) is {_human(-d)} earlier than DateTimeOriginal."))
        elif d > 2:
            findings.append(("notice", f"DateTime (modified) is {_human(d)} later than DateTimeOriginal."))
    return findings, rows


def xmp_packet(img):
    for key in ("xmp", "XML:com.adobe.xmp"):
        v = img.info.get(key)
        if v:
            return v.decode("utf-8", "ignore") if isinstance(v, bytes) else v
    tiff_xmp = getattr(img, "tag_v2", {}).get(700) if img.format == "TIFF" else None
    if tiff_xmp:
        return tiff_xmp.decode("utf-8", "ignore") if isinstance(tiff_xmp, bytes) else str(tiff_xmp)
    return None


def parse_xmp(packet):
    out = {
        "creator_tool": None,
        "history": [],
        "derived_from": None,
        "ancestors": 0,
        "digital_source_type": None,
        "error": None,
    }
    if "<!DOCTYPE" in packet or "<!ENTITY" in packet:
        out["error"] = "XMP packet contains a DTD; not parsed"
        return out
    start, end = packet.find("<x:xmpmeta"), packet.rfind("</x:xmpmeta>")
    body = packet[start:end + 12] if start >= 0 and end > start else packet
    if start < 0:
        start = body.find("<rdf:RDF")
        body = body[start:body.rfind("</rdf:RDF>") + 10] if start >= 0 else body
    try:
        root = ET.fromstring(body)
    except ET.ParseError as e:
        out["error"] = f"XMP packet is not well-formed XML: {e}"
        return out

    q = lambda p, n: f"{{{_NS[p]}}}{n}"  # noqa: E731

    def value(desc, prefix, name):
        if q(prefix, name) in desc.attrib:
            return desc.attrib[q(prefix, name)]
        el = desc.find(f"{prefix}:{name}", _NS)
        if el is None:
            return None
        if el.text and el.text.strip():
            return el.text.strip()
        li = el.find(".//rdf:li", _NS)
        return li.text.strip() if li is not None and li.text else None

    for desc in root.iter(q("rdf", "Description")):
        out["creator_tool"] = out["creator_tool"] or value(desc, "xmp", "CreatorTool")
        out["digital_source_type"] = out["digital_source_type"] or value(desc, "Iptc4xmpExt", "DigitalSourceType")
        df = desc.find("xmpMM:DerivedFrom", _NS)
        if q("xmpMM", "DerivedFrom") in desc.attrib:
            out["derived_from"] = desc.attrib[q("xmpMM", "DerivedFrom")]
        elif df is not None:
            out["derived_from"] = (
                df.get(q("stRef", "documentID"))
                or df.get(q("stRef", "filePath"))
                or df.findtext(".//stRef:documentID", None, _NS)
                or "present"
            )
        anc = desc.find("photoshop:DocumentAncestors", _NS)
        if anc is not None:
            out["ancestors"] += len(anc.findall(".//rdf:li", _NS))
        hist = desc.find("xmpMM:History", _NS)
        if hist is not None:
            for li in hist.findall(".//rdf:li", _NS):
                ev = {}
                for f in ("action", "softwareAgent", "when", "changed"):
                    v = li.get(q("stEvt", f)) or li.findtext(f"stEvt:{f}", None, _NS)
                    if v:
                        ev[f] = v.strip()
                if ev:
                    out["history"].append(ev)
    return out


def classify_software(value):
    v = str(value).lower()
    if any(k in v for k in RAW_DEVELOPERS):
        return "raw developer"
    if any(k in v for k in EDITORS):
        return "editor"
    return None


def compare_thumbnail(img, thumb_bytes):
    try:
        with Image.open(io.BytesIO(thumb_bytes)) as t:
            thumb = t.convert("RGB")
    except Exception:
        return None
    tw, th = thumb.size
    w, h = img.size
    if h <= 0 or th <= 0:
        return None
    out = {
        "thumbnail_size": [tw, th],
        "aspect_mismatch": abs(w / h - tw / th) > 0.05 * (w / h),
    }
    main_small = img.convert("RGB").resize(thumb.size, Image.Resampling.LANCZOS)
    a = cv2.GaussianBlur(np.asarray(thumb, dtype=np.float32), (0, 0), sigmaX=THUMB_SIGMA, sigmaY=THUMB_SIGMA)
    b = cv2.GaussianBlur(np.asarray(main_small, dtype=np.float32), (0, 0), sigmaX=THUMB_SIGMA, sigmaY=THUMB_SIGMA)
    if a.std() < 1e-6 or b.std() < 1e-6:
        corr = 1.0 if abs(float(a.mean() - b.mean())) < 2.0 else 0.0
        resid = np.abs(a - b).mean(axis=2)
    else:
        corr = float(np.corrcoef(a.ravel(), b.ravel())[0, 1])
        g, o = np.polyfit(b.ravel(), a.ravel(), 1)
        resid = np.abs(a - (g * b + o)).mean(axis=2)
    bs = 8
    if min(th, tw) >= 2 * bs:
        blocks = resid[:(th // bs) * bs, :(tw // bs) * bs].reshape(th // bs, bs, tw // bs, bs).mean(axis=(1, 3))
        ratio = float(blocks.max() / max(float(np.median(blocks)), 1.0))
    else:
        ratio = 1.0
    out.update(
        correlation=round(corr, 4),
        block_ratio=round(ratio, 2),
        content_mismatch=bool(
            not out["aspect_mismatch"] and (corr < THUMB_MIN_CORR or ratio > THUMB_MAX_BLOCK_RATIO)
        ),
    )
    return out


def _thumbnail_bytes(img):
    raw = img.info.get("exif")
    if not raw:
        return None
    try:
        import piexif
        return piexif.load(raw).get("thumbnail") or None
    except ImportError:
        # Lightweight fallback: search embedded JPEG SOI..EOI inside EXIF APP1 payload
        soi = raw.find(b"\xff\xd8\xff", 12)
        if soi != -1:
            eoi = raw.find(b"\xff\xd9", soi + 3)
            if eoi != -1:
                return raw[soi:eoi + 2]
        return None
    except Exception:
        return None


def read_c2pa(path):
    """
    Read C2PA Content Credentials offline. Gracefully degrades if `c2pa-python` is not installed.
    """
    out = {
        "available": False,
        "present": False,
        "validation_state": None,
        "valid": False,
        "claim_generator": None,
        "title": None,
        "signer": None,
        "issuer": None,
        "signing_time": None,
        "actions": [],
        "ai_generated": False,
        "ai_indicators": [],
        "ingredients": 0,
        "manifests": 0,
        "failures": [],
        "errors": [],
    }
    try:
        import c2pa
        out["available"] = True
        settings = c2pa.Settings.from_dict(
            {"verify": {"remote_manifest_fetch": False, "ocsp_fetch": False}}
        )
        reader = c2pa.Reader.try_create(str(path), context=c2pa.Context(settings))
        if reader is None:
            return out
        try:
            store = json.loads(reader.json())
        finally:
            reader.close()
    except ImportError:
        return out
    except Exception as e:
        msg = str(e)
        if "ManifestNotFound" not in msg and "JumbfNotFound" not in msg:
            out["errors"].append(msg[:250])
        return out

    manifests = store.get("manifests") or {}
    active = manifests.get(store.get("active_manifest")) or {}
    out.update(present=True, manifests=len(manifests))
    state = store.get("validation_state")
    out["validation_state"] = state
    out["valid"] = state in ("Valid", "Trusted")
    gen = active.get("claim_generator")
    if not gen and active.get("claim_generator_info"):
        gen = ", ".join(str(g.get("name", "")) for g in active["claim_generator_info"])
    out["claim_generator"] = gen
    out["title"] = active.get("title")
    sig = active.get("signature_info") or {}
    out["signer"] = sig.get("common_name") or sig.get("issuer")
    out["issuer"] = sig.get("issuer")
    out["signing_time"] = sig.get("time")
    out["ingredients"] = len(active.get("ingredients") or [])

    for a in active.get("assertions") or []:
        if not str(a.get("label", "")).startswith("c2pa.actions"):
            continue
        for act in (a.get("data") or {}).get("actions") or []:
            agent = act.get("softwareAgent")
            if isinstance(agent, dict):
                agent = agent.get("name")
            out["actions"].append({
                "action": act.get("action"),
                "softwareAgent": agent,
                "digitalSourceType": act.get("digitalSourceType"),
                "when": act.get("when"),
            })
    for act in out["actions"]:
        dst = str(act.get("digitalSourceType") or "")
        if "trainedalgorithmicmedia" in dst.lower():
            out["ai_indicators"].append(f"{act['action']}: {dst.rsplit('/', 1)[-1]}")
    out["ai_generated"] = bool(out["ai_indicators"])

    res = (store.get("validation_results") or {}).get("activeManifest") or {}
    fails = res.get("failure")
    if fails is None:
        fails = store.get("validation_status") or []
    out["failures"] = [{"code": f.get("code"), "explanation": f.get("explanation")} for f in fails]
    return out


def analyze_metadata(image_path):
    """
    Read EXIF / XMP / PNG text / C2PA and report software traces & inconsistencies (JSON-only).
    """
    try:
        with Image.open(image_path) as img:
            fmt = img.format or "unknown"
            w, h = img.size
            exif = read_exif(img)
            xmp_raw = xmp_packet(img)
            text_chunks = dict(getattr(img, "text", {}) or {}) if fmt == "PNG" else {}
            thumb = None
            tb = _thumbnail_bytes(img)
            if tb:
                thumb = compare_thumbnail(img, tb)
        c2 = read_c2pa(image_path)
    except Exception as e:
        return error_result(e, LIMITATIONS)

    findings = []
    ifd0, exif_ifd = exif.get("IFD0", {}), exif.get("Exif", {})
    make = _clean(ifd0.get("Make"))
    n_tags = sum(len(v) for v in exif.values())
    xmp = parse_xmp(xmp_raw) if xmp_raw else None

    sw_rows = []
    editors_detected = []
    for src, val in (
        ("EXIF Software", ifd0.get("Software")),
        ("EXIF ProcessingSoftware", ifd0.get("ProcessingSoftware")),
        ("XMP CreatorTool", xmp and xmp["creator_tool"]),
        ("PNG Software", text_chunks.get("Software")),
    ):
        if _clean(val):
            sw_rows.append({"source": src, "value": _text(val)})
    for ev in (xmp["history"] if xmp else []):
        if ev.get("softwareAgent"):
            sw_rows.append({"source": "XMP History", "value": ev["softwareAgent"]})

    seen = set()
    for row in sw_rows:
        row["class"] = classify_software(row["value"]) or "unrecognised"
        key = (row["class"], row["value"].lower())
        if key in seen:
            continue
        seen.add(key)
        if row["class"] == "editor":
            editors_detected.append(row["value"])
            findings.append(("notice", f"Editing software detected: '{row['value']}' ({row['source']})."))
        elif row["class"] == "raw developer":
            findings.append(("info", f"Processed with raw developer '{row['value']}' ({row['source']})."))

    f_dates, _ = check_dates(exif)
    findings += f_dates

    px, py = exif_ifd.get("ExifImageWidth"), exif_ifd.get("ExifImageHeight")
    dim_mismatch = False
    if isinstance(px, int) and isinstance(py, int) and px and py and (px, py) not in ((w, h), (h, w)):
        dim_mismatch = True
        findings.append(("notice", f"Image dimensions {w}x{h} differ from EXIF {px}x{py}."))

    thumb_mismatch = False
    if thumb and thumb.get("content_mismatch"):
        thumb_mismatch = True
        findings.append((
            "warning",
            f"EXIF thumbnail differs from main image (corr {thumb['correlation']:.3f}, "
            f"block_ratio {thumb['block_ratio']:.1f}x).",
        ))

    ai_generated = False
    if xmp:
        if xmp["history"]:
            findings.append(("notice", f"XMP edit history contains {len(xmp['history'])} event(s)."))
        if xmp["ancestors"]:
            findings.append(("notice", f"photoshop:DocumentAncestors lists {xmp['ancestors']} source document(s)."))
        dst = xmp["digital_source_type"] or ""
        if "trainedalgorithmicmedia" in dst.lower():
            ai_generated = True
            findings.append(("warning", "XMP declares AI-generated content (trainedAlgorithmicMedia)."))

    if text_chunks:
        ai_keys = [k for k in text_chunks if k.lower() in AI_TEXT_KEYS]
        if ai_keys:
            ai_generated = True
            findings.append(("warning", f"PNG AI-generation metadata keys detected ({', '.join(ai_keys)})."))

    c2pa_tampered = False
    if c2["present"]:
        codes = [x["code"] for x in c2["failures"] if x.get("code")]
        real_fails = [k for k in codes if k != "signingCredential.untrusted"]
        if any("mismatch" in k.lower() for k in real_fails):
            c2pa_tampered = True
            findings.append(("warning", "C2PA hash mismatch: file modified after Content Credentials signing."))
        if c2["ai_generated"]:
            ai_generated = True
            findings.append(("warning", "C2PA declares AI-generated content."))

    has_warning = any(lvl == "warning" for lvl, _ in findings)
    has_editor = len(editors_detected) > 0

    metrics = {
        "Format": fmt,
        "EXIF tags": n_tags,
        "Software entries": len(sw_rows),
        "XMP history events": len(xmp["history"]) if xmp else 0,
        "C2PA manifests": c2["manifests"],
    }

    return make_result(
        "ok",
        f"Metadata check ({fmt}, {n_tags} EXIF tags, XMP {'yes' if xmp else 'no'}, C2PA {'yes' if c2['present'] else 'no'}).",
        findings,
        metrics,
        limitations=LIMITATIONS,
        details={
            "format": fmt,
            "size": [w, h],
            "exif_tag_count": n_tags,
            "camera_make": make,
            "editors_detected": editors_detected,
            "has_editor_trace": has_editor,
            "xmp_history_count": len(xmp["history"]) if xmp else 0,
            "xmp_ancestors": xmp["ancestors"] if xmp else 0,
            "dimension_mismatch": dim_mismatch,
            "thumbnail_mismatch": thumb_mismatch,
            "thumbnail": thumb,
            "ai_generated_metadata": ai_generated,
            "c2pa": {
                "available": c2["available"],
                "present": c2["present"],
                "valid": c2["valid"],
                "validation_state": c2["validation_state"],
                "claim_generator": c2["claim_generator"],
                "signer": c2["signer"],
                "ai_generated": c2["ai_generated"],
                "tampered": c2pa_tampered,
            },
            "flagged": bool(has_warning or has_editor or thumb_mismatch or c2pa_tampered or ai_generated),
        },
    )
