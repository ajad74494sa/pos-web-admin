# Login API

This guide covers obtaining an API access token with the OAuth password grant.
The token route is provided by Laravel Passport; it is not a
`/connector/api/login` endpoint.

## Endpoint

```text
POST /oauth/token
```

No bearer token is needed for this request. Use HTTPS and send the request as
`application/x-www-form-urlencoded`:

| Field | Type | Rules |
| --- | --- | --- |
| `grant_type` | string | Required; `password`. |
| `client_id` | string | Required; ID of a password-grant OAuth client. |
| `client_secret` | string | Required; secret for that OAuth client. |
| `username` | string | Required; the account's username. Email is not used for this grant. |
| `password` | string | Required; the account password. |

Create or retrieve a password-grant client from **Connector > Clients** using
an account with the required client-management permission. The API guard uses
the application `users` provider, so this endpoint authenticates user accounts,
not customer/contact records.

## Example request

```bash
curl --request POST 'https://YOUR_POS_HOST/oauth/token' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode 'grant_type=password' \
  --data-urlencode 'client_id=YOUR_CLIENT_ID' \
  --data-urlencode 'client_secret=YOUR_CLIENT_SECRET' \
  --data-urlencode 'username=YOUR_USERNAME' \
  --data-urlencode 'password=YOUR_PASSWORD'
```

## Successful response

Passport returns OAuth token data. `expires_in` is the access-token lifetime in
seconds; the token lifetime is controlled by the server configuration.

```json
{
  "token_type": "Bearer",
  "expires_in": 31536000,
  "access_token": "ACCESS_TOKEN",
  "refresh_token": "REFRESH_TOKEN"
}
```

Use the access token to call protected Connector endpoints:

```http
Authorization: Bearer ACCESS_TOKEN
Accept: application/json
```

## Get the signed-in user's roles and permissions

After login, request the authenticated user's profile with the same access
token:

```text
GET /connector/api/user/loggedin
```

```bash
curl --request GET 'https://YOUR_POS_HOST/connector/api/user/loggedin' \
  --header 'Authorization: Bearer ACCESS_TOKEN' \
  --header 'Accept: application/json'
```

The response includes the assigned role names, effective permission names, and
user-specific limits:

```json
{
  "data": {
    "id": 1,
    "is_admin": false,
    "role_names": ["Cashier"],
    "all_permissions": ["purchase.create", "product.create"],
    "max_sales_discount_percent": "10.00"
  }
}
```

`all_permissions` contains permission names granted through roles or assigned
directly to the user. For example, clients can use entries such as
`purchase.create` or `product.create` to decide which actions to show. The
server still enforces permissions on each API request; a client-side check is
not authorization. `is_admin` identifies a business administrator, whose
server-side access rules may be broader than the listed permission records.
`max_sales_discount_percent` is a user-specific discount cap when configured.
Other numeric limits must be implemented as explicit business rules; they are
not implied by the permission names.

## Errors

OAuth errors are returned as JSON and can include `invalid_client` for
incorrect client credentials, `invalid_grant` for invalid user credentials,
and `unsupported_grant_type` when the grant type is not supported.

Do not expose or commit client secrets or user passwords. Keep client
credentials confidential and send them only over HTTPS.
