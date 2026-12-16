# Technical Architecture Plan: 001-backoffice

**Feature:** `001-backoffice`  
**Target Environment:** Docker Compose (`PHP 8.4-FPM`, `Nginx`, `MySQL 8.4`, `Redis 7-Alpine`, `Laravel ^13.17`, `Sanctum ^4.5`)  
**Portal URL:** `https://ticket-booking.dev/backoffice`

---

## 1. Phân tích & Kế hoạch Dọn dẹp Theme (`Keen v1.3.1`)

### 1.1. Phân tích Stack hiện tại của Theme
Khảo sát trực tiếp thư mục `resources/backoffice-theme/keen_v1.3.1/keen_v1.3.1` (tổng dung lượng **`363.4 MB`**):
- **Core UI Stack (`theme/classic/`)**:
  - CSS Framework: **Bootstrap v4.1.3** (đã biên dịch sẵn thành `style.bundle.min.css` kèm bộ skin riêng `header/base/light`, `header/menu/light`, `brand/navy`, `aside/navy` và `login-v1.min.css`).
  - JS Runtime: **jQuery v3.3.1**, **Popper.js v1.12.3**, **Bootstrap 4 JS**, **js-cookie**, **Moment.js**, **Perfect Scrollbar v1.4.0**, **Sticky.js**, **SweetAlert2 v7.28.5**, **Toastr v2.1.4**, **Bootstrap Select**, **Bootstrap Datepicker**.
  - Table Engine: **DataTables BS4 v1.10.16** (`assets/vendors/custom/datatables/datatables.bundle.min.{css,js}`).
  - Icon Fonts: **FontAwesome 5**, **Line Awesome**, **Flaticon**, **Flaticon2**.
- **Build Tools cũ (`theme/default/tools/`)**: Sử dụng **Gulp 4 + node_modules** từ năm 2018–2019 (`184 MB`), **không tương thích** với Node/Vite hiện đại và không cần chạy lại vì `theme/classic/assets/` đã là bản build hoàn chỉnh.
- **Chiến lược tích hợp với Laravel (`Vite + Tailwind CSS v4`)**:
  - Storefront dùng `vite.config.js` (`Tailwind CSS v4`).
  - Backoffice dùng **riêng layout Blade + static assets đã tinh lọc tại `public/vendor/backoffice/assets/`** (Bootstrap 4.1.3 của Keen), **tách biệt hoàn toàn** với `resources/css/app.css` (Tailwind v4) để tránh xung đột class/reset CSS giữa Bootstrap 4 và Tailwind 4.
  - JS nghiệp vụ Backoffice viết bằng module sạch (ES6/jQuery) tại `public/vendor/backoffice/js/`, gọi API qua `fetch`/jQuery AJAX kèm `X-CSRF-TOKEN` và xử lý chuẩn lỗi RFC 7807.

### 1.2. Danh sách Tài nguyên Thừa Cần Xóa Bỏ (363.4 MB → ~6–8 MB)

Sau khi trích xuất các asset cốt lõi sang `public/vendor/backoffice/assets/`, toàn bộ thư mục `resources/backoffice-theme/` sẽ được gỡ bỏ hoàn toàn. Bảng chi tiết phần loại bỏ vs giữ lại:

