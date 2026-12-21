# NusaPOS — Database Design

**Document Version:** 0.1
**Project:** NusaPOS
**Architecture:** Laravel Modular Monolith
**Database:** MySQL
**Status:** Initial Design

---

## 1. Overview

Dokumen ini menjelaskan rancangan database awal untuk NusaPOS, sebuah aplikasi Point of Sale (POS) berbasis web yang ditujukan untuk UMKM retail.

Database dirancang untuk mendukung aktivitas operasional bisnis, meliputi:

- Authentication and Authorization
- Business Management
- Product Catalog
- Procurement
- Inventory Management
- Customer Management
- POS and Sales
- Payment Management
- Sales Return
- Reporting

Rancangan ini menggunakan pendekatan modular monolith dengan Laravel dan MySQL.

MVP dimulai dengan satu outlet, tetapi struktur database dirancang agar dapat dikembangkan untuk mendukung beberapa outlet di masa mendatang.

## 2. Database Design Principles

| Aspect | Decision |
|---|---|
| Database Engine | MySQL |
| Primary Key | BIGINT UNSIGNED |
| Foreign Key | BIGINT UNSIGNED |
| Currency | BIGINT UNSIGNED, Rupiah |
| Quantity | DECIMAL(14,3) |
| Timestamp | created_at and updated_at |
| Timezone | Asia/Jakarta |
| Initial Outlet | Single outlet |
| Multi-outlet Readiness | Supported by store_id |
| Product Catalog | Shared across outlets |
| Inventory | Separated by outlet |
| SKU | Globally unique |
| Negative Stock | Not allowed |
| Transaction History | Preserved |
| Authorization | Role-based using Laravel Gates and Policies |

### 2.1 Currency

Semua nilai uang disimpan sebagai integer Rupiah.

Contoh:

- Rp3.500 disimpan sebagai `3500`.
- Rp15.000 disimpan sebagai `15000`.
- Rp1.500.000 disimpan sebagai `1500000`.

Hindari penggunaan FLOAT atau DOUBLE untuk perhitungan uang.

### 2.2 Quantity

Kuantitas menggunakan DECIMAL(14,3) agar dapat mendukung produk yang dijual berdasarkan satuan maupun berat dan volume.

Contoh:

| Product | Unit | Quantity |
|---|---|---:|
| Indomie | pcs | 10.000 |
| Rice | kg | 2.500 |
| Cooking Oil | liter | 1.500 |
| Sugar | kg | 0.750 |

### 2.3 Primary Keys

Semua tabel menggunakan BIGINT UNSIGNED sebagai primary key dengan auto increment.

### 2.4 Timestamps

Tabel operasional menggunakan:

- created_at
- updated_at

Tabel histori yang bersifat append-only dapat menggunakan created_at tanpa updated_at.

---

# 3. Entity Relationship Overview

## 3.1 Authentication and Authorization

```mermaid
erDiagram
    ROLES ||--o{ USERS : has
    STORES o|--o{ USERS : employs
```

## 3.2 Product Catalog

```mermaid
erDiagram
    CATEGORIES o|--o{ PRODUCTS : categorizes
    BRANDS o|--o{ PRODUCTS : identifies
    UNITS ||--o{ PRODUCTS : measures
```

## 3.3 Procurement and Inventory

```mermaid
erDiagram
    STORES ||--o{ PURCHASES : receives
    SUPPLIERS ||--o{ PURCHASES : supplies
    USERS ||--o{ PURCHASES : creates

    PURCHASES ||--|{ PURCHASE_ITEMS : contains
    PRODUCTS ||--o{ PURCHASE_ITEMS : purchased

    PURCHASES ||--o{ GOODS_RECEIPTS : has
    USERS ||--o{ GOODS_RECEIPTS : receives
    GOODS_RECEIPTS ||--|{ GOODS_RECEIPT_ITEMS : contains
    PURCHASE_ITEMS ||--o{ GOODS_RECEIPT_ITEMS : received

    STORES ||--o{ INVENTORY_STOCKS : owns
    PRODUCTS ||--o{ INVENTORY_STOCKS : has

    STORES ||--o{ STOCK_MOVEMENTS : records
    PRODUCTS ||--o{ STOCK_MOVEMENTS : tracks
    USERS o|--o{ STOCK_MOVEMENTS : creates
```

