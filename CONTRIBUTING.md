# Contributing to VN Speed Optimizer

Thank you for helping improve **VN Speed Optimizer**! Because this plugin is distributed on the official [WordPress.org Plugin Directory](https://wordpress.org/plugins/vn-speed-optimizer/) under **GPL-2.0-or-later**, all contributions must preserve strict WordPress.org security, privacy, and coding standards.

## Reporting Bugs

Before opening an issue, please check existing issues to avoid duplicates. When submitting a bug report, include:

- WordPress version, PHP version (minimum PHP 8.0), and web server (LiteSpeed, Apache, Nginx).
- Active theme and conflicting plugins (especially WooCommerce or caching/minification plugins).
- Exact steps to reproduce the issue, expected vs. actual behavior, and relevant error logs (with secrets or sensitive URLs redacted).

## Submitting Pull Requests

1. Fork the repository and create a topic branch from `main` (e.g., `fix/woo-cache-bypass` or `feat/php84-compat`).
2. Keep pull requests focused on a single bug fix, performance improvement, or documentation update.
3. Run PHP syntax checks across modified files before pushing:
   ```bash
   php -l vn-speed-optimizer.php
   find src -name "*.php" -print0 | xargs -0 -n1 php -l
   ```
4. Test changes on a clean WordPress staging environment (including WooCommerce cart/checkout bypass if cache rules are touched).

## Mandatory WordPress.org Compliance Standards

Every PR must adhere to the following rules:

- **Unique Prefixing:** Always use `VNSPO_` or `vnspo_` for new functions, classes, constants, hooks, options, and REST routes (or the `VNSpeedOptimizer` namespace). Never introduce generic prefixes like `vn_`, `wp_`, or `_`.
- **Input Sanitization & Output Escaping:**
  - Sanitize all inputs (`sanitize_text_field`, `absint`, `esc_url_raw`, or dedicated sanitizers in `src/Services/Admin/SettingsSanitizer.php`).
  - Escape all outputs (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`).
- **Authentication & Authorization:** Protect every admin action, AJAX handler, and REST endpoint with proper WordPress **nonces** (`wp_verify_nonce` / REST `X-WP-Nonce`) and capability checks (`current_user_can( 'manage_options' )`).
- **No Remote PHP Execution:** Never download or execute remote PHP code.
- **Opt-In External Services:** Any integration calling external APIs must remain **disabled (opt-in) by default**, never transmit visitor PII without consent, and be accurately documented in `readme.txt` under `== External Services ==`.
- **Clean Uninstall:** Any new options, transients, or database artifacts must be cleaned up in `uninstall.php`.

## Licensing

By submitting a pull request, you agree that your contributions will be licensed under the same **GPL-2.0-or-later** license as the project. See [LICENSE](LICENSE).