| Nhóm tài nguyên trong `keen_v1.3.1` | Dung lượng | Quyết định | Chi tiết xóa bỏ / giữ lại |
| :--- | :--- | :--- | :--- |
| `theme/default/tools/` | `184 MB` | **XÓA 100%** | Gulp 4, `gulpfile.js`, `package.json`, `yarn.lock`, `node_modules` cũ |
| `theme/default/dist/` & `theme/default/src/` | `47 MB` | **XÓA 100%** | Bản source SCSS & dist trùng lặp với `theme/classic/` |
| `theme/classic/default/*.html` (165 trang HTML) | `26 MB` | **XÓA 100%** | 140 trang `components_*`, 20 trang `custom_*`, 4 trang `dashboards_*`, `index.html` (chỉ tham khảo HTML markup của `index.html` & `custom_user_login-v1.html` khi dựng Blade layout) |
| `theme/classic/demo2`..`demo5` & `assets/demo/demo2`..`demo5` | `~1.9 MB` | **XÓA 100%** | Chỉ sử dụng layout `default` (Sidebar Left + Topbar) |
| `docs/`, `README.md`, `.DS_Store`, `www.freescripts.club.*` | `7.4 MB` | **XÓA 100%** | Tài liệu tham khảo và file rác từ archive |
| `assets/vendors/custom/` (không dùng) | `~2.0 MB` | **XÓA** | Xóa `fullcalendar` (956K), `jquery-ui` (680K), `flot` (224K), `gmaps` (104K), `bootstrap-multiselectsplitter`, `bootstrap-session-timeout`, `jquery-idletimer`, `theme/framework/vendors/*` không dùng |
| `assets/vendors/general/` (27 plugin thừa) | `~65+ MB` | **XÓA** | Xóa `morris.js`, `raphael`, `chart.js`, `owl.carousel`, `dropzone`, `summernote`, `bootstrap-markdown`, `markdown`, `nouislider`, `bootstrap-touchspin`, `bootstrap-maxlength`, `bootstrap-timepicker`, `bootstrap-daterangepicker`, `typeahead.js`, `handlebars`, `inputmask`, `jquery.repeater`, `autosize`, `clipboard`, `counterup`, `waypoints`, `socicon`, `tether`, `dompurify`, `jquery-form`, `es6-promise-polyfill`, `bootstrap-datetime-picker` |
| File `.rtl.css`, `.rtl.min.css` & bản unminified `.css`/`.js` | `~15+ MB` | **XÓA** | Chỉ giữ bản `.min.css` và `.min.js` LTR |
| `assets/demo/default/skins/` thừa & `custom/` demo scripts | `~4 MB` | **XÓA** | Xóa `brand/light`, `aside/light`, `header/base/{brand,navy}`, `header/menu/dark`, `assets/demo/default/custom/*`, `assets/app/scripts/custom/*` |
| `assets/custom/` thừa | `~0.5 MB` | **XÓA** | Xóa `blog`, `error`, `faq`, `invoice`, `pricing`, `user/login-v2*`, `user/profile-v1*`; chỉ giữ `user/login-v1.min.css` |
| `assets/media/` mẫu thừa | `~8.4 MB` | **XÓA** | Xóa `blog` (3.0M), `users` (2.2M — chỉ giữ `default.jpg`), `misc` (2.8M — chỉ giữ `bg_1.jpg` cho Login), `demos-mini`, `files`, `flags`, `product-logos`, `wizard`, `logos.zip`; giữ `logos/` cần thiết |

### 1.3. Cấu trúc Core Assets & Blade Views được giữ lại

**Assets tinh gọn tại `public/vendor/backoffice/assets/` (~6–8 MB):**
- `css/style.bundle.min.css`, `css/skins/header/base/light.min.css`, `css/skins/header/menu/light.min.css`, `css/skins/brand/navy.min.css`, `css/skins/aside/navy.min.css`, `css/login-v1.min.css`
- `vendors/mandatory/`: `jquery.min.js`, `popper.min.js`, `bootstrap.min.js`, `js.cookie.js`, `moment.min.js`, `perfect-scrollbar.min.css|js`, `sticky.min.js`, `tooltip.min.js`
- `vendors/ui/`: `datatables.bundle.min.css|js`, `sweetalert2.min.css|js`, `toastr.min.css|js`, `bootstrap-select.min.css|js`, `bootstrap-datepicker3.min.css` + `bootstrap-datepicker.min.js`, `animate.min.css`, `jquery.blockUI.js`
- `vendors/icons/`: `fontawesome5`, `line-awesome`, `flaticon`, `flaticon2` (kèm `webfonts`/`fonts`)
- `js/scripts.bundle.min.js`, `js/app.bundle.min.js`
- `media/`: `logos/logo-6.png`, `logos/logo-4.png`, `logos/favicon.ico`, `misc/bg_1.jpg`, `users/default.jpg`

**JS Helper & Module tại `public/vendor/backoffice/js/`:**
- `backoffice-api.js`: Fetch/AJAX wrapper tự động đính kèm `X-CSRF-TOKEN`, `Accept: application/json`, parse RFC 7807 (`detail`, `errors`, `error_code`), hiển thị Toastr/SweetAlert2, và tự redirect `/backoffice/login` nếu gặp `401`.
- `datatable-factory.js`: Khởi tạo chuẩn DataTables server-side (`serverSide: true`, `processing: true`), gắn bộ lọc nâng cao, giữ state an toàn và render nút thao tác theo `window.BACKOFFICE_PERMISSIONS`.
- `permission-tree.js`: Logic render cây phân quyền dạng checkbox 2 cấp (Parent Module ↔ Child Permissions với trạng thái `checked` / `indeterminate` / `unchecked`).
- `modules/*.js`: `dashboard.js`, `roles.js`, `admins.js`, `users.js`, `tickets.js`, `orders.js`, `payments.js`.

