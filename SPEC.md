# SPEC: Performant Back in Stock

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-back-in-stock` (free on WordPress.org when the research checked it, 2026-12-25; recheck before submission) |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-back-in-stock.md` (figures of 2026-12-25) |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfbis_` (options, hooks, tables, meta, form fields); namespace `Performant\BackInStock`; CLI `wp performant-bis`; no REST routes in v0.1 (the form posts to `admin-post.php`) |

## 1. One-liner

A shopper leaves an email on a sold-out product and gets one message when it is back. The address is deleted when the message is sent.

(134 characters.)

## 2. The problem and who has it

A store sells out of something people want. Without a way to ask "tell me when it is back", the shopper leaves and may not return. The plugins that do this have reviews saying the email never arrived, and two reviews say the subscriber list was exposed or not GDPR compliant; a store that collects addresses it then mishandles carries that risk.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Shop owner | "Catch the shoppers I would lose when something sells out, and tell them once when it is back" | The form appears on sold-out products; the message arrives; nothing embarrassing happens to the addresses |
| Shop manager | "See which sold-out products people are waiting for" | A list of products with the number waiting |
| Shopper | "Tell me when this is back, once, and then forget my address" | One field and one line saying what the address is for; one message; nothing else ever |

## 3. Evidence: the pains we fix

Titles of 1★ review topics and a count of 1–2★ reviews, read 2026-12-25 from the WordPress.org API and `https://wordpress.org/support/plugin/<slug>/reviews/?filter=1`; no names. They are review titles, not a measured sample.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "The automatic in stock notification not even work", "Not send email", "nothing happened (literally)" | [topic 1](https://wordpress.org/support/topic/the-automatic-in-stock-notification-not-even-work/), [topic 2](https://wordpress.org/support/topic/not-send-email-2/), [topic 3](https://wordpress.org/support/topic/nothing-happened-literally/) | Every send is recorded with its result; the screen's status header goes amber or red with the cause when mail fails (F5, F8); each message goes through WooCommerce's own mailer, so SMTP plugins and the Email Log see it |
| P2 | "Not GDPR compliant" | [topic](https://wordpress.org/support/topic/not-gdpr-compliant-11/) | A consent line on the form, a saved consent time, WordPress's export and erase tools, and the address deleted when its message is sent (F3, F7, §13) |
| P3 | "Do not use this plugin if you want to expose all subscribers' email addresses" | [topic](https://wordpress.org/support/topic/do-not-use-this-plugin-if-you-want-to-expose-all-subscribers-email-addresses/) | No public route, no REST route, no list screen of addresses, no address in any URL or page a shopper can open (§6 rules 4 and 5, F6) |
| P4 | "Plugin stopped working / support does not answer messages" (four topics on one competitor) | [topic](https://wordpress.org/support/topic/plugin-stopped-working-support-does-not-answer-messages/) | Copy diagnostics (CORE C8) puts what support needs in one paste; the readme says where to ask |
| P5 | A stock-manager plugin with 25 of 131 ratings at 1–2★ | [reviews](https://wordpress.org/support/plugin/woocommerce-stock-manager/reviews/?filter=1) | Not one of ours to fix (it is a different job); it shows that stock tools that do too much draw complaints. v0.1 does one thing |

## 4. Competitors and our angle

Public facts, from each plugin's wordpress.org listing and the WordPress.org plugin API, read 2026-12-25.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Back In Stock Notifier for WooCommerce](https://wordpress.org/plugins/back-in-stock-notifier-for-woocommerce/) | 20,000+ | 2026-12-23 (7.6.1) | 4.7/5 (122); 9 are 1–2★ | Listing: form on out-of-stock simple, variable, grouped products; background sending; duplicate check; subject and message placeholders; fair sending by units in stock; email speed limit; auto-delete of old entries; GDPR checkbox; subscriber list with delete, manual and bulk send; REST API; reCAPTCHA and Turnstile | Reviews: "email did not send"; the listing's coupons, popups and bot services are third-party or extras |
| [Stock Manager for WooCommerce](https://wordpress.org/plugins/woocommerce-stock-manager/) | 20,000+ | 2026-11-24 | 4.2/5 (131); 25 are 1–2★ | A stock list and editing | Not a notification plugin; 25 low ratings |
| [Waitlist WooCommerce](https://wordpress.org/plugins/waitlist-woocommerce/) | 4,000+ | 2026-11-02 | 4.6/5 (113); 10 are 1–2★ | Waitlist signup | Reviews: "Not GDPR compliant", subscribers' addresses exposed, support silent |
| [Notifima](https://wordpress.org/plugins/woocommerce-product-stock-alert/) | 2,000+ | 2026-12-18 | 4.4/5 (46); 4 are 1–2★ | Stock alerts | Page not read |
| [YITH WooCommerce Waitlist](https://wordpress.org/plugins/yith-woocommerce-waiting-list/) | 2,000+ | 2026-11-26 | 3.2/5 (26); 11 are 1–2★ | Waitlist | 11 of 26 ratings are 1–2★ |

**Our angle in one sentence:** the back-in-stock email that is light and private: one form, one message, the address deleted when it is sent, and every send recorded where the owner can see it.

**Parity with the closest competitor's free version** (Back In Stock Notifier for WooCommerce 7.6.1: its readme's "Core features" list and its source, read 2026-12-26 from the WordPress.org zip. Its readme sells paid add-ons in a separate section, and the source has no licence check that gates a core feature, so every row below is read as "free". Not installed in the dev stack: the stack cannot reach WordPress.org, so the runtime check is still open; §15 question 1).

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Form on out-of-stock products (simple, variable at product and variation level) | v0.1 | F1, F2 |
| Grouped products | later: a group has no stock status of its own; the form is on the grouped product's children | §7 |
| Subscription products and bundles | later | §7 |
| Guests and logged-in members; email pre-filled for members | v0.1 | F1 |
| Same email never added twice to a product | v0.1 | F3 |
| Automatic restock email through a background process | v0.1 | F5 |
| Email through WooCommerce's email system, customisable | v0.1: subject, heading and additional content in WooCommerce's email settings | F5 |
| Subject and message placeholders | v0.1: `{product_name}`, `{product_link}`, `{site_title}` | F5 |
| Email speed limit | v0.1 as a fixed, filterable rate | F5, §10 |
| Subscription confirmation email | not doing in v0.1 (no double opt-in; §6 rule 8 states what it costs) | §7 |
| GDPR checkbox | v0.1 as a line of text, not a box (the address is used for nothing but the one message) | F1, §13 |
| Customisable form labels and error texts | v0.1: the consent line and the button label; the other texts through translation | F9 |
| Form for backorder products | not doing: a product on backorder can be bought | §7 |
| Fair sending (only as many subscribers as units restocked) | later | §7 |
| Six form designs and popups | not doing: one native-looking form (design-guidance 12) | §7 |
| Auto coupon | not doing | §7 |
| Product table in the email | not doing: the email names the product and links to it | §7 |
| Subscriber list with search, filter, delete, manual and bulk send | v0.1: counts per product, "Send now for this product" and "Remove all for this product"; no list of addresses (P3) | F6 |
| New-subscriber indicator, dashboard widget | not doing (design-guidance 6) | §7 |
| Auto-retry for stuck emails | v0.1: three tries over 24 hours, then the row is deleted and the failure is recorded | F5 |
| Auto-delete old entries | v0.1: after 12 months, fixed | F5 |
| reCAPTCHA or Turnstile | not doing (an outside service on the front end, STANDARDS N4); a hidden field, a per-hour cap and per-address caps instead | F3 |
| Estimate stock arrival message | **v0.3** (decided 2026-12-30, §15 question 9) | F14 |
| REST API | not doing: no route can ever list addresses | §7 |
| Third-party inventory systems that write stock directly to the database | v0.1 to the extent WooCommerce's own stock-status hook fires; the "Send now" button covers the rest | F4, F6 |
| Webhooks for subscription events | not doing: it sends data off the site (decided 2026-12-28, §15 question 5) | §7 |
| Quantity field support | not in v0.2; decided again from support threads after release (decided 2026-12-28, §15 question 5) | §7 |
| Stock status filter on the subscribers list, including "in stock but below the notification threshold" | v0.2 (decided 2026-12-28, §15 question 5) | F13 |
| Works with Elementor | no feature; test the form on an Elementor template, and write a flow only if it fails (decided 2026-12-28, §15 question 5) | §15 question 7 |
| Translation ready | not a feature: a rule for every plugin (decided 2026-12-28, §15 question 5) | §15 question 6 |

**Parity rows for v0.2.** The rows above that say "later" or "decide" are settled here. The v0.1 rows are not reworded; these are the new rows. Each is marked **v0.2**.

| Their free version | Ours (v0.2 / not in v0.2) | Where |
| --- | --- | --- |
| Grouped products | **v0.2**: one form for each sold-out child, under the group's table | F10 |
| Subscription products and bundles | **v0.2**: the form and the one message for any product type on a list the store controls (a filter); the list ships with WooCommerce's own types; other plugins' types are added after the first release only if they pass the test in §15 question 8 | F11 |
| Fair sending (only as many subscribers as units restocked) | **v0.2**: a setting, off by default; the oldest signups first | F12 |
| Stock status filter on the subscribers list, including "in stock but below the notification threshold" | **v0.2**: a filter on our products table (sold out, in stock with rows waiting, in stock with fewer units than rows); we have no "notification threshold" | F13 |
| Estimate stock arrival message | **v0.3** (decided 2026-12-30, §15 question 9): one plain-text "Expected back" line per product and variation, shown only while sold out; uninstall deletes it unless Keep data (F14) | F14 |
| Webhooks for subscription events | not in v0.2: it sends data off the site | §7 |
| Quantity field support | not in v0.2: it adds a column to the table and migrates it | §7 |
| Works with Elementor | not in v0.2: no fact about it in this file yet | §15 question 7 |
| Translation ready | not a feature: it is a rule for every plugin (STANDARDS), checked by CI | §15 question 6 |
| Subscription confirmation email (double opt-in) | not in v0.2: it is a second message (§6 rule 1) | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Back in Stock |
| Tags (up to 5) | back in stock, stock notification, out of stock, waitlist, woocommerce |
| Other phrases for the readme | notify me when available; restock alert; stock alert email; sold out; waitlist |

How these were chosen: "back in stock" and "stock notification" are the words of the leading plugin's name and of the research's searches; `woocommerce` names the product we work with (NAMING rule 4). "…Notifications for WooCommerce" is also free on 2026-12-25; the shorter name is kept. Search volumes were not measured.

## 6. Must never

On top of STANDARDS §1. Checked against §4: every plugin in §4 collects an address and sends a restock email; rules 1 to 3 are what shoppers expect from it; rules 6 and 7 are stricter than the category (the leader keeps subscribers until they are deleted, has a list screen and a REST API).

1. **Send more than one message for a signup.** A row is claimed before its message is made, with one atomic update; a row that has been sent is deleted. A second signup for the same product and address is a no-op, not a second row (F3, F5).
2. **Send in one long batch.** At most 20 messages per run, one run a minute; a run stops at 20 seconds (F5, §10).
3. **Keep an address after its message.** The row is deleted when its message is sent, after three failed tries, after 12 months, when the owner removes it, and when WordPress's eraser runs (F5, F7, §14). The address never goes in a log, an order note or the event log.
4. **Show an address to a shopper.** The form never shows or lists addresses; the logged-in shopper's own address is pre-filled only into their own form; the thank-you message does not repeat the address (F1, F3).
5. **Put an address in a URL, REST route, cookie, local storage or a page's HTML.** The form is a POST; no signup page exists at a URL; no REST route is registered (F3, F6).
6. **Use an address for anything but the one message.** No marketing, no newsletter, no export to a mailing list, no second email, no outside request (§13).
7. **Send for a product that is not in stock when the message is sent.** The stock status is checked again at send time; if it has gone out of stock again the row goes back to waiting and nothing is sent (F5).
8. **Pretend the address belongs to the person typing it.** v0.1 sends nothing at signup, so anyone can type another person's address and that person receives one message from the store, once. The consent line says what the address is for and the message says why the shopper received it and that the address has been deleted. This is the cost of no double opt-in (§15 question 4 for a later version); the plugin never hides it.
9. **Do unbounded work** (STANDARDS N8). At most 1,000 waiting rows per product, 50,000 in all, 5 waiting products per address, and 120 new signups per hour for the whole store (all four filterable); beyond a limit the shopper sees "We can't take more requests for this right now" and nothing is stored.
10. **Add scripts, styles or queries on pages that are not an out-of-stock product or our own screen** (§10).
11. **Contact another host.** No HTTP request from the server, nothing from another host in the browser, no CAPTCHA service.
12. **Email the owner** (STANDARDS N13). The plugin sends to the shopper only.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| A form on a sold-out simple product or variation (an email field, one consent line, a button), in classic and block product templates, working without JavaScript | yes |
| Variable products: the form appears for the chosen variation when it is out of stock | yes |
| One message when the product or variation returns to "in stock", sent in small batches by Action Scheduler through WooCommerce's mailer; the row deleted on send | yes |
| Every send recorded (counts and results, never addresses) with a status header | yes |
| Per product: how many are waiting; "Send now" and "Remove all waiting" | yes |
| Export and erase through WordPress's privacy tools; privacy-policy text | yes |
| Bot defences without an outside service; hard limits (§6 rule 9) | yes |
| The message's subject, heading and additional content, in WooCommerce's email settings | yes |
| Copy diagnostics, Site Health info, WP-CLI | yes |

The plugin does the whole job for one store, and all of it is free: no account, no card, no key.

**Not doing (v1), and why:**
- **A confirmation email or double opt-in.** It adds a second message and a state to keep. v0.1 is single opt-in with a consent line, and §6 rule 8 says what that costs.
- **Grouped products, subscriptions, bundles.** Each has its own stock rules; the form is on their simple and variable children where those are sold out.
- **Fair sending by units restocked.** It needs a rule for who is first when four units come back and ten are waiting. v0.1 sends to everyone waiting once the product is in stock, which can disappoint late arrivals; the message says "may sell out again".
- **Coupons, popups, form designs, product tables in the email.** One form, one plain email.
- **A list of addresses in the admin, and a REST API.** See §3 P3. The owner finds one person's data through Tools → Export Personal Data.
- **A shopper-side cancel link.** It would need a signed link in an email we do not send before the message. The owner removes an address on request.
- **Form for products on backorder.** They can be bought.
- **CAPTCHA services.** They load another host's code on the front end.

**Scope in v0.2.** Everything in the table above stays. Added, each marked **v0.2**:

| Capability | In v0.2 |
| --- | --- |
| **v0.2** A form for each sold-out child on a grouped product's page | yes (F10) |
| **v0.2** Other product types (the list is a filter; WooCommerce's own types by default) | yes (F11) |
| **v0.2** Fair sending by units in stock: a setting, off by default, oldest signups first | yes (F12) |
| **v0.2** Filter the products table by stock state | yes (F13) |
| **v0.2** Webhooks, quantity field, double opt-in | no: held for Mike's decision (PR description of the v0.2 spec) |
| **v0.3** Estimate arrival message: one "Expected back" line per product or variation, shown while sold out | yes (F14; decided 2026-12-30, §15 question 9) |

Still **not doing**, unchanged: coupons, popups, form designs, product tables in the email, a list of addresses, a REST API, a shopper-side cancel link, a form for backorder products, CAPTCHA services. The v0.1 reason for fair sending ("needs a rule for who is first") is answered by F12: the oldest signup first.

**Scope in v0.3.** Everything above stays. Added, marked **v0.3**: the estimate arrival message (F14). It is a line the owner writes, not a date the plugin works out; the back-in-stock message stays the one message of §6 rule 1 and nothing is sent differently.

## 8. User flows and acceptance criteria

Code under `src/`, namespace `Performant\BackInStock`. Capability for our screen and its actions: `manage_woocommerce` (filter `perfbis_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, `Settings`, `Signups`, `Form\Handler`, `Form\Guard` (F3), with PHPUnit on the guard and the table. Milestone 2: `Form\Renderer` (F1, F2). Milestone 3: `StockWatcher`, `Mail\BackInStockEmail`, `Jobs` (F4, F5). Milestone 4: `Privacy` (F7), `Admin\Screen`, `Status`, `Cli` (F6, F8).

**Words used below.** *Sold out*: a product or variation that is managed or unmanaged with stock status `outofstock`. *Returns*: its stock status changes to `instock`. *A row*: one waiting signup. *Store time* is the site's time zone.

**F1 The form on a sold-out product.** Code: `Form\Renderer`, `Settings`.
- [ ] Given sending is on and a simple product is sold out, when its page is shown, then the form appears under the stock line: an email field, the consent line, a button.
- [ ] Given the product is in stock or on backorder, then no markup, style or query of ours is on its page.
- [ ] Given a logged-in shopper with a billing email, then the field holds that address; given a guest, it is empty.
- [ ] Given the consent line is empty in settings, then the default line is used: "Use my email once, to tell me when this is back in stock. It is deleted after that." The owner may change it (200 characters at most, plain text) but it cannot be blanked.
- [ ] Given JavaScript is off, then the form submits as a normal POST and the shopper returns to the product with a message.
- [ ] Given a page cache, then the page carries no per-shopper value except the pre-filled address, which is added only for logged-in shoppers, whose pages are not cached by convention.

**F2 Variations.** Code: `Form\Renderer`.
- [ ] Given a variable product, when the shopper selects a sold-out variation, then WooCommerce's own variation message includes the form for that variation (through the `woocommerce_available_variation` filter), with the variation's ID in a hidden field.
- [ ] Given the variation is in stock, then the message has no form.
- [ ] Given a variable product where every variation is sold out, then the form is offered for the chosen variation only; a shopper who has not chosen yet sees none.

**F3 Sign up.** Code: `Form\Handler`, `Form\Guard`, `Signups`.
- [ ] Given a valid address, when the form is posted, then one row is stored with the product or variation ID, the address, the time of consent and the form's consent line version, and the shopper sees "Thank you. We will email you once when it is back." without the address.
- [ ] Given the same address and product again, then nothing is added and the shopper sees the same message (no leak of who is already waiting).
- [ ] Given an invalid address, then nothing is stored and the form shows "Please enter a valid email address."
- [ ] Given the hidden field is filled, then nothing is stored and the response looks the same as a success.
- [ ] Given the product is not sold out, the ID is not a product or variation, or sending is off, then nothing is stored and the shopper sees "This product is not sold out."
- [ ] Given a limit of §6 rule 9 is reached, then nothing is stored and the shopper sees "We can't take more requests for this right now."
- [ ] Given a posted form, then no address is in the redirect URL, a cookie or a log.
- [ ] Given the form is posted without the form's signed field (§9), then it is refused.

**F4 Notice the return.** Code: `StockWatcher`.
- [ ] Given a product with waiting rows, when WooCommerce sets its stock status to `instock` (`woocommerce_product_set_stock_status` or `woocommerce_variation_set_stock_status`), then its rows become `due` in one query and one run of the sender is scheduled; no email is sent in that request.
- [ ] Given a status change to `onbackorder` or `outofstock`, then nothing happens.
- [ ] Given an import that restocks 5,000 products, then each product costs at most 2 queries of ours and sending still proceeds at the rate of F5.
- [ ] Given a product's parent is not published or the product is private, then its rows stay waiting.

**F5 Send one message.** Code: `Jobs\SendJob`, `Mail\BackInStockEmail`, `Signups`.
- [ ] Given due rows, when a run starts, then it claims up to 20 rows (one atomic update each), checks each product is in stock, sends one message through WooCommerce's mailer, and deletes the row when `wp_mail()` returns true.
- [ ] Given more rows are due, then the next run is scheduled 60 seconds later.
- [ ] Given the product is no longer in stock at send time, then its rows return to waiting and nothing is sent.
- [ ] Given the mail fails, then the row is released, retried after 1 hour and after 24 hours, then deleted; each failure and the final deletion is recorded as a count and a reason, never an address.
- [ ] Given a run was killed after claiming, then rows claimed more than 10 minutes ago are released at the start of the next run and still sent once.
- [ ] Given the email, then it names the product, links to the product page (no address, no token), says "You asked us to tell you when this was back. This is the only message we will send about it, and we have deleted your address.", and "It may sell out again."
- [ ] Given a row is older than 12 months and not sent, then the daily `ExpireJob` deletes it (1,000 rows a batch).
- [ ] Given the owner presses "Send now" for a product that is in stock, then its rows become due as in F4; for a sold-out product the button is disabled.

**F6 The screen.** Code: `Admin\Screen`, `Status`.
- [ ] Given a manager opens WooCommerce → Back in Stock, then they see the sending switch (off on a first install), the form's consent line and button label, the status header, a table of products with rows waiting (product, variation, count, oldest signup date), and the last 20 results (time, product, "sent", "failed" or "expired", never an address).
- [ ] Given no one is waiting, then the table says so.
- [ ] Given a product's row, then "Send now" and "Remove all waiting" each need a nonce and the capability, and ask once before removing.
- [ ] Given the last send failed three times in a row, then the header is red with the cause (the mail error text) and a link to the Email Log's page if that plugin is active.
- [ ] Given Action Scheduler has not run for 15 minutes while rows are due, then the header is amber with the cause (WP-Cron disabled or blocked) and what to do.
- [ ] Given a user without `manage_woocommerce`, then the screen and its actions return 403.

**F7 Privacy.** Code: `Privacy` (CORE C13).
- [ ] Given a request in Tools → Export Personal Data for an address with rows, then the export lists product, signup time and consent line; given none, an empty export.
- [ ] Given a request in Tools → Erase Personal Data, then the address's rows are deleted and the eraser reports them as removed.
- [ ] Given the privacy-policy guide, then it carries our suggested text: what is collected, why, that it is deleted when the message is sent or after 12 months, that nothing else is done with it.

**F8 Status and diagnostics.** Code: `Status`, CORE C8, C6.
- [ ] Given Site Health → Info, then it shows our counts (waiting, due, sent in 30 days, failed) and the last run time, with no address.
- [ ] Given "Copy diagnostics", then the block holds versions, settings, counts, Action Scheduler state and the last 20 log lines, with no address.
- [ ] Given `wp performant-bis status`, then it prints the same counts.

**F9 Settings.** Code: `Settings`.
- [ ] Given the owner saves a consent line over 200 characters, then it is refused with a message.
- [ ] Given the owner changes the button label (40 characters at most), then the form uses it.
- [ ] Given the "Keep data" box, then §14 applies.

### v0.2 flows

v0.2 is done when every box below is ticked, and v0.1 still passes. No v0.2 flow changes a v0.1 flow when its setting is off or its page is not a grouped product.

**F10 Grouped products. (v0.2)** Code: `Form\Grouped` (new, §9), `Form\Guard`.
- [ ] Given sending is on and a grouped product has sold-out children, when its page is shown, then under the group's table there is one form for each sold-out child, each with the child's name, the email field, the consent line and the button; at most 10 forms (filter `perfbis_group_form_limit`).
- [ ] Given a child that is in stock or on backorder, then it has no form.
- [ ] Given every child is in stock, or the group has no children, then no markup, style or query of ours is on the page (the empty state).
- [ ] Given a form of a child is posted, then F3 applies to the child's own ID (the row holds the child's ID and its `parent_id`); the signature is the child's, so it cannot be replayed on another child.
- [ ] Given a child that is private or not published, then it has no form (the permission state).
- [ ] Given more than 10 children are sold out, then the first 10 by the group's own order have forms and nothing else is shown.
- [ ] Given a signed field that is stale or missing, then the error state of F3 applies ("Please try again").

**F11 Other product types. (v0.2)** Code: `Form\Renderer`, `Form\Handler`.
- [ ] Given a product whose type is on the list `perfbis_product_types` (default: the types WooCommerce itself registers that have a stock status of their own: simple and variation; §15 question 8 says which other plugins' types are added later and how they are tested), when it is sold out, then F1 and F3 apply to it as to a simple product.
- [ ] Given a type that is not on the list, then nothing of ours is on its page and the handler answers "This product is not sold out." (the error state).
- [ ] Given a store adds a type to the list, then the product's return is noticed through the same WooCommerce stock-status hooks as F4; a type that does not fire them is covered by "Send now" (F6).
- [ ] Given a type's own plugin is deactivated, then rows of that type stay waiting until they expire; nothing is sent for a product that cannot be loaded (the product-deleted edge case).
- [ ] Given the list is empty or not an array, then the default list is used.

**F12 Fair sending. (v0.2)** Code: `FairShare` (new, §9), `StockWatcher`, `Settings`.
- [ ] Given the setting "Send only as many as units in stock" is off (the default), then F4 is unchanged.
- [ ] Given it is on and a product with managed stock returns with 4 units and 10 rows are waiting, then the 4 oldest rows (by `consent_at`, then `id`) become due and 6 stay waiting.
- [ ] Given it is on and stock is not managed, or the quantity is not a positive whole number, then every row becomes due as in F4 (nothing can be counted).
- [ ] Given rows stay waiting while the product is in stock, then they are not sent until the product returns again from sold out; the screen shows them (F13) and the expiry of 12 months still applies.
- [ ] Given a product that returns twice in a row, then the second return makes due only rows still waiting, up to the units in stock then.
- [ ] Given "Send now" for a product (F5), then it follows the setting too, and the confirmation says how many will be sent and how many wait.
- [ ] Given the setting is on, then the email's text is the same; it already says "It may sell out again."
- [ ] Given a user without `manage_woocommerce` posts the setting, then it is refused (403).

**F13 Filter the products table. (v0.2)** Code: `Admin\Products`, `Admin\Screen`.
- [ ] Given the manager opens the screen, then above the table are the views "All", "Sold out", "In stock, rows waiting" and "In stock, fewer units than rows", each with its count; the default is "All".
- [ ] Given a view is chosen, then the table lists only matching products, from WooCommerce's product lookup table (read only, one query), with no address anywhere.
- [ ] Given a view has no products, then the table says so for that view (the empty state).
- [ ] Given the lookup query fails, then the table shows the v0.1 table without a filter and a notice "The filter is not available" (the error state).
- [ ] Given the view parameter is not one of the four, then "All" is used.
- [ ] Given a user without `manage_woocommerce`, then the screen returns 403 as in F6.

### v0.3 flows

v0.3 is done when every box below is ticked, and v0.1 and v0.2 still pass. No v0.3 flow changes an earlier flow when the line is empty.

**F14 Expected-back line. (v0.3)** Code: `Admin\Arrival` (new, §9), `Form\Renderer`.
- [ ] Given a manager with `edit_product` opens a product, then the Inventory tab has one field "Expected back" (plain text, 80 characters at most), and each variation has the same field in its panel.
- [ ] Given the field is empty, then nothing of the line is shown on the product page (the empty state).
- [ ] Given the product or variation is sold out and the field is filled, then the line sits above our form, and inside the variation's message for a variation; the text is escaped on output.
- [ ] Given the product or variation is in stock or on backorder, then the line is not shown.
- [ ] Given the text has HTML or more than 80 characters, then it is stripped and cut to 80 characters before it is saved.
- [ ] Given a user without `edit_product` posts the field, then the save is refused (403) and nothing is stored.
- [ ] Given the line is shown, then the sold-out page's query count is unchanged (§10): the value is read from the product already loaded.
- [ ] Given the plugin is uninstalled without "Keep data", then `_perfbis_arrival` is deleted from every product and variation (§14); with "Keep data" it stays.
- [ ] Given any state of the line, then no date is worked out, no text is added by the plugin, and the back-in-stock message is unchanged (§6 rule 1).

## 9. Design

- **Components** (13, one job each; CORE excluded; 15 with the v0.2 pair and 16 with the v0.3 one below): `Lifecycle` (activation, the table, migrations, uninstall), `Settings` (our settings and the sending switch), `Signups` (the table: insert, claim, release, delete, counts), `Form\Renderer` (the form on products and variations), `Form\Handler` (the POST to `admin-post.php`), `Form\Guard` (hidden field, signed field, limits), `StockWatcher` (stock-status listener), `Jobs` (`SendJob`, `ExpireJob` on CORE C5), `Mail\BackInStockEmail` (the `WC_Email` subclass and its templates), `Admin\Screen` (the screen and its table), `Status` (header, Site Health, diagnostics content), `Privacy` (exporter, eraser, privacy-policy text), `Cli`.
- **Components added in v0.2** (2, **v0.2**, one job each; 15 in all): `Form\Grouped` (the forms for a grouped product's sold-out children; F10) and `FairShare` (how many waiting rows of a returned product become due, and which; F12). F11 and F13 use `Form\Renderer`, `Form\Handler` and `Admin\Products`.
- **Component added in v0.3** (1, **v0.3**, one job; 16 in all): `Admin\Arrival` (the "Expected back" field on a product's Inventory tab and on each variation, its sanitising and its save; F14). `Form\Renderer` shows the line; nothing else changes.
- **v0.2 data, hooks and map.** No new table, option or transient, and nothing new on uninstall: **v0.2** adds one key, `fair_sending` (on or off, default off), to `perfbis_settings` (still under the 800-byte autoload budget of §10). New filters: `perfbis_product_types`, `perfbis_group_form_limit`. No new action, no REST route. Map: `src/Form/Grouped.php` F10, guest and customer; `src/FairShare.php` F12 and F5, shop_manager; `src/Form/Renderer.php`, `src/Form/Handler.php` F11; `src/Admin/Products.php` F13, shop_manager and editor (403).
- **CORE:** C1 (with WooCommerce requirement and the HPOS declaration), C2, C3, C5, C6, C8, C12, C13. C4 and C7 are not used.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `sending` (on or off), `consent_line` (200 characters), `button_label` (40) | option `perfbis_settings` (autoload on, one array; read on product pages, so no query is added there) | off; the default line of F1; "Notify me" | yes unless "Keep data" |
| Schema version | option `perfbis_db_version` (autoload on; CORE C12) | set on activation | yes unless "Keep data" |
| Run state: last run, last success, last failure, last error | option `perfbis_state` (autoload off) | empty | yes |
| The site key used to sign the form field | option `perfbis_secret` (autoload off; never shown or exported) | 64 random characters, created at activation | yes unless "Keep data" |
| Email text | option `woocommerce_perfbis_back_in_stock_settings` (WooCommerce's email settings) | WooCommerce's defaults | yes unless "Keep data" |
| Keep-data choice | option `perfbis_keep_data` (autoload off) | off | yes unless "Keep data" |
| Signups | table `{prefix}perfbis_signups`; see below; cap 50,000 rows | empty | yes unless "Keep data" |
| Hourly signup counter | transient `perfbis_hour` | none | yes (expires itself) |
| Event log | CORE C6, 30 days, cap 1,000; counts and reasons only, never an address | empty | yes unless "Keep data" |
| Expected-back line (v0.3, F14) | post meta `_perfbis_arrival` on each product and variation; read with the product already loaded | empty | yes unless "Keep data" |
| Scheduled actions | Action Scheduler group `performant-back-in-stock`: `perfbis_send` (one-off, while rows are due) and `perfbis_expire` (daily, from activation to deactivation) | expire only | yes |

Table `{prefix}perfbis_signups`: `id` BIGINT UNSIGNED auto-increment primary key; `product_id` BIGINT UNSIGNED (the variation's ID for a variation); `parent_id` BIGINT UNSIGNED (the product's ID; equal to `product_id` for a simple product); `email` VARCHAR(190); `email_key` CHAR(64) (HMAC-SHA256 of the lower-cased address with the site key, for the duplicate check and the per-address cap, so the indexes never hold an address); `state` VARCHAR(10) (`waiting`, `due`, `sending`); `tries` TINYINT UNSIGNED default 0; `consent_at` DATETIME (UTC); `consent_version` SMALLINT UNSIGNED (a counter that goes up when the owner changes the consent line; the earlier lines are kept in the option `perfbis_consent_history`, last 10, autoload off); `next_try_at` DATETIME null; `claimed_at` DATETIME null. Indexes: unique `(product_id, email_key)` (duplicate check, F3); `(state, next_try_at)` (the sender's one query); `(parent_id, state)` (the screen's counts and F4's update); `(email_key)` (the per-address cap, exporter, eraser); `(consent_at)` (expiry).

- **v0.3 data, hooks and map.** No new table, option, transient, filter, action or REST route; one post meta key, `_perfbis_arrival` (80 characters at most, plain text, capability `edit_product` for the product). Map: `src/Admin/Arrival.php` F14, administrator and shop_manager (and any role with `edit_product`; 403 otherwise); `src/Form/Renderer.php` F14, guest and customer.
- **Hooks and REST:** no REST route. `admin-post.php` actions `perfbis_signup` (logged-out and logged-in); the form carries a hidden field `perfbis_field` that must stay empty, and `perfbis_sig`, an HMAC of the product ID and the current day with the site key, so a form cannot be replayed on other products or after two days; the signature is checked, and an expired one shows the form again with "Please try again" (it is not a nonce because a cached page would hold a stale nonce). Filters: `perfbis_capability`, `perfbis_limits` (the four limits), `perfbis_batch_size`, `perfbis_show_form` (per product). Actions: `perfbis_signup_added`, `perfbis_message_sent` (neither receives the address).
- **Admin UI:** one submenu, WooCommerce → Back in Stock, one screen with a settings form, the status header, the products table (empty, loading and error states) and the results list.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Lifecycle.php` | install, uninstall (§14) | administrator |
| `src/Settings.php` | F1, F9 | administrator, shop_manager |
| `src/Signups.php` | F3, F4, F5, F6, F7 | shopper (guest), customer |
| `src/Form/Renderer.php` | F1, F2 | guest, customer |
| `src/Form/Handler.php`, `src/Form/Guard.php` | F3 | guest, customer |
| `src/StockWatcher.php` | F4 | shop_manager |
| `src/Jobs/*` | F4, F5 | shop_manager |
| `src/Mail/BackInStockEmail.php` | F5 | customer |
| `src/Admin/Screen.php`, `src/Admin/Products.php` (the products table's rows) | F6 | shop_manager, editor (403) |
| `src/Admin/Arrival.php` (v0.3) | F14 | administrator, shop_manager (`edit_product`) |
| `src/Status.php` | F6, F8 | administrator |
| `src/Privacy.php` | F7 | administrator |
| `src/Cli.php` | F5, F8 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page that is not a sold-out product (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time judged nightly | QUALITY.md §5 |
| A sold-out product page | +0 queries of ours (settings are autoloaded; the v0.3 line is read from the product already loaded, F14); one form of markup; inline CSS 2 KB or less gzipped; no script of ours | a test on the page and the build's size check |
| A signup (the request where the product does its job) | 6 queries of ours or fewer; no HTTP request; no email | a test on the POST, per-caller query count |
| A stock change to `instock` | 2 queries of ours or fewer per product; no email | a test on the status-change request |
| One send run | 20 messages or 20 seconds, whichever first; idle (nothing due), 1 query of ours and no write | job runner test with the lab |
| Our screen | 8 queries of ours or fewer with 50,000 rows; under 300 ms (nightly) | large fixture |
| `ExpireJob` | 1,000 rows per batch or 20 seconds | job runner test |
| Autoloaded options | `perfbis_settings` and `perfbis_db_version` under 800 bytes together | autoload test (STANDARDS §4.3) |

**v0.2 budget lines.**

| Context | Budget | How measured |
| --- | --- | --- |
| **v0.2** A grouped product page with sold-out children | +0 queries of ours (the children are loaded by WooCommerce); at most 10 forms; no script; the v0.1 inline CSS is reused, 2 KB or less | a test on the page |
| **v0.2** A page of a product type on the list that is in stock | +0 queries, 0 bytes of ours | PR gate |
| **v0.2** A stock change to `instock` with fair sending on | 2 queries of ours or fewer per product (one select of the oldest ids, limited to the units; one update); no email | a test on the status-change request |
| **v0.2** Our screen with a view chosen | 8 queries of ours or fewer with 50,000 rows; under 300 ms (nightly) | large fixture |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix; WooCommerce the current release and the one before it.
- Runs alongside: WooCommerce, Email Log, an SMTP plugin, a page-cache plugin, a block theme and a classic theme. The conflict suite includes the leading competitors, which must not break when both are active.
- Multisite: supported per site; network activation creates the table for each site on first use; uninstall walks the sites 100 at a time.
- Block editor: the form works in WooCommerce's single-product block template through the render filter (§15 question 2) and in classic templates through `woocommerce_single_product_summary`. No shortcode, no widget.
- WooCommerce products: HPOS declared (the plugin touches no orders); block checkout irrelevant.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F5 | PHPUnit `tests/phpunit/SendJobTest.php` | a run claims at most 20 rows, sends one message each, deletes on success, retries on failure and releases stale claims |
| P1, F8 | Playwright `status-header.spec` | with mail failing, the header is red with the cause |
| P2, F7 | PHPUnit `PrivacyTest.php` | exporter lists the rows; eraser deletes them |
| P2, F3 | Playwright `signup.spec` | the form shows the consent line and the row stores the consent time |
| P3, §6 rules 4–5 | Playwright `no-leak.spec` | after a signup, no address is in any response body, URL, cookie, local storage or REST index; no route under our namespace exists |
| P4, F8 | PHPUnit `DiagnosticsTest.php` | the block holds counts and versions and no address |
| §6 1, F3 | PHPUnit `SignupsTest.php` | a second signup for one product and address adds nothing; two concurrent claims send once |
| §6 2, F5 | PHPUnit | 100 due rows take 5 runs |
| §6 3, F5 | PHPUnit and the leftover scanner | after send, failure and expiry no row and no address in any table, option or log |
| §6 7, F5 | PHPUnit | a product that went out of stock is not sent for |
| §6 9, F3 | PHPUnit | each limit refuses and stores nothing |
| §6 10, §10 | Playwright `org/front-end.spec` | a non-product page loads none of our code or queries |
| §6 11 | the lab's outbound-request logger | no request in any flow |
| §6 12, N13 | PHPUnit | the plugin never mails an address that is not a row |
| F1, F2 | Playwright | form on sold-out simple and chosen variation, none otherwise, classic and block templates |
| F4 | PHPUnit | a status change makes rows due in one query and sends nothing |
| F6 | Playwright | the screen's counts, Send now, Remove all, the 403 |
| §14 | upgrade, uninstall and multisite suites | as §14 |

**v0.2 tests.**

| Flow | Test (type, file) | Passes when |
| --- | --- | --- |
| F10 | Playwright `grouped.spec` | forms for sold-out children only, at most 10, none when all are in stock; a posted child form stores the child's ID |
| F10, §6 5 | PHPUnit `GuardTest.php` | a child's signature is refused on another child |
| F11 | PHPUnit `RendererTest.php`, `HandlerTest.php` | a type on the list gets the form and signup; a type off the list gets neither; a bad list falls back to the default |
| F12 | PHPUnit `FairShareTest.php` | 10 waiting, 4 units: the 4 oldest become due; unmanaged stock: all; setting off: all |
| F12, §6 1 | PHPUnit `SendJobTest.php` | rows left waiting by fair sending are sent once, at the next return, never twice |
| F12, F9 | PHPUnit `SettingsTest.php` | the setting saves for `manage_woocommerce` and is refused for others |
| F13 | Playwright `screen.spec` | each view lists the right products; empty view message; bad parameter gives "All"; 403 |
| F13, §10 | PHPUnit with the large fixture | 8 queries or fewer |
| v0.2, §6 3 | the leftover scanner | no new table, option, meta or address left after uninstall |

Edge cases to test: an email with a plus sign, an internationalised address, a very long address (over 190 characters refused), a product deleted while rows wait (rows are deleted at the next run), a variation deleted, a product made private, stock set to in stock twice in a row, a bulk import of 5,000 products, WP-Cron disabled, an SMTP error, two simultaneous runs, a form posted with an old signature, a logged-in shopper whose billing email is empty, the owner switching sending off with rows due (rows wait; nothing is sent), uninstall with and without "Keep data", multisite.

## 13. Privacy, security and outside connections

- **Requests made by the site:** none. The plugin sends mail through the store's own mail setup (WooCommerce's mailer); where that goes is the site's mail setting. The readme's "External services" section says there are none. **Never telemetry.**
- **Requests made by a browser:** none of ours except the form's own POST to the store.
- **Personal data stored:** the email address, the product, the time of consent and the version of the consent line; nothing else (no IP address, no user agent, no name). Kept until the message is sent, three failed tries, 12 months, removal by the owner or the eraser. Never displayed in the admin and never in a log.
- **Exporter and eraser:** F7; privacy-policy text registered by `Privacy` on `admin_init`. The exporter pages by 100 rows; the eraser deletes every row of the address in one query, including a row being sent (that one message may still go out).
- **Security beyond STANDARDS §3:** the handler checks the signed field, the hidden field, the caps and that the ID is a sold-out product or variation of ours to offer; the address is validated with `is_email()` and saved with `sanitize_email()`, and an address that `sanitize_email()` would change (non-ASCII characters) is refused, not stored; every query uses `$wpdb->prepare()`; admin actions need the capability and a nonce; every output is escaped; no address is ever in a `GET` request. The site key never leaves the database.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the table, sets `perfbis_db_version`, the default settings and the site key (only where missing), schedules `perfbis_expire`. Sending stays off on a first install. No notice, no redirect.
- **Upgrade:** versioned, idempotent migrations on `perfbis_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** unschedules our actions and shows no form; rows stay and wait. On reactivation the expiry job removes rows older than 12 months.
- **Uninstall:** deletes the table (so every address goes), every option and transient, the scheduled actions, the event log and, from v0.3, the expected-back line `_perfbis_arrival` on every product and variation. With "Keep data" ticked the table, settings, the site key and the expected-back lines stay (with what reads the kept rows: the consent history, the schema version, the event log, the Keep data choice and the email's settings; provisional, #6) and the screen says so beside the box; the run state, the hourly transient and the scheduled actions go either way.
- **Multisite:** as §11.

## 15. Open questions

1. **What the leading competitor's free version really includes.** Partly resolved (2026-12-26): version 7.6.1's readme and source were read; every row of the §4 parity table is confirmed as free (none paid), and five free features were added to §4. Still open: the runtime check by installing it in the dev stack (blocked: the stack cannot reach WordPress.org), and the screenshot of its settings screen. A difference changes only a row of §4.
2. **The block product template.** Whether a filter on the single-product block's add-to-cart output (or a small block of ours) is the stable way to place the form, on the current and previous WooCommerce. Resolved (milestone 2): the `render_block_woocommerce/add-to-cart-form` filter appends the simple product's form (a per-request flag keeps it to one form when the classic hook also runs); variations need nothing new, as the block uses `woocommerce_available_variation`. No block of ours. Tested on WooCommerce 11.4.1 (the previous release is not yet tested here).
3. **Variation messages and page caches.** Whether `woocommerce_available_variation` carries our form's signed field safely on a cached page (it is per-product and per-day). Resolved (F2): yes. The signature is per variation and per day, and the handler accepts today's and yesterday's, so a cached page's variation data works the next day and not two days later (`RendererTest`). The form's fields sit inside WooCommerce's own cart `<form>`, where a nested `<form>` is dropped, so they point at a small empty `<form id="perfbis-vform">` printed after the add-to-cart block by their `form` attribute.
4. **Whether to add a double opt-in later.** It adds a second message and a state; decided from support threads after release, not now. The reviewer for the plugin owns it.
5. **Five free features of the competitor's that §4 lists** (webhooks, quantity field, stock-status filter, Elementor, translation ready). Resolved (2026-12-28, Mike, from the planner's recommendations in #114): webhooks are not doing; the quantity field is not in v0.2 and is decided again from support threads after release; the stock-status filter is v0.2 (F13); Elementor is no feature, pending question 7; translation ready is not a feature, pending question 6. Nothing is built from this answer beyond F13.

6. **Translation ready (v0.2).** Every string already uses the text domain (AGENTS.md; STANDARDS), so no feature is written. Open: whether the competitor's row means more than that (for example right-to-left layout of the form). Not known from what this file holds.
7. **Elementor (v0.2).** This file holds no fact about how Elementor templates show a product's stock line, so no feature is written. Open: test the form on an Elementor single-product template once it is installed in the dev stack, and write a flow only if it fails. Status (2026-12-30, #123): the test is written (`tests/e2e/conflict.spec.ts`, "Elementor and Hello Elementor", opt-in with `PERFBIS_CONFLICT=1`) against Elementor 4.4.5 and Hello Elementor; it skips where Hello Elementor cannot be installed from wordpress.org, as in the dev stack, so the result is not yet proven and needs a run with the theme installed.
8. **Subscription and bundle product types (v0.2). Decided (2026-12-30, Mike, from the planner's recommendation in #124; the lead confirmed it item by item).** F11's default list stays WooCommerce's own types (simple and variation). After the first release (v0.1 shipped), test the two free subscription plugins and the two free bundle plugins with the most active installs on wordpress.org, on the day of the test, read from the WordPress.org plugin API in the opt-in conflict run (`tests/e2e/conflict.spec.ts`). Paid plugins we cannot install are left out and named as untested. A type passes when its product has a stock status of its own, a sold-out one shows our form, and setting it to in stock fires `woocommerce_product_set_stock_status` so its rows become due (F4). Types that pass are added to the default list in a patch, with the plugin and version written here. Types that fail stay off, and the readme FAQ names them with "Send now" (F6) as the way round. The test and any addition are banked work: built items go in v0.3, `priority:3` (factory#1218). Nothing is built from this answer until then.
9. **Estimate arrival message (v0.3). Decided (2026-12-30; Mike, in the planning chat on #121: "I'm fine with the recommendations"; the lead confirmed them item by item).** The free plugin adds one plain-text "Expected back" line per product and per variation, 80 characters at most, shown only while the product or variation is sold out and filled in (F14). No date logic, no automatic text, no change to the message. Uninstall deletes the lines unless "Keep data" is ticked (§14). Who can set it: whoever can edit the product (`edit_product`). The alternative, deciding from support threads after release, was not taken. Banked work: built in v0.3 at `priority:3` (factory#1218); the planner files the build issues from this section once this SPEC change merges.

## 16. Sources

- WordPress.org plugin API and listings of the five plugins in §4, read 2026-12-25 (`https://api.wordpress.org/plugins/info/1.0/<slug>.json`; the first plugin's description read in full).
- 1★ review topics linked in §3, read 2026-12-25.
- Back In Stock Notifier for WooCommerce 7.6.1: `readme.txt` and source from `https://downloads.wordpress.org/plugin/back-in-stock-notifier-for-woocommerce.zip`, read 2026-12-26.
- Factory `research/performant-back-in-stock.md`, `research/PRODUCTION_PROFILE.md`, STANDARDS.md, CORE.md.
