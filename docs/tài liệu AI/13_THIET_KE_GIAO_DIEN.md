# 13 — Thiết kế tương tác web và Flutter

> Tài liệu gồm CURRENT_CODE CR-01–13 và wireframe TARGET được ghi riêng. Portal web UI-01/02/03 và một phần UI-05/08 đã có; Flutter/guide/acknowledgement/progress riêng còn TARGET.
> Nghiệp vụ: 10/11. Hợp đồng dữ liệu: 03; M1b chỉ dùng bốn API là checkpoint lịch sử, không phải giới hạn portal hiện tại.

### AI-CHAT-04 · Kiểm tra và gửi bản nháp

CURRENT_CODE ngày 23/12/2026. Khi tải thành công bản nháp từ Chat hoặc Voice, biểu mẫu hiển thị vị trí đã xác định, danh mục, tiêu đề, mô tả và tóm tắt nếu có. Với máy in không kết nối máy tính ở H301, danh mục là Máy in dù các bước kiểm tra có nhắc Wi-Fi. Nếu chưa xác định được danh mục, hiện hướng dẫn ngay dưới ô chọn. Giữ lựa chọn người báo đã sửa trong lúc tải. Khi cuộc gọi chưa lưu xong, tránh lấy danh mục hoặc tóm tắt của nội dung cũ.

Người báo kiểm tra và bấm “Xác nhận và gửi báo cáo” một lần khi đã đủ thông tin. Không tự gửi khi mở trang hay xác nhận vị trí. Luồng điền thủ công vẫn có ô xác nhận riêng. Thay đổi danh mục bằng trình đơn tùy chỉnh cũng làm ẩn tóm tắt không còn khớp.

### AI-CHAT-02 · Chuyển kênh trong cùng hội thoại

CURRENT_CODE trong workspace ngày 22/12/2026. Widget và trang Chat dùng chung tiêu đề Trợ lý Helpdesk. Dòng phụ hiện trạng thái vị trí khi có. Nếu chỉ có một kết quả thì hiện nút xác nhận kèm nhãn vị trí, nếu trùng mã thì hỏi thêm cơ sở. Tin thoại có nhãn “Thoại”. Lịch sử đánh dấu phiên “Có thoại”.

Trong khi chờ phản hồi hoặc lưu cuộc gọi để nhắn tiếp, vùng thao tác hiển thị trạng thái. Sau 6,5 giây chờ Chat, hiện thông báo phản hồi chậm. Không xóa văn bản người dùng vừa gõ thêm trong khi chờ. Nút mở bản nháp trong bong bóng chỉ hiện ở tin mới nhất đủ điều kiện. Vùng thao tác vẫn cho phép người có quyền mở phiếu nháp khi AI tạm thời không khả dụng. Xác nhận phòng không gửi phiếu.

### AI-VOICE-07 · Trạng thái cuộc gọi trên web

CURRENT_CODE trong workspace ngày 22/12/2026. Trang chat và widget dùng chung trạng thái đang nghe, chờ trả lời, tra cứu phòng, nhận âm thanh, phát lời và kết nối lại. Giữ nhãn đang nói qua khoảng trống ngắn đến 240 ms khi đang nhận tiếp âm thanh. Khi chờ quá 4 giây, hiện lời nhắc phản hồi chậm. Khi đã thu được âm thanh nhưng thiếu tín hiệu nhận dạng, hiển thị “Chưa nghe rõ” để người dùng có thể nhắc lại. Tắt mic và tắt loa độc lập. Không yêu cầu người dùng nói lại khi trợ lý còn phát.

### AI-BRIEF-02 · Gợi ý cho máy in mất kết nối

Quản trị viên xem “Dụng cụ gợi ý” ngay dưới phần mô tả trên phiếu chờ tiếp nhận khi có đủ dấu hiệu. Kỹ thuật viên được phân công xem cùng gợi ý trong “Thông tin sự cố”. Với lỗi máy in mất Wi-Fi, chỉ nhắc mang cáp USB khi thiết bị hỗ trợ. Không yêu cầu người báo gửi lại phiếu cũ.

