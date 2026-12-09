# Report management APIs

The Connector report endpoints cover every report shown in the POS Reports
menu. Each endpoint requires an API bearer token and applies the authenticated
user's business and permitted-location scope.

```http
Authorization: Bearer YOUR_ACCESS_TOKEN
Accept: application/json
```

## Security and rate limits

Report requests require a valid API token and the endpoint's listed permission.
Results are restricted to the authenticated user's business and permitted
locations. Requests that specify a location the user cannot access return
`403 Forbidden`. Each authenticated user can make up to 20 requests per minute
across these report endpoints. Exceeding the limit returns `429 Too Many
Requests` with a `Retry-After` header. The general API limit of 60 requests per
minute also applies.

## Endpoints

| Report | Endpoint | Required permission |
| --- | --- | --- |
| Profit / Loss | `GET /connector/api/reports/profit-loss` | `profit_loss_report.view` |
| Purchase & Sale | `GET /connector/api/reports/purchase-sale` | `purchase_n_sell_report.view` |
| Tax | `GET /connector/api/reports/tax` | `tax_report.view` |
| Supplier & Customer | `GET /connector/api/reports/suppliers-customers` | `contacts_report.view` |
| Customer Groups | `GET /connector/api/reports/customer-groups` | `contacts_report.view` |
| Stock | `GET /connector/api/reports/stock` | `stock_report.view` |
| Stock Adjustment | `GET /connector/api/reports/stock-adjustments` | `stock_report.view` |
| Trending Products | `GET /connector/api/reports/trending-products` | `trending_product_report.view` |
| Items | `GET /connector/api/reports/items` | `purchase_n_sell_report.view` |
| Product Purchase | `GET /connector/api/reports/product-purchases` | `purchase_n_sell_report.view` |
| Product Sell | `GET /connector/api/reports/product-sells` | `purchase_n_sell_report.view` |
| Purchase Payment | `GET /connector/api/reports/purchase-payments` | `purchase_n_sell_report.view` |
| Sell Payment | `GET /connector/api/reports/sell-payments` | `purchase_n_sell_report.view` |
| Expense | `GET /connector/api/reports/expenses` | `expense_report.view` |
| Register | `GET /connector/api/reports/registers` | `register_report.view` |
| Sales Representative | `GET /connector/api/reports/sales-representatives` | `sales_representative.view` |
| Table | `GET /connector/api/reports/tables` | `purchase_n_sell_report.view` |

The existing `GET /connector/api/profit-loss-report` and
`GET /connector/api/product-stock-report` paths remain available for backward
compatibility. They use the same permission checks and report rate limit as
their `/reports/` equivalents.

## Filters

All filters are optional query parameters. Date filters use inclusive
`YYYY-MM-DD` dates; if both bounds are supplied, `end_date` must not precede
`start_date`. `per_page` is capped at 100.

| Parameter | Used by | Description |
| --- | --- | --- |
| `start_date`, `end_date` | Reports except Items | Inclusive report date bounds. Payment reports use payment date. |
| `location_id` | All reports that support locations | Filter to a permitted business location. |
| `contact_id` | Supplier & Customer; Tax | Filter by contact ID. |
| `contact_type` | Supplier & Customer | Filter by `customer`, `supplier`, or `both`. |
| `customer_group_id` | Supplier & Customer; Customer Groups | Filter by customer group. |
| `supplier_id`, `customer_id` | Product Purchase; Purchase Payment; Sales; Sales payments; Product sales | Filter by supplier or customer/contact ID. |
| `payment_status` | Sales | Filter by `due`, `partial`, `paid`, or `overdue`. |
| `payment_method` | Purchase Payment; Sales payments | Filter by payment method key, such as `cash`, `card`, or `cheque`. |
| `brand_id`, `variation_id` | Product Purchase | Filter product purchase rows. |
| `category_id`, `brand_id`, `variation_id` | Product sales; Stock | Filter product rows. |
| `category_id`, `sub_category_id`, `brand_id`, `unit_id`, `product_type` | Trending Products | Filter ranked products. `product_type` is `single`, `variable`, or `combo`. |
| `per_page` | Paginated reports | Page size from 1 to 100; defaults to 10 (15 for Stock). |
| `limit` | Trending Products | Number of ranked products from 1 to 100; defaults to 5. |
| `user_id`, `status` | Register | Filter by register user or `open`/`close` status. |
| `purchase_start`, `purchase_end`, `sale_start`, `sale_end` | Items | Separate date bounds for the purchase and sale allocation dates. |

