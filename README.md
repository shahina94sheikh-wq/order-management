# Order Management API

Laravel 11 REST API using Sanctum bearer tokens, MySQL, and PHP 8.2 or newer. This repository provides an API, not a browser-based management UI.

## Setup

### Requirements

- PHP 8.2+ with `pdo_mysql`, OpenSSL, Mbstring, and XML extensions enabled
- Composer
- MySQL

### Install

1. Create a MySQL database:

   ```sql
   CREATE DATABASE order_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. Copy the example environment file and set your database credentials:

   ```powershell
   Copy-Item .env.example .env
   ```

   Edit `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` as needed. Set `PAYMENT_WEBHOOK_SECRET` to a private random value before using the payment webhook.

3. Install dependencies, generate the application key, and create the schema:

   ```powershell
   composer install
   php artisan key:generate
   php artisan migrate --seed
   ```

   The seeder creates local demo users and sample products. Demo user passwords come from [UserFactory.php](./database/factories/UserFactory.php); do not use demo credentials outside local development.

4. Start the API:

   ```powershell
   php artisan serve
   ```

   The base URL is `http://127.0.0.1:8000`. Start a queue worker in another terminal to send confirmation emails:

   ```powershell
   php artisan queue:work --tries=3
   ```

   To run scheduled stale-order cancellation locally, start the scheduler in another terminal:

   ```powershell
   php artisan schedule:work
   ```

   In production, configure the Laravel scheduler to run `php artisan schedule:run` every minute.

The example environment uses the `log` mailer and database queue/cache. API session storage defaults to files, so API requests do not require a MySQL `sessions` table.

## API usage

Use `Accept: application/json` and `Content-Type: application/json` for JSON requests. Authenticated endpoints require:

```text
Authorization: Bearer <token>
```

Register or log in to receive a token. Public registration always creates a customer; admin accounts are created through trusted seeding/administration.

| Method | Endpoint | Access | Purpose |
| --- | --- | --- | --- |
| `POST` | `/api/register` | Public | Register a customer |
| `POST` | `/api/login` | Public | Get a Sanctum token |
| `POST` | `/api/logout` | Authenticated | Revoke the current token |
| `GET` | `/api/products?search=term&per_page=15` | Authenticated | List products; customers see active products, admins see all non-deleted products |
| `POST` | `/api/products` | Admin | Create a product |
| `PUT`, `PATCH` | `/api/products/{product}` | Admin | Update a product |
| `DELETE` | `/api/products/{product}` | Admin | Soft-delete a product |
| `GET` | `/api/orders` | Authenticated | List own orders; admins see all orders |
| `POST` | `/api/orders` | Customer | Place an order |
| `GET` | `/api/orders/{order}` | Admin or owner | View an order |
| `POST` | `/api/webhooks/payment` | Payment provider | Verify signature and mark an order paid |
| `GET` | `/api/reports/top-products?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` | Admin | Top five paid/shipped products by quantity |

### Request examples

Register:

```json
{
  "name": "Customer",
  "email": "customer@example.com",
  "password": "change-this-password",
  "password_confirmation": "change-this-password"
}
```

Login:

```json
{
  "email": "customer@example.com",
  "password": "change-this-password"
}
```

Create a product (admin):

```json
{
  "name": "Sample product",
  "sku": "SAMPLE-001",
  "price": 19.99,
  "stock_quantity": 10,
  "status": "active"
}
```

Place an order (customer):

```json
{
  "items": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 2, "quantity": 1 }
  ]
}
```

Payment webhook body:

```json
{
  "order_id": 1,
  "transaction_id": "payment-provider-transaction-id"
}
```

For the webhook, `X-Signature` must be the lowercase hexadecimal HMAC-SHA256 of the **exact raw JSON request body**, using `PAYMENT_WEBHOOK_SECRET` as the key. Send the same order and transaction ID again to safely retry; duplicate processing is idempotent.

Validation errors return HTTP 422 with `message` and `errors`. An order with insufficient stock is rejected without changing inventory. Product/order responses use API Resources.

## Tests

Run the PHPUnit suite:

```powershell
php artisan test
```

The test configuration uses an in-memory SQLite database; enable PHP's `pdo_sqlite` extension to run the suite.
