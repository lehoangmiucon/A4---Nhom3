# Gói backend đồng bộ production · 26/12/2026

Theo yêu cầu tiếp tục cấu hình CI/CD, dùng env từ C:/edit/public_html và bổ sung các bảng/cột production còn thiếu. Phạm vi gói là các chức năng backend đã được yêu cầu và kiểm chứng local ở KB-MOBILE-01, MANAGER-PEERS-01, ATTACHMENT-RETENTION-01, cùng ca hồi quy nâng cấp schema. Không thay provider/model hoặc đóng gói lại Flutter.

## Gói ứng viên

- Nhánh `codex/helpdesk-production-sync` từ main `52592dff32a7e4f6dc372ad2a59ccd9a1646821c`, worktree riêng; không reset hoặc sửa nguồn người dùng. Danh sách thay đổi được chọn tường minh: code API kho tri thức mobile/draft/kết quả, phạm vi quản trị hệ thống và quyền manager.delete, giữ lịch sử khi xóa mềm, xóa ảnh report/repair sau 180 ngày từ khi đóng phiếu, thông báo ảnh đã hết hạn và scheduler nghiệp vụ.
- Hai migration 25/12 đi cùng code tương ứng, đưa tổng lên 63. Không tự cấp quyền cho tài khoản thật hoặc xóa ảnh/tài khoản khi chuẩn bị/kiểm thử. Dọn ảnh chỉ chạy khi có scheduler hoặc lệnh thực tế; Cron deploy không thay scheduler.
- Env, SQL backup, upload và dependency/cache máy không được chọn commit; production packager tiếp tục dùng allowlist/no-dev. Worker/activation/prepare component giữ nguyên bản đã cài trên hosting.
- Production đã áp dụng env đúng checksum, APP_KEY và DB settings so sánh trùng; APP_URL HTTPS, config:clear thành công. SQL backup người dùng cung cấp đã kiểm tra tĩnh theo CICD-02, chưa diễn tập restore. Receiver vẫn PAUSED theo workflow thao tác hiện tại và DEPLOY_ENABLED lần đọc cuối=false.

## Kiểm chứng

- Worktree: `php artisan test --compact --display-warnings --fail-on-warning`: 418 passed / 4923 assertions, 1 skip symlink Windows, 27.72s. SQLite :memory:, fake HTTP/notification. Lượt đầu thiếu .env mẫu nên có cảnh báo; bổ sung từ .env.example với override in-memory rồi chạy lại đạt, không sửa expectation hoặc tắt cảnh báo.
- `ProductionSchemaUpgradeTest` tái tạo đúng 50 migration cũ đã Ran, bỏ bốn support migrations và migration compatibility rỗng còn Pending; thêm dữ liệu user/ticket/assistant voice giả rồi migrate phần còn thiếu. Đạt 1 test / 36 assertions: đủ 8 bảng/12 cột, giữ dữ liệu cũ, backfill chat lifecycle, hai quyền mới và ràng buộc mã tòa nhà toàn cục. Không import bản SQL người dùng hoặc coi SQLite là bằng chứng MySQL/FK/restore đã đạt.
- JavaScript: 69/69, mã thoát 0. Python deploy: 17 cases, 8 passed / 9 skip trên Windows; các ca activation Linux phải kiểm tra tiếp bằng CI Ubuntu.
- Dependency cài từ composer.lock trong worktree, no-scripts; CLI local báo cấu hình TLS global có sẵn đang tắt và giải nén cache. Không thay cấu hình global, không đưa thiết lập này vào repo; GitHub CI/build cài độc lập và phải đạt trước merge/publish.
- HTTP công khai sau apply env: GET https://helpdesk.io.vn/up và / đều 200; chưa phải kiểm tra runtime phiên bản mới vì chưa deploy gói.

## Còn chờ

GitHub CI PHP 8.2/8.3/build của gói này, merge main, kiểm tra receiver/Cron, bật publish và xác nhận lần deploy thật qua PHP /up/deployment. Chưa đánh dấu RELEASED, chưa migrate production hoặc đổi public trong giai đoạn chuẩn bị này.
