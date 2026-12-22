# Bookings REST Extensions for WooCommerce

A small companion plugin for [WooCommerce Bookings](https://woocommerce.com/products/woocommerce-bookings/) that adds the REST API endpoints Bookings does not provide: create and update **bookable resources with their availability**, create **bookings** with all their fields, and **cancel** or **delete** bookings in batches.

It does not change any WooCommerce or WooCommerce Bookings file. It extends the official Bookings REST controllers, so:

- WooCommerce and WooCommerce Bookings keep updating normally, and an update never removes these endpoints;
- permissions, authentication and response format are the same as in the official API.

## Why

Editing WooCommerce Bookings itself to add endpoints works only until its next update, which overwrites the changes. This plugin keeps those additions in a separate place.

The official `wc-bookings/v1` API has these gaps:

| Need | Official API |
|---|---|
| Create or update a resource | Not supported: the resources controller cannot save. |
| Link resources to a product | `PUT /products/{id}` ignores `resource_ids` and `resources_assignment`. |
| Create a booking | `POST /bookings` stores only `resource_id`; product, dates, persons, status and customer are dropped. |
| Cancel a booking | `PUT /bookings/{id}` ignores `status`. |
| Batch operations | No batch create for resources or bookings, and no batch delete for bookings. |

## Requirements

- WordPress 6.6 or later, PHP 7.4 or later
- WooCommerce and WooCommerce Bookings, both active. The plugin declares `Requires Plugins`, so WordPress will not activate it without them.

Tested with WordPress 7.2, PHP 8.3, WooCommerce 11.3.1 and WooCommerce Bookings 3.18.0.

## Installation

1. Download `bookings-rest-extensions.zip` from the [latest release](https://github.com/CassioRitse/woocommerce-bookings-rest-extensions/releases/latest).
2. In wp-admin, go to **Plugins → Add New → Upload Plugin**, upload the zip and activate it. When updating, choose **Replace current with uploaded**.
3. Check that the routes are registered:

```bash
curl -s https://example.com/wp-json/wc-bookings-ext/v1 | jq '.routes | keys'
```

Do not use GitHub's **Code → Download ZIP**: that archive has the plugin one folder too deep, and WordPress rejects it with "No valid plugins were found". To build the zip from source, run this from the repository root:

```bash
zip -r bookings-rest-extensions.zip bookings-rest-extensions -x '*.DS_Store'
```

## Authentication

The same as the WooCommerce REST API. Create a key with **Read/Write** permission in **WooCommerce → Settings → Advanced → REST API**, then use it with Basic Auth over HTTPS, or with OAuth 1.0a. Batch endpoints need the same capability as the official `/batch` endpoints.

## Endpoints

Base URL: `https://example.com/wp-json/wc-bookings-ext/v1`

| Method | Route | What it does |
|---|---|---|
| POST | [`/resources/batch-create`](#create-resources) | Create resources, with availability rules |
| POST | [`/resources/batch-update`](#update-resources) | Update resources (name, quantity, availability) |
| POST | [`/bookings`](#create-bookings) | Create one booking |
| POST | [`/bookings/batch-create`](#create-bookings) | Create several bookings |
| POST | [`/bookings/batch-update`](#change-booking-status) | Change the status of bookings, e.g. cancel |
| DELETE | [`/bookings/batch-delete`](#delete-bookings) | Delete bookings permanently |

The official `PUT /wc-bookings/v1/products/{id}` also [links resources to a product](#link-resources-to-a-product) once the plugin is active.

### Create resources

```bash
curl -X POST https://example.com/wp-json/wc-bookings-ext/v1/resources/batch-create \
  -u ck_xxx:cs_xxx -H 'Content-Type: application/json' -d '{
  "resources": [
    { "name": "Van 1", "qty": 4, "availability": [
      { "type": "custom", "bookable": "yes", "priority": 10, "from": "2027-01-10", "to": "2027-01-10" },
      { "type": "custom", "bookable": "no",  "priority": 10, "from": "2027-01-11", "to": "2027-01-11" }
    ] },
    { "name": "Van 2", "qty": 2, "availability": [] }
  ]
}'
```

Response:

```json
{
  "created": [
    { "id": 18663, "name": "Van 1", "qty": 4, "availability": [ ... ], "base_cost": 0, "block_cost": 0, "parent_id": 0, "sort_order": 0 },
    { "id": 18664, "name": "Van 2", "qty": 2, "availability": [], ... }
  ],
  "errors": []
}
```

Accepted fields: `name`, `qty` and `availability`.

### Update resources

```bash
curl -X POST https://example.com/wp-json/wc-bookings-ext/v1/resources/batch-update \
  -u ck_xxx:cs_xxx -H 'Content-Type: application/json' -d '{
  "resources": [
    { "id": 18663, "availability": [
      { "type": "custom", "bookable": "yes", "priority": 10, "from": "2027-01-10", "to": "2027-01-10" },
      { "type": "custom", "bookable": "no",  "priority": 10, "from": "2027-01-11", "to": "2027-01-11" },
      { "type": "custom", "bookable": "yes", "priority": 10, "from": "2027-01-12", "to": "2027-01-12" }
    ] }
  ]
}'
```

- Send only the fields you want to change. `id` is required.
- `availability` **replaces** all of the resource's rules, as saving the resource in wp-admin does. To add a date, send the existing rules plus the new one.
- Existing bookings are not affected: availability already taken stays taken.

### Availability rules

Rules are stored as sent, in the same format wp-admin uses:

| `type` | `from` / `to` | Extra fields |
|---|---|---|
| `custom` (specific dates) | `Y-m-d` | |
| `months` | `1`–`12` | |
| `weeks` | `1`–`53` | |
| `days` | `1`–`7` (1 = Monday) | |
| `time`, `time:1` … `time:7` | `H:i` | |
| `time:range`, `custom:daterange` | `H:i` | `from_date`, `to_date` as `Y-m-d` |

Each rule also has `bookable` (`"yes"` or `"no"`) and `priority`. As in Bookings, the lower number wins.

### Link resources to a product

Use the official endpoint. The plugin makes it save `resource_ids` and `resources_assignment` (`"automatic"` or `"customer"`):

```bash
curl -X PUT https://example.com/wp-json/wc-bookings/v1/products/18662 \
  -u ck_xxx:cs_xxx -H 'Content-Type: application/json' -d '{
  "has_resources": true,
  "resource_ids": [18663, 18664],
  "resources_assignment": "automatic"
}'
```

`/wc/v3/products/{id}` works the same way for bookable products.

### Create bookings

One booking:

```bash
curl -X POST https://example.com/wp-json/wc-bookings-ext/v1/bookings \
  -u ck_xxx:cs_xxx -H 'Content-Type: application/json' -d '{
  "product_id": 18662, "resource_id": 18663, "customer_id": 8,
  "start": 1799539200, "end": 1799539200, "all_day": true,
  "person_counts": 1, "status": "confirmed"
}'
```

Several bookings:

```bash
curl -X POST https://example.com/wp-json/wc-bookings-ext/v1/bookings/batch-create \
  -u ck_xxx:cs_xxx -H 'Content-Type: application/json' -d '{
  "bookings": [
    { "product_id": 18662, "resource_id": 18663, "customer_id": 7, "start": 1799539200, "end": 1799539200, "all_day": true, "person_counts": 1, "status": "confirmed" },
    { "product_id": 18662, "resource_id": 18663, "customer_id": 7, "start": 1799539200, "end": 1799539200, "all_day": true, "person_counts": 1, "status": "confirmed" }
  ]
}'
```

| Field | Notes |
|---|---|
| `product_id` | A bookable product. |
| `start`, `end` | Unix timestamps. For all-day bookings, Bookings sets `end` to the end of the day. |
| `all_day` | `true` or `false`. |
| `person_counts` | A number, or `{ "<person_type_id>": count }` for products with person types. |
| `resource_id` | Optional. |
| `customer_id` | Optional. |
| `status` | `unpaid`, `pending-confirmation`, `confirmed`, `paid`, `complete`, `cancelled` or `in-cart`. |

The single endpoint returns the booking with status `201`. The batch endpoint returns `{ "created": [...], "errors": [...] }`.

### Change booking status

```bash
curl -X POST https://example.com/wp-json/wc-bookings-ext/v1/bookings/batch-update \
  -u ck_xxx:cs_xxx -H 'Content-Type: application/json' \
  -d '{ "ids": [18669, 18673], "status": "cancelled" }'
```

- `ids` can be a list or a single id.
- It runs the same status transition as wp-admin: the `woocommerce_booking_{status}` hooks fire, a note is added to the booking's order, and the email for that status is sent if it is enabled.
- Cancelled bookings stop counting against availability right away.
- When every booking of an order is cancelled, Bookings also cancels the order.

Response: `{ "updated": [...], "errors": [...] }`.

### Delete bookings

```bash
curl -X DELETE https://example.com/wp-json/wc-bookings-ext/v1/bookings/batch-delete \
  -u ck_xxx:cs_xxx -H 'Content-Type: application/json' \
  -d '{ "ids": [18671, 18672] }'
```

Bookings are deleted permanently, not moved to the trash, and their availability is freed. Response: `{ "deleted": [...], "errors": [...] }`, where each deleted booking is returned as it was before deletion.

## Responses and errors

- Items in `created`, `updated` and `deleted` have the same shape as the official `GET /wc-bookings/v1/resources/{id}` and `GET /wc-bookings/v1/bookings/{id}` responses.
- One failing item does not stop a batch. It is reported in `errors` with a `message` and with the item's position (`index`) or `id`. An id that is not a resource or a booking is reported as not found.
- The plugin does not validate field types or formats: it expects the client to send them in the formats described here.

## Tip: bookings of an order with the official API

The official `GET /wc-bookings/v1/bookings` ignores `order_id`. It does filter by `parent`, because a booking's order is its parent post. Send it as `parent[0]`:

```
GET /wp-json/wc-bookings/v1/bookings?parent[0]=18670
```

`parent=18670` returns a 500 error, and with OAuth 1.0a `parent[]=18670` fails with "Invalid signature", because WooCommerce signs the key as `parent[0]`.

## Repository layout

```
bookings-rest-extensions/             plugin source
├── bookings-rest-extensions.php      plugin header, product resource filter, route registration
└── includes/
    ├── class-wcbre-bookings-controller.php    extends WC_Bookings_REST_Booking_Controller
    └── class-wcbre-resources-controller.php   extends WC_Bookings_REST_Resources_Controller
```

## Releasing a new version

1. Bump `Version:` in the header of `bookings-rest-extensions/bookings-rest-extensions.php`.
2. Build the zip with the command in [Installation](#installation).
3. Create a GitHub release tagged with the version (for example `v1.0.2`) and attach `bookings-rest-extensions.zip` to it.

## License

GPL-2.0-or-later