Date bounds may be supplied individually where the report supports it. The
Purchase & Sale, Tax, Trending Products, and Register reports require both
bounds together. If both are supplied, `end_date` must be on or after
`start_date`.

The stock report also accepts `sub_category_id`, `unit_id`, `tax_id`, `type`,
`active_state`, `not_for_selling`, `only_mfg_products`, `repair_model_id`, and
`product_id`, matching the product-stock filters used by the web report.

## Examples

```bash
curl --get 'https://YOUR_POS_HOST/connector/api/reports/sales' \
  --header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
  --header 'Accept: application/json' \
  --data-urlencode 'start_date=2026-10-01' \
  --data-urlencode 'end_date=2026-10-31' \
  --data-urlencode 'location_id=1' \
  --data-urlencode 'per_page=25'
```

```bash
curl --get 'https://YOUR_POS_HOST/connector/api/reports/sales-payments' \
  --header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
  --header 'Accept: application/json' \
  --data-urlencode 'payment_method=cash' \
  --data-urlencode 'start_date=2026-10-01'
```

```bash
curl --get 'https://YOUR_POS_HOST/connector/api/reports/product-sales' \
  --header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
  --header 'Accept: application/json' \
  --data-urlencode 'category_id=4' \
  --data-urlencode 'start_date=2026-10-01' \
  --data-urlencode 'end_date=2026-10-31'
```

```bash
curl --get 'https://YOUR_POS_HOST/connector/api/reports/popular-products' \
  --header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
  --header 'Accept: application/json' \
  --data-urlencode 'start_date=2026-10-01' \
  --data-urlencode 'end_date=2026-10-31' \
  --data-urlencode 'limit=10'
```

```bash
curl --get 'https://YOUR_POS_HOST/connector/api/reports/purchase-sale' \
  --header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
  --header 'Accept: application/json' \
  --data-urlencode 'start_date=2026-10-01' \
  --data-urlencode 'end_date=2026-10-31' \
  --data-urlencode 'location_id=1'
```

```bash
curl --get 'https://YOUR_POS_HOST/connector/api/reports/product-purchases' \
  --header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
  --header 'Accept: application/json' \
  --data-urlencode 'supplier_id=45' \
  --data-urlencode 'per_page=25'
```

## Responses

The sales, sales-payments, and product-sales endpoints return Laravel's
paginated JSON shape. Pagination fields are at the top level; there is no
`meta` object:

```json
{
  "current_page": 1,
  "data": [],
  "first_page_url": "https://YOUR_POS_HOST/connector/api/reports/sales?page=1",
  "from": null,
  "last_page": 1,
  "last_page_url": "https://YOUR_POS_HOST/connector/api/reports/sales?page=1",
  "links": [],
  "next_page_url": null,
  "path": "https://YOUR_POS_HOST/connector/api/reports/sales",
  "per_page": 10,
  "prev_page_url": null,
  "to": null,
  "total": 0
}
```

Product purchases, purchase payments, supplier/customer contacts, items,
registers, and sales representatives are also paginated with this top-level
Laravel pagination shape. The non-paginated reports return a `data` property
containing rows, or an object for summary results.

The Stock endpoint returns a Laravel resource collection with `data`, `links`,
and `meta` pagination properties.

### Purchase & Sale

Returns purchase and sell totals and the return-adjusted difference:

```json
{
  "purchase": {},
  "sell": {},
  "total_purchase_return": 0,
  "total_sell_return": 0,
  "difference": {
    "total": 0,
    "due": 0
  }
}
```

