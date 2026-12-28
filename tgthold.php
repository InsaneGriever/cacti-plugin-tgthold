<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

require __DIR__ . '/../../include/auth.php';

require_once __DIR__ . '/setup.php';
require_once __DIR__ . '/include/settings.php';
require_once __DIR__ . '/lib/queue.php';

if (!tgthold_ensure_setup()) {
	http_response_code(503);
	exit(__('TgThold database setup failed. Check the Cacti log.', 'tgthold'));
}

set_default_action();

switch (get_request_var('action')) {
	case 'test':
		if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'test') {
			header('Location: tgthold.php', true, 303);
			exit;
		}
		general_header();
		tgthold_page_tabs('test');
		tgthold_test_message();
		bottom_footer();
		break;

	case 'log':
		general_header();
		tgthold_page_tabs('log');
		tgthold_show_log();
		bottom_footer();
		break;

	default:
		general_header();
		tgthold_page_tabs('test');
		tgthold_test_form();
		bottom_footer();
		break;
}

/**
 * Simple Test / Log tabs.
 *
 * @param string $current test|log
 */
function tgthold_page_tabs($current) {
	global $config;

	$base = (isset($config['url_path']) ? $config['url_path'] : '/') . 'plugins/tgthold/tgthold.php';

	print '<div class="tabs" style="margin:8px 0 12px 0">';
	print '<a class="tab' . ($current === 'test' ? ' selected' : '') . '" href="' . html_escape($base) . '">' . __('Telegram Test', 'tgthold') . '</a> ';
	print '<a class="tab' . ($current === 'log' ? ' selected' : '') . '" href="' . html_escape($base . '?action=log') . '">' . __('Telegram Log', 'tgthold') . '</a>';
	print '</div>';
}

