# Report management APIs

The Connector API exposes report endpoints for sales, payments, product sales,
popular products, profit and loss, and product stock. All endpoints require an
API bearer token and return data for the authenticated user's business.
The web app includes other report screens that do not have a dedicated
Connector API endpoint.

```http
Authorization: Bearer YOUR_ACCESS_TOKEN
Accept: application/json
```

## Security and rate limits

The four dedicated `/reports/*` endpoints require a valid API token and the
listed report permission. Results are restricted to the authenticated user's
business and permitted locations. Each authenticated user can make up to 20
requests per minute across these four endpoints. Exceeding the limit returns
`429 Too Many Requests` with a `Retry-After` header. The general API limit of 60
requests per minute also applies.

## Endpoints

| Report | Endpoint | Required permission |
| --- | --- | --- |
| Sales | `GET /connector/api/reports/sales` | `sell.view`, `sell.create`, `direct_sell.access`, or `view_own_sell_only` |
| Sales payments | `GET /connector/api/reports/sales-payments` | `purchase_n_sell_report.view` |
| Product sales | `GET /connector/api/reports/product-sales` | `purchase_n_sell_report.view` |
| Popular products | `GET /connector/api/reports/popular-products` | `trending_product_report.view` |

## Other report endpoints

These existing report endpoints are also available. Their complete schemas and
examples are in the [OpenAPI reference](../../public/docs/openapi.yaml) and
[Postman collection](../../public/docs/collection.json).

| Report | Endpoint | Filters |
| --- | --- | --- |
| Profit and loss | `GET /connector/api/profit-loss-report` | `location_id`, `start_date`, `end_date`, `user_id`. Dates default to the business's current financial year when omitted. |
| Product stock | `GET /connector/api/product-stock-report` | `location_id`, `category_id`, `sub_category_id`, `brand_id`, `unit_id`, `tax_id`, `type`, `only_mfg_products`, `active_state`, `not_for_selling`, `repair_model_id`, `product_id`. |

These two routes use the general API rate limit; the additional 20-requests-
per-minute limit applies only to the four `/reports/*` endpoints above.

## Filters

All filters are optional query parameters.

| Parameter | Used by | Description |
| --- | --- | --- |
| `start_date`, `end_date` | All | Inclusive date bounds in `YYYY-MM-DD` format. Sales and product sales use transaction date; sales payments use payment date; popular products use sale date. |
| `location_id` | All | Filter to a permitted business location. |
| `customer_id` | Sales, sales payments, product sales | Filter by customer/contact ID. |
| `payment_status` | Sales | Filter by `due`, `partial`, `paid`, or `overdue`. |
| `payment_method` | Sales payments | Filter by payment method key, such as `cash`, `card`, or `cheque`. |
| `category_id`, `brand_id`, `variation_id` | Product sales | Filter product sale lines. |
| `category_id`, `sub_category_id`, `brand_id`, `unit_id`, `product_type` | Popular products | Filter popular-product ranking. `product_type` is `single`, `variable`, or `combo`. |
| `per_page` | Sales, sales payments, product sales | Page size from 1 to 100; defaults to 10. |
| `limit` | Popular products | Number of ranked products from 1 to 100; defaults to 5. |

For sales, sales-payments, and product-sales, date bounds may be supplied
individually. Popular-products applies its date filter only when both
`start_date` and `end_date` are supplied. Whenever both are supplied,
`end_date` must be on or after `start_date`.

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
required permission receive `403 Forbidden`:

```json
{
  "message": "Unauthenticated."
}
```

For a valid token without the required report permission, the response is:

```json
{
  "error": {
    "message": "Unauthorized action."
  }
}
```

Requests over the report rate limit return `429 Too Many Requests` and include
a `Retry-After` header indicating when another request can be made.
