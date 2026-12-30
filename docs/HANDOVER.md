# XÂY DỰNG WEBSITE BÁN HÀNG TRỰC TUYẾN TÍCH HỢP THANH TOÁN TỰ ĐỘNG

## Giai đoạn 3 • 31/12/2026 • Cửa hàng và quản lý giao dịch

**Phạm vi hiện tại** · Giữ VNPay, COD, chuyển khoản và tùy chọn VietQR/SePay. Giữ nguyên Laravel, Blade, Bootstrap, Vite, MariaDB và Docker. Chỉ thử trên DB riêng, không triển khai VPS hay chuyển tiền thật.

| Commit | Thay đổi |
|---|---|
| cdae79b | Khôi phục BankWebhook, BankController, migration bank_events, cấu hình và test, thay thế quyết định e477061. Chế độ disabled vẫn cho phép quản trị ghi theo sao kê nếu có tài khoản nhận. |
| 54ec629 | ShopController, Order, routes/web.php, ReconciliationTest. Endpoint kiểm tra phiên bản đơn có phân quyền, không ghi tiền hay trả thông tin tài khoản. Route admin.transactions được khai báo ở đây, controller ở 05558b5. |
| 05558b5 | TransactionController, admin/transactions, bank, orders, transactions.css và TransactionHistoryTest. Lọc mã, chứng từ, ngày, loại, trạng thái duyệt và lịch sử hoàn. Sửa lỗi trộn cú pháp PHP trong Blade gây HTTP 500, kiểm tra lại 3 test đạt 30 assertions. |
| a9bbc02 | Blade cửa hàng, shop.css, storefront.css, app.js và tracking.js. Header, banner, lọc, chọn biến thể, giỏ, checkout, sao chép mã, VietQR có dự phòng, thời gian giữ, tiến độ và lịch sử tiền. Kiểm tra trạng thái mỗi 15 giây khi trang đang hiển thị và cho phép kiểm tra ngay. |

### Kết quả và minh chứng hiện hành

- LOCAL · npm ci và npm run build thành công. PHP 8.2.12, PHPUnit 11.5.58, APP_ENV=testing, SQLite :memory:. php vendor/bin/phpunit --do-not-cache-result đạt 52/52 test, 630 assertions, 0 lỗi, 0 bỏ qua. UNIT 1, FEATURE 51.
- SIMULATION · php tests/Integration/payment-race.php vnpay và php tests/Integration/payment-race.php bank đều đạt trên SQLite tạm. Mỗi kênh hai tiến trình, một khoản thu và kho giảm một.
- Chrome desktop 1440×1000 và mobile giả lập 390×844, SQLite và dữ liệu demo. Thử mở menu, lọc Oxford, chọn biến thể, thêm giỏ, đặt đơn, sao chép nội dung, nhận thiếu 50.000 đồng rồi bổ sung đủ qua hai webhook ký mô phỏng. Kiểm tra thủ công thấy partial, lần kiểm tra tự động tiếp theo hiện paid. Kiểm tra lịch sử hoàn và hàng đợi admin. 19 ảnh toàn trang nằm ngoài Git tại .larashop-local/stage3-20261231/evidence.
- Chưa kiểm chứng merchant VNPay sandbox, ảnh QR ngân hàng thật, tài khoản liên kết SePay, khóa MariaDB hoặc production. Cấu hình nhận tiền thật chưa bật. Không có ảnh QR giao dịch thật trong minh chứng. Chưa push GitHub vì chưa đăng nhập.

### Cấu hình và bước tiếp theo

