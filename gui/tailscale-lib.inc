<?php
// what the page needs to know about "tailscale status --json", without any WebGUI code

function tailscale_status(string $json) : array {
	$data = json_decode($json,true);
	if(!is_array($data)):
		return ['state' => 'Stopped','auth_url' => '','name' => '','ips' => [],'approved' => [],'expiry' => '','exit_node' => false,'peers' => []];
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
		'approved' => $data['Self']['PrimaryRoutes'] ?? [],
//		missing when the expiry of the key is disabled
		'expiry' => (string)($data['Self']['KeyExpiry'] ?? ''),
//		true once it is offered and approved
		'exit_node' => (bool)($data['Self']['ExitNodeOption'] ?? false),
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

// "192.168.1.5" and 24 give "192.168.1.0/24", works with IPv6 too; null when it is no address
function tailscale_network(string $address,int $bits) : ?string {
	$binary = @inet_pton($address);
	if($binary === false || $bits < 0 || $bits > strlen($binary) * 8):
		return null;
	endif;
	$mask = str_repeat("\xff",intdiv($bits,8));
	if($bits % 8):
		$mask .= chr((0xff << (8 - $bits % 8)) & 0xff);
	endif;
	return inet_ntop($binary & str_pad($mask,strlen($binary),"\0")) . '/' . $bits;
}

// the subnets of a text, separated by commas or blanks; null and the wrong one in $wrong otherwise.
// Every address (0.0.0.0/0) is what an exit node offers, not a subnet
function tailscale_routes(string $text,?string &$wrong = null) : ?array {
	$routes = [];
	foreach(preg_split('/[\s,]+/',trim($text),-1,PREG_SPLIT_NO_EMPTY) as $part):
		$pieces = explode('/',$part);
		$network = count($pieces) === 2 && ctype_digit($pieces[1]) && $pieces[1] > 0 ? tailscale_network($pieces[0],(int)$pieces[1]) : null;
		if($network === null || inet_pton(explode('/',$network)[0]) !== inet_pton($pieces[0])):
			$wrong = $part;
			return null;
		endif;
		$routes[] = $network;
	endforeach;
	return array_values(array_unique($routes));
}

// the day the key expires, the whole days left and whether that is near; null when there is no date
function tailscale_expiry(string $expiry,int $now) : ?array {
	$time = $expiry === '' ? false : strtotime($expiry);
	if($time === false || $time <= 0):
		return null;
	endif;
	$days = (int)floor(($time - $now) / 86400);
	return ['date' => date('Y-m-d',$time),'days' => $days,'expired' => $time <= $now,'soon' => $days < 14];
}
