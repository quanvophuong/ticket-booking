# Implementation Tasks: 001-backoffice

> **Quy trình thực thi (Stop Gate):**
> Mỗi Phase được implement tuần tự. Sau khi hoàn tất toàn bộ task và bước kiểm chứng của một Phase, **DỪNG LẠI** báo cáo kết quả và chỉ bắt đầu Phase tiếp theo khi nhận được phản hồi **`"Approved Phase X"`**.

---

## Phase 1: Foundation — Schema `admins`, Guard `admin`, `spatie/laravel-permission`, Middleware & Auth API

**Goal:** Tách bảng `admins`, cấu hình guard/provider/broker `admin`, cài `spatie/laravel-permission`, dựng Auth API (`/api/v1/backoffice/auth/*`) và seed sẵn `Super Admin` + 32 permissions.

- [x] **T1.1** Bổ sung scripts `cs-check` (`pint --test`) và `cs-fix` (`pint`) vào `composer.json`.
- [x] **T1.2** Cài package `spatie/laravel-permission` qua `docker compose exec app composer require spatie/laravel-permission` và publish config/migration.
- [x] **T1.3** Tạo migration `create_admins_table` (bao gồm `admins` + `admin_password_reset_tokens`) và migration `add_tree_metadata_to_spatie_tables` (`permissions.module`, `permissions.display_name`, `permissions.sort_order`, `idx_permissions_guard_module_sort`; `roles.description`, `roles.is_system`).
- [x] **T1.4** Tạo model `App\Models\Admin` (`HasApiTokens`, `HasRoles`, `Notifiable`, `CanResetPassword`, `$guard_name = 'admin'`, `is_active`, `last_login_at`) và `AdminFactory`.
- [x] **T1.5** Cập nhật `config/auth.php` (guard `admin`, provider `admins`, password broker `admins`) và `config/sanctum.php` / `bootstrap/app.php` (`statefulApi()`, middleware aliases `admin.auth`, `admin.api`, `permission`, `spatie.role`, `role_or_permission`).
- [x] **T1.6** Cập nhật `App\Exceptions\ProblemDetailsRenderer` bắt `Spatie\Permission\Exceptions\UnauthorizedException` trả chuẩn RFC 7807 `403` (`INSUFFICIENT_PERMISSION`).
- [x] **T1.7** Tạo `EnsureAdminAuthenticated`, `EnsureAdminApiAuthenticated`, `Gate::before` (`Super Admin`) và named rate limiters `backoffice-auth`, `backoffice-api` trong `AppServiceProvider`.
- [x] **T1.8** Tạo `BackofficeAuthServiceInterface` / `BackofficeAuthService`, `AdminRepositoryInterface` / `EloquentAdminRepository`, `AdminResource`, `Backoffice\Api\AuthController` (`login`, `logout`, `me`) và routes `/api/v1/backoffice/auth/*`.
- [x] **T1.9** Tạo `BackofficePermissionSeeder` (32 permissions + role `Super Admin` + role `Admin`) và `AdminSeeder` (`superadmin@ticketbooking.test`, `admin@ticketbooking.test`); chạy `migrate` + `db:seed` qua Docker.
- [x] **T1.10** Viết Feature Test `tests/Feature/Backoffice/BackofficeAuthAndGuardIsolationTest.php` kiểm chứng: Admin login/me/logout, Remember/Active check, Customer token bị chặn `403 ADMIN_GUARD_REQUIRED`, và `backoffice-auth` rate limit `429`.

**Verification Phase 1:**
- `docker compose exec app php artisan route:list --path=api/v1/backoffice`
- `docker compose exec app php artisan test` (100% pass)
- `docker compose exec app composer cs-check` (100% pass)
- `grep -rnE "(=== null)|(!== null)|(=== '')|(!== '')|(=== \[\])|(!== \[\])" app/ database/` (clean)

**Suggested Commit:** `feat(backoffice): phase 1 - admins schema, guard isolation, spatie permission & auth api`  
**Stop Gate:** Dừng lại báo cáo Phase 1, chờ **`"Approved Phase 2"`**.

---

## Phase 2: Keen v1.3.1 Theme Cleanup, Core Blade Layouts, Auth UI & Dashboard Shell

**Goal:** Tinh gọn theme Keen v1.3.1 (363 MB → ~6–8 MB), xóa toàn bộ thư mục thừa `resources/backoffice-theme/`, dựng Blade Layout cốt lõi (`app`, `auth`), JS helpers và luồng Web Auth (`/backoffice/login`, `Forgot Password`, `Reset Password`).

