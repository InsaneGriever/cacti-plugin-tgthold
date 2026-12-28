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
	if (!preg_match('/\A\/(down|thold)(?:@([A-Za-z0-9_]+))?(?: +([1-9][0-9]{0,9}))?\z/i', trim($message['text'] ?? ''), $matches)) {
		return null;
	}
	if (!empty($matches[2]) && strcasecmp($matches[2], $bot_username) !== 0) {
		return null;
	}
	$name = strtolower($matches[1]);
	$threshold_id = $matches[3] ?? null;
	if ($name === 'down' && $threshold_id !== null) {
		return null;
	}
	return array('name' => $name, 'threshold_id' => $threshold_id, 'chat_id' => $chat_id, 'thread_id' => $thread);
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
	$payloads = array();
	foreach (array_slice($rows, 0, 5) as $row) {
		$save = array(
			'class' => array(1 => 'alert', 2 => 'blalert', 3 => 'warn')[(int) $row['severity']],
			'subject' => $row['threshold_name'],
			'thold_data' => $row,
			'host_data' => array('id' => $row['host_id'], 'description' => $row['device'], 'hostname' => $row['hostname'],
				'site_id' => $row['site_id'], 'location' => $row['location']),
		);
		$built = tgthold_build_thold_vars($save);
		if ($built['vars']['current'] === '') {
			$built['vars']['current'] = __('N/A', 'tgthold');
		}
		$text = tgthold_format_notification($cfg['template_thold'], $built['vars'], $cfg, tgthold_thold_event_emoji($save['class']));
		if (strpos($cfg['template_thold'], '{current}') === false) {
			$reading = __('Current', 'tgthold') . ': ' . $built['vars']['current'];
			$text .= "\n" . tgthold_escape_value($reading, $cfg['parse_mode']);
		}
		$payloads[] = tgthold_delivery_payload($text, $built['local_graph_id'], $built['timespan'], $cfg, true,
			array('event_type' => 'command', 'host_id' => $row['host_id'], 'device' => $row['device']));
	}
	if (count($rows) > 5) {
		$lines = array(__('More triggered thresholds. Send /thold ID for its graph.', 'tgthold'));
		foreach (array_slice($rows, 5, 95) as $row) {
			$reading = $row['lastread'] === null || $row['lastread'] === '' ? __('N/A', 'tgthold') : $row['lastread'];
			$lines[] = '#' . $row['id'] . ' ' . $row['threshold_name'] . ' · ' . $reading;
		}
		if (count($rows) > 100) {
			$lines[] = __('Showing the first 100 triggered thresholds.', 'tgthold');
		}
		$payloads[] = tgthold_command_text(implode("\n", $lines));
	}
	return $payloads;
}

function tgthold_command_text($text) {
	return tgthold_delivery_payload($text, 0, 0, array('parse_mode' => ''), true, array('event_type' => 'command'));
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
		$name = trim((string) $device['description']);
		$hostname = trim((string) $device['hostname']);
		$line = rtrim('#' . $device['id'] . ' ' . ($name !== '' ? $name : $hostname));
		if ($name !== '' && $hostname !== '' && strcasecmp($hostname, $name) !== 0) {
			$line .= ' (' . $hostname . ')';
		}

		$down_since = (int) $device['down_since'];
		if ($down_since <= 0 || $down_since > $now) {
			$lines[] = $line . ' · ' . __('Down since unknown', 'tgthold');
			continue;
		}

		$elapsed = $now - $down_since;
		$duration = get_daysfromtime($elapsed, $elapsed < 60, '', DAYS_FORMAT_MEDIUM);
		$lines[] = $line . ' · ' . __('Down since %s (%s)', date('Y-m-d H:i:s P', $down_since),
			$duration !== '' ? $duration : __('0 secs', 'tgthold'), 'tgthold');
	}
	return implode("\n", $lines);
}

function tgthold_active_thresholds($threshold_id) {
	$default_trigger = max(1, (int) read_config_option('alert_trigger'));
	$baseline_trigger = max(1, (int) read_config_option('alert_bl_trigger'));
	$enabled = db_column_exists('thold_data', 'thold_per_enabled')
		? "td.thold_per_enabled = 'on' AND (td.template_enabled <> 'on' OR td.thold_enabled = 'on')"
		: "td.thold_enabled = 'on'";
	$timespan = db_column_exists('thold_data', 'graph_timespan') ? 'td.graph_timespan' : '7';
	$params = array($baseline_trigger, $default_trigger, $default_trigger);
	$filter = '';
	if ($threshold_id !== null) {
		$filter = ' AND td.id = ?';
		$params[] = $threshold_id;
	}
	return db_fetch_assoc_prepared("SELECT active.* FROM (
		SELECT td.id, td.host_id, td.name, td.name_cache, td.data_source_name, td.lastread,
			td.local_graph_id, $timespan AS graph_timespan, h.description AS device, h.hostname, h.location, h.site_id,
			COALESCE(NULLIF(td.name_cache, ''), NULLIF(td.name, ''), td.data_source_name) AS threshold_name,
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
