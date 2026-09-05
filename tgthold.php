<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

chdir('../../');
include('./include/auth.php');

include_once($config['base_path'] . '/plugins/tgthold/lib/telegram.php');
include_once($config['base_path'] . '/plugins/tgthold/lib/log.php');

set_default_action();

switch (get_request_var('action')) {
	case 'test':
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

	case 'clearlog':
		if (isset_request_var('confirm') && get_nfilter_request_var('confirm') == 'yes') {
			db_execute('TRUNCATE TABLE plugin_tgthold_log');
			raise_message('tgthold_log_cleared', __('Telegram log cleared.', 'tgthold'), MESSAGE_LEVEL_INFO);
		}
		header('Location: tgthold.php?action=log');
		exit;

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
	print '<td>' . __('Chat IDs', 'tgthold') . '</td>';
	print '<td>' . (cacti_sizeof($cfg['chat_ids']) ? html_escape(implode(', ', $cfg['chat_ids'])) : __('Missing', 'tgthold')) . '</td>';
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

	$url = (isset($config['url_path']) ? $config['url_path'] : '/') . 'plugins/tgthold/tgthold.php?action=test';

	print '<br><a class="linkOverDark ui-button ui-corner-all ui-widget" href="' . html_escape($url) . '">' . __('Send Test Message', 'tgthold') . '</a>';
	print ' <a class="linkOverDark ui-button ui-corner-all ui-widget" href="' . html_escape((isset($config['url_path']) ? $config['url_path'] : '/') . 'settings.php?tab=tgthold') . '">' . __('Open Settings', 'tgthold') . '</a>';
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

	html_start_box(__('Telegram Test Result', 'tgthold'), '100%', '', '3', 'center', '');

	if ($cfg['bot_token'] === '') {
		raise_message('tgthold_notoken', __('Bot token is not configured.', 'tgthold'), MESSAGE_LEVEL_ERROR);
	} elseif (!cacti_sizeof($cfg['chat_ids'])) {
		raise_message('tgthold_nochats', __('No chat IDs configured.', 'tgthold'), MESSAGE_LEVEL_ERROR);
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

		$text = tgthold_format_notification($cfg['template_thold'], $vars, $cfg, tgthold_thold_event_emoji('alert', false));
		$send_cfg = tgthold_cfg_for_event($cfg, 'alert');
		$resp = tgthold_send_message($text, $send_cfg);
		tgthold_log_send_result('sendMessage', $resp, 'test');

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

	$params_limit = $params;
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
			print '<td>' . ((int) $row['http_code'] > 0 ? (int) $row['http_code'] : '') . '</td>';
			print '<td style="max-width:40em;word-break:break-word">' . html_escape($row['description']) . '</td>';
			form_end_row();
		}
	} else {
		form_alternate_row();
		print '<td colspan="7">' . __('No log entries.', 'tgthold') . '</td>';
		form_end_row();
	}

	html_end_box();

	$clear_url = (isset($config['url_path']) ? $config['url_path'] : '/') . 'plugins/tgthold/tgthold.php?action=clearlog&confirm=yes';
	print '<br><a class="linkOverDark ui-button ui-corner-all ui-widget" href="' .
		html_escape($clear_url) . '" onclick="return confirm(\'' .
		html_escape(__('Clear all Telegram log entries?', 'tgthold'), ENT_QUOTES) .
		'\');">' . __('Clear Log', 'tgthold') . '</a>';
	print ' <a class="linkOverDark ui-button ui-corner-all ui-widget" href="' .
		html_escape((isset($config['url_path']) ? $config['url_path'] : '/') . 'settings.php?tab=tgthold') .
		'">' . __('Open Settings', 'tgthold') . '</a>';
}
