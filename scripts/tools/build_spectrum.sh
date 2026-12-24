#!/bin/bash
# Build the live spectrum's library (native/spectrum.c) into DIR, when it is new or has changed.
#   build_spectrum.sh DIR
set -euo pipefail
src=$(cd "$(dirname "$0")/../.." && pwd)/native/spectrum.c
mkdir -p "$1"
sum=$(sha256sum < "$src")
if [ -f "$1/al1-spectrum.so" ] && [ "$(cat "$1/al1-spectrum.sum" 2>/dev/null)" = "$sum" ]; then echo "The live spectrum is already there"; exit 0; fi
gcc -O3 -ffast-math -Wall -Wextra -shared -fPIC -o "$1/al1-spectrum.so.new" "$src" -ldl -lm
mv "$1/al1-spectrum.so.new" "$1/al1-spectrum.so"
echo "$sum" > "$1/al1-spectrum.sum"
echo "The live spectrum is built"
