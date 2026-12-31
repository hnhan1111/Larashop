# Kiểm thử cách ly và truy vết
Chỉ chạy ở bản cài sạch. Không dùng .env máy chủ, cache cấu hình, DB_URL hay tài khoản có quyền trên schema thật. Kiểm tra php artisan config:clear. PHPUnit sử dụng RefreshDatabase có thể xóa dữ liệu ở đích.

- SQLite trong RAM theo phpunit.xml. Chạy php vendor/bin/phpunit --log-junit results.xml. Đảm bảo biến môi trường bên ngoài không ghi đè thiết lập testing, sqlite, :memory:.
- MariaDB trên 127.0.0.1 với tài khoản cách ly. Cho mỗi lệnh, tạo schema trống riêng tên larashop_race_ kèm chuỗi hex ngẫu nhiên. Đặt APP_ENV=testing, APP_KEY thử mới, DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD, LARASHOP_RACE_MARIADB=1, CACHE_STORE=array, SESSION_DRIVER=array. Không đặt DB_URL hay DB_SOCKET. Kiểm tra đúng datadir và SHOW TABLES trả rỗng trước từng lệnh.
- Bỏ hai lớp có seeder dành riêng SQLite ở lượt MariaDB. Không cộng hai lượt chạy thành số ca duy nhất.

    php vendor/bin/phpunit --filter '^(?!.*(MenswearPreviewTest|StoreRolesStockTest)).*$'
    php tests/Integration/upgrade.php
    php tests/Integration/checkout-race.php
    php tests/Integration/payment-race.php bank
    php tests/Integration/payment-race.php split
    php tests/Integration/payment-race.php expire
    php tests/Integration/payment-race.php manual
    python tests/Integration/release-guard.py

BankWebhookTest kiểm tra số dư và quyền, ShopTest kiểm tra giá, voucher, lịch sử và chống tạo lặp, PaidCancellationTest kiểm tra hủy và hoàn. Xem lịch sử theo git log cf2361c..HEAD. Phụ lục bàn giao liên kết từng yêu cầu với mã và kết quả.

Chạy E2E trên bản giải nén mới đã cài Composer, build Vite và chưa tạo .env. Cần Python 3, gói playwright, Google Chrome và cổng 18764 còn trống. Chạy python tests/Integration/browser.py. Trình thử tạo SQLite riêng, tài khoản tạm và xuất ảnh ra thư mục tạm được in lúc bắt đầu. Không dùng máy phục vụ khách.