**Blade Views tại `resources/views/backoffice/`:**
- `layouts/app.blade.php` (Header Mobile + Aside Left Menu động theo Permission + Topbar User Menu + Content + Footer + Flash/Toast Alert)
- `layouts/auth.blade.php` (Khung `login-v1` sạch, bỏ nút Sign Up / Social Login mẫu)
- `partials/sidebar.blade.php`, `partials/topbar.blade.php`, `partials/alerts.blade.php`
- `auth/login.blade.php`, `auth/forgot-password.blade.php`, `auth/reset-password.blade.php`
- `dashboard/index.blade.php`
- `roles/index.blade.php`, `admins/index.blade.php`, `users/index.blade.php`, `tickets/index.blade.php`, `orders/index.blade.php`, `orders/show.blade.php`, `payments/index.blade.php`

---

## 2. Database Schema & Migrations

1. **`admins`** (`2026_12_15_000001_create_admins_table.php`):
   - `id` (`bigIncrements`), `name` (`string`), `email` (`string`, unique `uq_admins_email`), `password` (`string`), `is_active` (`boolean`, default `true`), `last_login_at` (`timestamp`, nullable), `remember_token`, `timestamps`.
   - Composite index: `idx_admins_active_created (is_active, created_at)`.
2. **`admin_password_reset_tokens`** (cùng migration trên hoặc tách riêng):
   - `email` (`string`, primary key), `token` (`string`), `created_at` (`timestamp`, nullable).
