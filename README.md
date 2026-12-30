# LARASHOP

Cửa hàng thời trang tiếng Việt và trang quản trị. Dùng Laravel 12, PHP 8.2 trở lên, MySQL/MariaDB, Eloquent, Blade, Bootstrap 5, Font Awesome 6, Chart.js và Vite. Giá lưu theo VND nguyên. Mốc ngày giờ của ứng dụng dùng `Asia/Ho_Chi_Minh`.

## Cài trên Windows 11 với XAMPP

1. Giải nén thư mục `larashop` vào `C:\xampp\htdocs`. Cài Composer 2, Git và Node.js 22 LTS (từ 22.12). Trong trình cài Composer, chọn `C:\xampp\php\php.exe`.
2. Trong **XAMPP Control Panel**, bật MySQL. Bật Apache nếu dùng phpMyAdmin tại `http://localhost/phpmyadmin`. Tạo cơ sở dữ liệu bằng tab **SQL**.

   ```sql
   CREATE DATABASE larashop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Trong **PowerShell**, chạy các lệnh sau. Nếu PowerShell chặn `npm.ps1`, giữ lệnh `npm.cmd` như bên dưới.

   ```powershell
   cd C:\xampp\htdocs\larashop
   $env:Path = "C:\xampp\php;$env:Path"
   php -v
   php --ini
   composer --version
   node -v
   Copy-Item .env.example .env
   composer install
   php artisan key:generate
   ```

4. Mở `.env`. Đặt `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=larashop`, rồi điền tài khoản MySQL của máy. `.env.example` dùng thiết lập XAMPP local thường gặp là `root` và mật khẩu trống. Nếu MySQL dùng cổng khác, sửa `DB_PORT`.

   ```powershell
   php artisan migrate --seed
   npm.cmd ci
   npm.cmd run build
   php artisan serve
   ```

5. Mở [cửa hàng](http://127.0.0.1:8000) hoặc [quản trị](http://127.0.0.1:8000/admin). Khi sửa CSS/JS, chạy `npm.cmd run dev` trong cửa sổ PowerShell thứ hai. Nếu đổi cổng Artisan, cập nhật `APP_URL` và chạy `php artisan config:clear`.

| Tài khoản local | Email | Mật khẩu |
| --- | --- | --- |
| Quản trị | `admin@larashop.test` | `Larashop@2026` |
| Khách hàng | `customer@larashop.test` | `Larashop@2026` |

Seeders tạo 4 danh mục cha, 5 sản phẩm, 3 mã giảm giá, 3 banner, 3 bài viết, 3 trang tĩnh và 3 đơn mẫu. Để kiểm tra biến thể, mở **Áo sơ mi Oxford trắng**. Trắng/M và Trắng/L có giá khác nhau, Xanh nhạt/L hết hàng, Xanh nhạt/M không có tổ hợp. **Balo da màu Cognac** là sản phẩm đơn. Đơn dưới 500.000 ₫ có phí mặc định 30.000 ₫, tính theo tạm tính trước voucher. Điều chỉnh bằng `SHOP_SHIPPING` và `SHOP_FREE_SHIPPING`.

PHP cần Ctype, cURL, DOM, Fileinfo, Filter, Hash, Mbstring, OpenSSL, PCRE, PDO, Session, Tokenizer và XML. Bật `pdo_mysql` để chạy MySQL/MariaDB, `pdo_sqlite` nếu chạy bộ kiểm thử SQLite. Zip giúp Composer giải nén nhanh hơn. Kiểm tra `php -m`, chỉnh đúng tệp từ `php --ini` và khởi động lại Apache sau khi sửa PHP của XAMPP. Cấu hình PHP và máy chủ nhận tối đa sáu tệp ảnh sản phẩm, mỗi tệp 2 MB, ví dụ `upload_max_filesize=2M`, `post_max_size=16M` và Apache/Nginx cho phép request 16 MB.

## Kiểm tra email SMTP với Mailpit

Tải bản Windows từ [Mailpit](https://github.com/axllent/mailpit/releases), giải nén, mở PowerShell tại thư mục chứa chương trình và chạy `.\mailpit.exe`. Giữ chương trình chạy khi kiểm tra.

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS=shop@larashop.test
MAIL_FROM_NAME=LARASHOP
```

