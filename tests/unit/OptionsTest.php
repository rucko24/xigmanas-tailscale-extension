<?php
require_once __DIR__ . '/../../gui/tailscale-lib.inc';

it('accepts the names a tailnet can use',function (string $name,bool $ok) {
	expect(tailscale_name_ok($name))->toBe($ok);
})->with([
	['',true],['nas',true],['My-NAS-2',true],
	['-nas',false],['nas-',false],['my nas',false],['nas.local',false],["nas\n",false],
	[str_repeat('a',63),true],[str_repeat('a',64),false]
]);

it('tells where the WebGUI is',function (string $protocol,string $address,string $port,?string $target) {
	expect(tailscale_serve_target($protocol,$address,$port))->toBe($target);
})->with([
	['https','192.168.1.2','80','https+insecure://192.168.1.2:80'],
	['https','192.168.1.2','','https+insecure://192.168.1.2:443'],
	['http','192.168.1.2','','http://192.168.1.2:80'],
	['http','','80',null]
]);

it('knows whether something is served',function () {
	expect(tailscale_serving('{"Web":{"nas.example.ts.net:443":{}}}'))->toBeTrue()
		->and(tailscale_serving('{}'))->toBeFalse()
		->and(tailscale_serving(''))->toBeFalse();
});

it('reads the last answer of a ping',function (string $output,bool $ok,string $text) {
	expect(tailscale_ping_result($output))->toBe(['ok' => $ok,'text' => $text]);
})->with([
	["pong from laptop (100.64.0.2) via DERP(fra) in 41ms\npong from laptop (100.64.0.2) via 192.168.1.5:41641 in 3ms\n",true,'direct, 3ms'],
	["pong from phone (100.64.0.3) via DERP(mad) in 80ms\ndirect connection not established\n",true,'through relay mad, 80ms'],
	["timeout waiting for ping reply\nno reply\n",false,'no answer']
]);

it('reads the name and the certificates',function () {
	$status = tailscale_status(json_encode(['CertDomains' => ['nas.example.ts.net'],'Self' => ['DNSName' => 'nas.example.ts.net.']]));
	expect($status['dns'])->toBe('nas.example.ts.net')->and($status['https'])->toBeTrue()
		->and(tailscale_status('{}')['https'])->toBeFalse();
});