function tgthold_test_form() {
	global $config;

	html_start_box(__('Telegram Notification Test', 'tgthold'), '100%', '', '3', 'center', '');

	$cfg = tgthold_get_config();

	form_alternate_row();
	print '<td>' . __('Enabled', 'tgthold') . '</td>';
	print '<td>' . ($cfg['enabled'] ? __('Yes', 'tgthold') : __('No', 'tgthold')) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Bot Token', 'tgthold') . '</td>';
	print '<td>' . (tgthold_has_bot_token() ? __('Configured (hidden)', 'tgthold') : __('Missing', 'tgthold')) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Default Destinations', 'tgthold') . '</td>';
	print '<td>' . html_escape(tgthold_destination_list($cfg['destinations'])) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('API Base', 'tgthold') . '</td>';
	print '<td>' . html_escape($cfg['api_base']) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Public Cacti URL', 'tgthold') . '</td>';
	print '<td>' . ($cfg['base_url'] !== '' ? html_escape($cfg['base_url']) : __('Not set — links in templates will be empty', 'tgthold')) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Proxy', 'tgthold') . '</td>';
	if ($cfg['proxy_type'] === '' || $cfg['proxy_type'] === 'none') {
		print '<td>' . __('Disabled', 'tgthold') . '</td>';
	} else {
		print '<td>' . html_escape($cfg['proxy_type'] . '://' . $cfg['proxy_host'] . ':' . $cfg['proxy_port']) . '</td>';
	}
	form_end_row();

	form_alternate_row();
	print '<td>' . __('API Retry', 'tgthold') . '</td>';
	if (!empty($cfg['api_retry_enabled'])) {
		print '<td>' . html_escape(__('Enabled', 'tgthold') . ' (' . (int) $cfg['api_retry_count'] . ' ' . __('retries', 'tgthold') . ')') . '</td>';
	} else {
		print '<td>' . __('Disabled', 'tgthold') . '</td>';
	}
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Plugin Log', 'tgthold') . '</td>';
	print '<td>' . (tgthold_log_enabled() ? __('Enabled', 'tgthold') : __('Disabled', 'tgthold')) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Silent', 'tgthold') . '</td>';
	$silent = isset($cfg['silent_mode']) ? $cfg['silent_mode'] : 'off';
	if ($silent === 'always') {
		print '<td>' . __('Always', 'tgthold') . '</td>';
	} elseif ($silent === 'schedule') {
		$day_labels = array(1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun');
		$days_txt = array();
		foreach ($cfg['silent_days'] as $d) {
			if (isset($day_labels[$d])) {
				$days_txt[] = $day_labels[$d];
			}
		}
		print '<td>' . html_escape($cfg['silent_start'] . '–' . $cfg['silent_end']) .
			' [' . html_escape(implode(',', $days_txt)) . '] (' .
			($cfg['disable_notification'] ? __('active now', 'tgthold') : __('inactive now', 'tgthold')) . ')</td>';
	} else {
		print '<td>' . __('Off', 'tgthold') . '</td>';
	}
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Event Emoji', 'tgthold') . '</td>';
	print '<td>' . (!empty($cfg['use_emoji']) ? __('Enabled', 'tgthold') : __('Disabled', 'tgthold')) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Graph Theme', 'tgthold') . '</td>';
	print '<td>' . html_escape($cfg['graph_theme']) . '</td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Graph Timespan', 'tgthold') . '</td>';
	if ($cfg['graph_timespan'] === '0' || $cfg['graph_timespan'] === '') {
		print '<td>' . __('From Threshold', 'tgthold') . '</td>';
	} else {
		print '<td>' . html_escape($cfg['graph_timespan']) . '</td>';
	}
	form_end_row();

	form_alternate_row();
	print '<td>' . __('cURL', 'tgthold') . '</td>';
	print '<td>' . (function_exists('curl_init') ? __('Available', 'tgthold') : __('Missing — install php-curl', 'tgthold')) . '</td>';
	form_end_row();

	html_end_box();

	tgthold_print_template_previews($cfg);

	form_start('tgthold.php', 'tgthold_test');
	print '<input type="hidden" name="action" value="test">';
	print '<label for="tgthold_test_route">' . __('Destination Route', 'tgthold') . '</label> ';
	print '<select id="tgthold_test_route" name="route">';
	foreach (tgthold_test_routes() as $key => $route) {
		$destinations = tgthold_event_destinations($cfg, $route[0], $route[1]);
		if ($destinations) {
			$label = $route[2] . ' (' . tgthold_destination_list($destinations) . ')';
			print '<option value="' . html_escape($key) . '">' . html_escape($label) . '</option>';
		}
	}
	print '</select> ';
	print '<button type="submit" class="ui-button ui-corner-all ui-widget">' . __('Send Test Message', 'tgthold') . '</button>';
	form_end(false);
	print ' <a class="linkOverDark ui-button ui-corner-all ui-widget" href="' . html_escape((isset($config['url_path']) ? $config['url_path'] : '/') . 'settings.php?tab=tgthold') . '">' . __('Open Settings', 'tgthold') . '</a>';
}

function tgthold_destination_list($destinations) {
	$names = array();
	foreach ($destinations as $destination) {
		$names[] = $destination['chat_id'] . ($destination['thread_id'] > 0 ? ':' . $destination['thread_id'] : '');
	}
	return $names ? implode(', ', $names) : __('None configured', 'tgthold');
}

function tgthold_test_routes() {
	$routes = array('default' => array('default', null, __('Default Chat IDs', 'tgthold')));
	foreach (tgthold_route_labels() as $key => $label) {
		$routes[$key] = array($key, $key === 'realert' ? 'alert' : null, $label);
	}
	$routes['realert'][2] = __('Repeat Threshold Alert', 'tgthold');
	$routes['repeat_warn'] = array('realert', 'warn', __('Repeat Threshold Warning', 'tgthold'));
	return $routes;
}

/**
 * Show rendered templates with sample placeholder data.
 *
 * @param array $cfg
 */
