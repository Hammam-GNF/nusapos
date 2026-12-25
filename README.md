# NusaPOS

NusaPOS is a web-based Point of Sale (POS) and inventory management system designed for small and medium retail businesses.

Built with Laravel, Livewire, and MySQL, NusaPOS integrates sales, procurement, inventory, cashier operations, expenses, and business reporting into a single application.

## Project Overview

NusaPOS is developed as both a practical retail management application and a portfolio project focused on real-world business workflows, maintainable architecture, and automated testing.

The application follows a single-business installation model, with store-level data scoping to support future outlet expansion.

## Application Screenshots

Screenshots below use fictional demo data to showcase the main retail workflows.

### Dashboard

![NusaPOS Dashboard](docs/screenshots/01-dashboard.png)

### Point of Sale

![Point of Sale](docs/screenshots/02-pos.png)

### Inventory Overview

![Inventory Overview](docs/screenshots/03-inventory.png)

### Procurement

![Purchase Order Management](docs/screenshots/04-procurement.png)

### Sales Report

![Sales Report](docs/screenshots/05-sales-report.png)

### Profit Report

![Profit Report](docs/screenshots/06-profit-report.png)

## Core Features

### Business and User Management
- Business and store setup
- Role-based access for owners, administrators, and cashiers
- User management and authorization
- Store-scoped business operations

### Product Catalog
- Product management
- Category, brand, and unit management
- Product activation and deactivation

### Procurement
- Purchase order management
- Goods receipt processing
- Partial and complete purchase receiving
- Inventory updates based on received goods

### Inventory
- Store-level stock management
- Stock adjustments
- Stock movement history
- Weighted average inventory costing
- Inventory valuation

### Point of Sale
- Product selection and shopping cart
- Sales checkout
- Payment method management
- Cash payment and change calculation
- Sales returns
- Transaction history and invoice printing

### Customer Management
- Customer records
- Customer selection during checkout
- Walk-in customer transactions

### Cashier Shifts
- Shift opening and closing
- Opening cash balance
- Cash reconciliation
- Shift history

### Expenses and Reporting
- Business expense management
- Sales reporting
- Inventory reporting
- Profit reporting
- Dashboard metrics

## Technology Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.3, Laravel 13 |
| Frontend | Livewire 3, Laravel Volt |
| Styling | Tailwind CSS |
| Database | MySQL |
| Build Tool | Vite 8 |
| Testing | PHPUnit |
| Version Control | Git and GitHub |
| Continuous Integration | GitHub Actions |

## Architecture

NusaPOS follows a modular monolith architecture within the Laravel ecosystem.

Business logic is organized by domain, with dedicated services responsible for critical workflows such as checkout, inventory processing, procurement, and reporting.

Key architectural decisions include:

- Store-scoped data access
- Role-based authorization
- Database transactions for critical operations
- Inventory movement tracking
- Integer-based monetary values in Indonesian Rupiah
- Decimal-based product quantities
- Automated feature testing

## Business Rules

- Each installation represents one business.
- Business operations are scoped to the relevant store.
- Monetary values are stored as integers in Rupiah.
- Product quantities support up to three decimal places.
- Inventory costs are calculated using weighted average costing.
- Cashier sales operations require an active cashier shift.
- Critical inventory and sales operations use database transactions.

## Requirements

- PHP 8.3 or higher, compatible with the project's Composer constraints
- Composer 2
- Node.js 22 and npm
- MySQL
- Git

For automated testing, SQLite support is also required.

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/Hammam-GNF/nusapos.git
cd nusapos
git switch develop
```

### 2. Install PHP dependencies

```bash
composer install
```

### 3. Configure the environment

Copy the example environment file:

```bash
cp .env.example .env
```

On Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

Create a MySQL database named `nusapos` and update the following values in `.env` according to your local database configuration:

```env
APP_NAME=NusaPOS
APP_URL=http://localhost:8000
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nusapos
DB_USERNAME=root
DB_PASSWORD=
```

Adjust the database credentials to match your local environment.

### 4. Generate the application key

```bash
php artisan key:generate
```

### 5. Run migrations and seeders

```bash
php artisan migrate --seed
```

The default seeders initialize roles, units, and payment methods.

### 6. Create the initial Owner account

Public registration is disabled. After running the database seeders, create the initial Owner account using Laravel Tinker.

Start Tinker:

```bash
php artisan tinker
```

Run the following commands interactively:

```php
$role = \App\Models\Role::where('slug', 'owner')->firstOrFail();

$password = \Laravel\Prompts\password('Enter the Owner password', required: true);

$owner = \App\Models\User::create([
    'name' => 'Business Owner',
    'email' => 'owner@example.com',
    'password' => $password,
    'role_id' => $role->id,
    'store_id' => null,
    'is_active' => true,
]);

$owner->forceFill([
    'email_verified_at' => now(),
])->save();

unset($password);
```

Replace the name and email address with your own values before creating the account.

The password is entered interactively and hashed by the User model. The account is marked as verified for local development.

Exit Tinker:

```php
exit
```

Log in using the newly created Owner account. The application will redirect the Owner to Store Setup before allowing access to the dashboard.

This procedure is intended for local development. Do not use example credentials or manually bypass email verification in a production environment.

### 7. Install frontend dependencies

```bash
npm ci
npm run build
```

On Windows PowerShell, if script execution restrictions block npm:

```powershell
npm.cmd ci
npm.cmd run build
```

### 8. Start the application

```bash
php artisan serve
```

Open the application at:

http://localhost:8000

## Development

For the local development workflow:

```bash
php artisan dev
```

This command starts the development processes configured by the project.

## Automated Testing

Run the complete test suite:

```bash
php artisan test
```

The test configuration uses an in-memory SQLite database to isolate automated tests from the local MySQL database.

The test suite covers business workflows including:

- Authorization
- Product management
- Procurement
- Inventory
- Sales and checkout
- Cashier shifts
- Reporting

## Project Status

NusaPOS is under active development.

The core retail workflows have been implemented, including procurement, inventory management, POS transactions, cashier shifts, expenses, and reporting.
