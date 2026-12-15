# Week 1 (v1.0) — MySQL 8.4 Optimization & Benchmark Report

> **Môi trường đo đạc**: Docker Compose (`PHP 8.4-FPM`, `MySQL 8.4`)
> **Quy mô dữ liệu**: `175,000` bản ghi (`5,000` users, `30,000` tickets, `50,000` orders, `50,000` order_items, `40,000` payments)
> **Lệnh tái lập benchmark**: `docker compose exec app php artisan db:benchmark-week1`

---

## Tổng quan kết quả Before vs After

| Hạng mục tối ưu | Trước tối ưu (Before) | Sau tối ưu (After) | Mức cải thiện |
| :--- | :--- | :--- | :--- |
| **1. Lọc vé đang mở bán (`tickets`)** | Full Table Scan (`30,000` rows) + Filesort: **`10.30 ms`** | Composite Index Range Scan (`15` rows, 0 filesort): **`0.121 ms`** | **Nhanh gấp ~85 lần** |
| **2. Lịch sử đơn hàng theo user (`orders`)** | Full Table Scan (`50,000` rows) + Filesort: **`8.65 ms`** | Reverse Composite Index Lookup (`10` rows, 0 filesort): **`0.029 ms`** | **Nhanh gấp ~300 lần** |
| **3. Phân trang sâu (Trang 1.000 / dòng 15.000)** | `LIMIT 15 OFFSET 15000` (quét bỏ `15,015` rows): **`12.40 ms`** | Cursor Keyset `(sale_start_at, id)` (quét đúng `15` rows): **`0.098 ms`** | **Nhanh gấp ~126 lần** |
| **4. Tải 50 đơn kèm `items.ticket` + `payments`** | Lazy Loading N+1 (**`151` queries**): **`73.67 ms`** | Eager Loading `with()` (**`4` queries**): **`4.85 ms`** | **Nhanh gấp ~15.2 lần** (`-97.3%` queries) |

---

## 1. Composite Index trên `tickets`: `idx_tickets_status_sale_start_id (status, sale_start_at, id)`

### Thiết kế Index
- `status` (Equality predicate: `status = 'published'`) đặt đầu tiên để thu hẹp phân vùng B+Tree.
- `sale_start_at` (Range predicate & `ORDER BY sale_start_at ASC`) đặt thứ hai để vừa lọc khoảng thời gian mở bán vừa trả kết quả đúng thứ tự sắp xếp mà **không cần `Using filesort`**.
- `id` đặt cuối làm tie-breaker duy nhất phục vụ Cursor Pagination (`ORDER BY sale_start_at ASC, id ASC`).

### Kết quả `EXPLAIN ANALYZE`
**Trước khi có Index (`IGNORE INDEX`):**
```text
-> Limit: 15 row(s)  (cost=3086 rows=15) (actual time=10.3..10.3 rows=15 loops=1)
    -> Sort: tickets.sale_start_at, tickets.id, limit input to 15 row(s) per chunk  (cost=3086 rows=29656) (actual time=10.3..10.3 rows=15 loops=1)
        -> Filter: ((tickets.`status` = 'published') and (tickets.sale_start_at <= TIMESTAMP'2026-12-14 04:25:10'))  (cost=3086 rows=29656) (actual time=0.0775..9.43 rows=9894 loops=1)
            -> Table scan on tickets  (cost=3086 rows=29656) (actual time=0.0733..6.21 rows=30000 loops=1)
```

**Sau khi dùng `idx_tickets_status_sale_start_id`:**
```text
-> Limit: 15 row(s)  (cost=3086 rows=15) (actual time=0.118..0.121 rows=15 loops=1)
    -> Index range scan on tickets using idx_tickets_status_sale_start_id over (status = 'published' AND sale_start_at <= '2026-12-14 04:25:10'), with index condition: ((tickets.`status` = 'published') and (tickets.sale_start_at <= TIMESTAMP'2026-12-14 04:25:10'))  (cost=3086 rows=14828) (actual time=0.117..0.119 rows=15 loops=1)
```

---

## 2. Composite Index trên `orders`: `idx_orders_user_status_created (user_id, status, created_at)`

### Thiết kế Index
- Phục vụ đồng thời ràng buộc khóa ngoại `user_id` (leftmost prefix, không tốn thêm index đơn dư thừa), lọc theo `status`, và sắp xếp giảm dần theo `(created_at DESC, id DESC)` nhờ khả năng **Backward Index Scan (`(reverse)`)** của MySQL 8.4 InnoDB (vì InnoDB tự động đính kèm Primary Key `id` vào cuối mỗi secondary index leaf).

