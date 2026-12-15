# Feature Specification: 001-backoffice — Admin Backoffice Portal, RBAC & Observability

**Feature Code:** `001-backoffice`  
**Portal Base URL:** `https://ticket-booking.dev/backoffice`  
**API Base Prefix:** `/api/v1/backoffice`  
**Status:** Draft for Review (Stop Gate)

---

## 1. Overview & Objectives

Xây dựng hệ thống **Backoffice Portal** tách biệt hoàn toàn với luồng khách hàng (`users`), phục vụ đội ngũ vận hành quản trị nền tảng đặt vé sự kiện lưu lượng cao:

1. **Dọn dẹp & Tích hợp Theme Keen v1.3.1**: Loại bỏ toàn bộ mã nguồn mẫu, công cụ build thừa và các plugin nặng không dùng; giữ lại khung giao diện cốt lõi (Sidebar Left Menu, Topbar, Auth layout, DataTable, Modal, Form, Alert).
2. **Tách bảng `admins` & Guard riêng (`admin`)**: Tách danh tính nhân sự quản trị khỏi bảng `users` (khách hàng), thiết lập Guard `admin`, Provider `admins`, Password Broker `admins` (hỗ trợ Web Session cho UI `/backoffice` và Sanctum cho API `/api/v1/backoffice/...`).
3. **RBAC phân cấp dạng cây (`spatie/laravel-permission`)**: Quản lý Role và Permission theo cấu trúc `module.action` (`guard_name = 'admin'`), hiển thị dạng cây thư mục phân quyền (tick cha tự tick con và ngược lại), tự động ẩn/hiện menu, nút thao tác và bảo vệ endpoint API.
4. **Quản trị nghiệp vụ Full CRUD qua Backend API + DataTable**: Quản lý `Users`, `Tickets`, `Orders`, `Payments`, `Roles`, `Admins` qua server-side DataTable và Backend REST API tuân thủ Service/Repository Pattern và RFC 7807.
5. **Observability & Scheduler**: Tích hợp **Laravel Telescope** (`/telescope`) và **Laravel Totem** (`/totem`) bảo vệ chặt chẽ chỉ dành cho `Super Admin` (`admin` guard), gắn liên kết trực tiếp tại mục **System / Monitoring** trên Left Menu.

---

## 2. Personas & Access Boundaries

| Persona | Bảng / Guard | Vai trò & Quyền hạn | Giới hạn truy cập |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `admins` / `admin` | Toàn quyền hệ thống (bypass qua `Gate::before`), quản lý Role/Admin, truy cập `/telescope` và `/totem`. | Không thể tự xóa chính mình hoặc hạ cấp `Super Admin` đang hoạt động cuối cùng. |
| **Admin / Operator** | `admins` / `admin` | Truy cập các module nghiệp vụ (`Users`, `Tickets`, `Orders`, `Payments`, `Roles`, `Admins`) theo Permission được gán qua Role. | Chỉ thấy menu & nút có quyền; **không** thấy mục **System / Monitoring** và bị chặn `403` nếu truy cập `/telescope`, `/totem` hoặc API ngoài quyền. |
| **Customer** | `users` / `web`, `sanctum` | Khách hàng mua vé sử dụng Storefront API (`/api/v1/tickets`, `/api/v1/orders`). | **Cấm tuyệt đối** truy cập `/backoffice` và `/api/v1/backoffice/...` (bị chặn `401`/`403 ADMIN_GUARD_REQUIRED`). |

---

## 3. User Stories & Acceptance Criteria

### US-01: Backoffice Authentication & Password Recovery
**Là một nhân sự quản trị (`Admin`)**, tôi muốn đăng nhập an toàn vào `https://ticket-booking.dev/backoffice` với hỗ trợ Remember Me và khôi phục mật khẩu độc lập khỏi khách hàng.

