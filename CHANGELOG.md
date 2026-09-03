# Changelog

All notable changes to this project are documented here.

## 1.0.2 - 2026-09-03

- Standardized the public shortcode as `[lwfw_withdrawal_form]`.
- Upgraded the plugin-managed page while preserving merchant content, escaped examples and publication status. Manually embedded legacy shortcodes elsewhere require replacement when upgrading.
- Excluded translation files from the installable ZIP in favor of WordPress.org language packs; translation sources remain available in the repository.
- Added staged-package checks and WordPress runtime regression coverage for clean activation and upgrades.
- Verified compatibility with WordPress 7.1.

## 1.0.1 - 2026-08-16

- Added the complete public and merchant workflow screenshot gallery to the GitHub README.
- Hardened the explicitly enabled uninstall cleanup with WordPress's identifier placeholder.
- Validated clean activation and public form rendering with WooCommerce 11.0.1.

## 1.0.0 - 2026-07-18

- Initial public two-step withdrawal statement workflow.
- Added timestamped public receipt and customer acknowledgement email.
- Added merchant notification and WooCommerce administration records.
- Added privacy-safe order matching, internal order notes, and HPOS support.
- Added WordPress personal-data export and suggested privacy-policy content.
- Added bounded acknowledgement retries without telemetry or persistent request fingerprinting.
