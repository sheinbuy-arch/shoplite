# ShopLite

[![PHP lint](https://github.com/sheinbuy-arch/shoplite/actions/workflows/php-lint.yml/badge.svg)](https://github.com/sheinbuy-arch/shoplite/actions/workflows/php-lint.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg)](docs/installation.md)

**An open-source, self-hosted alternative to Shopify — rewritten from scratch in PHP + MySQL.**

![Storefront](docs/screenshots/storefront-home.png)

| Product page | Admin dashboard |
| --- | --- |
| ![Product page](docs/screenshots/product-page.png) | ![Admin dashboard](docs/screenshots/admin-dashboard.png) |

No monthly SaaS fees. No platform lock-in. No commission on your sales.
You own your store, your data, and your server.

ShopLite is built for small independent and cross-border sellers who want a real online store they fully control, without paying for a heavy platform or learning a framework. It runs on ordinary shared hosting / a small VPS: upload the files, open the installer, start selling.

> ShopLite is an independent open-source project and is not affiliated with Shopify Inc.

## Features

- **Storefront** — product catalog, collections, variants/SKUs, cart drawer, checkout, customer accounts, blog, pages, search, multi-currency display
- **Admin panel** — dashboard, orders, abandoned checkouts, products, customers, discounts, marketing, analytics, SEO settings, staff accounts with roles
- **Payments** — PayPal, Stripe (including Apple Pay / Google Pay via Stripe), and bank transfer. No payment data is stored on your server
- **Shopify import** — migrate products from an existing Shopify store (tested with ~1,000 products)
- **Themes** — two built-in themes (`default` light, `minimal` black & white), switchable in one click; add your own by dropping a folder into `themes/`
- **Built-in modules** — discounts, gift-with-purchase, bundles, reviews, wishlist, and more, integrated into the system (no app marketplace, no paid add-ons)
- **Lightweight** — pure PHP 7.4+ / MySQL via PDO. No framework, no Composer dependencies, no build step

The storefront is in English (for overseas buyers); the admin panel is currently in Chinese, with internationalization on the roadmap.

## Requirements

- PHP 7.4 or newer (PDO + pdo_mysql, mbstring, curl, gd or imagick)
- MySQL 5.7+ / MariaDB 10.3+
- Apache with `mod_rewrite` (an `.htaccess` is included), or any server that can route to `index.php`
- SQLite is supported for local demo only — use MySQL for a real store

## Installation

Try it locally with Docker (PHP + MySQL, one command):

```bash
git clone https://github.com/sheinbuy-arch/shoplite.git
cd shoplite
docker compose up --build
# then open http://localhost:8080/install.php
```

For production, see the full [installation guide](docs/installation.md).
Also see [theme development](docs/themes.md) and
[migrating from Shopify](docs/shopify-import.md).

1. Download the latest release and upload the files to your web root.
2. Create an empty MySQL database.
3. Visit `https://your-domain/install.php` and follow the installer (database, store name, admin account).
4. **Delete `install.php` and `upgrade.php` after installation.**
5. Log in to the admin panel and add your products, payment methods, and shipping zones.

Upgrading: back up first, overwrite the files (keep `config.php`, `install.lock`, and `uploads/`), visit `/upgrade.php`, then delete `install.php` and `upgrade.php` again.

## Project status

ShopLite is actively maintained by its primary maintainer, with frequent releases driven by feedback from cross-border sellers. Current version: **v1.5.2**. See [CHANGELOG.zh-CN.md](CHANGELOG.zh-CN.md) for the full release history.

## Roadmap

- English admin panel / i18n
- More themes and a theme editor
- Abandoned-checkout email automation
- Additional payment gateways requested by users

## Contributing

Bug reports and feature requests are welcome — please open an issue. Pull requests should be small, focused, and tested against a fresh install. See [CONTRIBUTING.md](CONTRIBUTING.md).

For security issues, please follow [SECURITY.md](SECURITY.md) instead of opening a public issue.

## License

MIT — see [LICENSE](LICENSE).
