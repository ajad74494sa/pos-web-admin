# Role API

## List business roles

`GET /connector/api/roles`

Requires a bearer-authenticated user with the `roles.view` permission. Results are limited to the authenticated user's business. Each role includes its assigned permission names.

### Success response

Returns `200 OK`:

```json
{
  "data": [
    {
      "id": 123,
      "name": "Supervisor",
      "business_id": 1,
      "is_default": false,
      "is_service_staff": false,
      "permissions": ["sell.view"]
    }
  ]
}
```

## List my roles

`GET /connector/api/roles/me`

Returns roles assigned to the authenticated user in their business, with each role's permission names. This endpoint requires authentication but does not require `roles.view`, because it only returns the caller's own roles.

## Create a role

`POST /connector/api/roles`

Requires a bearer-authenticated user with the `roles.create` permission. The role is created for the authenticated user's business; clients cannot choose another business ID.

### Request

```json
{
  "name": "Supervisor",
  "permissions": ["sell.view"],
  "is_service_staff": false
}
```

- `name` is required, 1–100 characters, and must not include the internal `#business_id` suffix.
- `permissions` is an optional array of existing permission names using the `web` guard. Unknown permissions are rejected and never created by this endpoint.
- A non-admin can assign only permissions they already have. Business admins and superadmins can assign any existing `web`-guard permission.
- `is_service_staff` is an optional boolean and defaults to `false`.
- `Admin`, `Cashier`, and `Superadmin` are reserved role names.

### Success response

Returns `201 Created`:

```json
{
  "data": {
    "id": 123,
    "name": "Supervisor",
    "business_id": 1,
    "is_service_staff": false,
    "permissions": ["sell.view"]
  }
}
```

Duplicate names return `409 Conflict`. Invalid input or unknown permissions return `422`; insufficient authorization returns `403`.
