# AGENTS.md

## Mục đích và phạm vi

Hướng dẫn này áp dụng cho toàn bộ repository UIT FIXED. Khi thay đổi mã nguồn, đọc các file liên quan và giữ hành vi nghiệp vụ hiện có, trừ khi yêu cầu của người dùng thay đổi hành vi đó. Trao đổi với người dùng bằng tiếng Việt và mô tả chính xác những gì đã kiểm tra.

## Công nghệ hiện tại

- Backend PHP 8.2+ theo MVC thuần, dùng PDO với MySQL/MariaDB.
- Frontend HTML/PHP templates, CSS và JavaScript thuần với Fetch API.
- Cloudinary lưu ảnh. XAMPP cung cấp PHP, Apache và dịch vụ database.
- Composer khai báo yêu cầu môi trường nhưng ứng dụng có autoloader trong app/bootstrap.php.
- Phần web PHP không cần npm build, Docker hoặc framework frontend. Chức năng trùng lặp mới cần dịch vụ Node.js MiniLM trong ai/.
- public/assets/jquery.min.js còn trong repository nhưng giao diện hiện tại không tải thư viện này.
- Chủ dự án đã yêu cầu MiniLM cục bộ cho phát hiện trùng lặp. Xem doc/AI_DUPLICATE_DETECTION.md. Không tự mở rộng sang các tính năng AI khác.

## Bản đồ mã nguồn

| Khu vực | Trách nhiệm |
| --- | --- |
| public/index.php | Điểm vào web, session, CSRF token, routing trang và API, security headers |
| app/bootstrap.php | Nạp .env.php-local, timezone Việt Nam và autoload |
| app/Controllers/ApiController.php | Kiểm tra quyền, phương thức, CSRF và điều phối API |
| app/Models/User.php | Người dùng hiện tại và kiểm tra email/mật khẩu |
| app/Models/Report.php | Danh sách, lọc, phân trang và quyền xem chi tiết |
| app/Services/Workflow.php | Tạo, hủy, duyệt, phân công, tiếp nhận, tiến độ và hoàn tất |
| app/Services/Administration.php | Quản lý danh mục, phòng ban, sinh viên và kỹ thuật viên |
| app/Services/Statistics.php | Tổng hợp và phạm vi thống kê |
| app/Services/Cloudinary.php | Kiểm tra, tải và xóa ảnh tạm |
| app/Core/Database.php | PDO, prepared statements và giao dịch |
| app/Views/ | Màn hình đăng nhập/đăng ký và layout theo vai trò |
| public/assets/ | CSS, JavaScript, SVG và font cục bộ |
| database/ | schema.sql và danh mục phòng |
| scripts/ | Khởi tạo database và liên kết public với XAMPP |
| tests/ | Kiểm thử nghiệp vụ, HTTP, hồi quy và biểu đồ |
| doc/ | Tài liệu thiết kế và chuyển đổi công nghệ |

Nếu thấy legacy/ trên máy, đây là nguồn cũ và không phải đường chạy của ứng dụng hiện tại.

## Cách chạy

Thực hiện lệnh tại thư mục gốc repository. Các ví dụ dùng PowerShell và PHP XAMPP tại C:\xampp. Điều chỉnh đường dẫn theo máy thực tế, không đưa đường dẫn tuyệt đối của máy cá nhân vào mã dùng chung.

### Cài lần đầu

1. Kiểm tra PHP bằng C:\xampp\php\php.exe -v và -m. Cần PDO, pdo_mysql, mbstring, curl và fileinfo.
2. Nếu chưa có .env.php-local, sao chép từ .env.php-local.example rồi điền cấu hình riêng.
3. Bật MySQL/MariaDB và kiểm tra DB_HOST, DB_PORT.
4. Chạy C:\xampp\php\php.exe scripts/setup.php để tạo database, tài khoản ứng dụng và dữ liệu nền.
5. Chạy web bằng một trong các cách bên dưới.

setup.php không tự đổi mật khẩu user database hoặc tài khoản demo đã tồn tại. Không chạy lại setup hoặc import schema chỉ để thử sửa lỗi kết nối trên database có dữ liệu.

