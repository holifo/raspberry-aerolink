#!/bin/bash
# Loaded by the station's scripts, after ~/.raspberry-aerolink.conf.
declare -A levels=([DEBUG]=0 [INFO]=1 [WARN]=2 [ERROR]=3)

# log "text" INFO|WARN|ERROR|DEBUG: to the screen and to the station's log
log() {
  local text=$1 level=${2:-INFO}
  (( ${levels[$level]:-1} < ${levels[${LOG_LEVEL:-INFO}]:-1} )) && return 0
  echo "$level : $text"
  echo "$(date '+%d-%m-%Y %H:%M:%S') $(basename "$0" .sh) $level : $text" >> "$AEROLINK_LOG"
}
SHARED_DIR="${HOME}/.ground-station"
PROJECT=aerolink
