# 03 — Dữ liệu và hợp đồng API

## STUDENT-REPORT-EVIDENCE-01 — ảnh bắt buộc khi sinh viên gửi phiếu (29/12/2026)

CURRENT_CODE local: POST `/api/tickets` của student bắt buộc có địa điểm hợp lệ, danh mục, tiêu đề, mô tả và multipart `attachments[]` chứa 1–5 ảnh hợp lệ, mỗi ảnh ≤5 MB. Backend kiểm tra cả dữ liệu ảnh thực, không chỉ tên tệp; trả 422 khi thiếu/không hợp lệ trước tạo phiếu/lịch sử/thông báo. Vai trò lấy từ người đăng nhập, không từ payload. Teacher/staff/admin giữ chính sách ảnh tùy chọn. Trường liên hệ, ưu tiên và tóm tắt AI vẫn theo contract hiện hành. Form web và Flutter chỉ dẫn rõ ảnh bắt buộc, giữ draft khi thiếu ảnh.

Đường `/support-conversations` và `/support-sessions/{id}/escalations` cũ chỉ nhận văn bản: yêu cầu bàn giao của student trả snapshot hội thoại cùng lời yêu cầu mở form Gửi sự cố để thêm ảnh, không tạo ticket/report, không thông báo; receipt giữ retry idempotent. Đường chat/voice hiện tại vẫn mở nháp để người báo kiểm tra, bổ sung ảnh và gửi qua POST `/api/tickets`; ảnh chat/voice không tự được tính là ảnh minh chứng phiếu. Không đổi schema hoặc key/env; chưa DEPLOYED cho đến khi có kiểm chứng production. Chi tiết payload ở [mobile-api](../mobile-api.md).

## 1. Trạng thái hợp đồng

Phân biệt ba mức: CURRENT_CODE (đã có mã và test); TARGET (thiết kế chưa triển khai); DEPLOYED (phải có bằng chứng môi trường). Không có endpoint nào được coi DEPLOYED chỉ vì có route trong workspace.

Quy ước: prefix /api; JSON snake_case; ID bản ghi integer dương; command_id là UUID do server tạo. M1a không nhận client_message_id; CR-01 tự tạo UUID cho message ở server. client_message_id ổn định do client gửi là TARGET M3; CURRENT_CODE giữ Idempotency-Key qua retry. Web dùng session/CSRF theo Sanctum; mobile consumer tương lai dùng Bearer token, app Flutter chưa có. Không đặt token trong URL.

Đọc mục 2 cho M1a/DTO/xóa mềm, mục 2.1 cho chat CR-01–13 và mục 3 cho hợp đồng tương lai. Hiện có **10 method/path hỗ trợ** (4 M1a + 5 conversation + 1 DELETE), không phải tất cả endpoint bảng TARGET đã có. API document được nhúng tại `/api`, không có `/api/openapi.json`. Schema `schemas/ai-decision.schema.json` là quyết định guide TARGET; schema provider hiện tại được tạo trong HelpdeskAiService::responseFormat và validation ConversationBrief.

## 2. CURRENT_CODE — bốn endpoint M1a

### Delta CR-07 — giới hạn phiên chat

CR-07 (20/11/2026): giới hạn CURRENT_CODE của chat đổi từ 5 lượt/phiên và 5 lượt/phút thành mặc định 40 lượt/phiên, 12 lượt/phút/tài khoản; trần tin tăng từ 100 thành 200 (tính cả user/assistant). Các mức cấu hình qua HELPDESK_AI_MAX_TURNS_PER_SESSION, HELPDESK_AI_MAX_TURNS_PER_MINUTE, HELPDESK_AI_MAX_MESSAGES_PER_SESSION; tối thiểu hiệu lực 1. Đây là số command chat, không phải giới hạn thời gian phiên hoặc số token. Giới hạn phút có thông báo chờ riêng và hồi phục theo cửa sổ thời gian; gửi report không bị quota/trần tin chặn. History model gồm hai lời báo đầu và tối đa chín tin gần nhất, bỏ tin giữa cũ khi vượt 6000 ký tự, giữ hai lời báo đầu và tin hiện tại. Không thay raw transcript hoặc cơ chế source hash. [Evidence](../../tasks/verification-cr07.md).

### Delta CR-03 — chặn báo trùng

CR-03 (20/11/2026): luồng chat AI đã dùng cùng kiểm tra chống trùng của form: cùng room_id/category_id, ticket còn new/reopened/assigned/in_progress thì không tạo thêm ticket/report/log/notification. Kết quả HTTP 200, `data.report=null`, session trở về collecting và report_requested=false; tin trợ lý giải thích sự cố đã ghi nhận nhưng chưa xử lý xong. Receipt lưu kết quả để replay không lặp tin nhắn; không trả mã/link/nội dung của ticket người khác. Không gộp transcript hoặc tự cấp quyền xem ticket cũ. resolved/closed cho phép báo lại; đây là kiểm tra phòng/danh mục, chưa có phân biệt symptom/thiết bị cụ thể. Thay thế ngoại lệ bỏ chống trùng của CR-01, không thay hợp đồng form. [Evidence](../../tasks/verification-cr03.md).

### Delta CR-02 — brief cho KTV

CR-06 (20/11/2026): fallback ở backend trích sự cố có nội dung đầu tiên và tối đa hai tin bổ sung gần nhất (tóm tắt tối đa 600 ký tự), bỏ câu chào/nhờ giúp thuần khi chọn tiêu đề và nội dung tổng hợp; CR-06 lúc triển khai chưa đổi facts; CR-12 sau đó loại lời chào/ngữ cảnh thuần khỏi incidentFacts và hash. Lời báo gốc/transcript vẫn giữ nguyên. Phần kiểm tra dự phòng lấy tối đa bốn trích đoạn lời người dùng khớp mẫu kiểm tra, không lấy lời khuyên AI làm việc đã làm. Gợi ý máy chiếu không bật/không sáng đèn là mẫu hệ thống cho KTV kiểm chứng, không phải chẩn đoán AI. Khi lời báo chỉ đề cập đúng một danh mục trong catalog khác danh mục đang chọn, thêm nhãn CẦN ĐỐI CHIẾU DANH MỤC; không tự đổi category_id. Đối chiếu reported_checks chuẩn hóa khoảng trắng ở cả nguồn và trích đoạn, giữ nguyên từ ngữ; raw transcript không đổi. [Evidence](../../tasks/verification-cr06.md).

CURRENT_CODE CR-02 đã kiểm chứng local; [evidence](../../tasks/verification-cr02.md). Yêu cầu ngày 20/11/2026: khi bàn giao, mô tả phiếu cần có tóm tắt vấn đề và gợi ý kiểm tra nhanh. AI chuẩn bị `handoff_brief` trong cùng response của lượt chat: `summary` (tối đa 600 ký tự), `reported_checks` (model chọn tối đa 3 mã U1/U2… trong enum user_reports; backend giải thành trích đoạn nguyên văn từ lời người dùng, tối đa 300 ký tự/mục), `suggestions` (tối đa 3 gợi ý, mỗi gợi ý tối đa 220 ký tự). Đây là dữ liệu suy ra có nhãn, chưa phải kết luận KTV. Backend kiểm tra schema; mã nguồn/trích đoạn không khớp làm brief bị loại toàn bộ. Brief hợp lệ lưu trong JSON nullable support_messages.handoff_brief với fingerprint của facts/phòng/danh mục nguồn và provider/model; không nhận brief từ client làm sự thật.

Khi gửi báo cáo, chỉ dùng brief có fingerprint khớp facts hiện tại; brief cũ/lỗi/không có dùng mẫu xác định từ nguồn. CR-02D bổ sung metadata backend `source_context: {room_id, category_id}` tại thời điểm tạo brief: cho phép bổ sung giá trị null nhưng không đổi giá trị đã biết. Backend kiểm tra fingerprint với ngữ cảnh nguồn này và facts hiện tại; brief cũ thiếu metadata vẫn kiểm tra hash nghiêm ngặt như trước. Câu lệnh gửi thuần không thuộc facts; câu vừa yêu cầu gửi vừa bổ sung dấu hiệu lỗi vẫn giữ nguyên trong facts. Description phiếu có các phần tóm tắt AI (hoặc tổng hợp hệ thống khi fallback), kiểm tra/kết quả người dùng đã nêu, gợi ý chưa xác minh và lời báo gốc. Transcript đầy đủ vẫn lưu trong report; description có thể rút gọn phần nguồn để trong giới hạn. Không gọi model tại handoff, không làm mất đường gửi khi model lỗi/quota. Không cập nhật phiếu đã gửi hoặc mở rộng quyền KTV xem phiên.

| Method/path | Input | Kết quả |
| --- | --- | --- |
| POST /support-sessions | Header Idempotency-Key; room_id; equipment_id nullable; description | 201, data là snapshot khi tạo |
| GET /support-sessions | status nullable; page >= 1; per_page 1–50, mặc định 20 | 200, data là array, phiên mới trước |
| GET /support-sessions/{supportSession} | ID số | 200, trạng thái hiện tại; khác chủ phiên 404 |
| GET /support-sessions/{supportSession}/messages | after_id >= 0; page >= 1; per_page 1–50, mặc định 20 | 200, tin theo id tăng dần |