**Acceptance Criteria:**
- **AC-01.1 (Auth Redirect)**: Khi chưa đăng nhập ở guard `admin`, truy cập `GET /backoffice` hoặc bất kỳ `GET /backoffice/*` nào (ngoại trừ `/backoffice/login`, `/backoffice/forgot-password`, `/backoffice/reset-password/*`) đều tự động redirect về `GET /backoffice/login`.
- **AC-01.2 (Login & Remember Me)**: Trang `/backoffice/login` hiển thị form gồm `email`, `password`, checkbox `Remember Me`, và link `Forgot Password?`. Đăng nhập thành công với tài khoản `admins` có `is_active = true` sẽ tạo session trên guard `admin`, cập nhật `last_login_at`, và điều hướng vào `/backoffice`.
- **AC-01.3 (Inactive Admin & Guard Isolation)**: Tài khoản `admins` bị khóa (`is_active = false`) hoặc tài khoản thuộc bảng `users` (khách hàng) khi đăng nhập vào `/backoffice/login` đều bị từ chối với thông báo lỗi rõ ràng; API `/api/v1/backoffice/auth/login` trả về RFC 7807 `401`/`403`.
- **AC-01.4 (Logout)**: Nhấn Logout trên Topbar gọi `POST /backoffice/logout`, hủy session guard `admin`, tái tạo CSRF token và redirect về `/backoffice/login`.
- **AC-01.5 (Forgot & Reset Password)**:
  - `GET /backoffice/forgot-password` & `POST /backoffice/forgot-password` gửi link reset sử dụng password broker `admins` (lưu token vào bảng `admin_password_reset_tokens`).
  - `GET /backoffice/reset-password/{token}` & `POST /backoffice/reset-password` xác thực token, cập nhật mật khẩu mới cho bảng `admins` và chuyển về `/backoffice/login`.
- **AC-01.6 (Rate Limiting)**: Các endpoint auth của Backoffice được bảo vệ bởi limiter chống brute-force (`5 req/phút`), vượt ngưỡng trả RFC 7807 `429 RATE_LIMIT_EXCEEDED`.

---

### US-02: Role Management & Hierarchical Permission Tree
**Là một Super Admin**, tôi muốn CRUD các Role trên `guard_name = 'admin'` và phân quyền trực quan bằng cây thư mục phân quyền.

**Acceptance Criteria:**
- **AC-02.1 (Server-Side Role DataTable)**: Màn hình `/backoffice/roles` hiển thị danh sách Roles gọi từ `GET /api/v1/backoffice/roles` kèm số lượng permissions, số lượng admins thuộc role, tìm kiếm, sắp xếp và phân trang.
- **AC-02.2 (Permission Tree UI)**: Khi tạo hoặc sửa Role, API `GET /api/v1/backoffice/permissions/tree` trả về danh sách quyền nhóm theo `module`. Trên UI, mỗi `module` là một node cha chứa các checkbox node con (`View ... List`, `View ... Detail`, `Create ...`, `Update ...`, `Delete ...`):
  - Tick node cha → tự động tick **tất cả** node con trong module đó.
  - Bỏ tick node cha → tự động bỏ tick **tất cả** node con trong module đó.
  - Tick/bỏ tick một phần node con → node cha tự chuyển sang trạng thái `indeterminate` (bán chọn); tick đủ tất cả con → cha tự chuyển `checked`; bỏ hết con → cha tự chuyển `unchecked`.
- **AC-02.3 (Role Guardrails)**: Role hệ thống `Super Admin` (`is_system = true`) không thể bị xóa hoặc đổi tên (trả RFC 7807 `409 Conflict` nếu cố tình gọi API).
- **AC-02.4 (Cache Sync)**: Sau khi cập nhật quyền của Role, cache phân quyền của Spatie được làm mới ngay lập tức để các Admin thuộc Role đó nhận hiệu lực tức thì.

---

### US-03: Admin Account Management & Dynamic Permission Enforcement
**Là một Super Admin / Admin được cấp quyền**, tôi muốn quản lý danh sách tài khoản `admins`, gán Role, và đảm bảo giao diện lẫn API tự động thực thi phân quyền.

