<?php
// the start task in System > Advanced > Command scripts, with a false XigmaNAS
it('adds its start task once and takes it away',function () {
	$stubs = sys_get_temp_dir() . '/ts-postinit-' . bin2hex(random_bytes(6));
	mkdir($stubs,0700);
	file_put_contents("$stubs/config.inc",'<?php function write_config() : void {}');
	file_put_contents("$stubs/util.inc",'<?php function uuid() : string { return "id"; }');
	file_put_contents("$stubs/autoload.php",'<?php namespace common; class arr { public static function &make_branch(array &$root,string ...$keys) : array {
		$branch = &$root; foreach($keys as $key): $branch[$key] ??= []; $branch = &$branch[$key]; endforeach; return $branch; } }');
	$before = set_include_path($stubs);
	$other = ['value' => 'other'];
	$config = ['rc' => ['param' => [$other]]];
	$run = function(string $action) use (&$config) : array {
		putenv("TS_ACTION=$action");
		putenv('TS_COMMAND=/start');
		require dirname(__DIR__,2) . '/postinit.php';
		return array_column($config['rc']['param'],'value');
	};
	try {
		expect($run('add'))->toBe(['other','/start'])
			->and($run('add'))->toBe(['other','/start'])
			->and($run('remove'))->toBe(['other']);
	} finally {
		set_include_path($before);
		putenv('TS_ACTION');
		putenv('TS_COMMAND');
		exec('rm -rf ' . escapeshellarg($stubs));
	}
});
