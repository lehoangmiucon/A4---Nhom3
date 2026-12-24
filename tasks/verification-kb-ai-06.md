# KB-AI-06 · Rà soát Kho tri thức và Trợ lý AI trên web

Ngày 24/12/2026. Nhánh tri-nguyen, HEAD e91af34, có sẵn thay đổi KB-04 và KB-05 chưa commit. Kết quả thuộc workspace này. Chưa triển khai.

## Phạm vi và kết quả

| Kiểm tra | Bằng chứng |
| --- | --- |
| PHP trước khi sửa | `php -d extension=gd vendor/bin/phpunit --do-not-cache-result --colors=never` đạt 398 ca, 4.896 xác nhận. |
| PHP sau khi sửa | Cùng lệnh thêm `--fail-on-risky --fail-on-skipped --fail-on-warning` đạt 431 ca, 5.240 xác nhận. Thêm `--order-by=random --random-order-seed=20261224` cũng đạt 431 ca, 5.240 xác nhận. PHP 8.3.36, PHPUnit 11.5.57, SQLite trong bộ nhớ, HTTP giả lập. |
| Phiên Laravel | `--filter KnowledgeAssistantSessionTest` đạt 1 ca, 50 xác nhận. Nạp lại cookie sau mỗi yêu cầu, dùng CSRF thật trong tiến trình kiểm thử. Thiếu token hoặc token cũ trả 419. Đăng nhập, tra cứu, Chat, thử chưa thành công, chuyển sang nháp, gửi 201, gửi lại 409, chỉ một phiếu và phiên ESCALATED. Sau đăng xuất trả 401. Có 5 lượt Gemini giả lập và thông báo giả. |
| JavaScript | `node --test --test-reporter=spec tests/js/*.test.mjs tests/JavaScript/*.test.cjs` đạt 82/82, không bỏ qua. |
| Chrome | `node tests/browser/knowledge-smoke.mjs` đạt 22 trang ở 1440 và 390 px, điều hướng ở 7 độ rộng. Kiểm tra tâm vùng bấm ở 320, 360, 390 px, tải phòng chậm và dữ liệu biểu mẫu. Blade từ dữ liệu mẫu và API mô phỏng. |
| Chat, Voice trên web | `node tests/browser/assistant-report-smoke.mjs` đạt 6 tình huống. `assistant-widget-smoke.mjs` đạt ở 390 và 1440 px, `mobile-voice-smoke.mjs` đạt ở 360 px với mic giả lập. Các bản chạy tạm của support-intake, support-diagnostic và support-session-delete đạt khi chuyển đích ảnh sang thư mục tạm và hạn chế mạng ngoài. Đây là các thành phần giao diện cũ chạy riêng. |
| Phân tích tĩnh | `php -l` trên 24 file PHP thay đổi, `node --check` trên portal-qr.js, knowledge.js và knowledge-smoke.mjs, `git -c core.safecrlf=false diff --check` đạt. |

## Các lỗi đã tái hiện trước khi sửa

Các bộ lọc dưới đây dùng với `php -d extension=gd vendor/bin/phpunit --do-not-cache-result --filter '...'`. Các ca hồi quy được giữ trong bộ kiểm thử cuối.

- KnowledgeTest và KnowledgeAccumulation. Phản hồi viết lại đến muộn ghi đè bước khác, một phần tử chứa nhiều dòng, đối tượng JSON giả dạng danh sách, thay số cổng và đổi tên nút. Thử viết lại không có thay đổi từng báo thành công. Các trường hợp sai hiện giữ bản gốc, phản hồi cũ trả 409.
- Gợi ý sau khi đổi phiên bản từng lặp lại cách thất bại. Khi đang chờ mô hình, thiết bị có thể ngừng dùng hoặc người dùng vừa bỏ qua cách đó. Trong phiên có CSRF, Chat từng đề xuất lại cùng bài dù Tìm bằng AI đã loại. Hiện lọc theo người, máy và phương pháp trong hai giờ, kiểm tra lại lúc nhận phản hồi.
- Chat từng lấy bài của máy duy nhất dù sai danh mục, chỉ trùng loại, chưa rõ triệu chứng hoặc đã phủ nhận tên máy. “HDMI chập chờn” bị chặn như chập điện. Đã kiểm tra lại cả trường hợp có cảnh báo khác cùng câu.
- `test_detaching_a_merged_revision` thất bại cả 3 ca. Tiêu đề phiên bản cũ vẫn tìm được sau khi tách, mở lại phiếu hoặc ngừng máy. Đã kiểm tra việc gỡ liên kết và giữ lịch sử.
- Bổ sung ca cũ từng chấp nhận “Đã xong” hoặc cho người từng là KTV nhập thay khi chuyển sang vai trò duyệt. Máy đã ngừng sử dụng gắn sẵn trên phiếu từng lọt qua khi bỏ qua equipment_id. Link từ lượt thành công từng tạo nháp báo thất bại.
- AssistantContinuityTest. Ghi chú Voice thiếu mô tả từng gây HTTP 500, đổi phòng còn mã phòng cũ, cảnh báo ngắn bị mất và bản nháp mới có thể bỏ sót dấu hiệu nguy hiểm. Phản hồi HTTP 200 kèm cờ chặn của Gemini hoặc từ chối của OpenAI từng được dùng. Đã kiểm tra cả lời nhận gửi hộ khi chỉ có nháp.
- Web. Khi không có máy thay thế, biểu mẫu không gửi được lựa chọn bỏ máy cũ. Khi tải phòng chậm, đổi danh mục vẫn gửi ID cũ. Khi chưa chọn máy, liên kết báo phiếu mất triệu chứng và ghi nhầm nguồn là QR. Nút nổi chặn tâm thẻ thiết bị tại 360 px và nút Tìm tại 320 px. Đã kiểm tra lại sau sửa. Mép ô vẫn có thể bị nút nổi che ở một số vị trí cuộn.