## 3.4 Sales and Payment

```mermaid
erDiagram
    STORES ||--o{ SALES : records
    USERS ||--o{ SALES : processes
    CUSTOMERS o|--o{ SALES : makes

    SALES ||--|{ SALE_ITEMS : contains
    PRODUCTS ||--o{ SALE_ITEMS : references

    SALES ||--o{ PAYMENTS : receives
    PAYMENT_METHODS ||--o{ PAYMENTS : uses
```

## 3.5 Sales Return

```mermaid
erDiagram
    SALES ||--o{ SALES_RETURNS : has
    USERS ||--o{ SALES_RETURNS : processes

    SALES_RETURNS ||--|{ SALES_RETURN_ITEMS : contains
    SALE_ITEMS ||--o{ SALES_RETURN_ITEMS : references
```

---

# 4. Table Definitions

## A. Authentication and Authorization

### 4.1 roles

Stores available user roles.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(50) | UNIQUE, NOT NULL |
| display_name | VARCHAR(100) | NOT NULL |
| description | TEXT | NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Initial roles:

- owner
- admin
- cashier

A user has one role in the initial implementation.

### 4.2 users

Stores application user accounts.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| store_id | BIGINT UNSIGNED | FK, NULL |
| role_id | BIGINT UNSIGNED | FK, NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| email | VARCHAR(255) | UNIQUE, NOT NULL |
| password | VARCHAR(255) | NOT NULL |
| email_verified_at | TIMESTAMP | NULL |
| is_active | BOOLEAN | DEFAULT TRUE |
| remember_token | VARCHAR(100) | NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- Owner may have a NULL store_id because owner access is business-wide.
- Admin and Cashier must be assigned to a store.
- User role and store assignment must be validated by application logic.
- Inactive users cannot access the application.

---

## B. Business Management

### 4.3 stores

Stores business outlet information.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(255) | NOT NULL |
| code | VARCHAR(50) | UNIQUE, NOT NULL |
| address | TEXT | NULL |
| phone | VARCHAR(30) | NULL |
| email | VARCHAR(255) | NULL |
| logo | VARCHAR(255) | NULL |
| timezone | VARCHAR(100) | DEFAULT Asia/Jakarta |
| is_active | BOOLEAN | DEFAULT TRUE |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- The MVP initially uses one active store.
- Store code must be unique.
- Store records should not be deleted if they have operational transactions.

---

## C. Product Catalog

### 4.4 categories

Stores product categories.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(100) | NOT NULL |
| slug | VARCHAR(120) | UNIQUE, NOT NULL |
| description | TEXT | NULL |
| is_active | BOOLEAN | DEFAULT TRUE |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

### 4.5 brands

Stores product brands.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(100) | NOT NULL |
| description | TEXT | NULL |
| is_active | BOOLEAN | DEFAULT TRUE |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

### 4.6 units

Stores product measurement units.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(50) | NOT NULL |
| abbreviation | VARCHAR(20) | UNIQUE, NOT NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Examples:

- Pieces (pcs)
- Kilogram (kg)
- Liter (l)
- Box (box)

### 4.7 products

Stores product catalog information.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| category_id | BIGINT UNSIGNED | FK, NULL |
| brand_id | BIGINT UNSIGNED | FK, NULL |
| unit_id | BIGINT UNSIGNED | FK, NOT NULL |
| name | VARCHAR(255) | NOT NULL |
| sku | VARCHAR(100) | UNIQUE, NOT NULL |
| barcode | VARCHAR(100) | UNIQUE, NULL |
| description | TEXT | NULL |
| purchase_price | BIGINT UNSIGNED | DEFAULT 0 |
| selling_price | BIGINT UNSIGNED | NOT NULL |
| image | VARCHAR(255) | NULL |
| is_active | BOOLEAN | DEFAULT TRUE |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- SKU must be globally unique.
- Barcode must be unique when provided.
- Category and brand are optional.
- Unit is required.
- Product prices cannot be negative.
- Inactive products cannot be added to new sales.
- Existing transaction history must remain accessible when product information changes.

