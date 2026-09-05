<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

include_once(dirname(__FILE__) . '/telegram.php');
include_once(dirname(__FILE__) . '/log.php');

/**
 * Map thold_action class to an event category.
 *
 * @param string $class
 * @return string alert|warn|normal|other
 */
function tgthold_class_category($class) {
	switch ($class) {
		case 'alert':
		case 'blalert':
		case 'alert2warn':
			return 'alert';
		case 'warn':
			return 'warn';
		case 'alert2normal':
		case 'warn2normal':
		case 'blnormal':
			return 'normal';
		default:
			return 'other';
	}
}

/**
 * Human label for thold class.
 *
 * @param string $class
 * @return string
 */
function tgthold_class_label($class) {
	$labels = array(
		'alert'        => 'ALERT',
		'warn'         => 'WARNING',
		'alert2warn'   => 'ALERT→WARNING',
		'alert2normal' => 'RESTORED',
		'warn2normal'  => 'RESTORED',
		'blalert'      => 'BASELINE ALERT',
		'blnormal'     => 'BASELINE RESTORED',
	);

	return isset($labels[$class]) ? $labels[$class] : strtoupper((string) $class);
}

/**
 * Whether this thold class should be sent given current settings.
 *
 * @param string $class
 * @param array  $cfg
 * @return bool
 */
function tgthold_should_send_class($class, $cfg) {
	$cat = tgthold_class_category($class);

	if ($cat === 'alert') {
		return !empty($cfg['event_alert']);
	}
	if ($cat === 'warn') {
		return !empty($cfg['event_warn']);
	}
	if ($cat === 'normal') {
		return !empty($cfg['event_normal']);
	}

	return (!empty($cfg['event_alert']) || !empty($cfg['event_warn']) || !empty($cfg['event_normal']));
}

/**
 * Build template variables and graph meta from thold_action payload.
 *
 * @param array $save
 * @return array{vars:array, local_graph_id:int, timespan:int}
 */
function tgthold_build_thold_vars($save) {
	$class      = isset($save['class']) ? $save['class'] : '';
	$subject    = isset($save['subject']) ? $save['subject'] : '';
	$thold_data = isset($save['thold_data']) && is_array($save['thold_data']) ? $save['thold_data'] : array();
	$host       = isset($save['host_data']) && is_array($save['host_data']) ? $save['host_data'] : array();

	$threshold = '';
	if (!empty($thold_data['name_cache'])) {
		$threshold = $thold_data['name_cache'];
	} elseif (!empty($thold_data['name'])) {
		$threshold = $thold_data['name'];
	}

	if ($subject === '') {
		$subject = '[' . tgthold_class_label($class) . '] ' . $threshold;
	}

	$device = !empty($host['description']) ? $host['description'] : '';
	$hostname = !empty($host['hostname']) ? $host['hostname'] : '';

	$vars = array(
		'subject'     => $subject,
		'class'       => $class,
		'class_label' => tgthold_class_label($class),
		'device'      => $device,
		'hostname'    => $hostname,
		'host_id'     => !empty($host['id']) ? (string) $host['id'] : '',
		'threshold'   => $threshold,
		'data_source' => isset($thold_data['data_source_name']) ? (string) $thold_data['data_source_name'] : '',
		'current'     => (isset($thold_data['lastread']) && $thold_data['lastread'] !== null) ? (string) $thold_data['lastread'] : '',
		'realert'     => !empty($save['repeat_alert']) ? 'yes' : 'no',
		'date'        => date('Y-m-d H:i:s'),
		'site'        => !empty($host['site']) ? (string) $host['site'] : (isset($host['site_id']) ? (string) $host['site_id'] : ''),
		'location'    => !empty($host['location']) ? (string) $host['location'] : '',
		'message'     => '',
		'status'      => tgthold_class_label($class),
		'graph_url'   => '',
		'thold_url'   => '',
	);

	$local_graph_id = !empty($thold_data['local_graph_id']) ? (int) $thold_data['local_graph_id'] : 0;
	$thold_id = !empty($thold_data['id']) ? (int) $thold_data['id'] : 0;
	$timespan = !empty($thold_data['graph_timespan']) ? (int) $thold_data['graph_timespan'] : 7;

	$vars['graph_url'] = tgthold_graph_url($local_graph_id);
	$vars['thold_url'] = tgthold_thold_url($thold_id);

	return array(
		'vars'            => $vars,
		'local_graph_id'  => $local_graph_id,
		'timespan'        => $timespan,
	);
}

/**
 * Build template variables for device events.
 *
 * @param array  $data
 * @param string $status DOWN|RECOVERING
 * @return array
 */
function tgthold_build_device_vars($data, $status) {
	$subject = isset($data['subject']) ? $data['subject'] : ('Device ' . $status);
	$message = isset($data['message']) ? strip_tags(str_replace(array('<br>', '<br/>', '<br />'), "\n", $data['message'])) : '';

	$device = '';
	$hostname = '';
	$host_id = '';
	$site = '';
	$location = '';

	if (isset($data['device']) && is_array($data['device'])) {
		$d = $data['device'];
		$device   = !empty($d['description']) ? $d['description'] : '';
		$hostname = !empty($d['hostname']) ? $d['hostname'] : '';
		$host_id  = !empty($d['id']) ? (string) $d['id'] : '';
		$site     = !empty($d['site']) ? (string) $d['site'] : '';
		$location = !empty($d['location']) ? (string) $d['location'] : '';
	}

	return array(
		'subject'     => $subject,
		'message'     => $message,
		'device'      => $device,
		'hostname'    => $hostname,
		'host_id'     => $host_id,
		'date'        => date('Y-m-d H:i:s'),
		'site'        => $site,
		'location'    => $location,
		'status'      => $status,
		'class'       => '',
		'class_label' => $status,
		'threshold'   => '',
		'data_source' => '',
		'current'     => '',
		'realert'     => '',
		'graph_url'   => '',
		'thold_url'   => '',
	);
}

