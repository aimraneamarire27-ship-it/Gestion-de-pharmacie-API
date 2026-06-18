# Gestionnaire de Pharmacie — API Documentation

A RESTful PHP API for pharmacy management. Handles users, products, categories, and sales with JWT-based authentication.

---

## Stack

- **PHP** (8.x)
- **MySQL** — database
- **phroute/phroute** — routing
- **firebase/php-jwt** — JWT authentication
- **vlucas/phpdotenv** — environment variables

---
## Database Setup

The repository includes a ready-to-use SQL file for full integration:

```bash
mysql -u your_user -p gestionnaire_pharmacie < Gestion_pharmacie_DB.sql
```

This will create all tables, relationships, and constraints automatically. No manual setup needed.

## Default Admin Credentials

> **Warning:** Change these credentials immediately after the first login.

| Field    | Value      |
|----------|------------|
| Username | adminUser  |
| Password | 123456789  |

---
## Setup

### 1. Clone and install dependencies

```bash
composer install
```

### 2. Configure environment

Create a `.env` file at the project root:

```
secret_key=YOUR_STRONG_SECRET_KEY_HERE
```

### 3. Configure the database

Edit `PDOConnection.php` with your MySQL credentials:

```php
$user     = 'your_user';
$password = 'your_password';
$host     = 'localhost';
$dbname   = 'gestionnaire_pharmacie';
```

### 4. Create upload directories

```bash
mkdir -p upload/profiles upload/product upload/categorie
```

### 5. Web server

Configure Apache/Nginx to route all requests to `index.php`. A sample `.htaccess` is included for Apache.

---

## Authentication

All protected endpoints require a JWT in the `Authorization` header:

```
Authorization: Bearer <token>
```

Tokens are obtained via `POST /auth/login` and expire after **24 hours**.

### Roles

| Role ID | Name        |
|---------|-------------|
| 1       | Admin       |
| 2       | Pharmacien  |
| 3       | Caissier    |

---

## Endpoints

### Auth

#### `POST /auth/login`
Authenticate and receive a JWT token.

**Body (JSON):**
```json
{
  "username": "john",
  "password": "secret"
}
```

**Responses:**
| Code | Description |
|------|-------------|
| 200 | `{ "token": "<jwt>" }` |
| 400 | Missing credentials |
| 401 | Invalid username or password |

---

#### `POST /auth/cree`
Create a new user account. **Admin only.**

**Headers:** `Authorization: Bearer <token>`

**Body (multipart/form-data or JSON):**
| Field | Type | Required |
|-------|------|----------|
| username | string | ✅ |
| nom | string | ✅ |
| prenom | string | ✅ |
| email | string | ✅ |
| password | string | ✅ |
| role | int | ✅ |
| profile | file (jpg/jpeg/png/webp) | ❌ |

**Responses:**
| Code | Description |
|------|-------------|
| 201 | Account created successfully |
| 400 | Missing required fields |
| 401 | Not authenticated |
| 403 | Not an admin |
| 409 | Username or email already exists |

---

### Users

#### `GET /user/me`
Get the authenticated user's own profile.

**Headers:** `Authorization: Bearer <token>`

**Response 200:**
```json
{
  "user": "john",
  "nom": "Doe",
  "prenom": "John",
  "profile": "upload/profiles/abc123.jpg",
  "email": "john@example.com",
  "role": 2
}
```

---

#### `GET /users`
Get all users. **Admin only.**

**Headers:** `Authorization: Bearer <token>`

**Response 200:** Array of user objects (same shape as above).

---

#### `PUT /user/me` or `PATCH /user/me`
Update the authenticated user's own profile.

**Headers:** `Authorization: Bearer <token>`

**Body (JSON) — all fields optional:**
```json
{
  "username": "new_username",
  "nom": "NewNom",
  "prenom": "NewPrenom",
  "email": "new@email.com",
  "password": "newpassword",
  "role": 2
}
```

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Profile updated successfully |
| 400 | No valid fields provided |
| 401 | Not authenticated |

---

#### `PUT /user/{username}` or `PATCH /user/{username}`
Update any user's profile. **Admin only.**

**Headers:** `Authorization: Bearer <token>`

**Body:** Same as `PATCH /user/me`.

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Profile updated successfully |
| 400 | No valid fields provided |
| 401 | Not authenticated |
| 403 | Not an admin |

---

### Products

#### `GET /products`
Get a paginated list of products with their category info.

**Headers:** `Authorization: Bearer <token>`

**Query / Body:**
| Param | Type | Default |
|-------|------|---------|
| page | int | 1 |

**Response 200:**
```json
{
  "data": [
    {
      "product_id": 1,
      "product_name": "Paracetamol",
      "price": "5.50",
      "stock_quantity": 200,
      "product_image": "upload/product/abc.jpg",
      "expiration": "2026-12-01",
      "ordonnance_requise": 0,
      "category_id": 3,
      "category_name": "Antalgiques"
    }
  ],
  "page": 1,
  "total_pages": 4
}
```

---

#### `GET /product/{id}`
Get a single product by ID.

**Headers:** `Authorization: Bearer <token>`

**Response 200:** Single product object (same shape as above).

**Response 404:** Product not found.

---

#### `POST /product`
Add a new product. **Admin or Pharmacien only.**

**Headers:** `Authorization: Bearer <token>`

**Body (multipart/form-data or JSON):**
| Field | Type | Required |
|-------|------|----------|
| name | string | ✅ |
| price | numeric | ✅ |
| quantity | int | ✅ |
| categorie | int | ✅ |
| expiration | date (Y-m-d) | ❌ |
| ordonnance_requise | int (0 or 1) | ❌ |
| image | file (jpg/jpeg/png/webp) | ❌ |

