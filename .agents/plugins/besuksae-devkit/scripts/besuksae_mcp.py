"""
Lightweight Stdio MCP Server (JSON-RPC 2.0) for BesukSAE local developer diagnostics.
Zero external pip dependencies required (pure Python 3 standard library).

Exposes safe project-inspection & webhook signature helper tools:
- besuksae_stack_summary: Inspect key counts (models, migrations, services, tests) & health URLs.
- besuksae_generate_gowa_hmac: Compute X-Hub-Signature-256 HMAC header & sample payload for GOWA webhook testing.
- besuksae_check_env_parity: Check keys present in app/config/services.php vs .env.example files.
"""

from __future__ import annotations

import hashlib
import hmac
import json
import os
import re
import sys
from pathlib import Path
from typing import Any, Dict


ROOT = Path(os.environ.get("BESUKSAE_ROOT", Path(__file__).resolve().parents[4]))


TOOLS = [
    {
        "name": "besuksae_stack_summary",
        "description": "Return live counts of Laravel models, services, jobs, migrations, unit/feature tests, and Docker services in BesukSAE.",
        "inputSchema": {
            "type": "object",
            "properties": {},
            "additionalProperties": False,
        },
    },
    {
        "name": "besuksae_generate_gowa_hmac",
        "description": "Build a realistic GOWA incoming WhatsApp webhook JSON body and compute its valid X-Hub-Signature-256 HMAC-SHA256 header.",
        "inputSchema": {
            "type": "object",
            "properties": {
                "phone": {
                    "type": "string",
                    "description": "Sender WhatsApp number (e.g. 6281234567890)",
                },
                "text": {
                    "type": "string",
                    "description": "Message text sent by citizen/operator",
                },
                "secret": {
                    "type": "string",
                    "description": "GOWA_WEBHOOK_SECRET used to sign the payload (defaults to test-secret)",
                },
                "message_id": {
                    "type": "string",
                    "description": "Optional unique WhatsApp message ID",
                },
            },
            "required": ["phone", "text"],
            "additionalProperties": False,
        },
    },
    {
        "name": "besuksae_check_env_parity",
        "description": "Audit env() keys referenced in app/config/services.php against root .env.example and app/.env.example.",
        "inputSchema": {
            "type": "object",
            "properties": {},
            "additionalProperties": False,
        },
    },
]


def _count_files(rel_dir: str, suffix: str = ".php") -> int:
    target = ROOT / rel_dir
    if not target.is_dir():
        return 0
    return sum(1 for p in target.rglob(f"*{suffix}") if p.is_file())


def _tool_stack_summary() -> Dict[str, Any]:
    return {
        "root": str(ROOT),
        "counts": {
            "models": _count_files("app/app/Models"),
            "services": _count_files("app/app/Services"),
            "controllers": _count_files("app/app/Http/Controllers"),
            "jobs": _count_files("app/app/Jobs"),
            "migrations": _count_files("app/database/migrations"),
            "unit_tests": _count_files("app/tests/Unit"),
            "feature_tests": _count_files("app/tests/Feature"),
        },
        "microservices": {
            "forensic": str(ROOT / "services/forensic/forensic_service.py"),
            "gowa_webhook_route": "/api/whatsapp/gowa-webhook",
            "open_data_prefix": "/api/v1/open",
        },
    }


def _tool_generate_gowa_hmac(args: Dict[str, Any]) -> Dict[str, Any]:
    digits = re.sub(r"[^0-9]", "", str(args.get("phone", "6281234567890")))
    if digits.startswith("0"):
        digits = "62" + digits[1:]
    text = str(args.get("text", "MENU"))
    secret = str(args.get("secret", "test-secret"))
    msg_id = str(args.get("message_id") or f"BAE5{hashlib.md5((digits + text).encode()).hexdigest()[:12].upper()}")

    payload_obj = {
        "event": "message",
        "from": f"{digits}@s.whatsapp.net",
        "from_me": False,
        "message": {
            "id": msg_id,
            "text": text,
        },
    }
    raw_body = json.dumps(payload_obj, separators=(",", ":"), ensure_ascii=False)
    signature = "sha256=" + hmac.new(secret.encode("utf-8"), raw_body.encode("utf-8"), hashlib.sha256).hexdigest()

    return {
        "endpoint": "/api/whatsapp/gowa-webhook",
        "headers": {
            "Content-Type": "application/json",
            "X-Hub-Signature-256": signature,
        },
        "raw_body": raw_body,
        "payload": payload_obj,
    }


