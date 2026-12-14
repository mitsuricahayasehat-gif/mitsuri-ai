#!/usr/bin/env python3
"""
Mitsuri AI Host Deploy Runner (zero-dependency Python 3).

Runs on the Ubuntu host as a systemd service, bound strictly to the internal
Docker bridge gateway IP (or 127.0.0.1). Exposes only two fixed, HMAC-authenticated
endpoints:
  - GET  /status[?fetch=1]
  - POST /deploy

Never accepts arbitrary shell commands, paths, or branches from HTTP requests.
"""

from __future__ import annotations

import datetime
import fcntl
import hashlib
import hmac
import json
import os
import re
import subprocess
import sys
import threading
import time
from http import HTTPStatus
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from typing import Any
from urllib.parse import parse_qs, urlsplit


MAX_BODY_BYTES = 4096
TIMESTAMP_WINDOW_SECONDS = 60
MAX_LOG_TAIL_BYTES = 16384


def utc_now_iso() -> str:
    return datetime.datetime.now(datetime.timezone.utc).isoformat()


def sanitize_actor(value: Any) -> str:
    if not isinstance(value, str):
        return "admin"
    cleaned = re.sub(r"[\r\n\t]+", " ", value).strip()
    cleaned = re.sub(r"[^A-Za-z0-9 @._<>()-]", "", cleaned)
    return cleaned[:120] or "admin"


class RunnerConfig:
    def __init__(self) -> None:
        self.host = os.environ.get("DEPLOY_RUNNER_HOST", "127.0.0.1").strip()
        self.port = int(os.environ.get("DEPLOY_RUNNER_PORT", "9099"))
        self.secret = os.environ.get("DEPLOY_RUNNER_SECRET", "").strip()
        self.repo_dir = Path(os.environ.get("DEPLOY_REPO_DIR", "/opt/mitsuri-ai")).resolve()
        self.branch = os.environ.get("DEPLOY_BRANCH", "main").strip()
        self.ssh_key = os.environ.get("DEPLOY_SSH_KEY", "").strip()
        self.state_dir = Path(os.environ.get("DEPLOY_STATE_DIR", "/var/lib/mitsuri-deploy")).resolve()
        self.laravel_service = os.environ.get("DEPLOY_LARAVEL_SERVICE", "laravel").strip()
        default_script = self.repo_dir / "deploy" / "deploy.sh"
        self.script_path = Path(os.environ.get("DEPLOY_SCRIPT_PATH", str(default_script))).resolve()

        if len(self.secret) < 32:
            raise SystemExit(
                "ERROR: DEPLOY_RUNNER_SECRET must be set and at least 32 characters long."
            )
        if not re.fullmatch(r"[A-Za-z0-9._/-]+", self.branch):
            raise SystemExit(f"ERROR: Invalid DEPLOY_BRANCH: {self.branch!r}")
        if not re.fullmatch(r"[A-Za-z0-9._-]+", self.laravel_service):
            raise SystemExit(
                f"ERROR: Invalid DEPLOY_LARAVEL_SERVICE: {self.laravel_service!r}"
            )
        if self.host == "0.0.0.0":
            raise SystemExit(
                "ERROR: Refusing to bind to 0.0.0.0. Bind strictly to 127.0.0.1 or the internal Docker bridge gateway IP."
            )

        self.state_dir.mkdir(parents=True, exist_ok=True)
        self.state_file = self.state_dir / "state.json"
        self.log_file = self.state_dir / "last-deploy.log"
        self.lock_file = self.state_dir / "deploy.lock"


