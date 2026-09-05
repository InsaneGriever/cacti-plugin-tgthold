<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

include_once(dirname(__FILE__) . '/log.php');

/**
 * Read plugin settings into a normalized array.
 *
 * @return array
 */
function tgthold_get_config() {
	include_once(dirname(__FILE__) . '/../include/settings.php');

	$api_base = trim(read_config_option('tgthold_api_base'));
	if ($api_base === '') {
		$api_base = 'https://api.telegram.org';
	}
	$api_base = rtrim($api_base, '/');

	$timeout = (int) read_config_option('tgthold_timeout');
	if ($timeout < 1) {
		$timeout = 15;
	} elseif ($timeout > 120) {
		$timeout = 120;
	}

	$api_retry_count = (int) read_config_option('tgthold_api_retry_count');
	if ($api_retry_count < 1) {
		$api_retry_count = 2;
	} elseif ($api_retry_count > 5) {
		$api_retry_count = 5;
	}

	$chats = array();
	$raw   = trim(read_config_option('tgthold_chat_ids'));
	if ($raw !== '') {
		foreach (preg_split('/[\s,;]+/', $raw) as $id) {
			$id = trim($id);
			if ($id !== '') {
				$chats[] = $id;
			}
		}
		$chats = array_values(array_unique($chats));
	}

	$template_thold = read_config_option('tgthold_template_thold');
	if ($template_thold === false || $template_thold === null || trim($template_thold) === '') {
		$template_thold = tgthold_default_template_thold();
	}

	$template_device = read_config_option('tgthold_template_device');
	if ($template_device === false || $template_device === null || trim($template_device) === '') {
		$template_device = tgthold_default_template_device();
	}

	$graph_theme = read_config_option('tgthold_graph_theme');
	if ($graph_theme === '' || $graph_theme === false || $graph_theme === null) {
		$graph_theme = 'light';
	}

	$graph_timespan = read_config_option('tgthold_graph_timespan');
	if ($graph_timespan === false || $graph_timespan === null || $graph_timespan === '') {
		$graph_timespan = '0';
	}

	$silent_mode = read_config_option('tgthold_silent_mode');
	if ($silent_mode === false || $silent_mode === null || $silent_mode === '') {
		// Migrate legacy checkbox
		$silent_mode = (read_config_option('tgthold_disable_notification') == 'on') ? 'always' : 'off';
	}

	$silent_start = trim((string) read_config_option('tgthold_silent_start'));
	if ($silent_start === '') {
		$silent_start = '22:00';
	}

	$silent_end = trim((string) read_config_option('tgthold_silent_end'));
	if ($silent_end === '') {
		$silent_end = '07:00';
	}

	$silent_days = tgthold_read_silent_days();
	$silent_event = tgthold_read_silent_event_settings();

	return array(
		'enabled'               => (read_config_option('tgthold_enabled') == 'on'),
		'bot_token'             => trim((string) read_config_option('tgthold_bot_token')),
		'chat_ids'              => $chats,
		'api_base'              => $api_base,
		'parse_mode'            => read_config_option('tgthold_parse_mode'),
		'silent_mode'           => $silent_mode,
		'silent_start'          => $silent_start,
		'silent_end'            => $silent_end,
		'silent_days'           => $silent_days,
		'disable_notification'  => tgthold_is_silent_now($silent_mode, $silent_start, $silent_end, null, $silent_days),
		'silent_event'          => $silent_event,
		'base_url'              => tgthold_public_base_url(),
		'send_graphs'           => (read_config_option('tgthold_send_graphs') == 'on'),
		'graph_theme'           => $graph_theme,
		'graph_timespan'        => (string) $graph_timespan,
		'template_thold'        => $template_thold,
		'template_device'       => $template_device,
		'timeout'               => $timeout,
		'api_retry_enabled'     => (read_config_option('tgthold_api_retry') == 'on'),
		'api_retry_count'       => $api_retry_count,
		'event_alert'           => (read_config_option('tgthold_event_alert') == 'on'),
		'event_warn'            => (read_config_option('tgthold_event_warn') == 'on'),
		'event_normal'          => (read_config_option('tgthold_event_normal') == 'on'),
		'event_device_down'     => (read_config_option('tgthold_event_device_down') == 'on'),
		'event_device_up'       => (read_config_option('tgthold_event_device_up') == 'on'),
		'skip_realert'          => (read_config_option('tgthold_skip_realert') == 'on'),
		'use_emoji'             => (read_config_option('tgthold_use_emoji') != 'off'),
		'proxy_type'            => read_config_option('tgthold_proxy_type'),
		'proxy_host'            => trim((string) read_config_option('tgthold_proxy_host')),
		'proxy_port'            => trim((string) read_config_option('tgthold_proxy_port')),
		'proxy_user'            => read_config_option('tgthold_proxy_user'),
		'proxy_pass'            => read_config_option('tgthold_proxy_pass'),
	);
}

