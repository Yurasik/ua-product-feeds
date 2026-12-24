=== UA Product Feeds for Rozetka, Prom and Google ===
Contributors: iwebdealer
Tags: product feed, woocommerce, rozetka, prom, google merchant center
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Product feeds of your WooCommerce store for Rozetka, Prom and Google Merchant Center: always up to date, with a list of what was left out and why.

== Description ==

Marketplaces take the products of a store from a feed — a file at a permanent address. The plugin builds three of them from your WooCommerce catalogue:

* **Rozetka** — XML (YML) for the seller account;
* **Prom** — XML (YML) for the import by a link;
* **Google Merchant Center** — RSS 2.0; the same file suits the Meta catalogue for Facebook and Instagram.

You paste the address into the account of the marketplace once. After that prices, stock and new products get there by themselves.

= Always up to date =

* A feed is rebuilt a couple of minutes after you change a product, a price or the stock, and every hour — for sales that start and end by date.
* It is built in the background, in steps, so a large catalogue does not run into the time limit of the hosting.
* The new file replaces the old one only when it is complete: a marketplace never gets half a feed.

= You see what did not get in =

WooCommerce → Feeds → “Left out” lists the published products that the marketplaces do not get, each with the reason: no price, no photo, hidden from the catalogue, no manufacturer for Rozetka. Click a product, fix it — and it is in the feed in a couple of minutes.

= What is in a feed =

* Simple and variable products; every variation is an offer of its own, joined into a group.
* The price with VAT, the old price during a sale, the dates of the sale for Google.
* Availability and quantity, photos, description, category, brand, SKU.
* GTIN, EAN or ISBN from the WooCommerce field — only a correct one: Google disapproves products with wrong codes.
* Characteristics — from the attributes of the product.
* The Google category — for the whole store or for each category of products.

= For developers =

Filters let you change any data of an offer (`uapf_offer`, `uapf_params`, `uapf_availability`), change it for one marketplace only (`uapf_feed_offer`), leave products out (`uapf_skip_reason`, `uapf_feed_skip_reason`) and add another marketplace (`uapf_registry`).

The plugin is not affiliated with Rozetka, Prom, Google or Meta. It does not send any data by itself: the marketplaces read the feeds at their addresses, and a feed has only what visitors of the store see anyway.

== Installation ==

1. Install and activate the plugin. WooCommerce must be active.
2. Open WooCommerce → Feeds. The first feeds are ready in a minute or two; “Update now” makes them at once.
3. Fill in “Manufacturer” if some products have no brand — Rozetka needs one.
4. Copy the address of a feed into the account of the marketplace.

== Frequently Asked Questions ==

= Where do I paste the address? =

* Rozetka — check the address in the seller account, “Product management” → “Validator”, then send it to Rozetka to be connected to your seller profile.
* Prom — in the import of products, choose the import by a link.
* Google Merchant Center — “Data sources” → “Add product source” → “Add products from a file”, then paste the link.
* Facebook and Instagram — Commerce Manager → the catalogue → “Data sources” → a data feed with scheduled uploads.

The same steps are under every feed on the page of the plugin.

= Why is a product not in the feed? =

See WooCommerce → Feeds → “Left out”. If the product is not there either, it has been published less than a couple of minutes ago or it is a grouped or an external product — those do not go into feeds.

= Prom shows a product as “not in stock”, but I sell it on backorder =

The format of Prom has only “in stock” and “not in stock”. A product on backorder or a pre-order is not in stock yet, so the feed says so. To change it, use the filter `uapf_feed_offer`.

= How do I leave a product out? =

In the product, on the “Advanced” tab, tick “Do not add to feeds”.

= Can I change the first part of the address? =

Yes, with a filter: `add_filter( 'uapf_base', function () { return 'my-feeds'; } );`

= The address of the feed gives “404 Not Found” =

Most often the server looks for a real file with the .xml extension and does not pass the request to WordPress. Open Settings → Permalinks and press “Save Changes”; if it does not help, ask your hosting to pass addresses with /product-feeds/ to WordPress.

= Does it work with large catalogues? =

Yes. A feed is built in steps in the background, and the next step goes on from the place where the last one stopped.

== Screenshots ==

1. The feeds: addresses, how many products are in each, when it was updated and where to paste the address.
2. Products left out, with the reason.
3. Settings.

== Changelog ==

= 1.0.0 =
* First release.
