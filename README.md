# VN Speed Optimizer

[![WordPress Plugin Version](https://img.shields.io/wordpress/plugin/v/vn-speed-optimizer?label=WordPress.org)](https://wordpress.org/plugins/vn-speed-optimizer/)
[![License: GPL v2 or later](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
[![Requires WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759b.svg)](https://wordpress.org/plugins/vn-speed-optimizer/)
[![Requires PHP](https://img.shields.io/badge/PHP-8.0%2B-777bb4.svg)](https://www.php.net/)

**VN Speed Optimizer** is a local-first, open-source WordPress performance and Core Web Vitals optimization plugin published on the official [WordPress.org Plugin Directory](https://wordpress.org/plugins/vn-speed-optimizer/).

This repository mirrors the official WordPress.org **1.2.2** release exported from:
`https://plugins.svn.wordpress.org/vn-speed-optimizer/tags/1.2.2/`

## Key Features

- **Local-First Page Cache & Purge Controls:** Generates cached HTML locally and clears affected caches after content updates. Includes hardened LiteSpeed/Apache `server-cache-v4` rewrite rules with `Header merge Vary Accept-Encoding`.
- **WooCommerce-Aware Cache Rules:** Automatically bypasses personalized cart, checkout, account, and excluded requests.
- **CSS, JavaScript & Asset Optimization:** Minification, deferred/delayed script loading, 4 Speed Presets, Per-Script Auto-Heal Exclusion, and Safe-Preview rollback.
- **Media & Font Controls:** Configurable lazy loading, YouTube smart facade, font handling, and preload behavior.
- **Closed-Loop Diagnostics & Speed Proof:** Real-data Site Diagnostics, sanitized local RUM hot-path tracking (`vnspo_rum_path_recorded`) feeding adaptive `PreloadQueue` load throttling, and Live TTFB Before/After Speed Proof in WordPress Admin.
- **Database & Technical SEO Tools:** Safe database maintenance actions, technical SEO/schema inspection, WP-CLI purge support, and clean `uninstall.php` cleanup.
- **Optional Opt-In Integrations:** Local optimization works completely offline/independently without any account. Optional remote services (such as VN-Nexus Edge, Speed Radar, WebPageTest, or Google Search Console) are disabled by default and only run upon explicit administrator opt-in.

## Requirements

- **WordPress:** 6.0 or higher (tested up to 7.1)
- **PHP:** 8.0 or higher
- **License:** `GPL-2.0-or-later` (see [LICENSE](LICENSE))

## Installation

### From WordPress.org (Recommended)
1. In your WordPress Admin dashboard, go to **Plugins > Add New**.
2. Search for **VN Speed Optimizer** and click **Install Now**, then **Activate**.
3. Or download directly from [wordpress.org/plugins/vn-speed-optimizer](https://wordpress.org/plugins/vn-speed-optimizer/).

### From GitHub Releases
1. Download the latest archive from the [GitHub Releases](https://github.com/TranDuy258/vn-speed-optimizer/releases) page (ensure the extracted plugin directory is named `vn-speed-optimizer`).
2. Upload via **Plugins > Add New > Upload Plugin** in WordPress Admin and activate.

## Documentation & Scope

- Plugin metadata, full changelog, and external service disclosures: [readme.txt](readme.txt)
- Contribution guidelines and WordPress.org compliance rules: [CONTRIBUTING.md](CONTRIBUTING.md)
- Security reporting policy: [SECURITY.md](SECURITY.md)

> **Scope notice:** This repository contains the GPL-2.0 WordPress.org plugin release only. It does not contain separately operated Worker backends or deployment credentials.
