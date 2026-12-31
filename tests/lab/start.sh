#!/bin/sh
set -eu
cd "$(dirname "$0")"
umask 077
TAC_LAB_DIR=$(mktemp -d /tmp/tac-local.XXXXXXXX)
export TAC_LAB_DIR
archive=${1:-/tmp/taczh.zip}
echo "354c1d492c97a0a4c3956d7f762d1e903cc5a90f837afb365542112491b01adf  $archive" | shasum -a 256 -c -
unzip -q "$archive" 'tac/*' -d "$TAC_LAB_DIR"
exec /opt/homebrew/opt/php@8.5/bin/php -d display_errors=0 -S 127.0.0.1:18462 -t "$TAC_LAB_DIR/tac" "$PWD/router.php"
