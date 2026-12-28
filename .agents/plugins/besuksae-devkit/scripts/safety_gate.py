"""
PreToolUse safety gate hook for BesukSAE / KecamatanSAE.
Blocks destructive database wipes, git hard resets, and accidental commits of secrets/runtime dumps.
Follows strict Antigravity protojson PreToolUse stdout contract.
"""

from __future__ import annotations

import json
import re
import sys


BLOCKED_PATTERNS = [
    (
        r"\bphp\s+artisan\s+(migrate:fresh|migrate:reset|db:wipe)\b",
        "Perintah destruktif database (migrate:fresh / migrate:reset / db:wipe) diblokir oleh besuksae-safety-gate. Gunakan migrasi inkremental atau jalankan dengan konfirmasi manual pada DB test terisolasi.",
    ),
    (
        r"\bgit\s+(reset\s+--hard|clean\s+-[a-zA-Z]*f)\b",
        "git reset --hard dan git clean -f diblokir agar tidak menghapus file upload warga atau data runtime lokal/VPS.",
    ),
    (
        r"\bgit\s+add\s+([^\n;&|]*\b(\.env(\.[a-zA-Z0-9_.-]+)?|acme\.json|pejabat_probolinggokab\.json|db_vps_downloaded\.sql)\b)",
        "Dilarang men-stage file rahasia (.env*, acme.json), dump SQL, atau file runtime pejabat_probolinggokab.json ke Git.",
    ),
]


def main() -> int:
    try:
        raw = sys.stdin.read()
        if not raw.strip():
            sys.stdout.write("{}")
            return 0
        payload = json.loads(raw)
    except Exception:
        sys.stdout.write("{}")
        return 0

    tool_call = payload.get("toolCall") or {}
    if tool_call.get("name") != "run_command":
        sys.stdout.write("{}")
        return 0

    args = tool_call.get("args") or {}
    cmd = str(args.get("CommandLine") or "")

    for pattern, reason in BLOCKED_PATTERNS:
        if re.search(pattern, cmd, flags=re.IGNORECASE):
            sys.stdout.write(
                json.dumps(
                    {
                        "decision": "deny",
                        "reason": reason,
                    }
                )
            )
            return 0

    sys.stdout.write(json.dumps({"decision": "allow"}))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
