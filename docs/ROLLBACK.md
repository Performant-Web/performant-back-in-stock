# Rolling back Performant Back in Stock

This note is for the store owner or whoever runs the site. It says how to go back to an earlier zip, what the plugin leaves in the database, and what deactivating it stops. Each claim is checked against the code in `src/Lifecycle.php`, `src/Plugin.php` and `uninstall.php`.

## Going back to the previous zip

1. Keep the zip of the version you are leaving, so you can return to it.
2. In the Plugins screen, deactivate Performant Back in Stock. This unschedules its background jobs and stops the form from showing (see below).
3. Delete the plugin, or replace its folder with the previous version's folder.
4. Upload the previous zip (or copy its folder back) and activate it.

Deleting the plugin runs uninstall, which removes data (see "What uninstall removes"). To go back **without losing requests or settings**, deactivate and replace the folder, but do not delete the plugin. Do not use "Delete" unless you mean it.

Version 0.2 adds no table, no option of its own and no upgrade step. Its only change to stored data is one key, `fair_sending`, inside the `perfbis_settings` option. Version 0.1 does not read that key, so going back to 0.1 keeps every request and every setting it knows about.

## What the plugin stores

| Where | What | Kept by deactivation | Removed by uninstall |
| --- | --- | --- | --- |
| Table `{prefix}perfbis_signups` | Waiting requests: product, email address, time and consent version | Yes | Yes, unless "Keep data" is ticked |
| Option `perfbis_settings` | Sending switch, consent line, button label, fair sending | Yes | Yes, unless "Keep data" is ticked |
| Option `perfbis_db_version` | Table version | Yes | Yes, unless "Keep data" is ticked |
| Option `perfbis_secret` | Key that signs the form | Yes | Yes, unless "Keep data" is ticked |
| Option `perfbis_keep_data` | The "Keep data" choice | Yes | Yes, unless "Keep data" is ticked |
| Option `perfbis_consent_history` | Past consent lines, so an export can show the one a shopper saw | Yes | Yes, unless "Keep data" is ticked |
| Option `perfbis_log` | Event log: counts and reasons, no addresses; kept 30 days | Yes | Yes, unless "Keep data" is ticked |
| Option `woocommerce_perfbis_back_in_stock_settings` | The "Back in stock" email's subject, heading and text | Yes | Yes, unless "Keep data" is ticked |
| Option `perfbis_state` | Last run, last success, last failure, last error | Yes | Always |
| Transient `perfbis_hour` | Hourly count of form submissions | Expires on its own | Always |
| Scheduled actions in Action Scheduler, group `performant-back-in-stock`: `perfbis_send` and `perfbis_expire` | The sender and the daily expiry job | Removed by deactivation | Always |

Activation creates the table, the settings, the site key and the "Keep data" option where they are missing, and schedules the daily expiry job. The other rows are created when first needed. No other data is stored: no address is kept in a log, and no request carries an IP address or a user agent.

## What deactivating stops

- The form disappears from product pages, because the plugin no longer loads.
- The scheduled sender and expiry job are removed, so no message is sent and no old request is deleted while the plugin is off.
- Waiting requests stay in the table. They are not deleted by deactivation.

## What reactivating does

- Activation checks the table and options and schedules the daily expiry job again.
- Activation does **not** schedule the sender. A request that was due when the plugin was deactivated is sent only when the product is next restocked or when you press "Send now" on the Back in Stock screen. If the Back in Stock screen shows "Messages are waiting to be sent", press "Send now" for that product.

## What uninstall removes

Uninstall runs when you delete the plugin. On a multisite network it runs for every site.

- Always: the run state, the hourly counter, and the scheduled sender and expiry jobs, together with their rows and logs in Action Scheduler.
- Unless "Keep data" is ticked on that site: the requests table (so every address is gone), the settings, the site key, the consent history, the event log, the table version, the "Keep data" choice and the email's settings.

With "Keep data" ticked, the requests table and the settings stay in the database, so that a later install of the plugin can read them. The screen says so beside the box. Requests kept this way are still personal data: remove them with Tools → Erase Personal Data if a shopper asks, or delete the table yourself.

## Checking a rollback

- Back in Stock screen: the status header shows the state after the change.
- `wp performant-bis status` prints the same state from the command line.
- Tools → Export Personal Data finds one address's requests, if you need to check what is kept for a person.