### AI-BRIEF-01 · Thông tin sự cố trên web

CURRENT_CODE trong workspace ngày 22/12/2026. Biểu mẫu hiển thị bản tóm tắt AI khi có, mặc định chọn gửi kèm. Người báo có thể bỏ chọn. Sửa tiêu đề, mô tả, phòng hoặc danh mục khiến bản tóm tắt không còn khớp thì ẩn tóm tắt và loại khỏi dữ liệu gửi. Khi tải bản nháp hoặc danh sách phòng bị gián đoạn, nút “Thử tải lại” chỉ lặp thao tác đọc. Giữ nội dung và ảnh trên biểu mẫu hiện tại. Nếu nhiều phòng khớp mã, người báo chọn vị trí trước khi gửi.

Người báo, quản lý và kỹ thuật viên đọc cùng một khung chi tiết theo quyền xem phiếu hiện có. Tiêu đề đã nằm đầu trang. Khung gồm đoạn tóm tắt, dòng “Dụng cụ gợi ý” khi nhận diện được thiết bị và triệu chứng, nhãn nguồn và nút “Xem báo cáo gốc”. Gợi ý chỉ để tham khảo, không phụ thuộc dụng cụ kỹ thuật viên đang sở hữu. Báo cáo gốc là mô tả đã gửi trên phiếu. Có thể dùng bàn phím để mở và thu gọn. Nếu không có tóm tắt hoặc phát hiện từ khóa cảnh báo an toàn, hiển thị mô tả đầy đủ. Hợp đồng và cấu hình ở tài liệu 03.

## 1. Danh mục màn hình

| ID | Màn hình/khu vực | Actor | Dữ liệu và trạng thái chính |
| --- | --- | --- | --- |
| UI-01 | Chọn phòng, mô tả | Customer | QR/chọn phòng, thiết bị tùy chọn, mô tả, xác thực |
| UI-02 | Danh sách phiên | Customer | Phân trang, status, lúc cập nhật, không có phiên/loading/error |
| UI-03 | Phiên hỗ trợ | Chủ phiên | Hội thoại server, action hiện có, pending/khôi phục |
| UI-04 | Thẻ bước kiểm tra | Chủ phiên | Nội dung đã duyệt, ba kết quả, hỗ trợ trực tiếp |
| UI-05 | Kết quả bàn giao | Chủ report | Ticket reference, report acknowledgement, notification state |
| UI-06 | Tiến độ và follow-up | Chủ report | Progress tối thiểu, còn lỗi/tái diễn |
| UI-07 | Queue quản trị | Admin | Chưa tiếp nhận/quá hạn/chưa phân công, report facts |
| UI-08 | Context công việc | KTV | Phiếu được giao, facts/bước đã thử, không chat ngoài quyền |
| UI-09 | Soạn/duyệt guide | Người được giao | Version, source, precondition, review, published/withdrawn |
| UI-10 | Vận hành | Operator | Queue/quota/circuit/cost, không raw chat mặc định |

Mỗi màn phải có empty/loading/error/success; không chỉ thiết kế happy path.

CURRENT_CODE CR-05 (20/11/2026), UI-03 web: khi bấm gửi, tin người dùng hiện ngay trong log với nhãn “Đang gửi…”, xóa composer và cuộn đến cuối. Hiện bong bóng trợ lý “AI đang suy nghĩ” với ba chấm động trong lúc chờ; thao tác report/resolve dùng “Đang gửi báo cáo”/“Đang cập nhật”. Chỉ thay bằng lịch sử thật sau phản hồi server. Lỗi mạng/timeout dừng ba chấm, giữ tin với nhãn “Chưa xác nhận • Bấm Thử lại”; retry giữ cùng key/payload và không thêm bản sao. Lỗi 409/422 bỏ tin chưa nhận, phục hồi bản nháp nếu composer rỗng, đồng bộ lại phiên đã có. Đăng xuất dọn nội dung và bỏ phản hồi đến muộn. Nhãn chờ có role=status; các chấm aria-hidden, tắt animation khi prefers-reduced-motion. Không hiển thị tin tại client như bằng chứng server đã lưu. [Evidence](../../tasks/verification-cr05.md).

