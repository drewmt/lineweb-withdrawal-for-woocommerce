# Lineweb Withdrawal for WooCommerce

A focused, privacy-minimal WooCommerce workflow for receiving electronic contract-withdrawal statements and acknowledging them with a timestamped receipt.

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

The first release is tested with WordPress through 7.0 and WooCommerce through 10.9. WooCommerce 11.0 beta compatibility is tracked separately until the stable release is available.

## Installation

1. Install and activate WooCommerce.
2. Copy `lineweb-withdrawal-for-woocommerce` to `wp-content/plugins/`.
3. Activate the plugin.
4. Confirm that the generated withdrawal page is published and publicly accessible.
5. Run a real email-delivery test before production use.

Activation creates a page containing `[lineweb_withdrawal_form]`. The fixed storefront action and optional order/email shortcuts point to this page.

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

The release script creates a clean ZIP without development dependencies, tests, Git metadata, or private workspace notes.

## Licence and authorship

Copyright (C) 2026 Andrew Matia / Lineweb.

Licensed under GPL-2.0-or-later. See `LICENSE`.

Source by [Andrew Matia](https://andrewmatia.eu/) and [Lineweb](https://www.lineweb.gr/).
