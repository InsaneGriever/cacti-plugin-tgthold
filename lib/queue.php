<?php

require_once __DIR__ . '/telegram.php';

function tgthold_delivery_payload($text, $graph_id, $timespan, $cfg, $silent, $meta) {
	$payload = array(
		'parts'  => tgthold_message_parts($text, $cfg['parse_mode']),
		'silent' => $silent,
		'meta'   => $meta,
	);
	if ($graph_id > 0) {
		$payload['graph_id'] = $graph_id;
		$payload['graph_theme'] = $cfg['graph_theme'];
		$payload['graph_window'] = tgthold_timespan_window(tgthold_effective_timespan($timespan, $cfg));
	}
	return $payload;
}

function tgthold_enqueue_delivery($destinations, $payload, $with_graph) {
	$values = array();
	$params = array();
	$encoded = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
	$now = time();
	foreach ($destinations as $destination) {
		$values[] = '(?, ?, ?, ?, ?)';
		array_push($params, $now, $destination['chat_id'], $destination['thread_id'], (int) $with_graph, $encoded);
	}
	return db_execute_prepared('INSERT INTO plugin_tgthold_queue
		(available_at, chat_id, thread_id, graph_pending, payload) VALUES ' . implode(', ', $values), $params);
}

function tgthold_delivery_paused_until() {
	return (int) db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array('tgthold_delivery_paused_until'));
}

function tgthold_pause_delivery_until($until) {
	return db_execute_prepared('INSERT INTO settings (name, value) VALUES (?, ?)
		ON DUPLICATE KEY UPDATE value = GREATEST(CAST(value AS UNSIGNED), ?)',
		array('tgthold_delivery_paused_until', $until, $until));
}

function tgthold_lock_delivery() {
	return (int) db_fetch_cell("SELECT GET_LOCK(CONCAT('tgthold.delivery.', MD5(DATABASE())), 0)") === 1;
}

function tgthold_unlock_delivery() {
	db_fetch_cell("SELECT RELEASE_LOCK(CONCAT('tgthold.delivery.', MD5(DATABASE())))");
}

function tgthold_start_worker() {
	static $last_start = 0;

	$now = time();
	if (PHP_SAPI !== 'cli' || $last_start >= $now || read_config_option('tgthold_enabled') !== 'on'
		|| tgthold_delivery_paused_until() > $now) {
		return;
	}
	$due = db_fetch_cell_prepared('SELECT id FROM plugin_tgthold_queue WHERE available_at <= ? LIMIT 1', array($now));
	if (!$due) {
		return;
	}
	$last_start = $now;
	tgthold_start_background();
}

function tgthold_start_background($mode = '') {
	global $config;
	$php = (string) read_config_option('path_php_binary');
	if ($php === '') {
		$php = PHP_BINARY;
	}
	if (!is_file($php)) {
		cacti_log('Could not start the TgThold worker. Check the PHP Binary Path in Cacti.', false, 'TGTHOLD');
		return;
	}

	$args = cacti_escapeshellarg($config['base_path'] . '/plugins/tgthold/poller_tgthold.php');
	if ($mode === 'commands') {
		$args .= ' --commands';
	}
	exec_background($php, $args);
}

