# Ma trận truy vết LaraShop — Nhóm 6

Đồ án Tích hợp hệ thống: Xây dựng website bán hàng trực tuyến tích hợp thanh toán tự động. Tài liệu này liên kết nhu cầu, mã nguồn, commit và kiểm thử. Các liên kết tệp tương đối mở được trên GitHub.

## 1. Quy tắc truy vết

- Baseline `f49cacb` ngày 31/12/2026 lúc 03:09:24 (+07:00) ghi nhận mã nguồn đã có. Không có căn cứ gán lịch sử trước đó cho từng thành viên hoặc từng Sprint.
- 18 commit dưới đây là lịch sử Git đã tồn tại, không dựng lại ngày hoặc tác giả. Mã commit ngắn dùng để tra cứu bằng `git show <hash>`. Các Sprint trong báo cáo là kế hoạch; không suy diễn thành lịch sử commit.
- Cột kiểm thử phân biệt kiểm thử tự động, mô phỏng và kiểm tra triển khai thật. Không đánh đồng với UAT hoặc giao dịch tiền thật.

## 2. Yêu cầu → hiện thực → kiểm thử

| Nhóm yêu cầu | Commit liên quan | Mã nguồn chính | Kiểm thử/tiêu chí |
|---|---|---|---|
| Tài khoản và phân quyền | f49cacb, 54ec629 | [AccountController](../app/Http/Controllers/AccountController.php), [OrderPolicy](../app/Policies/OrderPolicy.php), [routes](../routes/web.php) | [ShopTest](../tests/Feature/ShopTest.php): đăng nhập/đăng ký, reset mật khẩu, tài khoản khóa, quyền admin; [ReconciliationTest](../tests/Feature/ReconciliationTest.php): theo dõi đơn riêng tư |
| Danh mục, biến thể, giỏ hàng | f49cacb, a9bbc02 | [ShopController](../app/Http/Controllers/ShopController.php), [Cart](../app/Services/Cart.php), [catalog](../resources/views/catalog.blade.php), [product](../resources/views/product.blade.php) | ShopTest: lọc giá theo biến thể, stock, gộp giỏ, số lượng, voucher |
| Đặt hàng COD, tồn kho | f49cacb, 07ea21a, 47cb756 | [Checkout](../app/Services/Checkout.php), [Order](../app/Models/Order.php), [scheduler](../routes/console.php) | ShopTest: idempotent COD, hết hạn, giải phóng kho; [checkout-race](../tests/Integration/checkout-race.php): tranh SKU cuối |
| VNPay, Return/IPN | 120f3fc, d461956, cdae79b, 37fc910 | [Vnpay](../app/Services/Vnpay.php), [ShopController](../app/Http/Controllers/ShopController.php), [Reconciliation](../app/Services/Reconciliation.php) | [VnpaySignatureTest](../tests/Unit/VnpaySignatureTest.php); ShopTest: chữ ký, số tiền, trùng callback, Return chỉ đọc, IPN chưa kết thúc; [payment-race](../tests/Integration/payment-race.php) |
| VietQR/SePay tùy chọn & chuyển khoản | 6b75fcd, 07ea21a, e477061, cdae79b | [BankWebhook](../app/Services/BankWebhook.php), [BankController](../app/Http/Controllers/BankController.php), [bank_events](../database/migrations/2026_12_31_000001_create_bank_events.php) | [BankWebhookTest](../tests/Feature/BankWebhookTest.php): xác thực, replay, sai tài khoản, thiếu/thừa, liên kết thủ công; payment-race |
| Đối soát thiếu/thừa, hủy/hoàn | 07ea21a, cdae79b, 05558b5 | [Reconciliation](../app/Services/Reconciliation.php), [AdminController](../app/Http/Controllers/AdminController.php), [TransactionController](../app/Http/Controllers/TransactionController.php) | ReconciliationTest, [PaidCancellationTest](../tests/Feature/PaidCancellationTest.php), [TransactionHistoryTest](../tests/Feature/TransactionHistoryTest.php) |
| Trạng thái đơn và giao diện | 54ec629, a9bbc02 | [tracking.js](../resources/js/tracking.js), [order](../resources/views/order.blade.php), [storefront.css](../resources/css/storefront.css) | ReconciliationTest: theo dõi đơn riêng tư, trạng thái thay đổi sau ghi nhận tiền; kiểm tra build frontend |
| Quản trị danh mục và giao dịch | f49cacb, 05558b5 | [AdminController](../app/Http/Controllers/AdminController.php), [AdminCatalog](../app/Services/AdminCatalog.php), [transactions](../resources/views/admin/transactions.blade.php) | ShopTest: CRUD và bảo toàn stock; TransactionHistoryTest: quyền, bộ lọc, tổng thu/hoàn |
| Trợ lý tùy chọn Gemini | f49cacb | [ShopController](../app/Http/Controllers/ShopController.php), [config/shop.php](../config/shop.php) | [ChatTest](../tests/Feature/ChatTest.php): danh sách sản phẩm thật, fallback, kiểm tra đầu vào, lỗi API mô phỏng; chưa kiểm tra API thật |
| Bảo mật, môi trường, triển khai | 197251e, 37fc910, 47cb756, e55f9d0 | [composer.lock](../composer.lock), [Docker Compose](../docker-compose.yml), [deploy](../scripts/deploy.sh), [release guard](../scripts/check-release.py), [backup](../scripts/backup.sh) | [release-guard](../tests/Integration/release-guard.py), audit phụ thuộc, build, local MariaDB; kiểm tra HTTPS/health trên VPS ngày 31/12 |