/**
 * Selected silent weekdays as ISO-8601 day numbers (1=Mon … 7=Sun).
 * Empty array means “all days”.
 *
 * @return int[]
 */
function tgthold_read_silent_days() {
	$days = array();
	$any_saved = false;

	for ($d = 1; $d <= 7; $d++) {
		$name = 'tgthold_silent_day_' . $d;
		$row  = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array($name));
		if ($row !== false && $row !== null) {
			$any_saved = true;
			if ($row == 'on') {
				$days[] = $d;
			}
		}
	}

	if (!$any_saved) {
		// Defaults: all days
		return array(1, 2, 3, 4, 5, 6, 7);
	}

	return $days;
}

/**
 * Public Cacti base URL with trailing slash for UI links.
 *
 * @return string
 */
function tgthold_public_base_url() {
	global $config;

	$base = trim((string) read_config_option('tgthold_base_url'));
	if ($base === '') {
		$base = trim((string) read_config_option('base_url'));
	}

	if ($base === '' && !empty($_SERVER['HTTP_HOST'])) {
		$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
		$path = isset($config['url_path']) ? $config['url_path'] : '/';
		$base = $scheme . '://' . $_SERVER['HTTP_HOST'] . $path;
	}

	if ($base === '') {
		return '';
	}

	return rtrim($base, '/') . '/';
}

/**
 * Absolute URL to a Cacti graph view page.
 *
 * @param int $local_graph_id
 * @return string
 */
function tgthold_graph_url($local_graph_id) {
	$local_graph_id = (int) $local_graph_id;
	$base = tgthold_public_base_url();
	if ($base === '' || $local_graph_id < 1) {
		return '';
	}

	return $base . 'graph.php?action=view&local_graph_id=' . $local_graph_id . '&rra_id=all';
}

/**
 * Absolute URL to a Thold threshold edit page.
 *
 * @param int $thold_id
 * @return string
 */
function tgthold_thold_url($thold_id) {
	$thold_id = (int) $thold_id;
	$base = tgthold_public_base_url();
	if ($base === '' || $thold_id < 1) {
		return '';
	}

	return $base . 'plugins/thold/thold.php?action=edit&id=' . $thold_id;
}

/**
 * Parse HH:MM / H:MM into minutes since midnight, or false.
 *
 * @param string $hhmm
 * @return int|false
 */
function tgthold_parse_hhmm($hhmm) {
	$hhmm = trim((string) $hhmm);
	if (!preg_match('/^(\d{1,2}):(\d{2})$/', $hhmm, $m)) {
		return false;
	}

	$h = (int) $m[1];
	$min = (int) $m[2];
	if ($h > 23 || $min > 59) {
		return false;
	}

	return ($h * 60) + $min;
}

/**
 * Whether Telegram disable_notification should be set right now.
 *
 * @param string   $mode off|always|schedule
 * @param string   $start HH:MM
 * @param string   $end HH:MM
 * @param int|null $now unix timestamp (for tests)
 * @param int[]|null $days ISO weekdays 1–7; empty/null = all days
 * @return bool
 */