- [x] **T2.1** Trích xuất CSS/JS/Fonts/Media cốt lõi từ `resources/backoffice-theme/keen_v1.3.1/keen_v1.3.1/theme/classic/assets/` sang `public/vendor/backoffice/assets/` theo đúng danh sách tại `plan.md` mục 1.3.
- [x] **T2.2** Xóa bỏ toàn bộ thư mục mẫu thừa `resources/backoffice-theme/` (Gulp `tools/`, 165 trang HTML mẫu, demo2..5, docs, 27 plugin thừa, `.rtl.css`, unminified duplicates).
- [x] **T2.3** Xây dựng Core Blade Layouts & Partials tại `resources/views/backoffice/`:
  - `layouts/app.blade.php` (Sidebar Left Menu, Topbar, Breadcrumb, Content, Alerts, Global JS config `window.BACKOFFICE_PERMISSIONS`)
  - `layouts/auth.blade.php` (`login-v1` đã dọn sạch social/signup mẫu)
  - `partials/sidebar.blade.php` (ẩn/hiện từng menu item theo `$admin->can(...)` và nhóm `System / Monitoring` chỉ hiện với `Super Admin`)
  - `partials/topbar.blade.php` & `partials/alerts.blade.php`
- [x] **T2.4** Tạo `public/vendor/backoffice/js/backoffice-api.js` (CSRF header, RFC 7807 error parser, Toastr/SweetAlert2 handler, `401` auto-redirect) và `public/vendor/backoffice/js/datatable-factory.js`.
- [x] **T2.5** Tạo `Backoffice\Web\AuthController` + `ForgotPasswordController` + `ResetPasswordController` và views `auth/login.blade.php`, `auth/forgot-password.blade.php`, `auth/reset-password.blade.php` dùng password broker `admins`.
- [x] **T2.6** Tạo `Backoffice\Web\DashboardController` + `dashboard/index.blade.php` và đăng ký Web routes tại `routes/backoffice.php` (nạp vào `bootstrap/app.php` với prefix `backoffice` và middleware `web`).
- [x] **T2.7** Viết Feature Test `tests/Feature/Backoffice/BackofficeWebAuthTest.php` kiểm chứng: truy cập `/backoffice` chưa login → redirect `/backoffice/login`; login + Remember Me; logout; forgot password tạo token ở `admin_password_reset_tokens` & reset password thành công; customer không thể login vào `/backoffice/login`.

**Verification Phase 2:**
- Kiểm tra dung lượng `du -sh public/vendor/backoffice/assets` (~6–8 MB) và xác nhận `resources/backoffice-theme` đã bị xóa.
- `docker compose exec app php artisan route:list --path=backoffice`
- `docker compose exec app php artisan test` & `composer cs-check` (100% pass).

**Suggested Commit:** `feat(backoffice): phase 2 - cleaned keen theme layout, web auth & forgot password flow`  
**Stop Gate:** Dừng lại báo cáo Phase 2, chờ **`"Approved Phase 3"`**.

---

## Phase 3: RBAC API & UI — Permission Tree, Roles CRUD & Admins CRUD

**Goal:** Hoàn thiện đầy đủ Backend API & giao diện DataTable + Modal cho `Roles` (cây thư mục phân quyền `module.action`) và `Admins` (gán Role + khóa/mở khóa tài khoản).

- [x] **T3.1** Tạo `PermissionRepositoryInterface` / `EloquentPermissionRepository` và `RoleRepositoryInterface` / `EloquentRoleRepository` (bindings trong `AppServiceProvider`).
- [x] **T3.2** Tạo `RoleServiceInterface` / `RoleService` (build Permission Tree nhóm theo `module`, CRUD Role với guardrail không xóa/đổi tên `Super Admin`, đồng bộ permissions trong `HandlesTransactions` + clear Spatie cache).
- [x] **T3.3** Tạo `AdminServiceInterface` / `AdminService` (CRUD Admin, sync roles trong transaction, chặn tự xóa chính mình hoặc vô hiệu hóa `Super Admin` cuối cùng).
- [x] **T3.4** Tạo `FormRequest`s (`ListRolesRequest`, `StoreRoleRequest`, `UpdateRoleRequest`, `ListAdminsRequest`, `StoreAdminRequest`, `UpdateAdminRequest`), `RoleResource`, `PermissionTreeResource`, `Backoffice\Api\PermissionController`, `RoleController`, `AdminController`.
- [x] **T3.5** Xây dựng `public/vendor/backoffice/js/permission-tree.js` (tick cha tự tick con, bỏ tick cha tự bỏ tick con, cập nhật trạng thái `indeterminate` khi chọn một phần node con).
- [x] **T3.6** Tạo Web Controllers & Blade Views `roles/index.blade.php` (`public/vendor/backoffice/js/modules/roles.js`) và `admins/index.blade.php` (`public/vendor/backoffice/js/modules/admins.js`) với nút thao tác ẩn/hiện theo quyền.
- [x] **T3.7** Viết Feature Test `tests/Feature/Backoffice/BackofficeRbacTest.php` kiểm chứng: Permission Tree structure, Role CRUD + bảo vệ `Super Admin`, Admin CRUD + gán Role, và từ chối `403 INSUFFICIENT_PERMISSION` khi thiếu quyền API.

