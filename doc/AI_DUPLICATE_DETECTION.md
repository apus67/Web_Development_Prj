# Phát hiện báo cáo tương tự với MiniLM

Bản PHP/MySQL bổ sung luồng cảnh báo tương tự legacy theo yêu cầu của chủ dự án. MiniLM chạy trên CPU trong dịch vụ Node.js riêng tại loopback. PHP tiếp tục đảm nhiệm quyền, nghiệp vụ, database và API. Không cần chạy NestJS hoặc PostgreSQL của legacy.

## Người dùng sử dụng như thế nào

1. Sinh viên chọn cùng phòng và danh mục, nhập tiêu đề và mô tả. Hệ thống đợi khoảng 1 giây sau lần sửa cuối để kiểm tra.
2. Nếu có gợi ý, sinh viên đối chiếu vị trí, triệu chứng, trạng thái và số người xác nhận.
3. Chọn Tôi cũng gặp sự cố này để lưu xác nhận riêng. Không tạo báo cáo mới, chuyển sang Sự cố tôi cùng gặp.
4. Nếu khác hoặc chưa chắc, tiếp tục gửi báo cáo riêng. AI không tự từ chối hoặc gộp hồ sơ.
5. Khi lỗi có thể tái phát sau sửa chữa, chọn tạo báo cáo tái phát. Báo cáo mới vẫn cần quản trị viên duyệt.
6. Quản trị viên mở Tiếp nhận & điều phối, mặc định xem Gom báo cáo tương tự. Chọn báo cáo đối chiếu rồi xem từng hồ sơ hoặc mở lý do từ chối đề xuất để chỉnh sửa và xác nhận.
7. Danh sách thường luôn cho phép tiếp tục xử lý khi AI tắt, bận hoặc lỗi.

Nhóm AI là gợi ý cần quản trị viên đối chiếu. Ngoài duyệt riêng, hiện có thao tác duyệt đại diện và gộp nhóm được mô tả dưới đây. AI không tự quyết định hoặc tự xóa hồ sơ.

## Cài trên database đang sử dụng

Chạy tại thư mục gốc dự án, dùng PHP thực tế trên máy. Ví dụ PowerShell với XAMPP tại C:\xampp.

1. Kiểm tra .env.php-local kết nối đúng database. Có bản sao lưu theo quy trình của nhóm trước khi đổi schema database dùng chung.
2. Chạy lệnh nâng cấp bổ sung.

```powershell
C:\xampp\php\php.exe scripts/migrate-duplicates.php
C:\xampp\php\php.exe scripts/migrate-group-approval.php
C:\xampp\php\php.exe scripts/configure-ai.php
```

Migration thêm recurrence_of_incident_id, hai bảng report_confirmations và report_embeddings cùng ràng buộc liên quan. Chạy lại được. Không viết lại thời điểm báo cáo cũ, không xóa dữ liệu hoặc thay trạng thái hiện có. MySQL DDL có thể tự commit, nên nếu có lỗi cần xử lý rồi chạy lại.

Cài mới vẫn dùng scripts/setup.php, đã gọi phần bổ sung schema. Không chạy lại setup chỉ để cập nhật database hiện hữu.

configure-ai.php bổ sung cấu hình còn thiếu và sinh token ngẫu nhiên, không in token ra màn hình.

## Cài và chạy mô hình

Cần Node.js và trình quản lý gói. Bản triển khai được chạy kiểm tra với Node 24. Dùng pnpm và lockfile đã cung cấp để cài đúng dependency.

```powershell
cd ai
pnpm install --frozen-lockfile --ignore-scripts
node service.mjs --warmup
cd ..
powershell -File scripts/start-ai.ps1
```

Nếu chưa có pnpm nhưng đã có npm, cài phiên bản đã dùng trong dự án bằng npm install -g pnpm@11.25.0, sau đó mở terminal mới. npm install trong ai cũng có thể cài từ package.json nhưng không dùng pnpm-lock.yaml.

