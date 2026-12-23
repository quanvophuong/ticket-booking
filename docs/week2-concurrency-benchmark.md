# Week 2: Concurrency, Redis & Idempotency Benchmark Report

## 1. Kiến trúc triển khai
1. **Redis Cache-Aside, Stampede Protection & O(1) Invalidation** (`App\Services\Redis\TicketCacheService`):
   - `GET /api/v1/tickets/{id}` (`TTL = 60s + jitter 0–10s`) & `GET /api/v1/tickets` (`TTL = 20s + jitter 0–10s`) sử dụng Cache-Aside kết hợp `Cache::lock(...)` chống Cache Stampede.
   - Tách riêng `invalidateTicketDetail()` và `invalidateList()` (versioned key `tickets:list:v{version}:...`): đặt vé thường chỉ xóa detail cache để giảm cache churn khi Flash-Sale; chỉ tăng `tickets:list:version` (`O(1)`) khi vé chuyển `sold_out` hoặc Admin sửa/tạo/xóa/hoàn vé.
2. **Redis Lua Script Atomic Stock Deduction & Compensation** (`App\Services\Redis\RedisStockService` + `App\Services\OrderStockCoordinator`):
   - Thực thi Lua Script (`EVAL`) kiểm tra toàn bộ vé trong giỏ và `DECRBY` nguyên tử trên Redis trước khi mở `DB::transaction`, loại bỏ tức thì các request vượt tồn kho mà không gây lock contention trên MySQL.
   - Warm-up key an toàn bằng `Cache::lock(...)`, bù trừ an toàn (`compensateRedisDeduction`) bọc `try/catch` + `Log::critical` để không nuốt exception gốc, và dùng delta Lua (`INCRBY`/`DECRBY`) khi Backoffice hủy/refund/reactivate đơn.
3. **Middleware Idempotency Key** (`App\Http\Middleware\EnsureIdempotencyKey`):
   - Gắn trên `POST /api/v1/orders` (`middleware('idempotency')`), validate `max:100`, lưu kèm `SHA-256` payload fingerprint, trả response đã cache (`X-Idempotent-Replayed: true`) trong 24h, chặn payload mismatch (`409 IDEMPOTENCY_PAYLOAD_MISMATCH`) và request song song (`409 IDEMPOTENCY_IN_FLIGHT`).

## 2. Kết quả Benchmark 200 CCU (`php artisan benchmark:week2-concurrency --ccu=200 --stock=50`)
Thực thi trực tiếp qua `https://nginx/api/v1/orders` (Nginx SSL + PHP-FPM + Redis 7 + MySQL 8.4):

| Metric | Value |
| :--- | :--- |
| Concurrency (CCU) | `200` |
| Initial Stock | `50` |
| Total Elapsed | `3244.03 ms` |
| Throughput | `61.65 req/s` |
| Latency p50 / p95 / p99 | `2096.39 ms / 3068.49 ms / 3183.33 ms` |
| HTTP `201 Created` | `50` |
| HTTP `409 Conflict` (`INSUFFICIENT_STOCK` / `TICKET_SOLD_OUT`) | `150` |
| HTTP `500` Errors | `0` |
| DB Remaining Stock | `0` |
| DB Total Sold Qty | `50` |
| **Overselling Check** | **PASS (0 oversold)** |

## 3. So sánh Redis Lua vs DB Lock
Xem phân tích chi tiết tại [week2-locking-comparison.md](./week2-locking-comparison.md):
- Với **DB Lock thuần (`SELECT ... FOR UPDATE`)**: toàn bộ `200` request đều mở InnoDB transaction và xếp hàng chờ khóa dòng; `150` request hết hàng vẫn phải chờ tới lượt mới bị từ chối.
- Với **Redis Lua Gate + MySQL ACID**: `150` request vượt tồn kho bị chặn ngay trên RAM ở lớp Redis Lua (`< 1 ms`), MySQL chỉ phải xử lý đúng `50` transaction hợp lệ.
