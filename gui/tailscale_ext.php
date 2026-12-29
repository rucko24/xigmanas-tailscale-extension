<?php
require_once 'auth.inc';
require_once 'guiconfig.inc';
require_once __DIR__ . '/tailscale-lib.inc';

$script = dirname(__DIR__) . '/tailscale-ext';
$cli = dirname(__DIR__) . '/dist/usr/local/bin/tailscale';
$labels = ['start' => 'Start service','stop' => 'Stop service','up' => 'Connect','down' => 'Disconnect','logout' => 'Log out'];

if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($labels[$_POST['action'] ?? ''])):
	mwexec(escapeshellarg($script) . ' ' . escapeshellarg($_POST['action']));
	sleep(3); // the sign-in address needs a moment
	header('Location: tailscale_ext.php');
	exit;
endif;

$daemon = mwexec('pgrep -F /var/run/tailscale-ext.pid') === 0;
$status = tailscale_status($daemon ? (string)shell_exec(escapeshellarg($cli) . ' status --json 2>/dev/null') : '');
$h = fn(string $text) : string => htmlspecialchars($text,ENT_QUOTES);
$pgtitle = [gettext('Extensions'),'Tailscale'];
include 'fbegin.inc';
?>
<form action="tailscale_ext.php" method="post" name="iform" id="iform">
<table id="area_data"><tbody><tr><td id="area_data_frame">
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
<?php include 'formend.inc';?>
</td></tr></tbody></table>
</form>
<?php
include 'fend.inc';
