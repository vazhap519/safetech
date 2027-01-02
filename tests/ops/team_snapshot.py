import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

SCRIPT = Path(__file__).resolve().parents[2] / "scripts/prepare-team-snapshot.py"


class ExportTest(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.root = Path(temp.name)
        self.output = self.root / "export"
        names = ["ceo", "coo", "cfo", "automation-security-engineer"] + [f"worker-{i}" for i in range(16)]
        self.registry = {"agents": dict.fromkeys(names, {"ignored": "private-marker"}),
                         "skills": {f"skill-{i}": names[i % 20] for i in range(187)}}
        self.report = {
            "version": 1, "scope": "READ_ONLY_MANAGEMENT; NO_AI; NO_TASK_EXECUTION",
            "generated_at": "2025-01-01T00:00:00+04:00",
            "ceo": {"registered_agents": 20, "registry_verified": True, "specializations": 187, "orphan_tasks": 0},
            "coo": {"task_counts_by_agent": dict.fromkeys(names, {}), "execution_allowed_by_this_tool": False},
            "cfo": {"paid_ai_disabled": True, "ignored": "private-marker"},
            "automation-security-engineer": {"original_stop_flags": dict.fromkeys(
                ["STOP", "ADS_STOP", "EMAIL_STOP", "LOCAL_STOP"], True)},
        }

    def export(self, *options):
        (self.root / "snapshot").write_text(json.dumps(self.report))
        (self.root / "registry").write_text(json.dumps(self.registry))
        return subprocess.run([sys.executable, SCRIPT, "snapshot", "registry", "export", *options],
                              cwd=self.root, capture_output=True).returncode

    def add_metrics(self):
        self.report["cfo"].update(recorded_ai_usage_usd={"daily": 0.1, "monthly": 1, "extra": "private-marker"},
                                  reservation_exposure_usd=None, unresolved_reservations=None)
        self.report["coo"]["unread_internal_messages_for_roles"] = dict.fromkeys(
            ["ceo", "cfo", "coo", "automation-security-engineer"], 0)

    def test_metrics_require_opt_in(self):
        self.add_metrics()
        self.assertEqual(self.export(), 0)
        data = json.loads(self.output.read_text())
        self.assertEqual(data["cfo"], {"paid_ai_disabled": True})
        self.assertNotIn("unread_internal_messages_for_roles", data["coo"])

    def test_metrics_preserve_missing_ledger_and_filter_fields(self):
        self.add_metrics()
        self.assertEqual(self.export("--include-metrics"), 0)
        self.assertNotIn("private-marker", self.output.read_text())
        data = json.loads(self.output.read_text())
        self.assertIsNone(data["cfo"]["reservation_exposure_usd"])
        self.assertEqual(data["cfo"]["recorded_ai_usage_usd"]["daily"], 0.1)
        self.assertEqual(data["coo"]["unread_internal_messages_for_roles"]["ceo"], 0)

    def test_invalid_metrics(self):
        self.add_metrics()
        for value in (True, -1, float("inf"), "1"):
            self.report["cfo"]["recorded_ai_usage_usd"]["daily"] = value
            self.assertNotEqual(self.export("--include-metrics"), 0)
            self.assertFalse(self.output.exists())

    def test_separate_ledgers(self):
        self.add_metrics()
        self.report["cfo"]["reservation_exposure_usd"] = {"daily": 0.15, "monthly": 1.2}
        self.assertNotEqual(self.export("--include-metrics"), 0)
        self.report["cfo"]["unresolved_reservations"] = 1
        self.assertEqual(self.export("--include-metrics"), 0)
        data = json.loads(self.output.read_text())["cfo"]
        self.assertEqual(data["reservation_exposure_usd"]["daily"], 0.15)
        self.assertEqual(data["recorded_ai_usage_usd"]["daily"], 0.1)

    def test_private_projection_and_no_overwrite(self):
        self.assertEqual(self.export(), 0)
        self.assertNotIn("private-marker", self.output.read_text())
        self.assertEqual(json.loads(self.output.read_text())["skill_owners"], self.registry["skills"])
        self.assertEqual(self.output.stat().st_mode & 0o077, 0)
        self.assertNotEqual(self.export(), 0)

    def test_disabled_stop(self):
        self.report["automation-security-engineer"]["original_stop_flags"]["STOP"] = False
        self.assertNotEqual(self.export(), 0)
        self.assertFalse(self.output.exists())

    def test_private_fields_in_status_counts_are_rejected(self):
        self.report["coo"]["task_counts_by_agent"]["ceo"] = {"private-marker": 1}
        self.assertNotEqual(self.export(), 0)
        self.assertFalse(self.output.exists())

    def test_unknown_owner(self):
        self.registry["skills"]["skill-0"] = "missing"
        self.assertNotEqual(self.export(), 0)
        self.assertFalse(self.output.exists())

    def test_different_registry(self):
        del self.registry["agents"]["ceo"]
        self.assertNotEqual(self.export(), 0)
        self.assertFalse(self.output.exists())


if __name__ == "__main__":
    unittest.main()