Quyền: student/teacher, active, email_verified_at khác null, chủ phiên. POST giới hạn 30 yêu cầu/phút/tài khoản trong code hiện có; đây không phải quota AI.

### Input tạo phiên

```json
{
  "room_id": 12,
  "equipment_id": 34,
  "description": "Máy chiếu không có hình."
}
```

description là chuỗi sau trim, 1–1.000 ký tự Unicode. room_id bắt buộc tồn tại cho intent mới; equipment_id nếu có phải thuộc phòng. user_id, status, version, messages bị cấm từ client. Key 1–128 ký tự ASCII thuộc chữ/số/dấu chấm/gạch dưới/hai chấm/gạch ngang; không dùng như thông tin xác thực.

### Output tạo/đọc phiên

```json
{
  "data": {
    "id": 123,
    "status": "collecting",
    "version": 1,
    "room_id": 12,
    "room_label": "Phòng A203",
    "room_code": "A203",
    "building_label": "Tòa A",
    "equipment_id": 34,
    "equipment_label": "Máy chiếu",
    "initial_message_id": 456,
    "initial_description": "Máy chiếu không có hình.",
    "permitted_actions": [],
    "handoff": null,
    "last_activity_at": "2026-11-19T03:00:00.000000Z",
    "created_at": "2026-11-19T03:00:00.000000Z",
    "updated_at": "2026-11-19T03:00:00.000000Z"
  },
  "meta": {
    "request_id": "6fd5c3ee-1111-4000-8000-123456789abc"
  }
}
```

Đây là ví dụ hợp đồng, không phải dữ liệu production. id là ID phiên; không thêm một trường session_id đồng nghĩa ở cùng DTO. room_id/equipment_id có thể null sau khi đối tượng bị xóa; nhãn snapshot còn nguyên. initial_message_id xác định tin đầu do server lưu. M1b bổ sung initial_description (string nullable), lấy nội dung tin đầu từ server cho danh sách, chi tiết và snapshot tạo phiên mới. Replay key M1a cũ vẫn giữ nguyên response_data đã lưu, có thể chưa có trường này; GET trả DTO hiện tại. permitted_actions hiện rỗng, handoff hiện null, không hiển thị chức năng chưa có.

Tin nhắn gồm id, session_id, role, content_text, created_at. Danh sách có meta.pagination với current_page, per_page, total, last_page. meta.request_id mới cho từng HTTP response, không dùng làm key nghiệp vụ hay bằng chứng đã log liên kết request đó.

CURRENT_CODE CR-11 (20/11/2026): bổ sung DTO phiên `ticket_status` (nullable), `is_completed` và `can_delete` (boolean). Hai cờ true chỉ khi phiên `handed_off` có report và ticket `closed`; `resolved` của ticket còn chờ quản lý xác nhận, `resolved` của phiên chưa báo cáo đều false. `DELETE /api/support-sessions/{supportSession}` không có body/Idempotency-Key, auth/account.active/role student,teacher và chủ phiên; backend kiểm tra lại ticket trong transaction. Thành công 200 `{data:{id,deleted:true},meta:{request_id}}`, xóa mềm qua deleted_at; gọi lại của đúng chủ trả 200. Chưa đủ điều kiện trả 422 VALIDATION_ERROR với details.session; khác chủ/không tồn tại 404. Phiên đã xóa không còn trong GET/list/messages/conversation/command và không replay được qua POST support-conversations hoặc key tạo phiên M1a. Không xóa ticket, report, transcript hoặc command. Giữ nguyên contract cũ ngoài các field bổ sung; receipt cũ của phiên chưa xóa vẫn là snapshot gốc, GET trả cờ hiện tại. [Evidence GREEN/migration local](../../tasks/verification-cr11.md); chưa RELEASED.

### Lỗi hiện có

```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Dữ liệu chưa hợp lệ.",
    "details": {
      "description": ["Nội dung mô tả không hợp lệ."]
    }
  },
  "meta": {
    "request_id": "6fd5c3ee-2222-4000-8000-123456789abc"
  }
}
```

401 UNAUTHENTICATED; 403 FORBIDDEN; 404 NOT_FOUND; 409 STATE_CONFLICT; 422 VALIDATION_ERROR hoặc IDEMPOTENCY_KEY_REUSED; 429 RATE_LIMITED. Lỗi không xử lý trong phạm vi renderer support trả 500 SERVICE_UNAVAILABLE. Riêng TX-B bàn giao thất bại đã có biến thể 503 data receipt/session ở mục 2.1; không ép biến thể đó thành error HANDOFF_PENDING TARGET.

Phản hồi có Cache-Control: no-store. Lỗi rate limit giữ Retry-After nếu có. Mẫu response mới chỉ áp dụng phạm vi API support-sessions hiện có; không tự thay mọi API cũ.

### Idempotency hiện có

- Phạm vi khóa: actor_id + operation=session.create + SHA-256(key).
- Hash payload từ room_id/equipment_id đã chuẩn hóa và description sau validation; field không nằm trong hợp đồng không được thêm vào logic.
- Lock user row trong transaction ngắn, kiểm tra lại actor; sau đó đọc key và tạo phiên/tin/kết quả trong cùng transaction.
- Key/payload giống nhau: replay nguyên data ban đầu và HTTP 201; meta.request_id có thể khác. CR-11 bổ sung guard phiên còn tồn tại trước replay; phiên đã xóa mềm trả 404, không khôi phục snapshot.
- Key giống, payload khác: 422; không coi là một lần tạo mới.
- Replay kiểm tra trước khi kiểm tra lại phòng/thiết bị còn tồn tại.
- GET là trạng thái hiện tại; replay có thể chứa ID phòng của snapshot đã bị xóa sau đó.
- Unique constraint là lớp bảo vệ DB; test SQLite hiện chưa là bằng chứng load đồng thời MySQL.
- M1a chưa có cơ chế cleanup key; không viết task xóa sớm làm mất bảo vệ retry.

## 2.1. CURRENT_CODE — CR-01: hội thoại và gửi báo cáo trong chat

CR-13 (20/11/2026): response hội thoại bổ sung `diagnosis`, projection từ messages/receipt server trong cùng ngữ cảnh phòng/danh mục/thiết bị. Fields: `branch` nullable (computer_power/projector_power/computer_display/projector_display/network_connection/audio_output), `label` nullable, `stage` (unclassified/collecting_observations/ready_for_it/safety_stop/handed_off/resolved), `observations` [{id,label,status,evidence}], `asked_steps` [id], `unknowns` [label], `next_question` {id,text} nullable, `technical_suggestions` [text]. Status quan sát: reported_ok/reported_absent/reported/unknown; tất cả là lời người dùng báo, chưa KTV xác minh, không phải kết luận nguyên nhân. Projection không cấp quyền ghi hoặc thay category. Hoàn tất hỗ trợ vẫn do hành động hiện có; ready_for_it không tự tạo phiếu. Bỏ câu hỏi nhánh đã có kết quả/đã hỏi, chưa biết giữ unknown; sau tập câu hỏi hữu hạn đề nghị KTV. Không gọi thêm model cho phân nhánh, cùng lượt model nhận diagnostic_context để chuẩn bị brief. Backend ưu tiên ý định bàn giao trước model và giữ idempotency. Câu yêu cầu tự nhiên như “hãy báo cáo lên KTV cho mình” được nhận diện; câu phủ định, giả định, hỏi trạng thái/cách làm không tự gửi. CURRENT_CODE đã có evidence GREEN tại tasks/verification-cr13.md; không đổi schema request hoặc endpoint, chưa UAT/model thật hoặc RELEASED.

CURRENT_CODE CR-12 (20/11/2026): POST chat chưa gọi model cho tới khi có room_id hợp lệ, category_id và nội dung công việc/vấn đề cụ thể. Có thể chọn phòng/danh mục hoặc suy ra duy nhất từ lời nhắn; phòng từ QR được giữ. Thiếu thông tin trả câu hỏi xác định trong messages, vẫn lưu/replay và trả 201/200 như cũ; needs_context/needs_description phản ánh phần còn thiếu. Receipt operation=clarify không tính vào quota command chat/model; throttle chung và giới hạn tin vẫn áp dụng. Lời chào/yêu cầu hỗ trợ chung/câu chỉ nêu phòng hoặc danh mục không đủ mô tả sự cố. Khi bổ sung đủ, lượt kế tiếp gọi AI với lịch sử đã lưu. Report vẫn không cần model, nhưng phải có dữ kiện thực; report từ phiên chưa từng được hướng dẫn dùng tóm tắt dự phòng. Giữ lời người dùng nguyên bản trong report.transcript và phần trích LỜI BÁO GỐC. Không đổi endpoint/schema request/quyền. [Evidence](../../tasks/verification-cr12.md).

