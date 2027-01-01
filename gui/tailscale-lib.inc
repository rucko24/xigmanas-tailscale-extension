<?php
// what the page needs to know about "tailscale status --json", without any WebGUI code

function tailscale_status(string $json) : array {
	$data = json_decode($json,true);
	if(!is_array($data)):
		return ['state' => 'Stopped','auth_url' => '','name' => '','ips' => [],'approved' => [],'expiry' => '','exit_node' => false,'dns' => '','https' => false,'peers' => []];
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
		'dns' => rtrim((string)($data['Self']['DNSName'] ?? ''),'.'),
//		the tailnet hands out certificates
		'https' => !empty($data['CertDomains']),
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

// a name of the NAS in the tailnet, empty is the name of the system
function tailscale_name_ok(string $name) : bool {
	return preg_match('/\A([A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?)?\z/',$name) === 1;
}

// where "tailscale serve" finds the WebGUI, its certificate is its own and is not checked
function tailscale_serve_target(string $protocol,string $address,string $port) : ?string {
	if(filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) === false):
		return null;
	endif;
	$secure = $protocol === 'https';
	$number = (int)$port > 0 ? (int)$port : ($secure ? 443 : 80);
	return ($secure ? 'https+insecure' : 'http') . '://' . $address . ':' . $number;
}

// "tailscale serve status --json" has a web server
function tailscale_serving(string $json) : bool {
	$data = json_decode($json,true);
	return is_array($data) && !empty($data['Web']);
}

// the last answer of "tailscale ping": direct or through a relay of Tailscale, and the time
function tailscale_ping_result(string $output) : array {
	if(!preg_match_all('/^pong from .* via (?:DERP\((\w+)\)|\S+) in (\S+)/m',$output,$matches,PREG_SET_ORDER)):
		return ['ok' => false,'text' => 'no answer'];
	endif;
	[,$relay,$time] = end($matches);
	return ['ok' => true,'text' => ($relay === '' ? 'direct' : 'through relay ' . $relay) . ', ' . $time];
}

// the running jails with an IPv4 address of their own, one row per address, from "jls jid name ip4.addr".
// A VNET jail has none there, $inside gives the "ifconfig" of it. The loopback and the addresses of the
// NAS are left out: a route to those would expose the NAS itself
function tailscale_jails(string $jls,callable $inside,array $nas) : array {
	$jails = [];
	foreach(preg_split('/\R/',trim($jls),-1,PREG_SPLIT_NO_EMPTY) as $line):
		$fields = preg_split('/\s+/',trim($line));
		if(count($fields) !== 3 || !ctype_digit($fields[0])):
			continue;
		endif;
		[$jid,$name,$addresses] = $fields;
		if($addresses === '-'):
			preg_match_all('/^\s*inet (\S+)/m',(string)$inside((int)$jid),$found);
			$addresses = implode(',',$found[1]);
		endif;
		foreach(explode(',',$addresses) as $address):
			if(filter_var($address,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4) === false || str_starts_with($address,'127.') || $address === '0.0.0.0' || in_array($address,$nas,true)):
				continue;
			endif;
			$jails[] = ['name' => $name,'ip' => $address];
		endforeach;
	endforeach;
	usort($jails,fn($a,$b) => strnatcasecmp($a['name'],$b['name']));
	return $jails;
}

// what "tailscale-ext send" left behind, null when nothing was sent; $alive tells whether it still runs
function tailscale_send(string $state,bool $alive) : ?array {
	[$result,$ip,$file,$error] = array_pad(explode("\n",$state),4,'');
	if(!in_array($result,['sending','done','error'],true)):
		return null;
	endif;
	if($result === 'sending' && !$alive):
		[$result,$error] = ['error','it was interrupted'];
	endif;
	return ['result' => $result,'ip' => $ip,'file' => basename($file),'error' => $error];
}
