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
// what "tailscale-ext send" tells and the program while it sends
$sending = fn() : bool => mwexec('pgrep -F /var/run/tailscale-ext-send.pid') === 0;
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
		case 'package_version':
			$part = explode(' ',(string)exec($run('package-version')));
			$reply = ['used' => $part[0] ?: '-','offered' => $part[1] ?? '-'];
			break;
		case 'status':
//			the WebGUI keeps compiled pages for a minute: the new ones have to show at once
			if(trim((string)@file_get_contents($upgrade . '/state')) === 'done' && function_exists('opcache_reset')):
				opcache_reset();
			endif;
			$reply = ['state' => trim((string)@file_get_contents($upgrade . '/state')),'log' => (string)@file_get_contents($upgrade . '/log')];
			break;
	endswitch;
	echo json_encode($reply,JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
endif;

// how the WebGUI is reached on the LAN, for "tailscale serve"
$lan_if = (string)($config['interfaces']['lan']['if'] ?? '');
$lan_address = $lan_if === '' ? '' : (string)get_ipaddr($lan_if);
$serve_target = tailscale_serve_target((string)($config['system']['webgui']['protocol'] ?? 'http'),$lan_address,(string)($config['system']['webgui']['port'] ?? ''));
// runs a command of the script, the page is shown again when it worked
$try = function(string $arguments) use ($run,&$input_errors) : void {
	exec($run($arguments) . ' 2>&1',$output,$retval);
	if($retval === 0):
		header('Location: tailscale_ext.php');
		exit;
	endif;
	$input_errors[] = implode(' ',$output);
};

// the jails which may be exposed, and the routes saved now
$jails = fn() : array => tailscale_jails((string)shell_exec('/usr/sbin/jls jid name ip4.addr 2>/dev/null'),
	fn(int $jid) : string => (string)shell_exec('/sbin/ifconfig -j ' . $jid . ' -a inet 2>/dev/null'),[$lan_address]);
$routes_saved = fn() : array => preg_split('/,/',trim((string)@file_get_contents($folder . '/state/routes')),-1,PREG_SPLIT_NO_EMPTY);

// a ping to a device of the list, the answer goes into its row
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ping'])):
	header('Content-Type: application/json');
	header('Cache-Control: no-store');
	$known = array_merge([],...array_column(tailscale_status((string)shell_exec(escapeshellarg($cli) . ' status --json 2>/dev/null'))['peers'],'ips'));
	if(!session::is_admin() || !in_array($_POST['ping'],$known,true)):
		http_response_code(403);
		exit;
	endif;
	echo json_encode(tailscale_ping_result((string)shell_exec('/bin/timeout 20 ' . escapeshellarg($cli) . ' ping --c 5 --timeout 3s ' . escapeshellarg($_POST['ping']) . ' 2>&1')));
	exit;
endif;

if($_SERVER['REQUEST_METHOD'] === 'POST'):
	$action = $_POST['action'] ?? '';
	$field = fn(string $name) : string => is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
	if(isset($labels[$action])):
		mwexec($run(escapeshellarg($action)));
		sleep(3); // the sign-in address needs a moment
		header('Location: tailscale_ext.php');
		exit;
	elseif(!session::is_admin()):
		$input_errors[] = 'Only the administrator can change this.';
	elseif($action === 'exit_on' || $action === 'exit_off'):
		$try('exit-node ' . ($action === 'exit_on' ? 'on' : 'off'));
	elseif($action === 'routes'):
		$wanted_routes = $field('routes');
		$routes = tailscale_routes($wanted_routes,$wrong);
		if($routes === null):
			$input_errors[] = sprintf('"%s" is no subnet, write it as 192.168.1.0/24.',$wrong);
		else:
			$try('routes ' . escapeshellarg(implode(',',$routes)));
		endif;
	elseif($action === 'send'):
//		only an online device of the list and a file of a disk are taken from the browser
		$online = array_filter(tailscale_status((string)shell_exec(escapeshellarg($cli) . ' status --json 2>/dev/null'))['peers'],fn($peer) => $peer['online']);
		$device = $field('send_to');
		$file = realpath($field('send_file'));
		if(!in_array($device,array_map(fn($peer) => $peer['ips'][0] ?? '',$online),true)):
			$input_errors[] = 'Choose a device which is online.';
		elseif($file === false || !is_file($file) || !str_starts_with($file,'/mnt/')):
			$input_errors[] = 'Choose a file under /mnt.';
		elseif($sending()):
			$input_errors[] = 'A file is still being sent, wait for it.';
		else:
//			a big file takes long: it goes on by itself, the page shows how it went
			@unlink('/var/run/tailscale-ext-send');
			exec(sprintf('/usr/sbin/daemon -f /bin/sh -c %s < /dev/null > /dev/null 2>&1',escapeshellarg($run('send ' . escapeshellarg($device) . ' ' . escapeshellarg($file)))));
			sleep(1);
			header('Location: tailscale_ext.php');
			exit;
		endif;
	elseif(isset($_POST['jail_on'])):
//		only the address of a running jail is taken from the browser
		if(in_array($field('jail_ip'),array_column($jails(),'ip'),true)):
			$try('routes ' . escapeshellarg(implode(',',array_unique([...$routes_saved(),$field('jail_ip') . '/32']))));
		else:
			$input_errors[] = 'There is no running jail with that address.';
		endif;
	elseif(isset($_POST['jail_off'])):
		$try('routes ' . escapeshellarg(implode(',',array_diff($routes_saved(),[$field('jail_off') . '/32']))));
	elseif($action === 'name'):
		if(tailscale_name_ok($field('hostname'))):
			$try('name ' . escapeshellarg($field('hostname')));
		else:
			$input_errors[] = 'A name may only have letters, digits and hyphens, up to 63.';
		endif;
	elseif($action === 'serve_on' && $serve_target !== null):
		$try('serve on ' . escapeshellarg($serve_target));
	elseif($action === 'serve_off'):
		$try('serve off');
	elseif($action === 'taildrop'):
		$folder_wanted = $field('taildrop');
		$try('taildrop ' . escapeshellarg($folder_wanted === '' ? 'off' : $folder_wanted));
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

$saved_routes = $routes_saved();
$saved = implode(',',$saved_routes);
$jail_list = $jails();
$sent = tailscale_send((string)@file_get_contents('/var/run/tailscale-ext-send'),$sending());
// the address in use, the settings only say "dhcp" when it is given by the router
$name_saved = trim((string)@file_get_contents($folder . '/state/hostname'));
$taildrop = trim((string)@file_get_contents($folder . '/state/taildrop'));
$serving = $daemon && tailscale_serving((string)shell_exec(escapeshellarg($cli) . ' serve status --json 2>/dev/null'));
$lan_network = $lan_if === '' ? null : tailscale_network((string)get_ipaddr($lan_if),(int)get_subnet_bits($lan_if));
$exit_offered = is_file($folder . '/state/exit_node');
$expiry = tailscale_expiry($status['expiry'],time());
$version = trim((string)@file_get_contents($folder . '/version'));
$live = isset($_GET['live']);
$h = fn(string $text) : string => htmlspecialchars($text,ENT_QUOTES);
$texts = [
	'invalid' => '%s is not a valid subnet',
	'meant' => '%s is not a subnet, did you mean %s?',
	'subnets' => '%s subnets',
	'iconOk' => $g_img['ena'],
	'iconError' => 'images/fm_img/smallicons/cross-script.png',
	'updated' => 'Updated at %s',
	'checking' => 'Checking...',
	'unknown' => '%s, could not ask GitHub for the newest one',
	'current' => '%s, up to date',
	'newer' => '%s, version %s is available: use Update',
	'noPackage' => '%s, could not ask for the newest package',
	'newerPackage' => '%s, version %s is available: use Update Tailscale',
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
<div class="ts-box">
<?php
	if(!empty($input_errors)):
		print_input_errors($input_errors);
	endif;
?>
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('Tailscale',2);?></thead>
		<tbody>
			<tr><td class="celltag">Service</td><td class="celldata" data-live="service"><?=$daemon ? 'Running' : 'Stopped';?></td></tr>
			<tr><td class="celltag">Connection</td><td class="celldata" data-live="connection"><?=$h($daemon ? $status['state'] : '-');?></td></tr>
			<tr id="ts_signin" data-live="signin"<?=$status['auth_url'] === '' ? ' hidden="hidden"' : '';?>><td class="celltag">Sign in</td><td class="celldata">
<?php if($status['auth_url'] !== ''):?>
				<a href="<?=$h($status['auth_url']);?>" target="_blank" rel="noopener noreferrer"><?=$h($status['auth_url']);?></a>
				<br>Open this address to add the NAS to your network, then reload the page.
<?php endif;?>
			</td></tr>
			<tr><td class="celltag">This NAS</td><td class="celldata" data-live="nas"><?=$h(trim($status['name'] . ' ' . implode(' ',$status['ips'])));?></td></tr>
			<tr><td class="celltag">Key expiry</td><td class="celldata" data-live="expiry">
<?php if($status['state'] !== 'Running'):?>
				-
<?php else:?>
<?php	if($expiry === null):?>
				The key does not expire.
<?php	else:?>
				<span<?=$expiry['soon'] ? ' style="color: #c00000; font-weight: bold;"' : '';?>><?=$expiry['expired'] ? 'Expired on ' . $h($expiry['date']) : $h($expiry['date']) . ', in ' . $expiry['days'] . ' days';?></span>
				<br>After that day the NAS leaves your network until you sign in again. To keep it, choose <b>Disable key expiry</b> for it in the <a href="https://login.tailscale.com/admin/machines" target="_blank" rel="noopener noreferrer">admin console</a>.
<?php	endif;?>
<?php endif;?>
			</td></tr>
			<?php html_separator();?>
		</tbody>
	</table>
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('This NAS in your network',2);?></thead>
		<tbody>
			<tr><td class="celltag">Name</td><td class="celldata">
				<input type="text" class="formfld" name="hostname" id="hostname" size="32" data-button="save_name" value="<?=$h($name_saved);?>" placeholder="<?=$h($status['name']);?>"<?=$daemon ? '' : ' disabled';?>>
				<button type="submit" class="formbtn" name="action" value="name" id="save_name"<?=$daemon ? '' : ' disabled';?>>Save name</button>
				<br>How the NAS appears in your network: letters, digits and hyphens. Empty uses the name of the system.
			</td></tr>
			<tr><td class="celltag">WebGUI with HTTPS</td><td class="celldata" data-live="https">
<?php $no_certificates = $status['state'] === 'Running' && !$status['https'];?>
<?php if($no_certificates):?>
				<b style="color: #c00000;">Not available: HTTPS Certificates are off in your Tailscale account.</b>
				Enable them in the <a href="https://login.tailscale.com/admin/dns" target="_blank" rel="noopener noreferrer">DNS page of the admin console</a><?=$serving ? ', or press Turn off.' : '.';?>
<?php elseif($serving):?>
				<a href="https://<?=$h($status['dns']);?>" target="_blank" rel="noopener noreferrer">https://<?=$h($status['dns']);?></a>
<?php else:?>
				Off
<?php endif;?>
				<br>Opens the WebGUI from your other devices with a valid certificate, without a subnet router. Only your network reaches it. The first time, the certificate takes about a minute.
				<br>The name of the NAS and of your network are written in the public list of certificates.
			</td></tr>
			<tr><td class="celltag"></td><td class="celldata" data-live="https_buttons">
<?php if($serving):?>
				<button type="submit" class="formbtn" name="action" value="serve_off">Turn off</button>
<?php else:?>
				<button type="submit" class="formbtn" name="action" value="serve_on"<?=$status['https'] && $serve_target !== null ? '' : ' disabled';?>>Turn on</button>
<?php endif;?>
				<button type="submit" class="formbtn ts-refresh">Refresh</button>
			</td></tr>
			<tr><td class="celltag">Receive files</td><td class="celldata">
				<input type="text" class="formfld" name="taildrop" id="taildrop" size="50" data-button="save_taildrop" value="<?=$h($taildrop);?>" placeholder="/mnt/pool/incoming"<?=$daemon ? '' : ' disabled';?>>
				<input type="button" class="formbtn" id="browse_taildrop" value="..." title="Choose a folder"<?=$daemon ? '' : ' disabled';?>>
				<button type="submit" class="formbtn" name="action" value="taildrop" id="save_taildrop"<?=$daemon ? '' : ' disabled';?>>Save folder</button>
				<br>Folder where the files you send to the NAS with Taildrop are stored. It has to exist, under /mnt. Empty turns it off.
			</td></tr>
			<tr><td class="celltag">Send a file</td><td class="celldata">
				<input type="text" class="formfld" name="send_file" id="send_file" size="40" data-button="send_button" value="<?=$h(is_string($_POST['send_file'] ?? null) ? $_POST['send_file'] : '');?>" placeholder="/mnt/pool/photos/holidays.zip"<?=$daemon ? '' : ' disabled';?>>
				<input type="button" class="formbtn" id="browse_send" value="..." title="Choose a file"<?=$daemon ? '' : ' disabled';?>>
				<span data-live="targets" style="margin-left: 0.6em;">
<?php $targets = array_filter($status['peers'],fn($peer) => $peer['online'] && isset($peer['ips'][0]));?>
<?php if($targets !== []):?>
					to <select class="formfld" name="send_to" id="send_to" aria-label="Device">
<?php foreach($targets as $peer):?>
						<option value="<?=$h($peer['ips'][0]);?>"><?=$h($peer['name']);?></option>
<?php endforeach;?>
					</select>
					<button type="submit" class="formbtn" name="action" value="send" id="send_button" style="margin-left: 0.6em;">Send</button>
<?php else:?>
					No other device is online.
<?php endif;?>
				</span>
				<span data-live="sent">
<?php if($sent !== null):
	$names = array_column(array_map(fn($peer) => ['ip' => $peer['ips'][0] ?? '','name' => $peer['name']],$status['peers']),'name','ip');
	$to = $names[$sent['ip']] ?? $sent['ip'];?>
					<br><b><?=$h(match($sent['result']) {
						'sending' => sprintf('Sending %s to %s...',$sent['file'],$to),
						'done' => sprintf('%s was sent to %s.',$sent['file'],$to),
						default => sprintf('%s could not be sent to %s: %s',$sent['file'],$to,$sent['error'])
					});?></b>
<?php endif;?>
				</span>
				<br>Sends a file of the NAS to one of your devices with Taildrop, wherever it is. A phone shows it as a notification.
			</td></tr>
			<?php html_separator();?>
		</tbody>
	</table>
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('Share the connection of the NAS',2);?></thead>
		<tbody>
			<tr><td class="celltag">Exit node</td><td class="celldata" data-live="exit">
				<?=!$exit_offered ? 'Not offered' : ($status['exit_node'] ? 'Offered and approved' : ($status['state'] === 'Running' ? 'Offered, waiting for approval' : 'Offered'));?>
				<button type="submit" class="formbtn" name="action" value="<?=$exit_offered ? 'exit_off' : 'exit_on';?>" style="margin-left: 0.6em;"<?=$daemon ? '' : ' disabled';?>><?=$exit_offered ? 'Stop offering' : 'Offer as exit node';?></button>
				<br>Your other devices can reach the internet through the connection of the NAS. Approve it in the <a href="https://login.tailscale.com/admin/machines" target="_blank" rel="noopener noreferrer">admin console</a> (Edit route settings), then choose this NAS as exit node on the device.
			</td></tr>
			<tr><td class="celltag">Subnet routes</td><td class="celldata">
				<input type="text" class="formfld" name="routes" id="routes" size="50" data-button="save_routes" value="<?=$h($wanted_routes ?? $saved);?>" placeholder="<?=$h($lan_network ?? '192.168.1.0/24');?>"<?=$daemon ? '' : ' disabled';?>>
				<button type="submit" class="formbtn" name="action" value="routes" id="save_routes"<?=$daemon ? '' : ' disabled';?>>Save routes</button>
				<br>Networks behind the NAS which your other devices may reach, separated by commas. <?=$lan_network === null ? 'With' : 'Your LAN is <b>' . $h($lan_network) . '</b>: with';?> the LAN you also reach the WebGUI, at its usual address. Empty offers none.
				<br>Each one has to be approved in the <a href="https://login.tailscale.com/admin/machines" target="_blank" rel="noopener noreferrer">admin console</a> of Tailscale (Edit route settings).
<span data-live="routes">
<?php foreach($saved_routes as $route):?>
				<br><code><?=$h($route);?></code> <?=in_array($route,$status['approved'],true) ? 'approved' : ($status['state'] === 'Running' ? 'waiting for approval' : 'saved');?>
<?php endforeach;?>
				</span>
			</td></tr>
			<tr><td class="celltag">Jails</td><td class="celldata">
				<span data-live="jails">
<?php
$is_exposed = fn(array $jail) : bool => in_array($jail['ip'] . '/32',$saved_routes,true);
$shown = array_filter($jail_list,$is_exposed);
$offered = array_filter($jail_list,fn($jail) => !$is_exposed($jail));
?>
<?php if($offered !== []):?>
				<select class="formfld" name="jail_ip" id="jail_ip" aria-label="Jail"<?=$daemon ? '' : ' disabled';?>>
<?php foreach($offered as $jail):?>
					<option value="<?=$h($jail['ip']);?>"><?=$h($jail['name'] . ' (' . $jail['ip'] . ')');?></option>
<?php endforeach;?>
				</select>
				<button type="submit" class="formbtn" name="jail_on" value="1" style="margin-left: 0.6em;"<?=$daemon ? '' : ' disabled';?>>Expose</button>
<?php else:?>
				<?=$jail_list === [] ? 'No running jail has an address of its own. Start one, for example in Extensions &gt; Bastille, and press Refresh.' : 'All the running jails are exposed.';?>
<?php endif;?>
<?php if($shown !== []):?>
				<table style="border-collapse: collapse; margin-top: 0.6em;">
<?php foreach($shown as $jail):?>
					<tr style="border-top: 1px solid #ccc; border-bottom: 1px solid #ccc;">
						<td style="padding: 0.3em 1.2em 0.3em 0;"><b><?=$h($jail['name']);?></b></td>
						<td style="padding: 0.3em 1.2em 0.3em 0;"><code><?=$h($jail['ip']);?></code></td>
						<td style="padding: 0.3em 1.2em 0.3em 0;"><?=in_array($jail['ip'] . '/32',$status['approved'],true) ? 'exposed' : 'waiting for approval';?></td>
						<td style="padding: 0.3em 0;"><button type="submit" class="formbtn" name="jail_off" value="<?=$h($jail['ip']);?>"<?=$daemon ? '' : ' disabled';?>>Remove</button></td>
					</tr>
<?php endforeach;?>
				</table>
<?php endif;?>
				</span>
				<br><br>Reach one jail from your other devices, also away from home, without offering the whole LAN. The three steps, with a jail at 192.168.1.50 as the example:
				<ol style="margin: 0.4em 0;">
					<li>Press <b>Expose</b> next to the jail. It must be running.</li>
					<li>Open the <a href="https://login.tailscale.com/admin/machines" target="_blank" rel="noopener noreferrer">admin console</a>, on the row of <b><?=$h($status['name'] !== '' ? $status['name'] : 'this NAS');?></b> press <b>&#8943; &gt; Edit route settings</b>, tick <code>192.168.1.50/32</code> and save.</li>
					<li>On the phone or computer, with Tailscale connected, open the jail as at home: its address and the port of its service, for example <code>http://192.168.1.50:8096</code>.</li>
				</ol>
				All the ports of the jail are reachable.
			</td></tr>
			<?php html_separator();?>
		</tbody>
	</table>
	<table class="area_data_selection">
		<thead>
<?php html_titleline2('Devices',5);?>
			<tr><th class="lhell">Name</th><th class="lhell">Addresses</th><th class="lhell">System</th><th class="lhell">Online</th><th class="lhebl">Connection</th></tr>
		</thead>
		<tbody data-live="devices">
<?php foreach($status['peers'] as $peer):?>
			<tr><td class="lcell"><?=$h($peer['name']);?></td><td class="lcell"><?=$h(implode(', ',$peer['ips']));?></td><td class="lcell"><?=$h($peer['os']);?></td><td class="lcell"><?=$peer['online'] ? 'yes' : 'no';?></td><td class="lcebl">
<?php	if($peer['online'] && $status['state'] === 'Running' && isset($peer['ips'][0])):?>
				<button type="submit" class="formbtn" data-ping="<?=$h($peer['ips'][0]);?>">Ping</button> <span></span>
<?php	endif;?>
			</td></tr>
<?php endforeach;?>
		</tbody>
	</table>
</div>
	<div id="submit">
		<span data-live="actions">
<?php foreach(tailscale_actions($daemon,$status['state']) as $action):?>
		<button type="submit" class="formbtn" name="action" value="<?=$action;?>"><?=$labels[$action];?></button>
<?php endforeach;?>
		</span>
		<button type="submit" class="formbtn ts-refresh">Refresh</button>
		<span id="refreshed" aria-live="polite" style="margin-left: 0.6em;"></span>
	</div>
</div>

<div data-ts-tab="information" hidden="hidden">
	<table class="area_data_settings">
		<thead><?php html_titleline2('Information',1);?></thead>
		<tbody><tr><td class="celldata"><pre class="ts-box" id="ts_information"><?=$live ? '' : $h($information());?></pre></td></tr></tbody>
	</table>
</div>

<div data-ts-tab="log" hidden="hidden">
	<table class="area_data_settings">
		<thead><?php html_titleline2('Messages of tailscaled',1);?></thead>
		<tbody><tr><td class="celldata"><pre class="ts-box" id="ts_log"><?=!$live && session::is_admin() ? $h($log()) : '';?></pre></td></tr></tbody>
	</table>
</div>

<div data-ts-tab="maintenance" hidden="hidden">
	<table class="area_data_settings">
		<colgroup><col class="area_data_settings_col_tag"><col class="area_data_settings_col_data"></colgroup>
		<thead><?php html_titleline2('Tailscale extension',2);?></thead>
		<tbody>
			<tr><td class="celltag">Version</td><td class="celldata" id="ts_version"><?=$h($version);?></td></tr>
			<tr><td class="celltag">Tailscale</td><td class="celldata" id="ts_package_version">-</td></tr>
			<tr><td class="celltag">Folder</td><td class="celldata"><?=$h($folder);?></td></tr>
			<tr><td class="celltag">Service Active</td><td class="celldata"><?=$daemon ? 'Yes' : 'No';?></td></tr>
			<tr><td class="celltag"></td><td class="celldata"><button type="submit" class="formbtn" data-ts-action="refresh">Refresh</button></td></tr>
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
<div id="remarks">
	<div id="remark_note"><strong class="red">Note:</strong></div>
	<div>For general information visit the following link(s):</div>
	<div id="enumeration"><ul><li><a href="https://github.com/rucko24/xigmanas-tailscale-extension" target="_blank" rel="noopener noreferrer">Tailscale extension on GitHub: source code, releases and problems.</a></li></ul></div>
</div>
	<div id="submit">
		<button type="submit" class="formbtn" data-ts-action="upgrade">Update</button>
		<button type="submit" class="formbtn" data-ts-action="package">Update Tailscale</button>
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