Yêu cầu cập nhật ngày 19/11/2026 triển khai lát cắt web sau. M1a giữ hợp đồng cũ; frontend portal mới dùng CR-01. Không gọi endpoint TARGET chỉ vì trùng tên: body/trạng thái CR-01 dưới đây là hợp đồng thực tế đang triển khai.

| Method/path | Input | Kết quả |
| --- | --- | --- |
| POST /support-conversations | content 1–1000; room_id/category_id nullable; action chat/report/resolve, mặc định chat; Idempotency-Key | 201 sau lưu phiên/tin và trả lời hoặc phiếu; phòng chưa rõ được hỏi trong chat |
| POST /support-sessions/{supportSession}/messages | content; expected_version integer >=0; room_id/category_id nullable; action; Idempotency-Key | 200 lượt tiếp, 201 khi report commit; 202 khi cùng intent đang chạy |
| POST /support-sessions/{supportSession}/escalations | expected_version; room_id/category_id nullable; Idempotency-Key | Tương đương yêu cầu rõ ràng “Gửi báo cáo giúp tôi”; thiếu facts thì hỏi, đủ thì tạo phiếu không cần gọi model |
| GET /support-sessions/{supportSession}/conversation | Không | Snapshot hiện tại có toàn bộ tin đã lưu, report của chủ phiên và context |
| GET /support-sessions/{supportSession}/commands/{command} | UUID command | Receipt đúng parent/chủ phiên; URL không cấp quyền |

Ví dụ request CURRENT_CODE (ID phòng/danh mục minh họa, phải thay bằng dữ liệu tồn tại trên máy bạn):

```http
POST /api/support-conversations
Accept: application/json
Content-Type: application/json
Idempotency-Key: demo-intent-unique-001
Authorization: Bearer <access_token>

{"content":"Máy tính không mở lên","room_id":12,"category_id":3,"action":"chat"}
```

Web session gửi CSRF thay Bearer. Dùng `data.session.id`/`data.session.version` nhận từ server cho POST messages tiếp theo; giữ nguyên key/payload của **chính lần gửi đó** khi mất response, không tái dùng key tạo phiên cho tin mới. Không dự đoán version=1 của M1a cho chat: service có thể tăng version ở cả lượt ghi user và reply. Khi report còn cần thông tin, `report_requested=true`, `report=null` và status collecting; chỉ receipt chứa report/ticket thật mới là đã tạo phiếu.

Quyền: chỉ student/teacher active và verified, cùng chủ phiên; khác chủ/parent trả 404. Không nhận messages, user_id, priority, title, description, report từ client; backend lấy facts/tin gốc đã lưu. Room/category chỉ nhận ID tồn tại từ lựa chọn người dùng hoặc khớp duy nhất mã/tên trong tin người dùng; không nhận facts do model bịa. Báo cáo giữ transcript đầy đủ riêng; ticket.description chứa tóm tắt/gợi ý có nhãn chưa xác minh, projection quan sát CR-13 và phần trích LỜI BÁO GỐC. Tập facts dùng tóm tắt/hash loại câu lệnh thuần/chào/ngữ cảnh; phần trích nguồn lấy tin user gốc và có thể rút gọn để giới hạn 5000 ký tự. Transcript đầy đủ ở report giữ nguyên, không biến lời AI thành kết luận KTV.

Response: `{data: {session, messages, needs_context, needs_description, diagnosis, category_label, report, command}, meta: {request_id}}`. session bổ sung category_id và report_requested. report null hoặc `{id, ticket_id, ticket_number, status, url}` của chính người báo. messages có id/role/content_text/created_at, GET conversation trả toàn bộ tin đã lưu, không phân trang. Trần chặn chat mặc định 200 tin trước ghi, không phải LIMIT của GET và không phải hard cap số hàng: report bypass trần và response có thể nhiều hơn 200 tin. GET messages M1a vẫn phân trang riêng. command null hoặc `{id,status,status_url}`; status processing/handoff_pending/completed.

Khóa CR-01 được băm SHA-256, unique actor_id/key_hash trong support_commands. Fingerprint gồm session ban đầu (null khi khởi tạo), content, room_id/category_id, action; expected_version là precondition, không nằm trong fingerprint. Replay kiểm tra trước version; completed trả nguyên snapshot/status đã lưu; processing trả 202 và URL tra cứu, không gọi lại provider. Sau 30 giây, retry kết thúc lượt AI chưa xác nhận bằng fallback và không gọi provider lần hai. Không tự động chuyển snapshot replay thành state mới; GET conversation là nguồn trạng thái hiện tại.

TX-A khóa actor/phiên, lưu tin người dùng + receipt + version; đủ facts và có yêu cầu gửi thì lưu handoff_pending. Gọi provider ngoài transaction. Kết quả AI chỉ được ghi nếu version còn khớp; kết quả về sau khi gửi phiếu bị bỏ. Mỗi actor một lượt AI processing trong cửa sổ 30 giây; giới hạn cấu hình mặc định 40 command chat/phiên và 12 command chat/phút/actor (CR-07, có tính lượt fallback). clarify/resolve/report không tính quota chat; đây chưa phải reservation tiền/token phân tán. POST chung có throttle chống spam 30/phút; yêu cầu report không tiêu số lần gọi model.

TX-B tạo phiếu, report, log, audit và **DB notification** cho quản trị, rồi lưu handed_off/command completed cùng commit. Notification hiện chỉ có database channel nên không gọi mạng trong transaction; worker/outbox cho mail/push còn TARGET. Phiếu lấy ưu tiên teacher=high/student=normal từ backend. CR-03 thay ngoại lệ CR-01: form/chat cùng chặn trùng phòng/danh mục active như mục 2. Chat không auto-merge, không tạo report mới khi bị chặn; resolved/closed cho phép báo mới. unique session_id ngăn tạo nhiều report cho cùng phiên.

503 sau TX-B lỗi trả **data chứa receipt và session handoff_pending**, không có report giả. Client retry cùng key; TX-A vẫn còn, TX-B rollback không còn ticket/notification. Đây là biến thể CR-01, khác error.details.HANDOFF_PENDING của hợp đồng M2 đầy đủ còn TARGET. 409 STATE_CONFLICT yêu cầu tải lại; 422 VALIDATION_ERROR hoặc IDEMPOTENCY_KEY_REUSED; no-store trên response. Swagger giữ quy ước repo chỉ khai báo response thành công, mô tả các trạng thái khác trong operation description.

Người dùng xác nhận “Đã khắc phục được” (action resolve) chỉ đổi phiên thành resolved, không tạo/đóng phiếu KTV. User có thể tiếp tục hoặc yêu cầu gửi sau đó. Không tự coi câu trả lời AI là đã giải quyết. Câu “đừng/không gửi báo cáo” hủy ý định còn chờ; câu điều kiện không tự gửi. Backend chặn các mẫu model tự tuyên bố đã gửi phiếu; thẻ mã phiếu chỉ lấy từ DB.

## 3. TARGET — endpoint mở rộng theo task

Không tạo frontend gọi phần TARGET trước khi có task API, schema và test. Các đường dẫn messages/escalations/commands đã có biến thể CR-01 ở mục 2.1; bảng dưới giữ thiết kế mở rộng M2/M3 với hợp đồng khác, không được gửi body tương lai vào endpoint CR-01.

| Endpoint | Input chính | Output và mốc |
| --- | --- | --- |
| POST /support-sessions/{supportSession}/turns | message_id, expected_version | 202 Command, xử lý tin đầu đã lưu — M3 |
| POST /support-sessions/{supportSession}/messages | content, client_message_id, expected_version | 202 Command, lưu tin trước rồi xử lý — M3 |
| GET /support-sessions/{supportSession}/commands/{command_id} | Không | Command thuộc đúng phiên — M2 cho bàn giao; M3 mở rộng lượt AI |
| POST /support-sessions/{supportSession}/step-results | attempt_id, result, expected_version | Session hoặc Command — M3 |
| POST /support-sessions/{supportSession}/escalations | reason, expected_version | 201 Handoff sau commit đồng bộ local; thông báo gửi bất đồng bộ — M2 |
| POST /support-sessions/{supportSession}/resolutions | confirmed=true, expected_version | Session, không đóng phiếu KTV — M4 |
| POST /support-sessions/{supportSession}/reopenings | note, expected_version | Session tự xử lý, giữ lịch sử — M4 |
| POST /support-sessions/{supportSession}/cancellations | reason nullable, expected_version | Session, không hủy phiếu đã bàn giao — M4 |
| POST /support-sessions/{supportSession}/attachments | file | Attachment private — M6 |
| GET /support-attachments/{attachment_id} | Không | Nội dung ảnh sau policy — M6 |
| GET /support-reports/{report_id}/progress | Không | Progress DTO tối thiểu — M2 |
| POST /support-reports/{report_id}/follow-ups | content, client_message_id | FollowUp/yêu cầu xử lý lại — M4 |
| POST /admin/support-handoffs/{handoff_id}/acknowledgements | expected_version | Handoff có acknowledged_by/at — M5 |

