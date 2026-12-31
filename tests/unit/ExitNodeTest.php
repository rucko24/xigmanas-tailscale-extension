<?php
require_once __DIR__ . '/../../gui/tailscale-lib.inc';

it('reads the expiry of the key and the exit node',function () {
	$status = tailscale_status(json_encode(['Self' => ['KeyExpiry' => '2027-03-01T10:00:00Z','ExitNodeOption' => true]]));
	expect($status['expiry'])->toBe('2027-03-01T10:00:00Z')->and($status['exit_node'])->toBeTrue();
});

it('has neither when tailscale says nothing',function () {
	$status = tailscale_status('{}');
	expect($status['expiry'])->toBe('')->and($status['exit_node'])->toBeFalse();
});

it('counts the days left',function (string $now,int $days,bool $soon,bool $expired) {
	$expiry = tailscale_expiry('2027-03-01T10:00:00Z',strtotime($now));
	expect($expiry['days'])->toBe($days)->and($expiry['soon'])->toBe($soon)->and($expiry['expired'])->toBe($expired);
})->with([
	['2027-01-01T10:00:00Z',59,false,false],
	['2027-02-15T10:00:00Z',14,false,false],
	['2027-02-16T10:00:00Z',13,true,false],
	['2027-03-02T10:00:00Z',-1,true,true]
]);

it('has no date when the key does not expire',function (string $expiry) {
	expect(tailscale_expiry($expiry,0))->toBeNull();
})->with([[''],['0001-01-01T00:00:00Z'],['never']]);
