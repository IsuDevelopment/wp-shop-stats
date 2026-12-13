# IsuDev Shop Stats

First-party statistics for a WooCommerce shop, in wp-admin: where visitors drop off, which products they see, open and buy, what they click, what they search for and where the checkout fails. No external services, no jQuery, page-cache friendly.

WooCommerce → **Shop stats** (capability `view_woocommerce_reports`).

## Install

Download `isudev-shop-stats-<version>.zip` from [Releases](https://github.com/IsuDevelopment/wp-shop-stats/releases) and install it as a plugin; later versions show up on the Plugins screen. Use the release ZIP, not "Download ZIP" of the source, which cannot update itself.

With Composer: add this repository as `vcs` and require `isudev/shop-stats`.

## Two levels of data

| | Anonymous daily sums | Visits |
| --- | --- | --- |
| Who | Everyone except staff and bots | Only with analytics consent |
| What | "Product 12 was opened 40 times on 13 December on phones" | The steps of one visit under a random number |
| On the device | Nothing | Cookie `isudev_ss_visit`, 30 minutes after the last page |
| Kept | 400 days | 60 days |

Never stored: name, email, IP address, user ID, order number. Emails and long numbers typed into the search are masked.

List the cookie in the shop's cookie policy; a suggested text is in Settings → Privacy → Policy guide.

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
