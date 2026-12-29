# TgThold — Telegram notifications for Cacti Thold

**Version 1.0.7**

Plugin `tgthold` sends **Thold** events to Telegram: threshold alerts, warnings, and restorals, plus device down / recovering.

**Requirements:** Cacti **1.2.17+**, **Thold >= 1.2.1** (required dependency), PHP 7.2+ with **cURL**.

Hooks: `thold_action`, `thold_device_down`, `thold_device_recovering`.

## Features

- Declared dependency on **thold** (`requires` in INFO): install Thold first; Thold cannot be uninstalled while TgThold is installed
- Bot token and multiple chat or topic destinations, with routes per event type (token and proxy password are never shown in HTML)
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
- Background delivery queue with optional retries on transient Telegram/proxy errors (1–5 retries)
- Optional read-only Telegram commands for down devices and active thresholds with graph images
- Dedicated Telegram Log (DB) with enable/disable and retention; optional mirror to cacti.log
- Settings tab: **Telegram**

## Installation

1. Install and enable the **thold** plugin first (required).

2. Extract the release archive into Cacti plugins (directory name must be `tgthold`):

   ```bash
   tar -xzf tgthold-1.0.7.tar.gz -C /var/www/html/cacti/plugins/
   chown -R www-data:www-data /var/www/html/cacti/plugins/tgthold
   ```

   Or copy from a git checkout:

   ```bash
   cp -a tgthold /var/www/html/cacti/plugins/tgthold
   chown -R www-data:www-data /var/www/html/cacti/plugins/tgthold
   ```

3. **Console → Configuration → Plugin Management** → Install → Enable.

4. **Settings → Telegram**: set bot token, chat IDs, and optionally proxy, templates, and Public Cacti URL.

5. Open **Configuration → Telegram Test**, select a destination route and send a test message.

When upgrading an existing installation, replace the plugin files. TgThold creates any missing tables and registers the worker hook automatically when Cacti loads the plugin. Existing settings and log entries are preserved. **Clear Telegram Log** is a separate Cacti permission, granted to the configured primary administrator on upgrade.

## Notification routes

Each destination is a numeric chat ID or `@username`. To deliver to a Telegram forum topic, append `:topic_id` to the chat ID. Separate multiple destinations with commas, for example `-1001111111111, -1002222222222:42`.

Set **Chat IDs** as the default list, then fill in **Settings → Telegram → Notification Routes** for the events that need separate destinations.

| Route | Example |
|---|---|
| Threshold Alerts | `-1001111111111` for the on-call group |
| Threshold Warnings | `-1002222222222:42` for the monitoring topic |
| Threshold Restorals | `-1002222222222:42` for the same topic |
| Device Down / Recovering | Separate fields for each event |
| Repeat Alerts and Warnings | The original threshold route when left blank |

An event route replaces the default destination list, so include any default destinations that should also receive that event. Blank event routes inherit **Chat IDs**. Repeat notifications inherit their underlying alert or warning route when the repeat field is blank. Event switches and silent settings still apply. The test page shows the resolved destinations for the selected route.

## Telegram commands

In **Settings → Telegram → Telegram Commands**, turn on **Enable Telegram Commands** and enter numeric IDs under **Authorized Command Chats**. Use `chat_id:topic_id` for a specific Telegram topic. A chat ID without a topic authorizes messages without a topic. **Enable Telegram Notifications** must also be on. Command access is off by default and has its own list of permitted destinations.

| Command | Response |
|---|---|
| `/down` | Monitored devices with Cacti status Down. Each entry shows its configured hostname or IP address, the recorded outage start in the Cacti server's time zone, and elapsed downtime. Disabled and recovering devices are excluded. |
| `/thold` | Up to five active thresholds as regular notifications with the configured message template, latest saved value and a graph image. Further matches appear as a text list with IDs and values. |
| `/thold 123` | The current notification and graph for active threshold `123`. |
| `/device <name or IP>` | Device status, downtime, last poll estimate, latest recorded Thold sample when available, and triggered thresholds with their readings. Use `/device #123` when names match multiple devices. |

The last poll estimate comes from the device record that Cacti updates during polling. Device edits can also update that timestamp.

The threshold commands use the latest measurements available to Thold at the time of the request. They include triggered alerts, warnings and baseline alerts. Readings use Thold's number formatting. The default subject includes the relevant limit while the latest measurement is still out of bounds. Graphs use the plugin's graph theme and time-span settings. In groups, address the bot as `/down@BotUsername` or `/thold@BotUsername` when Telegram's privacy mode is enabled.

The Cacti poller starts a background task that makes outbound `getUpdates` requests through the configured Bot API endpoint and proxy. Cacti needs no public URL or incoming connection for these commands. Use a bot token dedicated to this plugin or one without another webhook or `getUpdates` consumer.

Replies go to the same authorized chat or topic as the command. Members of an authorized group can request and see monitoring data, independent of their Cacti account permissions. Use a private chat or a trusted operations group. Replies are protected by default. Enable **Allow Copying and Forwarding** under **Telegram Commands** to allow sharing new replies and their graphs.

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

## Delivery queue and API retry

The Thold hook adds one queue entry per chat and topic. TgThold starts a background PHP worker from the poller, using Cacti's **PHP Binary Path**. Poller runs also resume pending entries after transient failures or worker interruption. Deliveries keep their order within each chat and topic. Recipient, message and silent mode are recorded when the event is queued.

**Retry on API Errors** (off by default) retries only transient failures:

- Network / cURL timeouts and connection errors
- HTTP 429 and 5xx (including via proxy)
- Invalid JSON when the gateway returns 5xx

Not retried: invalid bot token, wrong chat ID, bot blocked, permission errors, bad HTML/Markdown in the message.

**API Retry Count** (1–5) is the number of retries after the first failed attempt. A `429` pauses further requests for the full `retry_after` period. The next worker run can resume once the delay has elapsed. Retries are recorded in the Telegram Log (and optionally in `cacti.log` if mirroring is enabled). A connection timeout can leave the delivery status uncertain. Retrying such a request can produce a duplicate if Telegram accepted the first attempt.

## Plugin log

TgThold keeps its own delivery log (similar to Thold’s Threshold Log), not a separate log file:

- **Console → Configuration → Telegram Log** — filter by status or event type. Clearing requires the **Clear Telegram Log** permission.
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

TgThold sends a long caption as a separate message and splits oversized text at UTF-8 character boundaries. Text that needs splitting is sent as plain text. If Telegram rejects a graph for a specific destination, TgThold can send text to that destination. Other chats keep their successful graph delivery.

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
