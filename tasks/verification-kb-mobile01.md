# KB-MOBILE-01 · Kho tri thức native Flutter

Ngày 25/12/2026. Yêu cầu: tích hợp kho tri thức vào app dùng chung backend và dữ liệu với web. Truy vết FR-005/013/015, NFR-001, UC-03/10/13, TC-008/009/019/023/030.

## CURRENT_CODE

- Backend main nền `2e968ea`, app mobilehelpdesk nền `f7307f8`; các thay đổi trong working tree chưa commit/push. Không đổi migration, provider hay database local.
- API đọc catalog/chi tiết và draft dùng `KnowledgeCatalog`; POST lần thử dùng cùng `KnowledgeController::start/result` của web với DTO JSON cho route API. Nhân viên/quản trị tiếp tục giới hạn cơ sở. Chỉ hướng dẫn available được cấp phát; không lộ original, source_id hay người báo. Chặn nguồn thu hồi và lần thử của người khác; bước cũ trả 409.
- Flutter có biểu tượng sách ở thanh trên, màn native chọn cơ sở/phòng/thiết bị, QR, triệu chứng, điều kiện và từng bước. Xác nhận success/failed/skip mới ghi kết quả; thoát màn hình không tự xác nhận thành công. Có đường hỏi trợ lý AI và mở form phiếu bằng draft, giữ bước đã thử và equipment_id khi phòng/danh mục vẫn khớp. Phòng chưa có thiết bị vẫn mở được phiếu để người dùng điền thông tin còn thiếu.
- Duyệt/biên tập ở web; không có API quản trị mới trong task này.

## Kiểm chứng

1. RED backend: `php artisan test --filter=MobileKnowledgeTest --compact` có 4 ca fail vì route chưa có (404); ca ngoài phạm vi đã 404 từ trước nên không dùng nó làm bằng chứng RED quyền.
2. GREEN: `php artisan test --filter="MobileKnowledgeTest|KnowledgeTest" --compact`: 24 tests / 376 assertions đạt, SQLite :memory:, fake HTTP/notification. Kiểm tra DTO, phiên chưa xác thực, scope cơ sở, hướng dẫn thu hồi, thứ tự bước, replay start, draft chủ sở hữu và hồi quy web.
3. RED Flutter: `flutter test --no-pub test/knowledge_page_test.dart` fail do thiếu màn hình. GREEN toàn suite cuối: `flutter test --no-pub` 38 tests đạt. Có ca từng bước rồi failed/draft, hướng dẫn thu hồi, phòng không thiết bị và equipment_id được gửi qua form phiếu.
4. `flutter analyze --no-pub lib/widgets/knowledge_page.dart`: không có issue. Pint cho hai controller và test PHP đạt.
5. `flutter build apk --debug --no-pub` thành công; APK cài trên AVD chính thức Medium_Phone_API_37.0. Đã mở icon sách, tải cơ sở/phòng qua backend Apache local và chọn Cơ sở 1 → A201. Màn hình hiển thị không có hướng dẫn phù hợp theo dữ liệu thật; không tạo dữ liệu giả trong MySQL để minh họa.

## Giới hạn

Chưa kiểm tra camera QR trên điện thoại thật, chưa ghi kết quả lần thử hoặc gửi phiếu thật từ AVD; các thao tác đó đã được kiểm tra bằng fixture/fake. Không gọi AI trả phí trong task này. Backend production và app release chưa được triển khai với contract `/api/knowledge`; không đánh dấu RELEASED. Hình ảnh/nguồn riêng của phiếu không được trả qua catalog public của app.
