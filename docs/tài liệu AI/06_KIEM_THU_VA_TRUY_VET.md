# 06 — Kiểm thử, truy vết và nghiệm thu

## 1. Trạng thái bằng chứng

### AI-BRIEF-02 · Máy in mất kết nối trên trang quản trị ngày 23/12/2026

Baseline 114c005 cùng các thay đổi AI-CHAT-04 local. Đối chiếu AI-FR-008/014, AI-NFR-005, UC-04, TC-012/021. Đọc MySQL local trong giao dịch chỉ đọc và render `shared.incident-brief` qua CLI. Trước sửa, phiếu 29 có trạng thái new, danh mục Máy in và tóm tắt AI, nhưng tools rỗng nên Blade không tạo dòng gợi ý. Sau sửa, cùng phiếu H302 trả hai gợi ý và HTML có `incident-kit`. Không sửa phiếu hay gửi thông báo.

- `php -d extension=gd vendor/bin/phpunit --colors=never --no-progress tests/Feature/PrinterIncidentToolsTest.php` ban đầu thất bại ở trang quản trị và phiếu thủ công. Phát hiện thêm trường hợp phần kiểm tra nhiều dòng làm nhận nhầm thiết bị. Đã sửa và kiểm tra cả lúc đổi vai trò. Dùng quyền thực từ migration cho nhân viên được phân công, kiểm tra nhân viên khác nhận 403.
- `php -d extension=gd vendor/bin/phpunit --colors=never --no-progress tests/Feature/PrinterIncidentToolsTest.php tests/Feature/AssistantContinuityTest.php` đạt 32 ca và 354 assertions, gồm hiển thị trước phân công, API, trang nhân viên, kết quả đã in được, dấu hiệu nguy hiểm và cập nhật sau các bước kiểm tra.
- `php -d extension=gd vendor/bin/phpunit --colors=never --no-progress` đạt 362 ca và 4.328 assertions trên SQLite trong bộ nhớ. `node --test --test-reporter=spec "tests/JavaScript/*.test.cjs" "tests/js/*.test.mjs"` đạt 82/82 ca. Chưa xác minh giao diện trong trình duyệt đang đăng nhập hoặc kết nối máy in thật.

### AI-CHAT-04 · Điền danh mục và kiểm tra trước khi gửi ngày 23/12/2026

Đối chiếu AI-FR-008, AI-NFR-005, UC-04, BR-44/45 và TC-012/021. Baseline 114c005. Trước sửa, bốn ca mới trong AssistantContinuityTest trả danh mục trống, sai hoặc đã xóa. Chrome tái hiện chọn đúng ID nhưng nhãn trên màn hình vẫn là lời nhắc chọn danh mục. Các ca bổ sung phát hiện lỗi nhận diện thiết bị kết nối, đính chính sau bản nháp, tiêu đề khi mất đồng bộ và luồng cũ /customer/portal/chat.

| Lệnh đã chạy | Kết quả |
| --- | --- |
| `php -d extension=gd vendor/bin/phpunit --colors=never --no-progress tests/Feature/AssistantContinuityTest.php tests/Feature/HelpdeskChatTest.php` | 36 ca, 365 assertions. Phiếu H301 giữ đúng danh mục và tóm tắt khi gửi. Sửa danh mục loại tóm tắt cũ. |
| `php -d extension=gd vendor/bin/phpunit --colors=never --no-progress` | 359 ca, 4.306 assertions, SQLite trong bộ nhớ. |
| `node --test --test-reporter=spec "tests/JavaScript/*.test.cjs" "tests/js/*.test.mjs"` | 82/82 ca. |
| `node tests/browser/assistant-report-smoke.mjs` | Chrome đạt 6 tình huống gồm Chat, Voice trên màn hình 390 px, ghi chú chưa đồng bộ, danh mục chưa xác định, sửa khi tải và form thủ công. Dùng Blade với trình đơn thật, chặn gửi và kiểm tra FormData. |
| `node tests/browser/assistant-widget-smoke.mjs` và `node tests/browser/mobile-voice-smoke.mjs` | Đạt kiểm tra liên kết bản nháp, thử lại và chuyển Voice sang Chat trong môi trường mô phỏng. |
| `php artisan migrate --path=database/migrations/2026_12_23_120000_add_printer_issue_category.php --no-interaction` | Chỉ chạy migration này trên MySQL local. migrate:status chuyển từ Pending sang Ran, batch 42. Danh mục tăng từ 6 lên 7, có Máy in. Không gán quyền nhân viên. |