The purchase_price field represents the default or reference purchase price.

Historical purchase costs are stored in purchase_items, while historical sales costs are stored in sale_items.

---

## D. Procurement

### 4.8 suppliers

Stores global supplier information.

Suppliers are shared across stores and are not tied to a specific store.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(255) | NOT NULL |
| contact_person | VARCHAR(255) | NULL |
| phone | VARCHAR(30) | NULL |
| email | VARCHAR(255) | NULL |
| address | TEXT | NULL |
| is_active | BOOLEAN | DEFAULT TRUE |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- Inactive suppliers cannot be selected for new purchase orders.
- Suppliers should be deactivated instead of deleted when they have transaction history.
- Supplier records are shared across all stores.

### 4.9 purchases

Stores purchase orders (PO) created by the store.

Each purchase belongs to one store and one supplier. A purchase may have multiple goods receipts.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| store_id | BIGINT UNSIGNED | FK, NOT NULL |
| supplier_id | BIGINT UNSIGNED | FK, NOT NULL |
| user_id | BIGINT UNSIGNED | FK, NOT NULL |
| purchase_number | VARCHAR(100) | UNIQUE, NOT NULL |
| purchase_date | DATE | NOT NULL |
| status | VARCHAR(30) | DEFAULT draft |
| subtotal | BIGINT UNSIGNED | DEFAULT 0 |
| discount_amount | BIGINT UNSIGNED | DEFAULT 0 |
| total_amount | BIGINT UNSIGNED | DEFAULT 0 |
| notes | TEXT | NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Purchase statuses:

- draft: purchase order is being prepared and has not been sent to the supplier.
- ordered: purchase order has been sent to the supplier, but no goods have been received.
- partially_received: some ordered quantities have been received, but outstanding quantities remain.
- received: all ordered quantities have been received.
- cancelled: purchase order has been cancelled before any goods receipt.

Business rules:

- Draft purchases can be edited.
- Draft purchases do not affect inventory.
- Ordered purchases represent purchase orders sent to suppliers.
- Purchase items become locked after a purchase is ordered.
- Ordered purchases may be cancelled only if no goods receipt has been recorded.
- Partial receiving is supported.
- A purchase may have multiple goods receipts.
- A purchase becomes partially_received when some, but not all, ordered quantities have been received.
- A purchase becomes received when all ordered quantities have been received.
- Cancelled purchases cannot be processed further.
- Received purchases cannot be edited directly.
- Purchase totals are calculated by the application.
- Purchase numbers must be unique.
- Subtotal is the sum of all purchase item subtotals.
- Total amount is calculated as subtotal minus discount amount.
- Discount amount must not exceed subtotal.

### 4.10 purchase_items

Stores products and ordered quantities within a purchase order.

Product and unit information is stored as snapshots to preserve historical records.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| purchase_id | BIGINT UNSIGNED | FK, NOT NULL |
| product_id | BIGINT UNSIGNED | FK, NOT NULL |
| product_name | VARCHAR(255) | NOT NULL |
| sku | VARCHAR(100) | NOT NULL |
| unit_name | VARCHAR(50) | NOT NULL |
| unit_abbreviation | VARCHAR(20) | NOT NULL |
| quantity | DECIMAL(14,3) | NOT NULL |
| unit_cost | BIGINT UNSIGNED | NOT NULL |
| subtotal | BIGINT UNSIGNED | NOT NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- Quantity must be greater than zero.
- Unit cost cannot be negative.
- Subtotal is calculated by the application.
- Product name, SKU, and unit information are snapshots.
- Only active products may be added to new purchase orders.
- Unit cost represents the planned or ordered purchase price.
- Historical purchase items must not be silently deleted.
- Subtotal is calculated as quantity multiplied by unit cost.
- Fractional Rupiah results are rounded to the nearest whole Rupiah.

### 4.11 goods_receipts

Stores goods receiving transactions associated with purchase orders.

