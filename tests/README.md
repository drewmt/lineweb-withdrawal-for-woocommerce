# Integration test environment

## Automated release regressions

Use Node.js 22 (as in CI) or a compatible Node.js 24 runtime. Playground 3.1.45's native dependency does not support every newer Node major.

Merchant regressions additionally cover combined filters, recorded-local-day boundaries, literal SQL wildcards, malformed input, filter-preserving pagination, CSV quoting/UTF-8/formula prefixes, continuation batches, database failure and export access controls. They use synthetic records and remove them before the public workflow tests.

Run `./tools/test-runtime.sh` from the repository root. It builds the exact staged package and starts a disposable WordPress 7.1 site using Playground CLI 3.1.45, PHP 8.3 and stable WooCommerce. No existing database or production site is used.

The tests cover the canonical shortcode, clean activation, public form rendering, managed-page upgrades, escaped examples, editor markup and backslashes, draft preservation, unrelated pages, reactivation, missing targets, idempotency, failed-write retries and a fresh WordPress request completing the migration. Separate requests exercise nonce rejection, preparation, confirmation, signed receipts, duplicate protection and an unchanged order status. Mail is intercepted at `pre_wp_mail`; no messages are delivered. English fallback and the Greek catalogue loaded from WordPress's language-pack directory are checked. Runtime versions and results are written under `.release/test-results/`. The same suite runs in GitHub Actions.

`tools/check-release.php` checks the staged file allowlist and public class/shortcode prefixes during every release build. Translation sources, tests and all development tools are excluded from the installable ZIP.

The locale check sets `WPLANG` in the disposable site's configuration and supplies the plugin's existing Greek catalogue in WordPress's language-pack directory. It tests real WordPress translation loading without downloading unrelated core, theme or plugin translations, whose availability is outside this plugin's control.

## Manual workflow checks

The Playground blueprint starts a disposable WordPress site, installs the current stable WooCommerce release, enables HPOS, creates one synthetic order, mounts this plugin, selects Greek, activates both plugins, and opens the public withdrawal page.

From the repository root:

```bash
npx @wp-playground/cli@latest server \
  --port=9407 \
  --mount=.:/wordpress/wp-content/plugins/lineweb-withdrawal-for-woocommerce \
  --blueprint=tests/playground-blueprint.json
```

Manual release validation must cover:

1. Guest access to the initial form.
2. Greek public labels and the distinct confirmation step.
3. Invalid nonce and invalid input handling.
4. Successful receipt creation and acknowledgement attempt.
5. No order-status, stock, payment, or refund mutation.
6. Safe behaviour for an unknown order reference.
7. Merchant record display and mark-reviewed action.
8. HPOS enabled and disabled.

Use synthetic names, email addresses, and orders only.

For Greek validation before a WordPress.org language pack is approved, compile the repository's catalogue and install it at `wp-content/languages/plugins/lineweb-withdrawal-for-woocommerce-el.mo` in the disposable site. Do not copy translation catalogues into the installable ZIP. Also test English fallback without a language pack.

The `playground-blueprint-woo-11-beta.json` blueprint is retained only to
reproduce the original WooCommerce 11.0.0-beta.1 validation. Current release
validation uses stable WooCommerce through the automated suite above.