/** Process one request at a time and checkpoint progress for each destination. */
function tgthold_run_queue($cfg) {
	if (!tgthold_lock_delivery()) {
		return;
	}

	$deadline = time() + 40;
	$graph_key = null;
	$photo = false;
	try {
		while (time() < $deadline && tgthold_delivery_paused_until() <= time()) {
			// A delayed event holds only its own destination. Preserve its order there.
			$job = db_fetch_row_prepared('SELECT q.* FROM plugin_tgthold_queue AS q
				WHERE q.available_at <= ? AND NOT EXISTS (
					SELECT 1 FROM plugin_tgthold_queue AS prior WHERE prior.chat_id = q.chat_id
					AND prior.thread_id = q.thread_id AND prior.id < q.id
				) ORDER BY q.available_at, q.id LIMIT 1', array(time()));
			if (!$job || !tgthold_process_delivery($job, $cfg, $graph_key, $photo)) {
				break;
			}
		}
	} finally {
		if ($photo !== false) {
			unlink($photo);
		}
		tgthold_unlock_delivery();
	}
}

function tgthold_process_delivery($job, $cfg, &$graph_key, &$photo) {
	$payload = json_decode($job['payload'], true);
	$part_index = (int) $job['part_index'];
	if (!isset($payload['parts'][$part_index], $payload['meta'])) {
		cacti_log('Invalid TgThold queue payload for delivery ' . $job['id'], false, 'TGTHOLD');
		return tgthold_complete_delivery($job['id']);
	}

	$cfg['disable_notification'] = $payload['silent'];
	$meta = $payload['meta'];
	if ($meta['event_type'] === 'command') {
		if (!api_plugin_is_enabled('tgthold') || read_config_option('tgthold_enabled', true) !== 'on'
			|| !tgthold_command_chat_allowed(tgthold_command_chats(true), $job['chat_id'], $job['thread_id'])) {
			return tgthold_complete_delivery($job['id']);
		}
		$cfg['command_response'] = true;
		$cfg['command_allow_forwarding'] = read_config_option('tgthold_command_allow_forwarding', true) === 'on';
	}
	$meta['chat_id'] = $job['chat_id'];
	$destination = $job['chat_id'] . ($job['thread_id'] > 0 ? ':' . $job['thread_id'] : '');
	$part = $payload['parts'][$part_index];
	$is_photo = (bool) $job['graph_pending'];
	$caption_fits = count($payload['parts']) === 1 && tgthold_text_length($part['text']) <= 1024;

	if ($is_photo) {
		$key = array($payload['graph_id'], $payload['graph_window'], $payload['graph_theme']);
		if ($graph_key !== $key) {
			if ($photo !== false) {
				unlink($photo);
			}
			$cfg['graph_window'] = $payload['graph_window'];
			$cfg['graph_theme'] = $payload['graph_theme'];
			$photo = tgthold_render_graph_png($payload['graph_id'], 7, $cfg);
			$graph_key = $key;
		}
		if ($photo === false) {
			$meta['method'] = 'render_graph';
			tgthold_log('Could not render graph ' . $payload['graph_id'] . ' for ' . $destination . '. Sending text.', 'warn', $meta);
			return tgthold_advance_delivery($job['id'], $part_index);
		}
	}

	// Avoid sending an empty text if a template contains only missing placeholders.
	if (!$is_photo && trim($part['text']) === '') {
		tgthold_log('Empty message for ' . $destination, 'fail', $meta);
		return tgthold_complete_delivery($job['id']);
	}

	$meta['method'] = $is_photo ? 'sendPhoto' : 'sendMessage';
	$send_part = $is_photo && !$caption_fits ? array('text' => '', 'parse_mode' => '') : $part;
	$result = tgthold_send_part($job, $send_part, $cfg, $is_photo ? $photo : null);
	$meta['http_code'] = $result['http_code'];
	if ($result['ok']) {
		tgthold_log($meta['method'] . ' OK for ' . $destination, 'ok', $meta);
		if ($is_photo && !$caption_fits) {
			return tgthold_advance_delivery($job['id'], $part_index);
		}
		if (!$is_photo && isset($payload['parts'][$part_index + 1])) {
			return tgthold_advance_delivery($job['id'], $part_index + 1);
		}
		return tgthold_complete_delivery($job['id']);
	}

	$rate_limited = tgthold_api_rate_limited($result);
	$message = $meta['method'] . ' for ' . $destination . ': ' . $result['description'];
	$attempt = (int) $job['attempts'] + 1;
	$retry_at = time() + tgthold_api_retry_delay($result, $attempt);
	if ($rate_limited && !tgthold_pause_delivery_until($retry_at)) {
		return false;
	}
	$retry_enabled = $cfg['api_retry_enabled'] || ($rate_limited && $meta['event_type'] === 'command');
	if ($retry_enabled && $attempt <= $cfg['api_retry_count'] && tgthold_api_should_retry($result)) {
		tgthold_log($message . '. Retry scheduled for ' . date('Y-m-d H:i:s', $retry_at), 'warn', $meta);
		$updated = db_execute_prepared('UPDATE plugin_tgthold_queue SET attempts = ?, available_at = ? WHERE id = ?',
			array($attempt, $retry_at, $job['id']));
		return $updated && !$rate_limited;
	}

	// A definite rejection can use text. A timeout or gateway error can mean
	// Telegram already accepted the photo, so avoid sending a second variant.
	$code = $result['error_code'] ?: $result['http_code'];
	if ($is_photo && !$rate_limited && in_array($code, array(400, 403, 413, 415, 422), true)) {
		tgthold_log($message . '. Sending text.', 'warn', $meta);
		return tgthold_advance_delivery($job['id'], $part_index);
	}

	tgthold_log($message, 'fail', $meta);
	$deleted = tgthold_complete_delivery($job['id']);
	return $deleted && !$rate_limited;
}

function tgthold_advance_delivery($id, $part_index) {
	return db_execute_prepared('UPDATE plugin_tgthold_queue SET graph_pending = 0, part_index = ?,
		attempts = 0, available_at = ? WHERE id = ?', array($part_index, time(), $id));
}

function tgthold_complete_delivery($id) {
	return db_execute_prepared('DELETE FROM plugin_tgthold_queue WHERE id = ?', array($id));
}