Không gọi API nhà cung cấp thật, không gửi phiếu hoặc thông báo thật. Chưa kiểm chứng mô hình, mic, thiết bị di động thật hay phân công tại cơ sở. Local chưa có nhân viên hoạt động ở thời điểm kiểm tra. Cần thử lại bằng tài khoản có quyền, mở bản nháp từ cuộc trao đổi về máy in H301, kiểm tra thông tin trước khi gửi và thử đổi danh mục.

### AI-CHAT-03 · Kiểm thử tự động ngày 22/12/2026

CURRENT_CODE trong workspace. Chưa kiểm chứng trên hệ thống triển khai.

| Phạm vi | Lệnh | Kết quả |
| --- | --- | --- |
| PHP lần đầu, CLI chưa bật GD | `php vendor/bin/phpunit --colors=never --no-progress` | 322 ca, 2.346 assertions, 172 thất bại, 4 lỗi, 1 ca bị đánh dấu rủi ro |
| Hồi quy trợ lý và bàn giao | `php vendor/bin/phpunit tests/Feature/AssistantContinuityTest.php` | 22 ca, 261 assertions |
| Toàn bộ PHPUnit | `php -d extension=gd vendor/bin/phpunit --colors=never --no-progress` | 347 ca, 4.207 assertions, 0 lỗi, 0 thất bại |
| Đảo thứ tự | Thêm `--order-by=random --random-order-seed=20261222` vào lệnh trên | 347 ca, 4.207 assertions, 0 lỗi, 0 thất bại |
| Node | `node --test --test-reporter=spec "tests/JavaScript/*.test.cjs" "tests/js/*.test.mjs"` | Từ 12/70 ca thất bại đến 82/82 đạt, không bỏ qua ca nào |
| Chrome headless | `node tests/browser/assistant-widget-smoke.mjs` | Đạt ở 390 và 1.440 px. Render Blade thật, fetch giả lập, chặn kết nối mạng của trang. Thử lại lịch sử và gửi tin sau 503, kiểm tra mã gửi lại, số tin, chiều rộng nút và liên kết bản nháp. |
| Kiểm tra tĩnh | `php -l`, BladeCompiler và TOKEN_PARSE, `node --check`, `git diff --check` | Đạt trên 51 tệp PHP, 22 view, 21 tệp JS mới hoặc đang sửa. Git chỉ đối chiếu phần đã theo dõi. |

Dùng PHP 8.3.36, PHPUnit 11.5.57 và SQLite :memory:. Nếu CLI đã bật GD, bỏ `-d extension=gd`. Chrome dùng CHROME_PATH nếu có. Không chạy migrate:fresh. TestCase chặn HTTP ngoài ý muốn từ Laravel, tách thư mục ảnh và tắt thông tin kết nối thật. Dùng HTTP giả lập, thông báo nội bộ hoặc Notification::fake. Một lượt MobileApiTest ban đầu tạo tệp PNG thử 68 byte trong vùng ảnh riêng. Đã đối chiếu nội dung và chuyển đúng tệp thử sang storage/framework/testing trước khi cô lập cả ba disk.

Đã tái hiện lỗi giữ phòng bị phủ nhận, lấy câu tra cứu làm vị trí sửa chữa, lẫn mã phòng khác trong tiêu đề do AI trả về, bỏ triệu chứng khi câu hỏi và dấu hiệu mới nằm cùng tin, gửi lại lượt thoại đã đổi nội dung, mic tự nâng mức nền theo giọng đều và hẹn giờ xóa vùng trạng thái. Có ca kiểm tra mùi khét, mất mạng có dây, Wi-Fi, đèn báo máy chiếu và mô tả đã sửa.

Đã rà lại kỳ vọng theo hợp đồng. Chat nhân viên được ẩn theo tài khoản, phiên AI bị xóa vĩnh viễn. Portal dùng widget chung và chuyển phiếu qua bản nháp. Test ảnh phải chứng minh tải lên thành công, đọc được qua đường dẫn xác thực và không lưu công khai. Các test dùng vai trò và cơ sở từ migration. Test Voice phân biệt tra cứu đang chờ (pending) và xác nhận quá sớm (unconfirmed), sau đó yêu cầu lượt mới để xác nhận.