Mọi endpoint ghi có Idempotency-Key; thêm schema tương ứng vào Swagger trước khi frontend dùng. Endpoint mới ngoài support-sessions cần được đưa vào error renderer đúng scope; không giả định bootstrap hiện xử lý hết đường dẫn tương lai.

### Quy tắc input/response chung cho TARGET

- expected_version là integer >= 1; client không tự đặt version kết quả.
- content sau trim dài 1–1.000 ký tự Unicode; note nếu bắt buộc dài 1–2.000 ký tự; reason theo enum. Không nhận HTML thực thi. Thay giới hạn cần cập nhật contract/test trước client.
- result chỉ nhận resolved, not_fixed, cannot_perform; “không chắc” không tự coi resolved.
- reason chỉ nhận enum từ tài liệu 04; metadata hành động không do model tự thêm.
- Header idempotency dùng lại qua retry; client_message_id không đổi.
- Unique(session_id, input_message_id, purpose) ngăn turns và messages lên lịch xử lý cùng tin hai lần.
- 409 SESSION_VERSION_CONFLICT: tải lại, không tự ghi đè bằng dữ liệu cũ.
- 202 dành cho lượt AI có command_id và status_url dùng được; bàn giao M2 commit local đồng bộ và trả 201, không trả 202 mà thiếu endpoint tra cứu.
- 201 chỉ sau khi dữ liệu mới đã commit; replay trả status đã lưu.
- Command: id, status, result nullable, error nullable, created_at, completed_at nullable; status thuộc pending/processing/succeeded/failed/discarded.
- Command có purpose để phân biệt handoff với ai_turn; result của handoff là Handoff DTO, không phải quyết định model. 503 sau TX-A có error.code=HANDOFF_PENDING, error.details.command_id và error.details.status_url; không trả Handoff giả khi TX-B chưa commit. Nếu chưa lưu được receipt thì lỗi không kèm cam kết đã nhận.
- Bàn giao: fingerprint chứa actor/session/reason, không chứa expected_version vì đây là precondition. Replay intent đã thành công trước kiểm tra version; intent mới version cũ trả 409. Xem thứ tự khóa, retry và recovery ở tài liệu 11.
- Progress: public_reference, ticket_number, display_status, acknowledged_at, assigned_at, updated_at; không chứa dữ liệu người báo khác.
- Handoff: id, version, session_id, report_id, ticket_id, ticket_number, acknowledgement, notification_status theo quyền. Nhận response này không có nghĩa quản trị đã tiếp nhận; đọc Session để lấy version mới trước lệnh tiếp theo.
- URL trạng thái không phải capability token; vẫn phải xác thực và kiểm tra chủ phiên/report.

### Quản trị hướng dẫn — TARGET

Danh sách/chi tiết/soạn nháp ở /admin/troubleshooting-guides; version ở /admin/troubleshooting-guides/{guide_id}/versions; review-submissions/publications/withdrawals thuộc /admin/troubleshooting-guide-versions/{version_id}. Vòng đời draft → in_review → published → withdrawn; từ chối duyệt về draft, lưu người/lý do. Danh sách phân trang. Published bất biến, sửa tạo version mới. Mỗi thao tác có policy, validation, schema request/response và test riêng trước khi có route thật.

## 4. Dữ liệu

### CURRENT_CODE

| Bảng | Cột/ràng buộc chính |
| --- | --- |
| support_sessions | user_id restrictOnDelete; room_id/equipment_id nullable nullOnDelete; category_id nullable nullOnDelete (CR-01); report_requested boolean (CR-01); nhãn snapshot; status; version; last_activity_at; deleted_at nullable (CR-11); index user/status/id |
| support_messages | session_id cascadeOnDelete; role, content_text, client_message_id nullable; handoff_brief JSON nullable (CR-02); unique session/client_message_id; index session/id |
| support_idempotency_keys | actor_id restrictOnDelete; operation, key SHA-256 64 ký tự, request_hash, response_data JSON, response_status; unique actor/operation/key (M1a) |
| support_commands | id UUID; session_id restrictOnDelete; actor_id restrictOnDelete; key_hash, request_hash; operation; status (processing/handoff_pending/completed); version; response_data JSON nullable, response_status nullable; unique actor_id/key_hash (CR-01) |
| support_reports | id; session_id unique restrictOnDelete; ticket_id restrictOnDelete; transcript JSON (CR-01) |

Không tự sửa migration đã chạy ở môi trường dùng chung. Thay đổi schema tiếp theo dùng migration bổ sung.

### TARGET

| Bảng | Mục đích/ràng buộc |
| --- | --- |
| support_commands (mở rộng) | M2-08 chuẩn hóa receipt bàn giao độc lập; M3 thêm purpose, snapshot/deadline và unique tin/purpose cho AI |
| support_step_attempts | Guide version, snapshot phát cho người dùng, kết quả và thời điểm — M3 |
| troubleshooting_guides / versions | Phạm vi thiết bị, câu hỏi/bước, điều kiện, trạng thái và người duyệt; unique guide/version — M3 |
| support_reports (mở rộng) | Bổ sung reason, source_snapshot, ai_summary nullable riêng biệt khi hoàn tất cẩm nang |
| support_handoffs | report_id unique, version, người/thời điểm tiếp nhận, deadline — M5 |
| support_outbox | event_id unique, payload tối thiểu, trạng thái, lịch thử lại — M2-09 |
| support_deliveries | unique event/recipient/channel, kết quả từng kênh — M2-04 |
| support_follow_ups | Report, actor, nội dung, client_message_id, thời điểm; không trực tiếp reopen ticket — M4 |
| support_attachments | Session/report, chủ sở hữu, storage key private, MIME/size và kết quả kiểm tra; không URL công khai — M6 |
| quota/usage store | Reservation nguyên tử dùng chung worker, actual usage; chọn DB/cache sau kiểm tra môi trường — M4 |

Equipment hiện có room_id, category_id, name, status. Dữ liệu model/vị trí lắp/tiếp cận cần task migration và quản trị riêng. Thiếu metadata không được suy đoán để bỏ qua precondition.

## 5. Nhất quán gộp sự cố

Mỗi report giữ riêng; ticket có thể dùng chung. Không dùng unique(room_id, category_id) để khẳng định mọi lỗi là một sự cố. Với thiết bị xác định, khóa thiết bị ổn định trước tìm/tạo phiếu ở cả form và agent. Không có thiết bị thì không tự merge đồng thời trong bản đầu.

Bàn giao thành công, log, report, ticket và outbox phải commit/rollback cùng TX-B; receipt pending và handoff_pending đã commit riêng ở TX-A để phục hồi. Không gọi mạng trong transaction. Retry không được gửi nhiều notification DB; push có event_id để loại trùng.

Từ điển field/constraint: [14](14_TU_DIEN_DU_LIEU.md). Quy tắc xử lý và bảng quyết định: [11](11_QUY_TAC_NGHIEP_VU.md). Ma trận quyền: [12](12_MA_TRAN_PHAN_QUYEN.md). ERD CURRENT/TARGET: [sơ đồ dữ liệu](so-do/04_ERD.md).

## 6. Quản lý hợp đồng

Hợp đồng mục này là baseline schema, Swagger mô tả phần đã triển khai. Trước mỗi endpoint mới: khóa field/enum/status/error, thêm contract test, triển khai rồi cập nhật trạng thái CURRENT_CODE. Không thêm trường response bằng cách trả toàn bộ model. Thay đổi breaking cần CR và phương án tương thích client; thêm field cũng phải kiểm tra consumer.

## AI-CHAT-04 · Danh mục trên phiếu nháp (23/12/2026)

CURRENT_CODE. Khi người báo cần kỹ thuật viên hoặc các bước xử lý chưa hiệu quả, Chat và Voice chuẩn bị nội dung để người báo kiểm tra. AI chọn ID theo thiết bị hoặc dịch vụ chính từ danh mục hiện hành. Không gọi thêm nhà cung cấp khi mở phiếu nháp.

- GET `/api/chat/assistant/draft` vẫn trả ai_category_id dạng số nguyên hoặc null. Máy chủ đối chiếu lại danh mục khi đọc và khi duyệt tóm tắt, kể cả bản nháp cũ, ghi chú Voice và lời báo khi AI không có bản nháp. Ưu tiên trường Thiết bị, sau đó xét tiêu đề và vấn đề nếu thiếu trường này. Không chọn mục theo thứ tự danh sách. ID đã xóa bị loại. Nếu không thể phân biệt các mục và không có gợi ý thích hợp, trả null để người báo chọn. POST /customer/portal/chat dùng cùng quy tắc cho draft.category_id.
- Người báo có thể thay lựa chọn. POST /api/tickets kiểm tra ID hiện hành, quyền, phòng và phiếu trùng như trước. Tóm tắt gắn với danh mục được gợi ý sẽ bị loại khi đổi sang mục khác. Mở bản nháp không tạo phiếu.
- Migration 2026_12_23_120000_add_printer_issue_category thêm Máy in nếu chưa có Máy in hoặc Printer. Không sửa phiếu, không tự cấp chuyên môn. Rollback giữ danh mục vì có thể đã được sử dụng. Quản trị viên gán danh mục và cơ sở cho nhân viên có trách nhiệm xử lý. Không cần cấu hình ID trong môi trường.

