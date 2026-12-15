# Project Constitution — Laravel High-Concurrency Ticket Booking

> **Tài liệu bất biến (Immutable Architecture & Engineering Principles)**
> Áp dụng cho toàn bộ tính năng phát triển theo quy trình **Spec-Driven Development (Spec Kit)** tại `.specify/`. Mọi thay đổi mã nguồn trái với Hiến chương này đều phải bị từ chối ở bước Review / CI Gate.

---

## Article I — Spec-Driven Development & Orchestrator Stop Gate

1. **Spec-First bắt buộc**: Mọi tính năng mới phải có đầy đủ bộ tài liệu tại `.specify/specs/<NNN-feature>/` gồm `spec.md`, `plan.md`, và `tasks.md` trước khi viết bất kỳ dòng code ứng dụng, migration hay cài đặt package nào.
2. **Stop Gate tuyệt đối**: Sau khi lập Spec Kit hoặc hoàn thành một Phase trong `tasks.md`, agent **BẮT BUỘC DỪNG LẠI**, trình bày báo cáo kiểm chứng và chỉ được chuyển sang Phase kế tiếp khi nhận được xác nhận tường minh từ người dùng (`"Approved Phase X"`).
3. **Phase-by-Phase Isolation**: Triển khai tuần tự từng Phase, mỗi Phase kết thúc bằng bộ kiểm thử xanh 100%, kiểm tra code style (`Pint`), và commit độc lập.

---

## Article II — Docker-Only Execution Environment

1. **Docker-Only CLI**: Mọi lệnh liên quan tới `php`, `artisan`, `composer`, `pint`, `phpunit`, `mysql`, `redis-cli` **BẮT BUỘC** chạy bên trong container qua `docker compose exec app ...` (hoặc service tương ứng `mysql`, `redis`, `worker`). Không phụ thuộc PHP/Composer cài đặt trên host.
2. **Platform Baseline**:
   - Runtime: `PHP 8.4-FPM` (`app`, `worker`), `Nginx` HTTPS tại `https://ticket-booking.dev` (`nginx`), `MySQL 8.4` (`mysql`), `Redis 7-Alpine` (`redis`).
   - Framework: `Laravel ^13.17`, `Laravel Sanctum ^4.5`.
3. **Test Isolation**: Toàn bộ bộ kiểm thử tự động (`php artisan test`) phải chạy cô lập trên SQLite `:memory:` (cấu hình `force="true"` cho cả `<env>` và `<server>` trong `phpunit.xml`) để bảo vệ toàn vẹn tập dữ liệu benchmark `175,000` bản ghi trên MySQL dev.

---

## Article III — Clean Architecture (Service Layer, Repository Pattern & SOLID)

1. **Layered Dependency Direction**: Mọi luồng nghiệp vụ tuân thủ cấu trúc phân tầng một chiều:
   `Controller` → `FormRequest` → `ServiceInterface` (`Service`) → `RepositoryInterface` (`EloquentRepository`) → `Model` → `BaseApiResource`.
2. **Dependency Injection**: Mọi Contract (`*RepositoryInterface`, `*ServiceInterface`) **BẮT BUỘC** bind trong `AppServiceProvider::register()`. Không khởi tạo trực tiếp Repository hoặc viết query Eloquent phức tạp trong Controller.
3. **Thin Controllers & API-First Backoffice**:
   - Controller chỉ nhận `FormRequest`, ủy quyền cho `Service`, và trả về `BaseApiResource` / `ResourceCollection` hoặc `JsonResponse`.
   - Giao diện Backoffice (Blade + Keen Theme) đóng vai trò Presentation Shell, toàn bộ dữ liệu DataTable và thao tác CRUD **BẮT BUỘC** gọi qua Backend REST API (`/api/v1/backoffice/...`), không truy vấn dữ liệu nghiệp vụ trực tiếp trong Blade View.
4. **Explicit Transaction & Rollback**: Mọi thao tác ghi dữ liệu đa bước hoặc cập nhật tồn kho/trạng thái đơn hàng phải bọc trong `App\Services\Concerns\HandlesTransactions::executeInTransaction()` (`DB::beginTransaction()` → `DB::commit()` / `DB::rollBack($startingLevel)`), có log cấu trúc và chuyển đổi Deadlock/Lock Wait (`1213` / `1205`) thành `409 TRANSACTION_LOCK_CONFLICT`.

