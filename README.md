# IsuDev Shop Stats

First-party statistics for a WooCommerce shop, in wp-admin: where visitors drop off, which products they see, open and buy, what they click, what they search for and where the checkout fails. No external services, no jQuery, page-cache friendly.

WooCommerce → **Shop stats** (capability `view_woocommerce_reports`).

## Install

Download `isudev-shop-stats-<version>.zip` from [Releases](https://github.com/IsuDevelopment/wp-shop-stats/releases) and install it as a plugin; later versions show up on the Plugins screen. Use the release ZIP, not "Download ZIP" of the source, which cannot update itself.

With Composer: add this repository as `vcs` and require `isudev/shop-stats`.

## What is collected

| | Anonymous daily sums | Visitors of today | Visits |
| --- | --- | --- | --- |
| Who | Everyone not left out in the settings | The same, unless switched off or the browser sends Do Not Track / Global Privacy Control | Only with analytics consent |
| What | "Product 12 was opened 40 times on 13 December on phones" | How far a visitor got today, only to count each one once | The steps of one visit under a random number, and whether the same browser came back |
| On the device | Nothing | Nothing | Cookies `isudev_ss_visit` (30 minutes after the last page) and `isudev_ss_visitor` (90 days) |
| Kept | 400 days | Until the day ends | 90 days |

The key of a visitor is a hash of the IP address and the browser name with a random salt. The salt and the keys are deleted when the day ends, so nobody can be recognised on another day. Until then the key is personal data under the GDPR: describe it in the privacy policy, or switch it off in **Settings** → "Count every visitor once a day"; then visitors, the path to an order and sources cover only visits with consent.

Never stored: name, email, IP address, user ID, order number. Emails and long numbers typed into the search are masked.

Shipping and payment methods, coupons and cities are not collected: the Orders tab reads them from the shop's orders each time.

List the cookies in the shop's cookie policy; a suggested text is in Settings → Privacy → Policy guide.

## Who is not counted

WooCommerce → Shop stats → **Settings**:

- Accounts by role. Until somebody saves the settings: every role that can edit posts or manage the shop.
- IP addresses and ranges (`203.0.113.7`, `203.0.113.0/24`, `2001:db8::/64`), also without logging in. Behind Cloudflare the visitor's own address is used; another proxy has to pass it on as `REMOTE_ADDR`.

Both also leave out orders, on the Orders tab backwards too. Sums that were already counted stay.

## Consent

Works with [IsuDev Consent](https://github.com/IsuDevelopment/wp-consent) out of the box. With another banner call `window.isudevShopStats.consent( true )` after consent and `consent( false )` when it is withdrawn.

## Adapting to a theme

Woo's own product cards, related products, cart and checkout work at once. Own markup is added with one filter; names shown in the reports with another:

```php
add_filter( 'isudev_shop_stats_watched', function ( array $watched ): array {
	$watched['cards']  .= ', .my-card';                        // Product card: data-product-id or class post-123.
	$watched['places'] += [ '.my-upsell-row' => 'upsell-row' ]; // Where a card is.
	$watched['clicks'][] = [ '.my-size-button', 'size', 'text' ]; // Selector, name, '' | 'text' | 'value'.
	$watched['errors'] .= ', .my-error';
	return $watched;
} );

add_filter( 'isudev_shop_stats_names', fn( array $names ) => [ 'size' => 'Size' ] + $names );
```

From a script: `window.isudevShopStats?.click( name, value, productId )` and `window.isudevShopStats?.search( term, hits )` for a live search.

## Requirements

PHP 8.2, WordPress 7.0, WooCommerce 9. The counter is a POST to `/wp-json/isudev-shop-stats/v1/collect`; a firewall must let it through. The screen shows the address when nothing is counted.
