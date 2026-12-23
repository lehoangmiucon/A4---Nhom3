# KB-03 · Ghi cách khắc phục khi KTV hoàn thành

Ngày 23/12/2026. So sánh với KB-02 tại máy phát triển. Kiểm thử Laravel dùng SQLite trong bộ nhớ, ảnh giả, thông báo giả và không gọi nhà cung cấp AI.

## Tái hiện trước khi sửa

- Chạy `php -d extension=gd vendor/bin/phpunit --filter 'KnowledgeTest|SwaggerDocumentationTest'` sau khi bổ sung kiểm thử. Có 3 lỗi trên 21 kiểm thử. API chấp nhận ảnh và ghi chú “ddaqx xong” với HTTP 200, giao diện thiếu nút hoàn thành riêng và OpenAPI bắt buộc note cho mọi lần gửi.
- Kiểm thử bổ sung bắt được việc tải lại trang sau lưu tiến độ làm mất nội dung đang soạn, phiếu KTV không hiện kết quả vừa gửi và danh sách phiếu người báo trả về ghi chú sửa chữa thô.
- Kiểm thử Flutter ban đầu chưa biên dịch được vì chưa có hộp thoại ghi kết quả. SDK chạy trong sandbox bị kẹt, đã dừng tiến trình thử đó và kiểm tra lại bằng SDK cục bộ với --no-pub.

## Kết quả sau khi sửa

| Lệnh | Kết quả |
| --- | --- |
| `php -d extension=gd vendor/bin/phpunit --colors=never` | 378 kiểm thử, 4.593 xác nhận đạt. Trước KB-03 có 377 kiểm thử và 4.532 xác nhận. |
| `node --test tests/js/*.test.mjs tests/JavaScript/*.test.cjs` | 82 kiểm thử đạt. |
| `node tests/browser/knowledge-smoke.mjs` | Chrome, 11 trang tại 390 và 1440 px. Kiểm tra biểu mẫu, nội dung gửi, lỗi máy chủ, giữ nội dung khi lưu tiến độ, luồng phiếu cũ và phân vai. Dữ liệu Blade từ SQLite, phản hồi mạng giả lập. |
| `flutter.bat test --no-pub -r expanded` trong mobile | 32 kiểm thử đạt. Hộp thoại yêu cầu bước sửa, kết quả và ảnh, giữ dữ liệu để thử lại sau lỗi. |
| `dart analyze lib/screens.dart lib/widgets/repair_result_dialog.dart test/repair_result_dialog_test.dart` trong mobile | Mã thoát 2. Có 0 lỗi, 10 cảnh báo ở phần khác của screens.dart và 136 thông tin lint. Hai tệp mới có thông báo về import Material cũ theo SDK hiện tại. |
| `git -c core.safecrlf=false diff --check` | Đạt. |

Các kiểm thử ảnh, ghi chú quản lý và API di động dùng dữ liệu gửi hoàn thành theo giao ước mới. Ca cũ được dựng từ nhật ký đã chuyển sang resolved để tiếp tục kiểm tra khôi phục và bổ sung, không dùng API mới để tạo ca thiếu thao tác.

## Phạm vi xác minh

Không có migration mới trong KB-03. Không sửa phiếu H302 đã đóng, chưa kiểm thử gửi ảnh từ điện thoại thật, chưa đóng gói hoặc phát hành ứng dụng. Máy chủ mới yêu cầu ứng dụng KTV có hai trường cách sửa và kết quả kiểm tra. Thiết bị chưa gắn trên phiếu có thể được quản trị xác nhận khi kiểm duyệt. Kiểm tra văn bản không thể xác thực sự cố đã hết. Quy trình xác nhận phiếu và duyệt hướng dẫn vẫn bắt buộc.

## Kiểm tra lại tối 23/12/2026

- Tái hiện việc chat thiếu guide_id dù đã có bài được duyệt khi phòng có cả máy in và máy chiếu. Ca nhập không dấu cũng lỗi. Khi hai máy cùng loại, tên chung như “Máy chiếu” từng khiến chat chọn nhầm một máy. Đã kiểm tra lại việc phân biệt tên cụ thể, loại thiết bị và số máy.
- `php -d extension=gd vendor/bin/phpunit --filter KnowledgeTest` đạt 18 kiểm thử, 320 xác nhận. Ca xuyên suốt dùng SQLite, thông báo và AI giả. Bắt đầu, gửi một lần, chặn gửi trùng, lưu ca chưa xác định máy, đóng, quản trị xác nhận máy và duyệt, tra cứu đúng thiết bị, thử từng bước, chat nhận đúng liên kết, mở lại và thu hồi. Provider giả chỉ nhận điều kiện và thông tin tham chiếu của bài. Nội dung các bước được kiểm tra trên giao diện hướng dẫn.
- `php -d extension=gd vendor/bin/phpunit --colors=never` đạt 380 kiểm thử, 4.652 xác nhận. `node --test tests/js/*.test.mjs tests/JavaScript/*.test.cjs` đạt 82. `flutter.bat test --no-pub -r expanded` đạt 32. `node tests/browser/knowledge-smoke.mjs` đạt 11 trang trên hai chiều rộng 390 và 1440 px.
- XAMPP báo cổng 3306 đã có dịch vụ MySQL80. Theo lựa chọn của người dùng đã dừng MySQL80, giữ nguyên kiểu khởi động Windows, mở MariaDB XAMPP trên 127.0.0.1:3306 và Laravel trên 127.0.0.1:8000. HTTP 200 ở trang đăng nhập. Các liên kết riêng chuyển khách chưa đăng nhập về trang đăng nhập. `php artisan migrate:status` cho thấy các migration kho đã chạy ở batch 43 và 44.
- Giao dịch chỉ đọc trên MariaDB local xác nhận phiếu máy in tại H302 đã đóng. H302 chưa đăng ký máy in hoạt động. Bản ghi ở needs_details, chưa có bước hoặc kết quả kiểm tra. Kiểm tra qua KnowledgeCatalog và mẫu lịch sử Blade bằng ngữ cảnh vai trò trong tiến trình PHP cho thấy chủ phiếu và KTV thấy trạng thái trong lịch sử, không lộ ghi chú trong danh sách. Quản trị thấy bản ghi trong hàng chờ và không có thiết bị phù hợp. Không thêm dữ liệu hoặc duyệt thay KTV. Chưa đăng nhập bằng tài khoản thật để thao tác trên trình duyệt.