## Thử riêng với mô hình thật

Được cấp ngân sách 20.000 đồng. Chỉ gửi văn bản mẫu, không dùng dữ liệu phiếu thật. Dùng lệnh `php -d extension=gd vendor/bin/phpunit --do-not-cache-result --colors=never storage/framework/testing/<tệp>` với các tệp kiểm tra tạm ngoài bộ test mặc định. SQLite trong bộ nhớ, thông báo giả, giới hạn đích HTTP theo từng lượt, không gửi khóa vào đầu ra. Các ca Gemini giới hạn 1 hoặc 4 yêu cầu mỗi lượt chạy, tối đa 30.000 byte nội dung và 4.096 token đầu ra mỗi yêu cầu, không dùng công cụ tìm kiếm.

| Tệp tạm và lần chạy | Số yêu cầu Gemini | Token vào | Token ra | Kết quả quan sát |
| --- | ---: | ---: | ---: | --- |
| ReviewGeminiLiveTest.php | 4 | 1.600 | 116 | Chọn đúng bài HDMI giữa hai bài, so sánh đúng ID, giữ bài ở trạng thái chờ duyệt, Chat trả điều kiện. Hai bước mẫu vốn đã rõ không thay đổi. |
| ReviewChatLiveTest.php lần 1 | 4 | 3.333 | 335 | Không đạt. Ghi chú viết tắt vẫn nguyên văn. Phiên Chat qua API tới bước tạo phiếu và gửi trùng đạt. |
| ReviewRewriteLiveTest.php | 1 | 82 | 33 | Không đạt. Đối chiếu trực tiếp cho thấy Gemini trả nguyên văn, giao diện báo đã viết lại. |
| ReviewChatLiveTest.php lần 2 | 4 | 3.385 | 332 | Không đạt. Gemini đổi Source thành Nguồn. Đã bổ sung ca hồi quy và chặn thay nhãn kỹ thuật. |
| ReviewChatLiveTest.php lần 3 | 4 | 3.413 | 319 | Đạt 20 xác nhận. Giữ SOURCE và HDMI 1. Phát hiện cách nói dễ hiểu nhầm “em gửi phiếu” khi chỉ có nháp. |
| ReviewChatLiveTest.php lần 4 | 4 | 3.546 | 331 | Đạt 24 xác nhận, gồm kiểm tra bổ sung về thiết bị và lời nhận gửi hộ. Chat hỏi thiết bị sau khi xác nhận Q203, gắn đúng bài, tạo nháp đúng phòng và danh mục, chưa tạo phiếu đến khi người dùng gửi. Gửi lại bị chặn. |

Tổng 21 yêu cầu Gemini 3.5 Flash-Lite, đều HTTP 200 và STOP. Ba lần chạy không đạt tiêu chí ứng dụng đã được ghi trong bảng. Theo usageMetadata có 15.359 token vào, 1.466 token ra và 0 token suy luận được báo riêng. Theo [giá Standard của Google](https://aistudio.google.com/docs/pricing#gemini-3.5-flash-lite), 0,30 USD mỗi triệu token vào và 2,50 USD mỗi triệu token ra, ước tính 0,0082727 USD. Dùng tỷ giá dự phòng giả định 30.000 đồng/USD cho ra khoảng 248 đồng trước thuế. Chưa đối soát hóa đơn.

ReviewOfflineAiTest.php chạy riêng với Ollama qwen2.5:7b trên loopback tạm. Lần khởi động đầu hết thời gian chờ. Sau khi tăng thời gian chờ, đạt 14 xác nhận. Một yêu cầu tới mô hình, có tóm tắt AI, tạo một phiếu và một báo cáo khi gửi lại cùng khóa. Đã dừng tiến trình thử.

## Dữ liệu local và giới hạn

Giao dịch `START TRANSACTION READ ONLY` và `ROLLBACK` trên kết nối MySQL local. Đối chiếu bảng migrations với tên tệp trong database/migrations, không có tệp chờ. Hai bài published, một withdrawn. Cả hai bài published được tìm lại bằng KnowledgeCatalog theo đúng máy và tiêu đề, tải được thống kê. Không thấy liên kết gộp sai đích, bài published sai máy hoặc lượt ongoing trỏ bài mất hiệu lực theo các truy vấn đã chạy. Không áp dụng migration hoặc ghi dữ liệu vào cơ sở đang sử dụng.

Chưa kiểm chứng tải đồng thời trên MySQL, độ chính xác trên tập ca độc lập, OpenAI thật, Gemini Live với mic và loa thật, thông báo thật, staging hay production. Các thay đổi khi chờ mô hình trong kiểm thử tự động được mô phỏng bằng HTTP fake. Bộ lọc cảnh báo và nhãn thiết bị dùng mẫu hữu hạn, cần người duyệt đối chiếu nội dung. Các số liệu này không thay thế nghiệm thu.
