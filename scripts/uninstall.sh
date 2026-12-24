#!/bin/bash
# Remove Raspberry-AeroLink: its service, programs, settings, cron jobs, web panel and, if you say
# so, its data. Raspberry-SatWX, Raspberry-Downlink and what they use stay.
#   ~/raspberry-aerolink/scripts/uninstall.sh
[ $EUID -eq 0 ] && { echo "Run this as your normal user, not with sudo"; exit 1; }
ask() { local a=""; [ -r /dev/tty ] && read -r -p "$1 [y/N] " a < /dev/tty; [[ "$a" =~ ^[Yy] ]]; }
cd "$HOME" || exit 1
MACHINE=$(python3 "$HOME/raspberry-aerolink/scripts/tools/machine.py" 2>/dev/null || echo computer)
sibling=false
for p in satwx downlink; do [ -f "$HOME/.raspberry-$p.conf" ] && sibling=true; done

ask "Remove Raspberry-AeroLink from this ${MACHINE}?" || { echo "Nothing was changed"; exit 0; }
data=false; ask "Delete the flights and messages it recorded too?" && data=true
web=false; driver=false
if $sibling; then
  echo "Another Raspberry project is on this $MACHINE: nginx, PHP and the RTL-SDR driver stay."
else
  ask "Remove nginx and PHP? Other websites on this $MACHINE would stop." && web=true
  ask "Remove the RTL-SDR driver? Other SDR programs use it." && driver=true
fi

for u in al1-listen al1-cloudflared; do
  sudo systemctl disable --now "$u" 2>/dev/null
  sudo rm -f "/etc/systemd/system/$u.service"
done
sudo systemctl daemon-reload
crontab -l 2>/dev/null | awk '
  /^#Ansible: / { held = $0; next }
  /raspberry-aerolink\/scripts\// { held = ""; next }
  { if (held != "") print held; held = ""; print }
  END { if (held != "") print held }' | crontab -
if sudo crontab -l 2>/dev/null | grep -q al1-tls; then
  sudo crontab -l | awk '/^#Ansible: al1 HTTPS/ { next } /al1-tls/ { next } { print }' | sudo crontab -
fi
if ! $data; then
  keep="$HOME/raspberry-aerolink-data-$(date +%Y%m%d-%H%M%S)"
  if mkdir -p "$keep" && cp -p "$HOME/raspberry-aerolink/db/panel.db" "$keep/" && sudo cp -a /srv/aerolink/raw "$keep/"; then
    echo "Your flights and messages are in $keep"
  else
    echo "Saving the data to $keep failed: nothing more was removed" >&2; exit 1
  fi
fi
sudo rm -rf /opt/aerolink /srv/aerolink /var/www/aerolink /var/log/raspberry-aerolink /etc/al1-tls /etc/al1-cloudflared \
  /etc/logrotate.d/raspberry-aerolink /etc/sudoers.d/030_al1-www-data /usr/local/sbin/al1-tls \
  /etc/nginx/sites-enabled/aerolink{,-tls} /etc/nginx/sites-available/aerolink{,-tls} \
  "$HOME/.raspberry-aerolink.conf" "$HOME/.ground-station/claims-aerolink.json" "$HOME/.ground-station/installed-aerolink" "$HOME/raspberry-aerolink"
grep -ls aerolink "$HOME"/.ground-station/holds/* 2>/dev/null | xargs -r rm -f
if $web; then sudo apt-get remove -y --purge nginx 'php8.*-fpm' 'php8.*-intl' 'php8.*-mbstring' 'php8.*-sqlite3'
elif command -v nginx >/dev/null && sudo nginx -t 2>/dev/null; then sudo systemctl reload nginx; fi
$sibling || sudo rm -f /usr/local/bin/station-update
$driver && sudo apt-get remove -y --purge rtl-sdr librtlsdr0
echo "Raspberry-AeroLink is removed."