function tgthold_is_silent_now($mode, $start = '22:00', $end = '07:00', $now = null, $days = null) {
	if ($mode === 'always') {
		return true;
	}
	if ($mode !== 'schedule') {
		return false;
	}

	if ($now === null) {
		$now = time();
	}

	if (is_array($days) && cacti_sizeof($days) > 0) {
		$dow = (int) date('N', $now);
		if (!in_array($dow, $days, true)) {
			return false;
		}
	}

	$start_m = tgthold_parse_hhmm($start);
	$end_m   = tgthold_parse_hhmm($end);
	if ($start_m === false || $end_m === false) {
		return false;
	}

	$cur = ((int) date('G', $now) * 60) + (int) date('i', $now);

	if ($start_m === $end_m) {
		return true;
	}

	if ($start_m < $end_m) {
		return ($cur >= $start_m && $cur < $end_m);
	}

	return ($cur >= $start_m || $cur < $end_m);
}

/**
 * Config keys for per-event silent mode (default|silent|sound).
 *
 * @return string[]
 */
function tgthold_silent_event_keys() {
	return array('alert', 'warn', 'normal', 'device_down', 'device_up', 'realert');
}

/**
 * Read per-event silent mode from settings.
 *
 * @return array<string,string>
 */
function tgthold_read_silent_event_settings() {
	$out = array();

	foreach (tgthold_silent_event_keys() as $key) {
		$val = read_config_option('tgthold_silent_event_' . $key);
		if ($val === false || $val === null || $val === '') {
			$val = 'default';
		}
		$out[$key] = $val;
	}

	return $out;
}

/**
 * Map a Thold class (+ re-alert flag) to a per-event silent key.
 *
 * @param string $class
 * @param bool   $is_realert
 * @return string
 */
function tgthold_thold_silent_event_key($class, $is_realert = false) {
	if ($is_realert) {
		return 'realert';
	}

	switch ($class) {
		case 'alert':
		case 'blalert':
			return 'alert';
		case 'warn':
		case 'alert2warn':
			return 'warn';
		case 'alert2normal':
		case 'warn2normal':
		case 'blnormal':
			return 'normal';
		default:
			return 'alert';
	}
}

/**
 * Whether disable_notification should be set for a specific event.
 *
 * @param string     $event_key alert|warn|normal|device_down|device_up|realert
 * @param array|null $cfg
 * @return bool
 */
function tgthold_resolve_disable_notification($event_key, $cfg = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$mode = 'default';
	if (isset($cfg['silent_event'][$event_key])) {
		$mode = $cfg['silent_event'][$event_key];
	}

	if ($mode === 'silent') {
		return true;
	}
	if ($mode === 'sound') {
		return false;
	}

	return !empty($cfg['disable_notification']);
}

/**
 * Clone config with disable_notification resolved for one event.
 *
 * @param array  $cfg
 * @param string $event_key
 * @return array
 */
function tgthold_cfg_for_event($cfg, $event_key) {
	$send_cfg = $cfg;
	$send_cfg['disable_notification'] = tgthold_resolve_disable_notification($event_key, $cfg);

	return $send_cfg;
}

/**
 * Sample placeholder values for template preview / test send.
 *
 * @return array
 */
function tgthold_sample_vars() {
	$host = function_exists('gethostname') ? gethostname() : php_uname('n');
	$base = tgthold_public_base_url();

	return array(
		'subject'     => 'Sample threshold alert',
		'class'       => 'alert',
		'class_label' => 'ALERT',
		'device'      => 'core-sw1',
		'hostname'    => $host,
		'host_id'     => '42',
		'threshold'   => 'Interface eth0 - Traffic',
		'data_source' => 'traffic_in',
		'current'     => '95.2',
		'realert'     => 'no',
		'date'        => date('Y-m-d H:i:s'),
		'site'        => 'DC1',
		'location'    => 'Rack A',
		'message'     => 'Device did not respond to SNMP',
		'status'      => 'DOWN',
		'graph_url'   => ($base !== '' ? $base . 'graph.php?action=view&local_graph_id=1&rra_id=all' : 'https://cacti.example/cacti/graph.php?action=view&local_graph_id=1&rra_id=all'),
		'thold_url'   => ($base !== '' ? $base . 'plugins/thold/thold.php?action=edit&id=1' : 'https://cacti.example/cacti/plugins/thold/thold.php?action=edit&id=1'),
	);
}

/**
 * Whether a bot token is stored (without revealing it).
 *
 * @return bool
 */