Lần warmup đầu cần Internet để tải file mô hình. Quá trình suy luận xử lý văn bản tại máy, không gửi nội dung báo cáo tới nhà cung cấp mô hình. Giữ terminal AI mở khi sử dụng. Có thể đặt AI_MODEL_OFFLINE=true sau khi tải xong, rồi khởi động lại Node để chỉ dùng cache.

Website vẫn chạy bằng Apache/MySQL như cũ, ví dụ http://localhost:8080/uit-fixed/. Nếu Node không chạy, gửi báo cáo thông thường vẫn hoạt động.

## Cấu hình

| Biến trong .env.php-local | Ý nghĩa |
| --- | --- |
| AI_DUPLICATES_ENABLED | true để bật, false để trả kết quả chưa sẵn sàng |
| AI_DUPLICATE_THRESHOLD | Ngưỡng cosine, mặc định 0.80, hợp lệ từ 0 đến 1 |
| AI_MODEL_OFFLINE | true để chỉ nạp file mô hình đã cache |
| AI_LOCAL_PORT | Cổng loopback, mặc định 8091 |
| AI_LOCAL_TOKEN | Token riêng cho PHP gọi Node, sinh bằng configure-ai.php |

Không commit token hoặc cache mô hình. Khởi động lại Node sau khi đổi biến môi trường. PHP không gọi mô hình trong transaction database.

## Mô hình và bộ nhớ đệm

- Xenova/paraphrase-multilingual-MiniLM-L12-v2.
- Revision 2c4055b12046f11709e9df2c122e59ffbdc2f900, q8, 384 chiều.
- Cache file mô hình trong ai/.cache/models.
- Vector báo cáo được lưu dạng JSON trong MySQL, theo model version và hash nội dung.
- Node chuẩn hóa Unicode, che email/số điện thoại trước khi suy luận và giữ cache vector trong bộ nhớ có giới hạn.
- Thay nội dung hoặc model khiến vector được tính lại ở lần kiểm tra sau.
- Có thể điền trước vector bằng lệnh sau khi dịch vụ AI đã chạy.

```powershell
C:\xampp\php\php.exe scripts/index-duplicates.php
```

Lệnh xử lý từng lô và tái sử dụng hash khi chạy lại. Nếu lô chưa tính xong, Node giữ tác vụ đến khi hoàn tất. Script có số lần thử hữu hạn và báo lỗi nếu dịch vụ không sẵn sàng.

Nhóm quản trị được tính lại từ snapshot báo cáo chờ duyệt mỗi lần yêu cầu và dùng lại vector đã cache. Nếu snapshot thay đổi trong lúc suy luận, trả fallback để làm mới. Bản PHP chưa lưu cache kết quả nhóm riêng.

## Điều kiện ứng viên và thời gian

- Phải cùng phòng và cùng danh mục trước khi so vector.
- Báo cáo PENDING và sự cố đã duyệt chưa hoàn tất còn hợp lệ kể cả cũ.
- Sự cố RESOLVED chỉ được xét khi có sửa chữa trong 30 ngày gần nhất.
- Tối đa 100 ứng viên theo phòng/danh mục, trả tối đa 3 gợi ý. partial báo độ phủ bị giới hạn.
- Giao diện thu ngày và Sáng/Chiều/Không rõ. Sáng là 00:00–12:00, Chiều là 12:00–24:00 theo Việt Nam.
- observed_at mới lưu đầu nửa ngày nếu đã biết cả ngày và buổi. Thiếu ngày hoặc buổi được xem là chưa rõ thứ tự thời gian.
- Nửa ngày hoàn toàn trước sửa cho phép xác nhận muộn. Nửa ngày hoàn toàn sau sửa cho phép tạo tái phát.
- Khi sửa nằm trong nửa ngày được chọn hoặc chưa rõ ngày/buổi, cần chọn trước sửa hoặc hỏng lại sau sửa. Lựa chọn không được ghi đè một nửa ngày đã hoàn toàn trước/sau.
- Payload observed_at cũ vẫn được nhận và chuẩn hóa về nửa ngày cho yêu cầu mới. Không viết lại hàng cũ trong database.

