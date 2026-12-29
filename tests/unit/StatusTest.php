<?php
require_once __DIR__ . '/../../gui/tailscale-lib.inc';

it('reads the state, the addresses and the devices sorted by name', function () {
	$status = tailscale_status(json_encode([
		'BackendState' => 'Running',
		'Self' => ['HostName' => 'nas','TailscaleIPs' => ['100.64.0.1']],
		'Peer' => ['k1' => ['HostName' => 'zeta','Online' => false],'k2' => ['HostName' => 'alfa','Online' => true,'OS' => 'linux']]
	]));
	expect($status['state'])->toBe('Running')->and($status['ips'])->toBe(['100.64.0.1'])
		->and(array_column($status['peers'],'name'))->toBe(['alfa','zeta'])
		->and($status['peers'][0]['online'])->toBeTrue();
});

it('is stopped when there is no answer', function () {
	expect(tailscale_status('')['state'])->toBe('Stopped');
});

it('links only https sign-in addresses', function (string $url,string $expected) {
	expect(tailscale_status(json_encode(['AuthURL' => $url]))['auth_url'])->toBe($expected);
})->with([
	['https://login.tailscale.com/a/1','https://login.tailscale.com/a/1'],
	['javascript:alert(1)','']
]);

it('offers the buttons of each state', function (bool $daemon,string $state,array $actions) {
	expect(tailscale_actions($daemon,$state))->toBe($actions);
})->with([
	[false,'Stopped',['start']],
	[true,'Running',['down','logout','stop']],
	[true,'Stopped',['up','logout','stop']],
	[true,'NeedsLogin',['up','stop']]
]);
