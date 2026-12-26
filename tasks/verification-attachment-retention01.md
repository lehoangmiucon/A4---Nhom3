# ATTACHMENT-RETENTION-01 — 25/12/2026

Yêu cầu đã chốt: 180 ngày sau đóng phiếu, xóa file ảnh thật để thu hồi dung lượng, giữ phiếu và lịch sử. Đây là lát cắt retention ảnh phiếu, không thay toàn M8-02/backup/restore.

## Mã và kiểm thử

- Thêm config retention/hold IDs, command `tickets:purge-evidence` có dry-run và isolated; chỉ xử lý report/repair của phiếu closed đủ hạn, khóa và kiểm tra lại trạng thái trước xóa. Xóa cả bản repair legacy public; kiểm tra file thực không còn trước xóa row. Đường dẫn ngoài vùng upload/dùng chung bởi phiếu khác hoặc lỗi xóa được giữ.
- Migration chỉ thêm `tickets.evidence_purged_at`; các trang web khách/KTV/quản lý và chi tiết phiếu Flutter hiển thị thông báo thay vì liên kết ảnh đã bị xóa. Command ghi lịch sử hệ thống, không gửi thông báo cho người khác.
- RED: 6 test mới thất bại do chưa có command. GREEN đầu 6 tests / 40 assertions; thêm ca API/web sau đó 7 tests / 48 assertions. Toàn nhóm `php artisan test --filter="TicketEvidenceRetentionTest|RepairEvidenceTest|KnowledgeTest" --compact`: **40 tests / 464 assertions đạt**, SQLite :memory:, fake storage/HTTP/notification.
- `flutter test --no-pub test/assistant_handoff_test.dart`: 3 ca đạt, gồm thông báo ảnh hết hạn trong chi tiết phiếu sau khi cuộn. `flutter build apk --debug --no-pub` thành công. Pint đã định dạng command/config/migration/test.

## Môi trường local đã cấu hình

- Kiểm tra đúng MySQL helpdesk trên 127.0.0.1:3309; backup private `storage/app/private/before-evidence-retention-20261225-105943.sql`, 235333 bytes. Backup DB không sao chép file ảnh.
- Xem SQL `--pretend`: chỉ ALTER TABLE thêm timestamp null. Đã chạy riêng migration mới, không migrate:fresh, không sửa dữ liệu phiếu.
- `.env` local đặt retention 180 ngày. Dry-run: eligible=0, failures=0.
- Windows task `Helpdesk-TicketEvidenceRetention` đăng ký Ready; chạy ẩn lúc 02:15 hằng ngày, StartWhenAvailable, không chạy song song. Đã chạy thật command qua task: Removed=0, failures=0, LastTaskResult=0; lần xác nhận 25/12/2026 11:02:29, NextRunTime 26/12/2026 02:15. Không có ảnh thật nào đủ hạn nên lần kiểm tra không xóa ảnh thật; hành vi xóa vật lý được kiểm chứng bằng fake storage trong test.
- Laravel Scheduler cũng khai báo giờ tương ứng; không chạy schedule:run toàn bộ để tránh kích hoạt các công việc khác ngoài nhiệm vụ.

## Giới hạn vận hành

Task local yêu cầu Windows đang đăng nhập, máy và MySQL hoạt động. Production chưa được triển khai/cấu hình cron từ phiên làm việc này. Các bản backup ảnh bên ngoài/replica/CDN/download không nằm trong phạm vi command. Phiếu khiếu nại cần đưa ID vào hold list trước hạn vì hệ thống chưa có trạng thái dispute riêng. Không đánh dấu RELEASED cho production.