**Verification Phase 3:**
- `docker compose exec app php artisan test` & `composer cs-check` (100% pass).
- Kiểm tra `data-safety` grep audit.

**Suggested Commit:** `feat(backoffice): phase 3 - permission tree, roles crud & admins management`  
**Stop Gate:** Dừng lại báo cáo Phase 3, chờ **`"Approved Phase 4"`**.

---

## Phase 4: Business Modules (Part 1) — Users & Tickets CRUD (DataTable API + UI)

**Goal:** Triển khai đầy đủ API DataTable + CRUD (Service/Repository Pattern + RFC 7807) và giao diện Backoffice cho 2 module `Users` (Customers) và `Tickets`.

- [x] **T4.1** Tạo `UserRepositoryInterface` / `EloquentUserRepository` và mở rộng `TicketRepositoryInterface` / `EloquentTicketRepository` với `paginateForDataTable()` (sort allowlist, filter, search).
- [x] **T4.2** Tạo `BackofficeUserServiceInterface` / `BackofficeUserService` và `BackofficeTicketServiceInterface` / `BackofficeTicketService` (xử lý `QueryException` khóa ngoại `restrictOnDelete` khi xóa ticket đã có đơn → `409 TICKET_IN_USE`).
- [x] **T4.3** Tạo `FormRequest`s, `BackofficeUserResource`, `Backoffice\Api\UserController` và `Backoffice\Api\TicketController` + gắn middleware permission (`users.*`, `tickets.*`).
- [x] **T4.4** Tạo Web Controllers, Views & JS (`users/index.blade.php`, `public/vendor/backoffice/js/modules/users.js`, `tickets/index.blade.php`, `public/vendor/backoffice/js/modules/tickets.js`) gồm DataTable server-side, bộ lọc, modal View Detail, Create/Edit Form & Delete confirm (SweetAlert2).
- [x] **T4.5** Viết Feature Test `tests/Feature/Backoffice/BackofficeUsersAndTicketsTest.php` kiểm chứng DataTable server-side (search/sort/filter), CRUD, phân quyền, và lỗi `409 TICKET_IN_USE` khi xóa vé đã có đơn.

**Verification Phase 4:**
- `docker compose exec app php artisan test` & `composer cs-check` (100% pass).

**Suggested Commit:** `feat(backoffice): phase 4 - users and tickets crud with server-side datatable`  
**Stop Gate:** Dừng lại báo cáo Phase 4, chờ **`"Approved Phase 5"`**.

---

## Phase 5: Business Modules (Part 2) — Orders, Payments CRUD & Dashboard KPIs

**Goal:** Triển khai API DataTable + CRUD cho `Orders`, `Payments` (kèm hoàn tồn kho nguyên tử trong `HandlesTransactions` khi hủy/xóa đơn) và Dashboard Summary API + UI.

- [x] **T5.1** Tạo `PaymentRepositoryInterface` / `EloquentPaymentRepository`, `DashboardServiceInterface` / `DashboardService`, và mở rộng `EloquentOrderRepository` (`paginateForDataTable()` kèm `with(['user', 'items.ticket', 'payments'])` chống N+1).
- [x] **T5.2** Tạo `BackofficeOrderServiceInterface` / `BackofficeOrderService` (tạo đơn thủ công dùng `lockForUpdate()`, cập nhật trạng thái đơn có hoàn tồn kho khi chuyển sang `cancelled`/`expired`, xóa đơn an toàn trong transaction) và `BackofficePaymentServiceInterface` / `BackofficePaymentService` (tạo/cập nhật thanh toán đồng bộ `paid_at` & trạng thái đơn).
- [x] **T5.3** Tạo `FormRequest`s, `Backoffice\Api\OrderController`, `Backoffice\Api\PaymentController`, `Backoffice\Api\DashboardController` + gắn permission middleware (`orders.*`, `payments.*`).
- [x] **T5.4** Tạo Views & JS (`orders/index.blade.php`, `orders/show.blade.php`, `modules/orders.js`, `payments/index.blade.php`, `modules/payments.js`, `modules/dashboard.js`).
- [x] **T5.5** Viết Feature Test `tests/Feature/Backoffice/BackofficeOrdersAndPaymentsTest.php` kiểm chứng: zero N+1 trên `GET /api/v1/backoffice/orders`, đặt đơn & hủy đơn hoàn tồn kho nguyên tử, cập nhật thanh toán đồng bộ đơn, và Dashboard Summary.

**Verification Phase 5:**
- `docker compose exec app php artisan test` & `composer cs-check` (100% pass).