## 2. Wireframe phiên hỗ trợ

CURRENT_CODE CR-13: câu hỏi quan sát trong chat được backend chọn theo nhánh, không lặp kết quả đã trả lời. Ví dụ máy tính không mở lên → người dùng báo nguồn điện bình thường → hỏi đèn báo → tiếng quạt. Câu “hãy báo cáo lên KTV cho mình” chuyển sang luồng tạo phiếu; biên nhận chỉ xuất hiện khi server thực sự commit. Hết câu hỏi hoặc không thể kiểm tra thì đề nghị KTV; người dùng vẫn có thể yêu cầu chuyển ngay từ đầu. IT đọc phần PHÂN NHÁNH SƠ BỘ, kết quả người dùng nêu và CHƯA XÁC ĐỊNH trong mô tả phiếu hiện có, kèm hướng kiểm tra chưa xác minh. Chưa bổ sung panel IT tương tác riêng. [Evidence](../../tasks/verification-cr13.md).

CURRENT_CODE CR-12 (20/11/2026): mở Phòng và công việc cần hỗ trợ ngay từ đầu và khi tạo mới; nhãn chọn Loại công việc / thiết bị, kèm mô tả vấn đề trong composer. Người dùng có thể nêu trực tiếp trong chat thay lựa chọn. Khôi phục/tin trả về còn needs_context hoặc needs_description giữ picker mở dù chưa yêu cầu report; đủ thông tin tự thu gọn. Phòng từ QR/form đang chọn được đưa vào phiên mới, không hỏi lại khi đã có; danh mục mới vẫn cần xác định cho công việc mới. Backend chặn hướng dẫn thiếu thông tin, không chỉ kiểm tra UI. [Evidence](../../tasks/verification-cr12.md).

CURRENT_CODE CR-11 (20/11/2026): lịch sử hiện nhãn kết quả từng phiên; ticket resolved hiện Chờ xác nhận hoàn thành, ticket closed + session handed_off hiện Đã xử lý xong và nút Xóa phiên. Hộp xác nhận nêu phiếu/kết quả vẫn giữ; trong lúc DELETE khóa thao tác ghi/xóa xung đột. Lỗi giữ phiên và cho thử lại; thành công tải lại danh sách, lùi trang nếu trang cuối hết dữ liệu, dọn khung đang mở nếu chính phiên đó bị xóa. Không tự xóa phiên tự khắc phục chưa báo cáo. Backend kiểm tra lại điều kiện, không tin cờ client. [Evidence](../../tasks/verification-cr11.md).

CURRENT_CODE CR-10 (20/11/2026): vùng hội thoại có `data-auto-dismiss="false"`; script feedback chung không tự xóa trạng thái lịch sử, gửi tin, receipt hoặc chỉ báo chờ trong vùng này. Trạng thái được client hội thoại cập nhật/dọn theo request và lifecycle. Thông báo tạm ngoài vùng chat vẫn tự ẩn. Sửa lỗi phân trang sau khi trang mở hơn 5 giây; không đổi API/quyền. [Evidence](../../tasks/verification-cr10.md).

