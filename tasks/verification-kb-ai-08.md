# KB-AI-08 · Rà soát điểm yếu Kho tri thức và AI trên web

Ngày 24/12/2026, nhánh tri-nguyen, HEAD e91af34 cùng các thay đổi trong workspace. [Mốc KB-AI-07](verification-kb-ai-07.md) có 438 ca PHP và 82 ca JavaScript. Lần này bổ sung 27 ca PHP và mở rộng bài kiểm tra Chrome. Phạm vi gồm hành vi nghiệp vụ trên web, giao diện và dữ liệu qua các màn hình. Không thay đổi Flutter, không chạy migration trên dữ liệu sử dụng và không phát sinh yêu cầu AI trả phí.

## Các lỗi đã tái hiện và sửa

| Nhóm | Điều xảy ra trước khi sửa | Kết quả đã kiểm tra sau sửa |
| --- | --- | --- |
| 1. Kho sang Chat | Trong Chrome, điền “Máy chiếu không nhận HDMI ở cổng 2” vào ô tìm bằng AI rồi bấm Hỏi trợ lý. Nháp chỉ còn phòng, máy và câu nhờ trợ lý. | Nháp chứa cả vị trí và nội dung vừa nhập trước khi gửi. |
| 2. Xác nhận phòng | Nêu lỗi trước rồi xác nhận phòng bằng nút. Cả lời báo tự nhiên và lời nháp từ Kho đều có guide_id rỗng vì dùng chính câu xác nhận để tìm bài. | Chat đối chiếu lời báo ngay trước đó với phòng vừa xác nhận. Không dùng lại triệu chứng cũ sau đổi phòng, đính chính hoặc bắt đầu sự cố khác. |
| 3. Gửi phiếu sau khi thử | Sau failed hoặc skip, nút báo sự cố chính và nháp Chat mất bước đã thử. Liên kết trong thông báo biến mất khi tải lại. | Dùng mã lần thử khi chuyển trang. Đọc lại đúng những bước đã thực hiện, bỏ qua bước không làm được. Kiểm tra cả khi tải lại, đổi máy, đổi tài khoản và sau thành công mới hơn. |
| 4. Phòng mới khai báo một phần | Có máy chiếu thì không còn lựa chọn Máy in dù phòng chưa đăng ký máy in. Cả PHP và Chrome đều tái hiện. | Danh sách có máy cụ thể và nhóm loại chưa đăng ký. Máy in thiếu thiết bị được đưa vào Cần bổ sung, không gắn sang máy chiếu. |
| 5. Chọn nhầm lời bàn giao | Danh sách từng cho chọn câu “Mình chưa gửi phiếu” và câu mời mở phiếu nháp làm bước khắc phục. | Lọc các mẫu lời bàn giao đã thử khi liệt kê và khi xác nhận, giữ nguyên dòng thực sự hướng dẫn. |
| 6. Máy đăng ký sau khi Chat | Phiên cũ từng chỉ có lựa chọn danh mục. Máy vừa đăng ký hiện trong danh sách nhưng khi chọn thì máy chủ trả 422. | Chủ phiên có thể chọn máy đang hoạt động thuộc loại đã được đề xuất tại cùng phòng. Khi máy đã đăng ký, gửi loại thay máy bị từ chối. |
| 7. Ghi nhầm nguồn AI | Sau lần tìm thành công rồi lần tìm mới gặp 503, mở bài thủ công vẫn ghi assisted=true. | Yêu cầu tìm mới bỏ đề xuất cũ. Lượt thủ công sau lỗi ghi assisted=false. Lượt thật sự đến từ đề xuất vẫn có kiểm thử riêng. |
| 8. Đổi tiêu đề khi quản trị | Lọc theo tên cũ, sửa tên và gửi duyệt, xuất bản hoặc gộp. Ba trường hợp đều lưu thành công rồi trả 404 khi về chi tiết. | Trang chi tiết theo đúng mã bài và phạm vi cơ sở, phòng. Bộ lọc tiêu đề tiếp tục áp dụng cho danh sách và số đếm. |
| 9. Quản trị nhiều cơ sở | Chọn cơ sở khác thanh bên. Trả về nháp, xác nhận máy, thêm máy, ngừng máy, đối chiếu nội bộ và mở liên kết bài gộp từng trả 404. | Biểu mẫu và liên kết giữ cơ sở của bài hoặc phòng. Kiểm tra vẫn giữ lựa chọn ở thanh bên và phạm vi tài khoản. |
| 10. AI viết lại đảo nghĩa | Phản hồi giả đổi “tắt rồi bật lại Wi-Fi” thành “bật rồi tắt Wi-Fi” và thực sự ghi đè bản nháp. | Chặn đổi thứ tự bật/tắt, bỏ phủ định trước nút Power, thêm phủ định trước thao tác chọn HDMI. Câu biên tập đúng mẫu vẫn lưu được, bài vẫn chờ duyệt. |