## AI-BRIEF-02 · Dụng cụ khi máy in mất kết nối (23/12/2026)

CURRENT_CODE. Khi mở chi tiết phiếu, trang web và GET `/api/tickets/{id}` cùng tính danh sách `incident_brief.tools` theo dữ kiện đã lưu. Áp dụng cả phiếu cũ, phiếu thủ công và trạng thái chờ tiếp nhận. Quyền xem phiếu giữ nguyên.

Máy in mất kết nối Wi-Fi hoặc không kết nối được với máy tính có thể nhận gợi ý laptop có Wi-Fi và cáp USB tương thích nếu máy in hỗ trợ. Cấu hình `issue_only` loại phần “Đã thử và kết quả” khi nhận diện thiết bị và triệu chứng của nhóm này. Vẫn xét cập nhật của người báo. Điều kiện loại trừ xét toàn bộ báo cáo, gồm cả kết quả đã in được và cảnh báo nguy hiểm. Các quy tắc LAN vẫn có thể dùng thông tin người báo đã kiểm tra dây. Không gọi thêm AI, không khẳng định máy in có cổng USB, không cần migration.

## AI-BRIEF-01 · Thông tin sự cố khi bàn giao (22/12/2026)

CURRENT_CODE đã xác minh cột tickets.incident_summary trên MySQL local. Chưa xác minh gửi phiếu trên trình duyệt hay provider. Tóm tắt có cụm “khuyến nghị” hoặc “nguy cơ về điện” bị loại, giữ mô tả gốc. Liên quan AI-FR-008, AI-FR-014, AI-NFR-005, TC-012 và TC-021.

- Chat có thể trả thêm `ticket_draft.summary`. Voice nhận thêm `brief.summary` tùy chọn tối đa 360 ký tự trong lượt thoại hiện có. Không yêu cầu lượt sinh riêng.
- Nếu ghi chú thay đổi sau phụ đề cuối, POST `/api/chat/conversations/{id}/voice/{session}/end` nhận thêm `brief` cùng quy tắc với `turns`. Laravel chỉ gắn ghi chú vào tin cuối của đúng cuộc gọi còn hạn. `brief_saved` trong phản hồi cho biết lần kết thúc này có lưu thêm ghi chú hay không. Nếu không có tin để gắn, trình duyệt giữ nội dung chưa đồng bộ để người báo kiểm tra.
- GET `/api/chat/assistant/draft` trả thêm `ai_summary` hoặc null. `ai_description` ưu tiên bản nháp còn phù hợp và bổ sung có chọn lọc lời người báo theo AI-CHAT-02. Người báo cần đối chiếu và bổ sung dữ kiện còn thiếu trước khi gửi.
- POST `/api/tickets` nhận thêm `incident_summary` tùy chọn. Chỉ lưu bản khớp với ghi chú mới nhất trong phiên ACTIVE do người gửi sở hữu, đúng tiêu đề, mô tả, danh mục và vị trí đã biết. Đối chiếu ID Voice, mã phòng hoặc QR của bản nháp và mã dạng “phòng H301” trong tóm tắt nếu có. Khi nhiều phòng cùng khớp, trả 422 để chọn lại. Mô tả người báo duyệt gửi vẫn là `tickets.description`. Không sao chép toàn bộ hội thoại vào trường mới. Đổi vị trí, danh mục, tiêu đề hoặc mô tả khi sửa phiếu sẽ xóa tóm tắt đã lưu.
- Migration `2026_12_22_170000_add_incident_summary_to_tickets` thêm cột nullable 360 ký tự. Không cập nhật hàng cũ. Màn hình chi tiết đọc dữ liệu đã lưu, có thể rút gọn theo nhãn cũ mà không gọi provider. Không cấp thêm quyền đọc hội thoại.
- `config/incident_tools.php` cung cấp gợi ý tham khảo cho máy chiếu mất nguồn hoặc mất tín hiệu, máy tính không hiển thị, mạng LAN mất kết nối và micro mất tiếng. Laravel đối chiếu từng nhóm thiết bị trong tiêu đề, mô tả và nhãn danh mục với dấu hiệu trong tiêu đề hoặc mô tả. Bỏ qua trường tóm tắt AI. Chỉ hiện khi có đúng một bộ dụng cụ phù hợp sau khi xét triệu chứng và không có cảnh báo an toàn. Ví dụ máy tính mất mạng đã cắm lại dây mạng vẫn nhận gợi ý LAN. Không cần ID trong môi trường, không tra kho, không xác nhận sở hữu dụng cụ, nguyên nhân hay linh kiện phải thay.

## AI-CHAT-03 · Đối chiếu hợp đồng sau kiểm thử (22/12/2026)

CURRENT_CODE trong workspace. Chưa xác minh trên môi trường triển khai.

- Widget của cổng báo cáo và trang Chat dùng chung /api/chat. Nút mở phiếu nháp chuyển sang /customer/portal#ai_conversation_id=… để người dùng kiểm tra và chủ động gửi. Không gửi báo cáo khi mở bản nháp.
- Với POST /api/chat/conversations/{conversation}/voice/{session}/turns trong phiên còn hiệu lực, gửi lại cùng số lượt và cùng nội dung trả kết quả đã lưu. Khác lời thoại, bản nháp hoặc xác nhận phòng trả 409. Thứ tự các trường JSON không ảnh hưởng. Lượt cũ chưa lưu dấu đối chiếu chỉ so được lời thoại và vai trò. Dấu đối chiếu nằm trong metadata nội bộ.
- Câu hỏi tra cứu không thay đổi phòng đã xác nhận. Đính chính phòng làm mất hiệu lực của xác nhận cũ. Bản nháp loại thông tin phòng mâu thuẫn với danh mục và tách câu tra cứu khỏi các dấu hiệu mới do người báo nêu. Đây là bộ quy tắc có giới hạn, người dùng vẫn cần kiểm tra lại mô tả.
- Đã khôi phục đăng ký 10 phương thức của /api/support-sessions và /api/support-conversations ở mục 2 cùng POST /customer/portal/chat cho ứng dụng dùng hợp đồng cũ. Các API này yêu cầu đăng nhập và vai trò sinh viên hoặc giảng viên. Chúng dùng HelpdeskAiService, có cấu hình HELPDESK_AI_PROVIDER riêng. Chúng không chia sẻ ID, bản ghi hội thoại hay giới hạn chi phí với /api/chat. Không gửi đồng thời cùng một sự cố qua cả hai luồng.
- OPENAI_CHAT_MODEL, OPENAI_CHAT_TIMEOUT, OPENAI_CHAT_MAX_OUTPUT_TOKENS và OPENAI_CHAT_MONTHLY_BUDGET_USD áp dụng cho OpenAiChatAssistant. Khi không đặt OPENAI_CHAT_MODEL, giữ tương thích với OPENAI_MODEL. HelpdeskAiService vẫn dùng OPENAI_MODEL khi chọn OpenAI. Chưa đo chi phí bằng nhà cung cấp thật.
- Phiếu từ hội thoại hỗ trợ lấy cơ sở từ tòa nhà của phòng. Thông báo cho quản trị dùng cùng bộ lọc cơ sở với biểu mẫu. Quản trị chưa gán cơ sở tiếp tục nhận theo quy tắc hiện có.

## AI-CHAT-02 · Ngữ cảnh chung của Trợ lý Helpdesk (22/12/2026)

CURRENT_CODE trong workspace. Chỉ áp dụng cho hội thoại assistant. Laravel kiểm tra chủ phiên và tư cách thành viên. Dữ liệu lấy theo conversation_id hiện tại, không ghép phiên theo tài khoản. Không đổi bảng, đường dẫn, quyền tạo phiếu hay lịch xóa dữ liệu. Không áp dụng cho support_sessions.

