<?php
// the little of the WebGUI which the page uses
$config = ['interfaces' => ['lan' => ['if' => 'em0']],'system' => ['webgui' => ['protocol' => 'https','port' => '']]];
$g_img = ['ena' => 'ok.png'];
function mwexec(string $command) : int { return 0; }
function get_ipaddr(string $if) : string { return '192.168.1.2'; }
function get_subnet_bits(string $if) : string { return '24'; }
function html_titleline2(string $title,int $columns = 2) : void { echo '<tr><th colspan="',$columns,'">',htmlspecialchars($title),'</th></tr>'; }
function html_separator() : void { echo '<tr><td colspan="2">&nbsp;</td></tr>'; }
function print_input_errors(array $errors) : void { echo '<div id="errors">',htmlspecialchars(implode(' ',$errors)),'</div>'; }
