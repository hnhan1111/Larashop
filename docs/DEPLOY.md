# Larashop · Triển khai và khôi phục trên VPS dùng chung

## Phạm vi

Chỉ dự án Compose larashop tại /srv/larashop. Không tác động Caddy, IoT, SSH, firewall, các dự án khác hoặc Docker toàn máy. Dừng và hỏi chủ VPS khi phát hiện xung đột, thiếu quyền hoặc cần thay đổi tài nguyên dùng chung. Không chỉnh dữ liệu thật để trình diễn. Gói chạy thử dùng VNPay sandbox, COD và chuyển khoản theo cấu hình hiện có. Mã SePay được giữ, chế độ live cần phê duyệt riêng.

## Trước khi thay đổi

1. Xác nhận host key SSH qua kênh tin cậy và quyền quản lý. Không dùng mật khẩu từ ảnh. Kết nối bằng khóa đã cấp. Không đặt secret lên dòng lệnh, Git, ảnh hoặc bản ghi.
2. Chỉ đọc kết quả docker compose ls, docker ps, docker network ls, docker volume ls, ss -lnt, df -h và free -m. Đối chiếu ID, thời điểm khởi động, tình trạng, mạng, mount và cổng của Larashop và IoT bằng docker inspect với định dạng giới hạn. Không xuất toàn bộ inspect hoặc Compose đã nội suy. So sánh HEAD HTTPS của trang IoT trước và sau, kể cả chuyển hướng cùng miền. Không đăng nhập, ghi dữ liệu hoặc điều khiển thiết bị IoT.
3. Xác minh DB là dịch vụ db của larashop, không publish cổng, mọi volume và mạng đúng dự án. Ghi nhận tuyến proxy Larashop hiện có và giữ nguyên địa chỉ bind. Xác nhận cổng không xung đột. Không sửa proxy chung. Bảo đảm còn đủ RAM và ổ đĩa kể cả trong lúc build và phục hồi thử. Nên build image ở môi trường riêng cùng kiến trúc.
4. Giữ .env.docker riêng ở thư mục app với quyền 600 hoặc 400. Giữ APP_KEY hiện có, kể cả khi được nạp từ volume. Kiểm tra cấu hình HTTPS, proxy tin cậy cụ thể, cookie Secure, APP_DEBUG false và RUN_SEED false. Không tự sửa cấu hình đang chạy. Sao lưu riêng source hiện tại, trạng thái Git nếu có, tệp môi trường, volume storage và media, dump MariaDB. Kiểm chứng SHA-256 và khôi phục dump trên DB tạm cô lập. Không ghi đè bản sao cũ.
5. Kiểm tra lịch sử migration. Bản này thêm bank_events để nhận webhook. Đối chiếu schema đích với các migration chưa áp dụng, dừng nếu có thay đổi phá dữ liệu. Không dùng migrate:fresh hoặc rollback schema trên VPS.

## Đồng bộ

Gói release chứa COMMIT, source.tar.gz xuất từ git archive theo đúng SHA, và SHA256SUMS của cả hai. Đối chiếu SHA-256 với bản local qua kênh tin cậy. Chuyển vào thư mục mới /srv/larashop/releases/<SHA> với quyền riêng, không chép cấu hình hoặc vendor từ máy phát triển. Kiểm tra trước khi giải nén. Đặt biến RELEASE bằng đường dẫn tuyệt đối đến thư mục này và LARASHOP_SITE bằng origin HTTPS đã xác minh, không thêm dấu gạch cuối.

```bash
set -euo pipefail
umask 077
cd "$RELEASE"
sha256sum --check SHA256SUMS
export LARASHOP_COMMIT="$(cat COMMIT)"
[[ "$LARASHOP_COMMIT" =~ ^[0-9a-f]{40}$ ]]
mkdir app
tar -xzf source.tar.gz -C app
cd /srv/larashop/app
python3 "$RELEASE/app/scripts/check-release.py" "$RELEASE/app/docker-compose.yml" "$LARASHOP_SITE"
```

