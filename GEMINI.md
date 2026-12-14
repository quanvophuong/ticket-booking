# Project Context: Laravel High-Concurrency Ticket Booking

## 1. Environment & Stack
- OS: Windows 11 + WSL2 Ubuntu
- Docker Compose (5 containers): `app` (PHP 8.4-FPM), `nginx`, `mysql` (8.4), `redis` (7-Alpine), `worker`
- Framework: Laravel (API-first)
- Rules: Chạy mọi lệnh artisan/composer qua `docker compose exec app ...`

## 2. Current Status (Đã xong)
- Docker stack chạy ổn định, đã kết nối MySQL Workbench.
- Laravel welcome page hoạt động.

## 3. Remaining Week 1 Tasks (v1.0 - Cần làm ngay)
- Schema & Migrations với Foreign Keys + Composite Indexes:
  - `users` (role: admin/customer)
  - `tickets` (total_stock, available_stock, sale_start_at, status; index: status, sale_start_at, id)
  - `orders` (idempotency_key unique nullable, status; index: user_id, status, created_at)
  - `order_items`, `payments`
- Seeder 100k+ records (dùng chunk insert).
- Architecture: Service Layer, Repository Pattern, SOLID, Base API Resource, Global Exception Handler (RFC 7807).
- Auth (Sanctum) + RBAC.
- MySQL Optimization: EXPLAIN ANALYZE, Eager Loading chống N+1, Cursor Pagination, DB Transaction.

## 4. Week 2 Goals (v2.0 - Concurrency & Redis)
- Redis Cache-Aside, Invalidation, chống Cache Stampede.
- Redis Distributed Lock + Lua Script trừ tồn kho nguyên tử (chống overselling).
- Middleware Idempotency Key chống duplicate orders.
- Test 200 CCU + log benchmark.