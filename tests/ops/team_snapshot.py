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

    def export(self):
        (self.root / "snapshot").write_text(json.dumps(self.report))
        (self.root / "registry").write_text(json.dumps(self.registry))
        return subprocess.run([sys.executable, SCRIPT, "snapshot", "registry", "export"],
                              cwd=self.root, capture_output=True).returncode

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
