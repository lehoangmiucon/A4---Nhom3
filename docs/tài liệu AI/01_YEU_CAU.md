# 01 — Yêu cầu và phạm vi

> Đồng bộ AI-SDLC-1.2, 20/11/2026, đến CR-13. Mục tiêu/AC toàn sản phẩm bên dưới là TARGET khi chưa có bằng chứng ở [ma trận 06](06_KIEM_THU_VA_TRUY_VET.md); [README](README.md) nêu lát cắt CURRENT_CODE.

## 1. Mục tiêu

Giảng viên mô tả sự cố phòng học bằng tiếng Việt. Hệ thống hỗ trợ tuyến đầu, chỉ đưa thao tác được duyệt, ghi kết quả và bàn giao cho người thật khi cần. Mục tiêu là giảm hỏi lại và gián đoạn giờ học, đo bằng dữ liệu pilot.

Một ca có kết quả rõ ràng: tự xử lý được do giảng viên xác nhận; đã có phiếu/lượt báo để theo dõi; hoặc người dùng hủy/chưa có kết quả. Im lặng không phải xác nhận đã sửa xong.

## 2. Phạm vi và giới hạn

Bản phát hành đầu hoàn chỉnh gồm web và Flutter Android, Laravel dùng chung, API AI, máy chiếu/micro, khoảng 10 tình huống được duyệt, theo dõi bàn giao đến quản trị/KTV. Phát triển theo mốc không được cắt bỏ safety hoặc phân quyền để demo nhanh.

Ngoài phạm vi: fine-tuning, GPU hosting, AI đọc ảnh/giọng nói, tự sửa thiết bị, tự mua vật tư, tự phân công KTV hoặc dự đoán xác suất hỏng. Ảnh gửi để KTV xem không có nghĩa model đã hiểu ảnh. iOS là hướng mở rộng cần hợp đồng build/push và nghiệm thu riêng.

## 3. Vai trò

| Actor | Phạm vi |
| --- | --- |
| Giảng viên | Chủ phiên, báo lỗi, trả lời, bỏ qua hướng dẫn, xem tiến độ được phép |
| Sinh viên/lớp trưởng | Dùng các khả năng customer được bật; không tự nhận vai trò teacher |
| Quản trị | Tiếp nhận, phân công, theo dõi quá hạn, quản lý nội dung theo quyền |
| KTV | Xem dữ liệu phục vụ phiếu đang được giao, cập nhật kết quả |
| Người duyệt hướng dẫn | Phê duyệt/xuất bản/thu hồi theo phân công |
| Vận hành | Giám sát dịch vụ, quota, queue, dữ liệu và sự cố; không mặc định xem mọi chat |

Quản trị/KTV chỉ được xem phiên theo policy bàn giao khi policy đó đã triển khai. M1a chỉ cho chủ phiên student/teacher đang hoạt động, đã xác thực email. Khóa tài khoản phải chặn cả API web/token.

## 4. Yêu cầu chức năng

Mỗi AC dùng làm oracle cho test; không thay bằng nhận xét “trông có vẻ đúng”.

