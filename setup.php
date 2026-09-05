<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 |                                                                         |
 | This program is free software; you can redistribute it and/or           |
 | modify it under the terms of the GNU General Public License             |
 | as published by the Free Software Foundation; either version 2          |
 | of the License, or (at your option) any later version.                  |
 |                                                                         |
 | This program is distributed in the hope that it will be useful,         |
 | but WITHOUT ANY WARRANTY; without even the implied warranty of          |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the           |
 | GNU General Public License for more details.                            |
 +-------------------------------------------------------------------------+
*/

function plugin_tgthold_install() {
	// Must call api_plugin_register_* from a function whose name matches
	// /(install|upgrade|setup)/i — Cacti 1.2.x rejects other entry points.
	include_once(dirname(__FILE__) . '/include/database.php');

	tgthold_setup_hooks();
	tgthold_setup_database();

	api_plugin_register_realm('tgthold', 'tgthold.php', __('Test Telegram Notifications', 'tgthold'), 1);

	tgthold_set_default_options();

	// Ensure hooks were actually written (empty hooks = no Settings tab / menu)
	tgthold_assert_hooks();

	return true;
}

/**
 * Register all plugin hooks (install + upgrade).
 *
 * Name must contain "setup" (or install/upgrade): api_plugin_valid_entrypoint()
 * inspects debug_backtrace()[2] and rejects other callers.
 */
function tgthold_setup_hooks() {
	api_plugin_register_hook('tgthold', 'config_settings', 'tgthold_config_settings', 'include/settings.php');
	api_plugin_register_hook('tgthold', 'config_arrays', 'tgthold_config_arrays', 'include/settings.php');
	api_plugin_register_hook('tgthold', 'draw_navigation_text', 'tgthold_draw_navigation_text', 'include/settings.php');
	api_plugin_register_hook('tgthold', 'settings_bottom', 'tgthold_settings_bottom', 'include/settings.php');
	api_plugin_register_hook('tgthold', 'global_settings_update', 'tgthold_global_settings_update', 'include/settings.php');

	api_plugin_register_hook('tgthold', 'thold_action', 'tgthold_thold_action', 'lib/notify.php');
	api_plugin_register_hook('tgthold', 'thold_device_down', 'tgthold_device_down', 'lib/notify.php');
	api_plugin_register_hook('tgthold', 'thold_device_recovering', 'tgthold_device_recovering', 'lib/notify.php');
	api_plugin_register_hook('tgthold', 'poller_bottom', 'tgthold_poller_bottom', 'include/database.php');
}

/**
 * Required hooks for UI + Thold integration.
 *
 * @return string[]
 */
function tgthold_required_hooks() {
	return array(
		'config_settings',
		'config_arrays',
		'draw_navigation_text',
		'settings_bottom',
		'global_settings_update',
		'thold_action',
		'thold_device_down',
		'thold_device_recovering',
		'poller_bottom',
	);
}

/**
 * Re-register missing hooks; enable them when the plugin is enabled.
 *
 * @return bool true if all required hooks exist
 */
function tgthold_assert_hooks() {
	tgthold_setup_hooks();

	$ok = true;
	foreach (tgthold_required_hooks() as $hook) {
		$exists = db_fetch_cell_prepared(
			'SELECT COUNT(*) FROM plugin_hooks WHERE name = ? AND hook = ?',
			array('tgthold', $hook)
		);
		if (!$exists) {
			$ok = false;
			include_once(dirname(__FILE__) . '/lib/log.php');
			tgthold_log('WARNING: TgThold hook missing after register: ' . $hook, 'warn', array('event_type' => 'install'), true);
		}
	}

	if (function_exists('api_plugin_is_enabled') && api_plugin_is_enabled('tgthold') && function_exists('api_plugin_enable_hooks')) {
		api_plugin_enable_hooks('tgthold');
	}

	return $ok;
}

/**
 * Seed settings that should be on by default after install.
 * Runs once; does not re-enable options the admin later turned off.
 */