- Chat dùng Gemini hoặc OpenAI và lúc mở Gemini Live đều lấy dữ liệu từ AssistantContext. Giữ tin đầu của người dùng trong phạm vi sự cố (720 ký tự), các tin trong 16 tin gần nhất (ngân sách 4.200 ký tự), tối đa 6 tin cũ được đánh dấu (260 ký tự mỗi tin) và tối đa 6 câu liên quan ngay trước phản hồi ngắn (190 ký tự mỗi câu). Loại trùng theo ID, xếp theo thời gian. Ghi chú Chat hoặc Voice phù hợp gần nhất có mô tả tối đa 1.600 ký tự khi đưa vào ngữ cảnh. Không gửi lại tệp ảnh cũ.
- Đánh dấu một số cách diễn đạt tiếng Việt về việc đổi sự cố, đính chính, báo kết quả và nhắc phòng trong metadata của tin người dùng mới. Đây là dấu chọn lịch sử, không xác thực việc đã làm. Câu đổi sự cố rõ ràng mở phạm vi mới trong cùng lịch sử. Bấm cuộc trò chuyện mới tạo phiên độc lập. Tin cũ chưa có dấu vẫn có thể vào cửa sổ tin gần nhất. Không chạy cập nhật hàng loạt.
- GET messages có thể nhận `include_location=1`. Khi có tin trả về hoặc cần làm mới vị trí, GET trả `location_label` và `confirm_room` (code, label hoặc null). POST messages cho lượt AI mới cũng trả hai trường này. Hỏi vị trí một phòng theo các mẫu tra cứu chỉ lấy kết quả tham khảo. Mã phòng đã nêu được đối chiếu danh mục, có thể bổ sung số cơ sở. Nút xác nhận chỉ xuất hiện khi khớp duy nhất. Tin xác nhận phải qua tra cứu lại. Đổi phòng hay phủ nhận rõ ràng sẽ vô hiệu hóa lựa chọn cũ. Không lấy mã do mô hình tự sinh làm bằng chứng chọn phòng.
- Nút xác nhận phòng gửi thêm confirm_label qua POST messages. Máy chủ đối chiếu nhãn và mã đang chờ của phiên với danh mục, trả 409 nếu lựa chọn đã thay đổi.
- Dùng lại client_id với cùng nội dung, ảnh và nhãn xác nhận sẽ trả tin đã lưu và phản hồi đã liên kết nếu có. Cùng mã nhưng thay nội dung trả 409. Với dữ liệu trước bản này chỉ đối chiếu văn bản và việc có đính kèm ảnh. Nếu đã có lượt mới trước khi AI trả lời, bỏ phản hồi muộn và trả `superseded=true`. Không giữ khóa DB trong khi gọi AI. Không ghi khóa API, dữ liệu băm hoặc dấu nội bộ vào phản hồi lịch sử.
- Mở Voice nhận thêm `room_hint` nếu có mã đang chờ xác nhận. POST turns trả thêm `reset_brief`, `reset_location` và `new_issue` để trình duyệt loại thông tin cũ khỏi hàng đợi lưu. Khi chuyển sang Chat, chờ đồng bộ trước khi gửi. Có thể thiếu lời cuối nếu chưa nhận dạng hoặc mất mạng.
- Thông báo AI không khả dụng được đánh dấu unavailable. Không dùng thông báo này làm câu hướng dẫn hoặc tạo bản nháp thay thế. Nếu thiếu bản nháp phù hợp, lấy lời người báo có chọn lọc trong phạm vi hiện tại, tối đa một mô tả ban đầu và bốn cập nhật. Khi bổ sung thông tin sau bản nháp, bỏ tóm tắt cũ. Người dùng luôn kiểm tra biểu mẫu trước khi gửi.

## AI-VOICE-07 · Đồng bộ mic, âm thanh và lượt nói (22/12/2026)

