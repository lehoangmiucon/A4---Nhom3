# Kiểm chứng Android AI/Voice local — 25/12/2026

## Phạm vi và phiên bản

- Backend `helpdesk` nhánh `main`: `2e968ea`; sau `git fetch origin main`, local và remote không lệch commit. Không thay đổi code backend.
- Flutter `apphelpdesk` nhánh `mobilehelpdesk`: nền `f7307f8`; các chỉnh sửa mobile trong working tree chưa commit/push.
- CURRENT_CODE: app debug trỏ `http://localhost:8888/Laravelpro/helpdesk/api`, dùng Apache XAMPP và `adb reverse tcp:8888 tcp:8888` trên Android AVD `Medium_Phone_API_37.0`. Bản release vẫn trỏ HTTPS production.

## Database và API

- Khởi động MySQL XAMPP trên cổng `3309`. `php artisan migrate:status --no-ansi`: 61 migration đã chạy, 0 pending; không chạy migration hoặc sửa dữ liệu.
- Kiểm tra schema MySQL chỉ đọc: `voice_sessions`, `knowledge_guides`, `knowledge_attempts` cùng các cột Voice/AI trong `conversations`, `tickets` đều có; `knowledge_guides.equipment_id` nullable.
- Apache local trên `127.0.0.1:8888`: `/Laravelpro/helpdesk/api` trả 200; API chat và `POST /Laravelpro/helpdesk/mobile/voice-session` không đăng nhập trả 401 đúng yêu cầu xác thực.
- Kiểm tra không đăng nhập trên production: `POST /mobile/voice-session` trả 404; `POST /api/chat/assistant` trả 401 và `GET /api/chat/assistant` trả 405. Các trạng thái này là quan sát tại thời điểm kiểm tra, không thay kiểm thử sau triển khai.

## Kiểm thử và giới hạn

- `php artisan test --filter=MobileVoiceSessionTest --compact`: 4 test, 25 assertions đạt; SQLite bộ nhớ, không gọi AI thật.
- `php artisan test --filter=AssistantContinuityTest --compact`: 29 test, 332 assertions đạt; SQLite bộ nhớ, HTTP provider giả.
- `flutter test --no-pub`: 32 test đạt, gồm mã `client_id` giữ nguyên khi gửi lại AI Chat cùng payload.
- `flutter build apk --debug --no-pub` thành công; APK có URL Apache local, cài và mở trên Android AVD chính thức. Đã xác nhận `adb reverse` hoạt động. Các sửa giao diện chat trước đó (bong bóng theo nội dung, chữ lớn hơn, menu ba chấm) có trong APK.
- Chưa đăng nhập bằng tài khoản local trên AVD để kiểm chứng phiên thật, quyền microphone, Gemini Live hoặc bàn giao phiếu trên thiết bị. Không gọi API model trả phí. Production chưa được triển khai từ checkout này; route Voice production vẫn 404 tại thời điểm kiểm tra.

## Bước nghiệm thu còn lại

Đăng nhập app trên AVD bằng tài khoản Helpdesk local, mở AI Chat và Voice, cấp quyền microphone rồi kiểm tra phiên và phiếu bằng dữ liệu thử được phép. Sau đó triển khai backend tương ứng lên production theo quy trình phát hành và kiểm tra lại contract trên HTTPS. Không đánh dấu M6 hoặc RELEASED chỉ từ unit test/build APK.

## Kiểm tra trực tiếp sau đăng nhập

- Đã tái hiện URL production lưu trong secure storage ghi đè URL local. Test `api_environment_test.dart` RED đúng URL cũ; GREEN 2 ca sau khi ưu tiên cấu hình debug local, giữ token cùng backend và xóa token/cơ sở khi chuyển backend. APK đã dựng/cài/mở lại; log runtime xác nhận URL Apache local.
- Các lần gọi thực tế trên AVD trả `POST /mobile/voice-session` 204, mở Voice WebView và tạo phiên Voice 200. Quyền Android RECORD_AUDIO được cấp. Đây là tiến triển sau checkpoint ở trên.
- Khi người dùng báo Voice chưa trả lời, kiểm tra chỉ đếm phụ đề nguồn voice của hai phiên gần đây cho thấy có tin assistant, chưa có tin user; không xuất nội dung thoại. Đã bật đầu vào mic máy tính bằng `adb -s emulator-5554 emu avd hostmicon` (OK). Cần người dùng nói lại trong cuộc gọi để xác nhận thu tiếng và phát phản hồi; chưa kết luận lỗi âm thanh được giải quyết hoàn toàn.