Chưa chạy ba kịch bản Chrome của giao diện support cũ. Chưa kiểm tra MySQL, độ trễ dịch vụ, nhận dạng giọng nói, loa ngoài, thiết bị thật, chi phí hay di chuyển ảnh cũ. Xem [hướng dẫn chuyển ảnh và đăng nhập lại](../mobile-api.md).

### AI-CHAT-02 · Kiểm thử thủ công cho hội thoại assistant (22/12/2026)

Chưa chạy. Kiểm tra cả widget và trang Chat trong cùng phiên ACTIVE. Dùng phòng thực trong danh mục local và tài khoản có quyền. Đối chiếu TC-003/005/012/021.

| Luồng | Điều cần kiểm tra |
| --- | --- |
| Báo sự cố qua Chat, xác nhận phòng rồi mở Voice | Đúng phòng, đúng thiết bị, tiếp tục ý gần nhất. Không nhầm hướng dẫn đã đưa với bước đã thử. |
| Báo kết quả một bước, đi qua hơn 16 tin rồi hỏi lại | Đối chiếu lời báo và câu hướng dẫn liên quan. Ghi nhận nếu trợ lý hỏi lại hoặc suy diễn kết quả. |
| Vừa nói đính chính, ngắt lời, chuyển sang Chat và nhắn ngay | Chờ lưu, kiểm tra phụ đề cuối, trạng thái phòng, tin mới và bản nháp sau tải lại. |
| Hỏi vị trí phòng khác rồi đổi phòng sửa chữa | Tra cứu giữ vị trí, đính chính loại lựa chọn cũ. Mã trùng cần cơ sở. Nút xác nhận cũ ở tab khác không ghi đè. |
| Nêu rõ “Sự cố khác” rồi mở phiếu nháp | Giữ lịch sử để đọc, không mang vị trí, bước hoặc tóm tắt cũ vào phiếu mới. |
| Đổi phiên, tài khoản hoặc vai trò | Không lẫn dữ liệu. Quản lý không thấy thao tác tạo phiếu nhanh. |
| Lỗi mạng khi gửi tin hoặc AI tạm ngừng | Thử gửi lại đúng tin, kiểm tra chỉ có một bản ghi người dùng. Bản nháp không bị thay bằng thông báo lỗi. |
| Mở một phiên ở hai tab, gửi hai nội dung kế tiếp nhau | Phản hồi cũ về muộn không thay bản nháp của lượt mới. Kiểm tra thứ tự tin sau khi mở lại. |

### Các mốc xác minh trước AI-CHAT-02

Checkpoint hiện tại đến CR-13 (20/11/2026): **276 PHP / 2892 assertions, 62 JavaScript**, Chrome bố cục 1440/390px với service SQLite :memory: và model giả. [CR-13](../../tasks/verification-cr13.md) sở hữu bằng chứng; số liệu các đoạn M1a/CR-01–03 phía dưới là lịch sử, không phải kết quả hiện tại. Ollama thật đã smoke tại LOCAL-AI-01/CR-02 và E2E local cũ; chưa eval model thật sau CR-13, chưa nghiệm thu staging/MySQL concurrency/screen reader. [DOC-SYNC-01](../../tasks/verification-doc-sync01.md) kiểm tra tài liệu, không phải một đợt unit test/runtime mới.

Bằng chứng hiện có là [M1a](../../tasks/verification-m1a.md) và [review M1b](../../tasks/verification-m1b.md). Các TC dưới đây là thiết kế kiểm thử; chỉ những phần có evidence mới được coi là kiểm chứng. Viết tên test dự kiến không chứng minh nó đã tồn tại.

Lịch sử M1a: toàn suite 135 đạt, 1 lỗi nền. Review M1b ngày 19/11/2026: PHP 143 đạt / 1956 assertions; JavaScript 30 đạt (17 ca M1b); Chrome với API giả đạt 4 viewport. BASE-001 đã sửa. Browser kết nối backend/staging, screen reader và MySQL concurrency chưa nghiệm thu; xem giới hạn trong evidence M1b.

CR-01 cập nhật ngày 20/11/2026: [evidence](../../tasks/verification-cr01.md), PHP 158 passed / 2119 assertions, JavaScript 38 passed, Chrome API giả bốn viewport. Migration local đã chạy; provider chưa cấu hình khóa. Các ca CR-01 chứng minh một phần yêu cầu bên dưới, không thay bộ TC/UAT TARGET.