class DeployManager:
    def __init__(self, config: RunnerConfig) -> None:
        self.config = config
        self._state_lock = threading.Lock()

    def _git_env(self) -> dict[str, str]:
        env = os.environ.copy()
        if self.config.ssh_key:
            env["GIT_SSH_COMMAND"] = (
                f"ssh -i {self.config.ssh_key} -o IdentitiesOnly=yes -o BatchMode=yes"
            )
        return env

    def _run_git(self, args: list[str], timeout: int = 20) -> subprocess.CompletedProcess[str]:
        return subprocess.run(
            ["git", *args],
            cwd=str(self.config.repo_dir),
            env=self._git_env(),
            capture_output=True,
            text=True,
            timeout=timeout,
            check=False,
        )

    def read_state(self) -> dict[str, Any]:
        with self._state_lock:
            if not self.config.state_file.exists():
                state: dict[str, Any] = {
                    "status": "idle",
                    "started_at": None,
                    "finished_at": None,
                    "requested_by": None,
                    "run_migrations": False,
                    "exit_code": None,
                    "from_commit": None,
                    "to_commit": None,
                }
            else:
                try:
                    state = json.loads(self.config.state_file.read_text(encoding="utf-8"))
                except (OSError, json.JSONDecodeError):
                    state = {"status": "unknown"}

            state["log_tail"] = self._read_log_tail()
            return state

    def _write_state(self, state: dict[str, Any]) -> None:
        with self._state_lock:
            tmp = self.config.state_file.with_suffix(".json.tmp")
            tmp.write_text(json.dumps(state, indent=2), encoding="utf-8")
            os.replace(tmp, self.config.state_file)

    def _read_log_tail(self) -> str:
        if not self.config.log_file.exists():
            return ""
        try:
            data = self.config.log_file.read_bytes()
            if len(data) > MAX_LOG_TAIL_BYTES:
                data = data[-MAX_LOG_TAIL_BYTES:]
            return data.decode("utf-8", errors="replace")
        except OSError:
            return ""

    def get_git_status(self, fetch: bool = False) -> dict[str, Any]:
        fetched = False
        fetch_error: str | None = None

        if fetch:
            res = self._run_git(["fetch", "--quiet", "origin", self.config.branch], timeout=30)
            if res.returncode == 0:
                fetched = True
            else:
                fetch_error = (res.stderr or res.stdout or "git fetch failed").strip()[:400]

        branch = self._run_git(["rev-parse", "--abbrev-ref", "HEAD"]).stdout.strip()
        local_commit = self._run_git(["rev-parse", "HEAD"]).stdout.strip()
        local_meta = self._run_git(["log", "-1", "--format=%h%x1f%s%x1f%cI", "HEAD"]).stdout.strip()
        local_parts = local_meta.split("\x1f") if local_meta else ["", "", ""]

        remote_ref = f"origin/{self.config.branch}"
        remote_rev = self._run_git(["rev-parse", "--verify", remote_ref])
        if remote_rev.returncode == 0:
            remote_commit = remote_rev.stdout.strip()
            remote_meta = self._run_git(
                ["log", "-1", "--format=%h%x1f%s%x1f%cI", remote_ref]
            ).stdout.strip()
            remote_parts = remote_meta.split("\x1f") if remote_meta else ["", "", ""]
            counts_raw = self._run_git(
                ["rev-list", "--left-right", "--count", f"HEAD...{remote_ref}"]
            ).stdout.strip()
            parts = counts_raw.split()
            ahead_count = int(parts[0]) if len(parts) == 2 else 0
            behind_count = int(parts[1]) if len(parts) == 2 else 0
        else:
            remote_commit = None
            remote_parts = [None, None, None]
            ahead_count = 0
            behind_count = 0

        porcelain = self._run_git(["status", "--porcelain"]).stdout
        dirty_lines = [line for line in porcelain.splitlines() if line.strip()]

        return {
            "branch": branch,
            "expected_branch": self.config.branch,
            "local_commit": local_commit,
            "local_short": local_parts[0] if len(local_parts) > 0 else "",
            "local_subject": local_parts[1] if len(local_parts) > 1 else "",
            "local_date": local_parts[2] if len(local_parts) > 2 else "",
            "remote_commit": remote_commit,
            "remote_short": remote_parts[0] if len(remote_parts) > 0 else None,
            "remote_subject": remote_parts[1] if len(remote_parts) > 1 else None,
            "remote_date": remote_parts[2] if len(remote_parts) > 2 else None,
            "ahead_count": ahead_count,
            "behind_count": behind_count,
            "is_clean": len(dirty_lines) == 0,
            "dirty_files": dirty_lines[:20],
            "fetched": fetched,
            "fetch_error": fetch_error,
        }

    def start_deploy(self, run_migrations: bool, requested_by: str) -> tuple[int, dict[str, Any]]:
        actor = sanitize_actor(requested_by)

        lock_fh = open(self.config.lock_file, "a+", encoding="utf-8")
        try:
            fcntl.flock(lock_fh.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            lock_fh.close()
            return (
                HTTPStatus.CONFLICT,
                {
                    "error": "deploy_in_progress",
                    "message": "Proses deploy lain sedang berjalan. Tunggu hingga selesai.",
                    "deploy": self.read_state(),
                },
            )

        # Pre-flight checks before launching background deploy
        git_info = self.get_git_status(fetch=False)
        if git_info["branch"] != self.config.branch:
            fcntl.flock(lock_fh.fileno(), fcntl.LOCK_UN)
            lock_fh.close()
            return (
                HTTPStatus.UNPROCESSABLE_ENTITY,
                {
                    "error": "wrong_branch",
                    "message": f"Branch server saat ini '{git_info['branch']}', harus '{self.config.branch}'.",
                    "git": git_info,
                },
            )

        if not git_info["is_clean"]:
            fcntl.flock(lock_fh.fileno(), fcntl.LOCK_UN)
            lock_fh.close()
            return (
                HTTPStatus.UNPROCESSABLE_ENTITY,
                {
                    "error": "dirty_working_tree",
                    "message": "Working tree di server memiliki perubahan lokal yang belum bersih. Deploy dibatalkan.",
                    "git": git_info,
                },
            )

        if not self.config.script_path.is_file():
            fcntl.flock(lock_fh.fileno(), fcntl.LOCK_UN)
            lock_fh.close()
            return (
                HTTPStatus.INTERNAL_SERVER_ERROR,
                {
                    "error": "missing_script",
                    "message": "Script deploy tidak ditemukan di server.",
                },
            )

        state = {
            "status": "running",
            "started_at": utc_now_iso(),
            "finished_at": None,
            "requested_by": actor,
            "run_migrations": bool(run_migrations),
            "exit_code": None,
            "from_commit": git_info["local_commit"],
            "to_commit": None,
        }
        self._write_state(state)

        thread = threading.Thread(
            target=self._execute_deploy,
            args=(lock_fh, state, bool(run_migrations), actor),
            daemon=True,
        )
        thread.start()

        return (
            HTTPStatus.ACCEPTED,
            {
                "message": "Deploy dimulai.",
                "deploy": self.read_state(),
            },
        )

    def _execute_deploy(
        self,
        lock_fh: Any,
        state: dict[str, Any],
        run_migrations: bool,
        actor: str,
    ) -> None:
        exit_code = 1
        try:
            env = os.environ.copy()
            env.update(
                {
                    "DEPLOY_REPO_DIR": str(self.config.repo_dir),
                    "DEPLOY_BRANCH": self.config.branch,
                    "DEPLOY_LARAVEL_SERVICE": self.config.laravel_service,
                    "DEPLOY_RUN_MIGRATIONS": "1" if run_migrations else "0",
                    "DEPLOY_REQUESTED_BY": actor,
                    "DEPLOY_SSH_KEY": self.config.ssh_key,
                }
            )

            with open(self.config.log_file, "wb") as log_out:
                proc = subprocess.run(
                    ["/usr/bin/env", "bash", str(self.config.script_path)],
                    cwd=str(self.config.repo_dir),
                    env=env,
                    stdout=log_out,
                    stderr=subprocess.STDOUT,
                    timeout=300,
                    check=False,
                )
                exit_code = proc.returncode
        except subprocess.TimeoutExpired:
            with open(self.config.log_file, "ab") as log_out:
                log_out.write(b"\nERROR: Deploy timed out after 300 seconds.\n")
            exit_code = 124
        except Exception as exc:  # pragma: no cover
            with open(self.config.log_file, "ab") as log_out:
                log_out.write(f"\nERROR: Runner exception: {exc}\n".encode("utf-8", errors="replace"))
            exit_code = 1
        finally:
            to_commit = self._run_git(["rev-parse", "HEAD"]).stdout.strip() or state["from_commit"]
            final_state = {
                **state,
                "status": "success" if exit_code == 0 else "failed",
                "finished_at": utc_now_iso(),
                "exit_code": exit_code,
                "to_commit": to_commit,
            }
            self._write_state(final_state)
            try:
                fcntl.flock(lock_fh.fileno(), fcntl.LOCK_UN)
            finally:
                lock_fh.close()


def verify_hmac(
    secret: str,
    timestamp_header: str | None,
    signature_header: str | None,
    method: str,
    request_target: str,
    body: bytes,
) -> tuple[bool, str]:
    if not timestamp_header or not signature_header:
        return False, "Missing authentication headers."

    try:
        ts = int(timestamp_header.strip())
    except ValueError:
        return False, "Invalid timestamp header."

    now = int(time.time())
    if abs(now - ts) > TIMESTAMP_WINDOW_SECONDS:
        return False, "Timestamp outside allowed window."

    body_hash = hashlib.sha256(body).hexdigest()
    canonical = f"{ts}\n{method.upper()}\n{request_target}\n{body_hash}"
    expected = hmac.new(
        secret.encode("utf-8"),
        canonical.encode("utf-8"),
        hashlib.sha256,
    ).hexdigest()

    if not hmac.compare_digest(expected, signature_header.strip().lower()):
        return False, "Invalid signature."

    return True, "ok"


def make_handler(config: RunnerConfig, manager: DeployManager) -> type[BaseHTTPRequestHandler]:
    class DeployRequestHandler(BaseHTTPRequestHandler):
        def log_message(self, format: str, *args: Any) -> None:
            sys.stdout.write(
                f"[{utc_now_iso()}] {self.address_string()} - {format % args}\n"
            )
            sys.stdout.flush()

        def _send_json(self, status: int, payload: dict[str, Any]) -> None:
            body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
            self.send_response(status)
            self.send_header("Content-Type", "application/json; charset=utf-8")
            self.send_header("Content-Length", str(len(body)))
            self.send_header("Cache-Control", "no-store")
            self.end_headers()
            self.wfile.write(body)

        def _read_and_authenticate(self, method: str) -> bytes | None:
            content_length = int(self.headers.get("Content-Length", "0") or "0")
            if content_length < 0 or content_length > MAX_BODY_BYTES:
                self._send_json(
                    HTTPStatus.REQUEST_ENTITY_TOO_LARGE,
                    {"error": "payload_too_large", "message": "Request body too large."},
                )
                return None

            raw_body = self.rfile.read(content_length) if content_length > 0 else b""

            ok, reason = verify_hmac(
                config.secret,
                self.headers.get("X-Deploy-Timestamp"),
                self.headers.get("X-Deploy-Signature"),
                method,
                self.path,
                raw_body,
            )
            if not ok:
                self._send_json(
                    HTTPStatus.UNAUTHORIZED,
                    {"error": "unauthorized", "message": reason},
                )
                return None

            return raw_body

        def do_GET(self) -> None:
            raw_body = self._read_and_authenticate("GET")
            if raw_body is None:
                return

            parsed = urlsplit(self.path)
            if parsed.path != "/status":
                self._send_json(
                    HTTPStatus.NOT_FOUND,
                    {"error": "not_found", "message": "Endpoint not found."},
                )
                return

            query = parse_qs(parsed.query)
            fetch = query.get("fetch", ["0"])[0] in ("1", "true", "yes")

            self._send_json(
                HTTPStatus.OK,
                {
                    "git": manager.get_git_status(fetch=fetch),
                    "deploy": manager.read_state(),
                },
            )

        def do_POST(self) -> None:
            raw_body = self._read_and_authenticate("POST")
            if raw_body is None:
                return

            parsed = urlsplit(self.path)
            if parsed.path != "/deploy":
                self._send_json(
                    HTTPStatus.NOT_FOUND,
                    {"error": "not_found", "message": "Endpoint not found."},
                )
                return

            payload: dict[str, Any] = {}
            if raw_body:
                try:
                    decoded = json.loads(raw_body.decode("utf-8"))
                    if not isinstance(decoded, dict):
                        raise ValueError("JSON body must be an object.")
                    payload = decoded
                except (UnicodeDecodeError, json.JSONDecodeError, ValueError):
                    self._send_json(
                        HTTPStatus.BAD_REQUEST,
                        {"error": "invalid_json", "message": "Invalid JSON body."},
                    )
                    return

            run_migrations = bool(payload.get("run_migrations", False))
            requested_by = str(payload.get("requested_by", "admin"))

            status_code, response_data = manager.start_deploy(
                run_migrations=run_migrations,
                requested_by=requested_by,
            )
            self._send_json(status_code, response_data)

    return DeployRequestHandler


def main() -> None:
    config = RunnerConfig()
    manager = DeployManager(config)
    server = ThreadingHTTPServer((config.host, config.port), make_handler(config, manager))
    print(
        f"[{utc_now_iso()}] Mitsuri Deploy Runner listening on http://{config.host}:{config.port} "
        f"(repo={config.repo_dir}, branch={config.branch})",
        flush=True,
    )
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        server.server_close()


if __name__ == "__main__":
    main()
