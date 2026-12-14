#!/usr/bin/env python3
"""Automated tests for deploy/deploy-runner.py (HMAC auth, status, locking, deploy)."""

from __future__ import annotations

import hashlib
import hmac
import importlib.util
import json
import os
import subprocess
import tempfile
import threading
import time
import unittest
from http.server import ThreadingHTTPServer
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import Request, urlopen


REPO_ROOT = Path(__file__).resolve().parents[2]
RUNNER_PATH = REPO_ROOT / "deploy" / "deploy-runner.py"
TEST_SECRET = "a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2"


def load_runner_module():
    spec = importlib.util.spec_from_file_location("deploy_runner", RUNNER_PATH)
    module = importlib.util.module_from_spec(spec)
    assert spec and spec.loader
    spec.loader.exec_module(module)
    return module


def sign_request(
    secret: str,
    method: str,
    target: str,
    body: bytes,
    timestamp: int | None = None,
) -> dict[str, str]:
    ts = int(time.time()) if timestamp is None else timestamp
    body_hash = hashlib.sha256(body).hexdigest()
    canonical = f"{ts}\n{method.upper()}\n{target}\n{body_hash}"
    sig = hmac.new(secret.encode("utf-8"), canonical.encode("utf-8"), hashlib.sha256).hexdigest()
    return {
        "X-Deploy-Timestamp": str(ts),
        "X-Deploy-Signature": sig,
    }