## Quyền và dữ liệu

Tất cả endpoint PHP dùng session và phân quyền hiện tại. POST tiếp tục yêu cầu CSRF.

| Endpoint sau r=api/ | Quyền và mục đích |
| --- | --- |
| POST duplicates/check | STUDENT, kiểm tra bản nháp không tạo báo cáo |
| POST reports/{id}/confirm | STUDENT, xác nhận cùng gặp |
| GET confirmations?page=1 | STUDENT, theo dõi xác nhận của chính mình |
| GET duplicates/groups | ADMIN, nhóm báo cáo chờ duyệt kèm snapshot có chữ ký |
| POST duplicates/approve-group | ADMIN, duyệt một đại diện và liên kết thành viên trong snapshot |
| POST reports | STUDENT, nhận thêm recurrence_of_incident_id và relative_to_repair tùy chọn |

Xác nhận gửi location_id, category_id, expected_version và dữ liệu quan sát. Server khóa và kiểm tra lại báo cáo/sự cố. Cùng sinh viên/báo cáo là idempotent. Tác giả không được tự xác nhận.

Phần chia sẻ cho sinh viên chỉ gồm mã tham chiếu, nhãn vị trí/danh mục, triệu chứng theo từ vựng kiểm soát, trạng thái, thời gian và số xác nhận. Không trả tác giả, nội dung gốc, ảnh, ghi chú sửa chữa, vector hoặc danh sách người theo dõi. Xác nhận không cấp quyền mở chi tiết báo cáo người khác.

Báo cáo gốc hủy/từ chối vẫn hiện kết quả cho người đã xác nhận, chặn xác nhận mới và cho họ chủ động gửi báo cáo riêng. Không tự tạo báo cáo thay họ.

Tái phát phải cùng phòng/danh mục, tham chiếu sự cố đã RESOLVED trong 30 ngày và có thứ tự thời gian hợp lệ. Không thay đổi kết quả hoặc lịch sử sửa chữa cũ.

## Nhóm cho quản trị viên

Xét tối đa 200 báo cáo PENDING ưu tiên mức độ và thời điểm gửi. Gom cùng phòng, danh mục và recurrence reference. Chỉ nhóm khi mọi cặp trong nhóm đạt ngưỡng, tránh chuỗi A giống B, B giống C nhưng A khác C.

Chỉ nhóm có ít nhất hai thành viên mới được phân trang. Đổi người đối chiếu/đại diện không ghi dữ liệu. Duyệt và từ chối từng báo cáo vẫn qua luồng cũ. Quản trị viên có thể dùng Duyệt đại diện & gộp nhóm để xử lý chung sau khi xác nhận. Trường hợp bị giới hạn 200 bản ghi hoặc không gom được luôn có Danh sách thường.

## Giới hạn tải

Node chỉ lắng nghe 127.0.0.1 và yêu cầu token từ PHP. Không mở cổng này ra mạng ngoài.

Tối đa hai job sinh viên và một job nhóm quản trị cùng tồn tại. Mỗi sinh viên tối đa 12 yêu cầu suy luận trong một phút và tối đa một job đang chạy. Node trả fallback khoảng 4,5 giây, PHP có timeout 5 giây. Job bị timeout vẫn giữ slot đến khi tính xong. Suy luận CPU được xếp tuần tự.

Limiter theo process, chưa phải limiter phân tán. Các kiểm tra không có ứng viên không chạy mô hình. Các lượt dùng lại hoàn toàn vector báo cáo đã cache có thể không gọi Node.

## Kiểm thử và giới hạn độ chính xác

```powershell
C:\xampp\php\php.exe tests/group-approval.php
C:\xampp\php\php.exe tests/duplicates.php
node --test ai/service.test.mjs
C:\xampp\php\php.exe tests/workflow.php
C:\xampp\php\php.exe tests/qa-regression.php
node --test tests/dashboard.test.cjs
```

