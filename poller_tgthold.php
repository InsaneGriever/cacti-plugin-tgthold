<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require __DIR__ . '/../../include/cli_check.php';
require_once $config['base_path'] . '/lib/rrd.php';
require_once __DIR__ . '/setup.php';
require_once __DIR__ . '/lib/queue.php';

if (api_plugin_is_enabled('tgthold') && tgthold_ensure_setup()) {
	$cfg = tgthold_get_config();
	if (tgthold_is_ready($cfg)) {
		if (in_array('--commands', $argv, true)) {
			require_once __DIR__ . '/lib/commands.php';
			$interval = (int) read_config_option('poller_interval');
			tgthold_poll_commands($cfg, max(1, $interval - 5));
		} else {
			tgthold_run_queue($cfg);
		}
	}
}