## 3. Lịch sử commit thật

| ID | Thay đổi | Minh chứng chính |
|---|---|---|
| f49cacb | Baseline mã nguồn, loại dữ liệu riêng và cấu hình khỏi Git | Cây mã nguồn ban đầu; không chứng minh thời điểm phát triển trước baseline |
| 2844b89 | Khảo sát thanh toán, baseline test và kế hoạch Sprint | docs/HANDOVER.md |
| 120f3fc | IPN chưa kết thúc không tự hủy/ghi thu | Vnpay.php, ShopTest.php |
| 6b75fcd | Xác thực SePay, chống ghi trùng và đối soát | BankWebhook.php, migration bank_events |
| 07ea21a | QR, hủy đơn cần hoàn tiền có chứng từ | AdminController.php, BankWebhookTest.php, PaidCancellationTest.php |
| d461956 | Tranh chấp SQLite khi callback đồng thời | Vnpay.php, payment-race.php |
| 0e97ce4 | Bàn giao giai đoạn 2, giới hạn kiểm thử | docs/HANDOVER.md |
| e477061 | Tạm thu hẹp thanh toán tự động về VNPay | Thay đổi cấu hình, route, service và test; phạm vi sau đó được khôi phục |
| ae0b93e | Ghi phạm vi, kết quả sau đơn giản hóa | docs/HANDOVER.md |
| cdae79b | Khôi phục VietQR/SePay tùy chọn | BankWebhook.php, migration, BankWebhookTest.php |
| 54ec629 | Theo dõi trạng thái đơn riêng tư | ShopController.php, ReconciliationTest.php |
| 05558b5 | Lọc, tổng hợp giao dịch và đối soát | TransactionController.php, TransactionHistoryTest.php |
| a9bbc02 | Giao diện cửa hàng, checkout, responsive, tracking | Blade, CSS, JS |
| b06451d | Bàn giao giai đoạn 3 và test mô phỏng | docs/HANDOVER.md |
| 197251e | Vá phụ thuộc PHP | composer.lock |
| 37fc910 | Kiểm thử callback song song MariaDB tách biệt | payment-race.php |
| 47cb756 | Kiểm tra phạm vi triển khai, giữ DB/APP_KEY | deploy.sh, check-release.py, release-guard.py |
| e55f9d0 | Ghi kết quả kiểm thử giai đoạn 4 | docs/HANDOVER.md; là trạng thái trước triển khai |

## 4. Nghiệm thu và giới hạn

- Ngày 31/12/2026: SQLite và MariaDB local đều 52/52 test, 630 assertions mỗi môi trường (51 Feature, 1 Unit). Frontend build thành công. Callback VNPay/SePay song song và tranh chấp SKU cuối được kiểm tra riêng trên môi trường tách biệt.
- Sau khi commit e55f9d0, lần triển khai 06:41 (+07:00) đã cập nhật app và scheduler LaraShop trên VPS, giữ nguyên DB và khóa ứng dụng; migration bank_events hoàn tất. Kiểm tra public 13/13 đạt kết quả mong đợi, /up HTTP 200 qua HTTPS. Các route cần đăng nhập trả về trang đăng nhập với khách chưa xác thực. IPN không chữ ký bị từ chối bằng mã nghiệp vụ 97; SePay tắt trả 503. Bản ghi này hồi cứu từ minh chứng triển khai, không phải commit deploy tại 06:41.
- UAT tài khoản thật và giao dịch thành công qua merchant VNPay Sandbox chưa xác nhận. Không có giao dịch tiền thật. Không tuyên bố sức tải hoặc IoT đã được nghiệm thu.
- Không đưa vào repo: tệp môi trường thật, khóa API/SSH, mật khẩu, DB dump, log, ảnh minh chứng nhạy cảm, ZIP và phụ thuộc tải về. Các kết quả kiểm thử phụ thuộc nêu trong HANDOVER ở thời điểm kiểm tra.

## 5. Tra cứu trên Git

```bash
git log --oneline --reverse
git show 120f3fc -- app/Services/Vnpay.php tests/Feature/ShopTest.php
git show 54ec629 -- app/Http/Controllers/ShopController.php routes/web.php
git show 47cb756 -- scripts/deploy.sh scripts/check-release.py
git log --follow -- app/Services/Checkout.php
git blame app/Services/Checkout.php
```

Đọc từng diff để phân biệt thay đổi thực tế với kế hoạch Scrum. Tài liệu này bổ sung truy vết, không thay đổi mã nghiệp vụ hoặc dữ liệu.