**Acceptance Criteria:**
- **AC-03.1 (Admin CRUD)**: Trang `/backoffice/admins` hỗ trợ tạo mới, xem chi tiết, chỉnh sửa (`name`, `email`, `password` optional khi update, `is_active`, `roles[]`) và xóa tài khoản `admins` qua `/api/v1/backoffice/admins`.
- **AC-03.2 (Dynamic UI Visibility)**:
  - Left Menu chỉ hiển thị các mục mà Admin hiện tại có quyền `*.view_list` (hoặc `monitoring.view_*` đối với Super Admin).
  - Trên các trang danh sách/chi tiết, các nút `Create`, `View`, `Edit`, `Delete` chỉ hiển thị khi Admin có đúng permission tương ứng.
- **AC-03.3 (API Permission Middleware)**: Mọi API endpoint dưới `/api/v1/backoffice/...` bắt buộc gắn middleware `permission:<module>.<action>`. Admin thiếu quyền gọi trực tiếp qua HTTP nhận về RFC 7807 `403 Forbidden` (`error_code: INSUFFICIENT_PERMISSION`).
- **AC-03.4 (Safety Guardrails)**: Không cho phép Admin tự xóa chính tài khoản đang đăng nhập, không cho phép khóa (`is_active = false`) hoặc gỡ role `Super Admin` của `Super Admin` đang hoạt động cuối cùng.

---

### US-04: Business Modules CRUD via Server-Side DataTable & Backend API
**Là một Admin**, tôi muốn quản lý toàn bộ dữ liệu vận hành (`Users`, `Tickets`, `Orders`, `Payments`) qua giao diện DataTable mượt mà trên tập dữ liệu lớn (`175,000+` bản ghi).

**Acceptance Criteria:**
- **AC-04.1 (100% API-Driven DataTable)**: Toàn bộ DataTable dùng chế độ `serverSide: true` gọi trực tiếp `/api/v1/backoffice/{resource}` với tìm kiếm, lọc theo thuộc tính nghiệp vụ, sắp xếp theo cột hợp lệ (allowlist) và phân trang.
- **AC-04.2 (Users / Customers CRUD — `/backoffice/users`)**:
  - Danh sách hỗ trợ search (`name`, `email`), filter (`role`, trạng thái xác thực email), sort, pagination.
  - Xem chi tiết user kèm danh sách đơn hàng gần đây; tạo mới user; cập nhật thông tin/mật khẩu; xóa user (chặn xóa nếu vi phạm ràng buộc hoặc trả thông báo chuẩn RFC 7807).
- **AC-04.3 (Tickets CRUD — `/backoffice/tickets`)**:
  - Danh sách hỗ trợ search (`title`, `venue`), filter (`status`, khoảng `sale_start_at`), sort, pagination.
  - Xem chi tiết, tạo mới, cập nhật (`price`, `total_stock`, `available_stock`, `sale_start_at`, `sale_end_at`, `status`).
  - Xóa vé: nếu vé đã phát sinh `order_items` (khóa ngoại `restrictOnDelete`), hệ thống không crash `500` mà bắt lỗi và trả RFC 7807 `409 Conflict` (`TICKET_IN_USE`).
- **AC-04.4 (Orders CRUD — `/backoffice/orders`)**:
  - Danh sách hỗ trợ search (`id`, `idempotency_key`, `user.email`), filter (`status`, khoảng `created_at`), sort, pagination; Eager Loading `['user', 'items.ticket', 'payments']` đảm bảo 0 lỗi N+1.
  - Xem chi tiết đơn hàng hiển thị thông tin khách hàng, từng dòng vé (`OrderItem`) và lịch sử thanh toán (`Payment`).
  - Tạo đơn thủ công (Admin chọn `user_id`, `items[]`, `payment_method`) chạy qua `HandlesTransactions` + khóa bi quan `lockForUpdate()` sắp xếp `ticket_id` tăng dần.
  - Cập nhật trạng thái đơn (`pending`, `paid`, `cancelled`, `expired`): chuyển sang `cancelled`/`expired` từ trạng thái đang giữ vé sẽ hoàn tồn kho nguyên tử trong transaction (cộng lại `available_stock`, chuyển `sold_out` → `published` nếu `available_stock > 0`).
  - Xóa đơn hàng thực hiện an toàn trong transaction (hoàn tồn kho nếu đơn chưa hủy/hết hạn trước khi xóa).
