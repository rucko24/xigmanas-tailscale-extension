<?php
// the page of the extension in a browser without window: a false XigmaNAS and a false tailscale.
// Needs XIGMANAS_SRC (jQuery comes from it) and Chrome or Chromium
require_once __DIR__ . '/../../gui/tailscale-lib.inc';

function chrome() : ?string {
	foreach([getenv('CHROME'),'google-chrome','chromium','chromium-browser'] as $name):
		if($name && ($path = trim((string)shell_exec('command -v ' . escapeshellarg($name))))):
			return $path;
		endif;
	endforeach;
	return null;
}

// an extension in a folder of its own, its programs only answer
function falseExtension(string $folder) : void {
	$root = dirname(__DIR__,2);
	mkdir("$folder/dist/usr/local/bin",0700,true);
	mkdir("$folder/state");
	exec('cp -R ' . escapeshellarg("$root/gui") . ' ' . escapeshellarg("$root/version") . ' ' . escapeshellarg($folder));
	$status = ['BackendState' => 'Running','CertDomains' => ['nas.example.ts.net'],
		'Self' => ['HostName' => 'nas','DNSName' => 'nas.example.ts.net.','TailscaleIPs' => ['100.64.0.1']],
		'Peer' => ['a' => ['HostName' => 'laptop','OS' => 'linux','Online' => true,'TailscaleIPs' => ['100.64.0.2']]]];
	file_put_contents("$folder/status.json",json_encode($status));
	file_put_contents("$folder/second.json",json_encode(['BackendState' => 'Starting','CertDomains' => null] + $status));
//	without certificates the address is not offered also while it is served
	$second = json_decode(file_get_contents("$folder/second.json"),true);
	$second['BackendState'] = 'Running';
	$second['Self']['HostName'] = 'renamed';
	file_put_contents("$folder/second.json",json_encode($second));
	file_put_contents("$folder/state/routes",'10.0.0.0/8');
	file_put_contents("$folder/tailscale-ext","#!/bin/sh\ncase \"\$1\" in name) if [ \"\$2\" = broken ]; then echo 'it failed'; exit 1; fi ;; version) echo '1.0.0 1.0.0' ;; package-version) echo '1.2.3 1.4.0' ;; esac\n");
	file_put_contents("$folder/dist/usr/local/bin/tailscale",<<<SH
		#!/bin/sh
		case "\$*" in
			"status --json") cat "$folder/status.json" ;;
			"serve status --json") echo '{"Web":{"nas.example.ts.net:443":{}}}' ;;
			ping*) echo "pong from laptop (100.64.0.2) via 192.168.1.5:41641 in 3ms" ;;
			*) echo answer ;;
		esac
		SH);
	chmod("$folder/dist/usr/local/bin/tailscale",0700);
}

// the page runs in the server, what it covered there is added to the report of this run
function pageCoverage(string $folder) : void {
	if(!\PHPUnit\Runner\CodeCoverage::instance()->isActive()):
		return;
	endif;
	$root = dirname(__DIR__,2);
	$copy = realpath($folder);
	foreach(glob("$folder/coverage-*") as $file):
		$covered = [];
		foreach(unserialize(file_get_contents($file),['allowed_classes' => false]) as $source => $lines):
			$covered[str_replace("$copy/gui/","$root/gui/",$source)] = $lines;
		endforeach;
		\PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(
			\SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($covered),'the page in a browser');
	endforeach;
}

// serves the page of the false extension, gives back the server and its port
function startServer(string $folder) : array {
	$socket = stream_socket_server('tcp://127.0.0.1:0');
	$port = (int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);
	fclose($socket);
//	PCOV_SO is set when PCOV is not installed and has to be loaded by hand
	$pcov = extension_loaded('pcov') ? ['-d','pcov.enabled=1','-d',"pcov.directory=$folder"] : [];
	if($pcov && getenv('PCOV_SO')):
		array_push($pcov,'-d','extension=' . getenv('PCOV_SO'));
	endif;
	$server = proc_open([PHP_BINARY,'-d','auto_prepend_file=',...$pcov,'-S',"127.0.0.1:$port",__DIR__ . '/router.php'],
		[1 => ['file',"$folder/server.log",'w'],2 => ['file',"$folder/server.log",'a']],$pipes,null,
		['TS_PAGE' => $folder,'XIGMANAS_SRC' => getenv('XIGMANAS_SRC'),'PATH' => getenv('PATH')]);
	usleep(700000);
	return [$server,$port];
}

