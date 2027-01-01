<?php
require_once __DIR__ . '/../../gui/tailscale-lib.inc';

// runs "tailscale-ext send" in a false system, the false tailscale answers with $exit
function sendFile(string $ip,string $file,int $exit = 0) : array {
	$root = sys_get_temp_dir() . '/ts-send-' . bin2hex(random_bytes(6));
	mkdir("$root/ext/dist/usr/local/bin",0700,true);
	mkdir("$root/var/run",0700,true);
	mkdir("$root/mnt/pool",0700,true);
	copy(dirname(__DIR__,2) . '/tailscale-ext',"$root/ext/tailscale-ext");
	file_put_contents("$root/ext/dist/usr/local/bin/tailscale","#!/bin/sh\necho \"\$*\" >> '$root/calls'\necho 'target is offline'\nexit $exit\n");
	chmod("$root/ext/dist/usr/local/bin/tailscale",0700);
	file_put_contents("$root/var/run/tailscale-ext.pid",(string)getmypid());
	file_put_contents("$root/mnt/pool/my photo.jpg",'picture');
	file_put_contents("$root/secret",'no');
	exec(sprintf('TS_ROOT=%s /bin/sh %s send %s %s 2>&1',escapeshellarg($root),escapeshellarg("$root/ext/tailscale-ext"),escapeshellarg($ip),escapeshellarg("$root/$file")),$output,$code);
	$seen = ['code' => $code,'calls' => (string)@file_get_contents("$root/calls"),'state' => (string)@file_get_contents("$root/var/run/tailscale-ext-send")];
	exec('rm -rf ' . escapeshellarg($root));
	return $seen;
}

it('sends a file of a disk and tells it',function () {
	$seen = sendFile('100.64.0.2','mnt/pool/my photo.jpg');
	expect($seen['code'])->toBe(0)
		->and($seen['calls'])->toContain('file cp ')->toContain('/mnt/pool/my photo.jpg 100.64.0.2:')
		->and(tailscale_send($seen['state'],false))->toBe(['result' => 'done','ip' => '100.64.0.2','file' => 'my photo.jpg','error' => '']);
});

it('tells why a file could not be sent',function () {
	$seen = sendFile('100.64.0.2','mnt/pool/my photo.jpg',1);
	expect(tailscale_send($seen['state'],false)['error'])->toBe('target is offline');
});

it('sends nothing from outside the disks or to a strange device',function (string $ip,string $file) {
	$seen = sendFile($ip,$file);
	expect($seen['code'])->not->toBe(0)->and($seen['calls'])->toBe('');
})->with([['100.64.0.2','secret'],['100.64.0.2','mnt/pool/missing'],['--help','mnt/pool/my photo.jpg']]);

it('knows a sending which was interrupted',function () {
	expect(tailscale_send("sending\n100.64.0.2\n/mnt/a\n",false)['result'])->toBe('error')
		->and(tailscale_send("sending\n100.64.0.2\n/mnt/a\n",true)['result'])->toBe('sending')
		->and(tailscale_send('',false))->toBeNull();
});
