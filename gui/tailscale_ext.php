<?php
require_once 'autoload.php';
require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once __DIR__ . '/tailscale-lib.inc';

use common\session;

$folder = dirname(__DIR__);
$script = $folder . '/tailscale-ext';
$cli = $folder . '/dist/usr/local/bin/tailscale';
// the folder where "tailscale-ext upgrade" tells how far it is
$upgrade = '/var/run/tailscale-ext-upgrade';
$labels = ['start' => 'Start service','stop' => 'Stop service','up' => 'Connect','down' => 'Disconnect','logout' => 'Log out'];
$run = fn(string $arguments) : string => '/bin/sh ' . escapeshellarg($script) . ' ' . $arguments;
$input_errors = [];
$wanted_routes = null;

// answers a button of the maintenance tab and ends, auth.inc has checked the request
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['maintenance'])):
	header('Content-Type: application/json');
	header('Cache-Control: no-store');
	if(!session::is_admin()):
		http_response_code(403);
		exit;
	endif;
//	run it on its own, after the answer has been sent
	$detach = function(string $command) : void {
		exec(sprintf('/usr/sbin/daemon -f /bin/sh -c %s < /dev/null > /dev/null 2>&1',escapeshellarg('sleep 1; ' . $command)));
	};
	$begin = function() use ($upgrade) : bool {
		if(trim((string)@file_get_contents($upgrade . '/state')) === 'running' && time() - (int)@filemtime($upgrade . '/log') <= 120):
			return false;
		endif;
		@mkdir($upgrade);
		file_put_contents($upgrade . '/state',"running\n");
		file_put_contents($upgrade . '/log','');
		return true;
	};
	$reply = [];
	switch($_POST['maintenance']):
		case 'uninstall':
			$detach($run(isset($_POST['delete_folder']) ? 'remove --delete-folder' : 'remove'));
			break;
		case 'upgrade':
			if($begin()):
				$detach($run('upgrade'));
			endif;
			break;
		case 'package':
			if($begin()):
				$state = escapeshellarg($upgrade . '/state');
				$detach(sprintf('%s >> %s 2>&1 && echo done > %s || echo error > %s',$run('update'),escapeshellarg($upgrade . '/log'),$state,$state));
			endif;
			break;
		case 'version':
			$part = explode(' ',(string)exec($run('version')));
			$reply = ['used' => $part[0] ?: '-','offered' => $part[1] ?? '-'];
			break;
		case 'status':
			$reply = ['state' => trim((string)@file_get_contents($upgrade . '/state')),'log' => (string)@file_get_contents($upgrade . '/log')];
			break;
	endswitch;
	echo json_encode($reply,JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
endif;

if($_SERVER['REQUEST_METHOD'] === 'POST'):
	$action = $_POST['action'] ?? '';
	if(isset($labels[$action])):
		mwexec($run(escapeshellarg($action)));
		sleep(3); // the sign-in address needs a moment
		header('Location: tailscale_ext.php');
		exit;
	elseif(($action === 'exit_on' || $action === 'exit_off') && session::is_admin()):
		exec($run('exit-node ' . ($action === 'exit_on' ? 'on' : 'off')) . ' 2>&1',$output,$retval);
		if($retval === 0):
			header('Location: tailscale_ext.php');
			exit;
		endif;
		$input_errors[] = implode(' ',$output);
	elseif($action === 'routes' && session::is_admin()):
		$wanted_routes = (string)($_POST['routes'] ?? '');
		$routes = tailscale_routes($wanted_routes,$wrong);
		if($routes === null):
			$input_errors[] = sprintf('"%s" is no subnet, write it as 192.168.1.0/24.',$wrong);
		else:
			exec($run('routes ' . escapeshellarg(implode(',',$routes))) . ' 2>&1',$output,$retval);
			if($retval === 0):
				header('Location: tailscale_ext.php');
				exit;
			endif;
			$input_errors[] = implode(' ',$output);
		endif;
	endif;
endif;

$daemon = mwexec('pgrep -F /var/run/tailscale-ext.pid') === 0;
$status = tailscale_status($daemon ? (string)shell_exec(escapeshellarg($cli) . ' status --json 2>/dev/null') : '');

// the text of the tab "Information"
$information = function() use ($cli,$daemon) : string {
	if(!is_executable($cli)):
		return 'Tailscale is not installed.';
	endif;
	$text = 'Updated: ' . date('H:i:s') . "\n\nVersion\n" . shell_exec(escapeshellarg($cli) . ' version 2>&1');
	return $text . "\nStatus\n" . ($daemon ? shell_exec(escapeshellarg($cli) . ' status 2>&1') : "The service is stopped.\n");
};
$log = function() : string {
	$text = (string)shell_exec('/usr/bin/tail -n 500 /var/log/tailscaled.log 2>/dev/null');
	return $text === '' ? 'The log is empty.' : $text;
};
if(isset($_GET['refresh'])):
	header('Content-Type: application/json');
	header('Cache-Control: no-store');
	echo json_encode(session::is_admin() ? ['information' => $information(),'log' => $log()] : [],JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
endif;

$saved = trim((string)@file_get_contents($folder . '/state/routes'));
$saved_routes = $saved === '' ? [] : explode(',',$saved);
// the address in use, the settings only say "dhcp" when it is given by the router
$lan_if = (string)($config['interfaces']['lan']['if'] ?? '');
$lan_network = $lan_if === '' ? null : tailscale_network((string)get_ipaddr($lan_if),(int)get_subnet_bits($lan_if));
$exit_offered = is_file($folder . '/state/exit_node');
$expiry = tailscale_expiry($status['expiry'],time());
$version = trim((string)@file_get_contents($folder . '/version'));
$h = fn(string $text) : string => htmlspecialchars($text,ENT_QUOTES);
$texts = [
	'invalid' => '%s is not a valid subnet',
	'meant' => '%s is not a subnet, did you mean %s?',
	'subnets' => '%s subnets',
	'iconOk' => $g_img['ena'],
	'iconError' => 'images/fm_img/smallicons/cross-script.png',
	'checking' => 'Checking...',
	'unknown' => '%s, could not ask GitHub for the newest one',
	'current' => '%s, up to date',
	'newer' => '%s, version %s is available: use Update',
	'starting' => 'Starting...',
	'silent' => 'No answer from the server, load the page again.',
	'confirm' => 'Uninstall Tailscale?',
	'removing' => 'Tailscale is being removed. In a few seconds the start page opens.'
];
$pgtitle = [gettext('Extensions'),'Tailscale'];
include 'fbegin.inc';
?>
<link href="/ext/tailscale/tailscale.css?v=<?=(int)@filemtime(__DIR__ . '/ext/tailscale/tailscale.css');?>" rel="stylesheet" type="text/css">
<table id="area_navigator"><tbody><tr><td class="tabnavtbl"><ul id="tabnav">
<?php foreach(['settings' => 'Settings','information' => 'Information','log' => 'Log','maintenance' => 'Maintenance'] as $tab => $title):?>
	<li class="<?=$tab === 'settings' ? 'tabact' : 'tabinact';?>"><a href="#<?=$tab;?>"><span><?=$title;?></span></a></li>
<?php endforeach;?>
</ul></td></tr></tbody></table>
<form action="tailscale_ext.php" method="post" name="iform" id="iform" class="pagecontent"><div class="area_data_top"></div><div id="area_data_frame">

<div data-ts-tab="settings">
<?php
	if(!empty($input_errors)):
		print_input_errors($input_errors);
	endif;
?>
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('Tailscale',2);?></thead>
		<tbody>
			<tr><td class="celltag">Service</td><td class="celldata"><?=$daemon ? 'Running' : 'Stopped';?></td></tr>
			<tr><td class="celltag">Connection</td><td class="celldata"><?=$h($daemon ? $status['state'] : '-');?></td></tr>
<?php if($status['auth_url'] !== ''):?>
			<tr><td class="celltag">Sign in</td><td class="celldata">
				<a href="<?=$h($status['auth_url']);?>" target="_blank" rel="noopener noreferrer"><?=$h($status['auth_url']);?></a>
				<br>Open this address to add the NAS to your network, then reload the page.
			</td></tr>
<?php endif;?>
			<tr><td class="celltag">This NAS</td><td class="celldata"><?=$h(trim($status['name'] . ' ' . implode(' ',$status['ips'])));?></td></tr>
<?php if($status['state'] === 'Running'):?>
			<tr><td class="celltag">Key expiry</td><td class="celldata">
<?php	if($expiry === null):?>
				The key does not expire.
<?php	else:?>
				<span<?=$expiry['soon'] ? ' style="color: #c00000; font-weight: bold;"' : '';?>><?=$expiry['expired'] ? 'Expired on ' . $h($expiry['date']) : $h($expiry['date']) . ', in ' . $expiry['days'] . ' days';?></span>
				<br>After that day the NAS leaves your network until you sign in again. To keep it, choose <b>Disable key expiry</b> for it in the <a href="https://login.tailscale.com/admin/machines" target="_blank" rel="noopener noreferrer">admin console</a>.
<?php	endif;?>
			</td></tr>
<?php endif;?>
			<tr><td class="celltag">Exit node</td><td class="celldata">
				<?=!$exit_offered ? 'Not offered' : ($status['exit_node'] ? 'Offered and approved' : ($status['state'] === 'Running' ? 'Offered, waiting for approval' : 'Offered'));?>
				<button type="submit" class="formbtn" name="action" value="<?=$exit_offered ? 'exit_off' : 'exit_on';?>" style="margin-left: 0.6em;"<?=$daemon ? '' : ' disabled';?>><?=$exit_offered ? 'Stop offering' : 'Offer as exit node';?></button>
				<br>Your other devices can reach the internet through the connection of the NAS. Approve it in the <a href="https://login.tailscale.com/admin/machines" target="_blank" rel="noopener noreferrer">admin console</a> (Edit route settings), then choose this NAS as exit node on the device.
			</td></tr>
			<tr><td class="celltag">Subnet routes</td><td class="celldata">
				<input type="text" class="formfld" name="routes" id="routes" size="50" value="<?=$h($wanted_routes ?? $saved);?>" placeholder="<?=$h($lan_network ?? '192.168.1.0/24');?>"<?=$daemon ? '' : ' disabled';?>>
				<button type="submit" class="formbtn" name="action" value="routes" id="save_routes"<?=$daemon ? '' : ' disabled';?>>Save routes</button>
				<br>Networks behind the NAS which your other devices may reach, separated by commas. <?=$lan_network === null ? 'With' : 'Your LAN is <b>' . $h($lan_network) . '</b>: with';?> the LAN you also reach the WebGUI, at its usual address. Empty offers none.
				<br>Each one has to be approved in the <a href="https://login.tailscale.com/admin/machines" target="_blank" rel="noopener noreferrer">admin console</a> of Tailscale (Edit route settings).
<?php foreach($saved_routes as $route):?>
				<br><code><?=$h($route);?></code> <?=in_array($route,$status['approved'],true) ? 'approved' : ($status['state'] === 'Running' ? 'waiting for approval' : 'saved');?>
<?php endforeach;?>
			</td></tr>
		</tbody>
	</table>
	<table class="area_data_selection">
		<thead>
<?php html_titleline2('Devices',4);?>
			<tr><th class="lhell">Name</th><th class="lhell">Addresses</th><th class="lhell">System</th><th class="lhebl">Online</th></tr>
		</thead>
		<tbody>
<?php foreach($status['peers'] as $peer):?>
			<tr><td class="lcell"><?=$h($peer['name']);?></td><td class="lcell"><?=$h(implode(', ',$peer['ips']));?></td><td class="lcell"><?=$h($peer['os']);?></td><td class="lcebl"><?=$peer['online'] ? 'yes' : 'no';?></td></tr>
<?php endforeach;?>
		</tbody>
	</table>
	<div id="submit">
<?php foreach(tailscale_actions($daemon,$status['state']) as $action):?>
		<button type="submit" class="formbtn" name="action" value="<?=$action;?>"><?=$labels[$action];?></button>
<?php endforeach;?>
	</div>
</div>

<div data-ts-tab="information" hidden="hidden">
	<table class="area_data_settings">
		<thead><?php html_titleline2('Information',1);?></thead>
		<tbody><tr><td class="celldata"><pre class="ts-box" id="ts_information"><?=$h($information());?></pre></td></tr></tbody>
	</table>
</div>

<div data-ts-tab="log" hidden="hidden">
	<table class="area_data_settings">
		<thead><?php html_titleline2('Messages of tailscaled',1);?></thead>
		<tbody><tr><td class="celldata"><pre class="ts-box" id="ts_log"><?=$h(session::is_admin() ? $log() : '');?></pre></td></tr></tbody>
	</table>
</div>

<div data-ts-tab="maintenance" hidden="hidden">
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('Tailscale extension',2);?></thead>
		<tbody>
			<tr><td class="celltag">Version</td><td class="celldata" id="ts_version"><?=$h($version);?></td></tr>
			<tr><td class="celltag">Folder</td><td class="celldata"><?=$h($folder);?></td></tr>
			<tr><td class="celltag">Service Active</td><td class="celldata"><?=$daemon ? 'Yes' : 'No';?></td></tr>
			<?php html_separator();?>
		</tbody>
	</table>
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('Update',2);?></thead>
		<tbody>
			<tr><td class="celltag">Extension</td><td class="celldata">
				<b>Update</b> gets the last release of the extension published on GitHub. The sign-in and the routes are kept.
			</td></tr>
			<tr><td class="celltag">Tailscale</td><td class="celldata">
				<b>Update Tailscale</b> gets the newest FreeBSD package and restarts the service: a connection through Tailscale drops for a moment.
				<pre id="ts_progress" hidden="hidden"></pre>
			</td></tr>
			<?php html_separator();?>
		</tbody>
	</table>
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('Uninstall',2);?></thead>
		<tbody>
			<tr><td class="celltag">Uninstall</td><td class="celldata">
				Stops the service, removes the menu and the start task. The sign-in is kept in the folder of the extension.<br>
				<label><input type="checkbox" name="delete_folder" value="yes"> Also delete the folder of the extension, the sign-in with it</label>
			</td></tr>
		</tbody>
	</table>
	<div id="submit">
		<button type="submit" class="formbtn" data-ts-action="upgrade">Update</button>
		<button type="submit" class="formbtn" data-ts-action="package">Update Tailscale</button>
		<button type="submit" class="formbtn" data-ts-action="refresh">Refresh</button>
		<button type="submit" class="formbtn" data-ts-action="uninstall">Uninstall</button>
	</div>
</div>

<?php include 'formend.inc';?>
</div><div class="area_data_pot"></div></form>
<script>
var tailscaleTexts = <?=json_encode($texts,JSON_HEX_TAG);?>;
</script>
<script src="/ext/tailscale/tailscale.js?v=<?=(int)@filemtime(__DIR__ . '/ext/tailscale/tailscale.js');?>"></script>
<?php
include 'fend.inc';