/**
 * Send a rendered notification (message or photo).
 *
 * @param string $text
 * @param int    $local_graph_id
 * @param int    $timespan
 * @param array  $cfg
 * @param string|null $event_key alert|warn|normal|device_down|device_up|realert
 */
function tgthold_dispatch($text, $local_graph_id, $timespan, $cfg, $event_key = null, $log_meta = array()) {
	$send_cfg = ($event_key !== null) ? tgthold_cfg_for_event($cfg, $event_key) : $cfg;
	$event_type = ($event_key !== null) ? $event_key : (isset($log_meta['event_type']) ? $log_meta['event_type'] : '');

	$sent_photo = false;
	if (!empty($send_cfg['send_graphs']) && $local_graph_id > 0) {
		$png = tgthold_render_graph_png($local_graph_id, $timespan, $send_cfg);
		if ($png === false) {
			tgthold_log(
				'Graph render failed for local_graph_id=' . (int) $local_graph_id . '; sending text only',
				'warn',
				array_merge($log_meta, array('event_type' => $event_type, 'method' => 'render_graph'))
			);
		} else {
			$resp = tgthold_send_photo($png, $text, $send_cfg);
			@unlink($png);
			$sent_photo = ($resp['sent'] > 0);
			if ($sent_photo) {
				tgthold_log_send_result('sendPhoto', $resp, $event_type, $log_meta);
			} else {
				tgthold_log(
					'sendPhoto failed, falling back to text: ' . implode('; ', $resp['errors']),
					'warn',
					array_merge($log_meta, array('event_type' => $event_type, 'method' => 'sendPhoto'))
				);
			}
		}
	}

	if (!$sent_photo) {
		$resp = tgthold_send_message($text, $send_cfg);
		tgthold_log_send_result('sendMessage', $resp, $event_type, $log_meta);
	}
}

/**
 * Hook: threshold alert/warning/restoral from Thold.
 *
 * @param array $save
 * @return array
 */
function tgthold_thold_action($save) {
	$cfg = tgthold_get_config();

	if (!tgthold_is_ready($cfg)) {
		return $save;
	}

	if (!is_array($save) || empty($save['class'])) {
		return $save;
	}

	if (!empty($cfg['skip_realert']) && !empty($save['repeat_alert'])) {
		return $save;
	}

	if (!tgthold_should_send_class($save['class'], $cfg)) {
		return $save;
	}

	$built = tgthold_build_thold_vars($save);
	$emoji = tgthold_thold_event_emoji($save['class'], !empty($save['repeat_alert']));
	$silent_key = tgthold_thold_silent_event_key($save['class'], !empty($save['repeat_alert']));
	$text  = tgthold_format_notification($cfg['template_thold'], $built['vars'], $cfg, $emoji);
	$log_meta = array(
		'host_id' => isset($built['vars']['host_id']) ? (int) $built['vars']['host_id'] : 0,
		'device'  => isset($built['vars']['device']) ? $built['vars']['device'] : '',
	);
	tgthold_dispatch($text, $built['local_graph_id'], $built['timespan'], $cfg, $silent_key, $log_meta);

	return $save;
}

/**
 * Hook: device down from Thold.
 *
 * @param array $data
 * @return array
 */
function tgthold_device_down($data) {
	$cfg = tgthold_get_config();

	if (!tgthold_is_ready($cfg) || empty($cfg['event_device_down'])) {
		return $data;
	}

	$vars = tgthold_build_device_vars($data, 'DOWN');
	$text = tgthold_format_notification($cfg['template_device'], $vars, $cfg, tgthold_device_event_emoji('DOWN'));
	$log_meta = array(
		'host_id' => isset($vars['host_id']) ? (int) $vars['host_id'] : 0,
		'device'  => isset($vars['device']) ? $vars['device'] : '',
	);
	tgthold_dispatch($text, 0, 7, $cfg, 'device_down', $log_meta);

	return $data;
}

/**
 * Hook: device recovering from Thold.
 *
 * @param array $data
 * @return array
 */
function tgthold_device_recovering($data) {
	$cfg = tgthold_get_config();

	if (!tgthold_is_ready($cfg) || empty($cfg['event_device_up'])) {
		return $data;
	}

	$vars = tgthold_build_device_vars($data, 'RECOVERING');
	$text = tgthold_format_notification($cfg['template_device'], $vars, $cfg, tgthold_device_event_emoji('RECOVERING'));
	$log_meta = array(
		'host_id' => isset($vars['host_id']) ? (int) $vars['host_id'] : 0,
		'device'  => isset($vars['device']) ? $vars['device'] : '',
	);
	tgthold_dispatch($text, 0, 7, $cfg, 'device_up', $log_meta);

	return $data;
}