Test nghiệp vụ trùng lặp dùng database nháp tự dọn và vector giả lập để kiểm tra quy tắc, không đo chất lượng mô hình. Test Node dùng bộ suy luận giả lập để kiểm tra xác thực nội bộ, giới hạn tải và timeout. Warmup và kiểm tra trình duyệt bằng model thật chứng minh tích hợp có chạy, không chứng minh độ chính xác trên dữ liệu thực tế.

Ngưỡng 0.80 là ngưỡng thử nghiệm, không phải xác suất. Chưa có tập đánh giá tiếng Việt gán nhãn theo sự cố vật lý. Nhiều thiết bị cùng phòng, mô tả mơ hồ và giới hạn độ dài mô hình có thể tạo gợi ý sai. Không phân tích ảnh. Hai người gửi đồng thời vẫn có thể tạo hai báo cáo nếu cùng chọn gửi riêng. Chưa có background job queue hoặc tự khởi động Node khi Windows bật.


## Duyệt đại diện và gộp nhóm

1. Mở nhóm nghi trùng, đối chiếu từng báo cáo và chọn báo cáo đại diện trong ô Báo cáo đối chiếu / đại diện.
2. Chọn Duyệt đại diện & gộp nhóm. Hộp thoại nêu rõ danh sách thành viên và tác động trước khi lưu.
3. Xác nhận mức độ khẩn cấp, có thể nhập ghi chú chung rồi bấm Duyệt & gộp.
4. Hệ thống tạo đúng một sự cố cho đại diện và chuyển đại diện sang APPROVED. Các thành viên khác chuyển DUPLICATE, tham chiếu đại diện bằng duplicate_of_report_id.
5. Tất cả thành viên rời hàng chờ PENDING. Sự cố đại diện xuất hiện trong Điều phối sự cố để giao một kỹ thuật viên như bình thường.
6. Sinh viên giữ báo cáo của mình và xem tiến độ, người phụ trách, ghi chú kỹ thuật, kết quả khắc phục chung qua sự cố đại diện. Nội dung và ảnh hiện trường của từng người được giữ riêng, không mở quyền xem báo cáo người khác.
7. Báo cáo trùng vẫn tra cứu được ở danh sách tất cả và bộ lọc Đã gộp trùng. Hiện chưa có chức năng tách nhóm sau khi đã xác nhận.

Server chỉ nhận snapshot nhóm đã ký, có hạn 15 phút và gắn người quản trị. Trước khi ghi, khóa thành viên theo ID tăng dần và kiểm tra trạng thái, nội dung, vị trí, danh mục và recurrence reference. Nếu thành viên đã bị duyệt, từ chối, hủy hoặc chỉnh sửa thì toàn bộ thao tác dừng để làm mới. Không có lưu dở hoặc tạo thêm sự cố do bấm lại.

Không chạy AI trong giao dịch. Admin xác nhận tính phù hợp của nhóm trước khi duyệt. Đây là bổ sung nghiệp vụ theo lựa chọn của chủ dự án, không phải tự gộp dựa trên ngưỡng mô hình.

Database hiện hữu cần scripts/migrate-group-approval.php, bổ sung enum DUPLICATE, cột duplicate_of_report_id và khóa ngoại tự tham chiếu. setup.php đã bao gồm phần này cho cài mới. MySQL DDL có thể tự commit, xử lý lỗi migration rồi chạy lại nếu cần.

Tổng báo cáo vẫn tính các báo cáo gốc trong phạm vi tất cả trạng thái, có riêng số Đã gộp trùng trong bảng xu hướng. Phạm vi Đã duyệt và Chờ duyệt & đã duyệt giữ định nghĩa cũ theo APPROVED/PENDING. Chỉ số sự cố, hàng đợi phân công và công việc kỹ thuật viên chỉ tính một sự cố đại diện cho nhóm.