function tgthold_has_bot_token() {
	return (trim((string) read_config_option('tgthold_bot_token')) !== '');
}

/**
 * Whether the plugin is configured enough to send.
 *
 * @param array $cfg
 * @return bool
 */
function tgthold_is_ready($cfg = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	return ($cfg['enabled']
		&& $cfg['bot_token'] !== ''
		&& cacti_sizeof($cfg['chat_ids']) > 0
		&& function_exists('curl_init'));
}

/**
 * Apply proxy options to a cURL handle.
 *
 * @param resource|CurlHandle $ch
 * @param array $cfg
 */
function tgthold_curl_apply_proxy($ch, $cfg) {
	$type = isset($cfg['proxy_type']) ? $cfg['proxy_type'] : 'none';
	$host = isset($cfg['proxy_host']) ? $cfg['proxy_host'] : '';
	$port = isset($cfg['proxy_port']) ? $cfg['proxy_port'] : '';

	if ($type === '' || $type === 'none' || $host === '' || $port === '') {
		return;
	}

	$proxy = $host . ':' . $port;
	curl_setopt($ch, CURLOPT_PROXY, $proxy);

	switch ($type) {
		case 'http':
			curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
			break;
		case 'https':
			if (defined('CURLPROXY_HTTPS')) {
				curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTPS);
			} else {
				curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
			}
			break;
		case 'socks5':
			curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5);
			break;
		case 'socks5h':
			if (defined('CURLPROXY_SOCKS5_HOSTNAME')) {
				curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5_HOSTNAME);
			} else {
				curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_SOCKS5);
			}
			break;
		default:
			curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
			break;
	}

	$user = isset($cfg['proxy_user']) ? $cfg['proxy_user'] : '';
	$pass = isset($cfg['proxy_pass']) ? $cfg['proxy_pass'] : '';
	if ($user !== '') {
		curl_setopt($ch, CURLOPT_PROXYUSERPWD, $user . ':' . $pass);
	}
}

/**
 * Single Telegram Bot API attempt (no retries).
 *
 * @param string $method
 * @param array  $params
 * @param array|null $cfg
 * @param string|null $file_field
 * @param string|null $file_path
 * @param string|null $file_mime
 * @param string|null $file_name
 * @return array{ok:bool, description:string, result:mixed, http_code:int, error_code:int, retry_after:int}
 */
function tgthold_api_request_once($method, $params, $cfg = null, $file_field = null, $file_path = null, $file_mime = null, $file_name = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$result = array(
		'ok'           => false,
		'description'  => '',
		'result'       => null,
		'http_code'    => 0,
		'error_code'   => 0,
		'retry_after'  => 0,
	);

	if ($cfg['bot_token'] === '') {
		$result['description'] = 'Bot token is not configured.';
		return $result;
	}

	if (!function_exists('curl_init')) {
		$result['description'] = 'PHP cURL extension is required.';
		return $result;
	}

	$url = $cfg['api_base'] . '/bot' . $cfg['bot_token'] . '/' . $method;

	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(10, $cfg['timeout']));
	curl_setopt($ch, CURLOPT_TIMEOUT, $cfg['timeout']);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
	curl_setopt($ch, CURLOPT_USERAGENT, 'Cacti-TgThold/1.1');

	tgthold_curl_apply_proxy($ch, $cfg);

	if ($file_field !== null && $file_path !== null && is_readable($file_path)) {
		$cfile = null;
		if (class_exists('CURLFile')) {
			$cfile = new CURLFile($file_path, $file_mime ? $file_mime : 'application/octet-stream', $file_name ? $file_name : basename($file_path));
		} else {
			$cfile = '@' . $file_path;
		}
		$params[$file_field] = $cfile;
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
	} else {
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
	}

	$body = curl_exec($ch);
	$errno = curl_errno($ch);
	$error = curl_error($ch);
	$code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);

	$result['http_code'] = $code;

	if ($errno) {
		$result['description'] = 'cURL error ' . $errno . ': ' . $error;
		return $result;
	}

	$decoded = json_decode($body, true);
	if (!is_array($decoded)) {
		$result['description'] = 'Invalid JSON from Telegram (HTTP ' . $code . ').';
		return $result;
	}

	$result['ok']          = !empty($decoded['ok']);
	$result['description'] = isset($decoded['description']) ? $decoded['description'] : '';
	$result['result']      = isset($decoded['result']) ? $decoded['result'] : null;
	$result['error_code']  = isset($decoded['error_code']) ? (int) $decoded['error_code'] : 0;

	if (isset($decoded['parameters']['retry_after'])) {
		$result['retry_after'] = (int) $decoded['parameters']['retry_after'];
	}

	return $result;
}