- **AC-04.5 (Payments CRUD — `/backoffice/payments`)**:
  - Danh sách hỗ trợ search (`transaction_ref`, `order_id`), filter (`status`, `payment_method`, khoảng `paid_at`), sort, pagination.
  - Xem chi tiết, tạo mới giao dịch thanh toán gắn với `order_id`, cập nhật trạng thái (`pending`, `completed`, `failed`, `refunded` kèm đồng bộ `paid_at` và trạng thái `Order` khi phù hợp), xóa bản ghi thanh toán.
- **AC-04.6 (UX Modals & Alerts)**: Mọi thao tác Create/Edit dùng Modal hoặc Form validate rõ ràng; lỗi validation `422` và lỗi nghiệp vụ `409`/`403` từ chuẩn RFC 7807 được JS helper parse và hiển thị thông báo trực quan bằng Toastr / SweetAlert2 / inline field error.

---

### US-05: Observability & Cronjob Tracking (`Telescope` & `Totem`)
**Là một Super Admin**, tôi muốn giám sát toàn bộ request, query SQL, exception, queue job, cache Redis và quản lý lịch chạy cronjob trực tiếp từ Backoffice.

**Acceptance Criteria:**
- **AC-05.1 (Left Menu — System / Monitoring)**: Nhóm menu `System / Monitoring` chứa 2 mục con: **Telescope** (`/telescope`) và **Cronjobs / Totem** (`/totem`). Nhóm menu này **chỉ hiển thị** khi tài khoản đang đăng nhập có vai trò `Super Admin`.
- **AC-05.2 (Laravel Telescope)**:
  - Theo dõi Request, Database Query, Exception, Queue Job, Cache/Redis.
  - Route `/telescope` và toàn bộ endpoint nội bộ của Telescope được bảo vệ bởi `Gate::define('viewTelescope', ...)` kiểm tra guard `admin` + `hasRole('Super Admin')`; Admin thường hoặc Customer truy cập bị trả `403`.
- **AC-05.3 (Laravel Totem / Scheduler)**:
  - Quản lý danh sách Cronjob/Artisan command, bật/tắt lịch chạy, kích hoạt `Run Now`, và xem lịch sử thực thi.
  - Bảo vệ `/totem` và mọi sub-route bằng middleware `admin.auth` + `Totem::auth(...)` chỉ cho phép `Super Admin` ở guard `admin`.

---

### US-06: Theme Cleanup & Core Assets
**Là một Tech Lead**, tôi muốn loại bỏ toàn bộ tài nguyên mẫu dư thừa của theme Keen v1.3.1 để repository gọn nhẹ, dễ bảo trì và không xung đột CSS/JS.

**Acceptance Criteria:**
- Thư mục build Gulp cũ (`theme/default/tools/`), 165 trang HTML mẫu, demo2..demo5, tài liệu theme, và các vendor JS/CSS không sử dụng bị xóa bỏ hoàn toàn khỏi codebase sau khi trích xuất thành công asset cốt lõi.
- Các trang Backoffice chỉ nạp asset tối thiểu cần thiết (Bootstrap 4, jQuery, DataTables BS4, Perfect Scrollbar, SweetAlert2, Toastr, Bootstrap Select, Bootstrap Datepicker, Font icons) từ `public/backoffice/assets/`.

---

## 4. Full Permission Matrix (`guard_name = 'admin'`)

Tổng cộng **32 permissions** chuẩn hóa theo cấu trúc `module.action`, lưu kèm `module`, `display_name`, và `sort_order`:

