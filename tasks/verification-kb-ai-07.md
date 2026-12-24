# KB-AI-07 · Từ Voice đã giải quyết đến màn hình quản trị

Ngày 24/12/2026, nhánh tri-nguyen, HEAD e91af34 cùng các thay đổi trước đó trong workspace. Chỉ kiểm tra web. Mốc [KB-AI-06](verification-kb-ai-06.md) có 431 ca PHP, 5.240 xác nhận và 82 ca JavaScript. Các ca lưu nguồn từ trợ lý khi đó dùng Chat chữ. Kiểm tra đồng bộ Voice trước đó chưa chứng minh có nguồn trong quản trị.

## Tái hiện và nguyên nhân

Phiên Voice #31 ở dữ liệu local đã đóng với trạng thái RESOLVED. Có phòng đã xác nhận, chưa có máy đang hoạt động kèm loại. Không có tin nào mang metadata.knowledge và không có nguồn chat cho phiên này. Web cũ chỉ hỏi xác nhận bước khi tin cuối có metadata.knowledge. Voice lưu phụ đề và thông tin vị trí theo cách khác. Đóng thành công khi không chọn bước chỉ cập nhật trạng thái phiên.

- Trước khi sửa, chạy PHPUnit với `--filter test_closing_voice_with_confirmed_step` trả 422 cho bước đúng ở lượt trước câu hỏi cuối. Bốn ca đầu của VoiceKnowledgeSessionTest gặp 404 vì chưa có đường dẫn gửi bổ sung.
- `node tests/browser/knowledge-smoke.mjs` dừng ở kiểm tra thiếu nút gửi trong lịch sử Voice. Kiểm tra trạng thái đã gửi khi mở lại phiên cũng nhận null thay vì false trước khi thêm trường vào phản hồi.
- Trong lần thử chuyển tài khoản, Sanctum trong tiến trình kiểm thử vẫn giữ người dùng cũ. Bài thử tách guard, kiểm tra chính xác tài khoản mới và yêu cầu đọc tin bị từ chối 403 trước khi kiểm tra quyền GET và POST nguồn đều bị từ chối 404.
- Kiểm thử bổ sung phát hiện danh sách chưa hiện mã phiên, còn cho chọn câu cảm ơn và bước sau cảnh báo mùi khét. Chrome cũng bắt được lần nút Gọi hiển thị khi phiên chưa đồng bộ xong. Sau khi sửa, chỉ cho bấm khi tạo phiên xong.

## Kiểm tra từ giao diện tới dữ liệu

`node tests/browser/voice-knowledge-web.mjs` chạy Chrome headless qua loopback với Laravel HTTP kernel, SQLite :memory:, cookie và CSRF. Trình duyệt đăng nhập tài khoản sinh viên mẫu, tạo phiên, lấy phòng, lưu hai lượt Voice và kết thúc. Chọn Đã giải quyết ngay khi kết thúc, chỉ đóng phiên, tải lại lịch sử và chọn đúng một bước trước câu hỏi kết thúc. Đổi sang tài khoản quản trị mẫu, kiểm tra cùng mã phiên trong danh sách và chi tiết. Không thấy câu riêng của người dùng hoặc địa chỉ email mẫu ở chi tiết. Sau sửa nút Gọi, chạy liên tiếp ba lần đều thành công.

Ảnh của lần chạy thứ ba dùng **phiên mẫu #1**, không phải dữ liệu người dùng.

1. [Chọn loại máy và bước đã giúp khắc phục](evidence/kb-ai-07/selection.png)
2. [Xác nhận đã gửi vào Cần bổ sung](evidence/kb-ai-07/submitted.png)
3. [Danh sách quản trị có mã phiên và phòng](evidence/kb-ai-07/admin-list.png)
4. [Đối chiếu nội dung bước trong quản trị](evidence/kb-ai-07/admin-detail.png)

Tệp thử thay phần kết nối âm thanh của LiveCall bằng lời thoại mẫu và giả lập token Gemini. Các lệnh lưu lượt, kết thúc, đóng phiên, xem lịch sử, gửi nguồn và mở trang quản trị đi qua Laravel. Không gọi Gemini trả phí trong KB-AI-07.

## Kết quả chạy lại

| Lệnh | Kết quả |
| --- | --- |
| `php -d extension=gd vendor/bin/phpunit --do-not-cache-result --colors=never --fail-on-risky --fail-on-skipped --fail-on-warning` | 438 ca, 5.420 xác nhận. Thêm `--order-by=random --random-order-seed=20261224` cũng đạt 438 ca, 5.420 xác nhận. |
| Cùng lệnh PHP với `--filter VoiceKnowledgeSessionTest` | 7 ca, 156 xác nhận. Gồm có máy, thiếu máy, quyền chủ phiên, ngăn trùng, không đổi thời gian đóng, thay đổi phòng và máy, nội dung không hợp lệ và quản trị. |
| `node --test --test-reporter=spec tests/js/*.test.mjs tests/JavaScript/*.test.cjs` | 82 đạt, 0 lỗi, 0 bỏ qua. |
| `node tests/browser/knowledge-smoke.mjs` | Chrome 1440 và 390 px, trang Blade với API mô phỏng. Thử Chat, mở lại Voice từ lịch sử, gửi thiếu lựa chọn rồi sửa và gửi thành công, ẩn nút đã gửi. |
| `node tests/browser/assistant-widget-smoke.mjs`, `node tests/browser/assistant-report-smoke.mjs`, `node tests/browser/mobile-voice-smoke.mjs` | Mã thoát 0. Kiểm tra widget, bàn giao phiếu và giao diện Voice web ở màn hình hẹp. |
| `php artisan route:list --path=api/chat/conversations`, `git diff --check` | Có cả GET và POST knowledge. Không có lỗi khoảng trắng. Git có cảnh báo chuẩn hóa CRLF. |

## Trạng thái local và giới hạn

Đọc MySQL local trong `START TRANSACTION READ ONLY` rồi `ROLLBACK`. Với quyền chủ phiên, KnowledgeChat::choices trả 9 dòng qua bộ lọc, 7 loại, 0 máy và submitted=false cho #31. Đây chỉ là số dòng có thể chọn. Không kết luận dòng nào đã giúp khắc phục. Không ghi, tự chọn bước, di chuyển dữ liệu hoặc đưa phụ đề thật vào tài liệu. Máy chủ 127.0.0.1 cổng 8000 trả HTTP 200 cho chat.js có bản sửa và 401 cho GET knowledge khi chưa đăng nhập.

Chưa kiểm tra cuộc thoại Gemini Live với mic thật, tải đồng thời trên MySQL, UAT hoặc môi trường triển khai. Không có migration mới. Phiên thật chỉ có nguồn khi chủ phiên chọn đúng bước và xác nhận. Phòng chưa có máy sẽ chuyển Cần bổ sung. Sau khi có máy cần người duyệt kiểm tra trước khi chia sẻ.
