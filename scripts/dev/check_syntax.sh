#!/bin/bash
# The quick checks (GitHub Actions runs them): syntax of every script, the settings against their
# schema, and the tests in tests/. The web panel has its own: scripts/dev/test_webpanel.sh.
cd "$(dirname "$0")/../.." || exit 1
bad=0
fail() { echo "FAIL $1"; bad=1; }
each() {      # each NAME COMMAND PATTERN…
  local name=$1 cmd=$2 n=0 f; shift 2
  while IFS= read -r -d '' f; do n=$((n + 1)); $cmd "$f" >/dev/null 2>&1 || fail "$name $f"; done < <(git ls-files -z "$@")
  echo "$name: $n files"
}
py() { python3 -c 'import ast, sys; ast.parse(open(sys.argv[1]).read())' "$1"; }
js() { python3 -c 'import json, sys; json.load(open(sys.argv[1]))' "$1"; }
each shell "bash -n" '*.sh' ansible/roles/webserver/files/al1-tls
each python py '*.py'
each json js '*.json'
command -v php >/dev/null && each php "php -l" 'webpanel/*.php'
command -v php >/dev/null && { php scripts/dev/test_readable.php || fail "readable messages"; }
command -v node >/dev/null && each javascript "node --check" 'webpanel/public/*.js' 'scripts/dev/*.js'
python3 -I scripts/tools/validate_yaml.py config/settings.yml config/settings_schema.json >/dev/null || fail "config/settings.yml against the schema"
python3 -m unittest discover -s tests -t . 2>&1 | tail -30
[ "${PIPESTATUS[0]}" -eq 0 ] || fail "tests"
python3 scripts/dev/test_machine.py || fail "scripts/dev/test_machine.py"
php scripts/dev/test_silhouette.php || fail "scripts/dev/test_silhouette.php"
python3 scripts/dev/test_lang.py || fail "texts missing from a language"
scripts/dev/test_station_update.sh || fail "station-update"
scripts/dev/test_sudo_password.sh || fail "scripts/dev/test_sudo_password.sh"
scripts/dev/lint_js.sh || fail "undefined names in scripts"
[ $bad -eq 0 ] && echo "All checks passed"
exit $bad
