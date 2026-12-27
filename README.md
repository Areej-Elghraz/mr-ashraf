# MR Ashraf - Laravel Backend

Versioned REST API for [MR Ashraf](https://mrashraf.net), a platform for furniture suppliers and products in Egypt. It serves the public website and mobile app, plus a separate admin dashboard.

## Features

- **Catalog:** suppliers, nested categories, and products with search, filters, ordering, and pagination
- **Content lifecycle:** hide, show, trash, restore, and permanent delete, with an impact check before deletion
- **PDF catalogs:** supplier catalogs generated on demand, with status polling and a verified download
- **Push notifications:** sent through Firebase Cloud Messaging by a scheduled command
- **Admin authentication:** Sanctum session login with email OTP, CSRF protection, and re-confirmation for sensitive actions
- **Password reset:** OTP emails sent through an encrypted queued job
- **Rate limiting:** separate limits for authentication, public reads, and catalog requests
- **Platform content:** hero, about, FAQs, contact information, social links, and app links
- **Safe file cleanup:** orphaned images are quarantined before they are removed

## Tech Stack

| Area | Technology |
|---|---|
| Framework | PHP 8.4+, Laravel 13 |
| Database | MySQL / MariaDB |
| Authentication | Laravel Sanctum |
| Queue and cache | Laravel database drivers |
| PDF rendering | Cloudflare Browser Run, FPDI |
| Push notifications | Firebase Cloud Messaging |
| Testing | PHPUnit |

## Architecture

- **Services** hold the business logic, so controllers stay thin.
- **Form Requests** validate input, and **API Resources** shape responses.
- **Database transactions and locks** protect operations that can run at the same time.
- **Scheduled commands** handle notifications, cleanup, and expired tokens and sessions.

## Getting Started

```bash
git clone https://github.com/Areej-Elghraz/mr-ashraf.git
cd mr-ashraf
composer install
cp .env.example .env
php artisan key:generate
```

Set your database, mail, and `ADMIN_SEED_*` values in `.env`, then run:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Run the background services in separate terminals:

```bash
php artisan queue:work
php artisan schedule:work
```

PDF catalogs and push notifications are off by default. Each one needs its own credentials in `.env`.

## Main API Groups

| Prefix | Purpose |
|---|---|
| `/api/v1/public` | Suppliers, categories, products, notifications, and platform content |
| `/api/v1/auth` | Admin login, OTP, password reset, and account changes |
| `/api/v1/admin` | Catalog and platform management |

## Documentation

- [Frontend API guide](docs/frontend-api/00-overview.md)
- [PDF catalog API](docs/catalog-api.md)
- [Deployment](docs/deployment.md)
- [Postman collection](postman/README.md)

## Tests

```bash
php artisan test
```

The test suite covers authentication, authorization, catalog rules, search, notifications, file handling, and concurrency.

## Author

**Areej Elghraz** - Laravel Backend Developer
[GitHub](https://github.com/Areej-Elghraz) | areejelghraz@gmail.com
