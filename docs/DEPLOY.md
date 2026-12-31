# Phát hành trên VPS LaraShop

Đích duy nhất 180.93.154.246, HTTPS https://larashop.180-93-154-246.sslip.io/. Giữ nguyên Caddy, Docker Compose dự án larashop, MariaDB, media, hostname, TLS, mạng và volume. Không merge tự động. Cần duyệt trước khi thao tác ghi.

1. Xác minh hostname, nhãn revision và image của app/scheduler, thư mục làm việc từ nhãn Compose, df -h, free -m, DB healthy và /up. Chỉ dùng scripts/deploy.sh khi khớp đường dẫn /srv/larashop/app và bố cục releases. So sánh candidate bằng scripts/check-release.py. Không in Compose đã nội suy.
2. Tạm dừng nhận ghi và lịch của riêng LaraShop trong cửa sổ bảo trì. Tạo bản sao theo HANDOVER.md. Đối chiếu lại SHA Git và kiểm tra migration trước khi chạy. Thử schema mới trên bản khôi phục độc lập.
3. Build image từ git archive đúng SHA kèm nhãn org.opencontainers.image.revision. Dockerfile cài Composer và build Vite. Giữ khóa ứng dụng cũ. Đặt production, APP_DEBUG=false, RUN_SEED=false, cookie HTTPS, đúng IP proxy và LS_SEPAY_MODE=disabled. Loại cấu hình cổng cũ khỏi phạm vi container. Chuẩn bị đối chiếu các đơn cũ còn mở trước khi chuyển.
4. Khi đã được duyệt, chỉ thay app và scheduler. Entrypoint app thực hiện migrate --force rồi optimize, scheduler chạy schedule:work. Không seed, làm mới DB hay xóa volume. Kiểm tra migrate:status, schedule:list, /up, chứng chỉ, CSS, đăng nhập, catalog, giỏ, phân quyền, log đã che dữ liệu và tổng bản ghi. Không đặt đơn trên máy thật. Theo dõi định kỳ. Hệ thống hiện không cần queue riêng cho webhook.
5. Nếu website lỗi 500, kiểm tra cấu hình cache, quyền storage, driver PHP và kết nối DB. Nếu thiếu manifest chạy lại npm ci và npm run build ở bản build. Nếu lịch trễ kiểm tra múi giờ, khóa lịch và duy nhất một scheduler. Thực hiện rollback theo HANDOVER.md khi cần.
