# IsuDev Shop Stats — for agents

Generic WooCommerce plugin: nothing shop-specific here. A shop adds its selectors through the filters in `README.md`.

| File | What |
| --- | --- |
| `isudev-shop-stats.php` | Header, constants, loads `includes/*.php` |
| `collect.php` | Beacon endpoint, required by the main file for `POST …/isudev-shop-stats/v1/collect` before WooCommerce and the theme load, then exits. **Not a PHP file called directly**: SEO Host's firewall (ModSecurity rule 399822) bans a visitor's IP after ~7 requests to PHP files under `/wp-content/`. Only kinds in `BROWSER_KINDS` |
| `includes/storage.php` | Shared with `collect.php`, which runs while plugins are still loading: **no hooks, nothing from WooCommerce**. Tables, steps, bots, label cleaning, writes |
| `includes/install.php` | Tables (`dbDelta` + option `isudev_shop_stats_db`), retention, daily cleanup |
| `includes/cart.php` | Added, removed, ordered: counted on the server, so ad blockers and lost beacons do not matter |
| `includes/frontend.php` | Page type, watched selectors, tracker script, privacy text |
| `assets/tracker.js` | One beacon per page view, sent when the page is hidden |
| `includes/report.php` | All read queries |
| `includes/screen.php`, `assets/screen.css` | The screen, rendered in PHP |

Rules:

- Anonymous sums must stay anonymous: nothing that could point at a person may enter `daily`, and nothing is written to the device without consent.
- Daily `kind`: page, entry, see, pick, time, click, search, none, field, error, add, remove, order, sold. A new kind goes into `BROWSER_KINDS` (if the browser sends it) and a report.
- "Added" counts placements, not pieces: WooCommerce fires no add hook when the Store API raises the quantity of a line already in the cart. "Sold" counts pieces.
- Testing in headless Chrome: start with `--disable-blink-features=AutomationControlled` and `--user-agent=` as a **launch argument**. `page.setUserAgent()` does not change the beacon's header, and the collector drops "Headless".
- Strings in English; Polish in `languages/`: `wp i18n make-pot . languages/isudev-shop-stats.pot --domain=isudev-shop-stats --exclude=vendor`, update the `.po`, `wp i18n make-mo languages`.
- `composer check` (phpcs, phpstan).