One purchase order may have multiple goods receipts to support partial receiving.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| purchase_id | BIGINT UNSIGNED | FK, NOT NULL |
| user_id | BIGINT UNSIGNED | FK, NOT NULL |
| receipt_number | VARCHAR(100) | UNIQUE, NOT NULL |
| received_date | DATE | NOT NULL |
| notes | TEXT | NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- A goods receipt must belong to an existing purchase order.
- Goods receipts may only be recorded for ordered or partially_received purchases.
- A purchase order must not be cancelled after a goods receipt has been recorded.
- A goods receipt cannot exceed the outstanding quantity of its purchase items.
- Goods receipts are immutable after recording through normal application operations.
- Goods receipts cannot be deleted through normal CRUD operations.
- Corrections must use a controlled reversal or adjustment process in Inventory.
- Recording a goods receipt in Procurement does not directly update inventory in Stage 4.

### 4.12 goods_receipt_items

Stores the actual products and quantities received in a goods receipt.

Each item references the corresponding purchase item.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| goods_receipt_id | BIGINT UNSIGNED | FK, NOT NULL |
| purchase_item_id | BIGINT UNSIGNED | FK, NOT NULL |
| quantity | DECIMAL(14,3) | NOT NULL |
| unit_cost | BIGINT UNSIGNED | NOT NULL |
| subtotal | BIGINT UNSIGNED | NOT NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- Quantity must be greater than zero.
- Unit cost cannot be negative.
- Subtotal is calculated by the application.
- Unit cost represents the actual received purchase cost.
- Actual received cost may differ from the ordered unit cost in purchase_items.
- Multiple goods receipt items may reference the same purchase item across different receipts.
- Total received quantity must never exceed the ordered quantity.
- Outstanding quantity is calculated from ordered quantity minus total previously received quantity.
- Quantity validation must be concurrency-safe.
- Goods receipt items cannot be edited or deleted through normal application operations.
- Subtotal is calculated as received quantity multiplied by actual unit cost.
- Fractional Rupiah results are rounded to the nearest whole Rupiah.

---

## E. Inventory Management

### 4.11 inventory_stocks

Stores the current inventory balance for each product at each store.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| store_id | BIGINT UNSIGNED | FK, NOT NULL |
| product_id | BIGINT UNSIGNED | FK, NOT NULL |
| quantity | DECIMAL(14,3) | DEFAULT 0 |
| average_cost | BIGINT UNSIGNED | DEFAULT 0 |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Unique constraint:

UNIQUE(store_id, product_id)

Business rules:

- One product has one inventory balance per store.
- Quantity cannot be negative.
- Average cost represents the weighted average acquisition cost.
- Inventory changes must be recorded in stock_movements.

Average cost calculation:

New Average Cost =

((Previous Quantity × Previous Average Cost) + (Incoming Quantity × Incoming Unit Cost)) / (Previous Quantity + Incoming Quantity)

The result must be rounded according to the application's defined currency rounding rules.

### 4.12 stock_movements

Stores inventory movement history.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| store_id | BIGINT UNSIGNED | FK, NOT NULL |
| product_id | BIGINT UNSIGNED | FK, NOT NULL |
| user_id | BIGINT UNSIGNED | FK, NULL |
| movement_type | VARCHAR(30) | NOT NULL |
| quantity | DECIMAL(14,3) | NOT NULL |
| stock_before | DECIMAL(14,3) | NOT NULL |
| stock_after | DECIMAL(14,3) | NOT NULL |
| reference_type | VARCHAR(100) | NULL |
| reference_id | BIGINT UNSIGNED | NULL |
| notes | TEXT | NULL |
| created_at | TIMESTAMP | NOT NULL |

Movement types:

- purchase_in
- sale_out
- adjustment_in
- adjustment_out
- sales_return_in

Business rules:

- Quantity must be greater than zero.
- Quantity is always stored as a positive value.
- Movement direction is determined by movement_type.
- Stock before and stock after must be recorded.
- Stock movements are historical records and must not be edited or deleted through normal application operations.

Reference fields:

- reference_type
- reference_id

These fields use Laravel polymorphic relationships.

Because polymorphic references do not provide conventional foreign key constraints, their integrity must be validated by application logic.

Damaged returned products are not included in sellable inventory. Their disposition is recorded in sales_return_items and must not create a positive inventory movement.

---

## F. Customer Management