/**
 * Whether a failed API response is worth retrying.
 *
 * @param array $result
 * @return bool
 */
function tgthold_api_should_retry($result) {
	if (!empty($result['ok'])) {
		return false;
	}

	if ($result['description'] === 'Bot token is not configured.'
		|| $result['description'] === 'PHP cURL extension is required.') {
		return false;
	}

	if (strpos($result['description'], 'cURL error') === 0) {
		return true;
	}

	$http = (int) $result['http_code'];
	if (in_array($http, array(429, 500, 502, 503, 504), true)) {
		return true;
	}

	if (strpos($result['description'], 'Invalid JSON from Telegram') === 0 && ($http >= 500 || $http === 0)) {
		return true;
	}

	$error_code = isset($result['error_code']) ? (int) $result['error_code'] : 0;
	if ($error_code === 429 || $error_code >= 500) {
		return true;
	}

	if (!$result['ok'] && $http >= 500) {
		return true;
	}

	return false;
}

/**
 * Pause before the next API retry (seconds).
 *
 * @param array $result
 * @param int   $attempt failed attempt number (1-based)
 * @return int
 */
function tgthold_api_retry_delay($result, $attempt) {
	if (!empty($result['retry_after']) && (int) $result['retry_after'] > 0) {
		return min(60, (int) $result['retry_after']);
	}

	return min(10, 2 * max(1, (int) $attempt));
}

/**
 * Low-level Telegram Bot API call with optional retries.
 *
 * @param string $method
 * @param array  $params
 * @param array|null $cfg
 * @param string|null $file_field
 * @param string|null $file_path
 * @param string|null $file_mime
 * @param string|null $file_name
 * @return array{ok:bool, description:string, result:mixed, http_code:int, error_code:int, retry_after:int}
 */
function tgthold_api_request($method, $params, $cfg = null, $file_field = null, $file_path = null, $file_mime = null, $file_name = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$max_retries = 0;
	if (!empty($cfg['api_retry_enabled'])) {
		$max_retries = isset($cfg['api_retry_count']) ? (int) $cfg['api_retry_count'] : 2;
		if ($max_retries < 1) {
			$max_retries = 1;
		} elseif ($max_retries > 5) {
			$max_retries = 5;
		}
	}

	$total_attempts = 1 + $max_retries;
	$last = null;

	for ($attempt = 1; $attempt <= $total_attempts; $attempt++) {
		$last = tgthold_api_request_once($method, $params, $cfg, $file_field, $file_path, $file_mime, $file_name);

		if (!empty($last['ok'])) {
			if ($attempt > 1) {
				tgthold_log(
					'API ' . $method . ' succeeded on attempt ' . $attempt . '/' . $total_attempts,
					'ok',
					array('event_type' => 'api', 'method' => $method, 'http_code' => isset($last['http_code']) ? (int) $last['http_code'] : 0)
				);
			}
			return $last;
		}

		$can_retry = ($attempt < $total_attempts) && tgthold_api_should_retry($last);
		if (!$can_retry) {
			break;
		}

		$delay = tgthold_api_retry_delay($last, $attempt);
		tgthold_log(
			'API ' . $method . ' attempt ' . $attempt . '/' . $total_attempts
			. ' failed (' . $last['description'] . '), retry in ' . $delay . 's',
			'warn',
			array('event_type' => 'api', 'method' => $method, 'http_code' => isset($last['http_code']) ? (int) $last['http_code'] : 0)
		);
		sleep($delay);
	}

	if (!empty($last['ok'])) {
		return $last;
	}

	tgthold_log(
		'API ' . $method . ' failed: ' . $last['description'],
		'fail',
		array('event_type' => 'api', 'method' => $method, 'http_code' => isset($last['http_code']) ? (int) $last['http_code'] : 0)
	);

	return $last;
}