function tgthold_set_default_options() {
	$marker = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array('tgthold_defaults_applied'));
	if ($marker !== false && $marker !== null && $marker !== '') {
		return;
	}

	include_once(dirname(__FILE__) . '/include/settings.php');

	$defaults = array(
		'tgthold_api_base'          => 'https://api.telegram.org',
		'tgthold_parse_mode'        => 'HTML',
		'tgthold_timeout'           => '15',
		'tgthold_api_retry'         => '',
		'tgthold_api_retry_count'   => '2',
		'tgthold_proxy_type'        => 'none',
		'tgthold_silent_mode'           => 'off',
		'tgthold_silent_start'          => '22:00',
		'tgthold_silent_end'            => '07:00',
		'tgthold_silent_day_1'          => 'on',
		'tgthold_silent_day_2'          => 'on',
		'tgthold_silent_day_3'          => 'on',
		'tgthold_silent_day_4'          => 'on',
		'tgthold_silent_day_5'          => 'on',
		'tgthold_silent_day_6'          => 'on',
		'tgthold_silent_day_7'          => 'on',
		'tgthold_graph_theme'           => 'light',
		'tgthold_graph_timespan'        => '0',
		'tgthold_template_thold'        => tgthold_default_template_thold(),
		'tgthold_template_device'       => tgthold_default_template_device(),
		'tgthold_use_emoji'             => 'on',
		'tgthold_event_alert'       => 'on',
		'tgthold_event_warn'        => 'on',
		'tgthold_event_normal'      => 'on',
		'tgthold_event_device_down' => 'on',
		'tgthold_event_device_up'   => 'on',
		'tgthold_silent_event_alert'       => 'default',
		'tgthold_silent_event_warn'        => 'default',
		'tgthold_silent_event_normal'      => 'default',
		'tgthold_silent_event_device_down' => 'default',
		'tgthold_silent_event_device_up'   => 'default',
		'tgthold_silent_event_realert'     => 'default',
		'tgthold_log_enabled'       => 'on',
		'tgthold_log_cacti'         => '',
		'tgthold_log_success'       => '',
		'tgthold_log_storage'       => '31',
	);

	foreach ($defaults as $name => $value) {
		$current = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array($name));
		if ($current === false || $current === null) {
			set_config_option($name, $value);
		}
	}

	set_config_option('tgthold_defaults_applied', '1');
}

function plugin_tgthold_uninstall() {
	db_execute('DROP TABLE IF EXISTS plugin_tgthold_log');

	return true;
}

function plugin_tgthold_check_config() {
	tgthold_assert_hooks();

	return true;
}

function plugin_tgthold_upgrade() {
	include_once(dirname(__FILE__) . '/include/settings.php');
	include_once(dirname(__FILE__) . '/include/database.php');

	tgthold_setup_hooks();
	tgthold_setup_database();
	tgthold_set_default_options();

	// New options introduced after 1.0.0
	$extras = array(
		'tgthold_silent_mode'     => 'off',
		'tgthold_silent_start'    => '22:00',
		'tgthold_silent_end'      => '07:00',
		'tgthold_silent_day_1'    => 'on',
		'tgthold_silent_day_2'    => 'on',
		'tgthold_silent_day_3'    => 'on',
		'tgthold_silent_day_4'    => 'on',
		'tgthold_silent_day_5'    => 'on',
		'tgthold_silent_day_6'    => 'on',
		'tgthold_silent_day_7'    => 'on',
		'tgthold_graph_theme'     => 'light',
		'tgthold_graph_timespan'  => '0',
		'tgthold_template_thold'  => tgthold_default_template_thold(),
		'tgthold_template_device' => tgthold_default_template_device(),
		'tgthold_use_emoji'       => 'on',
		'tgthold_silent_event_alert'       => 'default',
		'tgthold_silent_event_warn'        => 'default',
		'tgthold_silent_event_normal'      => 'default',
		'tgthold_silent_event_device_down' => 'default',
		'tgthold_silent_event_device_up'   => 'default',
		'tgthold_silent_event_realert'     => 'default',
		'tgthold_api_retry'         => '',
		'tgthold_api_retry_count'   => '2',
		'tgthold_log_enabled'       => 'on',
		'tgthold_log_cacti'         => '',
		'tgthold_log_success'       => '',
		'tgthold_log_storage'       => '31',
	);

	foreach ($extras as $name => $value) {
		$current = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array($name));
		if ($current === false || $current === null) {
			set_config_option($name, $value);
		}
	}

	// Migrate legacy silent checkbox → mode
	$mode = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array('tgthold_silent_mode'));
	if ($mode === false || $mode === null || $mode === '') {
		if (read_config_option('tgthold_disable_notification') == 'on') {
			set_config_option('tgthold_silent_mode', 'always');
		} else {
			set_config_option('tgthold_silent_mode', 'off');
		}
	}

	return true;
}

function plugin_tgthold_version() {
	global $config;

	$info = parse_ini_file($config['base_path'] . '/plugins/tgthold/INFO', true);

	return $info['info'];
}
