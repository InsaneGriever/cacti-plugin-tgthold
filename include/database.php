<?php
/*
 +-------------------------------------------------------------------------+
 | Copyright (C) 2026 InsaneGriever                      |
 +-------------------------------------------------------------------------+
*/

/**
 * Create plugin tables (install / upgrade).
 */
function tgthold_setup_database() {
	$data = array();
	$data['columns'][] = array('name' => 'id', 'type' => 'int(11)', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true);
	$data['columns'][] = array('name' => 'time', 'type' => 'int(11)', 'unsigned' => true, 'NULL' => false, 'default' => '0');
	$data['columns'][] = array('name' => 'event_type', 'type' => 'varchar(32)', 'NULL' => false, 'default' => '');
	$data['columns'][] = array('name' => 'status', 'type' => 'varchar(16)', 'NULL' => false, 'default' => '');
	$data['columns'][] = array('name' => 'host_id', 'type' => 'int(11)', 'unsigned' => true, 'NULL' => false, 'default' => '0');
	$data['columns'][] = array('name' => 'device', 'type' => 'varchar(255)', 'NULL' => false, 'default' => '');
	$data['columns'][] = array('name' => 'method', 'type' => 'varchar(32)', 'NULL' => false, 'default' => '');
	$data['columns'][] = array('name' => 'chat_id', 'type' => 'varchar(64)', 'NULL' => false, 'default' => '');
	$data['columns'][] = array('name' => 'description', 'type' => 'varchar(512)', 'NULL' => false, 'default' => '');
	$data['columns'][] = array('name' => 'http_code', 'type' => 'int(11)', 'NULL' => false, 'default' => '0');

	$data['primary'] = 'id';
	$data['keys'][]  = array('name' => 'time', 'columns' => 'time');
	$data['keys'][]  = array('name' => 'event_type', 'columns' => 'event_type');
	$data['keys'][]  = array('name' => 'status', 'columns' => 'status');
	$data['keys'][]  = array('name' => 'host_id', 'columns' => 'host_id');
	$data['type']    = 'InnoDB';
	$data['comment'] = 'TgThold Telegram delivery / API log';

	api_plugin_db_table_create('tgthold', 'plugin_tgthold_log', $data);

	$data = array(
		'columns' => array(
			array('name' => 'id', 'type' => 'bigint', 'unsigned' => true, 'NULL' => false, 'auto_increment' => true),
			array('name' => 'available_at', 'type' => 'bigint', 'unsigned' => true, 'NULL' => false),
			array('name' => 'chat_id', 'type' => 'varchar(64)', 'NULL' => false),
			array('name' => 'thread_id', 'type' => 'int', 'unsigned' => true, 'NULL' => false),
			array('name' => 'attempts', 'type' => 'tinyint', 'unsigned' => true, 'NULL' => false, 'default' => '0'),
			array('name' => 'graph_pending', 'type' => 'tinyint', 'unsigned' => true, 'NULL' => false),
			array('name' => 'part_index', 'type' => 'int', 'unsigned' => true, 'NULL' => false, 'default' => '0'),
			array('name' => 'payload', 'type' => 'mediumtext', 'NULL' => false),
		),
		'primary' => 'id',
		'keys' => array(
			array('name' => 'available_at', 'columns' => array('available_at', 'id')),
			array('name' => 'destination', 'columns' => array('chat_id', 'thread_id', 'id')),
		),
		'type' => 'InnoDB',
		'comment' => 'TgThold pending Telegram deliveries',
	);
	api_plugin_db_table_create('tgthold', 'plugin_tgthold_queue', $data);

	return (int) db_fetch_cell("SELECT COUNT(*) FROM information_schema.TABLES
		WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('plugin_tgthold_log', 'plugin_tgthold_queue')") === 2;
}

/**
 * Delete old plugin log rows by retention setting.
 */
function tgthold_cleanup_log() {
	$days = (int) read_config_option('tgthold_log_storage');
	if ($days < 1) {
		$days = 31;
		set_config_option('tgthold_log_storage', '31');
	}

	$cutoff = time() - (86400 * $days);

	db_execute_prepared(
		'DELETE FROM plugin_tgthold_log WHERE time < ?',
		array($cutoff)
	);
}

/**
 * poller_bottom: prune log periodically.
 */
function tgthold_poller_bottom() {
	static $last_command_start = 0;
	static $cleaned = false;

	require_once __DIR__ . '/../setup.php';
	if (tgthold_ensure_setup()) {
		require_once __DIR__ . '/../lib/queue.php';
		tgthold_start_worker();
		if (PHP_SAPI === 'cli' && time() > $last_command_start && read_config_option('tgthold_enabled') === 'on'
			&& tgthold_command_chats() && tgthold_has_bot_token()) {
			$last_command_start = time();
			tgthold_start_background('commands');
		}
		if (!$cleaned) {
			$cleaned = true;
			tgthold_cleanup_log();
		}
	}
}
