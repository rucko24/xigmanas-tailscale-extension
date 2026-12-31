#!/bin/sh
#
# The extension fetches tailscaled, starts it, stops it and keeps it stopped after a boot. No
# account and no sign-in. For a throwaway machine (CI, a jail), as root. It refuses to run where
# there is a XigmaNAS or a tailscaled. Usage: sh tests/freebsd.sh
# TS_TEST_DIST=<folder> uses the programs of that folder instead of fetching the package.
#
set -eu

src=$( cd "$( dirname "$0" )/.." && pwd )

fail() { echo "FAILED: $1"; [ -f "${work}/var/log/tailscaled.log" ] && tail -20 "${work}/var/log/tailscaled.log"; exit 1; }

if [ -e /etc/prd.name ] || pgrep -x tailscaled > /dev/null; then
	echo "This is a XigmaNAS or runs tailscaled, nothing is touched."
	exit 1
fi
work=$( mktemp -d /tmp/ts.XXXXXX )
export TS_ROOT="${work}"
mkdir -p "${work}/ext" "${work}/var/log" "${work}/var/run"
cp -R "${src}/tailscale-ext" "${src}/gui" "${work}/ext/"
ext()
{
	sh "${work}/ext/tailscale-ext" "$@"
}
cleanup()
{
	ext stop > /dev/null 2>&1 || true
	rm -rf "${work}"
}
trap cleanup EXIT

running() { pgrep -x tailscaled > /dev/null; }
# waits for the daemon to answer, signed in to nothing
answers()
{
	_seconds=0
	until "${work}/ext/dist/usr/local/bin/tailscale" --socket="${work}/var/run/tailscale/tailscaled.sock" \
		status --json 2> /dev/null | grep -q '"BackendState": *"NeedsLogin"'; do
		_seconds=$(( _seconds + 1 ))
		[ ${_seconds} -le 30 ] || fail "tailscaled does not answer"
		sleep 1
	done
}

if [ -n "${TS_TEST_DIST:-}" ]; then
	cp -R "${TS_TEST_DIST}" "${work}/ext/dist"
	ext boot || fail "boot with the programs given"
else
	# the package of FreeBSD, as "install" and "update" get it
	ext update || fail "update"
fi
answers
[ -L "${work}/usr/local/www/tailscale_ext.php" ] || fail "the page is not linked"

ext stop || fail "stop"
if running; then fail "tailscaled is still running"; fi
ext boot || fail "boot"
if running; then fail "a boot starts what was stopped"; fi
ext start || fail "start again"
answers
ext stop || fail "stop again"
if running; then fail "tailscaled is still running"; fi
echo OK
