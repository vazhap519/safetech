#!/usr/bin/env bash
# Run via bash /workspace/.php/audit local bash ../tests/ops/restore-drill.sh
set -euo pipefail
cd "$(dirname "$0")/../../back"
[[ ${APP_ENV:-} == audit && ${DB_CONNECTION:-} == sqlite && ${DB_DATABASE:-} == /workspace/.php/audit.sqlite ]]
[[ ! -e bootstrap/cache/config.php && -z $(ip route) && -z $(ip -6 route show default) ]]
umask 077
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
export DRILL_DIRECTORY="$work" APP_ENV=testing QUEUE_CONNECTION=database MAIL_MAILER=array
python3 - "$work" <<'PY'
import os, sqlite3, sys
source = sqlite3.connect("file:" + os.environ["DB_DATABASE"] + "?mode=ro", uri=True)
for table in ("users", "contact_leads", "jobs", "failed_jobs", "estimates"):
    if source.execute("SELECT count(*) FROM " + table).fetchone()[0]:
        raise SystemExit("Expected clean synthetic seed database")
source.backup(sqlite3.connect(sys.argv[1] + "/source.sqlite"))
PY
export DB_DATABASE="$work/source.sqlite"
php ../tests/ops/restore-drill.php prepare
python3 - "$work" <<'PY'
import pathlib, sqlite3, sys
root = pathlib.Path(sys.argv[1])
source, archive, restored = [sqlite3.connect(root / name) for name in
                             ("source.sqlite", "archive.sqlite", "restored.sqlite")]
source.backup(archive)
archive.close()
sqlite3.connect((root / "archive.sqlite").as_uri() + "?mode=ro", uri=True).backup(restored)
if restored.execute("PRAGMA integrity_check").fetchall() != [("ok",)] or restored.execute("PRAGMA foreign_key_check").fetchall():
    raise SystemExit("Restored database integrity failure")
if list(source.iterdump()) != list(restored.iterdump()):
    raise SystemExit("Logical database contents differ")
print("Restore verified:", restored.execute("SELECT count(*) FROM migrations").fetchone()[0], "migrations")
PY
(
    cd "$work/source-media"
    find . -type f -print0 | sort -z | xargs -0 sha256sum > "$work/media.sha256"
    tar -cf "$work/media.tar" .
)
mkdir "$work/restored-media"
tar -xf "$work/media.tar" -C "$work/restored-media"
(cd "$work/restored-media" && sha256sum --check --strict "$work/media.sha256")
export DB_DATABASE="$work/restored.sqlite"
php ../tests/ops/restore-drill.php verify