**Responses:**
| Code | Description |
|------|-------------|
| 201 | Product created |
| 400 | Missing required fields or DB error |
| 401 | Not authenticated |
| 403 | Not authorized |

---

#### `PUT /product/{id}` or `PATCH /product/{id}`
Update a product. **Admin or Pharmacien only.**

**Headers:** `Authorization: Bearer <token>`

**Body (JSON) — any subset of product fields:**
```json
{
  "name": "New Name",
  "price": "12.99",
  "quantity": 50,
  "categorie": 2
}
```

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Product updated |
| 400 | No valid fields provided |
| 401 | Not authenticated |
| 403 | Not authorized |
| 404 | Product not found |

---

#### `DELETE /product/{id}`
Delete a product. **Admin or Pharmacien only.**

**Headers:** `Authorization: Bearer <token>`

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Product deleted |
| 401 | Not authenticated |
| 403 | Not authorized |
| 404 | Product not found |

---

### Sales

#### `GET /sales`
List sales. Admins see all sales; other roles see only their own.

**Headers:** `Authorization: Bearer <token>`

**Response 200:**
```json
[
  {
    "sale_id": 1,
    "sale_date": "2025-06-01 14:30:00",
    "total_amount": "45.00",
    "payment_status": "payer",
    "created_by": "john",
    "unique_products_count": 3,
    "total_items_quantity": 7
  }
]
```

---

#### `GET /sale/{id}`
Get full details of a sale including its line items.

Admins can view any sale; others can only view their own.

**Headers:** `Authorization: Bearer <token>`

**Response 200:**
```json
{
  "sale_id": 1,
  "sale_date": "2025-06-01 14:30:00",
  "total_amount": "45.00",
  "discount_amount": "5.00",
  "payment_status": "payer",
  "created_by": "john",
  "products": [
    {
      "product_id": 3,
      "product_name": "Paracetamol",
      "product_image": "upload/product/abc.jpg",
      "quantity": 2,
      "unit_price": "5.50"
    }
  ]
}
```

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Sale details |
| 401 | Not authenticated |
| 403 | Not authorized to view this sale |
| 404 | Sale not found |

---

#### `POST /sale`
Create a new sale. Automatically deducts stock from inventory within a transaction.

**Headers:** `Authorization: Bearer <token>`

**Body (JSON):**
```json
{
  "total_amount": 45.00,
  "discount_amount": 5.00,
  "payment_status": "payer",
  "items": [
    { "product_id": 3, "quantity": 2 },
    { "product_id": 7, "quantity": 1 }
  ]
}
```

| Field | Type | Required |
|-------|------|----------|
| total_amount | numeric | ✅ |
| items | array | ✅ |
| discount_amount | numeric | ❌ (default: 0) |
| payment_status | string | ❌ (default: "payer") |

**Responses:**
| Code | Description |
|------|-------------|
| 201 | `{ "message": "...", "sale_id": 5 }` |
| 400 | Missing fields, invalid product, or insufficient stock |
| 401 | Not authenticated |

---

#### `PUT /sale/{id}` or `PATCH /sale/{id}`
Update a sale's master fields and/or adjust item quantities. Stock is reconciled automatically.

**Headers:** `Authorization: Bearer <token>`

**Body (JSON) — all fields optional:**
```json
{
  "total_amount": 50.00,
  "discount_amount": 0,
  "payment_status": "impayer",
  "items": [
    { "product_id": 3, "quantity": 4 }
  ]
}
```

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Sale updated successfully |
| 400 | Invalid data or insufficient stock |
| 401 | Not authenticated |
| 403 | Not authorized to modify this sale |
| 404 | Sale not found |

---

#### `DELETE /sale/{id}`
Delete a sale. Stock quantities are automatically restored.

**Headers:** `Authorization: Bearer <token>`

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Sale deleted and inventory restored |
| 401 | Not authenticated |
| 403 | Not authorized to delete this sale |
| 404 | Sale not found |

---

### Categories

#### `GET /categories`
List all categories.

**Headers:** `Authorization: Bearer <token>`

**Response 200:**
```json
{
  "data": [
    { "id": 1, "nom": "Antibiotiques", "description": "...", "image": "upload/categorie/abc.jpg" }
  ]
}
```

---

#### `POST /categorie`
Create a new category. **Admin or Pharmacien only.**

**Headers:** `Authorization: Bearer <token>`

**Body (multipart/form-data or JSON):**
| Field | Type | Required |
|-------|------|----------|
| name | string | ✅ |
| description | string | ❌ |
| image | file (jpg/jpeg/png/webp) | ❌ |

**Responses:**
| Code | Description |
|------|-------------|
| 201 | Category created successfully |
| 400 | Name is required |
| 401 | Not authenticated |
| 403 | Not authorized |

---

#### `PUT /categorie/{id}` or `PATCH /categorie/{id}`
Update a category. **Admin or Pharmacien only.**

**Headers:** `Authorization: Bearer <token>`

**Body (JSON) — any subset:**
```json
{
  "name": "New Name",
  "description": "Updated description"
}
```

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Category updated successfully |
| 400 | No valid fields provided |
| 401 | Not authenticated |
| 403 | Not authorized |
| 404 | Category not found |

---

#### `DELETE /categorie/{id}`
Delete a category. **Admin or Pharmacien only.**

Fails if the category still has products assigned to it.

**Headers:** `Authorization: Bearer <token>`

**Responses:**
| Code | Description |
|------|-------------|
| 200 | Category deleted successfully |
| 400 | Category has active products |
| 401 | Not authenticated |
| 403 | Not authorized |
| 404 | Category not found |

---


