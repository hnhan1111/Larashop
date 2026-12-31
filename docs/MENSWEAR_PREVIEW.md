# LaraShop • bản thử nghiệm Menswear

Tham khảo giao diện của dự án PPManswear mà chủ đồ án cung cấp. Giữ thương hiệu LARASHOP và kiến trúc Laravel/Blade/Vite/MariaDB/SQLite; không sao chép backend Node/PostgreSQL. Giao diện khách hàng đen/trắng ngà/cam, banner ảnh toàn chiều rộng, lưới responsive, ảnh phối đồ, xem nhanh, danh sách yêu thích theo trình duyệt, 360° cho 7 mẫu, trạng thái đơn và giỏ hàng thật qua Laravel.

## Khởi động bản demo tách biệt
1. Sao chép .env.example thành .env; thiết lập APP_ENV=local, APP_URL=http://127.0.0.1:8792, DB_CONNECTION=sqlite và đặt DB_DATABASE trỏ file SQLite trống trong đúng bản thử nghiệm; tắt SePay và các khóa thanh toán/AI thật.
2. composer install, npm ci, php artisan key:generate, php artisan migrate --seed.
3. php artisan db:seed --class=MenswearDemoSeeder
4. npm run build
5. php artisan serve --host=127.0.0.1 --port=8792

Dữ liệu demo thêm tám sản phẩm, các biến thể màu/cỡ/giá/kho, ba chiến dịch. Chỉ seeder tùy chọn chạy local/testing SQLite. Không chạy trên dữ liệu thật/VPS. Ảnh sản phẩm/chiến dịch và sprite WebP được sử dụng lại từ dự án mẫu local theo yêu cầu, tài liệu PPManswear/docs/ASSETS.md và TURNTABLE.md ghi là ảnh tạo bằng ImageGen. Ảnh 360° có 40 khung 8 cột × 5 hàng, 8 góc tham chiếu và góc trung gian ước lượng; không phải quét 3D hoặc xác minh sản phẩm vật lý. Phông Anton, Inter đi kèm giấy phép OFL trong public/menswear/fonts.

Yêu thích lưu localStorage theo trình duyệt, không phải tài khoản đồng bộ server. Xem nhanh hiển thị giá tham khảo và mở trang sản phẩm thật để chọn SKU; giá, kho, đơn hàng, thanh toán được xác định theo backend LaraShop. Không thu tiền thật. Không triển khai VPS trong bước này.

Bổ sung phân quyền customer/owner/admin và kiểm soát chọn SKU hết hàng: xem [STORE_ROLES.md](STORE_ROLES.md).
