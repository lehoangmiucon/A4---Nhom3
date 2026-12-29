# APP-DOWNLOAD-108 — 29/12/2026

Người dùng yêu cầu thay link cũ trong nút tải, vì file 1.0.7 đã vào thùng rác. Baseline main/live trước thay đổi: `86dd6965d21a1ece558abe89b62af39627ac8668`.

- Link mới: https://drive.google.com/file/d/1uaengeFkLxtGD0a2CheO1nW7NU0qHIdg/view?usp=sharing
- APK công khai đã stream toàn bộ: HTTP200 application/octet-stream; 76,000,535 bytes; SHA256 `15569f074e0e5cae15ae8079edfff30d69c47ea1d2cefeed261dab7928ceeee4`, khớp chính xác bản 1.0.8+9 vừa build và xác minh chữ ký; API https://helpdesk.io.vn/api.
- Partial chung dùng cho đăng nhập và tài khoản các vai trò. Chỉ đổi href, giữ target/rel và giao diện; không đổi schema, env hay logic báo sự cố đã triển khai tại 86dd696.
- Kiểm tra Blade render/href trước push; pipeline PHP8.2/8.3, JavaScript, deployment safety và build trước merge/deploy. Chỉ ghi DEPLOYED khi PHP /up/deployment khớp revision/release và HTML live chứa link mới, không còn link cũ.
- Bằng chứng checksum: storage/app/private/qa-web-mobile01/drive-108-verification.json; không đọc tài khoản Drive, không đưa khóa hoặc cấu hình vào Git.
