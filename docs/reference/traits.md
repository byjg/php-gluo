---
sidebar_position: 420
title: Traits Reference
---

# Traits Reference

Traits provide reusable functionality for your models: the ActiveRecord pattern, automatic
timestamp management and soft deletes.

## Table of Contents

- [Overview](#overview)
- [ActiveRecord Trait](#activerecord-trait)
- [OaCreatedAt Trait](#oacreatedat-trait)
- [OaUpdatedAt Trait](#oaupdatedat-trait)
- [OaDeletedAt Trait](#oadeletedat-trait)
- [Using Multiple Traits](#using-multiple-traits)
- [Database Setup](#database-setup)
- [Custom Timestamp Fields](#custom-timestamp-fields)
- [Best Practices](#best-practices)

## Overview

The reference architecture provides three timestamp traits that combine:

- **ORM Functionality**: Automatic timestamp management from ByJG MicroOrm
- **OpenAPI Documentation**: Automatic schema generation for timestamps

**Location**: `ByJG\Gluo\Trait\` (byjg/gluo-core)

### Available Traits

| Trait          | Purpose                        | Field Name   | Auto-Updated     |
|----------------|--------------------------------|--------------|------------------|
| `OaCreatedAt`  | Track record creation time     | `created_at` | On INSERT, by the column default |
| `OaUpdatedAt`  | Track record modification time | `updated_at` | On INSERT/UPDATE, by the column definition |
| `OaDeletedAt`  | Soft delete support            | `deleted_at` | By `delete()`    |

The three properties are `syncWithDb: false`: the ORM never writes them. The database fills
`created_at` and `updated_at` (see [Database Setup](#database-setup)), and the repository's
`delete()` fills `deleted_at`.

## ActiveRecord Trait

**Location**: `ByJG\Gluo\Trait\ActiveRecord` (byjg/gluo-core)

MicroOrm's `ActiveRecord` trait (`new()`, `get()`, `fill()`, `save()`, `delete()`, `all()`, the
query methods; see [Active Record](https://opensource.byjg.com/docs/php/micro-orm/active-record))
plus one method, `getOrFail()`. codegen uses it for every ActiveRecord model (`--activerecord`).

```php
use ByJG\Gluo\Trait\ActiveRecord;

#[TableAttribute("note", validator: SchemaValidator::class)]
class Note
{
    use ActiveRecord;
    // ...
}
```

### getOrFail()

```php
public static function getOrFail(array|string|int|LiteralInterface $pk, ?string $message = null): static
```

Returns the record with this key, or throws `Error404Exception`, which the API answers with 404.
The message is `"<Model> not found"` (`"Note not found"`), or the one you pass. A composite key is
passed as an array.

```php
$note = Note::getOrFail($request->attribute('id'));
$note = Note::getOrFail($id, "There is no note $id");
```

It is the ActiveRecord counterpart of `BaseService::getOrFail()` in the Repository pattern, and
what Laravel calls `findOrFail()`: the controller does not write the null check before it shows,
changes or deletes a record. `get()` is still there for when a missing record is not an error.

To move an existing model, import `ByJG\Gluo\Trait\ActiveRecord` instead of
`ByJG\MicroOrm\Trait\ActiveRecord`; everything else stays.

## OaCreatedAt Trait

Maps the creation timestamp, which the database sets when a record is inserted.

**Location**: `ByJG\Gluo\Trait\OaCreatedAt` (byjg/gluo-core)

### Usage

```php
<?php

namespace RestReferenceArchitecture\Model;

use ByJG\MicroOrm\Attributes\TableAttribute;
use ByJG\Gluo\Trait\OaCreatedAt;
use OpenApi\Attributes as OA;

#[OA\Schema(required: ["id", "name"], type: "object")]
#[TableAttribute("products")]
class Product
{
    use OaCreatedAt;  // Adds created_at functionality

    protected int $id;
    protected string $name;

    // Getters and setters...
}
```

### What It Provides

```php
// Property definition
protected string|null $createdAt = null;

// Getter
public function getCreatedAt(): ?string

// Setter
public function setCreatedAt(?string $value): static

// ORM Attribute
#[FieldAttribute(fieldName: "created_at", syncWithDb: false)]

// OpenAPI Attribute
#[OA\Property(type: "string", format: "date-time", readOnly: true, nullable: true)]
```

### Behavior

```php
$product = new Product();
$product->setName('Widget');

// created_at is null
echo $product->getCreatedAt(); // null

$repository->save($product);

// created_at is set by the database; read the record again to see it
$product = $repository->get($product->getId());
echo $product->getCreatedAt(); // "2024-01-15 10:30:45"

// Later updates don't change created_at
$product->setName('Updated Widget');
$repository->save($product);
echo $product->getCreatedAt(); // Still "2024-01-15 10:30:45"
```

### OpenAPI Schema

When using this trait, the OpenAPI schema automatically includes:

```yaml
Product:
  type: object
  properties:
    createdAt:
      type: [string, "null"]
      format: date-time
      readOnly: true
```

The date is set by the database, so it is `readOnly`: the API returns it, and neither a
request body nor the validation of a `save()` requires it.

## OaUpdatedAt Trait

Maps the modification timestamp, which the database sets whenever a record is inserted or updated.

**Location**: `ByJG\Gluo\Trait\OaUpdatedAt` (byjg/gluo-core)

### Usage

```php
<?php

namespace RestReferenceArchitecture\Model;

use ByJG\Gluo\Trait\OaUpdatedAt;

class Product
{
    use OaUpdatedAt;  // Adds updated_at functionality

    // Other properties...
}
```

### What It Provides

```php
// Property definition
protected string|null $updatedAt = null;

// Getter
public function getUpdatedAt(): ?string

// Setter
public function setUpdatedAt(?string $value): static

// ORM Attribute
#[FieldAttribute(fieldName: "updated_at", syncWithDb: false)]

// OpenAPI Attribute
#[OA\Property(type: "string", format: "date-time", readOnly: true, nullable: true)]
```

### Behavior

```php
$product = new Product();
$product->setName('Widget');

$repository->save($product);
echo $product->getUpdatedAt(); // "2024-01-15 10:30:45"

// Wait a moment...
sleep(2);

$product->setName('Updated Widget');
$repository->save($product);
echo $product->getUpdatedAt(); // "2024-01-15 10:30:47" (updated!)
```

## OaDeletedAt Trait

Provides soft delete: with a `deleted_at` column mapped, the repository's `delete()` sets it instead of
removing the row, and every query of the repository (`get()`, `getByQuery()`, ActiveRecord `get()`/`all()`)
adds `deleted_at is null`, so the record disappears while it stays in the table.

**Location**: `ByJG\Gluo\Trait\OaDeletedAt` (byjg/gluo-core)

### Usage

```php
<?php

namespace RestReferenceArchitecture\Model;

use ByJG\Gluo\Trait\OaDeletedAt;

class Product
{
    use OaDeletedAt;  // Adds deleted_at functionality

    // Other properties...
}
```

### What It Provides

```php
// Property definition
protected string|null $deletedAt = null;

// Getter
public function getDeletedAt(): ?string

// Setter
public function setDeletedAt(?string $value): static
```

### Behavior

```php
$product = $repository->get($id);
echo $product->getDeletedAt(); // null (not deleted)

// Soft delete: UPDATE products SET deleted_at = now
$repository->delete($id);

$repository->get($id); // null: the queries skip deleted rows
```

### Service Layer Integration

Nothing to add: `BaseService::delete($id)` calls the repository's `delete()`, which soft-deletes, and
`BaseService::list()` and `getOrFail()` do not return deleted records. The `NoteController` of the
starter (`DELETE /note/{id}`) uses the same behaviour through the ActiveRecord `delete()`.

## Using Multiple Traits

Combine traits for complete timestamp tracking:

```php
<?php

namespace RestReferenceArchitecture\Model;

use ByJG\MicroOrm\Attributes\FieldAttribute;
use ByJG\MicroOrm\Attributes\TableAttribute;
use OpenApi\Attributes as OA;
use ByJG\Gluo\Trait\OaCreatedAt;
use ByJG\Gluo\Trait\OaUpdatedAt;
use ByJG\Gluo\Trait\OaDeletedAt;

#[OA\Schema(required: ["id", "name"], type: "object")]
#[TableAttribute("products")]
class Product
{
    use OaCreatedAt;   // Track creation
    use OaUpdatedAt;   // Track updates
    use OaDeletedAt;   // Soft deletes

    #[OA\Property(type: "integer", format: "int32")]
    #[FieldAttribute(primaryKey: true, fieldName: "id")]
    protected int|null $id = null;

    #[OA\Property(type: "string")]
    #[FieldAttribute(fieldName: "name")]
    protected string $name;

    // Getters and setters...
}
```

### Complete Lifecycle Example

```php
// CREATE
$product = new Product();
$product->setName('Widget');

$repository->save($product);

echo $product->getCreatedAt(); // "2024-01-15 10:30:45"
echo $product->getUpdatedAt(); // "2024-01-15 10:30:45"
echo $product->getDeletedAt(); // null

// UPDATE
sleep(2);
$product->setName('Updated Widget');
$repository->save($product);

echo $product->getCreatedAt(); // "2024-01-15 10:30:45" (unchanged)
echo $product->getUpdatedAt(); // "2024-01-15 10:30:47" (updated!)
echo $product->getDeletedAt(); // null

// SOFT DELETE
$repository->delete($product->getId());
$repository->get($product->getId()); // null: the row stays, with deleted_at set
```

The timestamps shown are read back from the database (`$repository->get()`): the database sets them,
not `save()`.

## Database Setup

### Migration Example

The database sets the timestamps, so the columns need their defaults (MySQL, as in the starter's
`db/migrations/up/00001-create-table-examples.sql`):

```sql
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    price DECIMAL(10,2),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at DATETIME NULL
);
```

PostgreSQL and SQLite have no `ON UPDATE`: the starter's dialects use a trigger for `updated_at`
(`.db-dialects/postgres` and `.db-dialects/sqlite`).

### Using Code Generator

The code generator automatically adds timestamp fields:

```bash
php gluo --env=dev codegen:model --table=products --save
```

Generates:

```php
class Product
{
    use OaCreatedAt;
    use OaUpdatedAt;
    // Other fields...
}
```

## Custom Timestamp Fields

### Custom Field Names

If your database uses different column names:

```php
use ByJG\MicroOrm\Trait\CreatedAt;
use ByJG\MicroOrm\Attributes\FieldAttribute;
use OpenApi\Attributes as OA;

trait CustomCreatedAt
{
    use CreatedAt;

    #[OA\Property(type: "string", format: "date-time", readOnly: true, nullable: true)]
    #[FieldAttribute(fieldName: "date_created", syncWithDb: false)]
    protected string|null $createdAt = null;
}
```

### Custom Timestamp Format

Declare the getter in the model: a method of the class replaces the trait's.

```php
class Product
{
    use OaCreatedAt;

    public function getCreatedAt(): ?string
    {
        return $this->createdAt ? date('c', strtotime($this->createdAt)) : null; // ISO 8601
    }
}
```

### Additional Timestamp Fields

Create custom timestamp traits:

```php
<?php

namespace RestReferenceArchitecture\Trait;

use ByJG\MicroOrm\Attributes\FieldAttribute;
use OpenApi\Attributes as OA;

trait OaPublishedAt
{
    #[OA\Property(type: "string", format: "date-time", readOnly: true, nullable: true)]
    #[FieldAttribute(fieldName: "published_at", syncWithDb: false)]
    protected string|null $publishedAt = null;

    public function getPublishedAt(): ?string
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(?string $value): static
    {
        $this->publishedAt = $value;
        return $this;
    }

    public function isPublished(): bool
    {
        return !empty($this->publishedAt) &&
               strtotime($this->publishedAt) <= time();
    }

    public function publish(): static
    {
        $this->publishedAt = date('Y-m-d H:i:s');
        return $this;
    }

    public function unpublish(): static
    {
        $this->publishedAt = null;
        return $this;
    }
}
```

## Best Practices

### 1. Always Use Timestamp Traits

```php
// Good - Automatic tracking
class Product
{
    use OaCreatedAt;
    use OaUpdatedAt;
}

// Bad - Manual tracking (error-prone)
class Product
{
    protected string $createdAt;

    public function setCreatedAt(string $value) {
        $this->createdAt = $value;
    }
}
```

### 2. Use OaDeletedAt for Audit Trail

```php
// Keep deleted records for audit: with OaDeletedAt, $repository->delete($id) only sets deleted_at
class Order
{
    use OaDeletedAt;
}
```

The queries skip the deleted rows on their own; there is no `deleted_at IS NULL` filter to write.

### 3. Give the Timestamp Columns Their Defaults

```sql
-- Good - the database sets them
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
deleted_at DATETIME NULL

-- Bad - the ORM does not write them (syncWithDb: false), so they stay NULL
created_at DATETIME NULL,
updated_at DATETIME NULL
```

### 4. Combine with ActiveRecord

```php
class Product
{
    use ActiveRecord;
    use OaCreatedAt;
    use OaUpdatedAt;
    use OaDeletedAt;
}

Product::all();          // non-deleted records only
Product::get($id)?->delete(); // soft delete
```

### 5. Document Timestamp Behavior

```php
/**
 * Product Model
 *
 * Timestamps:
 * - created_at: Set automatically on first save
 * - updated_at: Updated automatically on every save
 * - deleted_at: Set manually for soft deletes
 */
class Product
{
    use OaCreatedAt;
    use OaUpdatedAt;
    use OaDeletedAt;
}
```

## Troubleshooting

### Timestamps Not Updating

**Problem**: `updated_at` not changing on save

**Solution**: The database sets `updated_at`. Check the column has `ON UPDATE CURRENT_TIMESTAMP`
(MySQL) or the update trigger (PostgreSQL, SQLite).

### Timezone Issues

**Problem**: Timestamps in wrong timezone

**Solution**: The database writes them, in its own timezone. The starter sets the container's
timezone (`ENV TZ` in `docker/Dockerfile`) from the installer's *Timezone* answer.

### NULL Timestamps

**Problem**: All timestamps are NULL

**Solution**: Check database column allows NULL and ORM mapping is correct:

```sql
SHOW COLUMNS FROM products LIKE '%_at';
```

## Related Documentation

- [ORM Usage Guide](../guides/orm.md)
- [Code Generator](code-generator.md)
- [Advanced Repository Patterns](../guides/repository-advanced.md)
- [Service Patterns](../guides/services.md)
