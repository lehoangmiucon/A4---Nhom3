# App Helpdesk

Ứng dụng Flutter Android/iOS cho các vai trò customer (student/teacher), staff và admin. App gọi trực tiếp API của Laravel Helpdesk; token Sanctum được lưu bằng secure storage.

## Server mặc định: production

Cả debug và release mặc định gọi `https://helpdesk.io.vn/api`. Chạy `flutter run` hoặc `flutter build apk --debug` bình thường để dùng server thật. Cấu hình localhost/LAN đã lưu từ bản cũ được thay bằng production; token và cơ sở của môi trường cũ được bỏ để đăng nhập đúng tài khoản server. Đăng nhập production đang lưu vẫn được giữ nếu máy chủ không đổi.

Trong cuộc gọi Voice, bấm biểu tượng ảnh, chọn JPG/PNG/WebP tối đa 5 MB, xem trước rồi bấm **Gửi ảnh**. Ảnh được xử lý thành JPEG có giới hạn trước khi gửi vào chính phiên Live; thư viện ảnh không tự kết thúc cuộc gọi. Cần cài APK mới để nhận sửa đổi vòng đời file chooser Android. Khóa AI chỉ nằm ở backend.

## Thử local có chủ đích trên Android Emulator

Backend web và app dùng chung API Laravel. Chỉ dùng `--dart-define=HELPDESK_API_BASE_URL=...` khi cố ý thử môi trường khác. Voice cần route `POST /mobile/voice-session`. Để thử code mới ở local:

1. Khởi động MySQL theo cấu hình Laravel và kiểm tra `php artisan migrate:status` trong thư mục `helpdesk`.
2. Bật Apache XAMPP trên cổng `8888`; kiểm tra `http://localhost:8888/Laravelpro/helpdesk/api` trả phản hồi.
3. Mở Android Virtual Device chính thức, xác nhận tên bằng `adb -s emulator-5554 emu avd name`. Nối API bằng `adb -s emulator-5554 reverse tcp:8888 tcp:8888`.
4. Trong thư mục `apphelpdesk`, chạy:

```powershell
flutter run -d emulator-5554 --dart-define=HELPDESK_API_BASE_URL=http://localhost:8888/Laravelpro/helpdesk
```

Để tạo APK local thay cho `flutter run`:

```powershell
flutter build apk --debug --dart-define=HELPDESK_API_BASE_URL=http://localhost:8888/Laravelpro/helpdesk
adb -s emulator-5554 install -r build/app/outputs/flutter-apk/app-debug.apk
```

Đăng nhập bằng tài khoản của database **local**. Token từ máy chủ production không dùng được với backend local. URL `localhost` ở app chỉ tới Laravel nhờ `adb reverse`; phải nối lại sau khi ADB hoặc emulator khởi động lại. Khóa AI/Voice chỉ nằm ở backend. Không đưa khóa vào `--dart-define`, app hay Git.

Để chạy trên điện thoại thật hoặc phát hành, dùng HTTPS và backend có các route AI/Voice tương ứng; không dùng URL `localhost` của emulator.

## Bản Android 1.0.8+9 — 29/12/2026

Cập nhật source 1.0.8+9 (29/12/2026): sinh viên phải thêm ít nhất một ảnh minh chứng trước khi gửi phiếu; form giữ nguyên nội dung khi thiếu ảnh. Quy tắc bắt buộc ảnh cũng được kiểm tra ở API. Full Flutter 70 kiểm thử đạt. Thay đổi native/Flutter cần build và cài APK mới; file Drive 1.0.7+8 trước đó không tự được thay thế khi push source.

APK chia sẻ: `build/app/outputs/flutter-apk/app-release.apk`. Build production bằng:

```powershell
flutter build apk --release --no-pub --dart-define=HELPDESK_API_BASE_URL=https://helpdesk.io.vn
```

Bản này đã rà với web: thêm các trường cách khắc phục/kết quả kiểm tra và chọn thiết bị khi KTV hoàn tất phiếu; thêm xác nhận phòng/cơ sở, đóng/hủy phiên AI, ghi nhận rõ bước đã giúp khắc phục và mở nháp báo sự cố. Giữ nội dung đang soạn khi bấm thao tác nhanh. AI voice kèm ảnh, kho tri thức, quyền quản lý, phạm vi cơ sở và các chức năng cũ vẫn dùng chung API production. Soạn/duyệt hướng dẫn và định nghĩa bộ quyền chi tiết thực hiện trên web; app gán các vai trò backend cho phép.

QA trước đó đã sửa lỗi rời chat khi mất mạng, giao diện bàn phím/màn hình ngang, báo lỗi xác thực voice và chuyển riêng từng Set-Cookie sang WebView. Bộ kiểm thử mới nhất có 70 ca Flutter đạt; lần analyzer toàn app trước đó có 0 lỗi biên dịch, còn 10 cảnh báo và 141 gợi ý style. APK 1.0.7+8 đã được kiểm tra version/chữ ký, không bật debuggable; instrumentation Android thật với cookie giả xác nhận giữ đủ cookie đăng nhập sau sửa. Chưa UAT cuộc gọi Gemini/mic, thư viện ảnh hoặc push thật trên thiết bị. CI/CD Laravel không tự cập nhật APK đã cài; native/Flutter thay đổi cần cài bản APK mới.

## Chức năng

- Đăng nhập, đăng ký sinh viên + xác thực OTP, quên/đổi mật khẩu.
- Dashboard, hồ sơ, thông báo.
- Customer: gửi phiếu kèm ảnh, quét QR phòng, xem/lọc/sửa phiếu đang chờ.
- Staff: phiếu được giao, phiếu do bản thân báo, lịch, xác nhận lịch, gửi tiến độ/ảnh sửa chữa.
- Admin: dashboard/báo cáo, phiếu, phân công, đóng/mở lại, lịch, danh mục, tài khoản/đội ngũ, tòa nhà/phòng.
- AI: chat với Trợ lý Helpdesk, lịch sử phiên, gọi Voice bằng giao diện web đã xác thực và chuyển nháp phiếu sang form Flutter.

- Kho tri thức: mở biểu tượng sách ở thanh trên; chọn cơ sở/phòng/thiết bị hoặc quét QR, xem hướng dẫn đã duyệt, xác nhận từng bước và chuyển thông tin sang phiếu nếu vẫn còn lỗi. Dùng cùng API `/api/knowledge` và dữ liệu với web; duyệt/biên tập thực hiện trên web.

## Build APK debug

Lệnh: flutter build apk --debug

APK đầu ra: build/app/outputs/flutter-apk/app-debug.apk.

## Giới hạn tích hợp hiện tại

- App có mã tích hợp Firebase Messaging/đăng ký thiết bị và đọc thông báo lưu trong API; cấu hình và delivery FCM/APNs thực tế chưa được xác nhận trong lần rà APK này.
- Backend local cần MySQL chạy đúng cổng trong `.env`; kiểm tra `php artisan migrate:status` trước khi đăng nhập hoặc thử AI.
- iOS build cần macOS/Xcode. Khi chạy trên iPhone, cấu hình máy chủ HTTPS có thể truy cập từ điện thoại.
