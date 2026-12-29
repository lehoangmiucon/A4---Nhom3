# STUDENT-REPORT-EVIDENCE-01 — 29/12/2026

## Phạm vi và kết quả

Theo yêu cầu người dùng, sinh viên không được gửi phiếu sự cố nếu thiếu thông tin bắt buộc hoặc ảnh minh chứng. API POST /api/tickets và dịch vụ tạo phiếu kiểm tra student theo tài khoản đăng nhập: 1–5 ảnh thật, mỗi ảnh tối đa 5 MB; bỏ trống/rỗng/null/tệp giả ảnh/vượt giới hạn trả 422 trước tạo phiếu, lịch sử hoặc thông báo. Địa điểm, danh mục, tiêu đề và mô tả tiếp tục là bắt buộc. Các trường liên hệ, ưu tiên và tóm tắt AI giữ contract hiện có.

Form web đánh dấu ảnh bắt buộc. Xóa ảnh cuối hoặc chọn ảnh bị từ chối không được tính là đã đủ minh chứng. Khi trình duyệt thiếu DataTransfer, chỉ bỏ preview, giữ ô tải file native có required hoạt động. Form Flutter chặn thiếu ảnh trước khi upload, thông báo tiếng Việt, giữ draft để bổ sung; các fixture gửi nháp hợp lệ được thêm ảnh.

Rà toàn bộ hai chỗ tạo Ticket trong mã: ngoài TicketController còn TicketCreationService cho support-conversations cũ. Đường bàn giao text-only của student hiện giữ hội thoại/receipt, trả lời cần mở form để thêm ảnh và không tạo ticket/report/thông báo. Retry cùng key giữ kết quả. Teacher/staff/admin giữ chính sách ảnh tùy chọn khi gửi mới. Các phiếu/ảnh cũ, quyền sửa phiếu và chính sách retention hiện có không bị thay đổi.

## RED → GREEN thực tế

- Trước sửa, 3 ca POST thiếu attachments/[]/null mong 422 nhưng nhận 201; log private student-evidence-red.log. Fixture ban đầu thiếu quyền cơ sở ở vai trò staff/admin đã được sửa đúng membership/role, không nới quyền runtime.
- Kiểm thử Flutter mới trước sửa cho thấy vẫn gửi complete draft khi chưa có ảnh, thay vì giữ form; student-evidence-flutter-red.log.
- StudentReportEvidenceTest GREEN: 15 tests / 76 assertions; thiếu ảnh/thông tin, ảnh thật, tệp giả, 6 ảnh, ảnh >5 MB, vai trò khác, form required, service guard và legacy handoff/retry.
- Full Laravel cuối: `php vendor/bin/phpunit --colors=never` → 441 tests / 5056 assertions, 1 Windows symlink skip (440 đạt), 32.319 s. SQLite :memory:, fake storage/notification/provider, không dùng MySQL thật.
- `node --test tests/js/*.test.mjs` → 76/76 đạt.
- `node tests/browser/student-report-evidence-smoke.mjs` → 8/8 trường hợp student/teacher × 390/1440 px × preview/native fallback. Kiểm tra native form submission thiếu ảnh bị chặn, bổ sung được gửi, bỏ ảnh cuối bị chặn lại, loại ảnh quá lớn và giữ draft; không gửi request tới server.
- `node tests/browser/assistant-report-smoke.mjs` → 6/6 nháp chat/voice/unsaved/unknown/edit/manual đạt. Fixture có ảnh theo contract mới, không bỏ check category/consent/summary hiện có.
- Flutter `flutter test --no-pub --reporter expanded` → 70/70 đạt, 12 s. Test mới xác nhận không upload khi thiếu ảnh rồi gửi thành công sau chọn ảnh, nội dung giữ nguyên; hai bài handoff cũ thêm ảnh thật qua picker giả. Fixture upload chụp bản sao danh sách ảnh để không bị photos.clear sau thành công làm sai kết quả.
- `git diff --check` các file liên quan đạt. Logs riêng tại storage/app/private/qa-web-mobile01/student-evidence-*.

## Giới hạn và phát hành

Chỉ sửa local; chưa commit/push main hoặc mobilehelpdesk, chưa deploy server và chưa build/upload APK mới cho thay đổi này. App Drive 1.0.7+8 hiện có chưa chứa kiểm tra client mới. Không đổi migration/schema/env, không gọi Gemini/OpenAI trả phí, không gửi email/push/OTP thật. Chưa UAT ảnh thiết bị thật hoặc ảnh chất lượng thấp; kiểm tra định dạng/giới hạn không chứng minh ảnh thực sự mô tả đúng sự cố. Luồng sinh viên tự xóa/thay ảnh khi sửa phiếu đang new vẫn theo chính sách cũ, ngoài yêu cầu gửi mới.

Nguồn task/trạng thái duy nhất: [todo](todo.md). Contract: [mobile-api](../docs/mobile-api.md), [AI-03](<../docs/tài liệu AI/03_DU_LIEU_VA_API.md>), [quy tắc nghiệp vụ](<../docs/tài liệu AI/11_QUY_TAC_NGHIEP_VU.md>).

## Ứng viên phát hành theo yêu cầu người dùng

Người dùng đã yêu cầu merge main và triển khai server sau khi kiểm tra. Gói này gồm cả STUDENT-SINGLE-REPORT-01: tổng quan chỉ giữ nút Báo sự cố mới, bỏ khối trùng và link tạo phiếu trong empty state; Chrome kiểm tra 4 trường hợp có/chưa có phiếu tại 390/1440 px đã đạt. Baseline main 4f58d96; chưa thêm migration. Các câu chưa push/deploy ở trên là checkpoint trước phát hành; chỉ ghi DEPLOYED sau CI và PHP identity khớp.
