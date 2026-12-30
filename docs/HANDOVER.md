# XÂY DỰNG WEBSITE BÁN HÀNG TRỰC TUYẾN TÍCH HỢP THANH TOÁN TỰ ĐỘNG

## Giai đoạn 2 • Phạm vi chốt ngày 31/12/2026

**VNPay là kênh tự động duy nhất.** COD giữ nguyên. Với chuyển khoản trực tiếp, khách sao chép mã đơn rồi chờ admin đối chiếu sao kê. Chỉ hiển thị khi đã cấu hình ngân hàng, tài khoản và chủ tài khoản. Ba trường này đang trống trong bản cấu hình local đã kiểm tra.

| Commit | Kết quả |
|---|---|
| 120f3fc | Vnpay.php và ShopTest. IPN trạng thái 01 từng trả 00 và hủy đơn. Đã chặn trạng thái chưa kết thúc. Return chỉ đọc. |
| 07ea21a | Order, AdminController và order.blade.php. Trước khi giao, admin hủy đơn đã thu, trả kho một lần, ghi lý do và chờ hoàn. Chỉ ghi nhận hoàn sau khi kiểm tra chứng từ và số tiền. |
| d461956 | Vnpay.php và payment-race.php. Đã sửa lỗi SQLite database is locked khi hai IPN đồng thời. MariaDB vẫn dùng FOR UPDATE. |
| e477061 | Gỡ VietQR và SePay từng thử ở 6b75fcd và 07ea21a, gồm webhook, cấu hình, migration thử và giao diện liên quan. Không chạy rollback DB. ReconciliationTest xác nhận IPN ký đúng không thể ghi có đơn chuyển khoản trực tiếp. |

### Kết quả hiện hành

- LOCAL / SIMULATION, PHP 8.2.12, PHPUnit 11.5.58, APP_ENV=testing, SQLite :memory:. Lệnh php vendor/bin/phpunit --do-not-cache-result đạt **39/39 test, 488 assertions**, 0 lỗi và 0 bỏ qua. UNIT 1, FEATURE 38. Bản thử 47 test đã bỏ 9 test của kênh đã gỡ và thêm 1 test phân biệt hai phương thức.
- php tests/Integration/payment-race.php vnpay trên SQLite tạm đạt. Hai tiến trình trả 00 và 02, chỉ một khoản thu, kho giảm một. php artisan route:list --path=payments chỉ còn IPN và Return VNPay.
- Chưa xác minh giao dịch sandbox, khóa MariaDB hoặc production. Docker local trỏ sandbox.vnpaytest.vn, khác địa chỉ trong [tài liệu VNPay](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html). Giữ cấu hình cũ, cần đối chiếu merchant trước khi thử. Không triển khai VPS.
- Khi kiểm thử lại trong môi trường riêng, chạy php vendor/bin/phpunit --filter ReconciliationTest và lệnh kiểm tra đồng thời ở trên. Dừng ở giai đoạn 2.

### Kế hoạch Sprint đề xuất sau khi chốt phạm vi

| Sprint dự kiến | User Story | Tiêu chí nghiệm thu |
|---|---|---|
| 1 · P0 | Khách thanh toán qua VNPay | IPN hợp lệ ghi đúng một lần, Return không ghi tiền, kiểm tra sandbox và callback song song trên MariaDB. |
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