CURRENT_CODE trong workspace, chưa đo trên thiết bị. Giữ nguyên API Laravel, phân quyền và cách lưu lượt thoại. Trình duyệt gửi PCM thẳng tới Gemini Live. Xem [sự kiện của Live API](https://ai.google.dev/api/live).

- Mic dùng khung 20 ms, giữ tối đa 240 ms trước ngưỡng mở và gửi thêm khoảng 1 giây yên lặng trước khi báo `audioStreamEnd`. Khi tắt mic thì báo dừng ngay nếu đang gửi. Cấu hình nhận biết giọng nói tự động có `prefixPaddingMs` 220 và `silenceDurationMs` 520. Phần yên lặng gửi thêm có thể tăng lượng dữ liệu đầu vào.
- Tín hiệu mức âm cục bộ chỉ mở đường truyền. Khi Live báo `ACTIVITY_START` hoặc `interrupted`, dừng âm thanh cũ. Phụ đề đầu vào có thể về trễ. `generationComplete`, `turnComplete` và `waitingForInput` được xử lý riêng với thời điểm loa phát hết. Bộ đệm khi bắt đầu phát là 75 ms, tăng tối đa 180 ms sau khi hụt dữ liệu rồi giảm dần.
- Khi có yêu cầu tra phòng từ phụ đề, ưu tiên phản hồi `verify_location` của cùng lượt. Đợi 350 ms trước khi gửi kết quả dự phòng, hoãn khi còn âm thanh và hủy nếu đổi lượt, đổi kết nối hoặc kết thúc. Tạm dừng truy vấn tin nhắn định kỳ của phiên AI trong lúc gọi và đồng bộ lại sau cuộc gọi.
- Nếu hết âm thanh 3 giây tính từ gói cuối mà thiếu sự kiện kết thúc, đóng phần trả lời khi không chờ công cụ. Quá 12 giây chờ phản hồi khi không còn phát và không có tín hiệu đang nói từ Live, thử khôi phục phiên nếu có handle. Không phát lại mic cũ.
- Chẩn đoán tùy chọn tại tab đang gọi. Trước khi gọi, chạy `sessionStorage.setItem('helpdesk.voice.debug', '1')` trong Console và bật mức Verbose. Lọc `[Helpdesk Voice]`. Tắt cho các cuộc gọi tiếp theo bằng `sessionStorage.removeItem('helpdesk.voice.debug')`. Chỉ ghi mốc thời gian cục bộ và tên sự kiện, không ghi PCM, lời thoại, mã phiên hay token.
- Đọc từ `mic-open` đến `activity-start` hoặc `first-input-caption` để xem đầu vào. `activity-end` đến `first-pcm` gồm cả đường truyền và xử lý phía dịch vụ. `tools-start` đến `tools-reply` là thời gian xử lý công cụ tại ứng dụng. `first-pcm` đến `playback-start` là ước lượng theo đồng hồ phát ở trình duyệt, lấy mẫu mỗi 60 ms. `playback-gap-ms` là khoảng trống lịch phát giữa các gói trong cùng câu, gồm thời gian đệm lại. Các mốc tùy thuộc sự kiện thực nhận.

## AI-VOICE-03 · Xác nhận vị trí sửa chữa (22/12/2026)

### AI-VOICE-06 · Đọc danh mục trường trong cuộc gọi

Laravel giữ nguyên kiểm tra chủ hội thoại, phiên còn hạn, phạm vi cơ sở và giới hạn 30 lượt/phút trên đường dẫn tra phòng. Chỉ truy vấn đọc theo chế độ định sẵn. Gemini nhận nhãn hiển thị và thông tin phân trang, không nhận khóa kết nối hay quyền chạy SQL.

| mode | Bộ lọc | Kết quả |
| --- | --- | --- |
| campuses | Không cần bộ lọc | items gồm tên các cơ sở hoạt động có tòa trong phạm vi truy cập |
| buildings | Bắt buộc campus | items gồm tên tòa |
| floors | Bắt buộc campus, tùy chọn building | items gồm các tầng phân biệt đã có phòng khai báo tầng |
| list | Bắt buộc campus, tùy chọn building và floor | rooms theo mã phòng |

Bốn chế độ trên nhận page từ 1 đến 1000, mặc định 1, mỗi trang tối đa 8 mục. Trả kèm page, total và more. Công cụ next lấy trang tiếp theo với cùng bộ lọc trong cuộc gọi. Công cụ find dùng mode=lookup để hỏi thông tin phòng. Xem danh mục và find giữ nguyên lựa chọn sửa chữa. Chỉ lookup để chọn phòng mới cần xác nhận.

### Tra cứu và lưu vị trí

- POST /api/chat/conversations/{id}/voice/{session}/rooms chỉ cho chủ phiên ACTIVE có cuộc gọi còn hiệu lực tra phòng thuộc cơ sở đang hoạt động trong phạm vi được phép. Chế độ mặc định lookup yêu cầu room_code (mã hoặc tên phòng), cho phép lọc theo campus, building và floor, trả tối đa 6 kết quả. Khi có nhiều kết quả, trợ lý hỏi lại để phân biệt.
- AI-VOICE-04 bổ sung mode=list khi hỏi danh sách phòng. Yêu cầu campus, có thể lọc theo building và floor. Trả rooms gồm tối đa 8 phòng theo mã và more cho biết còn kết quả. Xem danh sách giữ vị trí đã xác nhận.
- AI-VOICE-05 dùng lại mode=lookup khi phụ đề của người dùng có một mã phòng rõ ràng. Trình duyệt ưu tiên cơ sở, tòa, tầng thực sự được nhắc trong câu và dùng chung kết quả với verify_location cùng lượt. Khi chỉ có một phòng phù hợp, hiển thị vị trí chờ xác nhận bằng lời hoặc nút “Đúng vị trí này”. Lỗi truy cập, lỗi dữ liệu và danh sách rỗng được thông báo riêng.
- Công cụ verify_location tra phòng, đọc lại vị trí và chờ người dùng xác nhận ở lượt sau. Khi đổi vị trí, trợ lý xóa lựa chọn trước. POST turns và end nhận thêm confirmed_room_id khi thay đổi, giá trị null để xóa. Laravel tra lại phòng và lưu thông tin trong metadata.voice_location của tin thoại. API mở cuộc gọi trả thêm location.
- GET /api/chat/assistant/draft trả voice_room_id cho vị trí Voice đã lưu. Nếu phòng bị xóa, thay đổi hoặc ngoài phạm vi, giá trị là null. Biểu mẫu điền cơ sở, tòa nhà, tầng và phòng theo ID và mã phòng khớp danh mục. Người dùng có thể chỉnh và tự gửi phiếu.

## AI-CHAT-01 · Chat và Voice trong Trợ lý Helpdesk (21/12/2026)

CURRENT_CODE trong workspace, chưa xác minh MySQL, giao diện và provider. Phạm vi là conversations.type=assistant. Quy tắc của support_sessions và chat nhân viên vẫn giữ riêng.

- Mọi đường dẫn dưới /api/chat yêu cầu xác thực và tài khoản hoạt động. Phiên thuộc người tạo đồng thời là thành viên. GET /conversations dành cho hộp thư nhân viên.
- POST /assistant tạo phiên ACTIVE mới. GET /assistant?q=&page=1 trả data và more, 20 phiên có tin mỗi trang. Tìm trên tiêu đề, nội dung, mã phiếu. Tiêu đề lấy từ mô tả đầu tiên. Phiên có transcript Voice hiển thị là cuộc gọi, kể cả khi tiếp tục bằng Chat.
- GET /conversations/{id}/messages?after_id=0 trả session và tối đa 100 tin theo ID. POST cùng đường dẫn tiếp tục phiên ACTIVE. Dùng lại UUID client_id khi gửi lại cùng lượt. Máy chủ khóa phiên và kiểm tra metadata trước khi thêm tin. Ngữ cảnh và xử lý gửi lại theo AI-CHAT-02.
- POST /conversations/{id}/voice cấp phiên gọi, POST /conversations/{id}/voice/{session}/turns lưu văn bản theo số lượt tăng dần. POST /conversations/{id}/voice/{session}/end hết hiệu lực lượt gọi sau khi đồng bộ. Nếu mất kết nối, thời hạn của voice_sessions bảo vệ cuộc gọi đến khi hết hạn.
- AI-VOICE-02 (22/12/2026) bổ sung brief tùy chọn khi lưu lượt thoại. Giới hạn title 180, description 1.600, room_code 64, building và campus 120 ký tự mỗi trường, category_id nguyên dương hoặc null. Ghi chú được lưu trong metadata.voice_brief của tin đầu lượt khi có cập nhật. API mở cuộc gọi trả thêm brief gần nhất hoặc mảng rỗng. Phiếu nháp dùng ghi chú gần nhất của phiên, có thể kèm voice_building và voice_campus. Dữ liệu do trình duyệt cung cấp chỉ dùng tham khảo, người dùng kiểm tra và xác nhận tại biểu mẫu. Nội dung PCM đi trực tiếp tới Gemini Live.
- POST /conversations/{id}/close nhận status RESOLVED hoặc CANCELLED. GET /assistant/draft nhận ai_conversation_id hoặc voice_session. Biểu mẫu chỉnh sửa gửi cùng định danh qua POST /api/tickets. Chỉ giao dịch tạo phiếu mới thành công mới gắn ticket_id và chuyển ESCALATED. Trùng phòng và danh mục trả thông báo trùng, phiên vẫn ACTIVE.
- DELETE /conversations/{id} xóa vĩnh viễn phiên AI của chủ tài khoản. Với chat nhân viên vẫn chỉ ẩn. Scheduler kiểm tra mỗi 5 phút, chuyển ACTIVE quá AI_CHAT_SESSION_TIMEOUT_MINUTES (30) sang EXPIRED trừ khi còn cuộc gọi hợp lệ. Lúc 00:00 Asia/Ho_Chi_Minh, xóa phiên đóng đủ AI_CHAT_RETENTION_DAYS (30) tính từ closed_at, thư mục local chat/{id} và bản ghi con. Phiếu và ảnh chứng minh nằm ngoài phạm vi này.
- Migration bổ sung title, status, channel, last_activity_at, closed_at và hai chỉ mục. Dùng lại ticket_id và suy ra hạn từ cấu hình. Hội thoại cũ giữ nguyên ID và tin nhắn, lấy thời điểm cập nhật làm mốc hoạt động. Không suy đoán ranh giới sự cố hoặc gán phiếu từ các cuộc gọi cũ có thể thuộc nhiều sự cố.

## KB-01 · Hợp đồng web

GET /customer/knowledge và /staff/knowledge lọc theo campus_id, room_id, equipment_id, q. GET /admin/pages/knowledge dành cho người duyệt. Các POST /knowledge/* sử dụng session, CSRF, account.active và kiểm tra quyền theo hành động. Phiếu nhận equipment_id tùy chọn, bước ghi nhận kết quả nhận thêm thông tin xác minh của KTV. Hướng dẫn là bản ghi bất biến sau duyệt. Mỗi lần thử thuộc một người và một thiết bị, giữ phiên bản đã phát. Thu hồi ngăn phát bước hoặc ghi thành công mới. Không dùng nội dung hội thoại hoặc phiếu làm chỉ mục công khai.

### KB-01 · Dữ liệu và thao tác CURRENT_CODE

- `knowledge_guides` lưu nguồn ticket hoặc chat, mã nguồn, phiên bản, cơ sở, phòng, thiết bị và danh mục tại thời điểm ghi nhận. Bản nháp có nội dung gốc đã lọc, tiêu đề, điều kiện, mảng bước, kết quả kiểm tra, phạm vi tương thích. Khi duyệt lưu người duyệt, thời điểm và dấu vân tay của cách xử lý. Ràng buộc duy nhất theo nguồn và phiên bản. Bản gộp lưu merged_into. Người dùng không được đọc bản gốc.
- `knowledge_attempts` lưu người dùng, thiết bị, phòng, hướng dẫn và bản chụp nội dung. tried chỉ tăng khi người dùng xác nhận đã làm. Kết quả ongoing, success, failed hoặc skip. Không ghi thành công khi thoát. Người dùng chỉ xem và gửi kết quả của lần thử của mình.
- POST `/api/staff/tickets/{id}/status` nhận kết quả của KTV theo KB-03 bên dưới. Đóng quá hạn không tạo nguồn. Mở lại phiếu sẽ thu hồi các phiên bản gắn với phiếu.
- POST `/api/chat/conversations/{id}/close` với RESOLVED có thể nhận knowledge_message, knowledge_line (vị trí dòng tính từ 0, bỏ dòng trống), knowledge_device. Cả ba phải khớp câu trả lời cuối và phòng đã xác nhận của chủ phiên. Nếu không chọn thì chỉ đóng phiên. Phản hồi chat có thể có metadata.knowledge chứa room_id, devices, lines và cặp equipment_id, guide_id nếu có kết quả phù hợp.
- POST `/knowledge/devices` nhận room_id, category_id, name. POST `/knowledge/devices/{id}/retire` ngừng dùng thiết bị, thu hồi hướng dẫn gắn với thiết bị. Đăng ký máy thay thế bằng ID mới.
- POST `/knowledge/guides/{id}` nhận action. Các thao tác submit và publish nhận title, conditions, steps, verification, compatible. Publish cần safe và người khác người tạo nguồn. Return về draft và withdraw cần reason. Revise tạo bản nháp thay thế. Rewrite gọi provider hiện có, chỉ cập nhật bước của bản chưa duyệt sau khi kiểm tra dữ liệu. Bản thay thế chỉ có hiệu lực khi được duyệt.
- POST `/knowledge/assist` nhận equipment_id, q. POST `/knowledge/attempts` nhận equipment_id, guide_id, confirmed. POST `/knowledge/attempts/{id}` nhận step tính từ 1, result là success, next, failed hoặc skip. Các form web trả redirect và thông báo. Sai quyền trả 403, nguồn ngoài phạm vi trả 404, bước hoặc trạng thái cũ trả 409, validation JSON trả 422.
- KB-GEMINI-SEARCH-01: `/knowledge/assist` dùng cấu hình Gemini của chat để chọn ID trong tập ứng viên; không đổi payload hay các kiểm tra backend của endpoint. Viết lại bản nháp dùng provider riêng như trước.
- GET `/customer/portal?knowledge_attempt={id}` tạo biểu mẫu xem trước từ các bước đã thử. POST `/api/tickets` nhận thêm equipment_id hợp lệ với phòng và loại đã chọn. Giữ quy tắc kiểm tra phiếu trùng hiện có.

### KB-MOBILE-01 · API native Flutter (25/12/2026)

Các endpoint dưới `/api/knowledge` dùng Sanctum, tài khoản hoạt động và vai trò admin/staff/teacher/student. Dùng cùng `KnowledgeCatalog`, bảng và nghiệp vụ lần thử với web; không yêu cầu migration mới.

| Endpoint | Dữ liệu | Kết quả |
| --- | --- | --- |
| GET `/api/knowledge` | campus_id, room_id, equipment_id, q tối đa 160 ký tự; guide hoặc attempt tùy chọn | `data`: campuses, campus_id, rooms, room_id, devices, equipment_id, danger, guides, guide, attempt. Chỉ hướng dẫn đã duyệt/đang khả dụng; không trả original, source_id hoặc thông tin người báo. |
| POST `/api/knowledge/attempts` | equipment_id, guide_id, confirmed=true | `data`: id, guide_id, equipment_id, tried, result, snapshot. Tái sử dụng lần thử ongoing cùng người/thiết bị/hướng dẫn. |
| POST `/api/knowledge/attempts/{id}` | step từ 1 bằng tried+1; result=next/success/failed/skip | Cùng DTO lần thử. Kiểm tra lại hướng dẫn còn hiệu lực; skip không tăng tried, thoát màn hình không tự ghi success. |
| GET `/api/knowledge/draft` | knowledge_attempt của chủ lần thử đã failed/skip, hoặc knowledge_device và symptom | `data`: room_id, equipment_id, category_id, title, description chứa các bước đã thử. Không tự tạo phiếu; Flutter mở form cho người dùng kiểm tra và gửi. |

Nhân viên/quản trị chỉ đọc và thử trong phạm vi cơ sở được cấp. Lần thử/draft của tài khoản khác trả 404; kết quả cũ trả 409; validation trả 422. GET catalog/draft trả `Cache-Control: private, no-store`. Hướng dẫn thu hồi không được bắt đầu hoặc ghi kết quả mới. App bỏ equipment_id khỏi phiếu khi người dùng đổi phòng hoặc danh mục; API phiếu tiếp tục kiểm tra thiết bị ở backend. Không có API biên tập/duyệt mới cho mobile trong phạm vi này.

### KB-02 · Lưu kết quả thiếu dữ liệu, cập nhật KB-01

ATTACHMENT-RETENTION-01: sau 180 ngày từ closed_at của phiếu đang closed, ảnh report/repair đủ hạn bị xóa vật lý và bản ghi attachment tương ứng bị bỏ. Phiếu API có `evidence_purged_at` nullable để web/app hiển thị thông báo ảnh hết hạn; nội dung và lịch sử phiếu giữ nguyên. ID đang tạm giữ hoặc phiếu không closed không được xử lý. Tác vụ và giới hạn backup ở [vận hành](07_VAN_HANH.md#attachment-retention-01--ảnh-minh-chứng-phiếu-180-ngày).

- `knowledge_guides.equipment_id` cho phép null khi chưa xác định được thiết bị. Không suy ra thiết bị từ phòng hoặc tên danh mục. Hướng dẫn đã xuất bản luôn cần thiết bị còn hoạt động.
- Với phiếu cũ đã gửi kết quả trước KB-03, quản lý xác nhận từ resolved sang closed vẫn giữ nguồn kể cả khi chỉ có ghi chú. Đủ dữ liệu thì sang in_review, còn thiếu sang needs_details. Đóng quá hạn không tạo nguồn thành công. Phiếu mở lại thu hồi các nguồn liên quan.
- POST `/knowledge/guides/{id}/details` chỉ nhận ca needs_details. KTV phụ trách có thể thêm knowledge_steps, knowledge_check, equipment_id. Quản trị có knowledge.review chỉ xác nhận thiết bị có thực cùng cơ sở, phòng và danh mục. Mỗi lần lưu cần ít nhất một thay đổi. Máy chủ khóa phiếu và nguồn khi cập nhật. Kết quả ghi ở kho, không viết lại ghi chú hay trạng thái phiếu. Quyền sai trả 403, ngoài phạm vi 404, trạng thái đã đổi 409, validation 422 cho JSON.
- Chat ở phòng đã xác nhận nhưng chưa có thiết bị có thể trả metadata.knowledge.categories. Khi đóng RESOLVED, gửi knowledge_category thay cho knowledge_device cùng knowledge_message và knowledge_line. Chỉ lưu đúng dòng mà chủ phiên xác nhận và danh mục máy chủ đã đề xuất. Liên kết thiết bị xong mới chuyển kiểm duyệt để bổ sung triệu chứng, điều kiện và cách kiểm tra. Đóng phiên không chọn bước không tạo nguồn.
- Màn quản trị thêm state=needs_details. Màn tra cứu hiển thị riêng trạng thái ca đang chờ thuộc chính người báo hoặc KTV phụ trách, tách khỏi số hướng dẫn công khai. Không đưa needs_details vào tìm kiếm hướng dẫn hoặc RAG.

### KB-03 · Hợp đồng gửi kết quả từ web và Flutter

- Bắt đầu hoặc ghi tiến độ bằng `status=in_progress` và `note` từ 1 đến 3000 ký tự, không kèm ảnh. Cần lịch đã xác nhận. Chưa phát sinh bản ghi kho.
- KTV phụ trách gửi POST multipart `/api/staff/tickets/{id}/status` khi phiếu đang ở `in_progress`. Chọn `status=resolved`, bắt buộc `knowledge_steps` 6–2000 ký tự, mỗi bước một dòng, `knowledge_check` 5–240 ký tự và 1–5 ảnh `attachments[]` tối đa 5 MB mỗi ảnh. Phiếu đang xử lý nhận ảnh kèm `in_progress` cũng áp dụng điều kiện hoàn thành. Thiếu dữ liệu, chỉ ghi trạng thái chung như “đã xong”, hoặc thiết bị sai phòng, sai loại, ngừng hoạt động sẽ trả 422. Kiểm tra cú pháp chỉ lọc được một số câu chung chung. Người duyệt chịu trách nhiệm đối chiếu nội dung.
- Máy chủ ghép các bước và kết quả vào `resolution_note` và lịch sử. Không cần nhập lại `note`. Nếu gửi ghi chú riêng thì đính kèm vào cuối. Có đủ cơ sở, phòng và danh mục thì tạo nguồn `pending_ticket` cùng giao dịch. Phiếu cũ thiếu một trong ba trường vẫn giữ nội dung trong phiếu. Bỏ qua `equipment_id` để giữ thiết bị hợp lệ đã gắn, gửi rỗng khi chưa xác định. Không suy đoán máy.
- Quản lý đóng phiếu có đủ thông tin thì nguồn chuyển sang `in_review`. Nếu chỉ thiếu máy, trạng thái dữ liệu `needs_details` hiển thị “Chờ xác nhận thiết bị”. Chỉ quản trị có `knowledge.review` xác nhận máy qua `/knowledge/guides/{id}/details`. KTV không sửa lại các bước đã đủ qua đường bổ sung này. Cách bổ sung của KB-02 vẫn dùng cho phiếu cũ thiếu thao tác hoặc kết quả kiểm tra.
- Các API danh sách, chi tiết, lịch sử và tổng quan của người báo không trả nội dung kết quả kỹ thuật chưa biên tập. Xem thêm [hợp đồng di động](../mobile-api.md).

## VOICE-IMAGE-01 — ảnh trong cuộc gọi Live (27/12/2026)

Mở rộng endpoint hiện hữu `POST /api/chat/conversations/{conversation}/messages`, `multipart/form-data`, cùng cơ chế xác thực chat hiện có:

| Trường | Quy tắc |
| --- | --- |
| `voice_session` | UUID tùy chọn; khi có thì đây là ảnh gửi vào cuộc gọi đang mở, không chạy chat AI REST. |
| `client_id` | UUID bắt buộc khi có `voice_session`; cùng nội dung và cùng phiên được trả lại tin đã lưu, không tạo file/tin mới. |
| `image` | Bắt buộc khi có `voice_session`, JPG/PNG/WebP tối đa 5120 KiB. |
| `body` | Tùy chọn, tối đa 5000 ký tự như chat hiện hữu. |

Backend khóa hội thoại ACTIVE, xác minh voice session thuộc đúng user/hội thoại và còn hạn trước khi lưu hoặc trả retry. Sai phiên/owner bị 403; hội thoại đóng hoặc retry đổi payload bị 409; dữ liệu không hợp lệ bị 422. Giới hạn 12 lượt/phút hiện hữu vẫn áp dụng. Thành công trả `201` (mới) hoặc `200` (retry), `{data: <chat message>, analysis_mode: "voice"}`, không có câu trả lời assistant REST.

File nằm trên disk `local`, đường dẫn nội bộ và `voice_session` không xuất hiện trong metadata response; `metadata.image_url` trỏ endpoint ảnh có kiểm tra participant. Lịch sử giữ thumbnail theo chính sách chat AI, không tự chuyển thành ảnh minh chứng của phiếu. Không đổi schema DB.

Client raster ảnh thành JPEG cạnh dài tối đa 1920 px, file tối đa 512 KiB, lưu đúng byte sẽ đưa vào Live. Sau khi API lưu thành công, client gửi một `realtimeInput` chứa `video` (JPEG base64) và lời yêu cầu phân tích; tối đa một frame/giây. Cuộc gọi dùng `TURN_INCLUDES_ALL_INPUT`. Không phát lại ảnh tự động khi reconnect, không gửi ảnh nếu upload thất bại hoặc cuộc gọi/socket đã thay đổi. Trong lúc chọn/gửi ảnh tạm dừng PCM đi lên; kết thúc thao tác sẽ tiếp tục cuộc gọi.
