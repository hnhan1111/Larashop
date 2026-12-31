# Kết nối và kiểm tra SePay

## Thử tại máy cá nhân
Chỉ dùng SQLite mới trên loopback. Giữ khóa ứng dụng riêng. Đặt SEPAY_MODE=simulation, SHOP_BANK_NAME=DemoBank, SEPAY_GATEWAY=DemoBank, SHOP_BANK_HOLDER=SIMULATION, SHOP_BANK_ACCOUNT=000123. Tạo khóa thử ngẫu nhiên riêng bằng lệnh dưới đây tại thư mục mới sau khi kiểm tra dòng SEPAY_WEBHOOK_SECRET đang trống. Lệnh không in khóa ra cửa sổ.

    php -r "file_put_contents('.env',str_replace('SEPAY_WEBHOOK_SECRET='.PHP_EOL,'SEPAY_WEBHOOK_SECRET='.bin2hex(random_bytes(32)).PHP_EOL,file_get_contents('.env')));"
    php artisan config:clear

Nếu tệp dùng LF trên Windows, thay PHP_EOL trong cả hai vị trí bằng chr(10). Dùng một mã đơn có thật trên máy thử thay cho MA_DON. Mỗi lần chuyển mới có ID khác. Tạo đơn SePay, quan sát số dư và QR, sau đó thử các lệnh.

    php artisan shop:simulate 501 300000 MA_DON
    php artisan shop:simulate 502 499000 MA_DON
    php artisan shop:simulate 503 50000 MA_DON
    php artisan shop:simulate 504 20000 SAI

Với Rider cỡ L giá 799.000 và không dùng voucher, ba khoản đầu đưa đơn từ thiếu 499.000 sang đủ rồi thừa 50.000. Mã SAI chờ ghép. Mã hóa QR thử theo cấu trúc SIMULATION|DemoBank|000123|phần thiếu|mã đơn, không dùng ứng dụng ngân hàng. Kiểm tra phát lại bằng test_exact_receipt_replay_and_conflicting_event vì CLI sinh ngày mới cho mỗi lệnh. Trùng ID có nội dung khác trả 409.

## Điều kiện sử dụng thật
[Đăng ký](https://my.sepay.vn/register) bằng thông tin của chính chủ, xác minh OTP, chọn loại tài khoản và kiểm tra [giá](https://sepay.vn/bang-gia.html). Khi tra cứu gói miễn phí hiển thị 50 giao dịch/tháng. Hạn mức thực tế và điều kiện ngân hàng theo Dashboard. Không đồng ý nâng gói khi chưa được phép.

Theo [bảng hỗ trợ](https://developer.sepay.vn/vi/sepay-webhooks/tai-khoan-ngan-hang), các ngân hàng có lựa chọn gồm ACB, BIDV, KienlongBank, MBBank, MSB, OCB, Sacombank, Shinhan Bank, TPBank, Vietcombank, VietinBank và VPBank. Khả năng nhận vào tài khoản chính tùy loại khách hàng. Ưu tiên tài khoản cá nhân hỗ trợ tiền vào tài khoản chính như ACB hoặc MBBank. Liên kết qua API theo luồng OAuth hoặc xác thực của ngân hàng. Kiểm tra trạng thái Hoạt động. Bản này không ghi có tự động với VA, subAccount khác rỗng hoặc dịch vụ chỉ có QR tĩnh NAPAS. QR riêng thông thường hoặc nhập tay chỉ được xử lý khi ngân hàng gửi sự kiện về tài khoản đã liên kết. Nếu không có webhook, đối chiếu sao kê và nhật ký SePay, yêu cầu phát lại, không nhập một giao dịch giả.

## Cấu hình sau khi được duyệt
1. Dùng môi trường cách ly trước. Chọn POST JSON đến https://larashop.180-93-154-246.sslip.io/payments/sepay/webhook, chọn tiền vào đúng tài khoản, không lọc bỏ giao dịch thiếu mã. Chọn HMAC-SHA256, giữ bí mật tối thiểu 32 ký tự trong kho riêng. Không dùng khóa thử cho môi trường thật. Bật gửi lại khi HTTP ngoài 2xx.
2. Đồng bộ NTP. Khai báo SHOP_BANK_NAME theo mã/tên QR, SHOP_BANK_HOLDER, SHOP_BANK_ACCOUNT chỉ chữ số, SEPAY_GATEWAY khớp gateway payload, SEPAY_WEBHOOK_SECRET. Với Compose dùng LS_BANK_NAME, LS_BANK_HOLDER, LS_BANK_ACCOUNT và LS_SEPAY_* tương ứng. Không đổi APP_KEY. Chỉ chuyển SEPAY_ACCOUNT_VERIFIED=true và SEPAY_MODE=live sau khi duyệt riêng tài khoản, cấu hình HTTPS, xác minh mẫu qua môi trường cách ly, giới hạn người thử và thống nhất giao dịch thật. Kiểm tra lại cấu hình cache trong app và scheduler. Script phát hành mặc định yêu cầu disabled. Chuyển live là bước vận hành riêng.
3. [Hợp đồng webhook](https://docs.sepay.vn/tich-hop-webhooks.html) và [xác thực](https://developer.sepay.vn/vi/sepay-webhooks/xac-thuc). HMAC ký timestamp, dấu chấm và byte thân gốc. X-SePay-Timestamp lệch tối đa 300 giây, X-SePay-Signature có tiền tố sha256=. ID và transferAmount phải là số nguyên dương. Cần gateway, accountNumber, transferType, transactionDate giờ Việt Nam, referenceCode và chuỗi content. Chỉ VND. Thiếu mã trong chuỗi vẫn lưu ngoại lệ. Thiếu trường bắt buộc trả 422, cần kiểm tra định dạng từng ngân hàng. Chỉ nhận khi đúng hợp đồng, không suy đoán mã tham chiếu.
4. HTTP 200 và JSON {"success":true} xác nhận đã xử lý cả khi giao dịch cần xem xét. 401 kiểm tra chữ ký và đồng hồ, 409 kiểm tra xung đột, 503 kiểm tra chế độ, tài khoản, proxy và HTTPS. Tùy cấu hình, lỗi kết nối hoặc mã ngoài 2xx được gửi lại tối đa 7 lần trong khoảng 33 phút. Theo dõi Dashboard, đối chiếu thủ công và phát lại khi thiếu. [QR thật](https://developer.sepay.vn/vi/tien-ich-khac/tao-qr-code) dùng vietqr.app/img với acc, bank, amount, des. Dịch vụ tạo QR sẽ nhận thông tin này khi khách tải ảnh.
5. Kiểm tra số dư, một bút toán cho mỗi ID và tồn SKU trước và sau. Đóng tiếp nhận đơn mới khi có sai lệch. Không tự chuyển hay hoàn tiền, không đánh dấu đã nghiệm thu live chỉ bằng dữ liệu mô phỏng.