Build trên máy Docker riêng từ đúng thư mục app giải nén. Dùng docker build với nhãn org.opencontainers.image.revision bằng SHA đầy đủ và tag larashop:<SHA>. Xác minh hash sau khi chuyển image, nạp riêng tag ứng viên. Không khởi động project thứ hai trên VPS. Chỉ sau khi hoàn tất kiểm kê và sao lưu, chạy lệnh sau trong phiên đã đặt biến.

```bash
export LARASHOP_SITE
bash "$RELEASE/app/scripts/deploy.sh" "$RELEASE" "larashop:$LARASHOP_COMMIT"
```

Script kiểm tra tài nguyên, image, cấu hình và tạo thêm bản sao lưu có phục hồi thử. Chỉ cập nhật app và scheduler. Entrypoint chạy migration thông thường. Kiểm tra DB ID không đổi, health, scheduler, migration:status, hash image thực chạy, HTTPS /up và giao diện. Lặp kiểm tra IoT. Nếu dịch vụ dùng chung có dấu hiệu bị ảnh hưởng, dừng và rollback riêng Larashop. Ghi kết quả đã che thông tin nhạy cảm.

## Thanh toán và demo

- Đối chiếu tài khoản merchant với [tài liệu VNPay](https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html). Xác nhận đúng máy chủ sandbox. Không suy ra merchant hoạt động chỉ từ HTTP 200. LS_VNPAY_RETURN_URL trỏ tới /payments/vnpay/return trên origin HTTPS. Đăng ký /payments/vnpay/ipn trên cùng origin với merchant. Return chỉ hiển thị. Xác minh một IPN đúng ghi tiền một lần, lần lặp trả 02, sai chữ ký trả 97. Đối chiếu giao dịch sandbox và kho.
- Với SePay, thử fixture đã ký trên DB thử. Xác minh tài khoản nhận và hợp đồng [webhook](https://developer.sepay.vn/vi/sepay-webhooks/tich-hop-webhook) trước khi kết nối nhà cung cấp. Không dùng môi trường live để demo. Không chuyển tiền thật. Không gửi IPN tự ký tới website công khai để thay cho xác nhận sandbox.
- Kịch bản thuyết trình local gồm lọc Oxford, chọn biến thể, thêm giỏ, áp voucher, đặt COD rồi hủy và đối chiếu kho. Mở kết quả VNPay trước IPN, kiểm tra sau IPN và sau thông báo lặp. Với SePay mô phỏng, nhận thiếu 50.000 đồng, bổ sung 70.000 đồng, ghi nhận hoàn thừa 20.000 đồng bằng chứng từ thử. Xem bảng giao dịch và bộ lọc hoàn. Không dùng tài khoản demo trên hệ thống thật.

## Rollback riêng Larashop

Khi lỗi sau khi bắt đầu thay đổi, deploy.sh phục hồi tệp nguồn cũ đã lưu, Compose và image trước đó. Không tự phục hồi DB đè lên giao dịch mới. Nếu phải thực hiện thủ công, chọn đúng thư mục BACKUP có VERIFIED của lượt triển khai. Kiểm tra thay đổi sau backup trước khi áp dụng. Cấu hình riêng phải khớp bản gốc, không tạo APP_KEY mới.

```bash
set -euo pipefail
cd /srv/larashop/app
test -s "$BACKUP/VERIFIED"
(cd "$BACKUP" && sha256sum --check --status SHA256SUMS)
tar -xzf "$BACKUP/previous-source.tar.gz"
cp "$BACKUP/docker-compose.yml" docker-compose.yml
docker tag "$(cat "$BACKUP/previous-image")" larashop:latest
docker compose -p larashop --env-file .env.docker up -d --no-deps --no-build --pull never --wait --wait-timeout 120 app scheduler
curl -fsS --max-time 10 "$LARASHOP_SITE/up" -o /dev/null
```

Đối chiếu các tệp mới chỉ có ở release lỗi để tránh dùng nhầm khi build lại. Nếu cần phục hồi dữ liệu, dừng ghi riêng Larashop sau khi được phép, phục hồi dump và media vào vùng cô lập, so sánh số bản ghi, đối soát phần phát sinh và xin xác nhận trước khi chuyển nguồn dữ liệu. Kiểm tra lại IoT và Larashop. Không dọn dẹp tài nguyên toàn máy.
