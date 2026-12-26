# Quản trị hệ thống và xóa tài khoản quản lý

Chính sách cập nhật theo yêu cầu ngày 25/12/2026.

## Cấp quyền ngang tài khoản ID 1

Tại Đội ngũ → Cấp quyền/Gán vai trò, quản trị hệ thống hiện có chọn vai trò **Quản trị hệ thống** cho quản lý khác. Tạo quản lý mới trên web cũng có thể chọn vai trò này. Backend đồng bộ `users.is_system_admin` với vai trò chứa `access.manage`; không chỉ hiển thị tên vai trò. Quản trị hệ thống có toàn bộ quyền quản trị và phạm vi mọi cơ sở đang hoạt động, bao gồm cơ sở được tạo sau này.

Chỉ quản trị hệ thống mới cấp/thu hồi cấp hệ thống. Quản lý được ủy quyền `access.assign` không cấp được vai trò này và không được sửa mật khẩu, khóa, đổi loại hoặc xóa tài khoản hệ thống. Quản lý thường chỉ có phạm vi cơ sở đã gán; không được gán cơ sở thì không tự nhận toàn bộ cơ sở.

Để thu hồi cấp hệ thống, chọn lại vai trò thông thường phù hợp. Khi cấp/thu hồi cấp hệ thống, backend thu hồi token và phiên của người nhận để họ đăng nhập lại. Vai trò thường tiếp tục kết hợp với cơ sở được gán. Các cờ tương thích `can_manage_*` không tự cấp quyền xóa mới.

## Xóa quản lý

Quyền mới `manager.delete` — **Xóa tài khoản quản lý** — tách biệt `manager.status` (khóa/mở khóa). Có thể thêm quyền này trong Vai trò & phân quyền. Quản trị hệ thống nhận quyền này; quản lý thường phải được cấp tường minh và chỉ xóa quản lý thường trong phạm vi cơ sở mình quản lý. Chỉ quản trị hệ thống xóa được một quản trị hệ thống khác.

**ID 1 luôn được bảo vệ. Không được tự xóa tài khoản đang đăng nhập.** Các rào bảo vệ ID 1 hiện có cho khóa, thay vai trò và sửa tài khoản tiếp tục áp dụng.

Xóa tài khoản qua `DELETE /api/admin/team/{user}` đặt `users.deleted_at`, khóa tài khoản và thu hồi token/phiên/remember token. Tài khoản biến mất khỏi danh sách quản lý và không đăng nhập được. Bản ghi người dùng cùng liên kết lịch sử vẫn giữ để phiếu, nhật ký và người thực hiện không mất tên hoặc bị cascade xóa. Đây là xóa mềm để bảo toàn hồ sơ; không có API khôi phục hoặc xóa vật lý trong thay đổi này. Email cũ vẫn được giữ để tránh tái sử dụng nhầm danh tính lịch sử.

Web có nút Xóa quản lý và bước xác nhận. API đội ngũ trả `can_delete_manager`, app dùng cờ này cùng quyền của người đang đăng nhập; ID 1 và chính mình không có thao tác xóa. API kiểm tra lại toàn bộ điều kiện, không tin cờ gửi từ client.

## API liên quan

- GET `/api/admin/access-roles`: quản trị hệ thống xem được vai trò hệ thống để gán; người được ủy quyền chỉ thấy vai trò thông thường.
- PATCH `/api/admin/team/{user}/access-roles`: `role_ids` là các ID vai trò admin; backend đồng bộ cờ hệ thống.
- PATCH `/api/admin/team/{user}/permissions`: endpoint tương thích nhận `is_system_admin` và các cờ `can_manage_*`; chỉ quản trị hệ thống gọi được, đồng bộ vai trò hệ thống và cờ, không thay ID 1.
- DELETE `/api/admin/team/{user}`: 200 khi xóa thành công; 403 khi thiếu quyền/đối tượng hệ thống không được phép/ID 1/tự xóa; 404 khi ngoài phạm vi, sai loại hoặc đã xóa. Không xóa nhân viên qua route này.

Migration `2026_12_25_130000_add_manager_deletion` thêm `users.deleted_at` và permission `manager.delete`. Cần backup, áp dụng migration trước khi chạy code có SoftDeletes. Các tài khoản thật không được tự nâng quyền hoặc tự xóa khi triển khai; chỉ thao tác rõ ràng của người có quyền mới thay đổi chúng.