### 4.13 customers

Stores customer information.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(255) | NOT NULL |
| phone | VARCHAR(30) | NULL |
| email | VARCHAR(255) | NULL |
| address | TEXT | NULL |
| notes | TEXT | NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- Customer selection is optional during checkout.
- Customer information is shared across the business in the initial design.
- Customer records should not be deleted if historical transactions depend on them.

---

## G. POS and Sales

### 4.14 sales

Stores sales transactions.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| store_id | BIGINT UNSIGNED | FK, NOT NULL |
| user_id | BIGINT UNSIGNED | FK, NOT NULL |
| customer_id | BIGINT UNSIGNED | FK, NULL |
| invoice_number | VARCHAR(100) | UNIQUE, NOT NULL |
| transaction_date | TIMESTAMP | NOT NULL |
| status | VARCHAR(30) | DEFAULT draft |
| subtotal | BIGINT UNSIGNED | DEFAULT 0 |
| discount_amount | BIGINT UNSIGNED | DEFAULT 0 |
| tax_amount | BIGINT UNSIGNED | DEFAULT 0 |
| total_amount | BIGINT UNSIGNED | DEFAULT 0 |
| notes | TEXT | NULL |
| completed_at | TIMESTAMP | NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Sales statuses:

- draft
- completed
- voided
- partially_returned
- returned

Business rules:

- Completed sales cannot be directly edited or deleted.
- Voiding a completed transaction requires a controlled reversal process.
- Stock must be validated before completing a sale.
- Sale completion and inventory deduction must occur within one database transaction.
- Invoice numbers must be unique.
- Payment totals must satisfy the defined payment rules before completion.

### 4.15 sale_items

Stores individual products within a sales transaction.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| sale_id | BIGINT UNSIGNED | FK, NOT NULL |
| product_id | BIGINT UNSIGNED | FK, NOT NULL |
| product_name | VARCHAR(255) | NOT NULL |
| sku | VARCHAR(100) | NOT NULL |
| quantity | DECIMAL(14,3) | NOT NULL |
| unit_price | BIGINT UNSIGNED | NOT NULL |
| unit_cost | BIGINT UNSIGNED | NOT NULL |
| discount_amount | BIGINT UNSIGNED | DEFAULT 0 |
| subtotal | BIGINT UNSIGNED | NOT NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- Product name and SKU are historical snapshots.
- Unit price represents the selling price at transaction time.
- Unit cost represents the inventory average cost used for the transaction.
- Quantity must be greater than zero.
- Historical sale items must remain unchanged after completion.

---

## H. Payment Management

### 4.16 payment_methods

Stores supported payment methods.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| name | VARCHAR(100) | NOT NULL |
| code | VARCHAR(50) | UNIQUE, NOT NULL |
| is_active | BOOLEAN | DEFAULT TRUE |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Initial payment methods:

- cash
- bank_transfer
- qris_manual

### 4.17 payments

Stores payments associated with sales transactions.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| sale_id | BIGINT UNSIGNED | FK, NOT NULL |
| payment_method_id | BIGINT UNSIGNED | FK, NOT NULL |
| amount | BIGINT UNSIGNED | NOT NULL |
| status | VARCHAR(30) | DEFAULT pending |
| reference_number | VARCHAR(150) | NULL |
| paid_at | TIMESTAMP | NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Payment statuses:

- pending
- paid
- failed
- refunded

Business rules:

- One sale may have multiple payment records.
- Payment amount must be greater than zero.
- Only successful payments count toward the paid amount.
- The application must validate payment totals before completing a sale.
- Payment records must retain their historical information.

Cash payment handling, including received amount and change, will be specified in the Payment Management implementation design.

---

## I. Sales Return

### 4.18 sales_returns

Stores product return transactions.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| sale_id | BIGINT UNSIGNED | FK, NOT NULL |
| user_id | BIGINT UNSIGNED | FK, NOT NULL |
| return_number | VARCHAR(100) | UNIQUE, NOT NULL |
| return_date | TIMESTAMP | NOT NULL |
| reason | TEXT | NULL |
| total_amount | BIGINT UNSIGNED | DEFAULT 0 |
| status | VARCHAR(30) | DEFAULT completed |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Business rules:

- Returns must reference an existing completed sale.
- Partial returns are supported.
- Returned quantities cannot exceed the original sold quantity after accounting for previous returns.
- Return records must preserve their historical information.

### 4.19 sales_return_items

Stores individual returned products.

| Column | Type | Constraint |
|---|---|---|
| id | BIGINT UNSIGNED | PK |
| sales_return_id | BIGINT UNSIGNED | FK, NOT NULL |
| sale_item_id | BIGINT UNSIGNED | FK, NOT NULL |
| quantity | DECIMAL(14,3) | NOT NULL |
| unit_price | BIGINT UNSIGNED | NOT NULL |
| subtotal | BIGINT UNSIGNED | NOT NULL |
| stock_disposition | VARCHAR(30) | NOT NULL |
| created_at | TIMESTAMP | NULL |
| updated_at | TIMESTAMP | NULL |

Stock disposition values:

- restock
- damaged

Business rules:

- Quantity must be greater than zero.
- Returned quantity must not exceed the remaining returnable quantity.
- Restock products may increase sellable inventory.
- Damaged products must not increase sellable inventory.
- Return amounts must be calculated using the original sale price.

---

# 5. Foreign Key and Delete Rules

| Relationship | On Delete |
|---|---|
| Role → Users | RESTRICT |
| Store → Users | RESTRICT |
| Category → Products | SET NULL |
| Brand → Products | SET NULL |
| Unit → Products | RESTRICT |
| Store → Inventory Stocks | RESTRICT |
| Product → Inventory Stocks | RESTRICT |
| Supplier → Purchases | RESTRICT |
| Store → Purchases | RESTRICT |
| User → Purchases | RESTRICT |
| Purchase → Purchase Items | RESTRICT |
| Product → Purchase Items | RESTRICT |
| Purchase → Goods Receipts | RESTRICT |
| User → Goods Receipts | RESTRICT |
| Goods Receipt → Goods Receipt Items | RESTRICT |
| Purchase Item → Goods Receipt Items | RESTRICT |
| Customer → Sales | SET NULL |
| Store → Sales | RESTRICT |
| User → Sales | RESTRICT |
| Sale → Sale Items | RESTRICT |
| Product → Sale Items | RESTRICT |
| Sale → Payments | RESTRICT |
| Payment Method → Payments | RESTRICT |
| Sale → Sales Returns | RESTRICT |
| Sales Return → Return Items | RESTRICT |
| Sale Item → Return Items | RESTRICT |

General rules:

- Master data should generally be deactivated instead of deleted.
- Historical transactions must be preserved.
- Completed financial and inventory transactions must not be removed through normal CRUD operations.
- Purchase orders and goods receipts must not be hard-deleted through normal application operations.
- Draft purchases should be cancelled rather than deleted.
- CASCADE should only be used where deleting a parent cannot destroy important historical business records.
- Historical procurement records must remain accessible even when their associated master data becomes inactive.

---

# 6. Database Indexes

In addition to primary keys and unique constraints, the following indexes are recommended.

| Table | Index |
|---|---|
| users | role_id |
| users | store_id |
| products | category_id |
| products | brand_id |
| products | is_active |
| purchases | store_id, purchase_date |
| purchases | supplier_id |
| purchases | status |
| goods_receipts | purchase_id, received_date |
| inventory_stocks | store_id, product_id UNIQUE |
| stock_movements | store_id, product_id, created_at |
| stock_movements | reference_type, reference_id |
| sales | store_id, transaction_date |
| sales | status |
| sale_items | sale_id |
| sale_items | product_id |
| payments | sale_id |
| payments | payment_method_id |
| payments | status |
| sales_returns | sale_id |
| sales_returns | return_date |
| sales_return_items | sale_item_id |

Unique constraints:

- purchases.purchase_number
- goods_receipts.receipt_number

Indexes should be added according to query requirements and verified against actual application usage.

Foreign key indexes automatically created by MySQL should be considered before adding additional indexes.

Avoid unnecessary indexes.

---

# 7. Core Business Rules

## 7.1 Inventory Consistency

Every inventory change must be recorded in stock_movements.

