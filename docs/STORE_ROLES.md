# Phân quyền và tồn kho — LaraShop Menswear

## Vai trò
| Hành động | Khách hàng | Chủ cửa hàng | Admin kỹ thuật |
|---|---|---|---|
| Xem danh mục, chọn SKU còn hàng, mua, xem đơn của mình | Có | Chỉ xem danh mục | Chỉ xem danh mục |
| Quản lý danh mục, sản phẩm, biến thể, tồn kho, banner, voucher | Không | Có | Có |
| Quản lý đơn, đối soát giao dịch, doanh thu | Không | Có | Có |
| Quản lý tài khoản, đổi role, khóa/mở tài khoản | Không | Không | Có |
| Cấu hình kỹ thuật và kiểm tra hệ thống | Không | Không | Có |

Quyền được kiểm tra server bằng Gate, middleware route và OrderPolicy; ẩn menu chỉ là UX. Đăng ký công khai luôn tạo customer. Chủ không có quyền tự đổi role. Admin cuối cùng còn hoạt động không được tự khóa hoặc hạ quyền. Trang hệ thống chỉ kiểm tra app/DB, cấu hình, số lượng SKU/đơn/tài khoản; chưa xác nhận kết nối cổng thanh toán hoặc lịch chạy trên VPS.

## Tồn kho
Laravel trả về danh sách SKU và stock. Blade vô hiệu hóa lựa chọn không còn hàng; JS lọc tổ hợp phụ thuộc các lựa chọn trước, cập nhật nút mua và không gửi sku_id nếu hết hàng. Khi admin/chủ đổi kho sau lúc khách mở trang, Cart::set chặn yêu cầu trực tiếp bằng 422 nếu vượt kho; Checkout::place tiếp tục khóa và kiểm tra tồn kho tươi trong giao dịch. Chủ/admin quản lý tồn kho từ màn sản phẩm; không đặt đơn bằng tài khoản staff.

Demo SQLite riêng: Rider XL hết, M/L còn; Havana hết toàn bộ. Tài khoản owner riêng được tạo bởi seeder local/testing. Khi triển khai thực tế dùng lệnh php artisan shop:create-owner EMAIL, nhập mật khẩu riêng qua terminal, không chạy demo seeder trên VPS.

Kiểm thử: StoreRolesStockTest (4 ca) xác minh hết hàng, cố tình POST SKU hết, customer/owner/admin, owner bị 403 ở trang kỹ thuật và tài khoản, đăng ký không tự cấp role. Kiểm tra trình duyệt thực trên preview tại localhost:8792. Không thay đổi VPS.
