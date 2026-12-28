"""
Simulate a signed GOWA (go-whatsapp-web-multidevice) incoming message webhook
against /api/whatsapp/gowa-webhook with valid HMAC-SHA256 X-Hub-Signature-256.
"""

from __future__ import annotations

import argparse
import hashlib
import hmac
import json
import re
import sys
import urllib.error
import urllib.request
import uuid


def build_signed_payload(phone: str, text: str, secret: str, is_group: bool = False) -> tuple[str, str]:
    digits = re.sub(r"[^0-9]", "", phone)
    if digits.startswith("0"):
        digits = "62" + digits[1:]

    jid_suffix = "@g.us" if is_group else "@s.whatsapp.net"
    msg_id = "SIM_" + uuid.uuid4().hex[:16].upper()
    payload = {
        "event": "message",
        "from": f"{digits}{jid_suffix}",
        "from_me": False,
        "is_group": is_group,
        "message": {
            "id": msg_id,
            "text": text,
        },
    }
    raw_body = json.dumps(payload, separators=(",", ":"), ensure_ascii=False)
    sig = "sha256=" + hmac.new(secret.encode("utf-8"), raw_body.encode("utf-8"), hashlib.sha256).hexdigest()
    return raw_body, sig


def main() -> int:
    parser = argparse.ArgumentParser(description="Simulate signed GOWA webhook request")
    parser.add_argument("--url", default="http://127.0.0.1:8000/api/whatsapp/gowa-webhook")
    parser.add_argument("--phone", required=True, help="Sender phone (e.g. 6281234567890)")
    parser.add_argument("--text", required=True, help="Incoming WhatsApp text")
    parser.add_argument("--secret", default="test-secret", help="GOWA_WEBHOOK_SECRET")
    parser.add_argument("--group", action="store_true", help="Simulate group message (@g.us) to test ignore guard")
    parser.add_argument("--dry-run", action="store_true", help="Print signed request without sending HTTP POST")
    args = parser.parse_args()

    raw_body, sig = build_signed_payload(args.phone, args.text, args.secret, args.group)

    if args.dry_run:
        print(
            json.dumps(
                {
                    "url": args.url,
                    "headers": {
                        "Content-Type": "application/json",
                        "Accept": "application/json",
                        "X-Hub-Signature-256": sig,
                    },
                    "body": json.loads(raw_body),
                },
                indent=2,
                ensure_ascii=False,
            )
        )
        return 0

    req = urllib.request.Request(
        args.url,
        data=raw_body.encode("utf-8"),
        headers={
            "Content-Type": "application/json",
            "Accept": "application/json",
            "X-Hub-Signature-256": sig,
        },
        method="POST",
    )
    try:
        with urllib.request.urlopen(req, timeout=15) as resp:
            print(f"HTTP {resp.status}")
            print(resp.read().decode("utf-8", errors="replace"))
            return 0
    except urllib.error.HTTPError as err:
        print(f"HTTP {err.code}", file=sys.stderr)
        print(err.read().decode("utf-8", errors="replace"), file=sys.stderr)
        return 1
    except Exception as exc:
        print(f"Connection failed: {exc}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