// what the server has covered is kept, then all goes away
function stopServer($server,string $folder) : void {
	proc_terminate($server);
	proc_close($server);
	pageCoverage($folder);
	exec('rm -rf ' . escapeshellarg($folder));
}

// opens the page, lets the scenario use it and gives back what it saw
function usePage(array $cases) : array {
	$folder = sys_get_temp_dir() . '/ts-page-' . bin2hex(random_bytes(6));
	falseExtension($folder);
	file_put_contents("$folder/cases.js",'window.routeCases = ' . json_encode($cases) . ';');
	[$server,$port] = startServer($folder);
	try {
		$options = getenv('CI') ? '--no-sandbox ' : '';
		$url = "http://127.0.0.1:$port/tailscale_ext.php?test=1";
//		JS_COVERAGE names the report for the JavaScript, Node then drives Chrome to get it
		$report = getenv('JS_COVERAGE');
		$dom = (string)shell_exec($report ? sprintf('timeout 90 node %s %s %s %s %s %s %s',escapeshellarg(__DIR__ . '/coverage.mjs'),
			escapeshellarg(chrome()),escapeshellarg($url),escapeshellarg("$folder/profile"),
			escapeshellarg("$folder/gui/ext/tailscale/tailscale.js"),escapeshellarg($report),$options) : sprintf('timeout 90 %s --headless=new --disable-gpu --no-first-run %s--window-size=1200,800 --user-data-dir=%s --virtual-time-budget=40000 --dump-dom %s 2>/dev/null',
			escapeshellarg(chrome()),$options,escapeshellarg("$folder/profile"),escapeshellarg($url)));
		if($report && is_file($report)):
//			the page was served from a copy, the report names the file of the project
			file_put_contents($report,str_replace(realpath($folder) . '/gui/',dirname(__DIR__,2) . '/gui/',file_get_contents($report)));
			file_put_contents($report,str_replace("$folder/gui/",dirname(__DIR__,2) . '/gui/',file_get_contents($report)));
		endif;
	} finally {
		stopServer($server,$folder);
	}
	preg_match('#<pre id="seen">([^<]*)</pre>#',$dom,$found);
	return isset($found[1]) ? json_decode(base64_decode($found[1]),true) : ['error' => 'the scenario did not end: ' . substr(strip_tags($dom),0,300)];
}

it('works in a browser',function () {
	$cases = ['','10.0.0.0/8','192.168.1.0/24, fd00::/64','192.168.1.1/24','192.168.1.0','0.0.0.0/0','nas.local/24','300.1.1.0/24','10.0.0.0/33','fd00::1/64','1:2:3/64'];
	$seen = usePage($cases);
	expect($seen['error'] ?? '')->toBe('')
		->and($seen['tab_at_start'])->toBe('settings')
		->and($seen['hint_of_the_saved_route'])->toBe('IPv4')
		->and($seen['version'])->toBe('1.0.0, up to date')
		->and($seen['package_version'])->toBe('1.2.3, version 1.4.0 is available: use Update Tailscale')
		->and($seen['enabled_link'])->toBe('https://nas.example.ts.net')
		->and($seen['mistake_at_once'])->toBe('')
		->and($seen['mistake_after_a_pause'])->toBe('192.168.1.57/24 is not a subnet, did you mean 192.168.1.0/24?')
		->and($seen['same_rules_as_the_server'])->toBe(array_map(fn($case) => tailscale_routes($case) !== null,$cases))
		->and($seen['tab_clicked'])->toBe('information')
		->and($seen['ping'])->toBe('direct, 3ms')
		->and($seen['arrow_at_the_top'])->toBeFalse()
		->and($seen['arrow_after_scrolling'])->toBeTrue()
		->and($seen['buttons_outside_the_scrolling'])->toBeTrue()
		->and($seen['scroll_after_the_arrow'])->toBe(0)
		->and($seen['connection_by_itself'])->toBe('Running')
		->and($seen['ping_after_update'])->toBe('direct, 3ms')
		->and($seen['typed_after_update'])->toBe('192.168.1.57/24')
		->and($seen['link_without_certificates'])->toBe(0)
		->and($seen['warning_without_certificates'])->toBeTrue()
		->and($seen['buttons_without_certificates'])->toBe(['Turn off','Refresh'])
		->and($seen['never_reloaded'])->toBeTrue()
		->and($seen['enter_saves'])->toBe(1)
		->and($seen['chooser_writes_into'])->toBe('send_file')
		->and($seen['ping_without_server'])->toBe('no answer from the server, load the page again')
		->and($seen['update_without_server'])->toBe('No answer from the server, load the page again.')
		->and($seen['newer_version'])->toBe('1.0.0, version 2.0.0 is available: use Update')
		->and($seen['progress'])->toBe('Already up to date')
		->and($seen['asked'])->toContain('upgrade','status')->not->toContain('uninstall')
		->and($seen['information_by_itself'])->toBe('fresh information');
})->skip(!getenv('CI') && (chrome() === null || !getenv('XIGMANAS_SRC')),'needs Chrome and XIGMANAS_SRC');