## Bằng chứng

1. `php -d extension=gd vendor/bin/phpunit --do-not-cache-result --colors=never --fail-on-risky --fail-on-skipped --fail-on-warning` đạt 465 ca, 5.801 xác nhận. Chạy thêm `--order-by=random --random-order-seed=20261224` đạt cùng kết quả. Mốc 464 ca trước khi thêm thử đảo nghĩa không phải kết quả cuối.
2. Các ca bổ sung nằm trong KnowledgeRoomConfirmationTest, KnowledgeHandoffTest, KnowledgeReviewFilterTest, KnowledgeTest và VoiceKnowledgeSessionTest. Dùng SQLite trong bộ nhớ, giả lập phản hồi dịch vụ và thông báo. Kiểm tra cả dữ liệu sau POST, đường dẫn chuyển trang và Blade hiển thị.
3. `node --test --test-reporter=spec tests/js/*.test.mjs tests/JavaScript/*.test.cjs` đạt 82 ca, không có ca bỏ qua.
4. `node tests/browser/knowledge-smoke.mjs` đạt tại 1440 và 390 px với trang Blade, API mô phỏng. Các tệp assistant-widget-smoke.mjs, assistant-report-smoke.mjs và mobile-voice-smoke.mjs chạy bằng Node đều có mã thoát 0. mobile-voice-smoke kiểm tra giao diện web hẹp.
5. `node tests/browser/voice-knowledge-web.mjs` chạy Chrome với Laravel, đăng nhập hai tài khoản mẫu, xác nhận phòng, lưu hai lượt, chỉ đóng, tải lại lịch sử, gửi một bước rồi đăng nhập Admin để đối chiếu đúng mã phiên và nội dung. Chạy một lần phòng trống và một lần với biến môi trường `KB_PARTIAL_INVENTORY=1` cho phòng có máy chiếu nhưng thiếu máy in. Hai lượt đều đạt. [Chọn Máy in](evidence/kb-ai-08/selection.png) và [chi tiết Admin](evidence/kb-ai-08/admin-detail.png) là ảnh của dữ liệu thử.
6. `php -l` trên 12 tệp PHP, `node --check` trên chat.js và hai chương trình kiểm thử Chrome liên quan, `git -c core.safecrlf=false diff --check` đều thành công. GET tài nguyên chat.js mới tại máy chủ local cổng 8000 trả 200.

## Điểm yếu còn lại và ưu tiên kiểm chứng

| Ưu tiên | Giới hạn | Cách đánh giá tiếp |
| --- | --- | --- |
| Cao | GeminiVoice hiện chỉ khai báo verify_location và update_incident. Voice có thể đóng góp ca sau cuộc gọi. Chưa có công cụ tra cứu trực tiếp bài đã duyệt khi đang nói như luồng gợi ý của Chat. | Nếu cần Voice tra cứu trực tiếp, xác định rõ cách đọc bài và hiển thị nguồn, rồi kiểm tra cùng máy, triệu chứng và phiên bản bài trên hai kênh. |
| Cao | Bài Chrome thay kết nối âm thanh và nhà cung cấp bằng lời thoại mẫu. Chưa đo nhận dạng giọng nói, ngắt lời hay mất mạng trên mic thật. | UAT với giọng khác nhau, nhiễu nền, xác nhận phòng muộn, ngắt lời trước khi kết thúc và đối chiếu phụ đề. |
| Cao | Lọc lời thoại và kiểm tra viết lại theo mẫu hữu hạn. Một dòng hướng dẫn có cả câu hỏi có thể bị loại. Đổi nghĩa bằng từ khác có thể không bị phát hiện. | Đối chiếu với bản gốc trước khi duyệt. Đánh giá trên tập câu thực tế đã khử thông tin cá nhân. |
| Trung bình | Bài kiểm tra gửi lại và đổi trạng thái dùng SQLite. Chưa đo xung đột đồng thời thực sự trên MySQL. | Chạy đồng thời các thao tác gửi, duyệt, thay phiên bản và thu hồi trên môi trường thử riêng. |
| Trung bình | Chưa có thước đo độ chính xác gợi ý, thời gian phản hồi và tỷ lệ giảm phiếu trên dữ liệu đại diện. | Đo riêng tỷ lệ đúng bài, không tìm thấy, lặp phương án không thành công, bàn giao và kết quả xác nhận. |

Kết quả thuộc workspace. Chưa triển khai hoặc nghiệm thu vận hành. Không dùng ảnh hoặc kết quả trên dữ liệu mẫu để khẳng định phiên thật của người dùng đã được gửi vào Kho.