CURRENT_CODE CR-09 (20/11/2026): sau phản hồi JSON thành công cho lượt chat, câu trả lời trợ lý cuối hiện dần chữ, tối đa khoảng 80 nhịp × 20ms, có con trỏ và nút Hiện toàn bộ. Lịch sử đã lưu, báo cáo/resolve và reduced motion hiển thị ngay. Đổi phiên, tạo mới, gửi tiếp, chuyển sang thủ công hoặc logout kết thúc/hủy timer; không ép cuộn khi người dùng đang đọc tin cũ. Bản đầy đủ dành cho screen reader được công bố một lần, phần chữ động aria-hidden. Đây là hiệu ứng trình bày sau nhận phản hồi đầy đủ, không phải streaming token/model; không đổi backend, bản lưu hoặc độ trễ provider. [Evidence](../../tasks/verification-cr09.md).

CURRENT_CODE CR-08 (20/11/2026): các nút chat/chuyển chế độ có phản hồi hover/nhấn và viền lóe ngắn khi click; hỗ trợ click do bàn phím. Khi gửi chat/report/resolve hoặc tải lịch sử, nhãn nút đổi sang Đang… kèm spinner và aria-busy. Khóa nút gửi/report/resolve trong lúc gửi hoặc đọc phiên; nút tạo mới khóa trong lúc request ghi dữ liệu đang chạy để không bỏ ý định chưa xác nhận. Cuộc trò chuyện mới xóa receipt/retry/nội dung cũ, context và tham chiếu phiên trên client, hiện “Đã mở cuộc trò chuyện mới. Bạn có thể nhập tin nhắn.”; không xóa lịch sử server. Phản hồi đọc phiên cũ đến muộn không được ghi đè khung mới. prefers-reduced-motion tắt animation/biến đổi vị trí nhưng vẫn giữ viền phản hồi và nhãn xử lý. [Evidence](../../tasks/verification-cr08.md).

```text
Phòng A203 · Máy chiếu                 [Danh sách phiên]
Trạng thái: Đang thu thập thông tin

[Yêu cầu hỗ trợ trực tiếp]   <- luôn thấy, không hứa KTV đã tới

Giảng viên: Máy chiếu không có hình.
Trợ lý: Màn chiếu có hiện thông báo không?
[Trả lời bằng lựa chọn hợp lệ / nội dung mô tả]

Thẻ hướng dẫn đã duyệt (khi backend cấp):
  Tên bước và nội dung cố định
  [Đã được] [Chưa được] [Không thể thực hiện]

Tin nhắn / mô tả bổ sung
[Nhập nội dung...] [Gửi]

Trạng thái gửi: đã lưu / đang xử lý / chưa xác nhận
[Báo lỗi bằng form trực tiếp]
```

Không phát đồng thời hai thẻ đang hoạt động. Thẻ cũ là lịch sử, nút kết quả bị vô hiệu với giải thích khi đã chốt hoặc phiên bàn giao.

## 3. Tương tác chính

| Tình huống | UI làm | UI không làm |
| --- | --- | --- |
| Chưa biết phòng | Cho chọn/xác nhận vị trí và contact đã cấu hình | Không tự đoán QR/phòng hoặc gọi AI trước phiên |
| Nhấn gửi | Tạo ID/key một lần, disable gửi lặp cục bộ, giữ đường thoát | Không chỉ dựa vào disable để chống trùng server |
| Sau 5 giây | Báo chậm, nút trực tiếp còn hiện | Không tự nói provider bảo trì |
| Mất response | Ghi chưa xác nhận, cho tra/retry cùng key | Không tạo key mới cho cùng intent |
| 409 | Tải state mới, giữ dữ liệu chưa gửi và hỏi lại khi cần | Không ghi đè bằng state cũ |
| Đã chuyển cấp | Dừng controls hướng dẫn, lấy version/state mới | Không render AI muộn như câu trả lời đang hoạt động |
| Model lỗi/quota | Hiển thị fallback/receipt/phiếu thực | Không hiện hoàn thành chỉ vì hết spinner |
| Key/payload mismatch | Giải thích đây là intent khác, giữ nội dung | Không tự đổi key và gửi nhiều phiếu trong nền |
| Report liên kết ticket cũ | Tách tiến độ ticket và việc report mới đã được tiếp nhận chưa | Không dùng tên/người báo trước để trấn an nếu chưa có quyền |