/**
 * Escape text for Telegram HTML parse mode.
 *
 * @param string $text
 * @return string
 */
function tgthold_escape_html($text) {
	return htmlspecialchars((string) $text, ENT_QUOTES | ENT_HTML401, 'UTF-8');
}

/**
 * Escape text for Telegram MarkdownV2.
 *
 * @param string $text
 * @return string
 */
function tgthold_escape_mdv2($text) {
	$special = array('_', '*', '[', ']', '(', ')', '~', '`', '>', '#', '+', '-', '=', '|', '{', '}', '.', '!');
	$text    = (string) $text;
	foreach ($special as $ch) {
		$text = str_replace($ch, '\\' . $ch, $text);
	}
	return $text;
}

/**
 * Escape a placeholder value according to parse_mode.
 *
 * @param string $text
 * @param string $parse_mode
 * @return string
 */
function tgthold_escape_value($text, $parse_mode) {
	if ($parse_mode === 'HTML') {
		return tgthold_escape_html($text);
	}
	if ($parse_mode === 'MarkdownV2') {
		return tgthold_escape_mdv2($text);
	}
	return (string) $text;
}

/**
 * Apply a message template with placeholders.
 *
 * Template markup is kept as-is; placeholder values are escaped for the parse mode.
 *
 * @param string $template
 * @param array  $vars      raw (unescaped) values
 * @param string $parse_mode
 * @return string
 */
function tgthold_apply_template($template, $vars, $parse_mode) {
	$template = str_replace(array("\r\n", "\r"), "\n", (string) $template);

	$replace = array();
	foreach ($vars as $key => $value) {
		$replace['{' . $key . '}'] = tgthold_escape_value($value, $parse_mode);
	}

	$text = strtr($template, $replace);

	// Drop lines that became empty after missing optional fields (e.g. "Device: ")
	$lines = explode("\n", $text);
	$out   = array();
	foreach ($lines as $line) {
		$trimmed = rtrim($line);
		// Keep blank lines the user intentionally put (completely empty)
		if ($trimmed === '') {
			$out[] = '';
			continue;
		}
		// Skip "Label: " with nothing after colon when value was empty
		if (preg_match('/^[^:]+:\s*$/u', $trimmed)) {
			continue;
		}
		$out[] = $trimmed;
	}

	$text = trim(implode("\n", $out));

	return $text;
}

/**
 * Emoji prefix for a Thold threshold event.
 *
 * @param string $class thold class
 * @param bool   $is_realert repeat alert
 * @return string empty or single emoji + space is added by caller
 */
function tgthold_thold_event_emoji($class, $is_realert = false) {
	if ($is_realert) {
		return '🔁';
	}

	switch ($class) {
		case 'alert':
		case 'blalert':
		case 'alert2warn':
			return '🔴';
		case 'warn':
			return '⚠️';
		case 'alert2normal':
		case 'warn2normal':
		case 'blnormal':
			return '🟢';
		default:
			return '';
	}
}

/**
 * Emoji prefix for a device up/down event.
 *
 * @param string $status DOWN|RECOVERING|UP
 * @return string
 */
function tgthold_device_event_emoji($status) {
	$status = strtoupper((string) $status);

	if ($status === 'DOWN') {
		return '🔴';
	}
	if ($status === 'RECOVERING' || $status === 'UP') {
		return '🟢';
	}

	return '';
}

/**
 * Prepend an event emoji to a rendered message when enabled in settings.
 *
 * @param string $text
 * @param string $emoji
 * @param array|null $cfg
 * @return string
 */
function tgthold_prepend_event_emoji($text, $emoji, $cfg = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$emoji = (string) $emoji;
	if ($emoji === '' || empty($cfg['use_emoji'])) {
		return $text;
	}

	return $emoji . ' ' . ltrim((string) $text);
}

/**
 * Render a template and optionally prepend the event emoji.
 *
 * @param string $template
 * @param array  $vars
 * @param array  $cfg
 * @param string $emoji
 * @return string
 */
