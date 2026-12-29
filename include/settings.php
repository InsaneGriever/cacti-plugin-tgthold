<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

require_once __DIR__ . '/../lib/routes.php';

function tgthold_config_arrays() {
	global $menu;

	require_once __DIR__ . '/../setup.php';
	tgthold_ensure_setup();

	$menu[__('Configuration')]['plugins/tgthold/tgthold.php'] = __('Telegram Test', 'tgthold');
	$menu[__('Configuration')]['plugins/tgthold/tgthold.php?action=log'] = __('Telegram Log', 'tgthold');
}

/**
 * Default threshold message template (HTML-friendly).
 *
 * @return string
 */
function tgthold_default_template_thold() {
	return "<b>[{class_label}]</b> {subject}\n"
		. "Device: {device}\n"
		. "Hostname: {hostname}\n"
		. "Threshold: {threshold}\n"
		. "Data Source: {data_source}\n"
		. "Current: {current}\n"
		. "Re-alert: {realert}\n"
		. "Date: {date}\n"
		. "Graph: {graph_url}\n"
		. "Thold: {thold_url}";
}

/**
 * Default device message template.
 *
 * @return string
 */
function tgthold_default_template_device() {
	return "<b>{subject}</b>\n"
		. "Device: {device}\n"
		. "Hostname: {hostname}\n"
		. "Host ID: {host_id}\n"
		. "{message}\n"
		. "Date: {date}";
}

/**
 * Dropdown options for graph timespan (Cacti GT_* + From Threshold).
 *
 * @return array
 */
function tgthold_graph_timespan_options() {
	global $graph_timespans;

	$opts = array(
		'0' => __('From Threshold (Thold setting)', 'tgthold'),
	);

	if (isset($graph_timespans) && is_array($graph_timespans)) {
		foreach ($graph_timespans as $id => $label) {
			$opts[(string) $id] = $label;
		}
	} else {
		$opts['2']  = __('Last Hour', 'tgthold');
		$opts['7']  = __('Last Day', 'tgthold');
		$opts['11'] = __('Last Week', 'tgthold');
		$opts['13'] = __('Last Month', 'tgthold');
	}

	return $opts;
}

/**
 * Per-event silent mode dropdown options.
 *
 * @return array
 */
function tgthold_silent_event_options() {
	return array(
		'default' => __('Follow global silent setting', 'tgthold'),
		'silent'  => __('Always silent (no sound)', 'tgthold'),
		'sound'   => __('Always with sound', 'tgthold'),
	);
}

