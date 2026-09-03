# Lineweb Withdrawal for WooCommerce

A focused, privacy-minimal WooCommerce workflow for receiving electronic contract-withdrawal statements and acknowledging them with a timestamped receipt.

## Product preview

<table>
  <tr>
    <td width="33.33%">
      <img src=".github/assets/readme/withdrawal-form.jpg" alt="Greek electronic contract-withdrawal form" />
    </td>
    <td width="33.33%">
      <img src=".github/assets/readme/review-confirmation.jpg" alt="Withdrawal statement review and confirmation step" />
    </td>
    <td width="33.33%">
      <img src=".github/assets/readme/receipt.jpg" alt="Timestamped withdrawal receipt" />
    </td>
  </tr>
  <tr>
    <td align="center"><sub>Guest-accessible withdrawal form</sub></td>
    <td align="center"><sub>Distinct review and confirmation step</sub></td>
    <td align="center"><sub>Signed, timestamped receipt</sub></td>
  </tr>
</table>

<table>
  <tr>
    <td width="50%">
      <img src=".github/assets/readme/admin-queue.jpg" alt="WooCommerce withdrawal statement queue" />
    </td>
    <td width="50%">
      <img src=".github/assets/readme/admin-detail.jpg" alt="WooCommerce withdrawal statement details" />
    </td>
  </tr>
  <tr>
    <td align="center"><sub>Merchant queue inside WooCommerce</sub></td>
    <td align="center"><sub>Matched-order details and review-only action</sub></td>
  </tr>
</table>

<sub>Screenshots use an isolated Greek WooCommerce demo and entirely synthetic consumer, order, and receipt data.</sub>

## What it does

- Keeps a prominent public action available without login.
- Collects name, order or contract reference, and acknowledgement email.
- Uses a distinct review step and confirmation action.
- Stores an immutable statement snapshot and timestamps.
- Sends the consumer an acknowledgement and notifies the merchant.
- Associates an order only when both its reference and billing email match.
- Supports WooCommerce High-Performance Order Storage (HPOS).
- Exports matching records through WordPress privacy tools.

It does not decide legal eligibility, enforce a calculated deadline, cancel orders, or issue refunds. The software assists implementation and is not legal advice or a compliance guarantee.

## Requirements

- WordPress 6.2 or newer
- WooCommerce 8.2 or newer
- PHP 7.4 or newer

The current release is tested with WordPress through 7.0 and WooCommerce through 11.0.

## Installation

1. Install and activate WooCommerce.
2. Copy `lineweb-withdrawal-for-woocommerce` to `wp-content/plugins/`.
3. Activate the plugin.
4. Confirm that the generated withdrawal page is published and publicly accessible.
5. Run a real email-delivery test before production use.

Activation creates a page containing `[lwfw_withdrawal_form]`. The fixed storefront action and optional order/email shortcuts point to this page.

When upgrading from 1.0.0 or 1.0.1, the plugin updates its managed page automatically. If you added `[lineweb_withdrawal_form]` manually to other pages, widgets or templates, replace it with `[lwfw_withdrawal_form]` when upgrading. Other content is not rewritten.

## Translations

The installable ZIP uses WordPress.org language packs and does not bundle translation files. The Greek catalogue and translation template remain in `languages/` as contribution sources for [translate.wordpress.org](https://translate.wordpress.org/). A language pack becomes available after the translation is approved there; the screenshots show the Greek catalogue in a demo installation.

## Privacy and security

- No telemetry or external API calls.
- No persistent IP address or user-agent storage.
- Nonces on both public steps and merchant actions.
- Short-lived, keyed rate limits and confirmation drafts.
- Generic public behaviour when an order cannot be matched.
- Signed public receipt URLs.
- Receipt records are preserved on uninstall unless the site explicitly opts into deletion.

Store owners must define a suitable retention period and assess erasure requests against their own legal obligations.

## Development

```bash
composer install
composer lint
composer standards
./tools/build-release.sh
```

The release script checks the staged file list and public prefixes before creating a clean ZIP without development dependencies, translations, tests, Git metadata, or private workspace notes. See [tests/README.md](tests/README.md) for disposable WordPress regression tests.

## Licence and authorship

Copyright (C) 2026 Andrew Matia / Lineweb.

Licensed under GPL-2.0-or-later. See `LICENSE`.

Source by [Andrew Matia](https://andrewmatia.eu/) and [Lineweb](https://www.lineweb.gr/).