function tgthold_format_notification($template, $vars, $cfg, $emoji = '') {
	$text = tgthold_apply_template($template, $vars, $cfg['parse_mode']);

	return tgthold_prepend_event_emoji($text, $emoji, $cfg);
}

/**
 * Legacy subject+body formatter (used by test page fallback).
 *
 * @param string $subject
 * @param string $body
 * @param string $parse_mode
 * @return string
 */
function tgthold_format_message($subject, $body, $parse_mode) {
	return tgthold_apply_template(
		($parse_mode === 'HTML' ? '<b>{subject}</b>' : '{subject}') . "\n{body}",
		array(
			'subject' => $subject,
			'body'    => $body,
		),
		$parse_mode
	);
}

/**
 * Send a text message to all configured chats.
 *
 * @param string $text
 * @param array|null $cfg
 * @return array{ok:bool, sent:int, failed:int, errors:array}
 */
function tgthold_send_message($text, $cfg = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$out = array('ok' => false, 'sent' => 0, 'failed' => 0, 'errors' => array());

	if (!cacti_sizeof($cfg['chat_ids'])) {
		$out['errors'][] = 'No chat IDs configured.';
		return $out;
	}

	if (strlen($text) > 4096) {
		$text = substr($text, 0, 4090) . '...';
	}

	foreach ($cfg['chat_ids'] as $chat_id) {
		$params = array(
			'chat_id' => $chat_id,
			'text'    => $text,
		);

		if ($cfg['parse_mode'] !== '') {
			$params['parse_mode'] = $cfg['parse_mode'];
		}
		if ($cfg['disable_notification']) {
			$params['disable_notification'] = true;
		}

		$resp = tgthold_api_request('sendMessage', $params, $cfg);
		if ($resp['ok']) {
			$out['sent']++;
		} else {
			$out['failed']++;
			$out['errors'][] = 'chat ' . $chat_id . ': ' . $resp['description'];
		}
	}

	$out['ok'] = ($out['sent'] > 0 && $out['failed'] === 0);
	return $out;
}

/**
 * Send a photo (with optional caption) to all configured chats.
 *
 * @param string $photo_path
 * @param string $caption
 * @param array|null $cfg
 * @return array{ok:bool, sent:int, failed:int, errors:array}
 */
function tgthold_send_photo($photo_path, $caption = '', $cfg = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$out = array('ok' => false, 'sent' => 0, 'failed' => 0, 'errors' => array());

	if (!is_readable($photo_path)) {
		$out['errors'][] = 'Photo file is not readable.';
		return $out;
	}

	if (strlen($caption) > 1024) {
		$caption = substr($caption, 0, 1020) . '...';
	}

	foreach ($cfg['chat_ids'] as $chat_id) {
		$params = array(
			'chat_id' => $chat_id,
		);
		if ($caption !== '') {
			$params['caption'] = $caption;
			if ($cfg['parse_mode'] !== '') {
				$params['parse_mode'] = $cfg['parse_mode'];
			}
		}
		if ($cfg['disable_notification']) {
			$params['disable_notification'] = true;
		}

		$resp = tgthold_api_request('sendPhoto', $params, $cfg, 'photo', $photo_path, 'image/png', 'graph.png');
		if ($resp['ok']) {
			$out['sent']++;
		} else {
			$out['failed']++;
			$out['errors'][] = 'chat ' . $chat_id . ': ' . $resp['description'];
		}
	}

	$out['ok'] = ($out['sent'] > 0 && $out['failed'] === 0);
	return $out;
}

/**
 * Resolve graph_start / graph_end for a Cacti GT_* timespan id.
 *
 * @param int $timespan_id
 * @return array{graph_start:int, graph_end:int}
 */
