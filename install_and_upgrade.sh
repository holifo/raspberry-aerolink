#!/bin/bash
#
# Install or upgrade a Raspberry-AeroLink station.
# Run from ~/raspberry-aerolink as the normal user (not with sudo):
#   cd ~/raspberry-aerolink && git pull && ./install_and_upgrade.sh
#
# Options:
#   -y, --yes        don't ask; reboot after a first install when the driver needs it
#   --no-reboot      never reboot at the end (a first install then needs a manual reboot)
#   -h, --help       show this help
#
# Everything is also written to ~/raspberry-aerolink/install.log.

REPO="$HOME/raspberry-aerolink"
LOG="$REPO/install.log"
ASSUME_YES=false
NO_REBOOT=false

# ---- output helpers -------------------------------------------------------------
if [ -t 1 ]; then
  RED=$(tput setaf 1); GREEN=$(tput setaf 2); YELLOW=$(tput setaf 3); DIM=$(tput dim); BOLD=$(tput bold); RESET=$(tput sgr0)
fi
STEP=0
STEPS=7
START=$(date +%s)

LOGGING=false
die()  { >&2 echo "${RED}✗ Error: $1${RESET}"; $LOGGING && >&2 echo "  ${DIM}Full output: $LOG${RESET}"; exit 1; }
warn() { echo " ${YELLOW}! $1${RESET}"; }
step() { STEP=$((STEP + 1)); echo ""; echo "${BOLD}[$STEP/$STEPS] $1${RESET}"; }
ok()   { echo " ${GREEN}✓ $1${RESET}"; }
ask()  { $ASSUME_YES && return 0; local a; read -r -p " $1 [Y/n] " a < /dev/tty; [[ -z "$a" || "$a" =~ ^[Yy] ]]; }

usage() { sed -n '3,12p' "$0" | sed 's/^# \{0,1\}//'; exit 0; }

while [ $# -gt 0 ]; do
  case "$1" in
    -y|--yes)    ASSUME_YES=true ;;
    --no-reboot) NO_REBOOT=true ;;
    -h|--help)   usage ;;
    *)           die "Unknown option: $1 (see --help)" ;;
  esac
  shift
done

# ---- checks before touching anything ---------------------------------------------
[ $EUID -eq 0 ] && die "Don't run this with sudo; run it as your normal user"

[ -d "$REPO/.git" ] || die "The repository must be cloned to ~/raspberry-aerolink"
cd "$REPO" || die "Can't change to $REPO"
MACHINE=$(python3 scripts/tools/machine.py 2>/dev/null || echo PC)     # Pi, BRIX, …: what the texts call it

# only one install at a time
exec 9>"/tmp/al1-install.lock"
if ! flock -n 9; then
  # the other install's processes (this run's own subshells close the lock first, so only $$ is ours)
  holder=$( { exec 9>&-; fuser /tmp/al1-install.lock 2>/dev/null | tr -s " " "\n" | grep -vx "$$" | grep . | xargs -r ps -o pid=,etime=,args= -p 2>/dev/null; } )
  die "Another install is already running${holder:+:
$holder}"
fi

# everything from here on also goes to the log file
: > "$LOG"
exec > >(tee -a "$LOG") 2>&1
LOGGING=true

echo "${BOLD}Raspberry-AeroLink - install/upgrade v$(cat VERSION 2>/dev/null || echo '?') ($(git rev-parse --short HEAD 2>/dev/null))${RESET}"
echo "${DIM}$(date '+%d/%m/%Y %H:%M:%S') · log: $LOG${RESET}"

step "Checking the system"

codename=$(. /etc/os-release && echo "${DEBIAN_CODENAME:-$VERSION_CODENAME}")  # Debian-based (LMDE "gigi" = trixie)
case "$codename" in
  bookworm|trixie) ;;
  *) die "This station needs Raspberry Pi OS / Debian Bookworm or Trixie (found: ${codename:-unknown})" ;;
esac
arch=$(dpkg --print-architecture)
case "$arch" in arm64|armhf|amd64) ;; *) die "Unsupported architecture: $arch" ;; esac
ok "OS: ${codename^} ($arch)"

free_mb=$(df -Pm / | awk 'NR==2 {print $4}')
[ "$free_mb" -lt 1024 ] && die "Only ${free_mb} MB free on / - free at least 1 GB first"
[ "$free_mb" -lt 3072 ] && warn "Only ${free_mb} MB free on / (3 GB or more is better)"
ok "Disk: ${free_mb} MB free"

getent hosts deb.debian.org >/dev/null || die "No internet/DNS - apt and the decoder's source need it"
ok "Internet: OK"

# sudo once now, so the steps below don't stop half-way for a password
. scripts/tools/sudo_password.sh
sudo_start || die "This script needs sudo rights"
# (9>&-: the loop must not hold the install lock after the install ends)
( while kill -0 $$ 2>/dev/null; do sudo -n true; sleep 50; done ) >/dev/null 2>&1 9>&- &