function tgthold_print_template_previews($cfg) {
	$vars = tgthold_sample_vars();

	$thold_preview  = tgthold_format_notification($cfg['template_thold'], $vars, $cfg, tgthold_thold_event_emoji($vars['class'], false));
	$device_vars = $vars;
	$device_vars['status'] = 'DOWN';
	$device_preview = tgthold_format_notification($cfg['template_device'], $device_vars, $cfg, tgthold_device_event_emoji('DOWN'));

	html_start_box(__('Template Preview (sample data)', 'tgthold'), '100%', '', '3', 'center', '');

	form_alternate_row();
	print '<td style="width:20%">' . __('Threshold Template', 'tgthold') . '</td>';
	print '<td><pre style="white-space:pre-wrap;margin:0;font-family:monospace">' . html_escape($thold_preview) . '</pre></td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Device Template', 'tgthold') . '</td>';
	print '<td><pre style="white-space:pre-wrap;margin:0;font-family:monospace">' . html_escape($device_preview) . '</pre></td>';
	form_end_row();

	form_alternate_row();
	print '<td>' . __('Sample placeholders', 'tgthold') . '</td>';
	$pairs = array();
	foreach ($vars as $k => $v) {
		$pairs[] = '{' . $k . '}=' . $v;
	}
	print '<td><pre style="white-space:pre-wrap;margin:0;font-family:monospace;font-size:11px">' . html_escape(implode("\n", $pairs)) . '</pre></td>';
	form_end_row();

	html_end_box();
}

function tgthold_test_message() {
	$cfg = tgthold_get_config();
	$routes = tgthold_test_routes();
	$route = isset($_POST['route']) && is_string($_POST['route']) ? $_POST['route'] : '';
	$selection = $routes[$route] ?? null;
	$destinations = $selection ? tgthold_event_destinations($cfg, $selection[0], $selection[1]) : array();

	html_start_box(__('Telegram Test Result', 'tgthold'), '100%', '', '3', 'center', '');

	if ($cfg['bot_token'] === '') {
		raise_message('tgthold_notoken', __('Bot token is not configured.', 'tgthold'), MESSAGE_LEVEL_ERROR);
	} elseif (!$destinations) {
		raise_message('tgthold_nochats', __('The selected route has no destinations.', 'tgthold'), MESSAGE_LEVEL_ERROR);
	} elseif (!function_exists('curl_init')) {
		raise_message('tgthold_nocurl', __('PHP cURL extension is required.', 'tgthold'), MESSAGE_LEVEL_ERROR);
	} else {
		$vars = tgthold_sample_vars();
		$vars['subject'] = __('Cacti TgThold test message', 'tgthold');
		$vars['class'] = 'test';
		$vars['class_label'] = 'TEST';
		$vars['status'] = 'TEST';
		$vars['message'] = __('Proxy', 'tgthold') . ': ' . (($cfg['proxy_type'] === '' || $cfg['proxy_type'] === 'none') ? __('disabled', 'tgthold') : $cfg['proxy_type'] . '://' . $cfg['proxy_host'] . ':' . $cfg['proxy_port']);
		$vars['threshold'] = __('Telegram connectivity check', 'tgthold');

		$event = $selection[0] === 'default' ? 'alert' : $selection[0];
		$is_device = in_array($event, array('device_down', 'device_up'), true);
		$template = $is_device ? $cfg['template_device'] : $cfg['template_thold'];
		$classes = array('normal' => 'alert2normal', 'realert' => $selection[1]);
		$emoji = $is_device ? tgthold_device_event_emoji($event === 'device_down' ? 'DOWN' : 'RECOVERING')
			: tgthold_thold_event_emoji($classes[$event] ?? $event, $event === 'realert');
		$text = tgthold_format_notification($template, $vars, $cfg, $emoji);
		$send_cfg = tgthold_cfg_for_event($cfg, $event);
		$resp = tgthold_send_test($text, $destinations, $send_cfg);
		tgthold_log_send_result('sendMessage', $resp, 'test');

		form_alternate_row();
		print '<td>' . __('Destination Route', 'tgthold') . '</td>';
		print '<td>' . html_escape($selection[2] . ' (' . tgthold_destination_list($destinations) . ')') . '</td>';
		form_end_row();

		form_alternate_row();
		print '<td>' . __('Message preview', 'tgthold') . '</td>';
		print '<td><pre style="white-space:pre-wrap;margin:0;font-family:monospace">' . html_escape($text) . '</pre></td>';
		form_end_row();

		form_alternate_row();
		print '<td>' . __('Sent', 'tgthold') . '</td>';
		print '<td>' . (int) $resp['sent'] . '</td>';
		form_end_row();

		form_alternate_row();
		print '<td>' . __('Failed', 'tgthold') . '</td>';
		print '<td>' . (int) $resp['failed'] . '</td>';
		form_end_row();

		if (cacti_sizeof($resp['errors'])) {
			form_alternate_row();
			print '<td>' . __('Errors', 'tgthold') . '</td>';
			print '<td>' . html_escape(implode('; ', $resp['errors'])) . '</td>';
			form_end_row();
		}

		if ($resp['ok']) {
			raise_message('tgthold_ok', __('Test message sent successfully.', 'tgthold'), MESSAGE_LEVEL_INFO);
		} elseif ($resp['sent'] > 0) {
			raise_message('tgthold_partial', __('Test message sent to some chats with errors.', 'tgthold'), MESSAGE_LEVEL_WARN);
		} else {
			raise_message('tgthold_fail', __('Failed to send test message. Check Telegram Log and proxy settings.', 'tgthold'), MESSAGE_LEVEL_ERROR);
		}
	}

	html_end_box();

	display_output_messages();

	print '<br><a class="linkOverDark ui-button ui-corner-all ui-widget" href="tgthold.php">' . __('Back', 'tgthold') . '</a>';
}

