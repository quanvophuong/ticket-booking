# Phân tích Race Condition, Overselling & So sánh Locking Strategies

## 1. Bài toán Race Condition & Overselling trong Flash Sale
Khi `ticket #15` còn `available_stock = 1` và **2 request** cùng lúc gọi `POST /api/v1/orders` mua 1 vé:
- Nếu chỉ đọc `SELECT available_stock FROM tickets WHERE id = 15` (non-locking read), cả 2 request đều thấy `1 >= 1`, cùng `UPDATE available_stock = available_stock - 1`, dẫn tới bán 2 vé cho 1 chỗ (**Overselling**).

---

## 2. So sánh 3 chiến lược chống Race Condition

| Tiêu chí | MySQL Pessimistic Lock (`SELECT ... FOR UPDATE`) | MySQL Optimistic Lock (`version` / CAS) | Redis Lua Atomic (`EVAL` + `DECRBY`) |
| :--- | :--- | :--- | :--- |
| **Cơ chế** | Khóa độc quyền row ngay lúc đọc cho tới khi `COMMIT` / `ROLLBACK`. | Không khóa lúc đọc; kiểm tra `WHERE version = ?` lúc `UPDATE`. | Thực thi script Lua đơn luồng trên RAM Redis; kiểm tra & trừ tất cả key nguyên tử. |
| **Độ trễ dưới 200 CCU** | Cao (các connection xếp hàng chờ row lock ở InnoDB). | Trung bình (nhiều request fail `0 rows affected`, phải retry). | Rất thấp (~0.1–0.2 ms trên RAM; loại bỏ request thừa trước khi chạm MySQL). |
| **Nguy cơ Deadlock** | Có (nếu 2 đơn khóa nhiều vé khác thứ tự → bắt buộc `ksort(ticket_id)`). | Không có deadlock DB. | Không có deadlock (Redis Lua chạy tuần tự). |
| **Phù hợp khi** | Tải vừa, cần ACID tuyệt đối trên DB (ví dụ Backoffice CRUD). | Xung đột ghi thấp (ít người tranh 1 record). | **Flash Sale / High-Concurrency** (tranh chấp cực cao trên 1 hot ticket). |

---

## 3. Code Demo minh họa

### A. Pessimistic Lock (đang dùng trong `EloquentTicketRepository::findByIdForUpdate`)
```php
DB::transaction(function () use ($ticketId, $quantity): void {
    // Sắp xếp $ticketIds tăng dần trước khi lock để tránh Deadlock
    $ticket = Ticket::query()->whereKey($ticketId)->lockForUpdate()->firstOrFail();

    if ($ticket->available_stock < $quantity) {
        throw new InsufficientStockException();
    }

    $ticket->decrement('available_stock', $quantity);
});
```

### B. Optimistic Lock (Compare-And-Swap với cột `version`)
```php
$affected = Ticket::query()
    ->where('id', $ticketId)
    ->where('version', $expectedVersion)
    ->where('available_stock', '>=', $quantity)
    ->update([
        'available_stock' => DB::raw("available_stock - {$quantity}"),
        'version' => DB::raw('version + 1'),
    ]);

if ($affected === 0) {
    throw new ConcurrentModificationException('Conflict, please retry.');
}
```

### C. Kiến trúc Hybrid đang áp dụng ở `ticket-booking` (v2.0)
1. **Redis Lua (`RedisStockService::deductStock`)** làm cổng chặn tốc độ cao trên RAM: 150/200 request vượt tồn kho bị trả `409` ngay lập tức, không mở transaction MySQL.
2. **MySQL `lockForUpdate()` (`OrderService::persistOrderInTransaction`)** vẫn giữ làm chốt chặn ACID cuối cùng cho 50 request hợp lệ, kết hợp `OrderStockCoordinator::compensateRedisDeduction()` nếu DB rollback.
