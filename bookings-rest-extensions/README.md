# Bookings REST Extensions for WooCommerce

A companion plugin for **WooCommerce Bookings** that adds the REST endpoints Bookings does not provide. It does not modify WooCommerce or Bookings: it extends Bookings' own REST controllers, so both keep updating normally. Permissions, authentication (WooCommerce API keys) and the response format are the same as in the official API.

Requires WooCommerce and WooCommerce Bookings.

## Why

In the official `wc-bookings/v1` API:

- resources cannot be created or updated;
- `PUT /products/{id}` ignores `resource_ids` and `resources_assignment`, so resources cannot be linked to a product;
- `POST /bookings` only stores `resource_id`;
- `PUT /bookings/{id}` ignores `status`, so a booking cannot be cancelled through the API;
- there is no batch create for resources or bookings, and no batch delete for bookings.

## Endpoints

Base URL: `/wp-json/wc-bookings-ext/v1`

| Method | Route | Body | Response |
|---|---|---|---|
| POST | `/resources/batch-create` | `{ "resources": [{ "name", "qty", "availability" }] }` | `{ "created": [...], "errors": [...] }` |
| POST | `/resources/batch-update` | `{ "resources": [{ "id", "name"?, "qty"?, "availability"? }] }` | `{ "updated": [...], "errors": [...] }` |
| POST | `/bookings` | `{ "product_id", "start", "end", "all_day", "person_counts", "resource_id", "customer_id", "status" }` | the booking |
| POST | `/bookings/batch-create` | `{ "bookings": [ booking, ... ] }` | `{ "created": [...], "errors": [...] }` |
| POST | `/bookings/batch-update` | `{ "ids": [1, 2], "status": "cancelled" }` (`ids` may also be a single id) | `{ "updated": [...], "errors": [...] }` |
| DELETE | `/bookings/batch-delete` | `{ "ids": [1, 2] }` | `{ "deleted": [...], "errors": [...] }` |

- The official `PUT /wc-bookings/v1/products/{id}` (and `/wc/v3/products/{id}`) also accepts `resource_ids` and `resources_assignment` (`"automatic"` or `"customer"`) for bookable products.
- Items in `created`, `updated` and `deleted` have the same shape as the official `/wc-bookings/v1/resources/{id}` and `/wc-bookings/v1/bookings/{id}` responses.
- `availability` is stored as sent, in the format wp-admin uses, and replaces the resource's existing rules. Example: `[{ "type": "custom", "bookable": "yes", "priority": 10, "from": "2027-05-22", "to": "2027-05-22" }]`
- `start` and `end` are unix timestamps.
- `batch-update` runs Bookings' own status transition: `woocommerce_booking_{status}` hooks fire, and cancelled bookings stop counting against availability.
- `batch-delete` deletes permanently.
- The plugin does not validate the payload: it expects the client to send the fields correctly. A failing item does not stop the batch; it is reported in `errors`.

## Installation

In wp-admin, go to Plugins → Add New → Upload Plugin, upload the zip and activate it. Then check the routes:

```bash
curl -s https://example.com/wp-json/wc-bookings-ext/v1 | jq '.routes | keys'
```

## License

GPL-2.0-or-later