### Tax

Returns the utility's input, output, and expense tax summaries under
`input_tax`, `output_tax`, and `expense_tax`, plus `tax_diff`.

### Stock Adjustment

Returns `data` with `total_amount`, `total_recovered`, `total_normal`, and
`total_abnormal`.

### Expenses

Returns `data`, an array grouped by expense category with `total_expense`, and
`total_expense` as the sum of those rows.

### Product Purchase

Each paginated row includes transaction and supplier identifiers, product and
variation details, purchase unit price, purchase quantity, returned and
adjusted quantities, and the net line subtotal.

### Purchase Payment

Each paginated row includes payment amount, method, paid date, reference,
supplier, and the associated purchase transaction.

### Supplier & Customer

Each paginated row includes contact identity, purchase/sales/return totals,
payment totals, opening balance, and calculated `due` and
`opening_balance_due` values.

### Customer Groups and Tables

Each `data` row contains a group or table identifier/name and `total_sell`.

### Items

Each paginated row represents a purchase-line allocation and includes
purchase/sale dates and references, product/variation, supplier/customer, and
allocated quantity. Purchase and sale date filters are independent.

### Register and Sales Representative

Register rows contain the register fields and payment totals returned by the
POS register report utility. Sales representative rows contain `user_id`,
representative name fields, `sales_count`, and `total_sales`.

### Sales

Each `data` item represents a finalized invoice. `customer` contains `id`,
`name`, `supplier_business_name`, and `contact_id`. `payment_methods` is an
array of payment method keys. If the caller has neither `sell.view` nor
`direct_sell.view`, returned sales are limited to sales they created or are
assigned to as a commission agent, according to their own-sales and
commission-sales permissions.

```json
{
  "id": 123,
  "location_id": 1,
  "customer": {
    "id": 45,
    "name": "Example Customer",
    "supplier_business_name": null,
    "contact_id": "CUST-0045"
  },
  "invoice_no": "INV-0123",
  "transaction_date": "2026-10-25 10:30:00",
  "total_before_tax": "100.0000",
  "discount_amount": "0.0000",
  "tax_amount": "5.0000",
  "final_total": "105.0000",
  "payment_status": "paid",
  "payment_methods": ["cash"]
}
```

### Sales payments

Each `data` item includes `id`, `amount`, `is_return`, `method`, `paid_on`,
`payment_ref_no`, `transaction_no`, `transaction_id`, `invoice_no`,
`customer_id`, `customer_name`, and `customer_business_name`.
Parent payments allocated to sales are included once and associated with the
first linked sale. A return payment has `is_return: 1`; callers should treat its
amount as a return rather than a received payment.

### Product sales

Each `data` item represents one top-level sale line. Returned quantities are
deducted from `sold_quantity`; `subtotal` is the net quantity multiplied by
`unit_sale_price`. Each item contains `id`, `transaction_id`, `invoice_no`,
`transaction_date`, `location_id`, `customer_id`, `customer_name`, `product_id`,
`product_name`, `sku`, `product_variation`, `variation_name`, `sub_sku`, `unit`,
`unit_price`, `unit_sale_price`, `item_tax`, `sold_quantity`, and `subtotal`.

### Popular products

Popular products is not paginated. It returns ranked products in `data`, plus
`chart.labels` and `chart.values` matching the web report chart. Product items
contain `total_unit_sold`, `product`, `unit`, and `sku`.

## Errors

Invalid filters return `422 Unprocessable Entity` using Laravel's validation
response format:

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "start_date": ["The start date does not match the format Y-m-d."]
  }
}
```

Missing or invalid tokens return `401 Unauthorized`. Users lacking the
required permission, users requesting an inaccessible location, or users with
restricted sales access requesting an aggregate that cannot be safely scoped
receive `403 Forbidden`:

```json
{
  "error": {
    "message": "Unauthorized action."
  }
}
```

Requests over the report rate limit return `429 Too Many Requests` and include
a `Retry-After` header indicating when another request can be made.
