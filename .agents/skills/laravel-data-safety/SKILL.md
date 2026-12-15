---
name: laravel-data-safety
description: >-
  Enforces mandatory Laravel data-access and null/empty checking conventions for this project:
  using data_get() for safe array/object retrieval and empty() or blank() instead of manual null/'' comparisons.
  Activate whenever creating, editing, refactoring, or reviewing PHP/Laravel code in this repository.
---

# Laravel Data Safety & Null-Checking Conventions

Follow these two mandatory coding conventions across all PHP files (`Controllers`, `Services`, `Repositories`, `Resources`, `Middlewares`, `Commands`, `Jobs`, `Seeders`, etc.) in this project.

## Rule 1: Always Use `data_get()` When Retrieving Data

Never access array keys or nested structures directly via `$array['key']` or `$array['nested']['key']` (even with `??`), as missing intermediate keys or unexpected types (`null`, objects vs arrays) can trigger `Undefined array key` warnings or `TypeError` exceptions.

- **Don't:**
  ```php
  $perPage = (int) ($validated['per_page'] ?? 15);
  $email = $data['email'];
  $sqlState = (string) ($e->errorInfo[0] ?? '');
  ```
- **Do:**
  ```php
  $perPage = (int) data_get($validated, 'per_page', 15);
  $email = (string) data_get($data, 'email', '');
  $sqlState = (string) data_get($e->errorInfo, 0, '');
  ```

> **Note:** Assigning keys on an array you own (e.g., `$payload['data'] = $data;`) or static config arrays (validation `rules()`, Eloquent `with(['items.ticket'])`) is normal array construction, not data retrieval.

## Rule 2: Always Use `empty()` or `blank()` Instead of `null` / `''` Checks

Never write manual comparisons like `$val === null`, `$val !== null`, `$val === ''`, `$val !== ''`, `$arr === []`, `$arr !== []`, or `! isset($arr['key'])`. Use `blank()` / `! blank()` or `empty()` / `! empty()` instead.

### Choosing Between `blank()` and `empty()`
- Prefer **`blank($value)` / `! blank($value)`** for strings, query filters, headers, IDs, or numeric inputs where `0`, `'0'`, or `false` are valid values:
  - `blank(null)` -> `true`
  - `blank('')` -> `true`
  - `blank('   ')` -> `true`
  - `blank(0)` -> `false` (preserves valid `0` stock/amount/retry_after!)
- Use **`empty($value)` / `! empty($value)`** (or `blank()`) for checking nullable Eloquent models, tokens, or arrays where truthiness/non-emptiness is desired.

- **Don't:**
  ```php
  if ($idempotencyKey !== null && $idempotencyKey !== '') { ... }
  if ($existingOrder !== null) { ... }
  if (! isset($data['available_stock'])) { ... }
  if ($chunk !== []) { ... }
  ```
- **Do:**
  ```php
  if (! blank($idempotencyKey)) { ... }
  if (! empty($existingOrder)) { ... }
  if (blank(data_get($data, 'available_stock'))) { ... }
  if (! empty($chunk)) { ... }
  ```

## Self-Verification Step

Before completing any PHP code changes, run this quick audit on modified directories to verify no raw `['key']` reads or `=== null` / `!== ''` comparisons were introduced:

```bash
grep -rnE "(=== null)|(!== null)|(=== '')|(!== '')|(=== \[\])|(!== \[\])" app/ database/
```