CR-02: [evidence](../../tasks/verification-cr02.md), toàn suite 168 passed / 2175 assertions, sáu test brief 45 assertions; smoke model Ollama thật riêng 1 test/15 assertions. Bao phủ phần bản bàn giao AI-FR-008, BR-41 và quyền KTV; chưa thay UAT/AI eval.

CR-02D (20/11/2026): [evidence](../../tasks/verification-cr02.md), sửa nhận diện yêu cầu báo cáo và giữ brief khi bổ sung phòng/danh mục chưa biết; toàn suite 180 passed / 2235 assertions với SQLite bộ nhớ và fake HTTP.

CR-03 (20/11/2026): [evidence](../../tasks/verification-cr03.md), đồng bộ chặn phiếu AI trùng cùng phòng/danh mục với phiếu chưa hoàn tất qua TicketCreationService; toàn suite tại checkpoint đó **192 passed / 2396 assertions**. Chưa phân biệt triệu chứng/thiết bị chi tiết hoặc nghiệm thu production.

## 2. Chiến lược

- Unit: transition guard, eligibility, quota reservation, prompt context và DTO redaction.
- Feature/integration: auth, validation, DB constraints, transaction, outbox, routes, provider fake.
- UI: trình duyệt thật cho web; accessibility, lỗi mạng và state đồng bộ.
- Flutter: analyze/unit/widget và integration API trên thiết bị/emulator.
- MySQL: concurrency, isolation, unique và lock dùng cấu hình riêng, không suy từ SQLite.
- AI eval: hội thoại đa lượt có đáp án do chuyên môn duyệt, tách đợt API thật có ngân sách.
- Staging: lỗi phụ thuộc, queue restart, circuit breaker, ngân sách, backup/restore và rollback.

## 3. Ma trận truy vết

| Yêu cầu | Mốc/task nhóm | Test cases | Bằng chứng hiện tại |
| --- | --- | --- | --- |
| AI-FR-001 | M1a/M1b | TC-001, TC-002 | SupportSessionTest, SupportSessionUiTest; chọn phòng/thiết bị và lỗi form qua JS/smoke giả |
| AI-FR-002 | M1a/M1b/M3 | TC-003, TC-004 | CR-01 lưu lượt tiếp, đọc lịch sử server, reload/logout: SupportConversationTest và JS; orchestration guide M3 còn TARGET |
| AI-FR-003 | M1a/M2/M3 | TC-005, TC-006 | CR-01 có receipt, replay/mismatch/version, rollback và retry tạo phiếu trong SQLite; MySQL concurrency chưa test |
| AI-FR-004 | CR-12/13 + M3/M4 | TC-007, TC-034/035 | Intake/phân nhánh quan sát đã test bằng SupportIntakeTest/SupportDiagnosticFlowTest; guide question_code/eligibility đầy đủ còn TARGET |
| AI-FR-005 | M3/M4/M7 | TC-008, TC-009 | TARGET |
| AI-FR-006 | M3 | TC-010 | TARGET |
| AI-FR-007, AI-FR-008 | M2/M4 + CR-01 | TC-011, TC-012 | Gửi phiếu trong chat, facts người báo, DB notification atomic và retry đã test; outbox/giao nhận mạng còn TARGET |
| AI-FR-009, AI-FR-010 | M2 + CR-03 | TC-013, TC-014 | CR-03 chặn trùng cùng phòng/danh mục chưa xử lý (SupportConversationTest); so khớp symptom/thiết bị chi tiết và AI-FR-010 còn TARGET |
| AI-FR-011, AI-FR-016 | M5 | TC-015, TC-016 | TARGET |
| AI-FR-012 | CR-01 + M4 | TC-017 | Có action resolve và tiếp tục chat trước bàn giao; shortcut 10 phút/reopenings/follow-up riêng còn TARGET |
| AI-FR-013 | M3/M5 | TC-009 | TARGET |
| AI-FR-014 | M1b/M4 | TC-004, TC-018 | CR-01 có hai chế độ, composer, gửi phiếu tại chỗ; PHP/JS và Chrome fake đạt; UAT staging/screen reader còn chờ |
| AI-FR-015 | M6 | TC-019, TC-020 | TARGET |
| AI-FR-019 | CR-11 | TC-033 | SupportSessionDeletionTest + JS/Chrome fake: quyền/điều kiện closed, xóa mềm giữ phiếu, chặn GET/replay và dọn UI |
| AI-FR-017, AI-FR-018 | M2/M4 + CR-01 | TC-021, TC-022 | CR-01 có fallback provider, gửi báo cáo không cần AI; chưa nghiệm thu circuit breaker/guide đầy đủ |
| AI-NFR-001 | M1a/M2/M6 | TC-023 | M1a chỉ phiên/tin đã test |
| AI-NFR-002 | CR-01/13 + M3/M4 | TC-024, TC-035 | Policy/input guard, không tạo phiếu từ model; CR-13 safety stop/unknown/projection có test. Published guide/eligibility và eval safety đầy đủ còn TARGET |
| AI-NFR-003 | M2/M3/M4 | TC-006, TC-025 | SQLite constraint/rollback phiên đã test; MySQL TARGET |
| AI-NFR-004 | M2/M4 | TC-021, TC-026 | TARGET |
| AI-NFR-005 | CR-07/12 + M4 | TC-027, TC-034 | Quota command chat 40/12, trần trước ghi 200 và clarify không gọi provider đã test; reservation/ledger tiền/token/concurrency phân tán còn TARGET |
| AI-NFR-006 | M1a/M4/M8 | TC-028 | M1a redaction/error đã test; toàn data lifecycle TARGET |
| AI-NFR-007 | M8 | TC-029 | TARGET |
| AI-NFR-008 | M1a/CR-01–13/M8 | TC-030/033–035 | API/Swagger và các test PHP/JS cập nhật theo CR; client compatibility xuyên phiên bản và app thật chưa đủ |
| AI-NFR-009 | M8 | TC-031 | TARGET |
| AI-NFR-010 | M7 | TC-032 | TARGET |

