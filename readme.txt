=== HeyTurbine – AI product videos for WooCommerce ===
Contributors: heyturbine
Tags: video, woocommerce, ai, marketing, social media
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn your WooCommerce products into short videos, images and social posts with HeyTurbine.

== Description ==

HeyTurbine adds a HeyTurbine page to your WordPress dashboard. Connect your site once, and HeyTurbine reads your products, learns your brand and helps you make short videos, product images, carousels and captions for social media. You make them on heyturbine.com, which the page opens in a new tab, already signed in to your site's account.

* Make videos from any product in your catalog
* Brand setup from your own site, done for you
* Free sign-up credits to try it; paid plans add more

Works best with WooCommerce. Sites without WooCommerce can still connect: HeyTurbine reads your website instead.

== External services ==

This plugin connects your site to HeyTurbine, a hosted service run by HeyTurbine. Nothing is sent until an administrator clicks "Connect HeyTurbine".

* When you connect: your site address, site name, and the connecting administrator's name and email are sent to HeyTurbine to create the site's HeyTurbine account. HeyTurbine then checks back with your site that the connect came from it. No password is shared.
* Also when you connect, and never before: the plugin's, WordPress's, PHP's and WooCommerce's versions, your site language, when the plugin was activated, and when the HeyTurbine page was opened and which of its notices were shown before connecting. Until you connect these stay on your site; they help HeyTurbine see where setup gets stuck.
* After you connect: HeyTurbine reads the products shown in your shop (name, description, price, categories, tags, link and images), your store currency, and your site name and tagline from an endpoint this plugin adds. Only requests signed with your site's own secret are answered. Orders, customers and other data are never shared.
* Each time you click "Open HeyTurbine": a new browser tab opens https://www.heyturbine.com with a short-lived, single-use sign-in token for your site. Opening the HeyTurbine page in your dashboard sends nothing.
* When you disconnect or delete the plugin: a signed request tells HeyTurbine to forget your site's secret, and whether you disconnected or deleted the plugin. The plugin deletes its copy.
* When you deactivate the plugin on a connected site: a signed request tells HeyTurbine it was deactivated, and how many days it was installed.
* Payments for paid plans are handled by Stripe on HeyTurbine's checkout page, never by this plugin.

HeyTurbine Terms of Service: https://www.heyturbine.com/terms
HeyTurbine Privacy Policy: https://www.heyturbine.com/privacy
Stripe Privacy Policy: https://stripe.com/privacy

You can stop HeyTurbine's access at any time with "Disconnect this site" on the HeyTurbine page, or by deleting the plugin.

== Installation ==

1. Install and activate the plugin.
2. Open HeyTurbine in the dashboard menu and click Connect HeyTurbine.
3. HeyTurbine creates a free account for your site. Click Open HeyTurbine to start making videos in a new tab.

Your site must use https and be reachable from the internet.

== Frequently Asked Questions ==

= Does HeyTurbine change my products? =

No. HeyTurbine only reads your products.

= Is it free? =

You get free credits when you sign up. Paid plans add more credits.

== Changelog ==

= 1.2.0 =
* HeyTurbine opens in its own tab from the Open HeyTurbine button instead of inside the dashboard page.

= 1.1.0 =
* Setup details are sent to HeyTurbine with the Connect request, so HeyTurbine can see where setup gets stuck. Nothing is sent before you connect.

= 1.0.0 =
* First release.
