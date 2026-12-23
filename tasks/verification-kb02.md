# KB-02 · Phiếu đã đóng không xuất hiện trong kho

## Nguyên nhân

Trước khi sửa, kiểm tra MySQL local cho thấy phiếu máy in H302 có lịch sử in_progress → resolved → closed và một ảnh sửa chữa. Không có thiết bị đăng ký trong phòng và không có bản ghi nguồn trong kho. Biểu mẫu ẩn ô ghi thao tác khi danh mục trống. GuideSource bỏ qua kết quả không có bước và kết quả kiểm tra. Khi đóng, bộ xử lý chỉ chuyển trạng thái của nguồn đã tồn tại. Trình tự này làm mất dấu ca trên giao diện Kho tri thức dù phiếu đã được xác nhận.

## Thay đổi

Nguồn thiếu dữ liệu được lưu nội bộ ở needs_details. Có danh sách cá nhân cho người báo và KTV phụ trách. Trên phiếu đã đóng, KTV bổ sung cách khắc phục và kết quả. Quản trị có thể đăng ký thiết bị đúng danh mục và xác nhận thiết bị thực tế. Chỉ khi đủ dữ liệu mới chuyển sang Chờ duyệt. Với Chat, có thể ghi nhận đúng dòng đã giúp khắc phục theo loại thiết bị nếu phòng đã xác nhận chưa có danh mục thiết bị. Dữ liệu đang chờ không được dùng làm hướng dẫn.

## Kiểm chứng ngày 23/12/2026

- RED ban đầu tái hiện thiếu KnowledgeGuide, thiếu ô knowledge_steps và chưa có lệnh đồng bộ. Các lượt kiểm thử tiếp theo phát hiện thiếu trạng thái ở Admin, Chat trả thiếu metadata khi phòng chưa có máy và chưa có trạng thái cá nhân khi chưa chọn phòng.
- `php -d extension=gd vendor/bin/phpunit --filter KnowledgeTest --colors=never` đạt 15 test, 204 assertions. Có ca bổ sung sau đóng, thử khác người phụ trách, sai máy, tự duyệt khi chưa đủ, duyệt đúng, thu hồi khi mở lại, dữ liệu cũ, chạy đồng bộ lại, loại phiếu quá hạn và Chat chưa có thiết bị.
- `php -d extension=gd vendor/bin/phpunit --colors=never` đạt 377 test, 4532 assertions. GD bật riêng cho PHP CLI. SQLite bộ nhớ, giả lập provider và thông báo.
- `node --test tests/js/*.test.mjs tests/JavaScript/*.test.cjs` đạt 82 test. Kiểm tra cú pháp chat.js và knowledge.js đạt.
- `node tests/browser/knowledge-smoke.mjs` kiểm tra Chrome 1440 và 390 px cho 10 màn hình, có trạng thái chủ phiếu, chi tiết phiếu, bổ sung KTV và xử lý nguồn thiếu ở quản trị. Không tràn ngang, không có lỗi JavaScript trong các tình huống đã chạy. `node tests/browser/assistant-widget-smoke.mjs` và `node tests/browser/assistant-report-smoke.mjs` đều đạt. Ảnh từ dữ liệu giả ở `tài liệu cá nhân/kho-tri-thuc-su-co/kiem-thu-kb02/` trên máy local.
- MySQL local đã chạy `php artisan migrate --path=database/migrations/2026_12_23_180000_allow_incomplete_knowledge_sources.php` sau khi xem trước. Batch 44. Lệnh `php artisan knowledge:sync-closed --ticket=<mã-phiếu>` đã nhập đúng một nguồn. Chạy lại với --dry-run báo Eligible 0. Kiểm tra truy vấn và phần danh sách cá nhân trên dữ liệu local cho thấy chủ phiếu và KTV thấy mã phiếu, không thấy ghi chú trong danh sách. Admin thấy bản ghi trong needs_details. Phiếu vẫn closed, không đổi ghi chú và ảnh.
- `git -c core.safecrlf=false diff --check` sạch.

## Phần còn cần dữ liệu thực

H302 chưa có máy in được xác định, bước thực tế và cách kiểm tra. Ghi chú kết thúc không đủ dựng hướng dẫn. Không có bản xuất bản từ nguồn này cho tới khi KTV bổ sung và có kiểm duyệt. Chưa chạy provider thật, kiểm thử đồng thời MySQL hoặc nghiệm thu trên máy chủ bên ngoài.