## 4. M1b trước khi có agent — checkpoint lịch sử

Các bullet M1b bên dưới áp dụng bản UI cũ; portal hiện dùng CR-01–13 và endpoint CURRENT_CODE ở 03. Không quay lại popup/chat điền nháp để làm theo hướng dẫn lịch sử.

### Cập nhật CR-01 — yêu cầu làm lại ngày 19/11/2026

Trang báo sự cố có hai cách rõ ràng: **Báo cáo thủ công** giữ form hiện tại; **Nhờ AI hỗ trợ** mở hội thoại lưu trên server. Người dùng mô tả, bổ sung phòng/danh mục bằng lời hoặc lựa chọn trong chat, thử hướng dẫn, và nói “Gửi báo cáo giúp tôi” hoặc bấm nút gửi ngay trong chat. Backend dùng dữ liệu gốc đã lưu, hỏi phần còn thiếu, tạo phiếu và trả mã thật; không chuyển sang form thủ công. Lịch sử phiên là chức năng phụ trong luồng AI, không còn ba chức năng cạnh tranh ở cấp trang.

CR-01 tận dụng provider/prompt chat đang có; chưa đồng nghĩa triển khai kho guide published, eval hoặc toàn bộ agent M3/M4. Model chỉ đề xuất câu trả lời; quyền gửi, người báo, ưu tiên và dữ liệu phiếu do backend quyết định. Notification hiện chỉ là kênh database nên CR-01 lưu notification cùng transaction phiếu/report, chưa cần gọi mạng/outbox worker. Receipt handoff vẫn lưu trước transaction hoàn tất để retry phục hồi. Outbox đa kênh, guide và vận hành còn theo roadmap.

- Bố cục từng gộp một nút nổi/ba mục là lịch sử trước CR-01; portal hiện dùng hai cách báo ngay trên trang theo mục CR-01 phía trên, không còn launcher nổi.
- Hội thoại CR-01 được lưu trên server và gửi báo cáo trực tiếp; không còn luồng “điền nháp rồi bắt gửi form” ở giao diện chính. Endpoint chat cũ vẫn được giữ tương thích, không được nhầm dữ liệu chat cũ trong trình duyệt là lịch sử server mới.
- UI-01/02/03 có thể lưu và đọc lại mô tả/tin đầu.
- Không có nút gửi tin tiếp tới endpoint TARGET chưa triển khai.
- Không lấy chat cũ gắn vào rồi nói tất cả hội thoại đã lưu.
- Có nhãn rõ “Đã lưu phiên” thay “AI đã xử lý”.
- Form báo sự cố cũ vẫn dùng được; tới M2 mới nối nút bàn giao mới có contract.
- Nếu dùng placeholder chức năng chưa bật, ghi rõ chưa khả dụng; không giả ticket ID hoặc tiến độ.

## 5. Sau khi bàn giao và khi bấm nhầm — TARGET mở rộng

CURRENT_CODE hiển thị receipt ticket_number/link và khóa chat handed_off, chưa có các mốc report acknowledgement/delivery/follow-up riêng. CR-01 có action resolve và cho chat tiếp khi chưa bàn giao; chưa có shortcut hoàn tác 10 phút hoặc endpoint reopenings. CR-11 thêm xóa mềm phiên có ticket closed. Không vẽ nút theo TARGET như đã có chức năng.

UI-05 hiển thị các mốc riêng: ý định đã nhận; phiếu đã tạo/liên kết; thông báo pending/sent/failed; report đã/chưa tiếp nhận; assignment/progress của ticket.

Resolved hiện nút Sự cố vẫn còn. Shortcut hoàn tác 10 phút không được làm mất chức năng báo tiếp sau đó. Ticket đã đóng chỉ gửi yêu cầu xem xét xử lý lại, không hiển thị nút “tự mở lại phiếu” cho giảng viên.