it('answers the buttons of the page',function () {
	$folder = sys_get_temp_dir() . '/ts-post-' . bin2hex(random_bytes(6));
	falseExtension($folder);
	[$server,$port] = startServer($folder);
	$ask = function(array $post = null,string $query = '') use ($port) : array {
		$options = ['follow_location' => 0,'ignore_errors' => true,'timeout' => 30];
		if($post !== null):
			$options += ['method' => 'POST','header' => 'Content-Type: application/x-www-form-urlencoded','content' => http_build_query($post)];
		endif;
		$body = (string)file_get_contents("http://127.0.0.1:$port/tailscale_ext.php$query",false,stream_context_create(['http' => $options]));
		return [(int)explode(' ',http_get_last_response_headers()[0])[1],$body];
	};
	try {
//		done: the page is shown again
		foreach([['action' => 'start'],['action' => 'exit_on'],['action' => 'routes','routes' => '10.0.0.0/8'],['action' => 'name','hostname' => 'nas2'],
				['action' => 'serve_on'],['action' => 'serve_off'],['action' => 'taildrop','taildrop' => ''],['jail_off' => '10.0.0.5']] as $post):
			expect($ask($post)[0])->toBe(302,json_encode($post));
		endforeach;
//		refused: the page says why
		foreach([[['action' => 'routes','routes' => '10.0.0.1/8'],'is no subnet'],[['action' => 'name','hostname' => 'a b'],'A name may only have'],
				[['action' => 'name','hostname' => 'broken'],'it failed'],[['action' => 'send','send_to' => '1.2.3.4'],'Choose a device which is online.'],
				[['action' => 'send','send_to' => '100.64.0.2','send_file' => '/etc/hosts'],'Choose a file under /mnt.'],
				[['jail_on' => '1','jail_ip' => '10.0.0.5'],'There is no running jail']] as [$post,$why]):
			expect($ask($post)[1])->toContain($why);
		endforeach;
		expect(json_decode($ask(['ping' => '100.64.0.2'])[1],true)['text'])->toBe('direct, 3ms')
			->and($ask(['ping' => '8.8.8.8'])[0])->toBe(403)
			->and(json_decode($ask(['maintenance' => 'version'])[1],true))->toBe(['used' => '1.0.0','offered' => '1.0.0'])
			->and(json_decode($ask(['maintenance' => 'package_version'])[1],true))->toBe(['used' => '1.2.3','offered' => '1.4.0'])
			->and(json_decode($ask(['maintenance' => 'status'])[1],true))->toHaveKeys(['state','log'])
			->and($ask(['maintenance' => 'uninstall'])[0])->toBe(200)
			->and(json_decode($ask(null,'?refresh=1')[1],true)['information'])->toContain('Version');
	} finally {
		stopServer($server,$folder);
	}
})->skip(!is_executable('/bin/timeout'),'needs /bin/timeout');