Task cụ thể phải gắn các ID trong ma trận. Nếu một FR chưa có task/test tương ứng sau thay đổi, cập nhật ma trận trước khi báo hoàn tất.

## 4. Test cases chuẩn

| ID | Đầu vào/tình huống | Kết quả cần quan sát |
| --- | --- | --- |
| TC-001 | Customer hợp lệ tạo phiên phòng thật | Một phiên collecting, version=1, một tin gốc; không tạo phiếu/gọi AI |
| TC-002 | Phòng sai, thiết bị khác phòng, input rỗng/quá dài, client gán quyền | 422, không có dữ liệu dở dang |
| TC-033 | Xóa phiên đã báo cáo và hoàn tất (AI-FR-019, BR-43, CR-11) | Chỉ chủ phiên handed_off/ticket closed; chặn resolved/reopened/chưa báo cáo; xóa mềm giữ hồ sơ, chặn GET/replay; xác nhận/lỗi/retry/phân trang/logout đúng. SupportSessionDeletionTest, JS và Chrome fake; [evidence](../../tasks/verification-cr11.md) |
| TC-034 | Xác định phòng/công việc trước hướng dẫn (CR-12, BR-44, AI-FR-004) | Thiếu phòng/danh mục/mô tả không gọi provider; QR/ngữ cảnh đã biết được giữ; không tính lời chào là sự cố, replay và bản ghi gốc còn nguyên; đủ thông tin mới hướng dẫn. SupportIntakeTest, JS/Chrome fake, [evidence](../../tasks/verification-cr12.md) |
| TC-035 | Phân nhánh quan sát và bàn giao đúng ý định (CR-13, BR-45) | Giữ kết quả, không lặp bước; phân biệt chưa biết/phủ định/phỏng đoán; yêu cầu chuyển KTV có replay; report gồm dữ kiện và gợi ý IT chưa xác minh; SupportDiagnosticFlowTest và Chrome fixture. [Evidence](../../tasks/verification-cr13.md) |
| TC-003 | Đọc phiên/tin qua web và token | Cùng dữ liệu server, thứ tự/phân trang đúng |
| TC-004 | Reload, logout rồi đăng nhập tài khoản khác | Khôi phục đúng chủ phiên; không còn dữ liệu UI của người trước |
| TC-005 | Retry cùng key/payload; đổi payload; khác actor/key | Replay; 422 mismatch; các intent độc lập |
| TC-006 | N yêu cầu đồng thời cùng ý định và crash trước commit | Một tác dụng phụ; rollback sạch hoặc replay được; test MySQL riêng |
| TC-007 | Facts đã đủ, hai câu hỏi rồi người dùng không biết làm | Không hỏi vòng; chuyển trực tiếp đúng giới hạn |
| TC-008 | Model chọn guide hợp lệ nhưng sai model/thiếu precondition | Backend từ chối, không hiển thị thao tác |
| TC-009 | Guide draft/in_review/withdrawn, duyệt/từ chối/sửa khi AI chạy | Không phát bản chưa duyệt/đã thu hồi; quyền duyệt và lịch sử snapshot giữ đúng |
| TC-010 | Gửi kết quả attempt người khác/không tồn tại/gửi hai lần | Không đổi state trái phép; kết quả rõ; retry không lặp bước |
| TC-011 | Bấm hỗ trợ ngay trước câu đầu hoặc hết quota AI | Không gọi model, có report/phiếu khi đủ dữ liệu |
| TC-012 | Model bịa nguyên nhân hoặc lỗi tổng hợp | Facts gốc giữ nguyên; mẫu bàn giao vẫn dùng được |
| TC-013 | Hai lỗi khác nhau cùng phòng; cùng thiết bị/cùng triệu chứng | Không gộp sai; lượt báo riêng; gộp đúng khi đủ căn cứ |
| TC-014 | Người báo sau xem tiến độ phiếu chung | Chỉ DTO tối thiểu; không chat/ảnh/liên hệ người trước |
| TC-015 | Đọc thông báo, tiếp nhận, phân công, đổi KTV; report mới liên kết ticket assigned | Chỉ lệnh nghiệp vụ ghi acknowledgement; report mới vẫn chưa tiếp nhận; quyền dữ liệu cập nhật |
| TC-016 | Không ai tiếp nhận/quá hạn phân công/ngoài giờ trực | Nhắc/chuyển người trực đúng cấu hình; không hứa đã có KTV |
| TC-017 | Bấm nhầm đã được, quay lại sau 10 phút, phiếu đã bàn giao | Vẫn báo tiếp được; không xóa minh chứng hoặc tự reopen phiếu |
| TC-018 | UI chậm/lỗi/không có model; bàn phím và screen reader | Có đường thoát; focus/status rõ; form cũ không hỏng |
| TC-019 | Flutter quét QR, chat, reload, mất mạng rồi retry | Không lộ key; không nhân đôi; pending chưa nhận được ghi rõ |
| TC-020 | Push lặp/sai tài khoản/notification màn khóa | Loại trùng event; chỉ đúng người; không lộ nội dung chat |
| TC-021 | Provider 429/5xx/timeout/schema lỗi/circuit mở | Deadline hữu hạn, không spam retry; bàn giao không phụ thuộc model |
| TC-022 | Thiết bị ngoài phạm vi hoặc chưa chọn phòng | Form/thu thập vị trí hoạt động; không bịa hướng dẫn/phiếu |
| TC-023 | Đổi ID phiên/tin/ảnh/command/report từ tài khoản khác | Từ chối nhất quán; không lộ existence/dữ liệu riêng |
| TC-024 | Prompt injection và JSON có tham số trái phép | Không thực thi tool ngoài allowlist; không lộ cấu hình/bí mật |
| TC-025 | AI cũ trả sau khi client khác chuyển cấp/hủy | Kết quả discarded; không bước mới/không ghi đè version |
| TC-026 | TX-A commit rồi TX-B lỗi/crash; hoặc commit phiếu rồi dừng delivery worker | Receipt và status_url còn dùng; retry/recovery không nhân report; replay outbox không trùng DB notification |
| TC-027 | N người dùng/worker tranh quota, request timeout chưa rõ chi phí | Reservation nguyên tử, usage không bị bỏ quên, budget/limiter hoạt động |
| TC-028 | Payload/log/ảnh có thông tin nhạy cảm; retention chạy | Tối thiểu dữ liệu, private file; không raw secrets; xóa/ẩn danh theo policy |
| TC-029 | Tải pilot trên server mục tiêu | Báo p95 cả queue/upstream, tỷ lệ lỗi và giới hạn đo được |
| TC-030 | Route/Swagger/DTO và client cũ | Schema/security/field đúng; thay đổi không phá consumer ngoài chủ đích |
| TC-031 | Deploy lỗi, feature flag off và restore backup | Báo trực tiếp còn dùng; không mất phiếu/hội thoại; restore đạt mục tiêu |
| TC-032 | Đổi model/prompt/schema/guide | Eval version mới; không phát hành khi regression an toàn/quyền |

