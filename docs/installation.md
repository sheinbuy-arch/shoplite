# Installation

## Option A — Docker (local demo)

```bash
git clone https://github.com/sheinbuy-arch/shoplite.git
cd shoplite
docker compose up --build
```

Open <http://localhost:8080/install.php> and enter database host `db`,
database `shoplite`, user `shoplite`, password `shoplite-demo`.

## Option B — Shared hosting / VPS (production)

Requirements: PHP 7.4+ (PDO + pdo_mysql, mbstring, curl, gd), MySQL 5.7+,
Apache with `mod_rewrite` (or equivalent routing to `index.php`).

1. Create an empty MySQL database and user.
2. Upload all files to your web root.
3. Make sure `uploads/` is writable by the web server (755/775, owned by the PHP user).
4. Visit `https://your-domain/install.php` and complete the installer.
5. **Delete `install.php` and `upgrade.php`.** Leaving them in place is a security risk.
6. In the admin panel, configure payments (PayPal / Stripe / bank transfer),
   shipping zones, taxes, and your store currency before taking real orders.

## Upgrading

1. Back up your database and files.
2. Overwrite the code, keeping `config.php`, `install.lock`, and `uploads/`.
3. Visit `/upgrade.php` and confirm the upgrade (it is idempotent).
4. Delete `install.php` and `upgrade.php` again.

## Troubleshooting

- **Permission denied after upload** — set directories to 755 and files to 644,
  owned by the web-server user (often `www` or `www-data`).
- **Blank page** — check the PHP error log; most often a missing extension
  (`pdo_mysql`, `mbstring`, `gd`) or an old PHP version.
- **Pretty URLs 404** — `mod_rewrite` is off or `.htaccess` overrides are disabled.
