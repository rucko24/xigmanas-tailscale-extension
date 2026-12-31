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

# a subnet router, without an account: the daemon keeps what it is told
advertised() { "${work}/ext/dist/usr/local/bin/tailscale" --socket="${work}/var/run/tailscale/tailscaled.sock" debug prefs; }
ext routes 192.168.77.0/24 || fail "routes"
advertised | grep -q '192.168.77.0/24' || fail "the subnet is not advertised"
if ext routes 192.168.77.1/24 2> /dev/null; then fail "a wrong subnet is accepted"; fi
[ "$(cat "${work}/ext/state/routes")" = "192.168.77.0/24" ] || fail "the subnet is not saved"
ext routes "" || fail "no routes"
if advertised | grep -q '192.168.77.0/24'; then fail "the subnet is still advertised"; fi

# the Tailscale in use and the newest package, two words also when pkg cannot be asked
[ "$( ext package-version | wc -w )" -eq 2 ] || fail "package version"

# an exit node and a subnet router at once, one does not undo the other
ext exit-node on || fail "exit node on"
ext routes 192.168.77.0/24 || fail "routes with the exit node"
advertised | grep -q '0.0.0.0/0' || fail "the exit node is not advertised"
advertised | grep -q '192.168.77.0/24' || fail "the subnet is lost with the exit node"
ext exit-node off || fail "exit node off"
if advertised | grep -q '0.0.0.0/0'; then fail "the exit node is still advertised"; fi
advertised | grep -q '192.168.77.0/24' || fail "the subnet is lost without the exit node"
[ ! -e "${work}/ext/state/exit_node" ] || fail "the exit node is still saved"
if ext exit-node maybe 2> /dev/null; then fail "a wrong word is accepted"; fi
ext routes "" || fail "no routes again"

# the name in the tailnet
ext name test-nas || fail "name"
advertised | grep -q '"Hostname": "test-nas"' || fail "the name is not used"
if ext name "bad name" 2> /dev/null; then fail "a wrong name is accepted"; fi
ext name "" || fail "name of the system"
[ ! -e "${work}/ext/state/hostname" ] || fail "the name is still saved"

# only the address of a web server is served
if ext serve on tcp://127.0.0.1:22 2> /dev/null; then fail "serve takes anything"; fi
ext serve off || fail "serve off"

# Taildrop: a program waits for files while the service runs
receiving() { pgrep -f "file get --loop" > /dev/null; }
mkdir -p "${work}/mnt/drop"
if ext taildrop "${work}/ext" 2> /dev/null; then fail "a folder outside /mnt is accepted"; fi
if ext taildrop "${work}/mnt/missing" 2> /dev/null; then fail "a missing folder is accepted"; fi
ext taildrop "${work}/mnt/drop" || fail "taildrop"
sleep 1
receiving || fail "nothing waits for files"
ext stop || fail "stop with taildrop"
sleep 1
if receiving; then fail "still waiting for files after stop"; fi
ext start || fail "start with taildrop"
sleep 1
receiving || fail "start does not wait for files again"
ext taildrop off || fail "taildrop off"
sleep 1
if receiving; then fail "still waiting for files after off"; fi

ext stop || fail "stop"
if running; then fail "tailscaled is still running"; fi
ext boot || fail "boot"
if running; then fail "a boot starts what was stopped"; fi
ext start || fail "start again"
answers
ext stop || fail "stop again"
if running; then fail "tailscaled is still running"; fi
echo OK