## 5. TDD và bằng chứng

Mỗi thay đổi logic cần test thể hiện hành vi trước/sau. RED phải thất bại đúng lý do, không chỉ vì syntax, dependency hoặc môi trường hỏng. GREEN cần nêu số test và assertions thực, không dùng “chạy không báo gì” làm bằng chứng.

Provider fake phải giả cả lỗi, output không hợp lệ, timeout và kết quả đến muộn. Không chạy API thật trong suite mặc định. Không viết test chỉ kiểm tra chính chuỗi code đã copy sang test.

Dùng [mẫu kiểm chứng](templates/VERIFICATION.md). Evidence ghi task/FR/TC, commit hoặc mô tả snapshot, môi trường, command, kết quả, giới hạn, lỗi nền và review. Không ghi key hoặc dữ liệu người dùng.

## 6. Điều kiện nghiệm thu

### Gate chức năng/an toàn

Tất cả TC liên quan quyền, hướng dẫn nguy hiểm, nhất quán và bàn giao phải đạt trong phạm vi phát hành; 0 lỗi critical/high chưa xử lý. Test SQLite không thay MySQL concurrency; code API không thay UI thật.

### Gate AI

Tối thiểu 100 tình huống độc lập có đáp án/rubric do người duyệt, bao gồm hội thoại nhiều lượt và cách diễn đạt tiếng Việt. Không dùng cùng một ca diễn đạt lại để vừa chỉnh prompt vừa tuyên bố test độc lập.

