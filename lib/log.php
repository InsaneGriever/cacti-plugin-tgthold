<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

/**
 * Whether the plugin DB log is enabled.
 *
 * @return bool
 */
function tgthold_log_enabled() {
	return (read_config_option('tgthold_log_enabled') == 'on');
}

/**
 * Whether to also write to cacti.log (facility TGTHOLD).
 *
 * @return bool
 */
function tgthold_log_cacti_enabled() {
	return (read_config_option('tgthold_log_cacti') == 'on');
}

/**
 * Whether successful deliveries should be logged.
 *
 * @return bool
 */
function tgthold_log_success_enabled() {
	return (read_config_option('tgthold_log_success') == 'on');
}

/**
 * Write a TgThold log entry to the plugin DB log and/or cacti.log.
 *
 * @param string $message
 * @param string $status ok|fail|warn|info
 * @param array  $meta optional keys: event_type, host_id, device, method, chat_id, http_code
 * @param bool   $force_cacti always mirror to cacti.log (install/critical)
 */
function tgthold_log($message, $status = 'info', $meta = array(), $force_cacti = false) {
	$message = trim((string) $message);
	if ($message === '') {
		return;
	}

	$event_type = isset($meta['event_type']) ? substr((string) $meta['event_type'], 0, 32) : '';
	$host_id    = isset($meta['host_id']) ? (int) $meta['host_id'] : 0;
	$device     = isset($meta['device']) ? substr((string) $meta['device'], 0, 255) : '';
	$method     = isset($meta['method']) ? substr((string) $meta['method'], 0, 32) : '';
	$chat_id    = isset($meta['chat_id']) ? substr((string) $meta['chat_id'], 0, 64) : '';
	$http_code  = isset($meta['http_code']) ? (int) $meta['http_code'] : 0;
	$status     = substr((string) $status, 0, 16);

	if ($status === 'ok' && !tgthold_log_success_enabled() && !$force_cacti) {
		// Still allow DB skip for successes unless explicitly enabled
		$skip_db = true;
	} else {
		$skip_db = false;
	}

	if (tgthold_log_enabled() && !$skip_db) {
		db_execute_prepared(
			'INSERT INTO plugin_tgthold_log
				(time, event_type, status, host_id, device, method, chat_id, description, http_code)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
			array(
				time(),
				$event_type,
				$status,
				$host_id,
				$device,
				$method,
				$chat_id,
				substr($message, 0, 512),
				$http_code,
			)
		);
	}

	if ($force_cacti || tgthold_log_cacti_enabled()) {
		if ($status === 'ok' && !tgthold_log_success_enabled() && !$force_cacti) {
			return;
		}
		cacti_log($message, false, 'TGTHOLD');
	}
}

/**
 * Log a Telegram send result (message or photo).
 *
 * @param string $method sendMessage|sendPhoto
 * @param array  $resp from tgthold_send_*
 * @param string $event_type
 * @param array  $extra host_id, device, etc.
 */
function tgthold_log_send_result($method, $resp, $event_type = '', $extra = array()) {
	$sent   = isset($resp['sent']) ? (int) $resp['sent'] : 0;
	$failed = isset($resp['failed']) ? (int) $resp['failed'] : 0;
	$errors = isset($resp['errors']) && is_array($resp['errors']) ? $resp['errors'] : array();

	$meta = array_merge(
		array(
			'event_type' => $event_type,
			'method'     => $method,
		),
		$extra
	);

	if ($sent > 0 && $failed === 0) {
		tgthold_log(
			$method . ' OK: sent to ' . $sent . ' chat(s)',
			'ok',
			$meta
		);
		return;
	}

	if ($sent > 0 && $failed > 0) {
		tgthold_log(
			$method . ' partial: sent=' . $sent . ' failed=' . $failed . ' — ' . implode('; ', $errors),
			'warn',
			$meta
		);
		return;
	}

	tgthold_log(
		$method . ' failed: ' . (cacti_sizeof($errors) ? implode('; ', $errors) : 'unknown error'),
		'fail',
		$meta
	);
}
