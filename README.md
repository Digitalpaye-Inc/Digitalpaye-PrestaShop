# DigitalPaye for PrestaShop

Accept Mobile Money payments (Orange Money, MTN MoMo, Moov Flooz, Wave) on
your PrestaShop store via DigitalPaye. This module mirrors the DigitalPaye
for WooCommerce plugin, adapted to PrestaShop's module architecture.

Compatible with PrestaShop 1.6 through 8.x.

## Installation

1. Zip the `digitalpaye` folder (or use the provided `digitalpaye.zip`) and
   upload it via **Modules → Module Manager → Upload a module**.
2. Once installed, click **Configure** on the DigitalPaye module.
3. Enter your API Public Key and API Secret Key (found in your DigitalPaye
   dashboard under Developer → API Keys).
4. Copy the **Webhook URL** shown at the top of the configuration page into
   your DigitalPaye dashboard (Developer → Webhooks):

   ```
   https://your-shop.com/index.php?fc=module&module=digitalpaye&controller=webhook
   ```

   (PrestaShop may rewrite this to a shorter, "friendly URL" form depending
   on your store's URL settings — the value shown in the module's
   configuration page is always the correct one for your store.)

5. Choose **Sandbox** to test, then switch to **Production** when ready to
   accept real payments.

## How it works

1. At checkout, the customer selects "Mobile Money (Orange, MTN, Wave,
   Flooz)".
2. The module validates the PrestaShop order (state: *Awaiting payment*),
   creates a matching order on DigitalPaye with the cart's line items, and
   redirects the customer to the secure DigitalPaye checkout page.
3. Once paid, DigitalPaye calls the module's webhook, which marks the
   PrestaShop order as paid (state: *Payment accepted*).
4. As a fallback (in case the webhook is delayed), the customer's return to
   the store also double-checks and confirms the payment before showing the
   standard PrestaShop order confirmation page.

## Structure

- `digitalpaye.php` — main module class (install/uninstall, admin settings
  page, payment hooks).
- `classes/DigitalpaySDK.php` — DigitalPaye API client (auth, create order,
  webhook signature verification).
- `controllers/front/payment.php` — initiates the payment (validates the
  order, creates the DigitalPaye order, redirects to checkout).
- `controllers/front/webhook.php` — receives DigitalPaye's payment
  notifications.
- `controllers/front/validation.php` — handles the customer's return from
  the DigitalPaye checkout page.
- `translations/fr.php` — French translations (English is the default).

## Database

The module creates one table, `PREFIX_digitalpaye_order`, mapping a
PrestaShop order to its DigitalPaye order reference. It is kept on
uninstall (transaction history).

## Translations

This module ships with English (default) and French. `Digitalpaye::l()` is
overridden to use a simple, explicit `[source string => translation]` map
(`translations/{iso_code}.php`) rather than PrestaShop's legacy per-file
index-based translation format — easier to audit and to extend with more
languages later (just add `translations/{iso_code}.php` following the same
pattern as `translations/fr.php`).