## 6. Quản trị/KTV

Admin queue phải lọc report chưa tiếp nhận và ticket chưa phân công riêng. Mỗi report có nhãn tổng hợp AI và facts gốc. Không hiển thị phần AI như chẩn đoán đã xác minh.

KTV chỉ xem công việc được giao, các bước giảng viên đã thử, kết quả và ảnh có quyền. Giữ điều kiện xác nhận lịch/minh chứng/đóng phiếu hiện có. Không tự thay một click giải quyết mọi yêu cầu nghiệp vụ cũ.

## 7. Accessibility và mobile

- Các nút có nhãn chữ, không dựa riêng màu đỏ/xanh; hỗ trợ bàn phím và focus rõ.
- Khu vực cập nhật async dùng thông báo trạng thái phù hợp screen reader, không cướp focus ở mỗi tin.
- Không bắt giữ nút/gesture phức tạp để gọi hỗ trợ trực tiếp.
- Danh sách/thẻ vừa màn hình nhỏ, không yêu cầu cuộn ngang để bấm hỗ trợ.
- Không render HTML model; text và ảnh phải an toàn.
- Web/app cùng một chính sách action/state, không để mobile tự suy đoán trạng thái.
- Logout/đổi tài khoản xóa state và subscription; không lộ preview chat trên màn khóa.

## 8. Nghiệm thu UI

TC-004/018/019/020/025 cần bằng chứng trình duyệt/thiết bị thật. Chụp cả empty/loading/error, mất mạng, pending và trạng thái sau chuyển cấp; không chỉ screenshot màn chat thành công. UI của API chưa triển khai không được đánh dấu hoàn thành.

## KB-01 · Kho tri thức sự cố

- User vào Kho tri thức từ thanh điều hướng hoặc từ trang báo sự cố đã nhận mã phòng qua QR. Chọn cơ sở và phòng, chọn thiết bị nếu cần, tra triệu chứng, kiểm tra điều kiện và thử từng bước. Hỏi trợ lý mở tin nhắn nháp. Báo sự cố mở phiếu nháp. Người dùng kiểm tra nội dung trước khi gửi.
- KTV có lối tra cứu từ chi tiết phiếu được giao. Ghi bước thực tế và kết quả kiểm tra trong cùng biểu mẫu hoàn tất có ảnh minh chứng. Thiếu thiết bị vẫn hoàn tất phiếu theo cách cũ.
- Quản trị quản lý thiết bị tại chi tiết phòng. Màn kiểm duyệt có danh sách theo trạng thái, đối chiếu nguồn với bản dành cho người dùng, viết lại bằng AI theo yêu cầu, trả về nháp, duyệt, tạo phiên bản mới và thu hồi. Không hiện bản chưa duyệt cho người tra cứu.

## KB-02 · Khi số hướng dẫn bằng 0

Trạng thái ca của chủ phiếu và KTV được hiển thị trước danh sách hướng dẫn. Bấm Xem phiếu hoặc Bổ sung cách sửa sẽ mở đúng phiếu đã đóng. Phòng chưa có thiết bị vẫn có biểu mẫu lưu thao tác và kết quả. Quản trị vào Cần bổ sung, xem trường thiếu, đăng ký thiết bị nếu có quyền và xác nhận đúng máy. Sau đó kiểm tra Chờ duyệt. Số hướng dẫn chỉ tính nội dung đủ điều kiện sử dụng.

## KB-03 · KTV gửi kết quả ngay khi sửa xong

Web hiển thị Cách khắc phục, Kết quả kiểm tra sau khi sửa và Ảnh minh chứng trong một biểu mẫu. Dùng mục “Chưa sửa xong? Ghi tiến độ” để lưu ghi chú riêng. Khi lưu tiến độ thành công, nội dung đang soạn trong biểu mẫu hoàn thành được giữ tại trang hiện tại. Sau khi gửi, KTV có thể đọc lại kết quả ngay trên phiếu. Flutter mở hộp thoại cuộn được, giữ nội dung và ảnh đã chọn nếu máy chủ từ chối.

