<?php

/**
 * Parse a comma-, whitespace- or semicolon-separated list of chat[:topic] pairs.
 * A bad entry invalidates the list so a mistyped route cannot fall back to another chat.
 */
function tgthold_parse_destinations($value) {
	$destinations = array();
	foreach (preg_split('/[\s,;]+/', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
		if (!preg_match('/\A(-?[1-9][0-9]{0,15}|@[a-zA-Z0-9_]{1,32})(?::([1-9][0-9]{0,9}))?\z/', $entry, $matches)) {
			return false;
		}
		$thread = isset($matches[2]) ? $matches[2] : '0';
		if ((float) $thread > 2147483647) {
			return false;
		}
		$chat = $matches[1][0] === '@' ? strtolower($matches[1]) : $matches[1];
		$destinations[$chat . ':' . $thread] = array('chat_id' => $chat, 'thread_id' => (int) $thread);
	}
	return array_values($destinations);
}

/** Cacti validates textbox values with filter_var() before saving. */
function tgthold_validate_destinations($value) {
	return tgthold_parse_destinations($value) === false ? false : trim($value);
}

/** Use stable numeric Telegram IDs for access to monitoring data. */
function tgthold_parse_command_chats($value) {
	$destinations = tgthold_parse_destinations($value);
	if ($destinations === false) {
		return false;
	}
	foreach ($destinations as $destination) {
		if ($destination['chat_id'][0] === '@') {
			return false;
		}
	}
	return $destinations;
}

function tgthold_validate_command_chats($value) {
	return tgthold_parse_command_chats($value) === false ? false : trim($value);
}

function tgthold_command_chats($refresh = false) {
	if (read_config_option('tgthold_commands_enabled', $refresh) !== 'on') {
		return array();
	}
	return tgthold_parse_command_chats(read_config_option('tgthold_command_chats', $refresh)) ?: array();
}

function tgthold_command_chat_allowed($chats, $chat_id, $thread_id) {
	foreach ($chats as $chat) {
		if ($chat['chat_id'] === (string) $chat_id && $chat['thread_id'] === (int) $thread_id) {
			return true;
		}
	}
	return false;
}

function tgthold_event_destinations($cfg, $event, $category = null) {
	if (array_key_exists($event, $cfg['routes'])) {
		return $cfg['routes'][$event];
	}
	if ($event === 'realert' && $category !== null && array_key_exists($category, $cfg['routes'])) {
		return $cfg['routes'][$category];
	}
	return $cfg['destinations'];
}
