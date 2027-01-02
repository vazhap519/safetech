"""Build a private, read-only Filament snapshot from paired offline JSON copies."""
import argparse
import json
import math
import os
import re
from datetime import datetime
from pathlib import Path


def unique(pairs):
    obj = dict(pairs)
    if len(obj) != len(pairs):
        raise ValueError("duplicate key")
    return obj


def load(path):
    with path.open("rb") as stream:
        raw = stream.read(4_194_305)
        if len(raw) > 4_194_304:
            raise ValueError("oversize")
        return json.loads(raw, object_pairs_hook=unique)


def metrics(cfo, coo):
    def amounts(source):
        result = {}
        for period in ("daily", "monthly"):
            amount = source[period]
            if type(amount) not in (float, int) or amount < 0 or not math.isfinite(amount):
                raise ValueError("invalid amount")
            result[period] = amount
        return result

    usage = amounts(cfo["recorded_ai_usage_usd"])
    exposure = cfo["reservation_exposure_usd"]
    unresolved = cfo["unresolved_reservations"]
    if (exposure is None) != (unresolved is None):
        raise ValueError("incomplete ledger")
    if exposure is not None:
        exposure = amounts(exposure)
        if type(unresolved) is not int or unresolved < 0:
            raise ValueError("invalid reservation count")
    unread = coo["unread_internal_messages_for_roles"]
    if unread is not None:
        unread = {key: unread[key] for key in ("ceo", "cfo", "coo", "automation-security-engineer")}
        if any(type(n) is not int or n < 0 for n in unread.values()):
            raise ValueError("invalid unread count")
    return {"recorded_ai_usage_usd": usage, "reservation_exposure_usd": exposure,
            "unresolved_reservations": unresolved}, unread


def project(report, registry, include_metrics=False):
    ceo = report["ceo"]
    coo = report["coo"]
    tasks = coo["task_counts_by_agent"]
    owners = registry["skills"]
    flags = report["automation-security-engineer"]["original_stop_flags"]
    stops = {k: flags[k] for k in ("STOP", "ADS_STOP", "EMAIL_STOP", "LOCAL_STOP")}
    if not (report["version"] == 1 and report["scope"] == "READ_ONLY_MANAGEMENT; NO_AI; NO_TASK_EXECUTION"
            and ceo["registry_verified"] is True and ceo["registered_agents"] == 20
            and coo["execution_allowed_by_this_tool"] is False
            and report["cfo"]["paid_ai_disabled"] is True and all(v is True for v in stops.values())
            and isinstance(tasks, dict) and isinstance(registry["agents"], dict)
            and len(tasks) == 20 and tasks.keys() == registry["agents"].keys()
            and isinstance(owners, dict) and len(owners) == ceo["specializations"]
            and all(re.fullmatch(r"[a-zA-Z0-9_.-]{1,128}", k) and v in tasks for k, v in owners.items())):
        raise ValueError("inconsistent team")
    statuses = set("pending queued active partial completed failed cancelled blocked idle unread read reserved settled unknown overrun other".split())
    if not {"ceo", "cfo", "coo", "automation-security-engineer"}.issubset(tasks):
        raise ValueError("missing role")
    for agent, counts in tasks.items():
        if not re.fullmatch(r"[a-z0-9-]{1,100}", agent) or not isinstance(counts, dict):
            raise ValueError("invalid agent")
        if not counts.keys() <= statuses or any(type(n) is not int or n < 0 for n in counts.values()):
            raise ValueError("invalid counts")
    if any(type(ceo[k]) is not int or ceo[k] < 0 for k in ("specializations", "orphan_tasks", "registered_agents")):
        raise ValueError("invalid totals")
    if datetime.fromisoformat(report["generated_at"]).tzinfo is None:
        raise ValueError("missing timezone")
    result = {
        "version": 1, "scope": report["scope"], "generated_at": report["generated_at"],
        "ceo": {k: ceo[k] for k in ("registered_agents", "registry_verified", "specializations", "orphan_tasks")},
        "coo": {"task_counts_by_agent": tasks, "execution_allowed_by_this_tool": False},
        "cfo": {"paid_ai_disabled": True},
        "automation-security-engineer": {"original_stop_flags": stops},
        "skill_owners": owners,
    }
    if include_metrics:
        finance, unread = metrics(report["cfo"], coo)
        result["cfo"].update(finance)
        result["coo"]["unread_internal_messages_for_roles"] = unread
    return result


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    for arg in ("snapshot", "registry", "output"):
        parser.add_argument(arg, type=Path)
    parser.add_argument("--include-metrics", action="store_true")
    args = parser.parse_args()
    try:
        data = json.dumps(project(load(args.snapshot), load(args.registry), args.include_metrics), ensure_ascii=False).encode()
        if len(data) > 131072:
            raise ValueError("oversize")
        with os.fdopen(os.open(args.output, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), "wb") as out:
            out.write(data)
    except (OverflowError, OSError, KeyError, TypeError, ValueError, RecursionError):
        parser.exit(1, "ექსპორტი ვერ შესრულდა. შეამოწმეთ მონაცემები და გამოიყენეთ ახალი ფაილის სახელი.\n")
