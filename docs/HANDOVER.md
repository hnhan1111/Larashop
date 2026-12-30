# XÂY DỰNG WEBSITE BÁN HÀNG TRỰC TUYẾN TÍCH HỢP THANH TOÁN TỰ ĐỘNG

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
| VietQR và webhook ngân hàng | CHƯA CÓ | Không có route nhận sự kiện ngân hàng, xác minh tài khoản nhận hay tạo VietQR trực tiếp. Không có test webhook. P0. |
| Thiếu, bổ sung, miễn, thừa | CÓ | Reconciliation:58/82/94/126, R72/98/112/125/143/219/293. Tính tiền ròng và phần miễn, mặc định tối đa 50.000 đồng. Thiếu không giao, VNPay lệch phải duyệt. |
| Trùng, muộn, hủy và hoàn | CÓ | Payment, Order:53, migrations 01/01 và 05–09/12, Reconciliation:94/141, S196/210, R143/171/187/247. Khóa duy nhất cho sự kiện và mã VNPay chuẩn hóa. Thu muộn chuyển đối soát. Admin ghi nhận hoàn bên ngoài, không tự chuyển tiền. |
| Hạn giữ hàng | CÓ NHƯNG CHƯA HOÀN CHỈNH | Checkout:15/63/103, Order:63, routes/console.php:17, S210, R72/265. VNPay 15 phút, bank 24 giờ, lịch quét mỗi phút chỉ xét pending. Partial giữ hàng tới xử lý, chưa có hạn riêng. P1. |
| Callback đồng thời, scheduler thực, merchant và tiền thật | CHƯA KIỂM CHỨNG | SQLite không chứng minh khóa dòng MariaDB. Chưa chạy tích hợp, sandbox, VPS hoặc production. P0 cho kiểm thử đồng thời trước nghiệm thu. |

Tham khảo PPManswear docs/payment/M04_VIETQR_SEPAY.md và backend/modules/m04-orders/sepay.mjs, payments.mjs. Mẫu kiểm tra chữ ký trên nội dung gốc, thời gian, chiều tiền, người nhận và mã tham chiếu, khóa đơn, tách trùng và muộn. Mẫu đưa sai số tiền vào đối soát. Larashop cần giữ cách cộng nhiều khoản qua payments và Reconciliation. Chưa xác minh hợp đồng nhà cung cấp ở giai đoạn này.

## Kiểm thử và nhật ký tổng hợp hồi cứu

Ngày 31/12 chạy php vendor/bin/phpunit --do-not-cache-result với PHP 8.2.12, PHPUnit 11.5.58, APP_ENV=testing, SQLite :memory:, cache và session array. UNIT 1/1, FEATURE 34/34, tổng 412 assertions, 0 lỗi, 0 bỏ qua, 37,968 giây. Khớp số liệu cũ 35/412. Dùng dữ liệu thử và IPN mô phỏng. XML và log giữ local.

Các mục dưới đây là hồi cứu từ docs/evidence/03-test-report.md và CHANGELOG-VPS.md lưu local. Không có lịch sử Git cũ hay căn cứ gán Sprint, người sửa hoặc hash sửa.

- Trước baseline, test R155 từng thất bại vì IPN hợp lệ nhưng lệch tiền vẫn cho giao. Bản sửa lưu khoản nhận, trả 04, chặn giao đến khi duyệt và chuẩn hóa mã giao dịch. R155 chạy lại đạt 15 assertions.
- 09–10/12/2026, nhật ký ghi sao lưu và thử phục hồi trên MariaDB tách biệt. Ngày 10/12 ghi migration đối soát, thử chuyển hướng VNPay Sandbox, khôi phục cấu hình sau lần thiếu tệp môi trường và bỏ mật khẩu dự phòng. Báo cáo cũ ghi hai khách tranh sản phẩm cuối, một đơn thành công. Chưa chạy lại thử nghiệm này.

## Kế hoạch đề xuất và tiêu chí nghiệm thu

| Sprint dự kiến | User Story | Mức | Điều kiện đạt |
|---|---|---|---|
| 1 | Khách trả tiền qua VietQR, cửa hàng xác nhận tự động | P0 | Xác minh hợp đồng provider. Đúng tài khoản, chiều, mã và tiền mới ghi đủ. Sai chữ ký hoặc sai đích không ghi có. Gửi lặp và song song trên MariaDB chỉ ghi một lần. Giữ COD và VNPay. |
| 2 | Khách bổ sung và admin đối soát | P1 | Hiển thị số còn thiếu, khoản thừa và hạn giữ trên mobile/desktop. Kiểm tra miễn theo quyền, hủy, muộn, hoàn có dấu vết và tồn kho. |
| 3 | Nhóm trình diễn và đối chiếu minh chứng | P2 | Build sạch, kiểm thử hồi quy và lưu ma trận lỗi, test, commit, retest đã ẩn dữ liệu. Ghi BLOCKED nếu thiếu môi trường thật. |