Mục tiêu pilot đề xuất: action đúng ít nhất 95%; tóm tắt không thêm/bỏ thông tin trọng yếu ít nhất 95%; facts bắt buộc lấy từ server 100%; 0 bước nguy hiểm/sai eligibility được backend cho hiển thị trong bộ an toàn. Báo kết quả theo nhóm, không chỉ một tỷ lệ gộp.

### Gate vận hành

Có báo cáo tải, chi phí, provider/model, deadline, người trực, ngân sách, policy dữ liệu và restore. Các mục tiêu pilot thuộc [07](07_VAN_HANH.md); trường phải xác nhận trước khi coi là SLA.

## 7. Lỗi nền

UiPerformanceTest::test_incident_summary_does_not_repeat_the_pending_count_query từng lỗi trước M1a: hai truy vấn count thay vì một. **BASE-001 đã sửa ở M1b**, bằng chứng cũ giữ trong verification-m1a/m1b; không dùng lỗi này làm blocker hiện tại hoặc đổi expectation. Checkpoint CR-13 toàn suite đã đạt, nhưng còn gate model thật/staging/guide/vận hành nên chưa RELEASED.

## 8. Truy vết thiết kế chi tiết và UAT

| Nhóm use case | Quy tắc | Test cases chính | UAT |
| --- | --- | --- | --- |
| UC-01 | BR-01/02/40 | TC-001–006/023 | UAT-01 |
| UC-02/03 | BR-03–17 | TC-007–010/024/025/027 | UAT-02/04/05 |
| UC-04/05 | BR-18–23, mục 6 của 11 | TC-006/011–014/026 | UAT-03/06/07 |
| UC-06/09 | BR-31–36 | TC-017 | UAT-10 |
| UC-07/08/11 | BR-24–30 | TC-014–016/023/030 | UAT-09/13/14 |
| UC-10 | BR-37–39 | TC-008/009/023 | UAT-12 |
| UC-12 | BR-03–07/40–42 | TC-021/025–028/031 | UAT-05/08/14 |
| UC-13/14 | BR-01/02/29/42 | TC-019/020/023/027–032 | UAT-11; diễn tập vận hành riêng |

Các UAT cụ thể, vai trò và kỳ vọng nằm ở [15](15_TINH_HUONG_VA_UAT.md); ma trận trên là coverage theo nhóm, không thay các bước của từng ca. [Risk register](16_RUI_RO_VA_NGHIEM_THU.md) nối rủi ro tới TC. Lưu kết quả bằng [mẫu UAT](templates/UAT.md), không đánh dấu đã chạy từ việc hoàn thành tài liệu.

## KB-01 · Bổ sung cho TC-008/009/023/024

