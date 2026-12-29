<?php

require_once __DIR__ . '/notify.php';

function tgthold_poll_commands($cfg, $duration) {
	if (!tgthold_command_chats(true) || tgthold_delivery_paused_until() > time()) {
		return;
	}
	if ((int) db_fetch_cell("SELECT GET_LOCK(CONCAT('tgthold.commands.', MD5(DATABASE())), 8)") !== 1) {
		return;
	}

	try {
		$me = tgthold_api_request_once('getMe', array(), $cfg);
		if (empty($me['result']['id']) || empty($me['result']['username'])) {
			tgthold_log_command_error('getMe', $me);
			return;
		}
		$bot = $me['result'];
		$bot_id = (string) $bot['id'];
		$saved = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array('tgthold_updates_cursor'));
		$cursor = json_decode((string) $saved, true);
		// Telegram may choose a new update ID sequence after a week without updates.
		$last_id = ($cursor['bot'] ?? '') === $bot_id && ($cursor['time'] ?? 0) >= time() - 6 * 86400
			? (int) $cursor['id'] : -1;
		$deadline = time() + $duration;
		do {
			if (!api_plugin_is_enabled('tgthold') || read_config_option('tgthold_enabled', true) !== 'on'
				|| trim((string) read_config_option('tgthold_bot_token', true)) !== $cfg['bot_token']
				|| !tgthold_command_chats(true) || tgthold_delivery_paused_until() > time()) {
				return;
			}
			$now = time();
			$wait = min(20, max(0, $deadline - $now), max(1, $cfg['timeout'] - 3));
			$request_cfg = $cfg;
			$request_cfg['timeout'] = max($cfg['timeout'], $wait + 3);
			$response = tgthold_api_request_once('getUpdates', array(
				'offset' => $last_id + 1,
				'timeout' => $wait,
				'limit' => 50,
				'allowed_updates' => array('message'),
			), $request_cfg);
			if (!$response['ok'] || !is_array($response['result'])) {
				tgthold_log_command_error('getUpdates', $response);
				return;
			}
			$chats = tgthold_command_chats(true);
			if (!$chats || !api_plugin_is_enabled('tgthold') || read_config_option('tgthold_enabled', true) !== 'on') {
				return;
			}
			foreach ($response['result'] as $update) {
				$id = (int) ($update['update_id'] ?? -1);
				if ($id <= $last_id) {
					continue;
				}
				$command = tgthold_read_command($update['message'] ?? array(), $bot['username'], $chats);
				if (!tgthold_save_update($cfg, $command, $bot_id, $id)) {
					return;
				}
				$last_id = $id;
			}
			if ($response['result'] || $duration > 0) {
				tgthold_start_worker();
			}
			if (!$response['result'] && $wait > 0 && $now === time()) {
				sleep(1);
			}
		} while (time() < $deadline);
	} finally {
		db_fetch_cell("SELECT RELEASE_LOCK(CONCAT('tgthold.commands.', MD5(DATABASE())))");
	}
}

function tgthold_log_command_error($method, $response) {
	if (tgthold_api_rate_limited($response)) {
		tgthold_pause_delivery_until(time() + tgthold_api_retry_delay($response, 1));
	}
	tgthold_log($method . ': ' . $response['description'], 'warn', array(
		'event_type' => 'command', 'method' => $method, 'http_code' => $response['http_code'],
	));
}

function tgthold_read_command($message, $bot_username, $chats) {
	if (empty($message['chat']['id']) || !empty($message['from']['is_bot']) || ($message['date'] ?? 0) < time() - 600) {
		return null;
	}
	$chat_id = (string) $message['chat']['id'];
	$thread = (int) ($message['message_thread_id'] ?? 0);
	if ((!empty($message['is_topic_message']) && $thread < 1) || !tgthold_command_chat_allowed($chats, $chat_id, $thread)) {
		return null;
	}
	if (!preg_match('/\A\/(down|thold|device)(?:@([A-Za-z0-9_]+))?(?:[ \t]+([^\r\n]+))?\z/i', trim($message['text'] ?? ''), $matches)) {
		return null;
	}
	if (!empty($matches[2]) && strcasecmp($matches[2], $bot_username) !== 0) {
		return null;
	}
	$name = strtolower($matches[1]);
	$argument = $matches[3] ?? null;
	if (($name === 'down' && $argument !== null)
		|| ($name === 'thold' && $argument !== null && !preg_match('/\A[1-9][0-9]{0,9}\z/', $argument))) {
		return null;
	}
	return array('name' => $name, 'threshold_id' => $name === 'thold' ? $argument : null,
		'device_search' => $name === 'device' ? $argument : null, 'chat_id' => $chat_id, 'thread_id' => $thread);
}