### Kết quả `EXPLAIN ANALYZE`
**Trước khi có Index (`IGNORE INDEX`):**
```text
-> Limit: 15 row(s)  (cost=5074 rows=15) (actual time=8.65..8.65 rows=10 loops=1)
    -> Sort: orders.created_at DESC, orders.id DESC, limit input to 15 row(s) per chunk  (cost=5074 rows=50020) (actual time=8.65..8.65 rows=10 loops=1)
        -> Filter: ((orders.user_id = 5) and (orders.`status` = 'paid'))  (cost=5074 rows=50020) (actual time=0.924..8.63 rows=10 loops=1)
            -> Table scan on orders  (cost=5074 rows=50020) (actual time=0.0309..7.04 rows=50000 loops=1)
```

**Sau khi dùng `idx_orders_user_status_created`:**
```text
-> Limit: 15 row(s)  (cost=3.5 rows=10) (actual time=0.0263..0.0288 rows=10 loops=1)
    -> Index lookup on orders using idx_orders_user_status_created (user_id=5, status='paid') (reverse)  (cost=3.5 rows=10) (actual time=0.0255..0.0277 rows=10 loops=1)
```

---

## 3. Cursor Pagination vs Offset Pagination (Trang sâu — Offset 15,000)

- **Offset Pagination (`LIMIT 15 OFFSET 15000`)**: Dù có index vẫn phải đọc tuần tự qua `15,015` bản ghi rồi vứt bỏ `15,000` bản ghi đầu (`actual time=12.4..12.4 ms`, độ phức tạp `O(N)` theo độ sâu trang).
- **Cursor Keyset Pagination (`cursorPaginate`)**: Dùng cặp khóa `(sale_start_at, id)` nhảy thẳng vào vị trí con trỏ trên cây B+Tree và chỉ đọc đúng `15` bản ghi (`actual time=0.0961..0.0982 ms`, độ phức tạp `O(log N)` không đổi ở mọi trang).

```text
# OFFSET 15000
-> Limit/Offset: 15/15000 row(s)  (cost=1844 rows=0) (actual time=12.4..12.4 rows=15 loops=1)
    -> Index lookup on tickets using idx_tickets_status_sale_start_id (status='published')  (cost=1844 rows=14828) (actual time=0.0887..12.1 rows=15015 loops=1)

# CURSOR KEYSET
-> Limit: 15 row(s)  (cost=2026 rows=15) (actual time=0.0961..0.0982 rows=15 loops=1)
    -> Index range scan on tickets using idx_tickets_status_sale_start_id over (status = 'published' AND sale_start_at = '2027-01-07 00:59:28' AND 5667 < id) OR (status = 'published' AND '2027-01-07 00:59:28' < sale_start_at)  (actual time=0.0951..0.0967 rows=15 loops=1)
```

---

## 4. Chống N+1 với Eager Loading & `Model::preventLazyLoading()`

- Kích hoạt `Model::preventLazyLoading(! $this->app->isProduction())` tại `AppServiceProvider::boot()` để ném `LazyLoadingViolationException` ngay lập tức nếu bất kỳ endpoint nào quên Eager Load trên tập bản ghi.
- Trong `EloquentOrderRepository`, mọi truy vấn đọc đơn hàng đều đính kèm `->with(['items.ticket', 'payments'])`, giữ tổng số câu lệnh SQL cố định ở mức **4 queries (`O(1)`)** bất kể lấy 10, 50 hay 100 đơn hàng.

---

## 5. Đảm bảo toàn vẹn giao dịch với `DB::transaction` & Chống Deadlock

Trong `OrderService::placeOrder()`:
1. **Gộp trùng & Sắp xếp khóa tăng dần (`ksort` theo `ticket_id`)**: Mọi transaction mua nhiều loại vé luôn khóa các dòng `tickets` theo cùng một chiều tăng dần của `ticket_id`, triệt tiêu hoàn toàn nguy cơ **AB-BA Deadlock** khi 2 khách hàng đặt chéo cùng cặp vé.
2. **Pessimistic Locking (`SELECT ... FOR UPDATE`)**: Dùng `lockForUpdate()` bên trong `DB::transaction` đảm bảo đọc-kiểm tra-trừ tồn kho là nguyên tử ở phiên bản v1.0 (trước khi nâng cấp lên Redis Distributed Lock + Lua Script ở v2.0 Tuần 2).
3. **All-or-Nothing Rollback**: Nếu bất kỳ vé nào trong giỏ hết hàng hoặc chưa tới giờ mở bán, toàn bộ transaction tự động rollback, không để lại tồn kho sai lệch hay đơn hàng rác.
