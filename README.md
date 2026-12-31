# LaraShop • Nhóm 6 • N03

Website thời trang nam dùng Laravel 12, Blade, Bootstrap, Vite và MariaDB. Khách mua theo SKU, áp voucher, chọn COD hoặc SePay khi đã cấu hình. Mỗi khoản đến được kiểm tra chữ ký trước khi ghi sổ. Giao dịch bất thường và phiếu hoàn do chủ shop xử lý.

[GitHub](https://github.com/hnhan1111/Larashop/tree/feature/sepay-auto-reconciliation) · [Website](https://larashop.180-93-154-246.sslip.io/) · [Phân quyền](docs/STORE_ROLES.md) · [SePay](docs/SEPAY.md) · [Vận hành](docs/DEPLOY.md)

## Cài vào thư mục mới
Dùng PHP 8.2+ với PDO SQLite hoặc MySQL, BCMath, mbstring, DOM, OpenSSL, fileinfo, Composer 2 và Node 22.12+ (đã build với Node 26). Bản ZIP có sẵn mã ở 02_Source_Code. Nếu lấy từ Git, so sánh git rev-parse HEAD với VERSION.txt của bộ giao.

    git clone --branch feature/sepay-auto-reconciliation https://github.com/hnhan1111/Larashop.git
    cd Larashop
    composer install
    npm ci
    npm run build
    Copy-Item .env.example .env
    php artisan key:generate
    New-Item database/database.sqlite -ItemType File

Các lệnh sao chép và tạo tệp dùng PowerShell. Chỉ tạo khóa cho hệ thống mới. Trong .env đặt APP_ENV=local, APP_DEBUG=false, DB_CONNECTION=sqlite và xóa dòng DB_DATABASE để Laravel dùng database/database.sqlite. Bỏ DB_URL nếu đang kế thừa từ shell. Với MariaDB tạo schema rỗng bằng CREATE DATABASE larashop_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci rồi đặt DB_CONNECTION=mysql, DB_HOST=127.0.0.1, DB_PORT, DB_DATABASE và tài khoản cục bộ chỉ có quyền trên schema đó. Xem php artisan config:clear và php artisan db:show để kiểm tra đích trước khi ghi.

    php artisan migrate
    php artisan db:seed --class=MenswearCatalogSeeder
    php artisan shop:create-owner maker@example.test
    php artisan shop:create-owner reviewer@example.test
    php artisan shop:create-admin admin@example.test
    php artisan serve --host=127.0.0.1 --port=8000

Nhập mật khẩu riêng tại dấu nhắc. Đăng ký khách tại /dang-ky. Chạy php artisan schedule:work ở terminal khác để quét hết hạn mỗi phút. Dùng php artisan queue:work nếu có công việc nền. Webhook hoàn tất đồng bộ. Không seed trên hệ thống đang phục vụ.

## Xác minh
Đọc [hướng dẫn thử](docs/TRACEABILITY.md) trước khi chạy PHPUnit. Mặc định SePay tắt và COD còn hoạt động. QR mô phỏng chỉ chứa chuỗi thử. Chưa có bằng chứng nhận tiền ngân hàng thật. Chỉ dữ liệu lịch sử còn nhắc VNPay.