/** Record the cursor and deliveries together so a restart does not enqueue a reply twice. */
function tgthold_save_update($cfg, $command, $bot_id, $id) {
	$cursor = json_encode(array('bot' => $bot_id, 'id' => $id, 'time' => time()));
	$sql = 'REPLACE INTO settings (name, value) VALUES (?, ?)';
	if ($command === null) {
		return db_execute_prepared($sql, array('tgthold_updates_cursor', $cursor));
	}
	$payloads = tgthold_command_payloads($command, $cfg);
	if (!db_execute('START TRANSACTION')) {
		return false;
	}
	$committed = false;
	try {
		foreach ($payloads as $payload) {
			if (!tgthold_enqueue_delivery(array($command), $payload, !empty($payload['graph_id']))) {
				return false;
			}
		}
		if (!db_execute_prepared($sql, array('tgthold_updates_cursor', $cursor))) {
			return false;
		}
		$committed = db_execute('COMMIT');
		return $committed;
	} finally {
		if (!$committed) {
			db_execute('ROLLBACK');
		}
	}
}

function tgthold_command_payloads($command, $cfg) {
	if ($command['name'] === 'down') {
		return array(tgthold_command_text(tgthold_down_devices_report()));
	}
	if ($command['name'] === 'device') {
		return array(tgthold_command_text(tgthold_device_report($command['device_search'] ?? null)));
	}
	if (!api_plugin_is_enabled('thold') || !db_table_exists('thold_data')) {
		return array(tgthold_command_text(__('Threshold status is unavailable.', 'tgthold')));
	}
	$rows = tgthold_active_thresholds($command['threshold_id']);
	if ($rows === false) {
		return array(tgthold_command_text(__('Threshold status is unavailable.', 'tgthold')));
	}
	if (!$rows) {
		$message = $command['threshold_id'] === null ? __('No thresholds are currently triggered.', 'tgthold')
			: __('Threshold #%s is not currently triggered.', $command['threshold_id'], 'tgthold');
		return array(tgthold_command_text($message));
	}
	tgthold_load_thold_formatters();
	$template = $cfg['template_thold'];
	$payloads = array();
	foreach (array_slice($rows, 0, 5) as $row) {
		$class = tgthold_command_threshold_class($row['severity']);
		$current = tgthold_command_value($row['lastread'], $row);
		$subject = tgthold_command_threshold_subject($row, $class === 'warn' ? 'WARNING' : 'ALERT', $current);
		$save = array(
			'class' => $class,
			'subject' => $subject,
			'thold_data' => $row,
			'host_data' => array('id' => $row['host_id'], 'description' => $row['device'], 'hostname' => $row['host_hostname'],
				'site_id' => $row['host_site_id'], 'location' => $row['host_location']),
		);
		$built = tgthold_build_thold_vars($save);
		$built['vars']['current'] = $current;
		$text = tgthold_format_notification($template, $built['vars'], $cfg, tgthold_thold_event_emoji($class));
		$reading_suffix = ' with ' . $current;
		$reading_in_subject = strpos($template, '{subject}') !== false && substr($subject, -strlen($reading_suffix)) === $reading_suffix;
		if (strpos($template, '{current}') === false && !$reading_in_subject) {
			$reading = __('Current', 'tgthold') . ': ' . $built['vars']['current'];
			$text .= "\n" . tgthold_escape_value($reading, $cfg['parse_mode']);
		}
		$payloads[] = tgthold_delivery_payload($text, $built['local_graph_id'], $built['timespan'], $cfg, true,
			array('event_type' => 'command', 'host_id' => $row['host_id'], 'device' => $row['device']));
	}
	if (count($rows) > 5) {
		$lines = array(__('More triggered thresholds. Send /thold ID for its graph.', 'tgthold'));
		foreach (array_slice($rows, 5, 95) as $row) {
			$reading = tgthold_command_value($row['lastread'], $row);
			$lines[] = '#' . $row['id'] . ' ' . $row['threshold_name'] . ' · ' . $reading;
		}
		if (count($rows) > 100) {
			$lines[] = __('Showing the first 100 triggered thresholds.', 'tgthold');
		}
		$payloads[] = tgthold_command_text(implode("\n", $lines));
	}
	return $payloads;
}

