<?php
// serves the page of the extension with "php -S", the folder of the extension is in TS_PAGE
$folder = getenv('TS_PAGE');
$path = parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$files = [
	'/jquery.js' => getenv('XIGMANAS_SRC') . '/www/js/jquery.min.js',
	'/scenario.js' => __DIR__ . '/scenario.js',
	'/cases.js' => $folder . '/cases.js',
	'/ext/tailscale/tailscale.js' => $folder . '/gui/ext/tailscale/tailscale.js',
	'/ext/tailscale/tailscale.css' => $folder . '/gui/ext/tailscale/tailscale.css'
];
if(isset($files[$path])):
	header('Content-Type: ' . (str_ends_with($path,'.css') ? 'text/css' : 'text/javascript'));
	readfile($files[$path]);
elseif($path === '/switch'):
//	the tailnet changes: the next "status" of the false tailscale tells something else
	copy($folder . '/second.json',$folder . '/status.json');
elseif($path === '/tailscale_ext.php'):
	set_include_path(__DIR__ . '/stubs');
	if(function_exists('pcov\start')):
		\pcov\start();
		register_shutdown_function(function() use ($folder) {
			\pcov\stop();
			file_put_contents($folder . '/coverage-' . bin2hex(random_bytes(6)),serialize(\pcov\collect()));
		});
	endif;
	require $folder . '/gui/tailscale_ext.php';
else:
	http_response_code(404);
endif;
