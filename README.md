# TgThold — Telegram notifications for Cacti Thold

**Version 1.0.0**

Plugin `tgthold` sends **Thold** events to Telegram: threshold alerts, warnings, and restorals, plus device down / recovering.

**Requirements:** Cacti **1.2.17+**, **Thold >= 1.2.1** (required dependency), PHP 7.2+ with **cURL**.

Hooks: `thold_action`, `thold_device_down`, `thold_device_recovering`.

## Features

- Declared dependency on **thold** (`requires` in INFO): install Thold first; Thold cannot be uninstalled while TgThold is installed
- Bot token and multiple chat IDs (token and proxy password are never shown in HTML)
- Proxy: HTTP / HTTPS / SOCKS5 / SOCKS5h, with optional authentication
- Custom Telegram API base URL
- Editable message templates (threshold / device)
- Placeholders including `{graph_url}` and `{thold_url}` (Public Cacti URL setting)
- Optional graph PNG attach, Light / Dark / Auto theme, selectable timespan
- Per-event enable/disable, skip re-alerts
- HTML / MarkdownV2 / plain text parse modes
- Silent mode: always, or scheduled by time window and weekdays (server local time; overnight windows supported)
- Test page with template preview (Console → Configuration → Telegram Test)
- Settings tab: **Telegram**

## Installation

1. Install and enable the **thold** plugin first (required).

2. Extract the release archive into Cacti plugins (directory name must be `tgthold`):

   ```bash
   tar -xzf tgthold-1.0.0.tar.gz -C /var/www/html/cacti/plugins/
   chown -R www-data:www-data /var/www/html/cacti/plugins/tgthold
   ```

   Or copy from a git checkout:

   ```bash
   cp -a tgthold /var/www/html/cacti/plugins/tgthold
   chown -R www-data:www-data /var/www/html/cacti/plugins/tgthold
   ```

3. **Console → Configuration → Plugin Management** → Install → Enable.

4. **Settings → Telegram**: set bot token, chat IDs, and optionally proxy, templates, and Public Cacti URL.

5. Test: **Configuration → Telegram Test**, or the button on the Settings tab.

## Bot token

Password fields on the form are always empty. Leaving them blank keeps the current token. Enter a new token twice to confirm. The token is never displayed in HTML or on the test page.

Stored in the Cacti `settings` table as `tgthold_bot_token` (not in plugin files). Uninstall does not remove settings.

## Message templates

Two textareas in Settings: Threshold Template and Device Template.

**Threshold placeholders:** `{subject}` `{class}` `{class_label}` `{device}` `{hostname}` `{host_id}` `{threshold}` `{data_source}` `{current}` `{realert}` `{date}` `{site}` `{location}` `{graph_url}` `{thold_url}`

**Device placeholders:** `{subject}` `{message}` `{device}` `{hostname}` `{host_id}` `{date}` `{site}` `{location}` `{status}` `{graph_url}` `{thold_url}`

Placeholder values are escaped for the selected Parse Mode; HTML/Markdown markup in the template itself is kept. For clickable links, **HTML** parse mode works well:

```text
<a href="{graph_url}">Open graph</a>
<a href="{thold_url}">Open threshold</a>
```

Set **Public Cacti URL** (or Cacti Reports `base_url`); otherwise links may be empty when messages are sent from the poller.

Telegram HTML does **not** support colored text (only bold, italic, underline, strikethrough, code, links, spoiler, blockquote).

The **Telegram Test** page shows a preview of both templates with sample data.

## Silent schedule

Mode **Silent only during time window**: From / Until plus weekdays (Mon–Sun). On unchecked weekdays, messages always use sound. Overnight windows (e.g. 22:00–07:00) are supported.

## Graphs

Enable **Attach Graph Images**, then:

| Setting | Values |
|---------|--------|
| Graph Theme | Light (`modern`) / Dark (`dark`) / Auto |
| Graph Timespan | **From Threshold**, or any Cacti preset (Last Hour, Last Day, Last Week, …) |

## Proxy

| Type | When to use |
|------|-------------|
| HTTP / HTTPS | Standard HTTP(S) proxy |
| SOCKS5 | SOCKS5 proxy |
| SOCKS5 (remote DNS) | DNS resolved by the proxy (`socks5h`) |

Host and port are required when a proxy is enabled. Username/password are optional.

## Logs

Messages are written to the Cacti log with facility `TGTHOLD`.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Author

InsaneGriever
