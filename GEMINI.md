# Project Context: Laravel High-Concurrency Ticket Booking

## 1. Environment & Stack
- OS: Windows 11 + WSL2 Ubuntu
- Docker Compose (5 containers): `app` (PHP 8.4-FPM), `nginx`, `mysql` (8.4), `redis` (7-Alpine), `worker`
- Framework: Laravel (API-first)
- Rules:
  - Chạy mọi lệnh artisan/composer qua `docker compose exec app ...`
  - Khi lấy dữ liệu từ mảng/object phải dùng `data_get()` (kèm giá trị mặc định phù hợp) để tránh lỗi/exception khi thiếu key hoặc dữ liệu rỗng.
  - Khi kiểm tra `null`, chuỗi rỗng `''` hoặc mảng rỗng `[]`, phải dùng `empty()` hoặc `blank()` (ưu tiên `blank()` khi giá trị `0` là hợp lệ) thay vì so sánh thủ công `=== null`, `!== null`, `=== ''`, `!== ''` (xem chi tiết tại `.agents/skills/laravel-data-safety/SKILL.md`).

## 2. Current Status — Week 1 (v1.0 - Đã hoàn thành 100%)
- Docker stack chạy ổn định, đã kết nối MySQL Workbench.
- Schema & Migrations với Foreign Keys + Composite Indexes:
  - `users` (`role`: `admin`/`customer`, `idx_users_role`)
  - `tickets` (`total_stock`, `available_stock`, `sale_start_at`, `status`; index: `status, sale_start_at, id`)
  - `orders` (`idempotency_key` unique nullable, `status`; index: `user_id, status, created_at`)
  - `order_items` (`uq_order_items_order_ticket`, `idx_order_items_ticket_created`), `payments` (`idx_payments_order_status`, `idx_payments_status_paid_at`)
- Seeder `175,000` records dùng chunk insert (`2,000` rows/batch, hoàn tất ~6.5s).
- Architecture: Service Layer + Repository Pattern (Contracts + DI trong `AppServiceProvider`), `BaseApiResource`, Global Exception Handler chuẩn RFC 7807 (`application/problem+json`).
- Auth (`laravel/sanctum`) + RBAC Middleware (`role:admin`, `role:customer,admin`).
- MySQL Optimization:
  - `Model::preventLazyLoading()` + Eager Loading `with(['items.ticket', 'payments'])` chống N+1 (`151` -> `4` queries).
  - Cursor Pagination bám sát Composite Index + `DB::transaction` kèm `lockForUpdate()` sắp xếp theo `ticket_id` chống Deadlock.
  - Lệnh benchmark `php artisan db:benchmark-week1` & báo cáo `docs/week1-mysql-optimization.md` + 9/9 Feature/Unit tests pass.

## 3. Backoffice Portal (`001-backoffice` - Đã hoàn thành 100%)
- **Isolated Admin Guard & Auth (`/backoffice`, `/api/v1/backoffice/...`):**
  - Tách riêng bảng `admins`, guard `admin`, provider `admins`, password broker `admins` (`config/auth.php`).
  - Hỗ trợ Web Session + Remember Me + Forgot/Reset Password + intended redirect (`/backoffice/login`), đồng bộ Sanctum stateful API (`admin.api`).
- **RBAC (`spatie/laravel-permission`):**
  - 7 modules / 32 permissions (`guard_name = 'admin'`), `Gate::before` cho `Super Admin`, UI Permission Tree dạng Master-Detail + Progress Bar, CRUD Roles & Admins.
- **Business Modules (Server-side DataTable + Reusable Blade Components):**
  - Đầy đủ CRUD + filter + shared Date Range Modal (`<x-backoffice.filter-bar>`, `<x-backoffice.date-range-input>`, `<x-backoffice.modal>`) cho `Users`, `Tickets`, `Orders`, `Payments` và `Dashboard` KPIs.
  - Xử lý tồn kho nguyên tử (`lockForUpdate()` sắp xếp `ticket_id`, hoàn tồn kho khi hủy/xóa/refund đơn) và chống N+1 (`with(['user', 'items.ticket', 'payments'])`).
- **Observability & Scheduler:**
  - `laravel/telescope` (`/telescope`) & `studio/laravel-totem` (`/totem`, prefix `totem_`) bảo vệ chặt chẽ chỉ cho `Super Admin` trên guard `admin` + `scheduler` service (`php artisan schedule:work`) trong `docker-compose.yml`.

## 4. Week 2 Goals (v2.0 - Concurrency & Redis - Tiếp theo)
- Redis Cache-Aside, Invalidation, chống Cache Stampede.
- Redis Distributed Lock + Lua Script trừ tồn kho nguyên tử (chống overselling).
- Middleware Idempotency Key chống duplicate orders.
- Test 200 CCU + log benchmark.