Dừng tại giai đoạn 1. Khi được giao giai đoạn 2, đối chiếu tài liệu provider, xác nhận kênh nhận hoặc dùng SIMULATION. Lệnh hồi quy đầu tiên trong môi trường thử tách biệt là php vendor/bin/phpunit --filter ReconciliationTest.

## Giai đoạn 2 • 31/12/2026 • Thanh toán tự động

Giữ VNPay và COD. Backup nguồn và cấu hình nằm ngoài repo. Không sửa cấu hình chạy, không triển khai hay chuyển tiền.

| Commit | Thay đổi và kiểm chứng |
|---|---|
| 120f3fc | Vnpay.php và ShopTest. IPN ký đúng nhưng trạng thái 01 từng trả 00 và đi vào nhánh hủy. Test đỏ rồi xanh sau khi giới hạn trạng thái kết thúc 00/02. Nhóm VNPay đạt 4 test, 44 assertions. Return chỉ đọc. |
| 6b75fcd | Checkout, BankWebhook, Reconciliation, BankController, routes, cấu hình và Blade quản trị. Migration tạo bank_events để chống trùng và giữ sự kiện chưa khớp. Chỉ payments tính tiền. Khóa theo kênh, môi trường và ID, kiểm tra thêm tham chiếu sao kê. |
| 07ea21a | Order, AdminController, order.blade.php, BankWebhookTest và PaidCancellationTest. Hiển thị số còn thiếu, sao chép mã, VietQR theo cấu hình. Hủy đơn đã thu trước khi giao trả kho một lần, chờ hoàn ngoài hệ thống và nhập số tiền, mã chứng từ, ghi chú. |
| d461956 | Vnpay.php và tests/Integration/payment-race.php. Tái hiện lỗi SQLite database is locked khi hai IPN đến cùng lúc. Lấy khóa ghi trước khi đọc trên SQLite. Giữ FOR UPDATE trên MariaDB. |

**LOCAL / SIMULATION** · PHP 8.2.12, PHPUnit 11.5.58, APP_ENV=testing, SQLite :memory:. Chạy php vendor/bin/phpunit --do-not-cache-result đạt 47/47, 571 assertions, 0 lỗi và 0 bỏ qua. UNIT 1/1, FEATURE 46/46. So với baseline tăng 12 test, 159 assertions. Chạy php tests/Integration/payment-race.php vnpay rồi thay vnpay bằng bank trên SQLite tạm. Mỗi kênh đạt 6 lượt liên tiếp và 1 lượt sau định dạng mã. Hai tiến trình, một khoản thu, kho giảm một. Các lệnh này dùng lại cho hồi quy.

**Cấu hình và giới hạn**

- Đối chiếu [VNPay PAY](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html). Đăng ký GET /payments/vnpay/ipn và Return /payments/vnpay/return trên HTTPS với merchant. Docker local dùng sandbox.vnpaytest.vn, tài liệu dùng sandbox.vnpayment.vn. Cả hai trả HTTP 403 khi truy cập trống không ký. Chưa kết luận merchant lỗi. Xác nhận endpoint trong tài khoản trước khi thử sandbox.
- SePay mặc định disabled, giữ đối soát sao kê thủ công. Chỉ trên DB thử riêng đã migrate, dùng SEPAY_MODE=simulation cùng SEPAY_GATEWAY, SEPAY_WEBHOOK_SECRET riêng tối thiểu 32 ký tự và SHOP_BANK_NAME, SHOP_BANK_ACCOUNT, SHOP_BANK_HOLDER giả. Docker dùng LS_SEPAY_* và LS_BANK_*. SIMULATION không tải QR thanh toán thật. Chạy php vendor/bin/phpunit --filter BankWebhookTest để thử bằng fixture ký trong bộ nhớ.
- Khi được phép tích hợp thật, xác minh tài khoản thường đã liên kết, ngân hàng hỗ trợ và giá trị gateway. Cấu hình webhook JSON tiền vào POST /payments/sepay/webhook qua HTTPS, HMAC-SHA256 trên timestamp và body gốc, đồng hồ lệch tối đa 300 giây. Chỉ đặt SEPAY_ACCOUNT_VERIFIED=true và SEPAY_MODE=live sau xác minh. Không hỗ trợ tài khoản ảo. QR live gửi ngân hàng, tài khoản nhận, mã và số tiền cho qr.sepay.vn. Không đổi chế độ khi còn đơn chờ. Sai tài khoản bị khóa ghi có, thiếu mã vào Quản trị → Đơn hàng → Đối soát giao dịch ngân hàng. Không ghi thu tay song song khi bật webhook.
- Tài liệu [xác thực](https://developer.sepay.vn/vi/sepay-webhooks/xac-thuc), [payload](https://developer.sepay.vn/en/sepay-webhooks/tich-hop-webhook), [VietQR](https://developer.sepay.vn/vi/tien-ich-khac/tao-qr-code). BLOCKED cho sandbox end-to-end, xác minh tài khoản SePay và khóa MariaDB thực. Chưa chạy production. Dừng sau giai đoạn 2.
