=== Eshkolit ===
Contributors: eshkolit
Tags: woocommerce, israel, hebrew, checkout, shabbat
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.2.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce tools for Israeli stores: address autocomplete, phone and ID checks, Shabbat closing, Hebrew search, cancellation form, cookie consent.

== Description ==

Eshkolit (אשכולית) adds the pieces an Israeli WooCommerce store usually has to build by hand. Every part is a module with its own on/off switch, and the settings screen is in Hebrew when your site language is Hebrew.

**Included modules**

* **Israeli addresses** – city and street suggestions at checkout from the official list, with common spellings (ת"א, פ"ת) corrected to the official name.
* **Israeli phone check** – validates Israeli phone numbers at checkout and saves them in one format.
* **Israeli ID number check** – an optional or required ID number field with check-digit validation.
* **Store checklist** – scans the store and lists what is still missing for selling in Israel.
* **Closing on Shabbat and holidays** – no orders from candle lighting until the end of Shabbat or the holiday, with times for your city and a notice saying when ordering reopens.
* **Simple store manager** – a clear Hebrew screen on the front of your site for daily work: sales, products, stock, featured products and orders, with tracking details and a print button for the delivery note.
* **Delivery notes** – a printable delivery note for packing orders, with three black-and-white layouts and an optional order barcode. Print it from the order screen or the orders list. It never shows prices.
* **Cancel transaction (ביטול עסקה)** – a cancellation form with a cancellation window, fee calculation and a log of requests.
* **Cookie consent** – a cookie banner with a real choice. Analytics and marketing code runs only after the visitor agrees. Google Consent Mode is supported.
* **Hebrew product search** – product search that understands Hebrew prefixes and plurals.

**Eshkolit Pro (separate add-on)**

Eshkolit Pro is a separate plugin, sold outside WordPress.org. It adds full address validation, Shabbat-aware delivery dates, privacy requests and retention, and more tabs in the store manager (prices, collections, coupons, categories). Everything listed above works without it.

**Good to know**

* This plugin helps you set things up. It is not legal or tax advice and does not by itself make a store compliant with any law. Check the requirements for your business with a professional.
* Eshkolit does not send your store's or your customers' data to any outside service. The street list is bundled with the plugin.

== Installation ==

1. Make sure WooCommerce is active.
2. Upload the plugin and activate it, or install it from Plugins → Add New.
3. Go to WooCommerce → Settings → Eshkolit (אשכולית) and switch on the modules you want.

== Frequently Asked Questions ==

= Does it work with the block checkout? =

The address and phone modules work with the classic checkout and the block checkout.

= Where is the Print button for the delivery note? =

On the order screen, in the "Delivery note" box at the top of the right-hand column. In the orders list, the Print button is in the Actions column. WooCommerce hides that column by default: click the gear icon at the top right of the orders list and tick "Actions". The layout and the details shown on the note are under WooCommerce → Settings → Eshkolit → Delivery notes.

= Where does the street list come from? =

From the street list published by the Israel Population and Immigration Authority on data.gov.il, bundled in the plugin. See "Third-party data" below.

= What happens to my data if I delete the plugin? =

Eshkolit removes its settings when you delete it. Orders, customers, cancellation requests and privacy records are not deleted.

== External services ==

Eshkolit does not connect to any third-party service, and does not send data from your store to anyone.

* The address autocomplete, the product search and all other modules run on your own server, using data bundled in the plugin.
* The Store checklist makes one request to your own store's home page, to read its public HTML. Nothing leaves your server.
* The Google Consent Mode module only prints the consent defaults that you choose in its settings. It does not load Google Tag Manager or any other external script. Loading your own tag is your decision, with your own account, and is covered by that service's terms.

== Third-party data ==

* Localities and streets: "רשימת רחובות ישראל" (list of streets in Israel), published by the Israel Population and Immigration Authority on the national open data portal, data.gov.il, for free public use. The bundled copy is a snapshot taken in December 2026.
* District of each locality: the geographic dictionary of the Israel Central Bureau of Statistics (cbs.gov.il).
* Holiday dates in data/holidays.json are generated from the Hebrew calendar.

== Changelog ==

= 1.2.12 =
* Hiding sold-out products now filters inside the shop query instead of fetching a list of product ids first (faster on large catalogs).

= 1.2.11 =
* Store manager: order status tabs, order search placeholder and shipping carrier suggestions are now translatable (English source strings).
* Created pages (Store management, Cancel transaction) now use translatable default titles.

= 1.2.10 =
* The readme explains where the delivery note print buttons are, including how to show the Actions column in the orders list.

= 1.2.9 =
* The Print button label is centered in the orders list.

= 1.2.8 =
* Better spacing of the Print button in the orders list.

= 1.2.7 =
* The Print button in the orders list shows its label.

= 1.2.6 =
* Translations now come from translate.wordpress.org; the plugin no longer ships its own translation files.

= 1.2.5 =
* Saving module switches checks the security token explicitly.
* The readme lists the external services (none).

= 1.2.4 =
* The version is shown next to the modules title on the settings page.

= 1.2.3 =
* The version line on the settings page follows the text direction and is easier to read.

= 1.2.2 =
* The plugin version is shown on the settings page.

= 1.2.1 =
* The delivery note box sits higher on the order screen.

= 1.2.0 =
* New "Delivery notes" module: print the delivery note from the WooCommerce order screen and the orders list, without the store manager page. Works with both order storage types.
* Delivery note settings moved to their own section.

= 1.1.1 =
* The delivery note prints from the store manager without opening a new tab.

= 1.1.0 =
* New delivery note: three black-and-white layouts, with switches for SKU, customer note, store logo and an order barcode.

= 1.0.2 =
* Scripts and styles are now printed through WordPress functions.

= 1.0.1 =
* Removed site-specific account changes from the plugin.

= 1.0.0 =
* First public release.
