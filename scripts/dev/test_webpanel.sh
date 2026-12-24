#!/bin/bash
# Test the web panel on a development machine: scripts/dev/test_webpanel.py --help
exec python3 "$(dirname "$0")/test_webpanel.py" "$@"