| ID | Yêu cầu | Tiêu chí chấp nhận |
| --- | --- | --- |
| AI-FR-001 | Tạo phiên đúng phòng/thiết bị | Phòng tồn tại; thiết bị nếu có thuộc phòng; server xác định người báo; mô tả rỗng/quá dài bị từ chối |
| AI-FR-002 | Lưu hội thoại và đọc lại | Tin đã commit đọc được sau tải lại/đổi client; lịch sử có thứ tự và phân trang; không lấy lịch sử client làm bằng chứng |
| AI-FR-019 | Xóa phiên đã hoàn tất báo cáo (CR-11, 20/11/2026) | Chỉ chủ phiên handed_off với report/ticket closed được xóa mềm; ticket resolved còn chờ xác nhận không đủ điều kiện. Hiển thị cờ hoàn tất/xóa được từ backend; xác nhận trước xóa; giữ phiếu/report/transcript/receipt, ẩn phiên đã xóa khỏi đọc và replay |
| AI-FR-003 | Chống gửi lại | Cùng key/payload trả kết quả ban đầu; key khác payload lỗi; không nhân đôi tin/phiếu/tác dụng phụ |
| AI-FR-004 | Hỏi làm rõ | Chọn câu hỏi hợp lệ, không hỏi lại thông tin đã biết; CR-12 yêu cầu phòng hợp lệ + loại công việc/thiết bị + mô tả cụ thể trước hướng dẫn AI; thiếu gì hỏi đó, chưa gọi model. Dừng khi hết giới hạn hoặc người dùng muốn gặp người thật |
| AI-FR-005 | Hướng dẫn có điều kiện | Chỉ bước published đủ điều kiện; mỗi lần một bước; nội dung thao tác lấy nguyên bản đã duyệt |
| AI-FR-006 | Ghi kết quả bước | Chỉ kết quả của bước đã phát cho đúng phiên; phân biệt resolved, not_fixed, cannot_perform |
| AI-FR-007 | Hỗ trợ trực tiếp | Nút luôn có; không bắt thử trước; dùng được khi AI lỗi/hết quota; chỉ xác nhận tạo phiếu sau commit |
| AI-FR-008 | Bàn giao đầy đủ | Báo cáo có dữ liệu gốc, bước và kết quả, lý do; AI lỗi vẫn có mẫu xác định; không thêm kết luận như sự thật |
| AI-FR-009 | Gộp sự cố có căn cứ | Lưu từng lượt báo; không gộp chỉ vì cùng phòng/danh mục; chưa chắc thì không tự gộp |
| AI-FR-010 | Tiến độ và quyền người báo sau | Xem được tiến độ tối thiểu qua lượt báo; không xem dữ liệu riêng của người báo trước |
| AI-FR-011 | Tiếp nhận và phân công | Tách tiếp nhận, gửi thông báo và phân công; quản trị/KTV theo nghiệp vụ phiếu hiện có |
| AI-FR-012 | Hoàn tất/mở lại/tái diễn | Người dùng xác nhận; có hoàn tác và báo còn lỗi; không sửa/xóa phiếu hoặc minh chứng trái quyền |
| AI-FR-013 | Quản trị hướng dẫn | Draft, review, published, withdrawn; sửa published tạo bản mới; lưu người duyệt và snapshot đã phát |
| AI-FR-014 | Web | Dùng API chung; trạng thái mạng/đang xử lý rõ; form báo lỗi trực tiếp hoạt động trong suốt quá trình chuyển đổi |
| AI-FR-015 | Flutter | Đăng nhập, QR, phiên, ảnh, tiến độ, push; retry giữ ID; không chứa API key của model |
| AI-FR-016 | Nhắc tiếp nhận | Lịch trực, deadline, nhắc và người thay thế; đọc notification không tự đánh dấu tiếp nhận |
| AI-FR-017 | Khi model không dùng được | Deadline hữu hạn; chuyển đường bàn giao không cần model; client không có server acknowledgement phải ghi chưa xác nhận |
| AI-FR-018 | Thiết bị ngoài phạm vi | Vẫn tiếp nhận báo cáo trực tiếp; không ép model bịa hướng dẫn hoặc cấm báo lỗi |

### Các tình huống bắt buộc

- Đang đứng lớp, muốn gọi hỗ trợ ngay từ đầu.
- “Tôi không biết làm” sau một câu hỏi hoặc thao tác.
- “Đã được” rồi phát hiện chưa được, cả sau thời gian hoàn tác nhanh.
- Hai giảng viên báo cùng thiết bị, hoặc hai thiết bị hỏng khác nhau cùng phòng.
- Web/app cùng gửi lệnh, phản hồi AI cũ đến sau yêu cầu chuyển cấp.
- API timeout/quota, queue dừng, điện thoại mất mạng, server chưa xác nhận.
- Người dùng đổi ID để đọc phiên/ảnh hoặc nội dung cố thao túng agent.

## 5. Yêu cầu phi chức năng

| ID | Yêu cầu | Tiêu chí kiểm chứng |
| --- | --- | --- |
| AI-NFR-001 | Phân quyền mọi tài nguyên | Policy trên phiên/tin/command/ảnh/progress; không có dữ liệu chéo chủ phiên; route riêng cho admin/KTV |
| AI-NFR-002 | An toàn và chống lạm quyền model | Không thực thi hành động chỉ vì JSON hợp lệ; kiểm tra điều kiện và quyền tại backend |
| AI-NFR-003 | Nhất quán đồng thời | Version, snapshot, transaction ngắn, unique constraint; kết quả cũ không làm sống lại phiên đã chuyển cấp |
| AI-NFR-004 | Chịu lỗi | Outbox, retry hữu hạn và deadline; lỗi không mất yêu cầu đã commit; trạng thái phản ánh thực tế |
| AI-NFR-005 | Kiểm soát chi phí | Giới hạn phân tán, reservation, token và số lần thử; đường bàn giao có hạn mức riêng |
| AI-NFR-006 | Riêng tư và truy vết | Log đủ mã/phiên bản/usage, không log bí mật/raw chat mặc định; dữ liệu gửi API tối thiểu |
| AI-NFR-007 | Hiệu năng có số đo | Đo cả API/queue; mục tiêu cấu hình pilot ở tài liệu 07; không lấy tốc độ máy dev làm cam kết |
| AI-NFR-008 | Khả năng bảo trì | Hợp đồng có phiên bản; module rõ; schema/OpenAPI/test được cập nhật cùng thay đổi |
| AI-NFR-009 | Phát hành và khôi phục | Feature flag, tương thích migration, backup/restore thực nghiệm và runbook |
| AI-NFR-010 | Chất lượng AI có đánh giá | Bộ tình huống độc lập được duyệt; thay model/prompt/guide chạy lại eval liên quan |

## 6. Luật nghiệp vụ không được tự thay đổi

