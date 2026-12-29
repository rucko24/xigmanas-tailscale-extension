<?php
// what the page needs to know about "tailscale status --json", without any WebGUI code

function tailscale_status(string $json) : array {
	$data = json_decode($json,true);
	if(!is_array($data)):
		return ['state' => 'Stopped','auth_url' => '','name' => '','ips' => [],'peers' => []];
	endif;
	$peers = [];
	foreach($data['Peer'] ?? [] as $peer):
		$peers[] = [
			'name' => (string)($peer['HostName'] ?? ''),
			'ips' => $peer['TailscaleIPs'] ?? [],
			'os' => (string)($peer['OS'] ?? ''),
			'online' => (bool)($peer['Online'] ?? false)
		];
	endforeach;
	usort($peers,fn($a,$b) => strcasecmp($a['name'],$b['name']));
	$url = (string)($data['AuthURL'] ?? '');
	return [
		'state' => (string)($data['BackendState'] ?? 'Stopped'),
//		only a web address may become a link
		'auth_url' => str_starts_with($url,'https://') ? $url : '',
		'name' => (string)($data['Self']['HostName'] ?? ''),
		'ips' => $data['Self']['TailscaleIPs'] ?? [],
		'peers' => $peers
	];
}

// the buttons which make sense in a state
function tailscale_actions(bool $daemon,string $state) : array {
	if(!$daemon):
		return ['start'];
	endif;
	return match($state) {
		'Running' => ['down','logout','stop'],
		'Stopped' => ['up','logout','stop'],
		default => ['up','stop']
	};
}