/** Load the same function library as the installed Thold poller. */
function tgthold_load_thold_formatters() {
	global $config;
	if (function_exists('get_email_subject')) {
		return;
	}

	$path = $config['base_path'] . '/plugins/thold/';
	$info = is_readable($path . 'INFO') ? parse_ini_file($path . 'INFO', true) : array();
	$version = $info['info']['version'] ?? '0';
	$minimum_php = $info['info']['php'] ?? '0';
	// Earlier Thold releases built subjects inline and can contain legacy PHP syntax.
	if (version_compare($version, '1.8', '<') || version_compare(PHP_VERSION, $minimum_php, '<')) {
		return;
	}
	foreach (array('includes/functions.php', 'thold_functions.php') as $file) {
		if (is_readable($path . $file)) {
			require_once $path . $file;
			return;
		}
	}
}

function tgthold_command_value($value, $row) {
	if (!is_numeric($value)) {
		return __('N/A', 'tgthold');
	}
	$decimals = (int) ($row['decimals'] ?? -1);
	$decimals = $decimals < 0 ? 2 : $decimals;
	$base = (int) $row['base_value'];
	if (!function_exists('thold_format_number')) {
		return number_format_i18n($value, $decimals, $base > 1 ? $base : 1024);
	}
	$formatted = thold_format_number($value, $decimals, $base ?: 1000, (int) $row['data_type'] !== 2,
		!empty($row['show_units']), $row['units_suffix'] ?? '');
	return html_entity_decode($formatted, ENT_QUOTES | ENT_HTML401, 'UTF-8');
}

function tgthold_command_threshold_subject($row, $phase, $current) {
	$name = $row['threshold_name'] !== '' ? $row['threshold_name'] : '#' . $row['id'];
	$baseline = (int) $row['thold_type'] === 1;
	$direction = (int) ($baseline ? $row['bl_alert'] : $row['thold_alert']);
	$above = $direction === (defined('STAT_HI') ? STAT_HI : 2);
	$below = $direction === (defined('STAT_LO') ? STAT_LO : 1);
	$prefix = (int) $row['thold_type'] === 2 ? 'time' : 'thold';
	$limit = $row[$prefix . ($phase === 'WARNING' ? '_warning' : '') . ($above ? '_hi' : '_low')];
	$value = $row['lastread'];

	// A time-based threshold can stay active while its latest sample is within bounds.
	if (!is_numeric($value) || !is_numeric($limit) || !(($above && $value > $limit) || ($below && $value < $limit))) {
		return $phase . ': ' . $name;
	}
	if (function_exists('get_email_subject')) {
		$row['name_cache'] = $name;
		$row['location'] = $row['host_location'];
		return html_entity_decode(get_email_subject($phase, false, $value, true, $above, $row), ENT_QUOTES | ENT_HTML401, 'UTF-8');
	}
	return sprintf('%s: %s is still %s %s of %s with %s', $phase, $name, $above ? 'above' : 'below',
		$baseline ? 'Baseline Threshold' : 'Threshold', tgthold_command_value($limit, $row), $current);
}

function tgthold_command_text($text) {
	return tgthold_delivery_payload($text, 0, 0, array('parse_mode' => ''), true, array('event_type' => 'command'));
}

function tgthold_command_threshold_class($severity) {
	return array(1 => 'alert', 2 => 'blalert', 3 => 'warn')[(int) $severity];
}