function tgthold_timespan_window($timespan_id) {
	global $config;

	$timespan_id = (int) $timespan_id;
	if ($timespan_id < 1) {
		$timespan_id = defined('GT_LAST_DAY') ? GT_LAST_DAY : 7;
	}

	$now = time();
	$span = array(
		'begin_now' => $now - 86400,
		'end_now'   => $now,
	);

	if (!function_exists('get_timespan')) {
		$time_lib = '';
		if (!empty($config['base_path'])) {
			$time_lib = $config['base_path'] . '/lib/time.php';
		}
		if ($time_lib !== '' && is_readable($time_lib)) {
			include_once($time_lib);
		}
	}

	if (function_exists('get_timespan')) {
		$first_weekdayid = 1;
		if (function_exists('read_user_setting')) {
			$fw = read_user_setting('first_weekdayid');
			if ($fw !== '' && $fw !== false && $fw !== null) {
				$first_weekdayid = (int) $fw;
			}
		}
		get_timespan($span, $now, $timespan_id, $first_weekdayid);
	} else {
		// Minimal fallback if lib/time.php is unavailable
		$map = array(
			1  => 1800,
			2  => 3600,
			3  => 7200,
			4  => 14400,
			5  => 21600,
			6  => 43200,
			7  => 86400,
			8  => 172800,
			9  => 259200,
			10 => 345600,
			11 => 604800,
			12 => 1209600,
			13 => 2592000,
		);
		$sec = isset($map[$timespan_id]) ? $map[$timespan_id] : 86400;
		$span['begin_now'] = $now - $sec;
		$span['end_now']   = $now;
	}

	return array(
		'graph_start' => (int) $span['begin_now'],
		'graph_end'   => (int) $span['end_now'],
	);
}

/**
 * Effective GT_* timespan for an event.
 *
 * @param int        $event_timespan from thold_data.graph_timespan
 * @param array|null $cfg
 * @return int
 */
function tgthold_effective_timespan($event_timespan, $cfg = null) {
	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$setting = isset($cfg['graph_timespan']) ? $cfg['graph_timespan'] : '0';

	if ($setting === '0' || $setting === 0 || $setting === '') {
		$ts = (int) $event_timespan;
		return ($ts > 0) ? $ts : (defined('GT_LAST_DAY') ? GT_LAST_DAY : 7);
	}

	return (int) $setting;
}

/**
 * Resolve Cacti graph_theme name from plugin setting.
 *
 * @param string $mode light|dark|auto
 * @return string|null null means leave default
 */
function tgthold_resolve_graph_theme($mode) {
	if ($mode === 'dark') {
		return 'dark';
	}
	if ($mode === 'light') {
		return 'modern';
	}
	if ($mode === 'auto') {
		if (function_exists('get_selected_theme')) {
			return get_selected_theme();
		}
		return null;
	}
	return 'modern';
}

/**
 * Render a Cacti graph PNG to a temp file, or false on failure.
 *
 * @param int $local_graph_id
 * @param int $timespan  event timespan from thold (used when setting is "From Threshold")
 * @param array|null $cfg
 * @return string|false
 */
function tgthold_render_graph_png($local_graph_id, $timespan = 7, $cfg = null) {
	$local_graph_id = (int) $local_graph_id;
	if ($local_graph_id < 1) {
		return false;
	}

	if (!function_exists('rrdtool_function_graph')) {
		return false;
	}

	if ($cfg === null) {
		$cfg = tgthold_get_config();
	}

	$ts_id  = tgthold_effective_timespan($timespan, $cfg);
	$window = tgthold_timespan_window($ts_id);

	$graph_data_array = array(
		'graph_start'   => $window['graph_start'],
		'graph_end'     => $window['graph_end'],
		'image_format'  => 'png',
		'output_flag'   => defined('RRDTOOL_OUTPUT_STDOUT') ? RRDTOOL_OUTPUT_STDOUT : 3,
		'disable_cache' => true,
	);

	$theme = tgthold_resolve_graph_theme(isset($cfg['graph_theme']) ? $cfg['graph_theme'] : 'light');
	if ($theme !== null && $theme !== '') {
		$graph_data_array['graph_theme'] = $theme;
	}

	$image = @rrdtool_function_graph($local_graph_id, '', $graph_data_array);
	if ($image === false || $image === '' || !is_string($image)) {
		return false;
	}

	if (strncmp($image, "\x89PNG", 4) !== 0) {
		return false;
	}

	$tmp = tempnam(sys_get_temp_dir(), 'tgthold_');
	if ($tmp === false) {
		return false;
	}

	$png = $tmp . '.png';
	@unlink($tmp);
	if (@file_put_contents($png, $image) === false) {
		return false;
	}

	return $png;
}
