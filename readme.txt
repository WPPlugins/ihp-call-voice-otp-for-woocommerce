=== IHP Call — Voice & OTP for WooCommerce ===
Contributors: bdit247, bditzone, ihpbd
Tags: woocommerce, voice call, otp, cod, order confirmation
Requires at least: 5.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automated voice call order confirmation, admin multi-phone alerts, and Cash on Delivery (COD) voice OTP verification for WooCommerce.

== Description ==

**IHP Call** brings reliable, high-deliverability automated phone voice calls to your WooCommerce store. Eliminate fake orders, speed up order confirmations, and verify Cash on Delivery (COD) customers effortlessly via crystal-clear automated voice phone calls powered by the IHP Cloud Voice API.

### Key Features:
* **Automated Customer Order Confirmation Calls:** Automatically trigger a phone call to customers when a new order is placed (or status changed to Processing/Pending). Customise dynamic speech templates using placeholders like `{customer_name}`, `{order_id}`, `{order_total}`, `{store_name}`, and more.
* **Auto Order Status Update on Answered:** Automatically transition order status (e.g. from Pending to Processing, or to a custom status) as soon as the customer answers the phone call!
* **Admin Multi-Phone Voice Alerts:** Receive instant phone calls whenever a customer places an order on your store. Support for multiple comma-separated administrator mobile numbers with custom speech messages.
* **Cash on Delivery (COD) Checkout Voice OTP:** Stop bogus and fake COD orders! Sends a 4-to-6 digit voice OTP call directly to the customer's phone during checkout before they can place a COD order.
* **Human-like Neural Voice Personas:** Choose from multiple high-quality natural voices (female and male) with speech rate control.
* **Real-time Live Call Logs & Status Badges:** View detailed call histories, duration, audio links, and delivery statuses directly inside your WordPress dashboard with 10-second AJAX live syncing and WooCommerce Order Edit screen meta box badges.
* **Direct IHP Account Balance Widget:** Check your available IHP voice credit balance directly from your WordPress admin navigation bar.
* **High Performance Order Storage (HPOS) Ready:** 100% compatible with WooCommerce HPOS and Modern Block Checkouts.

== Installation ==

1. Upload the `ihp-call-voice-otp-for-woocommerce` folder to your `/wp-content/plugins/` directory, or install the `.zip` archive via **Plugins > Add New > Upload Plugin** in WordPress.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Obtain your API Key and Secret from the [IHP Voice Portal](https://call.ihp.bd).
4. Navigate to **IHP Call > Settings** in your WordPress dashboard.
5. Enter your API Key, API Secret, and save settings.
6. Configure your voice messages, order trigger statuses, and COD OTP settings.

== Frequently Asked Questions ==

= Do I need an IHP Voice account to use this plugin? =
Yes. You need an active account and API credentials from [call.ihp.bd](https://call.ihp.bd) to send automated voice calls.


= Can I use custom Bengali or English voice templates? =
Yes! You can customize voice templates in English, Bengali, or any supported language directly from the plugin settings page.

= Can I notify multiple store admins when an order is placed? =
Yes. Under the **Admin Notification** tab, you can enter multiple admin mobile numbers separated by commas (e.g., `017XXXXXXXX, 018XXXXXXXX`). All numbers will receive an automated phone call alert when an order is placed.

= Does this plugin support WooCommerce High-Performance Order Storage (HPOS)? =
Yes! IHP Call is fully compatible with WooCommerce HPOS (custom order tables) and Cart/Checkout Blocks.

= How does COD Voice OTP work? =
When a customer selects Cash on Delivery (COD) on checkout, a "Send Voice OTP" button appears. Clicking it initiates an automated voice call reading out a secure verification code that the customer must enter to finalize the order.

== External services ==

This plugin connects to the external **IHP Call Cloud Voice API** (`https://call.ihp.bd/api/v1`) to dispatch automated voice calls, generate Text-to-Speech (TTS) audio, send Voice OTPs, and check your account balance and call status.

* **What data is sent and when:** Customer phone number, customer name, order ID, order total, store name, and Voice OTP code (when COD Voice OTP is enabled) are transmitted securely over HTTPS to `call.ihp.bd` only when an order status trigger fires, an admin alert is triggered, a store admin sends a test/manual call, or a customer requests a checkout Voice OTP.
* **Service Provider:** IHP Call (`https://call.ihp.bd`)
* **Terms of Service:** https://call.ihp.bd/terms.php
* **Privacy Policy:** https://call.ihp.bd/privacy.php

== Screenshots ==

1. Plugin settings page with API configuration and live balance check.
2. Customer order confirmation call settings and template editor.
3. Admin voice notification tab with multi-number support.
4. Cash on Delivery (COD) checkout voice OTP settings.
5. Real-time call logs table with instant audio playback and status filter.
6. Live Test Call page to verify voice delivery and caller ID in real time.

== Changelog ==

= 1.1.1 =
* Added `Requires Plugins: woocommerce` header and updated prefixing to `ihpcall_` / `IHPCall_` across all symbols, options, hooks, and assets.
* Fixed database table creation with `dbDelta()` (removed `IF NOT EXISTS`) and removed unnecessary `load_plugin_textdomain()`.
* Added `wp_unslash()` sanitization for form/AJAX inputs and documented external service Terms & Privacy Policy links.

= 1.1.0 =
* Added Admin Voice Notification tab supporting multiple admin phone numbers.
* Added Auto Order Status Update when customer answers the order confirmation call.
* Added live Call Logs shortcut button in the header bar.
* Added comprehensive English in-dashboard Guides & Documentation page.
* Fully localized interface adhering to WordPress.org standards.
* Added WooCommerce HPOS and Block Checkout compatibility.

= 1.0.0 =
* Initial release: Automated voice calls for WooCommerce order confirmations, COD Voice OTP verification, and live call logs.

== Upgrade Notice ==

= 1.1.0 =
Upgrade to 1.1.0 to get Admin voice notifications, automatic order status updates on answered calls, and improved dashboard logging.

