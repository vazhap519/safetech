"""Exercise the workflow with synthetic responses. No live requests or deployment credentials."""
import json
import os
from pathlib import Path
import subprocess
import tempfile
import textwrap
import unittest

ROOT = Path(__file__).resolve().parents[2]
WORKFLOW = (ROOT / ".github/workflows/production-health.yml").read_text()
GATE = textwrap.dedent(WORKFLOW.split("php <<'PHP'\n", 1)[1].split("\n          PHP\n", 1)[0])
SHA = "a" * 40


class HealthGate(unittest.TestCase):
    def check(self, expected, **changes):
        payload = dict(status="ok", database="ok", commit=SHA, system=dict(status="ok"),
                       queue=dict(status="ok", worker_status="ok", failed=0))
        payload.update(changes)
        with tempfile.TemporaryDirectory() as directory:
            data = Path(directory) / "health.json"
            data.write_text(json.dumps(payload))
            summary = Path(directory) / "summary.md"
            result = subprocess.run(
                ["php"], input=GATE.replace("/tmp/safetech-health.json", str(data)),
                text=True, capture_output=True, env=dict(os.environ, EXPECTED_SHA=SHA,
                    HOME_STATUS="200", API_STATUS="200", HOME_TOTAL="1", API_TOTAL="1",
                    MAX_HOME_TOTAL_SECONDS="5", MAX_API_TOTAL_SECONDS="3",
                    GITHUB_STEP_SUMMARY=str(summary)),
            )
            self.assertEqual(result.returncode, int(bool(expected)), result.stderr)
            self.assertTrue(summary.exists())
            if expected:
                self.assertIn(expected, summary.read_text())
                self.assertIn("::error::", result.stdout)

    def test_http_failures_reach_diagnostics_without_exposing_response_body(self):
        script = textwrap.dedent(WORKFLOW.split("run: |\n", 1)[1])
        for status, body, expected in [
            ("503", '{"database":"unavailable","status":"private-marker","commit":"private-marker","queue":{"pending":"private-marker"}}', "Database health is unavailable"),
            ("502", "<html>private-marker</html>", "invalid JSON"),
            ("503", json.dumps(dict(status="ok", database="ok", commit=SHA, system=dict(status="ok"),
                                    queue=dict(status="ok", worker_status="ok", failed=0))), "HTTP 503"),
        ]:
            with self.subTest(status=status, expected=expected), tempfile.TemporaryDirectory() as directory:
                summary = Path(directory) / "summary.md"
                stub = r"""
curl() {
    local fail=0 output
    while (( $# )); do
        case "$1" in
            --fail) fail=1 ;;
            --output) shift; output="$1" ;;
        esac
        shift
    done
    if [[ "$output" == *.html ]]; then
        echo '200 0.1 0.2'
        return 0
    fi
    if (( fail )); then return 22; fi
    printf '%s' "$BODY" > "$output"
    echo "$STATUS 0.1 0.2"
}
"""
                result = subprocess.run(
                    ["bash"], input=stub + script.replace("/tmp/", directory + "/"),
                    text=True, capture_output=True, env=dict(os.environ, STATUS=status, BODY=body,
                        EXPECTED_SHA=SHA, GITHUB_RUN_ID="1", SITE_URL="https://test.invalid",
                        API_HEALTH_URL="https://test.invalid/api", MAX_HOME_TOTAL_SECONDS="5",
                        MAX_API_TOTAL_SECONDS="3", GITHUB_STEP_SUMMARY=str(summary)),
                )
                self.assertEqual(result.returncode, 1, result.stderr)
                report = summary.read_text()
                self.assertIn(expected, report)
                self.assertIn("HTTP " + status, result.stdout)
                self.assertNotIn("private-marker", report + result.stdout + result.stderr)

    def test_healthy(self):
        self.check(None)

    def test_sync_queue(self):
        self.check(None, queue=dict(status="not_applicable", worker_status="not_applicable"))

    def test_system_degraded(self):
        self.check("System health", status="degraded", system=dict(status="degraded"))

    def test_unexplained_degradation(self):
        self.check("Overall health", status="degraded")

    def test_stale_worker(self):
        self.check("Worker health", status="degraded", queue=dict(status="ok", worker_status="stale"))

    def test_release_mismatch(self):
        self.check("Production is stale", commit="b" * 40)

    def test_invalid_failed_count(self):
        self.check("count is missing or invalid", queue=dict(status="ok", worker_status="ok", failed="unknown"))

    def test_failed_jobs(self):
        self.check("failed job", queue=dict(status="ok", worker_status="ok", failed=1))


if __name__ == "__main__":
    unittest.main()
