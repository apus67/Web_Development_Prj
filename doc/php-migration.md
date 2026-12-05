# Chuyển đổi PHP MVC

## Kiến trúc

Trình duyệt HTML/CSS → jQuery AJAX → public/index.php → ApiController → Services/Models → PDO → MariaDB/MySQL.

- View: HTML render phía PHP, giao diện responsive và JavaScript tĩnh.
- Controller: định tuyến, xác thực, phân quyền, CSRF, JSON response.
- Model: truy vấn dữ liệu người dùng và báo cáo, lọc theo quyền.
- Service: transaction cho nghiệp vụ nhiều bước, Cloudinary và thống kê.
- Session cookie HttpOnly/SameSite, truy vấn prepared statements, password bcrypt, khóa dòng khi thay đổi trạng thái.
- Database dùng utf8mb4 và múi giờ +07:00. MySQL/MariaDB InnoDB giữ khóa ngoại và lịch sử.

## Đối chiếu chức năng

| Chức năng gốc | Bản PHP |
|---|---|
| Đăng ký sinh viên, đăng nhập, phân quyền | Có; session thay JWT |
| Báo cáo / hủy báo cáo của chính sinh viên | Có |
| Chọn tòa / tầng / phòng, danh mục, mức độ, thời điểm | Có; 113 phòng từ catalog cũ |
| Duyệt / từ chối; sửa danh mục và mức độ khi duyệt | Có |
| Phân công / phân công lại, hạn xử lý, khối lượng KTV | Có |
| Tiếp nhận, ghi chú tiến độ, kết quả và ảnh nghiệm thu | Có |
| Lịch sử báo cáo và sự cố | Có; hợp nhất vào bảng histories |
| Quản lý sinh viên, kỹ thuật viên, phòng ban, danh mục | Có; khóa/mở và chỉ xóa khi không có tham chiếu |
| Thống kê 7/30/90 ngày/toàn kỳ, phạm vi đã duyệt | Có; xu hướng, tòa, danh mục, mức độ, top phòng |
| Upload/list/delete ảnh tạm Cloudinary | Có; chỉ chủ ảnh và ảnh chưa được gắn |
| AI, embedding, xác nhận cùng gặp, gom nhóm tương tự | Loại bỏ theo yêu cầu |

Source cũ chưa triển khai xác minh email, thông báo tự động, SLA tự động hay đóng/mở lại sự cố. Bản PHP không tự bổ sung các tính năng chỉ được đề cập trong README cũ.

## Dữ liệu

Database mới `uit_fixed_php` không ghi đè database cũ. Đã nhập catalog phòng và danh mục, tạo ba tài khoản demo. Báo cáo `[DEMO]` được tạo bằng kiểm thử trình duyệt, có đầy đủ lịch sử và ảnh logo dùng thử trên Cloudinary.

Chưa chuyển các báo cáo/tài khoản từ PostgreSQL cũ: chưa có nguồn PostgreSQL đang chạy hoặc bản export được cung cấp. Source và file dữ liệu cũ được lưu trong legacy để có thể bổ sung import sau.

## Kiểm thử

- `php tests/workflow.php`: database thử nghiệm tách biệt, tự dọn sau khi chạy; cần quyền DB_SETUP_USER tạo/xóa database thử nghiệm.
- `php tests/http.php`: kiểm thử HTTP/CSRF/phân quyền/CRUD trên localhost bằng tài khoản demo; dữ liệu CRUD thử nghiệm được xóa sau khi thành công.
- Browser: đăng nhập 3 vai trò; tạo → duyệt → phân công → tiếp nhận → ghi tiến độ → tải ảnh Cloudinary → hoàn tất.

Kết quả kiểm chứng ngày 04/12/2026: 31 kiểm tra nghiệp vụ + 29 kiểm tra HTTP đều đạt. Browser xác nhận luồng thật và ảnh Cloudinary; layout desktop 1440px và mobile 390px đã kiểm tra, không tràn ngang trên mobile. CRUD phòng ban đã xác nhận lưu bằng jQuery AJAX.

Không có bước npm build. Apache phục vụ PHP và assets trực tiếp. Khi sửa source trong workspace, bản tại localhost nhận thay đổi qua junction public.
