<?php

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	header('Allow: POST');
	http_response_code(405);
	exit;
}

// Cacti authenticates the request and validates the POST form's CSRF token.
require __DIR__ . '/../../include/auth.php';

if (!api_plugin_user_realm_auth('tgthold_clear_log.php')) {
	http_response_code(403);
	exit;
}

if (db_execute('TRUNCATE TABLE plugin_tgthold_log')) {
	raise_message('tgthold_log_cleared', __('Telegram log cleared.', 'tgthold'), MESSAGE_LEVEL_INFO);
} else {
	raise_message('tgthold_log_clear_failed', __('Could not clear the Telegram log.', 'tgthold'), MESSAGE_LEVEL_ERROR);
}

header('Location: tgthold.php?action=log', true, 303);
