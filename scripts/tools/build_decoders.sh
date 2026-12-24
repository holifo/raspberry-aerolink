#!/bin/bash
# Build dumpvdl2 (VDL Mode 2), acarsdec (classic ACARS) and libacars from their tagged releases into
# PREFIX, away from any other copy.
#   build_decoders.sh DUMPVDL2_VERSION LIBACARS_VERSION ACARSDEC_VERSION RTLSDR_BLOG_COMMIT PREFIX
# The RTL-SDR Blog driver is installed without its headers (Debian's own -dev package wants
# Debian's driver), so they come from the driver's source at the same commit.
set -euo pipefail
V=$1 A=$2 C=$3 R=$4 PREFIX=$5
# the right versions, with RTL-SDR support (captured first: grep -q would break the pipe)
vdl2_ready() {
  local v h
  v=$("$PREFIX/bin/dumpvdl2" --version 2>&1) && h=$("$PREFIX/bin/dumpvdl2" --help 2>&1 || true)
  [[ "${v:-}" == *"dumpvdl2 $V (libacars $A)"* && "${h:-}" == *--rtlsdr* ]]
}
acars_ready() {
  local h o
  h=$("$PREFIX/bin/acarsdec" -h 2>&1 || true) o=$("$PREFIX/bin/acarsdec" --output help 2>&1 || true)
  [[ "$h" == *"Acarsdec v$C "*"(libacars $A)"*--rtlsdr* && "$o" == *json* ]]
}
if vdl2_ready && acars_ready; then
  echo "dumpvdl2 $V and acarsdec $C are already there"; exit 0
fi
W=$(mktemp -d); trap 'rm -rf "$W"' EXIT
clone() { git -c advice.detachedHead=false clone -q --depth 1 --branch "$2" "$1" "$3"; }
git init -q "$W/rtl" && git -C "$W/rtl" fetch -q --depth 1 https://github.com/rtlsdrblog/rtl-sdr-blog "$R"
git -C "$W/rtl" -c advice.detachedHead=false checkout -q FETCH_HEAD
so=$(ldconfig -p | awk '/librtlsdr\.so\.[0-9]/ {print $NF; exit}')
[ -n "$so" ] || { echo "librtlsdr is not installed" >&2; exit 1; }
mkdir -p "$W/sdk/lib"; ln -s "$so" "$W/sdk/lib/librtlsdr.so"
jobs=$(nproc); [ "$(awk '/MemTotal/ {print $2}' /proc/meminfo)" -lt 1500000 ] && jobs=1
build() {      # in its own folder: acarsdec takes its version from git there
  cd "$1"
  cmake -S "$1" -B "$1/build" -DCMAKE_BUILD_TYPE=Release -DCMAKE_INSTALL_PREFIX="$PREFIX" -DCMAKE_PREFIX_PATH="$PREFIX" \
    -DCMAKE_INSTALL_LIBDIR=lib -DCMAKE_INSTALL_RPATH="$PREFIX/lib" "${@:2}" > "$W/log" 2>&1 &&
    cmake --build "$1/build" -j"$jobs" >> "$W/log" 2>&1 && cmake --install "$1/build" >> "$W/log" 2>&1 ||
    { tail -40 "$W/log" >&2; exit 1; }
}
export PKG_CONFIG_PATH="$PREFIX/lib/pkgconfig"
if ! vdl2_ready; then
  clone https://github.com/szpajder/libacars "v$A" "$W/libacars"
  clone https://github.com/szpajder/dumpvdl2 "v$V" "$W/dumpvdl2"
  build "$W/libacars"
  build "$W/dumpvdl2" -DSDRPLAY=FALSE -DSDRPLAY3=FALSE -DMIRISDR=FALSE -DSOAPYSDR=FALSE \
    -DRTLSDR_LIBRARY="$W/sdk/lib/librtlsdr.so" -DRTLSDR_LIBRARIES="$W/sdk/lib/librtlsdr.so" -DRTLSDR_INCLUDE_DIR="$W/rtl/include"
  vdl2_ready || { echo "dumpvdl2 was built without RTL-SDR support" >&2; exit 1; }
  echo "dumpvdl2 $V (libacars $A) built"
fi
if ! acars_ready; then
  clone https://github.com/f00b4r0/acarsdec "v$C" "$W/acarsdec"
  build "$W/acarsdec" -DLIBRTL="$W/sdk/lib/librtlsdr.so" -DCMAKE_C_FLAGS="-I$W/rtl/include" \
    -DALSA=OFF -DSNDFILE=OFF -DAIRSPY=OFF -DSDRPLAY=OFF -DSOAPYSDR=OFF -DMQTT=OFF
  acars_ready || { echo "acarsdec was built without RTL-SDR or JSON support" >&2; exit 1; }
  echo "acarsdec $C built"
fi
