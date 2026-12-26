# MANAGER-PEERS-01 · Quản trị ngang cấp và xóa quản lý

Ngày 25/12/2026, theo yêu cầu người dùng: có thể cấp cho tài khoản khác quyền ngang ID 1; chỉ ID 1 được bảo vệ cố định, quản lý khác có thể bị xóa bởi người có quyền. [Chính sách và cách dùng](../docs/manager-account-permissions.md).

## CURRENT_CODE

- Vai trò Quản trị hệ thống được đưa vào danh sách gán của người đã có cấp hệ thống; tạo quản lý và cập nhật role_ids đồng bộ cờ is_system_admin. Endpoint permissions tương thích cũng đồng bộ vai trò/cờ. Cấp/thu hồi cấp hệ thống thu hồi phiên/token của người nhận.
- Quản trị hệ thống có mọi cơ sở đang hoạt động và cơ sở tạo mới. Quản lý thường chỉ có cơ sở được gán; không có assignment không tự nhận quyền toàn cục. Chỉ quản trị hệ thống can thiệp tài khoản hệ thống khác; chặn đường đổi mật khẩu, khóa và đổi loại qua quản lý thường.
- Permission manager.delete tách biệt manager.status, không tự cấp qua cờ legacy can_manage_manager_accounts. DELETE /api/admin/team/{user} xóa mềm, khóa, thu hồi token/session/remember token và ghi audit. ID 1/chính mình/ngoài cơ sở/tài khoản sai loại bị chặn ở backend; User model cũng chặn delete ID 1 theo event.
- Ticket, log, người báo và người xử lý giữ liên kết lịch sử với tài khoản đã xóa; job xóa tài khoản sinh viên chưa xác thực vẫn giữ hành vi purge vật lý cũ.
- Web có nút xóa/xác nhận và giải thích vai trò hệ thống. Flutter dùng can_delete_manager, hiển thị menu cho peer, ẩn ID 1 và tài khoản hiện tại, xác nhận trước DELETE; chọn được vai trò hệ thống.

## Kiểm chứng

- RED backend: SystemManagerDelegationTest ban đầu 5 fail / 1 pass; thiếu route DELETE, hệ thống chưa cho gán vai trò và endpoint permissions còn chặn nâng cấp.
- RED Flutter: 2 ca mới fail vì app đang ẩn menu của mọi tài khoản system admin. GREEN gồm thử xác nhận xóa peer, ID 1 không có menu và lựa chọn system role.
- Full Laravel cuối: `php artisan test --compact` → **403 passed / 4857 assertions**, SQLite :memory:, fake notification/HTTP; không dùng MySQL thật cho test.
- Các test phạm vi cũ dùng is_system_admin=true được đổi fixture sang quản lý thường có quyền tường minh: BuildingCampusCodeTest và hai nhánh KnowledgeTest. Giữ nguyên các assert từ chối ngoài cơ sở. RepairEvidenceTest gán cơ sở cho manager không có quyền ảnh để vẫn kiểm tra 403 ở authorization; người không được gán cơ sở nay bị scope 404. Không đổi expectation để che regression.
- `flutter test --no-pub` → **40 test đạt**; sau nhãn giải thích phạm vi vai trò, chạy lại manager_account_actions_test.dart 2 ca đạt. `node --check public/admin/assets/js/team.js` đạt. Build APK debug thành công, cài và mở trên Android AVD Medium_Phone_API_37.0.

## Database local

- Sao lưu helpdesk MySQL 3309: `storage/app/private/before-manager-delegation-20261225-111638.sql`, 235508 bytes. Không in credential vào log/chat.
- Xem SQL pretend rồi chạy riêng migration 2026_12_25_130000_add_manager_deletion: thêm users.deleted_at và permission manager.delete/pivot hệ thống; thành công.
- Kiểm tra chỉ đọc local: ID 1 protected=true, system_admin=true, có manager.delete, can_delete_self=false. DTO danh sách vai trò cho ID 1 có vai trò chứa access.manage. Số quản lý bị xóa local=0.
- Không tự nâng quyền, xóa hoặc khóa tài khoản thật nào trong phiên này. Các thao tác thay quyền/xóa được kiểm chứng bằng dữ liệu test.

## Giới hạn

### LOCAL-HTTP500-01

Người dùng gửi ảnh HTTP 500 tại `/Laravelpro/helpdesk/` lúc 11:10. Log Apache tại 11:10:20 và 11:10:39 xác nhận `SQLSTATE[42S22]: Unknown column users.deleted_at` khi tải người dùng trong phiên đăng nhập. Code SoftDeletes đã có nhưng thời điểm đó database chưa có cột.

Kiểm tra lại sau khi nhận ảnh: `php artisan migrate:status` báo migration `2026_12_25_130000_add_manager_deletion` Ran batch 39; `Schema::hasColumn('users', 'deleted_at')` true. Migration đã được áp dụng ở phần triển khai local bên trên; không chạy lại migration hoặc thay đổi dữ liệu tài khoản trong lần xử lý ảnh này.

HTTP smoke qua Apache `http://localhost:8888/Laravelpro/helpdesk`, không dùng Laravel test kernel:

- Khách: `curl.exe -sS -L ...` theo chuyển hướng trang chủ đến đăng nhập, HTTP 200.
- Phiên thử ID 1: `/` chuyển đến `/admin/index` 200; `/admin/index` 200; `/admin/pages/team` 200.
- Phiên thử ID 25 (ID trong log lỗi): `/` chuyển đến `/customer/index`, HTTP 200.
- Lần thử đầu nhập nhầm `/admin/team` trả 404; kiểm tra lại route đúng `/admin/pages/team` đạt 200. Đây là URL của phép thử, không sửa route ứng dụng.
- Tạo phiên thử tạm trong session store để xác minh GET, giữ cookie trong bộ nhớ và dọn phiên ngay sau bằng `finally`; không in cookie/key/token, không đổi quyền, mật khẩu hay thu hồi phiên thật.
- Không còn bản ghi lỗi Apache mới sau các lượt kiểm tra. Không sửa logic ứng dụng hoặc chạy lại toàn bộ unit test vì nguyên nhân là schema tại thời điểm ảnh; chưa thao tác trực tiếp tab Chrome của người dùng.

Chưa triển khai production hoặc push/commit. Xóa là xóa mềm để giữ hồ sơ; chưa có UI khôi phục và không giải phóng email lịch sử cho đăng ký mới. Quản trị hệ thống thật cần lựa chọn đối tượng và xác nhận thao tác; không suy diễn feature đã cấp cho một người cụ thể.
