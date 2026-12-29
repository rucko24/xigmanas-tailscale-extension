<?php
// adds or removes the start task of the extension in System > Advanced > Command scripts
require_once 'autoload.php';
require_once 'config.inc';
require_once 'util.inc';

use common\arr;

// php-cgi does not fill argv
$action = getenv('TS_ACTION');
$command = getenv('TS_COMMAND');
$params = &arr::make_branch($config,'rc','param');
$others = array_values(array_filter($params,fn($param) => ($param['value'] ?? '') !== $command));
if($action === 'add'):
	$others[] = [
		'uuid' => uuid(),
		'name' => 'Tailscale Extension',
		'value' => $command,
		'comment' => 'Start Tailscale',
		'typeid' => '2',
		'enable' => true
	];
endif;
$params = $others;
unset($params);
write_config();