function tgthold_send_test($text, $destinations, $cfg) {
	$response = array('ok' => false, 'sent' => 0, 'failed' => count($destinations), 'errors' => array());
	if (trim($text) === '') {
		$response['errors'][] = __('The template produced an empty message.', 'tgthold');
		return $response;
	}
	if (!tgthold_lock_delivery()) {
		$response['errors'][] = __('The delivery worker is busy. Try again shortly.', 'tgthold');
		return $response;
	}

	try {
		$parts = tgthold_message_parts($text, $cfg['parse_mode']);
		foreach ($destinations as $destination) {
			$paused = tgthold_delivery_paused_until();
			if ($paused > time()) {
				$response['errors'][] = __('Telegram rate limit. Retry after %s.', date('Y-m-d H:i:s', $paused), 'tgthold');
				break;
			}

			foreach ($parts as $part) {
				$result = tgthold_send_part($destination, $part, $cfg);
				if (!$result['ok']) {
					$response['errors'][] = tgthold_destination_list(array($destination)) . ': ' . $result['description'];
					if (tgthold_api_rate_limited($result)) {
						tgthold_pause_delivery_until(time() + tgthold_api_retry_delay($result, 1));
						break 2;
					}
					continue 2;
				}
			}
			$response['sent']++;
			$response['failed']--;
		}
	} finally {
		tgthold_unlock_delivery();
	}

	$response['ok'] = $response['failed'] === 0;
	return $response;
}

/**
 * Plugin delivery / API log page (like Thold Threshold Log).
 */
