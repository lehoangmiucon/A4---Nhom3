# APP-DOWNLOAD-107 — 27/12/2026

Theo yêu cầu người dùng, thay liên kết tải APK trong partial dùng chung cho trang đăng nhập và tài khoản web. Baseline main/live trước triển khai: `2d057fd1222d5aacaaf3f915be61d652bcd558e1`. Chỉ đổi href; không đổi hành vi AI, API, schema, cấu hình production hoặc source Flutter.

## APK được xác minh

- URL: https://drive.google.com/file/d/1JB9aebuV5QcXyjwettpeCv7Ce7lROnNO/view?usp=sharing
- Truy cập công khai không đăng nhập: view HTTP 200, title app-release.apk; download HTTP 200 application/octet-stream, ZIP magic hợp lệ.
- Stream toàn bộ 76,000,531 bytes và so SHA-256 với APK local 1.0.7+8 đã build/cài/test: `6c0ef95770bffb869a0215b73f7fdffb5f44273850fe899f311311af1a38b141`, khớp tuyệt đối. API https://helpdesk.io.vn/api.
- QA trước đó: 424 PHP / 4971 assertions (1 Windows skip), 76 JS, 8 browser suite, 69 Flutter; sửa chat/voice handshake/cookie Android đã kiểm chứng. Không gọi provider trả phí hoặc gửi OTP/push thật.
- Chưa UAT production theo vai trò, mic/Gemini/ảnh thật hoặc push delivery. Certificate release hiện giữ debug certificate của dự án để tương thích cập nhật; không coi toàn hệ thống đã nghiệm thu 100%.

## Scheduler và triển khai

Ảnh cPanel mới do người dùng cung cấp hiển thị successfully added và hai dòng: deploy `*/5 * * * *`; Scheduler `* * * * *`, PHP83 gọi helpdesk-deploy/current/artisan schedule:run, log private scheduler.log. Xác nhận cấu hình đã được thêm qua UI; chưa nhận log thực thi, không khẳng định job xóa ảnh đã chạy. Precheck trước đó đủ 6 tác vụ và dry-run 0 eligible / 0 failures / 180 days.

Kiểm chứng lần thay link này: so diff chỉ một href, render Blade và kiểm tra HTML. CI/CD hiện có sẽ kiểm thử PHP8.2/8.3, JS/deployment safety và build trước publish. Chỉ ghi DEPLOYED sau /up/deployment khớp revision/release và HTML live chứa link mới.
