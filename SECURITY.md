# Security Policy

Security is a top priority for **VN Speed Optimizer**. Because caching and optimization plugins interact closely with WordPress rewrite rules, HTML output, REST endpoints, and admin capabilities, we take all vulnerability reports seriously.

## Supported Versions

Only the latest stable release series published on WordPress.org receives security updates.

| Version | Supported |
| :--- | :--- |
| `1.2.x` | Yes |
| `< 1.2.0` | No |

## Reporting a Vulnerability

**Please do NOT report security vulnerabilities through public GitHub issues, pull requests, or WordPress.org support forums.**

Instead, please report them privately using **GitHub Security Advisories**:

- Report privately here: [https://github.com/TranDuy258/vn-speed-optimizer/security/advisories/new](https://github.com/TranDuy258/vn-speed-optimizer/security/advisories/new)

### What to Include in Your Report

To help us reproduce and patch the issue quickly, please include:

- Type of vulnerability (e.g., SSRF, XSS, CSRF, broken access control, privilege escalation, path traversal).
- Affected file paths, functions, hooks, or REST/AJAX endpoints.
- Step-by-step reproduction instructions or a minimal proof-of-concept.
- Affected plugin, WordPress, and PHP versions.

## Disclosure Process

1. We will acknowledge receipt of your private advisory report and evaluate its impact and reproducibility.
2. Once validated, we will develop and test a fix cleanly against WordPress.org security guidelines.
3. A patched release will be published to WordPress.org SVN and mirrored to GitHub Releases, along with appropriate credit if requested.
