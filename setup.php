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
	api_plugin_register_realm('tgthold', 'tgthold.php', __('Test Telegram Notifications', 'tgthold'), true);

	return tgthold_ensure_setup();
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
 * Check that Cacti registered each required hook.
 *
 * @return bool true if all required hooks exist
 */
function tgthold_assert_hooks() {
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

	return $ok;
}

/** Seed settings that have no saved value. */
function tgthold_set_default_options() {
	require_once __DIR__ . '/include/settings.php';

	$silent_mode = read_config_option('tgthold_disable_notification') === 'on' ? 'always' : 'off';

	$defaults = array(
		'tgthold_api_base'          => 'https://api.telegram.org',
		'tgthold_parse_mode'        => 'HTML',
		'tgthold_timeout'           => '15',
		'tgthold_api_retry'         => '',
		'tgthold_api_retry_count'   => '2',
		'tgthold_proxy_type'        => 'none',
		'tgthold_silent_mode'           => $silent_mode,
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
}

function plugin_tgthold_uninstall() {
	db_execute('DROP TABLE IF EXISTS plugin_tgthold_log, plugin_tgthold_queue');
	db_execute_prepared('DELETE FROM settings WHERE name IN (?, ?, ?, ?, ?, ?)', array(
		'tgthold_schema_version', 'tgthold_delivery_paused_until', 'tgthold_updates_cursor',
		'tgthold_commands_enabled', 'tgthold_command_chats', 'tgthold_command_allow_forwarding',
	));

	return true;
}

function plugin_tgthold_check_config() {
	return tgthold_ensure_setup();
}

/** Cacti calls check_config and config_arrays, so upgrades also work with 1.2.17. */
function tgthold_ensure_setup() {
	static $checked = null;
	if ($checked !== null) {
		return $checked;
	}

	$version = plugin_tgthold_version()['version'];
	$checked = false;
	if ((string) read_config_option('tgthold_schema_version') === $version) {
		$checked = true;
	} else {
		$checked = plugin_tgthold_upgrade();
	}

	return $checked;
}

function plugin_tgthold_upgrade() {
	require_once __DIR__ . '/include/database.php';

	if ((int) db_fetch_cell("SELECT GET_LOCK(CONCAT('tgthold.setup.', MD5(DATABASE())), 5)") !== 1) {
		return false;
	}

	try {
		$version = plugin_tgthold_version()['version'];
		if ((string) read_config_option('tgthold_schema_version', true) === $version) {
			return true;
		}

		if (!tgthold_setup_database()) {
			cacti_log('Could not create TgThold database tables.', false, 'TGTHOLD');
			return false;
		}

		tgthold_set_default_options();
		tgthold_setup_hooks();
		if (api_plugin_is_enabled('tgthold')) {
			api_plugin_enable_hooks('tgthold');
		} else {
			api_plugin_disable_hooks('tgthold');
		}
		if (!tgthold_assert_hooks() || !tgthold_setup_log_realm()) {
			return false;
		}

		if (!db_execute_prepared('UPDATE plugin_config SET version = ? WHERE directory = ?', array($version, 'tgthold'))) {
			return false;
		}
		return db_execute_prepared('REPLACE INTO settings (name, value) VALUES (?, ?)', array('tgthold_schema_version', $version));
	} finally {
		db_fetch_cell("SELECT RELEASE_LOCK(CONCAT('tgthold.setup.', MD5(DATABASE())))");
	}
}

function tgthold_setup_log_realm() {
	$file = 'tgthold_clear_log.php';
	$realm = db_fetch_cell_prepared('SELECT id FROM plugin_realms WHERE plugin = ? AND file = ?', array('tgthold', $file));
	if ($realm) {
		return true;
	}

	// Grant the configured Cacti administrator access. The current visitor can
	// trigger a migration, so do not grant them the realm during registration.
	api_plugin_register_realm('tgthold', $file, __('Clear Telegram Log', 'tgthold'), false);
	$realm = db_fetch_cell_prepared('SELECT id FROM plugin_realms WHERE plugin = ? AND file = ?', array('tgthold', $file));
	if (!$realm) {
		return false;
	}

	$admin = db_fetch_cell_prepared('SELECT value FROM settings WHERE name = ?', array('admin_user'));
	$admin_id = $admin === false || $admin === null ? 1 : (int) $admin;
	if ($admin_id > 0) {
		return db_execute_prepared('INSERT IGNORE INTO user_auth_realm (user_id, realm_id) VALUES (?, ?)', array($admin_id, $realm + 100));
	}
	return true;
}

function plugin_tgthold_version() {
	$info = parse_ini_file(__DIR__ . '/INFO', true);

	return $info['info'];
}