# local changes to tracked files block the next "git pull"
changed=$(git status --porcelain --untracked-files=no)
if [ -n "$changed" ]; then
  warn "These repo files were changed on this ${MACHINE} (the next 'git pull' may refuse to run):"
  echo "$changed" | sed 's/^/     /'
  warn "Undo with: git checkout -- <file>"
fi

# not in the middle of a sibling project's pass: the install may replace the RTL-SDR driver
busy() { pgrep -f "satdump live|^(/usr)?/bin/bash [^ ]*/receive_(sat|meteor)\.sh " >/dev/null; }
if busy; then
  warn "Raspberry-SatWX or Raspberry-Downlink is recording a pass right now."
  if ask "Wait for it to finish before installing?"; then
    echo -n "   waiting"
    while busy; do echo -n "."; sleep 15; done
    echo " done"
  else
    die "Stopped - run the install again after the pass"
  fi
fi

# an existing install has its shell settings
install_type='install'
[ -f "$HOME/.raspberry-aerolink.conf" ] && install_type='upgrade'
ok "Mode: $install_type"

# the sibling projects on this Pi (docs/sharing.md): each keeps its own folder, settings and web
# panel; they share the RTL-SDRs
for p in SatWX Downlink; do
  [ -f "$HOME/.raspberry-${p,,}.conf" ] && ok "Raspberry-$p is on this ${MACHINE} too: AeroLink steps aside for its passes"
done

step "Station settings"
sudo apt-get install -qq -y python3-yaml python3-jsonschema >/dev/null \
  || die "Could not install the Python modules needed to check the settings"
# answers to the setup questions live in config/settings.local.yml (not in git), over settings.yml
if [ -f config/settings.local.yml ] || [ "$install_type" == "upgrade" ]; then
  # questions added since this station was set up are asked once
  $ASSUME_YES || python3 scripts/tools/settings.py ask-new || die "Setup questions stopped"
  python3 scripts/tools/settings.py summary
  if $ASSUME_YES; then
    ok "Keeping these settings"
  elif ask "Keep these settings?"; then
    ok "Keeping these settings"
  else
    python3 scripts/tools/settings.py setup || die "Setup questions stopped"
  fi
elif $ASSUME_YES; then
  port=$(python3 scripts/tools/settings.py free-port)
  warn "First install with -y: using config/settings.yml as it is${port:+, web panel on port $port}"
  warn "No admin password yet: run ./install_and_upgrade.sh without -y to set one"
else
  echo " First install: a few questions about your station (Enter keeps the value shown)."
  python3 scripts/tools/settings.py setup || die "Setup questions stopped"
fi
python3 scripts/tools/settings.py merged config/.settings.merged.yml || die "Could not merge the settings"
python3 scripts/tools/validate_yaml.py config/.settings.merged.yml config/settings_schema.json \
  || die "Please fix config/settings.yml or config/settings.local.yml (see the errors above)"
ok "Settings OK"

step "Preparing Ansible"
if ! command -v ansible-playbook >/dev/null; then
  sudo apt-get update -qq && sudo apt-get install -qq -y ansible >/dev/null || die "Could not install Ansible"
fi
ok "$(ansible --version | head -1)"

step "Running Ansible (packages, driver, decoder, web server)"
echo "   ${DIM}a few minutes on an upgrade, about 15 on a first install (it builds the decoder)${RESET}"
# compact output (ansible/callback_plugins/compact.py): one line per part, the tasks that changed
# something under it, and details only when a task fails
ANSIBLE_STDOUT_CALLBACK=compact ANSIBLE_CALLBACK_PLUGINS="$REPO/ansible/callback_plugins" \
ANSIBLE_PYTHON_INTERPRETER=auto_silent ANSIBLE_DEPRECATION_WARNINGS=false ANSIBLE_LOCALHOST_WARNING=false \
sudo_run ansible-playbook -i ansible/hosts --extra-vars "@config/.settings.merged.yml" ansible/site.yml \
  -e "target_user=$USER system_architecture=$arch" \
  || die "Ansible failed - see the task marked ✗ above"
ok "Ansible complete"
# settings changed on the web panel that waited for the install are applied now
rm -f config/.settings.pending.yml

. "$HOME/.raspberry-aerolink.conf"

step "Aircraft database"
if [ "$(sqlite3 "$DB_FILE" 'SELECT COUNT(*) FROM aircraft' 2>/dev/null || echo 0)" -gt 1000 ]; then      # a few come with the program
  ok "Already there (updated weekly)"
elif out=$("$AEROLINK_HOME/scripts/aircraft_update.sh" 2>&1); then ok "${out#* : }"
else warn "Not downloaded yet: flights show without type and operator until the weekly update (or run scripts/aircraft_update.sh)"; fi

# the countries for Admin > Analytics; monthly after this
if [ "$PAGE_ANALYTICS" = true ] && [ ! -f "$(dirname "$DB_FILE")/geoip.sqlite" ]; then
  "$AEROLINK_HOME/scripts/geoip_update.sh" >/dev/null 2>&1 && ok "Country table for the page analytics" \
    || warn "The country table was not downloaded: the monthly update tries again"
fi