```mermaid
flowchart TD
    A[Xác nhận lịch] --> B[Bắt đầu xử lý]
    B --> C[Đang xử lý]
    C -->|Lưu tiến độ| C
    C -->|Cách khắc phục, kết quả kiểm tra và ảnh| D[Chờ quản lý xác nhận]
    D -->|Xác nhận hoàn thành| E{Đã xác định máy?}
    E -->|Chưa| F[Quản trị xác nhận thiết bị]
    F --> G[Chờ duyệt hướng dẫn]
    E -->|Rồi| G
    G -->|Được duyệt| H[Tra cứu và trợ lý AI]
```

Sơ đồ áp dụng cho phiếu có đủ cơ sở, phòng và danh mục.

## KB-04 · Đối chiếu trong màn hình duyệt

Khu vực Đối chiếu hướng dẫn hiển thị thông tin máy, phạm vi, phiên bản, điều kiện, thao tác và kiểm tra. Kiểm tra lại dùng nội dung đang nhập. So sánh bằng Gemini là tùy chọn. Admin có thể gộp, xuất bản riêng nếu khác, hoặc mở bài hiện có trong tab mới để tạo phiên bản. Chỉ nút xác nhận quyết định kèm xác nhận an toàn mới duyệt. Bài chính có lịch sử phân trang. Ca đã gộp có nút tách để duyệt lại.

## KB-AI-06 · Chuyển từ Kho tri thức sang báo sự cố

Biểu mẫu hiển thị nguồn vị trí từ Kho tri thức, giữ triệu chứng cả khi chưa chọn máy và chỉ gửi máy khi phòng, danh mục còn khớp. Đổi danh mục lúc phòng đang tải cũng phải kiểm tra lại. Ở chiều rộng tối đa 420 px, nút Tin nhắn thu gọn thành biểu tượng trên trang Kho và biểu mẫu, giữ tên truy cập và số chưa đọc.

## KB-AI-08 · Giữ nội dung khi chuyển màn hình

Nút **Hỏi trợ lý AI** đọc triệu chứng vừa nhập trong ô **Tìm bằng AI**. Sau khi thử chưa khắc phục được hoặc không thể thực hiện, mở **Báo sự cố** hoặc **Hỏi trợ lý AI** sẽ mang theo các bước đã thử, kể cả khi tải lại đường dẫn bàn giao. Khi gửi bước thành công, máy có sẵn nằm trước nhóm **Loại chưa đăng ký trong phòng**. Nếu chỉ có loại chưa đăng ký thì người dùng chọn loại. Trong quản trị, sau đổi tiêu đề vẫn hiện chi tiết ca đang mở. Quay về danh sách giữ từ khóa tìm kiếm ban đầu.

## KB-AI-07 · Gửi một bước đã giúp khắc phục trên web

Sau cuộc gọi hoặc trong Chat, chọn **Đã giải quyết**. Kiểm tra phòng, chọn máy hoặc loại máy, chọn một dòng rồi bấm **Xác nhận và gửi vào Kho tri thức**. **Quay lại** giữ nguyên phiên. **Chỉ đóng phiên** lưu trạng thái đã giải quyết. Nếu thiếu phòng hoặc dòng phù hợp, giao diện giải thích lý do.

Trong **Tin nhắn → Hỏi Trợ lý Helpdesk**, lịch sử có mã phiên. Có thể mở phiên **Đã giải quyết** và chọn **Gửi vào Kho tri thức** khi chưa gửi. Quản trị có quyền kiểm duyệt đối chiếu dòng **Trợ lý AI #mã phiên** trong **Kho tri thức → Cần bổ sung** khi còn thiếu máy hoặc **Chờ duyệt** khi có máy. Chọn **Xem chi tiết** để kiểm tra bước người dùng đã xác nhận.