| Module (`module`) | Permission Name (`name`) | Display Name (`display_name`) | Action Scope |
| :--- | :--- | :--- | :--- |
| **Users** (`users`) | `users.view_list` | View User List | Xem danh sách khách hàng |
| `users` | `users.view_detail` | View User Detail | Xem chi tiết khách hàng & đơn hàng |
| `users` | `users.create` | Create User | Tạo khách hàng mới |
| `users` | `users.update` | Update User | Cập nhật thông tin khách hàng |
| `users` | `users.delete` | Delete User | Xóa tài khoản khách hàng |
| **Roles** (`roles`) | `roles.view_list` | View Role List | Xem danh sách vai trò |
| `roles` | `roles.view_detail` | View Role Detail | Xem chi tiết quyền của vai trò |
| `roles` | `roles.create` | Create Role | Tạo vai trò & gắn cây phân quyền |
| `roles` | `roles.update` | Update Role | Cập nhật vai trò & cây phân quyền |
| `roles` | `roles.delete` | Delete Role | Xóa vai trò (trừ `Super Admin`) |
| **Admins** (`admins`) | `admins.view_list` | View Admin List | Xem danh sách tài khoản admin |
| `admins` | `admins.view_detail` | View Admin Detail | Xem chi tiết tài khoản admin |
| `admins` | `admins.create` | Create Admin | Tạo tài khoản admin & gán role |
| `admins` | `admins.update` | Update Admin | Cập nhật tài khoản admin & role |
| `admins` | `admins.delete` | Delete Admin | Xóa tài khoản admin |
| **Tickets** (`tickets`) | `tickets.view_list` | View Ticket List | Xem danh sách vé sự kiện |
| `tickets` | `tickets.view_detail` | View Ticket Detail | Xem chi tiết vé & tồn kho |
| `tickets` | `tickets.create` | Create Ticket | Tạo mới loại vé |
| `tickets` | `tickets.update` | Update Ticket | Cập nhật giá, tồn kho, lịch mở bán |
| `tickets` | `tickets.delete` | Delete Ticket | Xóa vé (nếu chưa có đơn hàng) |
| **Orders** (`orders`) | `orders.view_list` | View Order List | Xem danh sách đơn hàng |
| `orders` | `orders.view_detail` | View Order Detail | Xem chi tiết đơn, items & payments |
| `orders` | `orders.create` | Create Order | Tạo đơn hàng thủ công từ Backoffice |
| `orders` | `orders.update` | Update Order | Cập nhật trạng thái đơn & hoàn tồn kho |
| `orders` | `orders.delete` | Delete Order | Xóa đơn hàng (an toàn transaction) |
| **Payments** (`payments`) | `payments.view_list` | View Payment List | Xem danh sách giao dịch thanh toán |
| `payments` | `payments.view_detail` | View Payment Detail | Xem chi tiết giao dịch thanh toán |
| `payments` | `payments.create` | Create Payment | Ghi nhận thanh toán cho đơn hàng |
| `payments` | `payments.update` | Update Payment | Cập nhật trạng thái thanh toán |
| `payments` | `payments.delete` | Delete Payment | Xóa bản ghi thanh toán |
| **System Monitoring** (`monitoring`) | `monitoring.view_telescope` | Access Laravel Telescope | Truy cập `/telescope` (Super Admin) |
| `monitoring` | `monitoring.view_totem` | Access Scheduler / Totem | Truy cập `/totem` (Super Admin) |

---

## 5. Non-Functional Requirements

1. **Hiệu năng trên 175,000+ bản ghi**: Mọi endpoint DataTable sử dụng truy vấn có index (`orders`, `tickets`, `payments`, `users`), giới hạn `length` tối đa `100` dòng/trang, dùng Eager Loading tránh N+1 (`Model::preventLazyLoading()` luôn bật), và validate cột sort qua allowlist.
2. **Tách biệt & Toàn vẹn dữ liệu**: Mọi cập nhật liên quan đến tồn kho/đơn hàng thực thi qua `HandlesTransactions::executeInTransaction()`.
3. **Chuẩn lỗi & An toàn**: 100% API `/api/v1/backoffice/...` trả lỗi chuẩn RFC 7807 `application/problem+json`, bảo vệ CSRF (với session cookie) và Rate Limiting.
4. **Quy chuẩn mã nguồn**: Tuân thủ `.agents/skills/laravel-data-safety/SKILL.md` (`data_get()`, `empty()`, `blank()`) và đạt `100%` pass trên Laravel Pint (`cs-check`) cùng toàn bộ PHPUnit test suite.