SePay mặc định disabled. Chạy php vendor/bin/phpunit --filter BankWebhookTest để thử fixture. Với DB dev riêng đã migrate, dùng SEPAY_MODE=simulation, SEPAY_GATEWAY, SEPAY_WEBHOOK_SECRET riêng tối thiểu 32 ký tự, SHOP_BANK_NAME, SHOP_BANK_HOLDER và SHOP_BANK_ACCOUNT giả. Docker dùng LS_SEPAY_* và LS_BANK_*. Mô phỏng không tạo QR có thể thanh toán. Khi được phép chạy thật, xác minh ngân hàng và tài khoản thường đã liên kết, cấu hình POST /payments/sepay/webhook qua HTTPS theo [HMAC](https://developer.sepay.vn/vi/sepay-webhooks/xac-thuc) trước khi đặt SEPAY_ACCOUNT_VERIFIED=true và SEPAY_MODE=live. [QR](https://developer.sepay.vn/vi/tien-ich-khac/tao-qr-code) lúc đó dùng số còn thiếu và mã đơn. Không chuyển chế độ khi còn đơn chờ.

Dừng sau giai đoạn 3. Khi được giao giai đoạn 4, kiểm tra cấu hình DB thử tách biệt trước khi chạy php artisan migrate:status. Đối chiếu endpoint VNPay Docker với merchant trước khi thử sandbox.

## Giai đoạn 2 • Lịch sử trước khi khôi phục SePay

**VNPay là kênh tự động duy nhất.** COD giữ nguyên. Với chuyển khoản trực tiếp, khách sao chép mã đơn rồi chờ admin đối chiếu sao kê. Chỉ hiển thị khi đã cấu hình ngân hàng, tài khoản và chủ tài khoản. Ba trường này đang trống trong bản cấu hình local đã kiểm tra.

| Commit | Kết quả |
|---|---|
| 120f3fc | Vnpay.php và ShopTest. IPN trạng thái 01 từng trả 00 và hủy đơn. Đã chặn trạng thái chưa kết thúc. Return chỉ đọc. |
| 07ea21a | Order, AdminController và order.blade.php. Trước khi giao, admin hủy đơn đã thu, trả kho một lần, ghi lý do và chờ hoàn. Chỉ ghi nhận hoàn sau khi kiểm tra chứng từ và số tiền. |
| d461956 | Vnpay.php và payment-race.php. Đã sửa lỗi SQLite database is locked khi hai IPN đồng thời. MariaDB vẫn dùng FOR UPDATE. |
| e477061 | Gỡ VietQR và SePay từng thử ở 6b75fcd và 07ea21a, gồm webhook, cấu hình, migration thử và giao diện liên quan. Không chạy rollback DB. ReconciliationTest xác nhận IPN ký đúng không thể ghi có đơn chuyển khoản trực tiếp. |

### Kết quả cũ tại e477061

- LOCAL / SIMULATION, PHP 8.2.12, PHPUnit 11.5.58, APP_ENV=testing, SQLite :memory:. Lệnh php vendor/bin/phpunit --do-not-cache-result đạt **39/39 test, 488 assertions**, 0 lỗi và 0 bỏ qua. UNIT 1, FEATURE 38. Bản thử 47 test đã bỏ 9 test của kênh đã gỡ và thêm 1 test phân biệt hai phương thức.
- php tests/Integration/payment-race.php vnpay trên SQLite tạm đạt. Hai tiến trình trả 00 và 02, chỉ một khoản thu, kho giảm một. php artisan route:list --path=payments chỉ còn IPN và Return VNPay.
- Chưa xác minh giao dịch sandbox, khóa MariaDB hoặc production. Docker local trỏ sandbox.vnpaytest.vn, khác địa chỉ trong [tài liệu VNPay](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html). Giữ cấu hình cũ, cần đối chiếu merchant trước khi thử. Không triển khai VPS.
- Khi kiểm thử lại trong môi trường riêng, chạy php vendor/bin/phpunit --filter ReconciliationTest và lệnh kiểm tra đồng thời ở trên.

### Kế hoạch Sprint đề xuất

| Sprint dự kiến | User Story | Tiêu chí nghiệm thu |
|---|---|---|
| 1 · P0 | Khách thanh toán qua VNPay hoặc chuyển khoản | IPN và webhook hợp lệ ghi đúng một lần, Return không ghi tiền, kiểm tra sandbox và callback song song trên MariaDB. |
| 2 · P1 | Khách theo dõi đơn và admin đối soát | Hiển thị thiếu, thừa, giữ hàng và lịch sử trên mobile/desktop. Xác nhận sao kê có tham chiếu, hủy và hoàn có bằng chứng. |
| 3 · P2 | Nhóm trình diễn và đối chiếu minh chứng | Build sạch, hồi quy và bảng đối chiếu Git đã ẩn dữ liệu. Ghi rõ môi trường chưa kiểm chứng. |

## Giai đoạn 1 • 31/12/2026 • Larashop

Repo có sẵn trên main, chưa có commit hoặc remote khi tiếp nhận. Baseline f49cacb6c258191dc83582a9aa341b40cb6636b9 lúc 03:09:24 +07:00 gồm 133 tệp. Chỉ thay quy tắc .gitignore và thêm docs/HANDOVER.md sau khảo sát. Không sửa nghiệp vụ, dữ liệu hay triển khai. Checkout này chạy được PHPUnit. Không thấy tiến trình PHP phục vụ web hay Docker CLI khi kiểm tra, chưa xác định bản đang chạy trên VPS.

Đã sao lưu nguồn và cấu hình ngoài Git. Gitleaks 8.30.1 báo hai trường mật khẩu giả cùng dòng ShopTest.php:247. Không phát hiện thông tin xác thực thật qua rà soát. Loại tài liệu VPS gốc, log, DB, cấu hình riêng, cache, phụ thuộc và backup. Dùng hnhan1111 và email noreply theo ID GitHub công khai, Codex thao tác theo yêu cầu chủ dự án. Danh tính thành viên viết từng phần trước baseline chưa xác nhận. Chưa có bằng chứng đăng nhập GitHub tại mốc kiểm tra. Đích duy nhất là hnhan1111/Larashop riêng tư.

## Kết quả khảo sát

Đối chiếu README, routes/web.php, routes/console.php, app/Services, app/Http/Controllers, app/Models, database/migrations và resources/views. Số sau tên lớp là dòng tại baseline. R = ReconciliationTest, S = ShopTest, V = VnpaySignatureTest.

| Chức năng | Kết quả | Căn cứ và giới hạn |
|---|---|---|
| COD, giá máy chủ, voucher, giữ và trả kho | CÓ | Checkout:26, AdminController:331, S129/162/176, R198. Gửi lặp cùng yêu cầu không tạo đơn thứ hai. |
| VNPay IPN và Return | CÓ | Vnpay:34/81 kiểm chữ ký, merchant, số tiền và mã giao dịch trong transaction khóa đơn. ShopController:192 và payment.blade.php chỉ hiển thị. V10, S196/225, R155. |
| Chuyển khoản trực tiếp | CÓ NHƯNG CHƯA HOÀN CHỈNH | Checkout:19/38, config/shop.php, docker-compose.yml, checkout.blade.php, order.blade.php, R219. Cả ba biến LS_BANK_* local trống nên tùy chọn bị ẩn khi dùng cấu hình đó. AdminController:363 ghi theo sao kê. P0. |
| Đổi VNPay sang chuyển khoản | CÓ | Checkout:92, Order và migration 08/12 lưu thông tin nhận trên cùng đơn, giữ method và mã đơn, vẫn nhận IPN. R265 kiểm tra cả thu hai kênh. |
| Thiếu, bổ sung, miễn, thừa | CÓ | Reconciliation:58/82/94/126, R72/98/112/125/143/219/293. Tính tiền ròng và phần miễn, mặc định tối đa 50.000 đồng. Thiếu không giao, VNPay lệch phải duyệt. |
| Trùng, muộn, hủy và hoàn | CÓ | Payment, Order:53, migrations 01/01 và 05–09/12, Reconciliation:94/141, S196/210, R143/171/187/247. Khóa duy nhất cho sự kiện và mã VNPay chuẩn hóa. Thu muộn chuyển đối soát. Admin ghi nhận hoàn bên ngoài, không tự chuyển tiền. |
| Hạn giữ hàng | CÓ NHƯNG CHƯA HOÀN CHỈNH | Checkout:15/63/103, Order:63, routes/console.php:17, S210, R72/265. VNPay 15 phút, bank 24 giờ, lịch quét mỗi phút chỉ xét pending. Partial giữ hàng tới xử lý, chưa có hạn riêng. P1. |
| Callback đồng thời, scheduler thực, merchant và tiền thật | CHƯA KIỂM CHỨNG | SQLite không chứng minh khóa dòng MariaDB. Chưa chạy tích hợp, sandbox, VPS hoặc production. Đã bổ sung kiểm thử SQLite ở giai đoạn 2. |


## Kiểm thử và nhật ký tổng hợp hồi cứu

Ngày 31/12 chạy php vendor/bin/phpunit --do-not-cache-result với PHP 8.2.12, PHPUnit 11.5.58, APP_ENV=testing, SQLite :memory:, cache và session array. UNIT 1/1, FEATURE 34/34, tổng 412 assertions, 0 lỗi, 0 bỏ qua, 37,968 giây. Khớp số liệu cũ 35/412. Dùng dữ liệu thử và IPN mô phỏng. XML và log giữ local.

Các mục dưới đây là hồi cứu từ docs/evidence/03-test-report.md và CHANGELOG-VPS.md lưu local. Không có lịch sử Git cũ hay căn cứ gán Sprint, người sửa hoặc hash sửa.

- Trước baseline, test R155 từng thất bại vì IPN hợp lệ nhưng lệch tiền vẫn cho giao. Bản sửa lưu khoản nhận, trả 04, chặn giao đến khi duyệt và chuẩn hóa mã giao dịch. R155 chạy lại đạt 15 assertions.
- 09–10/12/2026, nhật ký ghi sao lưu và thử phục hồi trên MariaDB tách biệt. Ngày 10/12 ghi migration đối soát, thử chuyển hướng VNPay Sandbox, khôi phục cấu hình sau lần thiếu tệp môi trường và bỏ mật khẩu dự phòng. Báo cáo cũ ghi hai khách tranh sản phẩm cuối, một đơn thành công. Chưa chạy lại thử nghiệm này.