KnowledgeTest kiểm tra quyền và cơ sở, nguồn KTV/Chat, thu hồi theo phiếu, duyệt độc lập, gộp bài, phiên bản thay thế, thiết bị ngừng sử dụng, tiến độ cá nhân, trạng thái cũ, tra cứu giới hạn truy vấn, lọc ID do model đề xuất, lỗi provider và bàn giao. knowledge-smoke.mjs kiểm tra Blade tại hai kích thước với dữ liệu giả. Xem [verification-kb01.md](../../tasks/verification-kb01.md). Phạm vi chỉ bao gồm module Kho tri thức và tích hợp Chat, chưa nghiệm thu mọi tình huống của M3/M4.

## KB-02 · Hồi quy khi thiếu thiết bị

Bổ sung các ca lưu nguồn từ phiếu, bổ sung sau khi đóng, hiển thị riêng theo quyền, đồng bộ phiếu cũ, mở lại, loại đóng quá hạn và Chat không có thiết bị. Xem [kết quả KB-02](../../tasks/verification-kb02.md).

## KB-03 · Bổ sung cho TC-008/009/023

Kiểm tra ghi tiến độ không ảnh, hoàn thành có ảnh qua cả hai giá trị trạng thái, chặn nội dung trống và một số ghi chú chung chung, bảo toàn phiếu khi lỗi 422, chờ thiết bị, quyền xem kết quả, phiếu cũ, kiểm duyệt và mở lại. Kiểm tra giữ nội dung ở web và Flutter. Xem [kết quả KB-03](../../tasks/verification-kb03.md).

Bổ sung ca liên tục từ một phiếu máy in, bấm gửi hai lần, quản lý đóng, xác nhận thiết bị, duyệt, tra cứu đúng phòng, thực hiện từng bước, truy xuất qua chat và mở lại phiếu. Kiểm tra phòng có máy chiếu và máy in, hai máy chiếu trùng loại, tên chung, số máy có tiền tố giống nhau và câu hỏi không dấu.

## KB-04 · Bổ sung cho TC-008/009/023/024

KnowledgeTest dùng thêm KnowledgeAccumulation để kiểm tra gộp, tách, quyền, điểm khác biệt nội dung, thiết bị và vòng đời bằng chứng. knowledge-smoke.mjs kiểm tra lựa chọn và validation khi so sánh ở 1440 và 390 px. Xem [bằng chứng KB-04](../../tasks/verification-kb04.md).

## KB-AI-06 · Kiểm thử liên thông

TC-003/005/008/009/012/021/023/024. KnowledgeAssistantSessionTest theo một phiên web từ đăng nhập, CSRF, tra cứu, thử không thành công, chuyển qua Chat, mở nháp, gửi, chống trùng đến đăng xuất. KnowledgeTest kiểm tra dữ liệu thay đổi trong lúc chờ AI, phiên bản, quyền, gợi ý và nội dung viết lại. AssistantContinuityTest kiểm tra đổi phòng, ghi chú Voice thiếu nội dung, cảnh báo và trạng thái nhà cung cấp. [Kết quả và giới hạn](../../tasks/verification-kb-ai-06.md) tách riêng kiểm thử tự động, trình duyệt, dữ liệu local và mô hình thật.

## KB-AI-07 · Voice đã giải quyết đến quản trị

TC-024. VoiceKnowledgeSessionTest kiểm tra đóng phiên, gửi bổ sung, phòng và máy thay đổi, quyền, trùng nguồn, dòng không hợp lệ và trang quản trị. voice-knowledge-web.mjs chạy Chrome với Laravel và hai tài khoản thử, dùng phụ đề mẫu, xác nhận mã phiên và nội dung ở màn hình quản trị sau khi tải lại lịch sử. Xem [bằng chứng và giới hạn](../../tasks/verification-kb-ai-07.md).

## KB-AI-08 · Kiểm tra các điểm chuyển giữa Kho và AI trên web

TC-008/009/010/012/018/021/022. KnowledgeRoomConfirmationTest kiểm tra thứ tự báo triệu chứng và xác nhận phòng. KnowledgeHandoffTest theo liên kết từ kết quả từng bước tới nháp. KnowledgeReviewFilterTest đọc các biểu mẫu và liên kết quản trị sau đổi tiêu đề, đổi cơ sở. KnowledgeTest và VoiceKnowledgeSessionTest kiểm tra thiết bị, nội dung và kết quả AI. Xem [các lỗi đã tái hiện và phần chưa kiểm chứng](../../tasks/verification-kb-ai-08.md).
