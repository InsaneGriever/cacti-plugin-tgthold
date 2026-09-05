# TgThold — Telegram notifications for Cacti Thold

**Version 1.0.4**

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
- Optional emoji prefix per event type (🔴/⚠️/🟢/🔁)
- Per-event silent mode (follow global / always silent / always with sound)
- Optional API retry on transient Telegram/proxy errors (1–5 retries)
- Dedicated Telegram Log (DB) with enable/disable and retention; optional mirror to cacti.log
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

The **Telegram Test** page shows a preview of both templates with sample data.

## Event emoji prefix

When **Event Emoji Prefix** is enabled (default), each message starts with:

| Event | Emoji |
|-------|-------|
| Threshold alert | 🔴 |
| Threshold warning | ⚠️ |
| Threshold restored | 🟢 |
| Re-alert | 🔁 |
| Device down | 🔴 |
| Device up / recovering | 🟢 |

Emojis are added automatically before your template text. Disable the option in Settings if you prefer plain messages.

## Per-event silent mode

Global **Silent Notifications** sets the default (off, always silent, or scheduled time window).

Under **Per-Event Silent Mode**, each event type can override that default:

| Setting | Effect |
|---------|--------|
| Follow global silent setting | Uses the global silent mode / schedule |
| Always silent (no sound) | Never plays a notification sound for this event |
| Always with sound | Always plays sound, even during the global silent window |

Example: set **Threshold Warnings** to *Always silent* and **Threshold Alerts** to *Always with sound* — warnings are quiet at night, critical alerts still notify audibly.

## API retry

**Retry on API Errors** (off by default) retries only transient failures:

- Network / cURL timeouts and connection errors
- HTTP 429, 500, 502, 503, 504 (including via proxy)
- Invalid JSON when the gateway returns 5xx

Not retried: invalid bot token, wrong chat ID, bot blocked, permission errors, bad HTML/Markdown in the message.

**API Retry Count** (1–5) is the number of retries after the first failed attempt. Retries are recorded in the Telegram Log (and optionally in `cacti.log` if mirroring is enabled).

## Plugin log

TgThold keeps its own delivery log (similar to Thold’s Threshold Log), not a separate log file:

- **Console → Configuration → Telegram Log** — filter by status / event type, clear log
- **Settings → Telegram → Logging**:
  - **Enable Plugin Log** — store events in the DB (default: on)
  - **Also Write to Cacti Log** — mirror to `cacti.log` with facility `TGTHOLD` (default: off)
  - **Log Successful Sends** — also record OK deliveries (default: off; failures/retries always when plugin log is on)
  - **Log Retention (days)** — old rows are pruned by the poller (default: 31)

Logged: sendMessage / sendPhoto results, graph render failures, photo→text fallback, API retries.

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

Delivery and API events go to **Telegram Log** (see Plugin log above). Optional mirror to the Cacti log uses facility `TGTHOLD`.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

## Author

InsaneGriever
