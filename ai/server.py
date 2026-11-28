"""Agriplex AI service: produce grading and crop disease screening.

    python ai/server.py            # listens on 127.0.0.1:8090

Endpoints (JSON in, JSON out; header X-Agriplex-AI-Token required except /health):
    GET  /health
    POST /grade      {"image_base64": "...", "crop": "Tomato"}
    POST /diagnose   {"image_base64": "...", "crop": "Maize"}

Backend: Claude vision when the `anthropic` package and credentials are
available (see claude_backend.py), otherwise the offline colour analysis in
analysis.py. Set AGRIPLEX_AI_BACKEND=heuristic to force the offline backend.
If a Claude call fails, the service falls back to the offline result and says so.

Only listens on localhost by default; the PHP app is its only client.
"""

from __future__ import annotations

import base64
import binascii
import hmac
import json
import logging
import os
import sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import analysis  # noqa: E402
import claude_backend  # noqa: E402

HOST = os.environ.get("AGRIPLEX_AI_HOST", "127.0.0.1")
PORT = int(os.environ.get("AGRIPLEX_AI_PORT", "8090"))
TOKEN = os.environ.get("AGRIPLEX_AI_TOKEN", "dev-ai-token-change-me")
FORCE = os.environ.get("AGRIPLEX_AI_BACKEND", "").lower()
MAX_IMAGE_BYTES = 8 * 1024 * 1024

log = logging.getLogger("agriplex-ai")


def use_claude() -> bool:
    return FORCE != "heuristic" and claude_backend.available()


def run(kind: str, data: bytes, crop: str) -> dict:
    offline = analysis.grade_produce if kind == "grade" else analysis.diagnose_leaf
    if use_claude():
        online = claude_backend.grade_produce if kind == "grade" else claude_backend.diagnose_leaf
        try:
            return online(data, crop)
        except analysis.ImageError:
            raise
        except Exception as exc:  # network, API or parsing problems: degrade gracefully
            log.warning("Claude backend failed, using offline analysis: %s", exc)
            result = offline(data, crop)
            result["note"] = "AI service was unavailable; showing the offline colour check instead."
            return result
    return offline(data, crop)


class Handler(BaseHTTPRequestHandler):
    server_version = "AgriplexAI/1.0"

    def _send(self, code: int, body: dict) -> None:
        payload = json.dumps(body).encode("utf-8")
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def do_GET(self) -> None:  # noqa: N802
        if self.path == "/health":
            self._send(200, {"status": "ok", "backend": "claude" if use_claude() else "heuristic",
                             "model": claude_backend.MODEL if use_claude() else None})
        else:
            self._send(404, {"error": "not found"})

    def do_POST(self) -> None:  # noqa: N802
        kind = {"/grade": "grade", "/diagnose": "diagnose"}.get(self.path)
        if kind is None:
            return self._send(404, {"error": "not found"})
        if not hmac.compare_digest(self.headers.get("X-Agriplex-AI-Token", ""), TOKEN):
            return self._send(401, {"error": "unauthorised"})

        length = int(self.headers.get("Content-Length") or 0)
        if length <= 0 or length > MAX_IMAGE_BYTES * 2:
            return self._send(413, {"error": "request too large or empty"})
        try:
            body = json.loads(self.rfile.read(length))
            data = base64.b64decode(body["image_base64"], validate=True)
            crop = str(body.get("crop", ""))[:80]
        except (ValueError, KeyError, TypeError, binascii.Error):
            return self._send(400, {"error": "expected JSON with image_base64"})
        if len(data) > MAX_IMAGE_BYTES:
            return self._send(413, {"error": "image too large"})

        try:
            self._send(200, run(kind, data, crop))
        except analysis.ImageError as exc:
            self._send(422, {"error": str(exc)})
        except Exception:  # never leak internals to the client
            log.exception("analysis failed")
            self._send(500, {"error": "analysis failed"})

    def log_message(self, fmt: str, *args) -> None:
        log.info("%s %s", self.address_string(), fmt % args)


def main() -> None:
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    weak = TOKEN == "dev-ai-token-change-me" or len(TOKEN) < 24
    if weak and os.environ.get("AGRIPLEX_ENV") == "production":
        log.error("Refusing to start: AGRIPLEX_AI_TOKEN is the default or shorter than 24 characters.")
        raise SystemExit(1)
    if weak:
        log.warning("Using a weak AGRIPLEX_AI_TOKEN; this is only allowed outside production.")
    server = ThreadingHTTPServer((HOST, PORT), Handler)
    log.info("Agriplex AI service on http://%s:%d (backend: %s)", HOST, PORT, "claude" if use_claude() else "heuristic")
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass


if __name__ == "__main__":
    main()