### PHP development server

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public
```

Mở http://127.0.0.1:8000/. MySQL vẫn cần chạy, giữ terminal mở.

### Apache của XAMPP

Bật Apache và MySQL. scripts/deploy-local.ps1 hiện dùng đích C:\xampp\htdocs\uit-fixed và URL cổng 8080. Kiểm tra cấu hình Apache và đích liên kết trước khi chạy.

```powershell
powershell -ExecutionPolicy Bypass -File scripts/deploy-local.ps1
```

Mở http://localhost:8080/uit-fixed/. Chỉ public/ là document root. Sau khi di chuyển thư mục dự án, kiểm tra lại junction vì liên kết có thể vẫn trỏ về vị trí cũ.

## Quy tắc nghiệp vụ cần giữ

### Vai trò và quyền

- STUDENT chỉ tạo và xem báo cáo của mình, được hủy khi báo cáo còn PENDING.
- ADMIN duyệt, từ chối, phân công, quản trị dữ liệu và xem thống kê.
- TECH_STAFF chỉ xem và thao tác sự cố hiện được giao cho mình. Không mở quyền xem toàn bộ phòng ban khi chỉ sửa giao diện.
- Đăng ký công khai chỉ tạo STUDENT với email @gm.uit.edu.vn.
- Mật khẩu ít nhất 8 ký tự, có chữ và số, tối đa 72 byte.
- Người dùng ngừng hoạt động không được truy cập chức năng cần đăng nhập.
- Kiểm tra quyền tại server cho cả API và chi tiết hồ sơ.

### Hai nhóm trạng thái

Báo cáo trong incident_reports có PENDING, APPROVED, REJECTED, CANCELLED và DUPLICATE. DUPLICATE là báo cáo được quản trị viên gắn vào một báo cáo đại diện qua thao tác duyệt nhóm.

Sự cố trong incidents có PENDING_ASSIGNMENT, ASSIGNED, IN_PROGRESS, RESOLVED, CLOSED.

- Duyệt báo cáo PENDING tạo một sự cố PENDING_ASSIGNMENT.
- Báo cáo gốc vẫn APPROVED khi sự cố đã RESOLVED.
- Hủy và từ chối chỉ áp dụng với PENDING, phải lưu lý do.
- Phân công hoặc phân công lại chỉ cho sự cố đang xử lý, chờ giao hoặc có cờ needs_review. Phân công lại đặt trạng thái ASSIGNED và kết thúc phân công cũ.
- Mỗi sự cố chỉ có một phân công hiện tại.
- Kỹ thuật viên và phòng ban được chọn phải đang hoạt động và khớp nhau.
- Kỹ thuật viên tiếp nhận từ ASSIGNED sang IN_PROGRESS, chỉ ghi tiến độ hoặc hoàn tất khi IN_PROGRESS.
- Hoàn tất phải có nội dung kết quả, lưu thời điểm, ảnh nếu có và lịch sử.
- Tuân thủ mục Xác nhận sau sửa chữa bên dưới.

### Tính nhất quán dữ liệu

- Giữ giao dịch và khóa bản ghi khi xử lý cạnh tranh trong Workflow/Administration.
- Xung đột trạng thái phải trả lỗi phù hợp, không ghi đè âm thầm.
- Giữ lịch sử phân công và chuyển trạng thái.
- Không đổi phòng ban cho kỹ thuật viên còn việc ASSIGNED hoặc IN_PROGRESS.
- Chỉ xóa dữ liệu đã ngừng hoạt động và không có ràng buộc lịch sử. Ưu tiên giữ bản ghi để bảo toàn liên kết.
- Việc khóa người dùng/phòng ban hiện không tự chuyển công việc. Không mô tả như đã có tự động điều phối.

### Ảnh và thống kê

- Ảnh JPG, PNG, WebP tối đa 5 MB mỗi ảnh.
- Báo cáo tối đa 3 ảnh, kết quả tối đa 5 ảnh. Ảnh là tùy chọn.
- Chỉ gắn ảnh tạm của chính người gửi, chưa được sử dụng. Không tái sử dụng ảnh đã gắn.
- Chỉ chủ sở hữu được xóa ảnh tạm chưa gắn.
- Thống kê dùng cùng khoảng ngày và phạm vi trạng thái cho tất cả thẻ, biểu đồ và liên kết danh sách.
- Khoảng ngày dựa trên ngày tạo báo cáo theo timezone Việt Nam.
- Đang xử lý gồm ASSIGNED và IN_PROGRESS, chưa gồm PENDING_ASSIGNMENT.
- Không giả định ba thẻ trạng thái cộng lại bằng Tổng báo cáo.
- Giữ dữ liệu lịch sử của danh mục hoặc vị trí đã ngừng hoạt động trong thống kê phù hợp.

## Quy tắc lập trình và giao diện

- Duy trì phân lớp MVC và services. Tránh thêm SQL vào Views hoặc logic nghiệp vụ vào JavaScript.
- Dùng prepared statements cho dữ liệu truy vấn, escape nội dung động bằng e() trong PHP hoặc esc() trong JavaScript.
- Giữ hợp đồng JSON thành công dạng {data: ...}, thất bại dạng {error: ...}.
- Giữ kiểm tra CSRF cho yêu cầu thay đổi dữ liệu và thông báo lỗi bằng tiếng Việt.
- Không đưa khóa bí mật hoặc script nội tuyến vào trang để vượt CSP.
- Dùng CSS variables trong :root của public/assets/style.css.
- Giao diện dùng nền #F8F9FA, bề mặt trắng, chữ #1F2937, màu nhấn #2563EB và Be Vietnam Pro cục bộ.
- Duy trì phong cách sáng, khoảng trắng thoáng, bo góc và bóng mềm. Không thêm nền cyber, gradient neon, glow hoặc glassmorphism.
- Giữ keyboard focus rõ ràng, nhãn input, menu di động và prefers-reduced-motion.
- Kiểm tra desktop và màn hình nhỏ. Danh sách báo cáo/quản trị cần nhãn trường khi chuyển thành thẻ.
- Giữ giấy phép public/assets/fonts/OFL.txt khi phân phối font.

## Kiểm thử theo phạm vi thay đổi

Lệnh mẫu dưới đây cần PHP XAMPP và database hoạt động. Chọn kiểm tra phù hợp, không tuyên bố đã kiểm thử nếu chưa chạy.

```powershell
C:\xampp\php\php.exe -l app/Services/Workflow.php
C:\xampp\php\php.exe tests/workflow.php
C:\xampp\php\php.exe tests/qa-regression.php
node --check public/assets/app.js
node --test tests/dashboard.test.cjs
```

- Thay đổi PHP cần lint các file PHP đã sửa.
- workflow.php và qa-regression.php tạo database nháp tên ngẫu nhiên, cần quyền tạo/xóa database từ DB_SETUP_USER. Kiểm tra cơ chế dọn trong script trước khi thay đổi bài test.
- Kiểm thử JavaScript bằng Node chỉ là công cụ phát triển, không tạo yêu cầu Node cho người chạy ứng dụng.
- tests/http.php cố định URL http://localhost:8080/uit-fixed/index.php, dùng tài khoản demo và có thao tác ghi vào database ứng dụng. Đọc script và kiểm tra môi trường trước khi chạy, không xem đây là test cô lập.
- tests/browser-fixture.php có thể tạo dữ liệu trong database ứng dụng. Chỉ dọn đúng dữ liệu fixture được đánh dấu, không reset database.
- Với thay đổi UI, kiểm tra cả ba vai trò, đăng nhập, điều hướng, modal, bộ lọc và màn hình khoảng 320/390 px cùng desktop.
- Với thay đổi Fetch/API, kiểm tra cả lỗi quyền, lỗi phiên, lỗi validation và mạng.
- Báo cáo rõ kiểm tra đã chạy, kết quả, kiểm tra chưa chạy và lý do.

## Dữ liệu riêng và Git

- .env.php-local chứa mật khẩu database và khóa Cloudinary. Không commit, log hoặc đưa giá trị thật vào tài liệu.
- Không đưa database dump, cookie phiên, dữ liệu cá nhân hoặc ảnh kiểm thử lên GitHub.
- Kiểm tra nội dung PDF/tài liệu trước khi đưa lên repository vì có thể chứa thông tin đăng nhập.
- Giữ thay đổi của người dùng. Không reset hoặc ghi đè file ngoài phạm vi công việc.
- Khi được yêu cầu push, kiểm tra remote và nhánh, đồng bộ thay đổi có liên quan, commit bằng thông điệp mô tả đúng nội dung và xác minh push thành công.
- Nếu người dùng yêu cầu commit riêng từng file, làm đúng yêu cầu đó. Các trường hợp khác nhóm commit theo thay đổi có ý nghĩa.
- Không chạy lại migration/setup hoặc thay đổi database đang dùng chỉ để phục vụ một chỉnh sửa tài liệu.


## Đối chiếu tài liệu và giới hạn hiện tại

- Đọc AGENTS.md trước khi sửa mã và đối chiếu file triển khai liên quan.
- Tài liệu nghiệp vụ UIT_FIXED_Mo_ta_nghiep_vu.pdf là tài liệu đối chiếu ngày 16/12/2026, có thể được cung cấp ngoài repository. Không coi việc thiếu PDF là điều kiện chặn công việc.
- Khi tài liệu khác mã nguồn, nêu rõ hành vi đang triển khai và phần khác biệt. Dùng yêu cầu mới của người dùng để quyết định thay đổi, không tự coi mọi hành vi hiện tại là yêu cầu bất biến.
- Xác minh giả định bằng mã nguồn. Không đưa nhãn đã xác minh vào những việc mới chỉ suy đoán.
- File cấu hình thật là .env.php-local, mẫu là .env.php-local.example. Không thay bằng .env hoặc .env.example trong hướng dẫn chạy.
- Các biến được dùng gồm DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD, DB_SETUP_USER, DB_SETUP_PASSWORD, DEMO_PASSWORD, CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY và CLOUDINARY_API_SECRET.
- Upload hiện dùng chữ ký tạo ở server, không yêu cầu upload preset. Múi giờ PHP được đặt trong bootstrap, kết nối DB dùng +07:00.
- Repository hiện không có bộ chạy PHPUnit hoặc cơ chế migration tự động tổng quát; tính năng trùng lặp có scripts/migrate-duplicates.php chạy bổ sung, có thể chạy lại. Không hướng dẫn vendor/bin/phpunit hay tuyên bố đã có migration khi chưa thêm và kiểm tra.

## Luồng tham chiếu và chuyển trạng thái

1. Sinh viên tạo báo cáo PENDING, gắn ảnh nếu có và ghi lịch sử.
2. Quản trị viên duyệt với danh mục hợp lệ và mức khẩn cấp được xác định. Báo cáo thành APPROVED và sự cố mới thành PENDING_ASSIGNMENT.
3. Quản trị viên giao kỹ thuật viên hợp lệ. Sự cố thành ASSIGNED.
4. Kỹ thuật viên được giao tiếp nhận. Sự cố thành IN_PROGRESS.
5. Kỹ thuật viên có thể thêm nhiều ghi chú, không đổi trạng thái.
6. Kỹ thuật viên lưu kết quả và ảnh tùy chọn. Sự cố thành RESOLVED.
7. Sinh viên và quản trị viên xem kết quả.

Nhánh báo cáo hợp lệ là PENDING → APPROVED, REJECTED, CANCELLED hoặc DUPLICATE. DUPLICATE chỉ được tạo qua thao tác duyệt đại diện và gộp nhóm có xác nhận. Chưa có thao tác tách nhóm hoặc mở lại báo cáo.

- Một báo cáo được duyệt có đúng một sự cố, được bảo vệ bởi UNIQUE trên incidents.report_id.
- Phân công lại từ ASSIGNED hoặc IN_PROGRESS quay về ASSIGNED, giữ các ghi chú đã có.
- Phân công hiện tại được nhận diện bằng is_current. Khi phân công lại, bản cũ có is_current=0 và is_active=0.
- Khi hoàn tất, phân công cuối có is_active=0 và ended_at nhưng vẫn giữ is_current=1. Nhờ vậy kỹ thuật viên phụ trách cuối vẫn xem được hồ sơ sau hoàn tất. Không tự sửa is_current thành 0 trong bước hoàn tất.
- UNIQUE trên cột sinh current_incident bảo vệ tối đa một phân công hiện tại. Không loại bỏ ràng buộc khi sửa schema.
- Trang danh sách/chi tiết ưu tiên incident_status nếu tồn tại, nhưng bộ lọc APPROVED vẫn dựa trên trạng thái báo cáo.
- Quyền xem danh sách của kỹ thuật viên yêu cầu có phòng ban. Quyền chi tiết và thao tác kiểm tra người được giao hiện tại. Khi chỉnh phân quyền, đọc từng nơi kiểm tra để tránh mô tả hoặc triển khai khác nhau.

## Giới hạn dữ liệu được kiểm tra ở server

JavaScript hỗ trợ nhập liệu. Server là nơi quyết định dữ liệu có hợp lệ hay không.

| Trường | Quy tắc hiện tại |
| --- | --- |
| Họ tên | 2–100 ký tự |
| Email | Hợp lệ, chuẩn hóa chữ thường, kết thúc @gm.uit.edu.vn, không trùng kể cả tài khoản bị khóa |
| Mật khẩu | Ít nhất 8 ký tự, có chữ và số, tối đa 72 byte; đúng 72 byte không bị từ chối chỉ vì độ dài |
| Tiêu đề báo cáo | 5–160 ký tự |
| Mô tả báo cáo | 10–3.000 ký tự |
| Vị trí | Phòng/khu vực thuộc đúng tòa nhà; phòng, tòa và tầng liên quan phải hoạt động |
| Thời điểm phát hiện | Tùy chọn, hợp lệ và không ở tương lai |
| Mức khẩn cấp | CRITICAL, HIGH, MEDIUM, LOW; có thể chưa xác định khi sinh viên gửi, phải xác định lúc duyệt |
| Lý do hủy | 3–1.000 ký tự |
| Lý do từ chối | 1–1.000 ký tự, bắt buộc |
| Ghi chú phân công | 0–500 ký tự |
| Hạn xử lý | Tùy chọn, ngày giờ hợp lệ; hiện không bắt buộc nằm trong tương lai |
| Ghi chú tiến độ | 2–1.000 ký tự |
| Kết quả hoàn tất | 5–2.000 ký tự |
| Tên danh mục/phòng ban | 2–160 ký tự, không trùng kể cả mục đã khóa |
| Mô tả danh mục/phòng ban | 0–2.000 ký tự |
| Danh sách báo cáo | Tối đa 10 hồ sơ mỗi trang |

Thêm các điểm kiểm tra liên quan khi sửa luồng người dùng.

- Sau 10 lần đăng nhập sai trong cửa sổ 15 phút với cùng email và IP, lần tiếp theo bị chặn. Đăng nhập thành công xóa các lần sai của cặp định danh đó.
- Tài khoản tự đăng ký không cần xác minh email trong phiên bản hiện tại.
- Hàng chờ duyệt ưu tiên CRITICAL, HIGH, MEDIUM, LOW, sau đó chưa xác định mức độ. Trong cùng mức, báo cáo gửi sớm đứng trước.
- Danh sách kỹ thuật viên ưu tiên mức khẩn cấp, sau đó hạn gần nhất. Việc chưa có hạn đứng sau việc có hạn trong cùng mức.
- Đổi phòng ban kỹ thuật viên cần phòng ban đích hoạt động và không còn việc mở. Có thể giữ phòng ban cũ đã ngừng hoạt động khi chỉ sửa thông tin khác.
- Ảnh bỏ khỏi biểu mẫu có thể vẫn tồn tại dưới dạng ảnh tạm trong thư viện, chưa đồng nghĩa xóa ảnh trên Cloudinary.

## Giao dịch, SQL và xử lý lỗi

- Workflow hiện dùng transaction và SELECT ... FOR UPDATE trước khi kiểm tra rồi cập nhật trạng thái. Duy trì cơ chế khóa hoặc giải pháp chống cạnh tranh tương đương đã được kiểm chứng. Không bắt buộc viết lại thành conditional UPDATE chỉ để tuân một mẫu khác.
- Giá trị do người dùng cung cấp phải đi qua tham số truy vấn. Tên bảng, cột hoặc biểu thức động chỉ lấy từ danh sách cho phép trong mã, không lấy trực tiếp từ request.
- Các thay đổi hồ sơ, gắn ảnh và lịch sử liên quan phải nhất quán trong giao dịch DB.
- Giao dịch DB không hoàn tác được upload/xóa trên Cloudinary. Khi thay đổi tích hợp, xem xét lỗi từng bước và phương án dọn tài nguyên thay vì khẳng định toàn bộ tác vụ mạng đã rollback.
- Ghi chú tiến độ nằm trong incident_progress_notes, không tự tạo lịch sử chuyển trạng thái khi trạng thái không đổi.
- Giữ session, CSRF, CSP và cách ẩn lỗi nội bộ hiện có. Không đưa thông tin SQL hoặc stack trace ra giao diện.

## Các ca kiểm thử cần đối chiếu khi thay đổi nghiệp vụ

Danh sách dưới đây là tiêu chí cần kiểm tra theo phạm vi thay đổi, không khẳng định mọi ca đã có test tự động hoặc đã được chạy. Tìm trong tests/ trước khi thêm test trùng.

| Tình huống | Kết quả mong đợi |
| --- | --- |
| Sinh viên xem báo cáo người khác | Bị từ chối quyền |
| Sinh viên hủy sau APPROVED | Bị từ chối, trạng thái giữ nguyên |
| Duyệt khi cả đề xuất và dữ liệu duyệt đều thiếu mức độ | Không tạo sự cố |
| Hoàn tất khi chưa IN_PROGRESS | Bị từ chối |
| Phân công lại khi đang xử lý | Về ASSIGNED, người hiện tại tiếp nhận lại, giữ ghi chú cũ |
| Kỹ thuật viên cũ xem sau khi giao cho người khác | Bị từ chối |
| Người phụ trách cuối xem sau RESOLVED | Vẫn xem được |
| Gắn ảnh của người khác, đã dùng hoặc trùng ID | Bị từ chối, không lưu dở hồ sơ |
| Xóa bản ghi có lịch sử ràng buộc | Bị chặn |
| Hai người cùng duyệt hoặc hủy/duyệt | Chỉ một chuyển trạng thái hợp lệ được lưu |
| Giao người bị khóa, khác phòng ban hoặc phòng ban ngừng hoạt động | Bị từ chối |
| Phân công lại sự cố RESOLVED chưa có cờ | Bị từ chối |
| Chuyển phòng ban người đang có việc mở | Bị từ chối |
| Mật khẩu dài hơn 72 byte, kể cả Unicode | Bị từ chối; kiểm tra thêm biên đúng 72 byte |
| Đăng nhập sai đạt ngưỡng trong 15 phút | Lần kế tiếp bị chặn |
| Đăng ký email trùng với tài khoản bị khóa | Bị từ chối |
| Kết hợp thời gian và phạm vi thống kê | Thẻ, biểu đồ và danh sách drill-down dùng cùng phạm vi |

- Kiểm thử validation có thể tách độc lập, luồng service cần database nháp, phân quyền cần kiểm tra cả vai trò và chủ sở hữu.
- Kiểm thử cạnh tranh cần mô phỏng các kết nối/yêu cầu thực sự song song. Chạy tuần tự hai thao tác chỉ kiểm tra dữ liệu đã cũ, chưa chứng minh được khóa đồng thời.
- Tránh mạng Cloudinary thật trong test hồi quy thông thường. Khi cần kiểm tra tích hợp thật, dùng tài nguyên thử và theo dõi việc dọn ảnh.
- Không coi quy tắc database riêng là mô tả của mọi script hiện có. Đặc biệt tests/http.php và browser-fixture.php có thể ghi vào database ứng dụng như đã nêu ở phần kiểm thử.

## Thay đổi yêu cầu và tiêu chí hoàn thành

1. Xác định người thực hiện, điều kiện đầu vào, trạng thái trước/sau, quyền, dữ liệu cần lưu và tác động đến thống kê.
2. Thực hiện phần người dùng đã yêu cầu. Chỉ hỏi thêm nếu còn quyết định nghiệp vụ chưa thể xác định từ yêu cầu hoặc mã nguồn.
3. Sửa service và các lớp liên quan trong phạm vi cần thiết, cập nhật kiểm thử khi hành vi thay đổi.
4. Nếu thay đổi schema, cập nhật schema dùng cho cài mới và cung cấp script nâng cấp có hướng dẫn cho database hiện hữu. Kiểm tra dữ liệu trước khi áp dụng, không giả định setup.php tự nâng cấp bảng cũ.
5. Cập nhật tài liệu nghiệp vụ hoặc AGENTS.md khi quy tắc mô tả bị thay đổi.
6. Báo kết quả và giới hạn xác minh.

Trước khi kết thúc, kiểm tra các mục phù hợp với thay đổi.

- Hành vi đúng yêu cầu, quyền và validation được kiểm tra ở server.
- Thao tác nhiều bước giữ tính nhất quán, chống xung đột trạng thái và ghi lịch sử khi cần.
- Kiểm tra liên quan đã chạy hoặc đã nêu rõ phần chưa chạy cùng lý do.
- Không lộ bí mật, không trộn thay đổi ngoài phạm vi.
- Tài liệu phản ánh hành vi mới khi có thay đổi nghiệp vụ.

Các chức năng chưa có gồm sửa báo cáo đã gửi, khôi phục báo cáo, từ chối nhận việc, tạm dừng, xác minh email, thông báo email/đẩy, quên hoặc tự đổi mật khẩu, tự sửa hồ sơ, tự phân công và tự xử lý quá hạn. Giao diện cũng chưa có quản lý tài khoản ADMIN hoặc CRUD tòa nhà/tầng/phòng. Khi được yêu cầu bổ sung, dựa vào yêu cầu và xác minh các quyết định còn thiếu, không tự mở rộng phạm vi.


## Phát hiện trùng lặp theo yêu cầu mới

- Triển khai trong Duplicates.php, DuplicateRules.php, Embeddings.php, ai/service.mjs và public/assets/duplicates.js.
- MiniLM dùng revision ghim trong Embeddings::MODEL, vector 384 chiều. Duy trì cùng model version giữa PHP và Node.
- Giữ kiểm tra cùng phòng/danh mục trước suy luận. Không tự gộp, chặn gửi hoặc từ chối báo cáo bằng điểm AI.
- Xác nhận cùng gặp lưu riêng trong report_confirmations, không tạo báo cáo mới hoặc mở rộng quyền xem chi tiết người khác.
- Projection chia sẻ chỉ dùng nhãn kiểm soát, không lộ tác giả, văn bản gốc, ảnh, ghi chú, vector hoặc người theo dõi.
- Xác nhận khóa và kiểm tra lại phiên bản, trạng thái và người sở hữu. Giữ tính idempotent.
- Tái phát là báo cáo PENDING mới tham chiếu sự cố RESOLVED hoặc CLOSED cùng phòng/danh mục trong 30 ngày. Giữ nguyên hồ sơ cũ.
- Yêu cầu mới chuẩn hóa quan sát về đầu buổi Sáng/Chiều theo UTC+7, không giả định giờ phút chính xác. Khi chưa rõ thứ tự với lần sửa, cần lựa chọn BEFORE/AFTER, không ghi đè thứ tự đã xác định từ nửa ngày.
- Nhóm quản trị dùng complete-link và cùng recurrence reference. Có duyệt riêng, từ chối riêng và thao tác Duyệt đại diện & gộp nhóm theo yêu cầu mới, cần quản trị viên xác nhận.
- Ứng viên sinh viên tối đa 100, gợi ý tối đa 3, nhóm quản trị xét tối đa 200; báo partial khi bị giới hạn.
- Khi AI tắt, lỗi, bận hoặc timeout, gửi và duyệt theo danh sách thường vẫn dùng được.
- Không suy luận trong transaction DB. Không giải phóng slot worker bị timeout trước khi job thật hoàn tất.
- AI_LOCAL_TOKEN, ai/.cache/ và dữ liệu kiểm thử không được commit.
- Cài mới dùng setup.php; database hiện hữu dùng migrate-duplicates.php. Không xóa dữ liệu để cài tính năng.
- Chạy tests/duplicates.php và ai/service.test.mjs khi đổi luồng này. Vector giả lập kiểm tra nghiệp vụ, không được coi là bằng chứng độ chính xác MiniLM.


## Duyệt đại diện và gộp nhóm

- GroupApproval.php xác thực snapshot do server ký, gắn admin, nội dung và thời hạn 15 phút. Không tin danh sách ID tự khai từ client.
- Quản trị viên chọn đại diện, xác nhận mức độ rồi duyệt nhóm. Chỉ đại diện thành APPROVED và có một incidents; các thành viên khác thành DUPLICATE, liên kết duplicate_of_report_id.
- Khóa toàn bộ thành viên theo ID tăng dần, kiểm tra lại tất cả còn PENDING, cùng phòng/danh mục/recurrence, chưa có sự cố và khớp snapshot. Bất kỳ lỗi nào phải rollback toàn bộ.
- Không suy luận AI trong transaction. Snapshot đã ký thể hiện nhóm đã được đề xuất; quản trị viên chịu trách nhiệm đối chiếu và xác nhận cùng sự cố.
- Giữ nội dung, ảnh và lịch sử từng báo cáo. Ghi GROUPED_AS_DUPLICATE cho từng thành viên được liên kết.
- Report::SELECT lấy sự cố hiệu lực qua COALESCE(duplicate_of_report_id,id). Khi trả chi tiết sinh viên, vẫn kiểm tra chủ sở hữu trên báo cáo được yêu cầu.
- Báo cáo trùng hiển thị trạng thái, người phụ trách, ghi chú tiến độ và kết quả khắc phục chung, nhưng không trả nội dung gốc hay ảnh hiện trường của báo cáo đại diện.
- Hàng đợi phân công, công việc kỹ thuật viên và drilldown chỉ số sự cố của admin chỉ lấy đại diện, tránh nhân số việc. Danh sách sinh viên vẫn có báo cáo trùng của chính mình và lọc được tiến độ chung.
- Thống kê giữ tổng số báo cáo gốc, gồm DUPLICATE trong phạm vi tất cả. Chỉ đếm một sự cố cho nhóm, bổ sung trạng thái duplicate vào bảng xu hướng.
- Người đã xác nhận cùng gặp một báo cáo sau đó bị gộp vẫn theo dõi trạng thái sự cố hiệu lực qua projection an toàn.
- Cài mới setup.php gọi group-approval-schema.php. Database hiện hữu chạy scripts/migrate-group-approval.php sau migration trùng lặp.
- Khi sửa luồng này chạy tests/group-approval.php và các kiểm thử liên quan. Không dùng nhóm demo đang chờ trên database thật để kiểm thử duyệt nếu người dùng chưa yêu cầu.

## Xác nhận sau sửa chữa

- Cài mới dùng scripts/setup.php. Với bản đã có chức năng gộp nhóm, chạy `php scripts/migrate-repair-review.php` một lần trước khi mở web. Kiểm thử bằng `php tests/repair-review.php` trên database tạm.
- Kỹ thuật viên chọn **Báo đã sửa**. Sự cố chuyển từ IN_PROGRESS sang RESOLVED, còn báo cáo đại diện vẫn APPROVED. Mỗi lần sửa có kết quả và ảnh riêng.
- Người tạo báo cáo đại diện mở chi tiết, chọn **Xác nhận hoàn thành** để đóng (CLOSED), có thể chọn 1–5 sao. Nhấn lại số sao để bỏ chọn. Báo cáo trùng theo dõi trạng thái chung, không xem lý do và ảnh phản hồi riêng.
- **Báo chưa xong** cần 10–1.000 ký tự và tối đa 3 ảnh tùy chọn. Hai lần đầu trở về ASSIGNED cho kỹ thuật viên cũ. Từ lần thứ ba hoặc nếu không thể giao lại, sự cố giữ RESOLVED và dừng tự đóng. Admin lọc **Cần admin xem xét** để phân công lại hoặc đóng có lý do.
- Khi còn RESOLVED, admin có thể **Đóng cưỡng chế** trong trường hợp đặc biệt, bắt buộc ghi lý do 10–1.000 ký tự và không được đánh giá.
- Sau 7 ngày không phản hồi, hệ thống đóng và ghi AUTO_CLOSED khi có truy cập danh sách, chi tiết, thống kê, trang xác nhận cùng gặp hoặc yêu cầu phản hồi tiếp theo. Không cần cron. Sự cố đã sửa trước khi nâng cấp có đủ 7 ngày tính từ lúc nâng cấp.

## Thông báo nội bộ

- Giữ việc tạo thông báo theo lịch sử và ghi chú trong transaction nghiệp vụ. Dùng khóa duy nhất (user_id,event_key) để tránh gửi lại, đặc biệt với nhắc hạn và AI. Không chạy suy luận AI trong transaction.
- API lấy người nhận từ phiên, POST bắt buộc CSRF. Kiểm tra quyền xem báo cáo độc lập với quyền đọc thông báo. Không chia sẻ văn bản, ảnh hoặc lý do riêng của báo cáo đại diện với người theo dõi.
- AJAX Polling 10 giây khi tab hiển thị. Nâng cấp bằng scripts/migrate-notifications.php. Kiểm tra tests/notifications.php và các test liên quan. Xem README.md về nhắc hạn và phạm vi thông báo.
