# KB-01 · Kho tri thức sự cố trên web

Ngày 23/12/2026. Trạng thái DONE_CODE trên workspace hiện tại. Đã cài schema trên MySQL local. Chưa xác minh staging hoặc production.

## Cách sử dụng

1. Đăng nhập quản trị hệ thống. Trong **Địa điểm & thiết bị**, mở chi tiết phòng và đăng ký từng thiết bị có thật, chọn đúng danh mục, dùng tên phân biệt được trên thực địa. Khi thay máy, ngừng sử dụng máy cũ rồi tạo thiết bị mới. Quản trị được ủy quyền cần `location.edit` cho thiết bị và `knowledge.review` cho kiểm duyệt.
2. KTV mở phiếu được phân công, xác nhận lịch, bắt đầu xử lý. Khi sửa thành công, chọn thiết bị, ghi từng bước và kết quả kiểm tra, kèm ghi chú và ảnh như quy trình cũ. Quản lý xác nhận hoàn tất phiếu.
3. Vào `/admin/pages/knowledge` → Chờ duyệt. Kiểm tra nguồn, có thể dùng AI viết lại, bổ sung điều kiện và cách kiểm tra, xác nhận an toàn rồi duyệt. Mở lại phiếu sẽ thu hồi bài của phiếu đó.
4. Người dùng vào `/customer/knowledge`, nhân viên vào `/staff/knowledge`. Chọn cơ sở, phòng, thiết bị. Kiểm tra hướng dẫn, xác nhận từng bước. Có thể mở Chat, tìm bằng AI hoặc mở phiếu. Khi Chat đã xác nhận phòng và có bước thích hợp, người dùng chọn Đã giải quyết và xác nhận dòng thực sự giúp khắc phục để tạo nguồn chờ duyệt. Chỉ đóng phiên sẽ không tạo bài.
5. Nếu thiếu thiết bị, thiếu bài duyệt hoặc AI không hoạt động, biểu mẫu báo sự cố vẫn dùng được. Không có chức năng tự đăng bài.

## Bằng chứng

| Kiểm tra | Kết quả |
| --- | --- |
| Trước khi sửa, `php vendor/bin/phpunit --colors=never` | 362 test, 4315 assertions, một lỗi nền do CLI chưa bật GD trong TicketProgressNoteViewTest |
| RED, `php -d extension=gd vendor/bin/phpunit --filter KnowledgeTest --colors=never` | Ban đầu thiếu model và route, trang trả 404 và thiếu thiết bị trên phiếu. Các lượt sau tái hiện thiếu metadata Chat, thiếu revise, 19 truy vấn hướng dẫn cho 19 máy và lỗi 404 của lần thử bị thu hồi. |
| GREEN, `php vendor/bin/phpunit --filter KnowledgeTest --colors=never` | 11 test, 120 assertions. Trường hợp 19 thiết bị kiểm tra giới hạn 3 truy vấn tới knowledge_guides. |
| `php -d extension=gd vendor/bin/phpunit --colors=never` | 373 test, 4448 assertions đạt. GD bật riêng cho lệnh. SQLite :memory: và HTTP giả. |
| `node --test tests/js/*.test.mjs tests/JavaScript/*.test.cjs` | 82 đạt. Đã sửa hồi quy lựa chọn phòng của biểu mẫu cũ. |
| `node tests/browser/knowledge-smoke.mjs` | Chrome 1440 và 390 px, 6 trang mỗi kích thước. Render từ Blade với fixture SQLite, API trình duyệt giả. Không tràn ngang hay có lỗi JavaScript được bắt. Kiểm tra mở Chat kèm phòng, liên kết bài, xác nhận bước giúp khắc phục và dữ liệu phiếu nháp. |
| `node tests/browser/assistant-widget-smoke.mjs`, `node tests/browser/assistant-report-smoke.mjs` | Widget đạt cả hai kích thước. 6 tình huống biểu mẫu cũ đều đạt. |
| `php artisan migrate --path=database/migrations/2026_12_23_160000_create_incident_knowledge.php` | Đã chạy sau khi kiểm tra --pretend và xác nhận máy chủ MySQL local. migrate:status báo batch 43. Có 44 quyền, 0 thiết bị, 0 hướng dẫn, 0 lượt thử tại thời điểm kiểm tra. Không thêm dữ liệu minh họa vào MySQL. |
| GET ba URL trên cổng 8000 khi chưa đăng nhập | Cả ba chuyển đến /auth/login với HTTP 302. |

Ảnh kiểm thử dùng dữ liệu giả nằm trong `tài liệu cá nhân/kho-tri-thuc-su-co/kiem-thu-web/` trên máy này. Trình duyệt dùng hồ sơ tạm bên ngoài sandbox vì tiến trình GPU bị lỗi trong sandbox.

## Giới hạn

Chưa gọi provider thật, chưa đo độ chính xác nội dung, chưa thử tải đồng thời MySQL hoặc UAT bằng tài khoản thật. Tìm kiếm dùng điều kiện, từ khóa và lựa chọn ID qua API AI. Bước thành công do người dùng xác nhận, không có cảm biến xác minh. Bộ lọc mẫu không bảo đảm phát hiện mọi thông tin cá nhân hoặc nguy cơ. Cần duyệt chuyên môn trước khi xuất bản. Chưa bổ sung màn hình Flutter riêng, chưa triển khai lên máy chủ bên ngoài.