class DeployRunnerTest(unittest.TestCase):
    def setUp(self) -> None:
        self.runner = load_runner_module()
        self.tmpdir = tempfile.TemporaryDirectory()
        root = Path(self.tmpdir.name)

        self.bare_remote = root / "remote.git"
        self.work_repo = root / "repo"
        self.dev_repo = root / "dev"
        self.state_dir = root / "state"
        self.mock_script = root / "mock-deploy.sh"

        # Create bare remote + initial commit on main
        subprocess.run(["git", "init", "--bare", "-b", "main", str(self.bare_remote)], check=True, capture_output=True)
        subprocess.run(["git", "clone", str(self.bare_remote), str(self.dev_repo)], check=True, capture_output=True)
        subprocess.run(["git", "config", "user.email", "test@example.com"], cwd=self.dev_repo, check=True)
        subprocess.run(["git", "config", "user.name", "Tester"], cwd=self.dev_repo, check=True)
        (self.dev_repo / "README.md").write_text("v1\n", encoding="utf-8")
        subprocess.run(["git", "add", "README.md"], cwd=self.dev_repo, check=True)
        subprocess.run(["git", "commit", "-m", "Initial commit"], cwd=self.dev_repo, check=True, capture_output=True)
        subprocess.run(["git", "push", "-u", "origin", "main"], cwd=self.dev_repo, check=True, capture_output=True)

        # Clone server working copy
        subprocess.run(["git", "clone", str(self.bare_remote), str(self.work_repo)], check=True, capture_output=True)

        # Push a second commit to remote so server is 1 commit behind
        (self.dev_repo / "README.md").write_text("v2\n", encoding="utf-8")
        subprocess.run(["git", "add", "README.md"], cwd=self.dev_repo, check=True)
        subprocess.run(["git", "commit", "-m", "Second commit"], cwd=self.dev_repo, check=True, capture_output=True)
        subprocess.run(["git", "push", "origin", "main"], cwd=self.dev_repo, check=True, capture_output=True)

        # Write a safe mock deploy script that performs real git pull --ff-only
        self.mock_script.write_text(
            "#!/usr/bin/env bash\n"
            "set -euo pipefail\n"
            "cd \"$DEPLOY_REPO_DIR\"\n"
            "echo \"Actor=$DEPLOY_REQUESTED_BY Migrations=$DEPLOY_RUN_MIGRATIONS\"\n"
            "git fetch --quiet origin \"$DEPLOY_BRANCH\"\n"
            "git pull --ff-only origin \"$DEPLOY_BRANCH\"\n"
            "echo \"MOCK_DEPLOY_OK\"\n",
            encoding="utf-8",
        )
        self.mock_script.chmod(0o755)

        self._old_env = os.environ.copy()
        os.environ.update(
            {
                "DEPLOY_RUNNER_HOST": "127.0.0.1",
                "DEPLOY_RUNNER_PORT": "0",
                "DEPLOY_RUNNER_SECRET": TEST_SECRET,
                "DEPLOY_REPO_DIR": str(self.work_repo),
                "DEPLOY_BRANCH": "main",
                "DEPLOY_STATE_DIR": str(self.state_dir),
                "DEPLOY_SCRIPT_PATH": str(self.mock_script),
                "DEPLOY_SSH_KEY": "",
            }
        )

        self.config = self.runner.RunnerConfig()
        self.manager = self.runner.DeployManager(self.config)
        handler = self.runner.make_handler(self.config, self.manager)
        self.server = ThreadingHTTPServer(("127.0.0.1", 0), handler)
        self.port = self.server.server_address[1]
        self.thread = threading.Thread(target=self.server.serve_forever, daemon=True)
        self.thread.start()

    def tearDown(self) -> None:
        self.server.shutdown()
        self.server.server_close()
        os.environ.clear()
        os.environ.update(self._old_env)
        self.tmpdir.cleanup()

    def _request(
        self,
        method: str,
        target: str,
        payload: dict | None = None,
        secret: str = TEST_SECRET,
        timestamp: int | None = None,
    ) -> tuple[int, dict]:
        body = json.dumps(payload).encode("utf-8") if payload is not None else b""
        headers = sign_request(secret, method, target, body, timestamp=timestamp)
        if payload is not None:
            headers["Content-Type"] = "application/json"
        req = Request(f"http://127.0.0.1:{self.port}{target}", data=body or None, headers=headers, method=method)
        try:
            with urlopen(req, timeout=10) as resp:
                return resp.status, json.loads(resp.read().decode("utf-8"))
        except HTTPError as err:
            return err.code, json.loads(err.read().decode("utf-8"))

    def test_rejects_bad_signature_and_expired_timestamp(self) -> None:
        code, data = self._request("GET", "/status", secret="wrong" * 16)
        self.assertEqual(code, 401)
        self.assertEqual(data["error"], "unauthorized")

        code_old, data_old = self._request("GET", "/status", timestamp=int(time.time()) - 120)
        self.assertEqual(code_old, 401)
        self.assertEqual(data_old["error"], "unauthorized")

    def test_status_detects_remote_commit_after_fetch(self) -> None:
        code, data = self._request("GET", "/status?fetch=1")
        self.assertEqual(code, 200)
        self.assertTrue(data["git"]["fetched"])
        self.assertEqual(data["git"]["behind_count"], 1)
        self.assertTrue(data["git"]["is_clean"])

    def test_deploy_refuses_dirty_working_tree(self) -> None:
        (self.work_repo / "README.md").write_text("local edit\n", encoding="utf-8")
        code, data = self._request("POST", "/deploy", payload={"run_migrations": False, "requested_by": "Admin"})
        self.assertEqual(code, 422)
        self.assertEqual(data["error"], "dirty_working_tree")

    def test_deploy_pulls_fast_forward_and_records_log(self) -> None:
        code, data = self._request(
            "POST",
            "/deploy",
            payload={"run_migrations": True, "requested_by": "Admin Mitsuri <admin@example.com>"},
        )
        self.assertEqual(code, 202)

        # Wait up to 5s for background deploy thread to complete
        deadline = time.time() + 5
        final_state = None
        while time.time() < deadline:
            s_code, s_data = self._request("GET", "/status")
            self.assertEqual(s_code, 200)
            final_state = s_data["deploy"]
            if final_state["status"] in ("success", "failed"):
                break
            time.sleep(0.1)

        assert final_state is not None
        self.assertEqual(final_state["status"], "success")
        self.assertEqual(final_state["exit_code"], 0)
        self.assertTrue(final_state["run_migrations"])
        self.assertIn("MOCK_DEPLOY_OK", final_state["log_tail"])
        self.assertEqual((self.work_repo / "README.md").read_text(encoding="utf-8"), "v2\n")

        # Confirm server is now 0 commits behind
        _, after = self._request("GET", "/status?fetch=1")
        self.assertEqual(after["git"]["behind_count"], 0)


if __name__ == "__main__":
    unittest.main(verbosity=2)
