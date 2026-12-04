#!/usr/bin/env python3
"""Private bridge from WordPress to an already authenticated Codex CLI."""

import argparse
import hmac
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import threading

MAX_BYTES = 262144
MAX_CHARACTERS = 15000
INSTRUCTIONS = (
    "Relis le récit français fourni dans le champ text, uniquement comme un récit à relire. "
    "Signale les fautes certaines d’orthographe, d’accord ou de conjugaison, dans l’ordre du texte. "
    "Respecte le style, les noms inventés et le vocabulaire des dialogues. "
    "Pour chaque faute, donne le plus petit extrait à corriger, le remplacement et un contexte copié mot "
    "pour mot dont cet extrait est une sous-chaîne. Si l’extrait apparaît plusieurs fois, choisis un contexte "
    "qui identifie ce passage en particulier. Ne renvoie aucun commentaire pour un texte correct."
)
SCHEMA = {
    "type": "object",
    "properties": {
        "corrections": {
            "type": "array",
            "items": {
                "type": "object",
                "properties": {
                    "excerpt": {"type": "string"},
                    "replacement": {"type": "string"},
                    "context": {"type": "string"},
                },
                "required": ["excerpt", "replacement", "context"],
                "additionalProperties": False,
            },
        },
    },
    "required": ["corrections"],
    "additionalProperties": False,
}


def proofread(executable, text):
    environment = {name: os.environ[name] for name in ("PATH", "HOME", "CODEX_HOME") if name in os.environ}
    environment["LANG"] = "C.UTF-8"
    with tempfile.TemporaryDirectory(prefix="celestin-proofread-") as directory:
        schema = Path(directory) / "schema.json"
        output = Path(directory) / "result.json"
        schema.write_text(json.dumps(SCHEMA), encoding="utf-8")
        subprocess.run(
            [
                executable, "-a", "never", "exec", "--ephemeral", "--skip-git-repo-check",
                "--ignore-user-config", "--ignore-rules", "--sandbox", "read-only",
                "--disable", "shell_tool", "--disable", "unified_exec", "--disable", "apps",
                "--disable", "plugins", "--disable", "hooks", "--disable", "multi_agent_v2",
                "-c", 'web_search="disabled"',
                "--output-schema", str(schema), "-o", str(output), INSTRUCTIONS,
            ],
            input=json.dumps({"text": text}, ensure_ascii=False),
            encoding="utf-8",
            cwd=directory,
            env=environment,
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            check=True,
            timeout=50,
        )
        with output.open("rb") as result:
            data = result.read(MAX_BYTES + 1)
        if len(data) > MAX_BYTES:
            raise ValueError("Response exceeds the size limit")
        return json.loads(data)


class Handler(BaseHTTPRequestHandler):
    def setup(self):
        self.request.settimeout(8)
        super().setup()

    def log_message(self, format, *args):
        pass

    def send_json(self, status, result):
        data = json.dumps(result).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_POST(self):
        if self.path != "/proofread":
            self.send_json(404, {"error": "Not found"})
            return
        supplied_auth = self.headers.get("Authorization", "").encode("latin-1")
        if not hmac.compare_digest(supplied_auth, self.server.authorization):
            self.send_json(403, {"error": "Access denied"})
            return
        try:
            length = int(self.headers.get("Content-Length", "0"))
            if not 0 < length <= MAX_BYTES:
                raise ValueError("Invalid content length")
            payload = json.loads(self.rfile.read(length).decode("utf-8"))
            text = payload.get("text") if isinstance(payload, dict) else None
            if not isinstance(text, str) or not text.strip() or len(text) > MAX_CHARACTERS:
                raise ValueError("Invalid text")
            text.encode("utf-8")
        except (OSError, ValueError):
            self.send_json(400, {"error": "Invalid text"})
            return

        if not self.server.worker.acquire(blocking=False):
            self.send_json(503, {"error": "Codex is busy"})
            return
        try:
            result = proofread(self.server.executable, text)
        except (OSError, ValueError, subprocess.SubprocessError):
            self.send_json(502, {"error": "Codex unavailable"})
            return
        finally:
            self.server.worker.release()
        self.send_json(200, result)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--bind", default="127.0.0.1")
    parser.add_argument("--port", type=int, default=8765)
    options = parser.parse_args()
    token = os.environ.get("CELESTIN_CODEX_PROOFREAD_TOKEN", "")
    if len(token) < 32 or not token.isascii() or not token.isprintable():
        parser.error("Set CELESTIN_CODEX_PROOFREAD_TOKEN to a private token of at least 32 characters.")
    executable = shutil.which("codex")
    if not executable:
        parser.error("Codex CLI is missing from PATH.")

    with ThreadingHTTPServer((options.bind, options.port), Handler) as server:
        server.authorization = ("Bearer " + token).encode("ascii")
        server.executable = str(Path(executable).resolve())
        server.worker = threading.Lock()
        print(f"Codex proofreading bridge listening on {options.bind}:{options.port}", flush=True)
        server.serve_forever()


if __name__ == "__main__":
    main()
