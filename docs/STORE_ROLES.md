# Quyền và đối soát

Khách đăng ký công khai luôn có vai trò customer. Vào /don-hang, mở đơn của mình. Mã thanh toán là LS và 14 ký tự chữ hoặc số. Chuyển đúng một mã, dùng phần thiếu hiển thị. Trạng thái tự cập nhật khi đang mở trang. Chờ hết hạn 24 giờ với đơn ngân hàng. Đơn trả thiếu vẫn có hạn.

Chủ shop (owner) vào /admin/orders để lọc trạng thái. /admin/transactions tổng hợp số thu, hoàn, miễn và phân biệt các giao dịch cũ. /admin/bank cho tìm mã tham chiếu. Chọn Chưa ghép, kiểm tra sao kê, chọn mã, xem trước số dư rồi xác nhận và ghi lý do. Nếu phiên bản đơn thay đổi, mở lại trang trước khi xử lý. Chỉ đảo bút toán ghép tay khi đơn còn pending, trong hạn, chưa miễn hoặc lập phiếu. Bút toán reversed và nhật ký được giữ. Ghép lại từ hộp thư. Không tiếp tục sửa tự động khi đã giao hoặc đã có ràng buộc về hoàn.

Lập phiếu trên đơn thừa, đơn đã hủy có tiền hoặc khoản đến muộn. Tại /admin/finance một owner khác duyệt hoặc từ chối. Khi đã có chứng từ thực hiện bên ngoài, người khác người duyệt ghi mã duy nhất, xác minh kết quả. Không trả tiền hai lần. Nếu số dư thay đổi trước khi duyệt, từ chối và lập lại. Đã duyệt chỉ ghi đúng số được duyệt, khoản phát sinh lập phiếu khác. Nhật ký lưu thời điểm, hành động, người và trạng thái trước sau.

Admin kỹ thuật xem /admin/system và quản lý cấu hình cùng tài khoản thông thường. Không được cấp quyền chủ shop qua biểu mẫu, duyệt phiếu hoặc xem danh sách tài chính. Tạo chủ shop bằng shop:create-owner trong terminal được ủy quyền.