---

## Article IV — API-First & RFC 7807 Problem Details

1. **Versioned API Namespaces**:
   - Storefront / Customer API: `/api/v1/...`
   - Backoffice Admin API: `/api/v1/backoffice/...`
2. **RFC 7807 Compliance**: Mọi lỗi API (`401`, `403`, `404`, `405`, `409`, `422`, `429`, `500`) **BẮT BUỘC** trả về qua `App\Exceptions\ProblemDetailsRenderer` với header `Content-Type: application/problem+json` và cấu trúc chuẩn `{ type, title, status, detail, instance }` (kèm các extension như `error_code`, `errors`, `retry_after`), đồng thời giữ nguyên HTTP headers quan trọng (`Retry-After`, `X-RateLimit-*`).
3. **Rate Limiting**: Mọi nhóm route API (Auth, Booking, Read, Backoffice Auth, Backoffice API) phải gắn named Rate Limiter (`throttle:*`) chống brute-force và spam request.

---

## Article V — Laravel Data Safety & Performance Discipline

1. **Mandatory `data_get()`**: Mọi thao tác đọc dữ liệu từ mảng/object động (`$validated`, `$filters`, `$data`, `$payload`, `$e->errorInfo`, response payload) **BẮT BUỘC** dùng `data_get($target, 'key', $default)` theo quy tắc tại `.agents/skills/laravel-data-safety/SKILL.md`.
2. **Mandatory `empty()` / `blank()`**: Cấm dùng so sánh thủ công `=== null`, `!== null`, `=== ''`, `!== ''`, `=== []`, `!== []`, `! isset($arr['key'])`. Phải dùng `empty()` / `blank()` (ưu tiên `blank()` khi giá trị `0` hoặc `'0'` là hợp lệ).
3. **Zero N+1 & Indexed Queries**:
   - Duy trì `Model::preventLazyLoading(! $this->app->isProduction())` trong `AppServiceProvider::boot()`.
   - Mọi truy vấn danh sách/chi tiết có quan hệ phải dùng `with([...])` Eager Loading.
   - Truy vấn phân trang trên bảng lớn (DataTable server-side / Cursor Pagination) phải bám sát Composite Indexes và dùng danh sách cột sort hợp lệ (sort-column allowlist) để chống SQL Injection và Filesort.

---

## Article VI — Security & Guard Isolation

1. **Strict Guard & Table Separation**:
   - Bảng `admins` (nhân sự vận hành Backoffice) và bảng `users` (khách hàng mua vé) **tách biệt hoàn toàn**.
   - Guard `admin`, Provider `admins`, và Password Broker `admins` trong `config/auth.php` độc lập hoàn toàn với guard `web` / customer `sanctum`.
   - Token hoặc session của `App\Models\User` **TUYỆT ĐỐI KHÔNG** được xác thực thành công vào `/backoffice` hay `/api/v1/backoffice/...`.
2. **Least Privilege & Super Admin Gate**:
   - Mọi hành động Backoffice kiểm tra quyền chi tiết theo cấu trúc `module.action` qua `spatie/laravel-permission` (`guard_name = 'admin'`).
   - Công cụ quan sát & vận hành hệ thống (`/telescope`, `/totem`) chỉ mở cho `Super Admin` thuộc guard `admin`.

---

## Article VII — Quality & Verification Gate

Trước khi kết thúc bất kỳ Phase nào hoặc tạo commit, bắt buộc pass 100% cả 3 chốt kiểm tra sau qua Docker:
1. **Code Style (`Laravel Pint`)**: `docker compose exec app composer cs-check` (tương đương `./vendor/bin/pint --test`) đạt `PASS` không lỗi định dạng.
2. **Automated Tests**: `docker compose exec app php artisan test` đạt 100% pass, không bỏ qua assertion, không làm vỡ test của các Phase trước.
3. **Data Safety Audit**: Lệnh `grep -rnE "(=== null)|(!== null)|(=== '')|(!== '')|(=== \[\])|(!== \[\])" app/ database/` trả về sạch hoàn toàn.