step "Updating the web panel"
# mirror webpanel/ into the web root; keep the generated Config.php and the composer packages
rsync -a --delete --exclude /Config/ --exclude /vendor/ \
  "$AEROLINK_HOME"/webpanel/ "$WEB_HOME"/ || die "Copying the web panel failed"
cp -f "$AEROLINK_HOME"/VERSION "$WEB_HOME"/VERSION || die "Copying VERSION failed"   # shown in the footer
echo "$MACHINE" > "$WEB_HOME"/MACHINE || die "Writing MACHINE failed"                     # Lib\Lang
cp -f "$AEROLINK_HOME"/CHANGELOG.md "$WEB_HOME"/CHANGELOG.md || warn "Copying CHANGELOG.md failed"   # About > Changes
sudo chown -R "$USER":www-data "$WEB_HOME"/ || die "Setting web panel ownership failed"
composer install -q --no-interaction -d "$WEB_HOME"/ || die "composer install failed"
sudo_again      # Composer makes sudo forget the password
if [ "$ENABLE_NON_TLS" = true ]; then
  code=$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:${WEBPANEL_PORT}/flights")
  if [ "$code" = "200" ]; then ok "Web panel answers (HTTP 200)"; else warn "Web panel returned HTTP $code - check nginx and PHP"; fi
else
  ok "Web panel updated"
fi

step "Starting to listen"
sudo systemctl restart al1-listen || warn "The listening service did not start: journalctl -u al1-listen"
"$AEROLINK_HOME/scripts/update_check.sh" >/dev/null 2>&1 || true
state=""
for _ in 1 2 3 4 5 6 7 8; do
  sleep 2
  state=$(python3 - "$LIVE_PATH/status.json" "$START" <<'PY' 2>/dev/null
import json, sys, time
s = json.load(open(sys.argv[1]))
if s['updated'] >= int(sys.argv[2]) and s['state'] in ('listening', 'paused', 'fault') and time.time() - s['updated'] < 10:
    until = time.strftime(' until %H:%M', time.localtime(s['until'])) if s.get('until') else ''
    print(s['state'], s['reason'] + until, sep='|')
PY
)
  [ -n "$state" ] && [ "${state%%|*}" != fault ] && break
done
case "$state" in
  listening*) ok "Listening" ;;
  paused*)    ok "Paused for a pass (${state#*|})" ;;
  "fault|no_dongle") warn "No free RTL-SDR found: plug it in, or pick it in Admin > Settings" ;;
  fault*)     warn "The decoder does not run: ${state#*|}" ;;
  *)          warn "No word from the listening service yet: journalctl -u al1-listen" ;;
esac

# one command updates every project on this computer; it also notes that this version is installed
scripts/tools/station_update.sh --installed aerolink || warn "The station-update command could not be put in /usr/local/bin"

# ---- summary ------------------------------------------------------------------------
svc() { systemctl is-active --quiet "$1" && echo "${GREEN}$1${RESET}" || echo "${RED}$1 (stopped)${RESET}"; }
secs=$(( $(date +%s) - START ))

echo ""
echo "${BOLD}${GREEN}✓ Install/upgrade complete${RESET} in $((secs / 60)) min $((secs % 60)) s"
echo "   Machine   : $(python3 scripts/tools/machine.py full)"
echo "   Web panel : http://$(hostname -I | awk '{print $1}'):${WEBPANEL_PORT}   (public name: ${WEB_SERVER_NAME})"
# HTTPS (enable_tls / tls_auto): served when its site is enabled
if [ -L /etc/nginx/sites-enabled/aerolink-tls ]; then
  echo "   HTTPS     : ${GREEN}on${RESET} https://${WEB_SERVER_NAME}:${WEBPANEL_TLS_PORT:-443} ${DIM}$( [ -x /usr/local/sbin/al1-tls ] && sudo /usr/local/sbin/al1-tls status 2>/dev/null | cut -d: -f2-)${RESET}"
elif grep -qE "^(tls_auto|enable_tls): true" config/.settings.merged.yml; then
  echo "   HTTPS     : ${YELLOW}waiting for its certificate${RESET} - run the install again later"
fi
php_fpm=$(systemctl list-unit-files --no-legend 'php*-fpm.service' 2>/dev/null | awk '{print $1}' | sort -V | tail -1)
php_fpm=${php_fpm%.service}
echo "   Services  : $(svc al1-listen) $(svc nginx) $(svc "${php_fpm:-php-fpm}")"
echo "   Log       : $LOG"
echo "   Update    : ${BOLD}station-update${RESET}  ${DIM}(every Raspberry project on this ${MACHINE})${RESET}"

# the kernel's own TV driver may still hold the RTL-SDR on a first install
if [ "$install_type" == 'install' ] && lsmod | grep -q '^dvb_usb_rtl28xxu'; then
  echo ""
  if $NO_REBOOT; then warn "Reboot once so the RTL-SDR driver loads: sudo reboot"
  elif ask "Reboot now (needed once for the RTL-SDR driver)?"; then sudo reboot
  else warn "Reboot once so the RTL-SDR driver loads: sudo reboot"; fi
fi
