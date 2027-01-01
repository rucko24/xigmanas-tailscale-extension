<?php
require_once __DIR__ . '/../../gui/tailscale-lib.inc';

it('lists the jails by their address',function () {
	$jls = "3 web 192.168.1.51\n1 media 192.168.1.50,192.168.1.60\n";
	expect(tailscale_jails($jls,fn() => '',[]))->toBe([
		['name' => 'media','ip' => '192.168.1.50'],
		['name' => 'media','ip' => '192.168.1.60'],
		['name' => 'web','ip' => '192.168.1.51']
	]);
});

it('looks inside a VNET jail',function () {
	$inside = fn(int $jid) => $jid === 7 ? "lo0: flags=1\n\tinet 127.0.0.1 netmask 0xff000000\nvnet0: flags=1\n\tinet 192.168.1.70 netmask 0xffffff00\n" : '';
	expect(tailscale_jails("7 vm -\n8 off -\n",$inside,[]))->toBe([['name' => 'vm','ip' => '192.168.1.70']]);
});

it('never offers the NAS or the loopback',function () {
	expect(tailscale_jails("1 shared 192.168.1.5\n2 local 127.0.1.1\n",fn() => '',['192.168.1.5']))->toBe([])
		->and(tailscale_jails('',fn() => '',[]))->toBe([]);
});