- Session resolved khác Ticket resolved; AI không có quyền đóng phiếu KTV.
- Ưu tiên teacher theo backend hiện có; nút “hỗ trợ trực tiếp” không mặc định urgent.
- QR là dữ liệu phòng, không phải quyền truy cập hay bằng chứng có mặt.
- Nhãn snapshot phải còn đọc được khi phòng/thiết bị bị xóa. M1a yêu cầu phòng lúc tạo; CR-01 cho bắt đầu chat chưa biết phòng, CR-12 chặn hướng dẫn cho tới khi đủ phòng/danh mục/mô tả. Không nhầm nullable của chat với hợp đồng tạo phiên M1a.
- Không tự gọi reopen phiếu khi người dùng mở lại phiên: nghiệp vụ cũ có thể xóa ảnh sửa chữa.
- Không hiện người báo/KTV/ghi chú nội bộ cho người báo sau khi chưa có chính sách cho phép.

## 7. Đo thành công

Đo thời gian tiếp nhận, hỏi lại, tỷ lệ tự giải quyết có xác nhận, chất lượng bàn giao, độ trễ, lỗi và chi phí/ca. Không cam kết first-time-fix 85% hoặc MTTR dưới 5 phút khi chưa có baseline. Một bộ test đạt không chứng minh không còn rủi ro ngoài thực tế.

Truy vết yêu cầu đến test nằm tại [06](06_KIEM_THU_VA_TRUY_VET.md).

## KB-01 · Kho tri thức sự cố

Người dùng chọn cơ sở, phòng, thiết bị đang dùng và tìm triệu chứng. Phân biệt ca tại đúng thiết bị với tham khảo cùng loại có xác nhận tương thích. Cả tra cứu và trợ lý chỉ sử dụng nội dung đã qua duyệt. Ghi nhận các bước đã thử, chỉ tính thành công khi người dùng xác nhận. Nếu chưa được, cho phép mở phiếu điền trước và kiểm tra trước khi gửi. KTV ghi thao tác trong quy trình xử lý phiếu. Ca AI có bước xác định được và ca KTV đã xác nhận là hai nguồn để rà soát. Không mở chức năng tự đăng bài.

## KB-02 · Lưu ca khi chưa có thiết bị

Giữ lại kết quả đã được xác nhận kể cả khi phòng chưa có danh mục thiết bị hoặc phiếu cũ chỉ có ghi chú. Chủ phiếu và KTV được biết ca đang ở giai đoạn nào. Chỉ được hướng dẫn người khác khi có đúng thiết bị, thao tác thực tế, kết quả kiểm tra và phê duyệt độc lập. Đóng phiếu quá hạn không đủ làm bằng chứng thành công.

Trên web, chủ phiên Chat hoặc Voice chọn bước hữu ích khi đánh dấu Đã giải quyết hoặc gửi bổ sung từ lịch sử khi phiên còn được lưu. Cho phép chọn câu trả lời trước câu chào kết thúc. Mỗi phiên tạo tối đa một nguồn. Chỉ đóng phiên không tạo nguồn. Chủ phiên thấy kết quả gửi và có thể dùng mã phiên để đối chiếu với quản trị.

Trên web, người dùng có thể ghi nhận một loại chưa đăng ký dù trong phòng đã có máy loại khác. Sau khi thử không thành công, nút báo sự cố và nút hỏi trợ lý phải giữ đúng những bước đã thực hiện. Quản trị viên có thể đổi tiêu đề và tiếp tục làm việc với ca đang mở trong cơ sở đã chọn ở Kho tri thức.

## KB-03 · Ghi cách khắc phục ngay khi hoàn thành

KTV xác nhận lịch, bắt đầu xử lý và có thể ghi tiến độ nhiều lần. Khi sửa xong, KTV nhập cách khắc phục, kết quả kiểm tra và ảnh trong một lần gửi. Hệ thống lưu kết quả vào phiếu và tạo nguồn chờ xác nhận nếu có đủ thông tin vị trí và danh mục. Khi còn thiếu thiết bị, quản trị viên xác nhận đúng máy trước khi kiểm duyệt. Chỉ phiếu cũ thiếu nội dung mới cần KTV bổ sung sau khi đóng.

## KB-04 · Tích lũy kinh nghiệm sửa chữa trên web

Giữ nguồn riêng cho từng ca. Người kiểm duyệt so sánh với bài đã duyệt áp dụng được cho thiết bị trước khi gộp hoặc xuất bản riêng. Có thể mở bài đích để tạo phiên bản mới, tách ca gộp nhầm và xem lịch sử. Gemini chỉ đề xuất khi có yêu cầu.

Tra cứu theo triệu chứng của ca đã gộp phải tìm được hướng dẫn đang dùng. Với mỗi máy, chỉ hiện một kết quả cho cùng điều kiện, thứ tự bước và cách kiểm tra, ưu tiên bài riêng. Không cộng kết quả cũ cho phương pháp sửa khác. Giữ lịch sử theo phiên bản và xét lại các ca không còn phù hợp.