Chạy `php artisan config:clear`, mở trang **Quên mật khẩu** và nhập `customer@larashop.test`. Mở [hộp thư Mailpit](http://127.0.0.1:8025), nhấn liên kết và đặt mật khẩu mới. Khi triển khai, dùng máy chủ SMTP và địa chỉ gửi đã được xác thực, với tham số TLS và thông tin đăng nhập do nhà cung cấp cấp.

## VNPay Sandbox

Đăng ký thông tin merchant Sandbox. Điền `VNPAY_TMN_CODE` và `VNPAY_HASH_SECRET` vào `.env`. Giữ `VNPAY_URL` của Sandbox khi thử nghiệm.

| URL | Cài đặt tại |
| --- | --- |
| `https://ten-mien/payments/vnpay/return` | `VNPAY_RETURN_URL` hoặc suy ra theo URL ứng dụng |
| `https://ten-mien/payments/vnpay/ipn` | Đăng ký địa chỉ IPN với VNPay |

Dùng tên miền HTTPS mà máy chủ VNPay truy cập được để nhận IPN. Máy Windows tại `127.0.0.1` có thể mô phỏng callback bằng Postman. IPN xác minh HMAC SHA-512, mã merchant, mã đơn và số tiền trước khi ghi nhận. Đơn giữ hàng 15 phút. Return URL đọc kết quả, còn IPN cập nhật thanh toán. Callback lặp trả 02. IPN thành công đến sau khi giữ hàng hết hạn được lưu để admin đối soát. Giao dịch đến muộn hoặc thanh toán bổ sung cần đối soát và hoàn tiền bên VNPay theo hợp đồng merchant.

Chạy scheduler liên tục để hoàn tồn và giải phóng lượt voucher cho đơn quá hạn.

```powershell
php artisan schedule:work
```

Tác vụ có thể chạy thủ công qua `php artisan shop:expire-orders`. Trên Hosting/VPS, dùng cron hằng phút.

### Postman

Import `tools/LARASHOP.postman_collection.json`. Collection có yêu cầu Dashboard, Gemini, Return, IPN chữ ký sai và IPN đã ký. Với Dashboard và Gemini, dùng cookie của phiên local. Với Gemini, thêm giá trị từ thẻ HTML `meta[name="csrf-token"]` vào biến `csrf_token` cùng phiên.

Để tạo fixture kiểm tra IPN, chỉ dùng cơ sở dữ liệu phát triển. Đặt mã merchant và khóa **riêng để thử fixture local**, chẳng hạn `LOCALDEV` và chuỗi tự đặt. Tạo một đơn VNPay qua giao diện rồi dừng ở bước chuyển hướng. Chạy `php artisan tinker` và thay mã đơn bên dưới.

```php
$order = App\Models\Order::where('code', 'MA_DON_LOCAL')->firstOrFail();
$query = [
    'vnp_TmnCode' => config('shop.vnpay.terminal'),
    'vnp_TxnRef' => $order->code,
    'vnp_Amount' => (string) ($order->total * 100),
    'vnp_ResponseCode' => '00',
    'vnp_TransactionStatus' => '00',
    'vnp_TransactionNo' => (string) now()->format('YmdHis'),
];
$query['vnp_SecureHash'] = app(App\Services\Vnpay::class)->sign($query);
http_build_query($query);
```

Sao chép chuỗi truy vấn vào biến collection `signed_query`. Gọi Return để đọc kết quả đang chờ. Gọi IPN đã ký hai lần liên tiếp và đối chiếu 00 rồi 02. Đổi chữ ký thành giá trị sai để kiểm tra 97. Để thử sai số tiền, thay `vnp_Amount` rồi ký lại và kiểm tra 04.

Tài liệu [VNPay PAY 2.1.0](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html).

## Gemini

Tạo API key từ [Google AI Studio](https://aistudio.google.com/apikey), đưa vào `GEMINI_API_KEY` hoặc **Quản trị → Cấu hình**. Khóa cấu hình bởi admin được mã hóa bằng `APP_KEY` và ưu tiên hơn khóa môi trường. Đặt `GEMINI_MODEL` thành model hỗ trợ `generateContent` mà tài khoản của bạn có quyền dùng. Mặc định `gemini-2.5-flash`. Trợ lý gửi danh mục tối đa 40 sản phẩm có tồn và lấy tên, giá, ảnh và URL trên máy chủ cho các thẻ gợi ý. Khi thiếu khóa hoặc API gặp lỗi, cửa hàng hiển thị đường dẫn tìm sản phẩm.

Tài liệu [Gemini generateContent](https://ai.google.dev/api/generate-content).

## Quản trị và dữ liệu

- SKU dùng chung một bảng cho sản phẩm đơn và biến thể. Ở biểu mẫu sản phẩm biến thể, nhập thuộc tính dạng `Màu=Trắng; Kích cỡ=M` trên từng dòng SKU. Giao diện mua hàng lấy các nhóm và giá trị từ các SKU đang bán. Sản phẩm đơn dùng một SKU. Ưu tiên tắt SKU đã có lịch sử đặt hàng.
- Ảnh sản phẩm là Base64 trong MySQL, kèm MIME và vị trí. Ảnh có thứ tự thấp nhất làm ảnh đại diện. Ảnh bài viết và banner có thể tải lên `public/content-media` hoặc dùng URL HTTPS.
- Đơn đã thu tiền giữ trạng thái thanh toán và cần quy trình hoàn tiền bên ngoài nếu phải xử lý hủy. Đơn chưa thu có thể hủy khi còn chờ duyệt hoặc đang xử lý. COD phải được xác nhận đã thu tiền trước khi hoàn thành.
- Quản trị lưu trang tĩnh và bài viết qua bộ lọc HTML. Cấu hình Google Maps hỗ trợ liên kết HTTPS. Để nhúng bản đồ ở trang Liên hệ, dán URL `https://www.google.com/maps/embed?...` lấy từ chức năng chia sẻ nhúng.
- Tinker có thể kiểm tra dữ liệu bằng `App\Models\Product::with('skus')->first()` hoặc `App\Models\Order::latest()->first()?->items`.

## Kiểm thử và Git

```powershell
composer install
npm.cmd ci
npm.cmd run build
php artisan test
php vendor/bin/pint --test
```

Mặc định PHPUnit chạy SQLite trong bộ nhớ. Để chạy qua MySQL/MariaDB, tạo database **riêng** `larashop_test`. Thiết lập `DB_HOST`, `DB_PORT`, `DB_USERNAME` và `DB_PASSWORD` bằng biến môi trường nếu khác `.env`, rồi chạy.

```powershell
$env:DB_CONNECTION = "mysql"
$env:DB_DATABASE = "larashop_test"
php artisan test
Remove-Item Env:DB_CONNECTION, Env:DB_DATABASE
```

**RefreshDatabase chạy lại migrations trên database kiểm thử.** Dùng database trống dành riêng cho PHPUnit. Hai lockfile nằm trong mã nguồn. Để bắt đầu repository riêng từ bản giải nén, chạy `git init`, `git add .` và `git commit -m "Khởi tạo LARASHOP"`. Khi đưa lên Git, giữ `.env`, thông tin xác thực, `vendor` và `node_modules` ngoài repository.

## Shared hosting hoặc VPS

1. Chuẩn bị PHP 8.2+, các extension kể trên, MySQL hoặc MariaDB, HTTPS, SMTP và cron. Tạo người dùng database riêng cho ứng dụng.
2. Trỏ document root vào `larashop/public`. Bật Apache rewrite và `AllowOverride` phù hợp với `public/.htaccess`, hoặc cấu hình Nginx `try_files $uri $uri/ /index.php?$query_string`. Với XAMPP dùng Apache, có thể tạo virtual host với `DocumentRoot "C:/xampp/htdocs/larashop/public"` và `Require all granted` trong khối `Directory` tương ứng.
3. Chạy `composer install --no-dev --optimize-autoloader`. Tạo bản build frontend bằng `npm ci && npm run build`. Nếu build trên máy phát triển, tải thư mục `public/build` cùng manifest lên host.
4. Tạo `.env` trên host, đặt `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://ten-mien`, `SESSION_SECURE_COOKIE=true` và điền database, SMTP, VNPay, Gemini. Tạo `APP_KEY` khi cài lần đầu bằng `php artisan key:generate`. Khi cập nhật dự án, giữ khóa cũ để tiếp tục giải mã dữ liệu.
5. Cho tiến trình web quyền ghi `storage/`, `bootstrap/cache/` và tạo thư mục ghi được `public/content-media/` nếu tải ảnh banner/bài viết. Thiết lập máy chủ phục vụ thư mục ảnh tĩnh không thực thi PHP.
6. Chạy `php artisan migrate --force`, `php artisan shop:create-admin admin@ten-mien` và `php artisan optimize`. Tài khoản và dữ liệu mẫu chỉ được seed trong `local` hoặc `testing`. Thêm danh mục, hàng hóa, nội dung và cấu hình cửa hàng từ trang admin.
7. Thay đường dẫn của host vào cron bên dưới.

   ```cron
   * * * * * cd /duong-dan/larashop && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
   ```

Tài liệu [triển khai Laravel 12](https://laravel.com/docs/12.x/deployment).

## Kết quả nghiệm thu

- PHP 8.2.32 và PHPUnit 11.5.58. Cả SQLite trong bộ nhớ và MariaDB 11.8.9 đều đạt 14 bài kiểm thử với 152 lượt kiểm tra.
- Chromium đã kiểm tra thay đổi SKU, giá và tồn kho khi chọn màu/cỡ, thêm vào giỏ qua Fetch, gộp giỏ khi đăng nhập, đặt COD, đổi mật khẩu qua thư gửi vào Mailpit, cập nhật dashboard qua Fetch/Chart.js và mở bộ lọc ở chiều rộng 390 px.
- VNPay được kiểm tra bằng callback local có chữ ký cho các trường hợp sai chữ ký, sai số tiền, gửi lặp và đến muộn. Gemini được kiểm tra với phản hồi mô phỏng và lúc thiếu API key. Luồng VNPay Sandbox và Gemini với thông tin xác thực thật cần cấu hình của người triển khai.
- Vite đã build thành công. Pint và `php artisan optimize` đã chạy thành công. Cài đặt trên Windows/XAMPP và xuất bản lên hosting cần được thực hiện trên máy đích.

## Triển khai bằng Docker

Yêu cầu Docker Engine và Docker Compose. Ba dịch vụ gồm DB MariaDB 10.11, web PHP 8.3 + Apache và scheduler xử lý đơn chờ thanh toán hết hạn. Bản đang chạy trên VPS và kết quả kiểm thử mới nhất được ghi trong [kịch bản demo](docs/evidence/KICH-BAN-DEMO.md) và [báo cáo triển khai](docs/evidence/05-deploy-report.md).

Sao chép `docker.env.example` thành `.env.docker` (`Copy-Item docker.env.example .env.docker` trên PowerShell). Khi tạo database mới, đặt hai mật khẩu riêng cho `LS_DB_PASSWORD` và `LS_DB_ROOT_PASSWORD`. Với database đã có dữ liệu, dùng đúng thông tin hiện tại. Tiếp theo, kiểm tra cấu hình và khởi động các container.

```bash
docker compose --env-file .env.docker config --quiet
docker compose --env-file .env.docker up -d --build --wait
docker compose --env-file .env.docker ps
curl --fail http://127.0.0.1:8080/up
```

Mở http://localhost:8080 (cửa hàng) và http://localhost:8080/admin. Tài khoản demo giống bảng ở trên (chỉ có khi `LS_APP_ENV=local` và `LS_RUN_SEED=true`).

Khi chạy sau reverse proxy, đặt `LS_HTTP_BIND` thành địa chỉ nội bộ mà proxy truy cập được và đặt `LS_TRUSTED_PROXIES` theo địa chỉ nguồn mà Laravel nhận từ proxy. Bản demo trên VPS dùng [LARASHOP qua HTTPS](https://larashop.180-93-193-27.sslip.io/).

Lệnh thường dùng:

```bash
docker compose --env-file .env.docker logs -f app
docker compose --env-file .env.docker exec app php artisan migrate:status
docker compose --env-file .env.docker exec app php artisan shop:expire-orders
docker compose --env-file .env.docker down
```

**Production:** đặt `LS_APP_ENV=production`, `LS_RUN_SEED=false`, mật khẩu DB riêng, `LS_APP_KEY` cố định (tạo bằng `php artisan key:generate --show`), `LS_APP_URL` là URL HTTPS thật, `LS_SESSION_SECURE_COOKIE=true` và `LS_TRUSTED_PROXIES` là IP/dải IP của reverse proxy (Nginx, Cloudflare Tunnel...). Tạo admin bằng `docker compose --env-file .env.docker exec app php artisan shop:create-admin email@domain`. Giữ `.env` và `.env.docker` ở máy chạy ứng dụng.

### Chuyển khoản sau khi đặt hàng hoặc khi QR lỗi

Điền ngân hàng, số tài khoản và tên chủ tài khoản vào `LS_BANK_NAME`, `LS_BANK_ACCOUNT` và `LS_BANK_HOLDER` trong `.env.docker`. Với cài đặt Laravel ngoài Docker, dùng các biến tương ứng `SHOP_BANK_NAME`, `SHOP_BANK_ACCOUNT` và `SHOP_BANK_HOLDER` trong `.env`. Chạy lại Compose sau khi cập nhật cấu hình.

1. Chọn **Chuyển khoản ngân hàng sau khi đặt hàng** lúc thanh toán. Nếu QR lỗi sau khi chọn VNPay, mở **Đơn hàng** và chọn **Chuyển sang chuyển khoản ngân hàng** khi đơn VNPay còn chờ xác nhận và còn hiệu lực. Hệ thống giữ nguyên mã của đơn đó và vẫn nhận IPN VNPay.
2. Trang chi tiết đơn hiển thị tên ngân hàng, số tài khoản, số tiền và mã đơn làm nội dung chuyển khoản. Đơn chưa nhận tiền giữ hàng tối đa 24 giờ. Đơn thanh toán một phần giữ hàng đến khi thu đủ, được miễn phần thiếu hoặc quản trị viên hủy đơn.
3. Sau khi đối chiếu số tiền và mã đơn trên sao kê, mở **Quản trị → Đơn hàng → Đối soát thanh toán**, chọn **Ghi nhận khoản tiền trên sao kê** rồi nhập số tiền thực nhận và mã giao dịch. Mỗi mã giao dịch chỉ ghi một lần cho tài khoản nhận. Khách và quản trị viên xem các giao dịch trong lịch sử đơn hàng.
4. Nếu thừa tiền, đơn có thể giao và quản trị viên ghi nhận hoàn phần thừa sau khi đã hoàn qua ngân hàng. Tiền ghi nhận sau khi đơn hết hạn chuyển sang **Cần đối soát** để hoàn lại, đơn vẫn ở trạng thái đã hủy.

VNPay cập nhật tự động qua IPN đã ký. Chuyển khoản vào tài khoản cửa hàng cần quản trị viên đối chiếu sao kê.

## Khách thanh toán thừa hoặc thiếu tiền

Hệ thống ghi mọi khoản tiền thực nhận vào bảng `payments` và tính lại trạng thái đơn từ sổ giao dịch (`App\Services\Reconciliation`). `orders.paid_amount` là số tiền ròng đã nhận (đã trừ hoàn tiền). Đơn có thêm 3 trạng thái thanh toán: **Thanh toán thiếu** (`partial`), **Thanh toán thừa** (`overpaid`) và **Đã hoàn tiền** (`refunded`).

| Tình huống | Hệ thống tự làm | Admin làm gì (trang chi tiết đơn → "Đối soát thanh toán") |
| --- | --- | --- |
| VNPay báo thành công nhưng tiền **thấp hơn** tổng đơn | Ghi giao dịch `underpaid`, giữ hàng và voucher, chặn giao, trả IPN `04` lần đầu rồi `02` khi VNPay gọi lại | Xác nhận đã đối chiếu giao dịch. Thu thêm phần còn thiếu, miễn nếu trong giới hạn `SHOP_MAX_WAIVE` hoặc hủy đơn và hoàn tiền |
| VNPay báo thành công nhưng tiền **cao hơn** tổng đơn | Ghi giao dịch `overpaid`, hiển thị số tiền thừa, chặn giao hàng cho đến khi đối soát | Xác nhận đã đối chiếu giao dịch. Hoàn phần thừa qua kênh thanh toán rồi ghi nhận hoàn tiền |
| Khách thanh toán **hai lần** cho một đơn | Giao dịch thứ hai ghi `duplicate_success`, đơn → *Thanh toán thừa* | Hoàn giao dịch trùng như trên |
| Tiền về **sau khi đơn đã hết hạn/hủy** | Ghi `late`, đơn → *Cần đối soát* | Hoàn toàn bộ số đã nhận |
| COD: shipper thu thiếu/đủ | Dùng **Ghi nhận thu tiền** với số tiền thực nhận; có thể ghi nhiều lần đến khi đủ | Đủ tiền thì đơn tự chuyển *Đã thanh toán* |
| Hủy đơn đang *thiếu tiền* | Giải phóng tồn kho và voucher, đơn → *Cần đối soát* | Hoàn số tiền đã nhận → *Đã hoàn tiền* |

Ghi chú vận hành:

- Hệ thống **không tự chuyển tiền hoàn**. Admin hoàn qua cổng merchant VNPay hoặc chuyển khoản, rồi bấm ghi nhận kèm mã giao dịch để đối soát. Mỗi bút toán lưu người thao tác, ghi chú và thời điểm.
- Đơn *Thanh toán thừa* và *Đã thanh toán* không hủy trực tiếp được; phải hoàn tiền trước. Đơn *Thanh toán thiếu* không thể hoàn thành/giao cho đến khi đủ tiền hoặc được miễn.
- Khách thấy cảnh báo số tiền thiếu/thừa ngay ở trang chi tiết đơn và trang kết quả VNPay.
- Chạy `php artisan test --filter=ReconciliationTest` trên cơ sở dữ liệu kiểm thử để trình bày các tình huống đối soát.

## Bảo mật

- Header bảo mật (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS khi dùng HTTPS) do `App\Http\Middleware\SecurityHeaders` thêm.
- Chạy sau reverse proxy cần đặt `TRUSTED_PROXIES`; mặc định chỉ tin `127.0.0.1` và `::1`.
- Xem [báo cáo rà soát bảo mật](docs/evidence/04-security-report.md) để tra số liệu, phạm vi quét và các phát hiện còn mở.

## Chatbot AI tư vấn (nút chat góc phải dưới)

Nút chat mở panel "Trợ lý mua sắm" dùng Gemini để gợi ý sản phẩm còn hàng từ danh mục thật của shop (chỉ trả về sản phẩm có trong database; giá và link lấy từ hệ thống, không do AI tự sinh). Chưa có API key thì panel báo "Trợ lý hiện chưa khả dụng".

Bật chatbot, chọn một trong hai cách:

1. **Trong Admin:** Admin → Cấu hình → ô *Gemini API Key* → Lưu (key được mã hóa trong database).
2. **Bằng biến môi trường:** đặt `LS_GEMINI_API_KEY` trong `.env.docker` rồi `docker compose --env-file .env.docker up -d`.

Lấy key tại https://aistudio.google.com/apikey. Model mặc định là `gemini-3.5-flash-lite` với `thinkingLevel=minimal`. Model `gemini-2.5-flash` cũ đã bị Google ngừng cấp cho key mới nên không còn là mặc định. Nếu đổi sang `gemini-3.8-flash`, đặt `LS_GEMINI_THINKING_LEVEL=low` vì model này không hỗ trợ mức `minimal`. Tên model và chính sách của Google thay đổi thường xuyên; xem https://ai.google.dev/gemini-api/docs/deprecations.