def _extract_env_keys(path: Path) -> set[str]:
    if not path.is_file():
        return set()
    keys: set[str] = set()
    for line in path.read_text(encoding="utf-8", errors="ignore").splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        keys.add(line.split("=", 1)[0].strip())
    return keys


def _tool_check_env_parity() -> Dict[str, Any]:
    services_php = ROOT / "app/config/services.php"
    referenced: set[str] = set()
    if services_php.is_file():
        text = services_php.read_text(encoding="utf-8", errors="ignore")
        referenced = set(re.findall(r"env\(\s*['\"]([A-Z0-9_]+)['\"]", text))

    root_env = _extract_env_keys(ROOT / ".env.example")
    app_env = _extract_env_keys(ROOT / "app/.env.example")

    missing_in_app_env = sorted(referenced - app_env)
    return {
        "services_php_env_keys": sorted(referenced),
        "present_in_app_env_example": sorted(referenced & app_env),
        "missing_in_app_env_example": missing_in_app_env,
        "root_env_example_key_count": len(root_env),
        "app_env_example_key_count": len(app_env),
    }


def _handle_request(req: Dict[str, Any]) -> Dict[str, Any] | None:
    method = req.get("method")
    req_id = req.get("id")

    # Notifications have no id and expect no response
    if req_id is None:
        return None

    if method == "initialize":
        return {
            "jsonrpc": "2.0",
            "id": req_id,
            "result": {
                "protocolVersion": "2024-11-05",
                "capabilities": {"tools": {}},
                "serverInfo": {"name": "besuksae-ops", "version": "1.0.0"},
            },
        }

    if method == "ping":
        return {"jsonrpc": "2.0", "id": req_id, "result": {}}

    if method == "tools/list":
        return {"jsonrpc": "2.0", "id": req_id, "result": {"tools": TOOLS}}

    if method == "tools/call":
        params = req.get("params") or {}
        name = params.get("name")
        arguments = params.get("arguments") or {}
        try:
            if name == "besuksae_stack_summary":
                out = _tool_stack_summary()
            elif name == "besuksae_generate_gowa_hmac":
                out = _tool_generate_gowa_hmac(arguments)
            elif name == "besuksae_check_env_parity":
                out = _tool_check_env_parity()
            else:
                return {
                    "jsonrpc": "2.0",
                    "id": req_id,
                    "error": {"code": -32601, "message": f"Unknown tool: {name}"},
                }
            return {
                "jsonrpc": "2.0",
                "id": req_id,
                "result": {
                    "content": [
                        {
                            "type": "text",
                            "text": json.dumps(out, indent=2, ensure_ascii=False),
                        }
                    ],
                    "isError": False,
                },
            }
        except Exception as exc:
            return {
                "jsonrpc": "2.0",
                "id": req_id,
                "result": {
                    "content": [{"type": "text", "text": f"Error: {exc}"}],
                    "isError": True,
                },
            }

    return {
        "jsonrpc": "2.0",
        "id": req_id,
        "error": {"code": -32601, "message": f"Method not found: {method}"},
    }


def main() -> int:
    for line in sys.stdin:
        line = line.strip()
        if not line:
            continue
        try:
            req = json.loads(line)
        except json.JSONDecodeError:
            continue
        resp = _handle_request(req)
        if resp is not None:
            sys.stdout.write(json.dumps(resp, ensure_ascii=False) + "\n")
            sys.stdout.flush()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
