# IsuDev Shop Stats — for agents

Generic WooCommerce plugin: nothing shop-specific here. A shop adds its selectors through the filters in `README.md`.

| File | What |
| --- | --- |
| `isudev-shop-stats.php` | Header, constants, loads `includes/*.php` |
| `collect.php` | Beacon endpoint, required by the main file for `POST …/isudev-shop-stats/v1/collect` before WooCommerce and the theme load, then exits. **Not a PHP file called directly**: SEO Host's firewall (ModSecurity rule 399822) bans a visitor's IP after ~7 requests to PHP files under `/wp-content/`. Only kinds in `BROWSER_KINDS` |
| `includes/storage.php` | Shared with `collect.php`, which runs while plugins are still loading: **no hooks, nothing from WooCommerce**. Tables, settings, who is left out, steps, bots, label cleaning, writes |
| `includes/install.php` | Tables (`dbDelta` + option `isudev_shop_stats_db`), retention, daily cleanup |
| `includes/cart.php` | Added, removed, ordered: counted on the server, so ad blockers and lost beacons do not matter |
| `includes/frontend.php` | Page type, watched selectors, tracker script, privacy text |
| `assets/tracker.js` | One beacon per page view, sent when the page is hidden |
| `includes/report.php` | All read queries |
| `includes/names.php` | Shown names of pages, steps, clicks, fields; plain text |
| `includes/orders.php` | Orders and sales per day (`get_order_sums()`, the only direct SQL on order tables, for both storages), shipping, payment, coupons, cities: read from the orders, nothing stored |
| `includes/rest.php` | `GET isudev-shop-stats/v1/report?days&device`: the whole report in one response; `POST …/settings` |
| `includes/screen.php` | Menu, skeleton, script with the first report inline |
| `includes/update-checker.php` | Updates from GitHub releases; only in the release ZIP, the one copy with `vendor/` |
| `src/` → `build/` | The screen: React on `@wordpress/components` (`app.js` state and tabs, `report.js` data and cache, `tabs.js` the report tabs, `hints.js` the rules of "Worth checking" (tests in `src/test/`), `settings.js` the settings form, `parts.js` cards, bars, table, skeleton). **`build/` is committed**, so the plugin installs from git: run `npm run build` before a commit that touches `src/` |

Rules:

- Anonymous sums must stay anonymous: nothing that could point at a person may enter `daily`, and nothing is written to the device without consent.
- Daily `kind` (at most 10 characters): from the browser page, entry, landing, screen, see, pick, gone, time, scroll, speed, click, tap, search, none, lost, field, error; from the collector hour, browser, system, language; from the cart and orders add, remove, order, value, sold; once per visitor (`visitor_rows()`) visitor, reach, deeper, exit, from*, camp*. A new kind goes into `BROWSER_KINDS` (if the browser sends it) and a report.
- `visitors` holds only today and is emptied with its salt by the first request of a new day (`day_salt()`). `add_visitor()` adds the difference between the old and the new state to `daily`, so `exit` rows may go back to 0 and `n` is signed. Never copy the key anywhere else.
- Page HTML is cached: `do_enqueue()` may look at the role (logged-in pages are not cached), never at the IP address. The collector checks both.
- Amounts of money are stored in hundredths.
- Orders and sales on the screen come from `get_order_sums()`: without the statuses WooCommerce → Analytics leaves out, refunds taken off the day of the order (Analytics books them on the day of the refund). The counted `order` and `value` in `daily` only serve sources and the funnel; do not show them as sales.
- A new hint needs a threshold that keeps small numbers silent, and a test.
- The update checker may use only the strategy `latest_release` with a required asset: every other one of the library ends in GitHub's source archive.
- Few tabs: a new report goes into an existing tab, as a view of a `SwitchBox` when it shares the subject.
- Taps on links store the address, not the text: a theme may greet a customer by name.
- "Added" counts placements, not pieces: WooCommerce fires no add hook when the Store API raises the quantity of a line already in the cart. "Sold" counts pieces.
- Testing in headless Chrome: start with `--disable-blink-features=AutomationControlled` and `--user-agent=` as a **launch argument**. `page.setUserAgent()` does not change the beacon's header, and the collector drops "Headless".
- Strings in English; Polish in `languages/`: run `bin/i18n.sh`, translate the new entries in the `.po`, run it again (needs `wp-cli/i18n-command` 2.6 or older). The JSON file name contains a hash of `build/index.js`'s path, not of its content.
- No DataViews: it is not a script WordPress shares, so it would add about half a megabyte for one table.
- `composer check` (phpcs, phpstan), `npm run lint:js`, `npm run test:js`.
- Release: the same version in `isudev-shop-stats.php` (header and `VERSION`), `composer.json`, `package.json`, `readme.txt` (stable tag and changelog), `bin/i18n.sh`, commit, then push tag `v<version>`. GitHub Actions builds the ZIP and the release.
