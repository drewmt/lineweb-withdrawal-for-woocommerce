# Integration test environment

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

Before WooCommerce 11.0 reaches stable, repeat the same command with
`--blueprint=tests/playground-blueprint-woo-11-beta.json`. That blueprint uses
the official `11.0.0-beta.1` release archive and should be updated or removed
when a newer pre-release or stable build is published.