3. **Spatie Permission Tables + Tree Columns**:
   - Publish migration chuẩn của `spatie/laravel-permission` (`roles`, `permissions`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`).
   - Migration bổ sung (`2026_12_15_000003_add_tree_metadata_to_spatie_tables.php`):
     - Bảng `permissions`: thêm `module` (`string(50)`), `display_name` (`string(100)`), `sort_order` (`unsignedSmallInteger`, default `0`), index `idx_permissions_guard_module_sort (guard_name, module, sort_order)`.
     - Bảng `roles`: thêm `description` (`string(255)`, nullable), `is_system` (`boolean`, default `false`).
4. **Telescope Tables**:
   - Publish từ `laravel/telescope` (`telescope_entries`, `telescope_entries_tags`, `telescope_monitoring`).
5. **Totem Tables**:
   - Publish/migrate từ `studio/laravel-totem` với env `TOTEM_TABLE_PREFIX=totem_` (`totem_tasks`, `totem_task_frequencies`, `totem_task_results`, `totem_frequency_parameters`).
6. **Ghi chú tương thích ngược (Backward Compatibility)**:
   - Bảng `users` giữ nguyên cột `role` (`admin`/`customer`) để các migration/seeder/test Week 1 không bị gãy. Route cũ `POST /api/v1/admin/tickets` giữ nguyên để test cũ pass và đánh dấu deprecated chuyển sang `/api/v1/backoffice/tickets`.

---

## 3. Authentication, Guard Isolation & Security Architecture

### 3.1. `config/auth.php`
```php
'guards' => [
    'web' => ['driver' => 'session', 'provider' => 'users'],
    'admin' => ['driver' => 'session', 'provider' => 'admins'],
],
'providers' => [
    'users' => ['driver' => 'eloquent', 'model' => App\Models\User::class],
    'admins' => ['driver' => 'eloquent', 'model' => App\Models\Admin::class],
],
'passwords' => [
    'users' => ['provider' => 'users', 'table' => 'password_reset_tokens', 'expire' => 60, 'throttle' => 60],
    'admins' => ['provider' => 'admins', 'table' => 'admin_password_reset_tokens', 'expire' => 60, 'throttle' => 60],
],
```

### 3.2. Dual-Mode Sanctum + Admin Session cho `/api/v1/backoffice/...`
- **Cấu hình `bootstrap/app.php` & `config/sanctum.php`**:
  - Gọi `$middleware->statefulApi()` trong `bootstrap/app.php` và bổ sung `ticket-booking.dev` vào `SANCTUM_STATEFUL_DOMAINS` (`ticket-booking.dev,localhost,127.0.0.1`).
  - Trong `config/sanctum.php`: `'guard' => ['admin', 'web']` hoặc tách xử lý qua middleware riêng để không ảnh hưởng route `/api/v1/*` của customer.
- **Middleware `EnsureAdminApiAuthenticated` (alias `admin.api`)**:
  1. Kiểm tra xác thực qua `Auth::guard('admin')->user()` (nếu stateful session cookie) hoặc Sanctum Bearer token (`Auth::guard('sanctum')->user()`).
  2. Thiết lập `Auth::shouldUse('admin')` cho request hiện tại để Spatie Permission & Gate kiểm tra đúng `guard_name = 'admin'`.
  3. Xác thực chặt **`$actor instanceof \App\Models\Admin`**: nếu token/session thuộc về `App\Models\User` (khách hàng), lập tức từ chối với RFC 7807 `403 Forbidden` (`error_code: ADMIN_GUARD_REQUIRED`).
  4. Kiểm tra `$actor->is_active === true`: nếu bị khóa, trả RFC 7807 `403 Forbidden` (`error_code: ADMIN_INACTIVE`).
- **Middleware `EnsureAdminAuthenticated` (alias `admin.auth`)** cho Web routes `/backoffice/*`, `/telescope*`, `/totem*`:
  - Kiểm tra `Auth::guard('admin')->check()` và `is_active === true`; nếu chưa đăng nhập hoặc bị khóa → logout guard `admin` và redirect về `route('backoffice.login')`.

### 3.3. RBAC (`spatie/laravel-permission`) & RFC 7807 Mapping
- Model `App\Models\Admin`: sử dụng trait `HasApiTokens, HasRoles, Notifiable, CanResetPassword`, khai báo `protected string $guard_name = 'admin';`.
- `Gate::before` trong `AppServiceProvider::boot()`:
  ```php
  Gate::before(function ($user, string $ability): ?bool {
      if ($user instanceof Admin && $user->hasRole('Super Admin')) {
          return true;
      }
      return null;
  });
  ```
- Đăng ký middleware aliases trong `bootstrap/app.php` (không ghi đè alias `role` của Week 1):
  - `'admin.auth' => EnsureAdminAuthenticated::class`
  - `'admin.api' => EnsureAdminApiAuthenticated::class`
  - `'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class`
  - `'spatie.role' => \Spatie\Permission\Middleware\RoleMiddleware::class`
  - `'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class`
- Trong `ProblemDetailsRenderer`: Bắt `\Spatie\Permission\Exceptions\UnauthorizedException` trả `403 Forbidden` (`Content-Type: application/problem+json`, `error_code: INSUFFICIENT_PERMISSION`).
- Rate Limiters:
  - `backoffice-auth`: `5 req/phút` theo `email|ip` + `15 req/phút` theo `ip`.
  - `backoffice-api`: `120 req/phút` theo `admin:{id}`.

---

## 4. Backend API Contract (`/api/v1/backoffice/...`) & Service/Repository Layer

### 4.1. Chuẩn DataTable Server-Side Protocol
Mọi API `GET /api/v1/backoffice/{resource}` hỗ trợ chuẩn tham số DataTables jQuery & REST:
- **Request Query Params**: `draw` (int), `start` (offset, int), `length` (perPage, `1..100`, default `15`), `search[value]` (string), `order[0][column]` / `order[0][dir]` (`asc`/`desc`) hoặc `sort_by` / `sort_dir`, kèm `filters[...]` riêng theo từng module.
- **Response JSON**:
  ```json
  {
    "draw": 1,
    "recordsTotal": 50000,
    "recordsFiltered": 1240,
    "data": [ ... ],
    "meta": { "timestamp": "2026-12-15T16:11:15+07:00" }
  }
  ```
- **Chống SQL Injection & Tối ưu Index**: Mỗi Repository khai báo hằng `SORTABLE_COLUMNS` allowlist (mặc định fallback `id DESC`). Với bảng lớn (`orders`, `tickets`, `payments`, `users`), `recordsTotal` dùng `approximate` hoặc cached count ngắn hạn (hoặc indexed count) khi không có filter để tránh chậm trang.

### 4.2. Danh sách Endpoints (`/api/v1/backoffice/...`)

| Nhóm | Method & Endpoint | Permission Middleware | Controller | Service / Repository |
| :--- | :--- | :--- | :--- | :--- |
| **Auth** | `POST /auth/login` | `throttle:backoffice-auth` | `Backoffice\Api\AuthController@login` | `BackofficeAuthServiceInterface` / `AdminRepositoryInterface` |
| **Auth** | `POST /auth/logout` | `admin.api` | `Backoffice\Api\AuthController@logout` | `BackofficeAuthServiceInterface` |
| **Auth** | `GET /auth/me` | `admin.api` | `Backoffice\Api\AuthController@me` | Trả `AdminResource` + `permissions[]` |
| **Dashboard** | `GET /dashboard/summary` | `admin.api` | `Backoffice\Api\DashboardController@summary` | `DashboardServiceInterface` (KPI tổng quan + cached stats) |
| **Permissions** | `GET /permissions/tree` | `admin.api`, `permission:roles.view_list\|roles.create\|roles.update` | `Backoffice\Api\PermissionController@tree` | `RoleServiceInterface` / `PermissionRepositoryInterface` |
| **Roles** | `GET /roles`, `POST /roles`, `GET /roles/{role}`, `PUT/PATCH /roles/{role}`, `DELETE /roles/{role}` | `roles.view_list`, `roles.create`, `roles.view_detail`, `roles.update`, `roles.delete` | `Backoffice\Api\RoleController` | `RoleServiceInterface` / `RoleRepositoryInterface` |
| **Admins** | `GET /admins`, `POST /admins`, `GET /admins/{admin}`, `PUT/PATCH /admins/{admin}`, `DELETE /admins/{admin}` | `admins.view_list`, `admins.create`, `admins.view_detail`, `admins.update`, `admins.delete` | `Backoffice\Api\AdminController` | `AdminServiceInterface` / `AdminRepositoryInterface` |
| **Users** | `GET /users`, `POST /users`, `GET /users/{user}`, `PUT/PATCH /users/{user}`, `DELETE /users/{user}` | `users.view_list`, `users.create`, `users.view_detail`, `users.update`, `users.delete` | `Backoffice\Api\UserController` | `BackofficeUserServiceInterface` / `UserRepositoryInterface` |
| **Tickets** | `GET /tickets`, `POST /tickets`, `GET /tickets/{ticket}`, `PUT/PATCH /tickets/{ticket}`, `DELETE /tickets/{ticket}` | `tickets.view_list`, `tickets.create`, `tickets.view_detail`, `tickets.update`, `tickets.delete` | `Backoffice\Api\TicketController` | `BackofficeTicketServiceInterface` / `TicketRepositoryInterface` |
| **Orders** | `GET /orders`, `POST /orders`, `GET /orders/{order}`, `PUT/PATCH /orders/{order}`, `DELETE /orders/{order}` | `orders.view_list`, `orders.create`, `orders.view_detail`, `orders.update`, `orders.delete` | `Backoffice\Api\OrderController` | `BackofficeOrderServiceInterface` / `OrderRepositoryInterface` |
| **Payments** | `GET /payments`, `POST /payments`, `GET /payments/{payment}`, `PUT/PATCH /payments/{payment}`, `DELETE /payments/{payment}` | `payments.view_list`, `payments.create`, `payments.view_detail`, `payments.update`, `payments.delete` | `Backoffice\Api\PaymentController` | `BackofficePaymentServiceInterface` / `PaymentRepositoryInterface` |

*(Tất cả Bindings trên được đăng ký đầy đủ trong `AppServiceProvider::register()`).*

---

## 5. Đánh giá Tương thích Package (`PHP 8.4.28` & `Laravel ^13.17`)

| Package | Phiên bản mục tiêu | Tương thích PHP 8.4 & Laravel 13.17 | Rủi ro & Cấu hình bắt buộc |
| :--- | :--- | :--- | :--- |
| **`spatie/laravel-permission`** | `^7.0` hoặc `^8.0` | **Tương thích hoàn toàn** (hỗ trợ PHP 8.3+ & Laravel 13 chính thức). | Khai báo `protected string $guard_name = 'admin'` trên `Admin` model; xóa cache Spatie (`PermissionRegistrar::forgetCachedPermissions()`) sau mỗi lần đổi quyền Role/Seeder. |
| **`laravel/telescope`** | `^5.0` | **Tương thích hoàn toàn** (Telescope v5 hỗ trợ Laravel 12 & 13). | Cài vào `require` (hoặc cấu hình `TELESCOPE_ENABLED` qua `.env`) và `phpunit.xml` đã có `TELESCOPE_ENABLED=false`; trong `TelescopeServiceProvider`: `Gate::define('viewTelescope', fn ($user) => $user instanceof Admin && $user->hasRole('Super Admin'))`; gắn middleware `['web', 'admin.auth']` trong `config/telescope.php` và dùng `Auth::guard('admin')->user()`. |
| **`studio/laravel-totem`** (`always-open/laravel-totem`) | `^13.0` | **Tương thích về mặt khai báo** (`v13.x` khai báo `php: ^8.3`, `illuminate/*: ^12.0\|^13.0`), **nhưng cần kiểm chứng khi chạy `composer require`**. | Xem chi tiết rủi ro & 2 phương án A/B bên dưới. |

### Phân tích chi tiết rủi ro & phương án cho `studio/laravel-totem`

**Các rủi ro đã nhận diện trước:**
1. **Rủi ro Dependency Conflict**: Dù nhánh `13.x` của `always-open/laravel-totem` (`studio/laravel-totem`) hỗ trợ Laravel 13, các package phụ trợ bên trong (hoặc cron expression / assets / Laravel 13.17 sub-packages) có thể phát sinh xung đột phiên bản hoặc lỗi deprecated trên `PHP 8.4` khi cài đặt thực tế.
2. **Rủi ro Auth Guard**: Mặc định `Totem::auth(...)` gọi closure nhận `$request` và đọc user từ guard mặc định (`web`). Vì Backoffice dùng guard `admin`, bắt buộc cấu hình `'middleware' => ['web', 'admin.auth']` trong `config/totem.php` và định nghĩa `Totem::auth(fn ($request) => ($admin = Auth::guard('admin')->user()) instanceof Admin && $admin->hasRole('Super Admin'))`.
3. **Rủi ro Xung đột tên bảng (`tasks`)**: Mặc định Totem tạo bảng `tasks`, `task_frequencies`, `task_results`. Phải đặt `TOTEM_TABLE_PREFIX=totem_` trong `.env` trước khi migrate để tránh đụng tên bảng nghiệp vụ.
4. **Rủi ro thực thi Scheduler trong Docker**: Cần chạy `php artisan schedule:work` trên container hoặc worker riêng trong `docker-compose.yml` để cronjob thực sự chạy định kỳ.

**Phương án triển khai 2 lớp:**
- **Plan A (Primary — Dùng `studio/laravel-totem:^13.0`)**:
  1. Thử cài `docker compose exec app composer require studio/laravel-totem:^13.0`.
  2. Đặt `TOTEM_TABLE_PREFIX=totem_`, publish assets (`php artisan totem:assets`), chạy migrate, cấu hình `Totem::auth()` với guard `admin` + role `Super Admin`.
  3. Kiểm tra thực tế route `/totem`, tạo thử 1 task (vd `sanctum:prune-expired`), bấm `Execute / Run Now` và xác nhận log chạy không lỗi PHP 8.4 deprecation/exception.
- **Plan B (Contingency / Fallback — Native Backoffice Scheduler Manager)**:
  - **Kích hoạt ngay khi**: `composer require studio/laravel-totem` thất bại do conflict với Laravel `13.17`, hoặc `/totem` phát sinh lỗi runtime không tương thích PHP 8.4 / Laravel 13.
  - **Thiết kế thay thế**: Tự xây module **Backoffice Scheduler** (`/backoffice/system/scheduler` + `/api/v1/backoffice/system/scheduled-tasks`) dùng bảng `scheduled_tasks` & `scheduled_task_runs`, đọc danh sách command từ Laravel `Schedule` / `Artisan::all()`, cho phép bật/tắt, chỉnh biểu thức Cron (`dragonmantank/cron-expression` có sẵn trong Laravel core), bấm `Run Now` (`Artisan::call`), và xem log output — bảo đảm 100% tương thích PHP 8.4 / Laravel 13.17, đồng bộ giao diện Keen và chuẩn RFC 7807.
