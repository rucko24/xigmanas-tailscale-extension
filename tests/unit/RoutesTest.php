<?php
require_once __DIR__ . '/../../gui/tailscale-lib.inc';

it('knows the network of an address',function (string $address,int $bits,?string $network) {
	expect(tailscale_network($address,$bits))->toBe($network);
})->with([
	['192.168.1.57',24,'192.168.1.0/24'],
	['10.0.200.9',20,'10.0.192.0/20'],
	['fd00::1:2',64,'fd00::/64'],
	['dhcp',24,null],
	['192.168.1.1',33,null]
]);

it('reads the subnets of a text',function () {
	expect(tailscale_routes(" 192.168.1.0/24,10.0.0.0/8\n192.168.1.0/24 "))->toBe(['192.168.1.0/24','10.0.0.0/8'])
		->and(tailscale_routes(''))->toBe([]);
});

it('rejects what is no subnet',function (string $text) {
	expect(tailscale_routes($text,$wrong))->toBeNull()->and($wrong)->toBe($text);
})->with([['192.168.1.1/24'],['192.168.1.0'],['0.0.0.0/0'],['::/0'],['nas.local/24'],['1.2.3.0/24;reboot']]);

it('tells the approved subnets',function () {
	expect(tailscale_status(json_encode(['Self' => ['PrimaryRoutes' => ['192.168.1.0/24']]]))['approved'])->toBe(['192.168.1.0/24']);
});
