=== Performant Back in Stock ===
Contributors: performantweb
Tags: back in stock, stock notification, out of stock, waitlist, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Requires Plugins: woocommerce
WC requires at least: 11.2
WC tested up to: 11.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A shopper leaves an email on a sold-out product and gets one message when it is back. The address is deleted when the message is sent.

== Description ==

Performant Back in Stock is in development and not yet released.

On a sold-out product, a shopper leaves an email address in a form under the stock line. In a block theme, the form also shows on the single-product page, in the add-to-cart block.

* On a grouped product, a form under the group's table for each sold-out item.
* Other product types, such as subscriptions and bundles, through a filter (see the FAQ).
* "Send only as many as units in stock" (off by default): when a product returns, only as many waiting shoppers are emailed as units in stock, oldest requests first; the rest wait for the next return.
* The products table can be filtered by stock state: sold out, in stock with requests waiting, or in stock with fewer units than requests.
* An "Expected back" line per product and variation, written in the product editor's Inventory tab and shown above the form while the product is sold out. The plugin adds no date or text of its own.

== Frequently Asked Questions ==

= Does it work with subscription or bundle products? =

Only for product types on the list `perfbis_product_types`. Simple products and the variations of variable products are on it by default. Variable, grouped and external types can't be added: a variable product's request goes to the chosen variation, and grouped products have a form for each sold-out child. To add another type, add it with a filter, for example in a small plugin or a child theme:

`add_filter( 'perfbis_product_types', fn( $t ) => array_merge( $t, array( 'subscription' ) ) );`

A type whose stock changes do not fire WooCommerce's stock-status hooks is not sent automatically when it returns; for such a product, use "Send now" on the Back in Stock screen.

= How do I tell shoppers when a product is expected back? =

Enter the text in the Inventory tab of the product, or in the panel of each variation, in the "Expected back" field. It is plain text, up to 80 characters; HTML is removed and longer text is cut. The line is shown above the form only while the product or variation is sold out. An empty field shows nothing. The back-in-stock message is unchanged.

= What does fair sending do when stock is not managed? =

Everyone waiting is emailed, as without the setting. Turn the setting on under WooCommerce → Back in Stock with "Send only as many as units in stock".

== External services ==

The plugin makes no requests to outside services and sends no data off the site. Its messages go through the store's own mail setup (WooCommerce's mailer), so where they are delivered depends on that setup, not on this plugin.

== Changelog ==

= 0.2.0 =
* A form for each sold-out item of a grouped product, under the group's table.
* Other product types through the `perfbis_product_types` filter, with the same form and one message.
* Fair sending: "Send only as many as units in stock", off by default, oldest requests first.
* The products table can be filtered by stock state.
* "Send now" and a restock send at once, even when a retry after a failed send is pending later.
* The release zip leaves out the `_factory` checkout and the `.claude` folder.
* The hidden spam field is hidden by clipping, not by a far-left offset, so right-to-left pages get no horizontal scrollbar.

= 0.1.0 =
* In development.
* An address with non-ASCII characters (such as `josé@example.com`) is refused with "Please enter a valid email address." and nothing is stored; the ASCII form of an internationalised domain is accepted as typed.
* `wp performant-bis status` prints the same counts and state as the screen's header (sending, waiting, due, sending now, sent and failed in the last 30 days, last run, status and cause), in table, JSON, CSV or YAML with `--format`. It exits 1 when messages are failing and never prints an address.
* Activation creates the signups table, the default settings (sending off) and the site key, and schedules a daily expiry job; deactivation unschedules it; uninstall removes the scheduled jobs and the run state on every site, and deletes the requests table, the settings, the event log and the expected-back lines too, unless Keep data is ticked (then the table, settings and expected-back lines stay).
* On a sold-out simple product in a classic theme, a form under the stock line takes an email address (pre-filled with a logged-in shopper's billing email) and shows the result after sending, without JavaScript and with no script or query of ours.
* On a variable product, choosing a sold-out variation shows the same form in WooCommerce's availability message; an in-stock variation shows none.
* On a block theme, the form also shows on a sold-out product's single-product page, in the add-to-cart block, once and never beside the classic form.
* A "Back in stock" email in WooCommerce → Settings → Emails: subject, heading, additional content and type are editable, with the placeholders {product_name}, {product_link} and {site_title}. It goes to the shopper only (no Cc or Bcc), through WooCommerce's mailer, and its templates can be overridden by a theme.
* A daily background job deletes back-in-stock requests older than 12 months, 1,000 at a time, and logs how many it removed; a request being sent right now is left for the sender.
* The screen opens with a status header: red when messages fail three times in a row (with the mail error and a link to the Email Log if active), amber when WP-Cron has not run for 15 minutes while messages are due, grey when sending is off, green otherwise. Site Health → Info has a Performant Back in Stock section, and "Copy diagnostics" on the screen gives text for a support request, with no email addresses.
* A background job sends the restock message: up to 20 per run, one run a minute while messages are due, each product re-checked for stock first, a failed message tried again after an hour and after a day, then dropped. Stuck sends are released after 10 minutes. The log keeps counts and reasons for 30 days, never an address.
* Tools → Export Personal Data lists an address's back-in-stock requests (product, time, consent line shown); Tools → Erase Personal Data deletes them; the privacy-policy guide carries suggested text on what is stored, why and when it is deleted.
* WooCommerce → Back in Stock: the sending switch (off on a new install), the consent line, the button label and Keep data.
* WooCommerce → Back in Stock lists the products and variations people are waiting for (counts and the oldest request, never an address), 20 a page, with "Send now" for an in-stock product and "Remove all waiting" (asks first), and the last 20 results.