**Suggested Commit:** `feat(backoffice): phase 5 - orders, payments crud with atomic stock restore & dashboard`  
**Stop Gate:** Dừng lại báo cáo Phase 5, chờ **`"Approved Phase 6"`**.

---

## Phase 6: Observability & Scheduler — Laravel Telescope & Laravel Totem

**Goal:** Tích hợp Laravel Telescope (`/telescope`) và Laravel Totem (`/totem`, kèm fallback Plan B nếu conflict), bảo vệ chặt chẽ chỉ cho `Super Admin` ở guard `admin`, và gắn vào mục **System / Monitoring** trên Left Menu.

- [x] **T6.1** Cài đặt `laravel/telescope` qua `docker compose exec app composer require laravel/telescope`, chạy `telescope:install` và `migrate`.
- [x] **T6.2** Cấu hình `config/telescope.php` (`'middleware' => ['web', 'admin.auth']`) và `TelescopeServiceProvider::gate()` (`Gate::define('viewTelescope', fn ($user) => $user instanceof Admin && $user->hasRole('Super Admin'))`); xác nhận `phpunit.xml` giữ `TELESCOPE_ENABLED=false`.
- [x] **T6.3** Kiểm thử cài đặt `studio/laravel-totem:^13.0` qua `docker compose exec app composer require studio/laravel-totem`:
  - **Nếu thành công (Plan A):** Đặt `TOTEM_TABLE_PREFIX=totem_`, chạy `totem:assets` & `migrate`, cấu hình `config/totem.php` (`'middleware' => ['web', 'admin.auth']`) và `Totem::auth(...)` chỉ cho `Super Admin` trên guard `admin`.
  - **Nếu conflict/lỗi PHP 8.4 (Plan B):** Kích hoạt phương án Native Backoffice Scheduler (`scheduled_tasks` + `scheduled_task_runs`, API `/api/v1/backoffice/system/scheduled-tasks`, UI Keen tại `/backoffice/system/scheduler`).
- [x] **T6.4** Bổ sung worker/cron scheduler command (`php artisan schedule:work`) trong `docker-compose.yml` nếu cần thiết để cronjob chạy tự động trong Docker.
- [x] **T6.5** Gắn link **Telescope** (`/telescope`) và **Cronjobs / Totem** (`/totem` hoặc route fallback) vào nhóm **System / Monitoring** trong `partials/sidebar.blade.php` (chỉ render khi `Super Admin`).
- [x] **T6.6** Viết Feature Test `tests/Feature/Backoffice/BackofficeMonitoringAccessTest.php` kiểm chứng: Guest → redirect `/backoffice/login`; Admin thường (không phải Super Admin) → `403`; Customer → bị chặn; `Super Admin` → `200 OK` trên `/telescope` & `/totem`.

**Verification Phase 6:**
- `docker compose exec app php artisan test` & `composer cs-check` (100% pass).

**Suggested Commit:** `feat(backoffice): phase 6 - telescope & totem observability gated for super admin`  
**Stop Gate:** Dừng lại báo cáo Phase 6, chờ **`"Approved Phase 7"`**.

---

## Phase 7: Final Hardening, 175k Performance Audit & Documentation Sync

**Goal:** Kiểm tra hiệu năng thực tế của toàn bộ Backoffice DataTable API trên tập dữ liệu 175,000 bản ghi MySQL, rà soát bảo mật, `laravel-data-safety`, Pint, và cập nhật `GEMINI.md`.

- [x] **T7.1** Chạy kiểm tra thực tế (`EXPLAIN ANALYZE` / API response timing) cho `GET /api/v1/backoffice/{orders,tickets,payments,users}` trên 175k records MySQL qua Docker; tinh chỉnh index nếu phát hiện full table scan / filesort ngoài ý muốn.
- [x] **T7.2** Rà soát toàn bộ `app/`, `routes/`, `database/` theo `.agents/skills/laravel-data-safety/SKILL.md` (100% dùng `data_get()`, `empty()`/`blank()`).
- [x] **T7.3** Chạy toàn bộ test suite (`docker compose exec app php artisan test`) + `docker compose exec app composer cs-check` (Laravel Pint `--test`).
- [x] **T7.4** Cập nhật `GEMINI.md` (ghi nhận hoàn thành `001-backoffice` và cấu trúc Backoffice Portal) + tổng hợp báo cáo nghiệm thu cuối cùng.

**Verification Phase 7:**
- `docker compose exec app php artisan test` (All Green)
- `docker compose exec app composer cs-check` (0 errors)
- `grep -rnE "(=== null)|(!== null)|(=== '')|(!== '')|(=== \[\])|(!== \[\])" app/ database/` (clean)

**Suggested Commit:** `chore(backoffice): phase 7 - performance hardening, pint check & docs sync`