inventory_stocks represents the current inventory balance.

stock_movements represents the inventory movement history.

The application must keep both records consistent.

## 7.2 Sales Transaction

Sales completion must use a database transaction.

Recommended process:

1. Begin database transaction.
2. Lock relevant inventory records using row-level locking.
3. Validate product availability.
4. Calculate transaction totals on the server.
5. Save the sales record.
6. Save sale items.
7. Validate and save payment records.
8. Deduct inventory.
9. Record stock movements.
10. Mark the sale as completed.
11. Commit the transaction.

If any operation fails, the entire transaction must be rolled back.

## 7.3 Purchase Transaction

Procurement and Inventory are separate workflows.

Recommended process:

1. Create a draft purchase order.
2. Select an active supplier.
3. Add active products and ordered quantities.
4. Validate purchase details.
5. Calculate purchase item subtotals and purchase totals on the server.
6. Change the purchase status to ordered.
7. Record goods receipts when products arrive from the supplier.
8. Support partial receiving across multiple goods receipts.
9. Validate received quantities against outstanding ordered quantities.
10. Store actual received quantities and unit costs.
11. Update purchase status based on aggregate received quantities.

Purchase status rules:

- draft: purchase order is being prepared.
- ordered: purchase order has been sent to the supplier, with no goods receipt recorded.
- partially_received: some ordered quantities have been received, but outstanding quantities remain.
- received: all ordered quantities have been received.
- cancelled: purchase order has been cancelled before any goods receipt.

Goods receiving rules:

- A purchase order may have multiple goods receipts.
- Total received quantity for each purchase item must never exceed its ordered quantity.
- Quantity validation must be protected against concurrent receiving operations.
- Actual received unit cost is stored separately from the ordered unit cost.
- Goods receipts and their items must preserve historical records.
- Goods receipt records must not be edited or deleted through normal application operations.

Inventory integration:

- Creating or ordering a purchase does not change inventory.
- Recording goods receipts in Stage 4 does not directly change inventory.
- Stage 5 Inventory consumes goods receipt data to update inventory stocks.
- Inventory updates, weighted average cost calculations, and stock movement records must be performed transactionally.
- Inventory integration must prevent the same goods receipt from being processed more than once.

## 7.4 Sales Return

Recommended process:

1. Select the original completed sale.
2. Select returned products.
3. Validate returnable quantities.
4. Calculate return amounts.
5. Record sales return.
6. Record return items.
7. Increase inventory only for restock products.
8. Record stock movements for restocked products.
9. Update sales return status.
10. Commit the transaction.

## 7.5 Historical Data

Historical business records must not depend on mutable master data alone.

Important product information must be stored as snapshots in transaction detail tables.

---

# 8. MVP Scope and Deferred Features

The following features are intentionally excluded from the initial database design:

| Feature | Reason |
|---|---|
| Multiple Warehouses | Not required for initial MVP |
| Loyalty Points | Deferred |
| Coupons | Basic discount is sufficient initially |
| Payment Gateway | Manual payment methods are sufficient initially |
| AI Analytics | Requires reliable operational data first |
| Accounting System | Outside initial POS scope |
| Multi-currency | Initial focus is Indonesian Rupiah |
| Advanced Audit Logging | To be evaluated when audit requirements are defined |

---

# 9. Implementation Notes

The database design is a logical reference, not a requirement to create all migrations at once.

Implementation should follow the project's feature branches:

1. Project Foundation
2. Authentication and Authorization
3. Business Management
4. Product Catalog
5. Procurement
6. Inventory Management
7. POS and Sales
8. Payment Management
9. Customer Management
10. Reporting

Each module should include the necessary:

- Migrations
- Models
- Relationships
- Validation
- Business logic
- Authorization
- Tests

Complex business operations should use dedicated Actions or Services where appropriate.

Avoid unnecessary repository abstractions.

Critical operations must use database transactions and appropriate locking mechanisms.

---

# 10. Document Status

**Version:** 0.1
**Status:** Initial Logical Database Design
**Last Updated:** 2026-12-21

This document serves as the initial database design reference for NusaPOS.

Changes to the database structure should be reviewed and documented before implementation.