function tgthold_config_settings() {
	global $tabs, $settings;

	$tabs['tgthold'] = __('Telegram', 'tgthold');

	$proxy_types = array(
		'none'    => __('Disabled', 'tgthold'),
		'http'    => __('HTTP', 'tgthold'),
		'https'   => __('HTTPS', 'tgthold'),
		'socks5'  => __('SOCKS5', 'tgthold'),
		'socks5h' => __('SOCKS5 (remote DNS)', 'tgthold'),
	);

	$graph_themes = array(
		'light' => __('Light (modern)', 'tgthold'),
		'dark'  => __('Dark', 'tgthold'),
		'auto'  => __('Cacti selected theme', 'tgthold'),
	);

	$graph_timespan_opts = tgthold_graph_timespan_options();

	$settings['tgthold'] = array(
		'tgthold_general_header' => array(
			'friendly_name' => __('General', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_enabled' => array(
			'friendly_name' => __('Enable Telegram Notifications', 'tgthold'),
			'description'   => __('Send Thold alerts and device up/down events to Telegram.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => '',
		),
		'tgthold_bot_token_ui' => array(
			'friendly_name' => __('Bot Token', 'tgthold'),
			'description'   => __('Token from @BotFather. Leave both fields empty to keep the current token. The token is never shown in the page HTML.', 'tgthold'),
			'method'        => 'custom',
			'value'         => '', // filled by tgthold_settings_bottom (Cacti overwrites custom values from DB)
		),
		'tgthold_chat_ids' => array(
			'friendly_name' => __('Chat IDs', 'tgthold'),
			'description'   => __('Default destinations. Separate chat IDs or @usernames with commas. Append :topic_id to send to a Telegram topic, for example -1001234567890:42.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 512,
			'size'          => '70',
			'filter'        => FILTER_CALLBACK,
			'options'       => array('options' => 'tgthold_validate_destinations'),
			'default'       => '',
		),
		'tgthold_api_base' => array(
			'friendly_name' => __('API Base URL', 'tgthold'),
			'description'   => __('Telegram Bot API endpoint without trailing slash. Default: https://api.telegram.org. Use a reverse-proxy or local Bot API URL if needed.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 255,
			'size'          => '70',
			'default'       => 'https://api.telegram.org',
		),
		'tgthold_parse_mode' => array(
			'friendly_name' => __('Parse Mode', 'tgthold'),
			'description'   => __('How Telegram should parse message text. With HTML/MarkdownV2, placeholder values are escaped; HTML/Markdown tags you put in the template are kept.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => array(
				'HTML'       => 'HTML',
				'MarkdownV2' => 'MarkdownV2',
				''           => __('Plain text', 'tgthold'),
			),
			'default'       => 'HTML',
		),
		'tgthold_silent_mode' => array(
			'friendly_name' => __('Silent Notifications', 'tgthold'),
			'description'   => __('Global default: send without sound. "Schedule" uses the time window below (server local time). Per-event overrides are configured under Events.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => array(
				'off'      => __('Disabled (with sound)', 'tgthold'),
				'always'   => __('Always silent', 'tgthold'),
				'schedule' => __('Silent only during time window', 'tgthold'),
			),
			'default'       => 'off',
		),
		'tgthold_silent_start' => array(
			'friendly_name' => __('Silent From', 'tgthold'),
			'description'   => __('Start of the silent window, 24h format HH:MM (server timezone). Used when mode is "Silent only during time window".', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 5,
			'size'          => '8',
			'default'       => '22:00',
		),
		'tgthold_silent_end' => array(
			'friendly_name' => __('Silent Until', 'tgthold'),
			'description'   => __('End of the silent window, 24h format HH:MM (server timezone).', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 5,
			'size'          => '8',
			'default'       => '07:00',
		),
		'tgthold_silent_days' => array(
			'friendly_name' => __('Silent Weekdays', 'tgthold'),
			'description'   => __('Days when the silent schedule applies (server local time). Unchecked days always use sound, even inside the time window. If none are checked, all days apply.', 'tgthold'),
			'method'        => 'checkbox_group',
			'items'         => array(
				'tgthold_silent_day_1' => array('friendly_name' => __('Mon', 'tgthold'), 'default' => 'on'),
				'tgthold_silent_day_2' => array('friendly_name' => __('Tue', 'tgthold'), 'default' => 'on'),
				'tgthold_silent_day_3' => array('friendly_name' => __('Wed', 'tgthold'), 'default' => 'on'),
				'tgthold_silent_day_4' => array('friendly_name' => __('Thu', 'tgthold'), 'default' => 'on'),
				'tgthold_silent_day_5' => array('friendly_name' => __('Fri', 'tgthold'), 'default' => 'on'),
				'tgthold_silent_day_6' => array('friendly_name' => __('Sat', 'tgthold'), 'default' => 'on'),
				'tgthold_silent_day_7' => array('friendly_name' => __('Sun', 'tgthold'), 'default' => 'on'),
			),
		),
		'tgthold_base_url' => array(
			'friendly_name' => __('Public Cacti URL', 'tgthold'),
			'description'   => __('Base URL for {graph_url} / {thold_url} links, e.g. https://cacti.example/cacti/. Leave empty to use the Cacti Reports base_url setting.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 255,
			'size'          => '70',
			'default'       => '',
		),
		'tgthold_timeout' => array(
			'friendly_name' => __('HTTP Timeout (seconds)', 'tgthold'),
			'description'   => __('cURL timeout for Telegram API requests.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 3,
			'size'          => '5',
			'default'       => '15',
		),
		'tgthold_api_retry' => array(
			'friendly_name' => __('Retry on API Errors', 'tgthold'),
			'description'   => __('Retry transient failures: network timeouts, proxy/gateway errors (HTTP 5xx), rate limits (429). Does not retry bad token, chat ID, blocked bot, or invalid message format.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => '',
		),
		'tgthold_api_retry_count' => array(
			'friendly_name' => __('API Retry Count', 'tgthold'),
			'description'   => __('Retries after the first failed attempt (1–5). Used when Retry on API Errors is enabled.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => array(
				'1' => '1',
				'2' => '2',
				'3' => '3',
				'4' => '4',
				'5' => '5',
			),
			'default'       => '2',
		),

		'tgthold_graphs_header' => array(
			'friendly_name' => __('Graphs', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_send_graphs' => array(
			'friendly_name' => __('Attach Graph Images', 'tgthold'),
			'description'   => __('When a threshold alert includes a graph, send it via sendPhoto with the message as caption.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => '',
		),
		'tgthold_graph_theme' => array(
			'friendly_name' => __('Graph Theme', 'tgthold'),
			'description'   => __('Light or dark appearance for attached threshold graphs.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => $graph_themes,
			'default'       => 'light',
		),
		'tgthold_graph_timespan' => array(
			'friendly_name' => __('Graph Timespan', 'tgthold'),
			'description'   => __('Time range for attached graphs. "From Threshold" uses the timespan configured on the Thold threshold itself.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => $graph_timespan_opts,
			'default'       => '0',
		),

		'tgthold_templates_header' => array(
			'friendly_name' => __('Message Templates', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_use_emoji' => array(
			'friendly_name' => __('Event Emoji Prefix', 'tgthold'),
			'description'   => __('Prepend an emoji at the start of each message: 🔴 alert / ⚠️ warning / 🟢 restored or device up / 🔁 re-alert / 🔴 device down.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => 'on',
		),
		'tgthold_template_thold' => array(
			'friendly_name' => __('Threshold Template', 'tgthold'),
			'description'   => __('Template for threshold events. Placeholders: {subject} {class} {class_label} {device} {hostname} {host_id} {threshold} {data_source} {current} {realert} {date} {site} {location} {graph_url} {thold_url}. Empty = built-in default.', 'tgthold'),
			'method'        => 'textarea',
			'textarea_rows' => '10',
			'textarea_cols' => '70',
			'class'         => 'textAreaNotes',
			'default'       => tgthold_default_template_thold(),
		),
		'tgthold_template_device' => array(
			'friendly_name' => __('Device Template', 'tgthold'),
			'description'   => __('Template for device down/recovering events. Placeholders: {subject} {message} {device} {hostname} {host_id} {date} {site} {location} {status} {graph_url} {thold_url}. Empty = built-in default.', 'tgthold'),
			'method'        => 'textarea',
			'textarea_rows' => '8',
			'textarea_cols' => '70',
			'class'         => 'textAreaNotes',
			'default'       => tgthold_default_template_device(),
		),

		'tgthold_events_header' => array(
			'friendly_name' => __('Events', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_event_alert' => array(
			'friendly_name' => __('Threshold Alerts', 'tgthold'),
			'description'   => __('Notify on alert / baseline alert classes.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => 'on',
		),
		'tgthold_event_warn' => array(
			'friendly_name' => __('Threshold Warnings', 'tgthold'),
			'description'   => __('Notify on warning / alert2warn classes.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => 'on',
		),
		'tgthold_event_normal' => array(
			'friendly_name' => __('Threshold Restorals', 'tgthold'),
			'description'   => __('Notify when a threshold returns to normal (alert2normal / warn2normal / blnormal).', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => 'on',
		),
		'tgthold_event_device_down' => array(
			'friendly_name' => __('Device Down', 'tgthold'),
			'description'   => __('Notify when Thold reports a device as down.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => 'on',
		),
		'tgthold_event_device_up' => array(
			'friendly_name' => __('Device Recovering', 'tgthold'),
			'description'   => __('Notify when a device recovers from a down state.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => 'on',
		),
		'tgthold_skip_realert' => array(
			'friendly_name' => __('Skip Re-Alerts', 'tgthold'),
			'description'   => __('Do not send Telegram messages for Thold re-alert (repeat) events.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => '',
		),

		'tgthold_silent_events_header' => array(
			'friendly_name' => __('Per-Event Silent Mode', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_silent_event_alert' => array(
			'friendly_name' => __('Threshold Alerts — Sound', 'tgthold'),
			'description'   => __('Notification sound for alert / baseline alert events. "Always with sound" overrides the global silent schedule.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => tgthold_silent_event_options(),
			'default'       => 'default',
		),
		'tgthold_silent_event_warn' => array(
			'friendly_name' => __('Threshold Warnings — Sound', 'tgthold'),
			'description'   => __('Notification sound for warning events.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => tgthold_silent_event_options(),
			'default'       => 'default',
		),
		'tgthold_silent_event_normal' => array(
			'friendly_name' => __('Threshold Restorals — Sound', 'tgthold'),
			'description'   => __('Notification sound when a threshold returns to normal.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => tgthold_silent_event_options(),
			'default'       => 'default',
		),
		'tgthold_silent_event_device_down' => array(
			'friendly_name' => __('Device Down — Sound', 'tgthold'),
			'description'   => __('Notification sound for device down events.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => tgthold_silent_event_options(),
			'default'       => 'default',
		),
		'tgthold_silent_event_device_up' => array(
			'friendly_name' => __('Device Recovering — Sound', 'tgthold'),
			'description'   => __('Notification sound for device up / recovering events.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => tgthold_silent_event_options(),
			'default'       => 'default',
		),
		'tgthold_silent_event_realert' => array(
			'friendly_name' => __('Re-Alerts — Sound', 'tgthold'),
			'description'   => __('Notification sound for Thold re-alert (repeat) events.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => tgthold_silent_event_options(),
			'default'       => 'default',
		),

		'tgthold_proxy_header' => array(
			'friendly_name' => __('Proxy', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_proxy_type' => array(
			'friendly_name' => __('Proxy Type', 'tgthold'),
			'description'   => __('Outbound proxy for Telegram API requests. Required in networks where api.telegram.org is blocked.', 'tgthold'),
			'method'        => 'drop_array',
			'array'         => $proxy_types,
			'default'       => 'none',
		),
		'tgthold_proxy_host' => array(
			'friendly_name' => __('Proxy Host', 'tgthold'),
			'description'   => __('Hostname or IP of the proxy server.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 255,
			'size'          => '50',
			'default'       => '',
		),
		'tgthold_proxy_port' => array(
			'friendly_name' => __('Proxy Port', 'tgthold'),
			'description'   => __('Proxy TCP port (for example 3128, 1080, 8080).', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 5,
			'size'          => '8',
			'default'       => '',
		),
		'tgthold_proxy_user' => array(
			'friendly_name' => __('Proxy Username', 'tgthold'),
			'description'   => __('Optional proxy authentication username.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 128,
			'size'          => '40',
			'default'       => '',
		),
		'tgthold_proxy_pass_ui' => array(
			'friendly_name' => __('Proxy Password', 'tgthold'),
			'description'   => __('Optional proxy password. Leave empty to keep the current password. Never shown in page HTML.', 'tgthold'),
			'method'        => 'custom',
			'value'         => '', // filled by tgthold_settings_bottom
		),

		'tgthold_test_header' => array(
			'friendly_name' => __('Test', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_test_button' => array(
			'friendly_name' => __('Telegram Test', 'tgthold'),
			'description'   => __('Save settings first, then open Telegram Test and select the route to check.', 'tgthold'),
			'method'        => 'button',
			'value'         => __('Open Telegram Test', 'tgthold'),
			'on_click'      => 'tgtholdGotoTest()',
		),

		'tgthold_logging_header' => array(
			'friendly_name' => __('Logging', 'tgthold'),
			'method'        => 'spacer',
		),
		'tgthold_log_enabled' => array(
			'friendly_name' => __('Enable Plugin Log', 'tgthold'),
			'description'   => __('Store Telegram delivery and API events in the TgThold log (Console → Configuration → Telegram Log). Similar to the Thold Threshold Log.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => 'on',
		),
		'tgthold_log_cacti' => array(
			'friendly_name' => __('Also Write to Cacti Log', 'tgthold'),
			'description'   => __('Mirror TgThold log messages to cacti.log with facility TGTHOLD. Leave off to keep the main Cacti log clean.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => '',
		),
		'tgthold_log_success' => array(
			'friendly_name' => __('Log Successful Sends', 'tgthold'),
			'description'   => __('When enabled, successful deliveries are logged. When disabled, only failures, warnings, and retries are recorded.', 'tgthold'),
			'method'        => 'checkbox',
			'default'       => '',
		),
		'tgthold_log_storage' => array(
			'friendly_name' => __('Log Retention (days)', 'tgthold'),
			'description'   => __('Delete plugin log entries older than this many days. Cleanup runs from the poller.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 4,
			'size'          => '6',
			'default'       => '31',
		),
	);

	$settings['tgthold']['tgthold_routes_header'] = array(
		'friendly_name' => __('Notification Routes', 'tgthold'),
		'method'        => 'spacer',
	);
	foreach (tgthold_route_labels() as $key => $label) {
		$settings['tgthold']['tgthold_route_' . $key] = array(
			'friendly_name' => $label,
			'description'   => $key === 'realert'
				? __('Enter chat IDs or chat_id:topic_id pairs. Leave empty to use the original alert or warning route.', 'tgthold')
				: __('Enter chat IDs or chat_id:topic_id pairs. Leave empty to use the default Chat IDs.', 'tgthold'),
			'method'        => 'textbox',
			'max_length'    => 512,
			'size'          => '70',
			'filter'        => FILTER_CALLBACK,
			'options'       => array('options' => 'tgthold_validate_destinations'),
			'default'       => '',
		);
	}

	$settings['tgthold']['tgthold_commands_header'] = array(
		'friendly_name' => __('Telegram Commands', 'tgthold'),
		'method'        => 'spacer',
	);
	$settings['tgthold']['tgthold_commands_enabled'] = array(
		'friendly_name' => __('Enable Telegram Commands', 'tgthold'),
		'description'   => __('Poll Telegram for /down, /thold, and /device. Requires Enable Telegram Notifications and at least one authorized chat or topic.', 'tgthold'),
		'method'        => 'checkbox',
		'default'       => '',
	);
	$settings['tgthold']['tgthold_command_chats'] = array(
		'friendly_name' => __('Authorized Command Chats', 'tgthold'),
		'description'   => __('Enter numeric chat IDs or chat_id:topic_id pairs. Members of each listed chat or topic can request and see monitoring data.', 'tgthold'),
		'method'        => 'textbox',
		'max_length'    => 512,
		'size'          => '70',
		'filter'        => FILTER_CALLBACK,
		'options'       => array('options' => 'tgthold_validate_command_chats'),
		'default'       => '',
	);
	$settings['tgthold']['tgthold_command_allow_forwarding'] = array(
		'friendly_name' => __('Allow Copying and Forwarding', 'tgthold'),
		'description'   => __('Allow Telegram users to copy or forward new replies to /down and /thold, including graph images.', 'tgthold'),
		'method'        => 'checkbox',
		'default'       => '',
	);
}

function tgthold_route_labels() {
	return array(
		'alert'       => __('Threshold Alerts', 'tgthold'),
		'warn'        => __('Threshold Warnings', 'tgthold'),
		'normal'      => __('Threshold Restorals', 'tgthold'),
		'device_down' => __('Device Down', 'tgthold'),
		'device_up'   => __('Device Recovering', 'tgthold'),
		'realert'     => __('Repeat Alerts and Warnings', 'tgthold'),
	);
}

/**
 * Empty password inputs for bot token (never echo stored value).
 *
 * @param bool $token_set
 * @return string
 */
function tgthold_bot_token_field_html($token_set) {
	$status = $token_set
		? __('Status: configured (hidden)', 'tgthold')
		: __('Status: not set', 'tgthold');

	$html  = '<div style="margin-bottom:4px;"><em>' . html_escape($status) . '</em></div>';
	$html .= '<input type="password" autocomplete="new-password" class="ui-state-default ui-corner-all" ';
	$html .= 'id="tgthold_bot_token_new" name="tgthold_bot_token_new" size="70" maxlength="128" value="" ';
	$html .= 'placeholder="' . html_escape(__('New bot token', 'tgthold')) . '"><br>';
	$html .= '<input type="password" autocomplete="new-password" class="ui-state-default ui-corner-all" ';
	$html .= 'id="tgthold_bot_token_new_confirm" name="tgthold_bot_token_new_confirm" size="70" maxlength="128" value="" ';
	$html .= 'placeholder="' . html_escape(__('Confirm bot token', 'tgthold')) . '">';

	return $html;
}

/**
 * Empty password inputs for proxy password.
 *
 * @return string
 */
function tgthold_proxy_pass_field_html() {
	$set = (trim((string) read_config_option('tgthold_proxy_pass')) !== '');
	$status = $set
		? __('Status: configured (hidden)', 'tgthold')
		: __('Status: not set', 'tgthold');

	$html  = '<div style="margin-bottom:4px;"><em>' . html_escape($status) . '</em></div>';
	$html .= '<input type="password" autocomplete="new-password" class="ui-state-default ui-corner-all" ';
	$html .= 'id="tgthold_proxy_pass_new" name="tgthold_proxy_pass_new" size="40" maxlength="128" value="" ';
	$html .= 'placeholder="' . html_escape(__('New proxy password', 'tgthold')) . '"><br>';
	$html .= '<input type="password" autocomplete="new-password" class="ui-state-default ui-corner-all" ';
	$html .= 'id="tgthold_proxy_pass_new_confirm" name="tgthold_proxy_pass_new_confirm" size="40" maxlength="128" value="" ';
	$html .= 'placeholder="' . html_escape(__('Confirm proxy password', 'tgthold')) . '">';

	return $html;
}

function tgthold_draw_navigation_text($nav) {
	$nav['tgthold.php:'] = array(
		'title'   => __('Telegram Test', 'tgthold'),
		'mapping' => 'index.php:',
		'url'     => 'plugins/tgthold/tgthold.php',
		'level'   => '1'
	);

	$nav['tgthold.php:test'] = array(
		'title'   => __('Telegram Test', 'tgthold'),
		'mapping' => 'index.php:,tgthold.php:',
		'url'     => 'plugins/tgthold/tgthold.php',
		'level'   => '2'
	);

	$nav['tgthold.php:log'] = array(
		'title'   => __('Telegram Log', 'tgthold'),
		'mapping' => 'index.php:',
		'url'     => 'plugins/tgthold/tgthold.php?action=log',
		'level'   => '1'
	);

	return $nav;
}

function tgthold_settings_bottom() {
	global $config;

	if (!isset_request_var('tab') || get_nfilter_request_var('tab') != 'tgthold') {
		return;
	}

	$token_set = (trim((string) read_config_option('tgthold_bot_token')) !== '');
	$test_url = (isset($config['url_path']) ? $config['url_path'] : '/') . 'plugins/tgthold/tgthold.php';

	$token_html = tgthold_bot_token_field_html($token_set);
	$proxy_html = tgthold_proxy_pass_field_html();
	?>
	<script type="text/javascript">
	function tgtholdGotoTest() {
		window.location.href = <?php print json_encode($test_url); ?>;
	}
	$(function() {
		var $tokenCell = $('#row_tgthold_bot_token_ui td:last, #row_tgthold_bot_token_ui .formData').first();
		if ($tokenCell.length) {
			$tokenCell.html(<?php print json_encode($token_html); ?>);
		}
		var $proxyCell = $('#row_tgthold_proxy_pass_ui td:last, #row_tgthold_proxy_pass_ui .formData').first();
		if ($proxyCell.length) {
			$proxyCell.html(<?php print json_encode($proxy_html); ?>);
		}
	});
	</script>
	<?php
}

/**
 * Save secret fields after Settings form submit without echoing them to HTML.
 */
function tgthold_global_settings_update() {
	if (!isset_request_var('tab') || get_nfilter_request_var('tab') != 'tgthold') {
		return;
	}

	$token = isset_request_var('tgthold_bot_token_new') ? get_nfilter_request_var('tgthold_bot_token_new') : '';
	$token_confirm = isset_request_var('tgthold_bot_token_new_confirm') ? get_nfilter_request_var('tgthold_bot_token_new_confirm') : '';

	if ($token !== '' || $token_confirm !== '') {
		if ($token === '' || $token !== $token_confirm) {
			raise_message('tgthold_token_mismatch', __('Telegram bot token and confirmation do not match. Token was not changed.', 'tgthold'), MESSAGE_LEVEL_ERROR);
		} else {
			set_config_option('tgthold_bot_token', $token);
			raise_message('tgthold_token_saved', __('Telegram bot token updated.', 'tgthold'), MESSAGE_LEVEL_INFO);
		}
	}

	$pass = isset_request_var('tgthold_proxy_pass_new') ? get_nfilter_request_var('tgthold_proxy_pass_new') : '';
	$pass_confirm = isset_request_var('tgthold_proxy_pass_new_confirm') ? get_nfilter_request_var('tgthold_proxy_pass_new_confirm') : '';

	if ($pass !== '' || $pass_confirm !== '') {
		if ($pass === '' || $pass !== $pass_confirm) {
			raise_message('tgthold_proxy_mismatch', __('Proxy password and confirmation do not match. Password was not changed.', 'tgthold'), MESSAGE_LEVEL_ERROR);
		} else {
			set_config_option('tgthold_proxy_pass', $pass);
		}
	}
}