function tgthold_down_devices_report() {
	$devices = db_fetch_assoc_prepared("SELECT id, description, hostname, UNIX_TIMESTAMP(status_fail_date) AS down_since FROM host
		WHERE status = ? AND (disabled = '' OR disabled IS NULL) ORDER BY description, id LIMIT 101", array(HOST_DOWN));
	if ($devices === false) {
		return __('Device status is unavailable.', 'tgthold');
	}
	if (!$devices) {
		return __('No monitored devices are down.', 'tgthold');
	}
	$lines = array(count($devices) > 100 ? __('Down devices (first 100)', 'tgthold')
		: __('Down devices (%d)', count($devices), 'tgthold'));
	$now = time();
	foreach (array_slice($devices, 0, 100) as $device) {
		$lines[] = tgthold_device_label($device) . ' · ' . tgthold_device_downtime((int) $device['down_since'], $now);
	}
	return implode("\n", $lines);
}

function tgthold_device_label($device) {
	$name = trim((string) $device['description']);
	$hostname = trim((string) $device['hostname']);
	$label = rtrim('#' . $device['id'] . ' ' . ($name !== '' ? $name : $hostname));
	if ($name !== '' && $hostname !== '' && strcasecmp($hostname, $name) !== 0) {
		$label .= ' (' . $hostname . ')';
	}
	return $label;
}

function tgthold_device_downtime($down_since, $now) {
	if ($down_since <= 0 || $down_since > $now) {
		return __('Down since unknown', 'tgthold');
	}
	$elapsed = $now - $down_since;
	$duration = get_daysfromtime($elapsed, $elapsed < 60, '', DAYS_FORMAT_MEDIUM);
	return __('Down since %s (%s)', date('Y-m-d H:i:s P', $down_since),
		$duration !== '' ? $duration : __('0 secs', 'tgthold'), 'tgthold');
}

function tgthold_device_report($search) {
	$search = trim((string) $search);
	if ($search === '' || strlen($search) > 600) {
		return __('Use /device <name or IP address>.', 'tgthold');
	}
	$devices = tgthold_find_devices($search);
	if ($devices === false) {
		return __('Device status is unavailable.', 'tgthold');
	}
	if (!$devices) {
		return __('No device matches %s.', $search, 'tgthold');
	}
	if (count($devices) > 1) {
		$lines = array(__('Multiple devices match. Use /device #ID to select one.', 'tgthold'));
		foreach (array_slice($devices, 0, 10) as $device) {
			$lines[] = tgthold_device_label($device);
		}
		if (count($devices) > 10) {
			$lines[] = __('Showing the first 10 matches.', 'tgthold');
		}
		return implode("\n", $lines);
	}

	$device = reset($devices);
	$disabled = !empty($device['disabled']);
	$status = (int) $device['status'];
	$now = time();
	$lines = array(tgthold_device_label($device),
		__('Status: %s', strip_tags(get_colored_device_status($disabled, $status)), 'tgthold'));
	if (!$disabled && in_array($status, array(HOST_DOWN, HOST_RECOVERING), true)) {
		$lines[] = tgthold_device_downtime((int) $device['down_since'], $now);
	} else {
		$lines[] = !$disabled && $status === HOST_UP ? __('Downtime: none', 'tgthold') : __('Downtime: unknown', 'tgthold');
	}

	$last_updated = (int) $device['last_updated'];
	$lines[] = (int) $device['total_polls'] > 0 && $last_updated > 0 && $last_updated <= $now
		? __('Last poll (estimated): %s', date('Y-m-d H:i:s P', $last_updated), 'tgthold') : __('Last poll: unknown', 'tgthold');
	if (!api_plugin_is_enabled('thold') || !db_table_exists('thold_data')) {
		$lines[] = __('Threshold status is unavailable.', 'tgthold');
		return implode("\n", $lines);
	}
	$last_sample = (int) db_fetch_cell_prepared('SELECT MAX(UNIX_TIMESTAMP(lasttime)) FROM thold_data WHERE host_id = ?', array($device['id']));
	if ($last_sample > 0 && $last_sample <= $now) {
		$lines[] = __('Last Thold sample: %s', date('Y-m-d H:i:s P', $last_sample), 'tgthold');
	}
	$thresholds = tgthold_active_thresholds(null, $device['id']);
	if ($thresholds === false) {
		$lines[] = __('Threshold status is unavailable.', 'tgthold');
	} elseif (!$thresholds) {
		$lines[] = __('No thresholds are currently triggered on this device.', 'tgthold');
	} else {
		$lines[] = count($thresholds) > 100 ? __('Active thresholds (first 100)', 'tgthold') : __('Active thresholds (%d)', count($thresholds), 'tgthold');
		tgthold_load_thold_formatters();
		foreach (array_slice($thresholds, 0, 100) as $row) {
			$class = tgthold_class_label(tgthold_command_threshold_class($row['severity']));
			$reading = tgthold_command_value($row['lastread'], $row);
			$lines[] = '#' . $row['id'] . ' [' . $class . '] ' . $row['threshold_name'] . ' · ' . $reading;
		}
	}
	return implode("\n", $lines);
}

function tgthold_find_devices($search) {
	$fields = 'id, description, hostname, status, disabled, total_polls,
		UNIX_TIMESTAMP(status_fail_date) AS down_since, UNIX_TIMESTAMP(last_updated) AS last_updated';
	$visible = "(deleted = '' OR deleted IS NULL)";
	if (preg_match('/\A#([1-9][0-9]{0,9})\z/', $search, $matches)) {
		return db_fetch_assoc_prepared("SELECT $fields FROM host WHERE $visible AND id = ?", array($matches[1]));
	}
	$devices = db_fetch_assoc_prepared("SELECT $fields,
		(LOWER(description) = LOWER(?) OR LOWER(hostname) = LOWER(?)) AS exact_match
		FROM host WHERE $visible AND (LOCATE(LOWER(?), LOWER(description)) > 0 OR LOCATE(LOWER(?), LOWER(hostname)) > 0)
		ORDER BY exact_match DESC, description, id LIMIT 11", array($search, $search, $search, $search));
	if ($devices && !empty($devices[0]['exact_match'])) {
		return array_values(array_filter($devices, function ($device) {
			return !empty($device['exact_match']);
		}));
	}
	return $devices;
}

function tgthold_active_thresholds($threshold_id, $host_id = null) {
	$default_trigger = max(1, (int) read_config_option('alert_trigger'));
	$baseline_trigger = max(1, (int) read_config_option('alert_bl_trigger'));
	$enabled = db_column_exists('thold_data', 'thold_per_enabled')
		? "td.thold_per_enabled = 'on' AND (td.template_enabled <> 'on' OR td.thold_enabled = 'on')"
		: "td.thold_enabled = 'on'";
	$params = array($baseline_trigger, $default_trigger, $default_trigger);
	$filter = '';
	if ($threshold_id !== null) {
		$filter = ' AND td.id = ?';
		$params[] = $threshold_id;
	}
	if ($host_id !== null) {
		$filter .= ' AND td.host_id = ?';
		$params[] = $host_id;
	}
	return db_fetch_assoc_prepared("SELECT active.* FROM (
		SELECT td.*, h.description AS device, h.hostname AS host_hostname, h.location AS host_location,
			h.site_id AS host_site_id, (SELECT gg.base_value FROM graph_templates_graph AS gg
				WHERE gg.local_graph_id = td.local_graph_id AND td.local_graph_id > 0 LIMIT 1) AS base_value,
			COALESCE(NULLIF(td.name_cache, ''), NULLIF(td.name, ''), td.data_source_name, '') AS threshold_name,
			CASE
				WHEN td.thold_type = 1 AND td.bl_alert IN (1, 2)
					AND td.bl_fail_count >= COALESCE(td.bl_fail_trigger, ?) THEN 2
				WHEN td.thold_alert <> 0 AND td.thold_fail_count > 0 AND (
					(td.thold_type = 0 AND td.thold_fail_count >= COALESCE(td.thold_fail_trigger, ?))
					OR (td.thold_type = 2 AND td.thold_fail_count >= td.time_fail_trigger)) THEN 1
				WHEN td.thold_alert <> 0 AND td.thold_warning_fail_count > 0 AND (
					(td.thold_type = 0 AND td.thold_warning_fail_count >= COALESCE(td.thold_warning_fail_trigger, ?))
					OR (td.thold_type = 2 AND td.thold_warning_fail_count >= td.time_warning_fail_trigger)) THEN 3
			END AS severity
		FROM thold_data AS td LEFT JOIN host AS h ON h.id = td.host_id
		WHERE $enabled AND (h.disabled = '' OR h.disabled IS NULL)$filter
	) AS active WHERE active.severity IS NOT NULL ORDER BY active.severity, active.id LIMIT 101", $params);
}
