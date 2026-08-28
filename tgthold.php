<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

chdir('../../');
include('./include/auth.php');

include_once($config['base_path'] . '/plugins/tgthold/lib/telegram.php');

set_default_action();

switch (get_request_var('action')) {
	case 'test':
		general_header();
		tgthold_test_message();
		bottom_footer();
		break;

	default:
		general_header();
		tgthold_test_form();
		bottom_footer();
		break;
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
			raise_message('tgthold_fail', __('Failed to send test message. Check Cacti log (TGTHOLD) and proxy settings.', 'tgthold'), MESSAGE_LEVEL_ERROR);
		}
	}

	html_end_box();

	display_output_messages();

	print '<br><a class="linkOverDark ui-button ui-corner-all ui-widget" href="tgthold.php">' . __('Back', 'tgthold') . '</a>';
}