function tgthold_show_log() {
	global $config;

	display_output_messages();

	$status_filter = isset_request_var('status') ? get_nfilter_request_var('status') : '';
	$type_filter   = isset_request_var('event_type') ? get_nfilter_request_var('event_type') : '';
	$rows          = isset_request_var('rows') ? (int) get_filter_request_var('rows') : 50;
	if ($rows < 10) {
		$rows = 50;
	} elseif ($rows > 500) {
		$rows = 500;
	}

	$enabled = tgthold_log_enabled();
	$days    = (int) read_config_option('tgthold_log_storage');
	if ($days < 1) {
		$days = 31;
	}

	html_start_box(__('Telegram Log', 'tgthold'), '100%', '', '3', 'center', '');

	form_alternate_row();
	print '<td style="width:20%">' . __('Plugin Log', 'tgthold') . '</td>';
	print '<td>' . ($enabled ? __('Enabled', 'tgthold') : __('Disabled', 'tgthold')) .
		' — ' . __('Retention', 'tgthold') . ': ' . $days . ' ' . __('days', 'tgthold') . '</td>';
	form_end_row();

	html_end_box(false);

	/* Filter form */
	html_start_box(__('Filters', 'tgthold'), '100%', '', '3', 'center', '');
	print '<tr><td>';
	print '<form method="get" action="tgthold.php">';
	print '<input type="hidden" name="action" value="log">';
	print __('Status', 'tgthold') . ' ';
	print '<select name="status">';
	$statuses = array(
		''     => __('All', 'tgthold'),
		'ok'   => __('OK', 'tgthold'),
		'fail' => __('Fail', 'tgthold'),
		'warn' => __('Warn', 'tgthold'),
		'info' => __('Info', 'tgthold'),
	);
	foreach ($statuses as $k => $label) {
		print '<option value="' . html_escape($k) . '"' . ($status_filter === $k ? ' selected' : '') . '>' . html_escape($label) . '</option>';
	}
	print '</select> ';

	print __('Event', 'tgthold') . ' ';
	print '<select name="event_type">';
	$types = array(
		''            => __('All', 'tgthold'),
		'alert'       => 'alert',
		'warn'        => 'warn',
		'normal'      => 'normal',
		'device_down' => 'device_down',
		'device_up'   => 'device_up',
		'realert'     => 'realert',
		'test'        => 'test',
		'command'     => 'command',
		'api'         => 'api',
	);
	foreach ($types as $k => $label) {
		print '<option value="' . html_escape($k) . '"' . ($type_filter === $k ? ' selected' : '') . '>' . html_escape($label) . '</option>';
	}
	print '</select> ';

	print __('Rows', 'tgthold') . ' ';
	print '<input type="text" name="rows" size="4" value="' . (int) $rows . '"> ';
	print '<input type="submit" value="' . html_escape(__('Go', 'tgthold')) . '">';
	print '</form>';
	print '</td></tr>';
	html_end_box(false);

	$sql_where = 'WHERE 1=1';
	$params = array();
	if ($status_filter !== '') {
		$sql_where .= ' AND status = ?';
		$params[] = $status_filter;
	}
	if ($type_filter !== '') {
		$sql_where .= ' AND event_type = ?';
		$params[] = $type_filter;
	}

	$total = (int) db_fetch_cell_prepared(
		"SELECT COUNT(*) FROM plugin_tgthold_log $sql_where",
		$params
	);

	$limit = (int) $rows;

	$entries = db_fetch_assoc_prepared(
		"SELECT * FROM plugin_tgthold_log $sql_where ORDER BY id DESC LIMIT $limit",
		$params
	);

	html_start_box(__('Entries', 'tgthold') . ' (' . $total . ')', '100%', '', '3', 'center', '');

	print '<tr class="tableHeader">';
	print '<th>' . __('Time', 'tgthold') . '</th>';
	print '<th>' . __('Status', 'tgthold') . '</th>';
	print '<th>' . __('Event', 'tgthold') . '</th>';
	print '<th>' . __('Method', 'tgthold') . '</th>';
	print '<th>' . __('Device', 'tgthold') . '</th>';
	print '<th>' . __('Chat', 'tgthold') . '</th>';
	print '<th>' . __('HTTP', 'tgthold') . '</th>';
	print '<th>' . __('Description', 'tgthold') . '</th>';
	print '</tr>';

	if (cacti_sizeof($entries)) {
		foreach ($entries as $row) {
			form_alternate_row();
			print '<td>' . html_escape(date('Y-m-d H:i:s', (int) $row['time'])) . '</td>';
			print '<td>' . html_escape($row['status']) . '</td>';
			print '<td>' . html_escape($row['event_type']) . '</td>';
			print '<td>' . html_escape($row['method']) . '</td>';
			print '<td>' . html_escape($row['device']) . '</td>';
			print '<td>' . html_escape($row['chat_id']) . '</td>';
			print '<td>' . ((int) $row['http_code'] > 0 ? (int) $row['http_code'] : '') . '</td>';
			print '<td style="max-width:40em;word-break:break-word">' . html_escape($row['description']) . '</td>';
			form_end_row();
		}
	} else {
		form_alternate_row();
		print '<td colspan="8">' . __('No log entries.', 'tgthold') . '</td>';
		form_end_row();
	}

	html_end_box();

	if (api_plugin_user_realm_auth('tgthold_clear_log.php')) {
		form_start('tgthold_clear_log.php', 'tgthold_clear_log');
		$confirm = 'return confirm(' . json_encode(__('Clear all Telegram log entries?', 'tgthold')) . ')';
		print '<button type="submit" class="ui-button ui-corner-all ui-widget" onclick="' . html_escape($confirm) . '">' . __('Clear Log', 'tgthold') . '</button>';
		form_end(false);
	}
	print ' <a class="linkOverDark ui-button ui-corner-all ui-widget" href="' .
		html_escape((isset($config['url_path']) ? $config['url_path'] : '/') . 'settings.php?tab=tgthold') .
		'">' . __('Open Settings', 'tgthold') . '</a>';
}
