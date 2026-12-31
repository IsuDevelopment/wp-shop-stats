=== IsuDev Shop Stats ===
Contributors: isudev
Tags: woocommerce, statistics, analytics, funnel, privacy
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.4.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

First-party shop statistics for WooCommerce: drop-off, products, clicks, searches and checkout errors. No external services.

== Description ==

Anonymous daily sums for everyone; the path of a single visit and returning visitors only with consent to analytics. See README.md for details and filters.

== Changelog ==

= 0.4.0 =
* Overview tab: visitors, orders and sales next to the period before, and "Worth checking": sold-out products people still open, products nobody orders, searches without results, errors, payments that fail, slow pages.
* 7 tabs and Settings instead of 9 and Settings: pages are in Traffic, search in Products, the checkout in Path to an order.
* A whole year as a period.
* One number of orders everywhere, read from the orders without cancelled, failed and unpaid ones, after refunds. Before, the tabs showed two different numbers and counted failed payments as sales.
* The product table fits the screen; the most useful columns come first.
* Fixed: updates come only from the release ZIP. Without it in a release the site would install the bare source and stop updating.
* Fixed: in a shop with many products counting stopped in the middle of a busy day.
* Fixed: errors of the classic checkout were cut off and counted as one; now each field counts.
* Fixed: the same field of the billing and the shipping address was listed twice.
* Sources "fb" and "ig" from Meta adverts count as Facebook and Instagram.

= 0.3.0 =
* Settings: accounts (by role) and IP addresses or ranges that are not counted.
* Visitors counted once a day without cookies: path to an order, last page, sources and campaigns with orders and their value now cover everyone. Can be switched off.
* Orders tab, read from the orders: shipping and payment methods, coupons, cities, account or guest.
* Traffic tab: day by day, time of day, first page, browser, system, screen width, language.
* Pages tab: time, scrolling and loading speed, articles, addresses not found.
* Clicks on all links and buttons; products opened when sold out.
* With consent: returning visitors, visits before an order, the first source, products viewed together. Visits are kept for 90 days instead of 60, with one more cookie: isudev_ss_visitor.

= 0.2.1 =
* New versions are offered on the Plugins screen, from GitHub releases.

= 0.2.0 =
* The screen is built from WordPress components: tabs, sorting and search without reloading, skeletons while a period loads.

= 0.1.0 =
* First version.
