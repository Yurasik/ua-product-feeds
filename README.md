# UA Product Feeds for Rozetka, Prom and Google

WordPress plugin: product feeds of a WooCommerce store for Rozetka, Prom and Google Merchant Center (the Google feed also suits the Meta catalogue). Permanent addresses, prices and stock always up to date, and a list of products that were left out with the reason.

What it does, installation and FAQ — in [readme.txt](readme.txt).

- **Requires:** WordPress 6.8, WooCommerce 9.6, PHP 7.4.
- **Feeds:** `/product-feeds/rozetka.xml`, `/product-feeds/prom.xml`, `/product-feeds/google.xml`.
- **Settings:** WooCommerce → Feeds.

## Structure

| File | What is in it |
| --- | --- |
| `inc/feeds.php` | the list of feeds, settings, addresses |
| `inc/products.php` | which products go into feeds and what is taken from a product |
| `inc/writers.php` | the XML of every marketplace, with links to their requirements |
| `inc/build.php` | building in steps in the background, serving the files |
| `inc/admin.php` | WooCommerce → Feeds, the fields of a product and of a category |
| `languages/` | translations; the Ukrainian one is complete |
| `.wordpress-org/` | the icon, the banner and the screenshots for the plugin directory |

## Filters

| Filter | What it changes |
| --- | --- |
| `uapf_offer`, `uapf_params`, `uapf_availability` | data of an offer for all feeds |
| `uapf_feed_offer` | data of an offer for one feed |
| `uapf_skip_reason`, `uapf_feed_skip_reason` | leaves a product out, with a reason |
| `uapf_registry` | adds another marketplace |
| `uapf_base` | the first part of the addresses |

## License

GPL-2.0-or-later. Made by [iWebDealer](https://iwebdealer.com/).
