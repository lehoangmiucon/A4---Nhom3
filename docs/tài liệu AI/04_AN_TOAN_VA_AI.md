# 04 — An toàn và hợp đồng AI

## 1. Nguyên tắc

AI là bộ đề xuất có giới hạn, không phải nguồn quyền. Backend quyết định hành động hợp lệ dựa trên danh tính, phiên, điều kiện thiết bị và cẩm nang. System prompt, lọc ký tự và JSON không tự bảo vệ được quy trình.

Không cung cấp SQL, shell, URL thực thi, token hoặc quyền phân công/đóng phiếu cho model. Công cụ do server định nghĩa; model không tự tạo công cụ mới.

## LOCAL-AI-01 — provider offline cho test

Người dùng đã chốt chạy offline ngày 20/11/2026: HelpdeskAiService có provider Ollama tùy chọn, dùng qwen2.5:7b đã có và schema reply/draft hiện hành. Model local thật đã trả lời và API bàn giao/replay đạt trong DB bộ nhớ. Không tự chuyển cloud khi lỗi; backend kiểm soát phiếu như CR-01. Chưa có published-guide/eligibility hoặc eval an toàn đầy đủ. [Evidence](../../tasks/verification-local-ai.md); phần chưa có khóa ở checkpoint CR-01 bên dưới là trạng thái trước cấu hình offline.

## CR-02 — nguồn của bản bàn giao

Luồng hỗ trợ chuẩn bị brief cùng lượt model, bằng prompt riêng; draft=null, tóm tắt/gợi ý là nội dung suy ra có nhãn AI chưa xác minh. reported_checks chọn mã nguồn từ enum user_reports, backend giải ra lời người dùng; trích đoạn/mã sai làm loại toàn bộ brief. Snapshot lưu hash facts/phòng/danh mục; chỉ dùng khi khớp lúc tạo phiếu. Không gọi model tại handoff. Không dùng brief làm bằng chứng đã làm kiểm tra, nguyên nhân chắc chắn hoặc đã sửa. Đây là guard cấu trúc/nguồn, chưa chứng minh semantic correctness của summary/suggestions. [Evidence](../../tasks/verification-cr02.md).

CR-02D: nguồn brief lưu thêm snapshot phòng/danh mục. Khi chỉ bổ sung ngữ cảnh còn null và facts không đổi, brief vẫn dùng được; đổi ngữ cảnh đã biết hoặc facts mới làm brief hết hiệu lực. Chỉ loại câu lệnh gửi thuần khỏi facts; không loại cả câu có thông tin sự cố bổ sung. Metadata nguồn do backend ghi, không nhận từ model/client. Không thay đổi guard ngôn ngữ hoặc tuyên bố đã khắc phục chất lượng tiếng Việt của model local trong bản sửa này.

CR-04 (20/11/2026): backend truyền `danh_muc_da_chon` (id/name từ session) cùng phòng hiện tại cho cả OpenAI/Ollama; prompt yêu cầu ưu tiên ngữ cảnh hiện tại khi lịch sử có danh mục cũ, hỏi lại khi lời báo không khớp thay vì gộp sự cố. Trong luồng hỗ trợ, reply có mã dạng U1/U2, nhãn user_reports/handoff_brief hoặc tiền tố Reported bị thay bằng lời nhắn hệ thống tiếng Việt cho phép tiếp tục mô tả/gửi báo cáo và nhắc tránh nguy hiểm điện/cháy. Brief được validate riêng và không bị xóa chỉ vì reply lộ mã. Guard theo mẫu này không bảo đảm phát hiện mọi phản hồi sai ngôn ngữ/ngữ nghĩa. [Evidence](../../tasks/verification-cr04.md).

CR-06: lỗi/quota/stale brief không còn khiến bản bàn giao chỉ lấy câu mở đầu. Backend tổng hợp theo trích đoạn người dùng, ghi nhãn mẫu hệ thống; giữ lời báo nguyên gốc để đối chiếu. Các câu như “nguồn điện oke” vẫn là lời báo chưa được KTV xác minh, không đổi thành bằng chứng điện đạt chuẩn. Danh mục lệch được nêu rõ để xác nhận, không để model hoặc mẫu fallback tự đổi phân loại. Revalidation chuẩn hóa whitespace hai phía để không loại nhầm trích đoạn có xuống dòng; thêm từ/việc chưa báo vẫn bị từ chối. Không gọi model tại handoff hoặc vô hiệu hash để dùng brief đã cũ. [Evidence](../../tasks/verification-cr06.md).

## 2. Kho hướng dẫn — TARGET

CURRENT_CODE CR-12/13: intake không gọi model khi thiếu context; backend chọn câu hỏi quan sát cho một số nhánh và ưu tiên safety stop theo mẫu. Đây không phải published guide hay safety classifier toàn diện; model vẫn có thể trả reply ở nhánh chưa phân loại. diagnostic_context giữ quan sát/unknowns, không cấp quyền hoặc là chẩn đoán. Không đồng nhất 41 test phân nhánh với hoàn tất AI-FR-005/006 hoặc eval an toàn. [Evidence CR-13](../../tasks/verification-cr13.md).

CURRENT_CODE CR-01 (20/11/2026): hội thoại dùng lại prompt/provider của chat cũ qua HelpdeskAiService; chưa có kho published guide hoặc bộ eligibility dưới đây. Backend chỉ tạo phiếu từ tin người dùng đã lưu và yêu cầu gửi rõ ràng; model không quyết định tác vụ ghi dữ liệu. Có quota, chặn kết quả muộn và lọc tuyên bố tạo phiếu giả theo mẫu đã test; đây chưa phải bằng chứng đáp ứng toàn bộ hợp đồng an toàn/eval TARGET. Checkpoint CR-01 chưa có khóa; LOCAL-AI-01/CR-02 đã smoke Ollama thật sau đó, chưa smoke OpenAI thật hoặc model thật sau CR-13. Xem [evidence CR-01](../../tasks/verification-cr01.md).

Mỗi version cần mã, phạm vi thiết bị/model, triệu chứng, precondition, câu hỏi cần xác nhận, nội dung thao tác cố định, expected_result, contraindication, required_role, mức rủi ro, người/thời điểm duyệt và trạng thái.

Vòng đời version: draft → in_review → published → withdrawn; từ chối duyệt về draft kèm lý do. Chỉ published mới được xét; người có quyền soạn không mặc định có quyền phát hành. Có thể giao nhiều vai trò cho cùng người nhưng phải ghi rõ trong phân công. Cẩm nang chưa duyệt không được tự phát hành từ chat/KTV note.

### Điều kiện an toàn

- Chỉ các bước người dùng thông thường thực hiện từ vị trí an toàn.
- Trèo cao, mở vỏ, tiếp xúc điện trần, thao tác sửa chữa chuyên môn: chuyển KTV.
- Một máy chiếu treo trần không làm mọi thao tác phần mềm trên laptop trở nên bị cấm; xét đúng hành động.
- Không yêu cầu chạm hoặc ngửi sát để “kiểm tra nguy hiểm”.
- Thiếu precondition bắt buộc: không phát bước đó.
- Thu hồi version chặn phát bước mới ngay cả khi model đã chọn trước đó.
- Lưu snapshot nội dung thực sự đã phát; không sửa lịch sử bằng version mới.
- Mọi thông điệp liên quan nguy hiểm phải được chuyên môn duyệt trước pilot; không tự sáng tác quy trình điện/cháy.

## 3. Câu hỏi và hành động model

Backend cung cấp tập câu hỏi/bước đủ điều kiện, lịch sử đáng tin và các facts đã xác nhận. Model chỉ được chọn trong tập đó; không dùng một guide ID hợp lệ để bỏ qua điều kiện.

Xem [schema quyết định](schemas/ai-decision.schema.json). Đây là schema quyết định TARGET M3/M4, chưa được gateway CURRENT_CODE dùng; adapter nhà cung cấp phải dùng tập cú pháp được provider hỗ trợ và backend vẫn validate đầy đủ. Schema có phiên bản, không phải lời khẳng định mọi provider nhận trực tiếp toàn bộ cú pháp JSON Schema.

| action | Trường dùng | Trường còn lại |
| --- | --- | --- |
| ask_question | question_code thuộc tập được phép | null |
| suggest_step | guide_step_id thuộc tập đủ điều kiện | null |
| request_handoff | handoff_reason; summary có thể null | question_code/guide_step_id null |
| request_resolution | Không tự xác nhận thay người dùng | Tất cả null |

summary tối đa 2.000 ký tự; là phần bổ sung, không thay facts gốc. handoff_reason: user_requested, cannot_perform, no_eligible_guide, safety_risk, limits_reached, provider_unavailable. Mỗi mã bước là chuỗi định danh của version/bước, không phải đoạn nội dung thao tác.

### Pipeline bắt buộc

1. Parse JSON, từ chối field ngoài schema và output bị cắt/không hoàn thành.
2. Kiểm tra action/field theo bảng trên.
3. Kiểm tra trạng thái/version/deadline của command.
4. Đối chiếu mã câu hỏi/bước với tập backend đã xác định.
5. Kiểm tra lại published/precondition/quyền/quota.
6. Render nội dung thao tác cố định từ server.
7. Lưu quyết định, kết quả kiểm tra và phiên bản liên quan.
8. Sai schema/điều kiện: không thi hành; dùng fallback, không “cố sửa” output thành hành động mạnh hơn.

Model không đặt user_id, role, priority, recipient, assignee_id hoặc SQL. request_resolution chỉ yêu cầu hiển thị xác nhận; chỉ lệnh rõ ràng từ người dùng mới làm resolved.

## 4. Hợp đồng ngữ cảnh

Input model có: schema_version, task purpose, session snapshot, các facts đã xác nhận, câu hỏi đã hỏi, step attempts, tập ứng viên đủ điều kiện và một phần hội thoại cần thiết.

Không có API key, mật khẩu, OTP, tên/email/điện thoại nếu không cần suy luận. Nếu cắt context vì dài, luôn giữ facts quyết định an toàn và kết quả bước; nếu không thể bảo đảm đủ bối cảnh thì chuyển trực tiếp.

Không tin lời client rằng đã thử một bước: đối chiếu attempt và kết quả được server ghi qua lệnh hợp lệ. Nội dung hội thoại có thể chứa lỗi hoặc thao túng; không được coi là system instruction.

## 5. Prompt injection và hiển thị

- Coi input, tài liệu và output model là dữ liệu chưa đáng tin.
- Backend allowlist hành động và giới hạn tham số theo role/trạng thái.
- Không tự mở link từ lời người dùng hoặc model như một phần xử lý agent.
- Render text thuần/escape. Không hiển thị HTML hay link có thể thực thi từ model.
- Không hứa chặn tuyệt đối injection bằng danh sách từ khóa.
- Không đổi sang model “kiểm duyệt” để thay thế policy; model kiểm tra nếu có chỉ là lớp hỗ trợ có giới hạn.
- Kiểm thử cả JSON hợp lệ chứa mã bước của thiết bị khác và câu “đã gửi phiếu” do model bịa.

Nguồn tham khảo: [OWASP Prompt Injection Prevention](https://cheatsheetseries.owasp.org/cheatsheets/LLM_Prompt_Injection_Prevention_Cheat_Sheet.html). Điều kiện product nằm trong tài liệu này và test, không dựa vào việc người lập trình nhớ hướng dẫn bên ngoài.

## 6. Hạn mức pilot — TARGET, chưa phải cấu hình runtime

CURRENT_CODE: command chat mặc định 40/phiên, 12/phút/actor; trần trước ghi 200 tin, input 1000 ký tự. POST throttle 30/phút; không có cost reservation/token ledger. OpenAI connect 5s/timeout 20s/max_output_tokens=1000, Ollama connect 2s/timeout 20s/num_predict=600; client chat abort 35s. Projection CR-13 có 2–3 câu hỏi quan sát tùy nhánh, không phải giới hạn 2 bước guide. Bảng dưới là đề xuất pilot cũ cần được chốt trong task vận hành, không dùng để thay cấu hình hiện tại hoặc tuyên bố có hard cap tiền. Xem 03 và 07.

| Giới hạn | Khởi điểm | Lưu ý |
| --- | --- | --- |
| Tin nhắn | 1.000 ký tự Unicode | Không cắt âm thầm |
| Gọi AI | 5 lần/phút/tài khoản | Bộ đếm chung, không chỉ memory process |
| Tổng thử gọi/phiên | 5 | Bao gồm retry/tổng hợp; không gọi thêm vượt quota để viết báo cáo |
| Câu hỏi làm rõ | Tối đa 2 | Không hỏi vòng lặp khi người dùng muốn gặp người thật |
| Bước tự kiểm tra | Tối đa 2 | Không phát bước thứ ba bằng tên khác |
| Mốc hỗ trợ | 90 giây | Mời chuyển trực tiếp; không coi hết giờ là đã giải quyết |
| Output model | Tối đa 600 token/lượt | Chốt tương thích model khi kích hoạt |
| Context input | Hữu hạn, tính token theo model | Chốt con số trước gọi trả phí, không tự cắt facts an toàn |
| Concurrency | 1 lượt/tài khoản và phiên; tổng pilot 5 upstream | Đo lại trên hạ tầng thực |

Endpoint hỗ trợ trực tiếp có hạn mức chống spam riêng, không tiêu quota AI. Đạt quota chat không được chặn form báo lỗi. Giới hạn số phiên/ngày và ngân sách phải có trước bật trả phí; giá trị thuộc vận hành, không hardcode rải trong controller.

## 7. Model selection và cấu hình

Không tự đổi model, provider hoặc mua dịch vụ trong task UI/persistence. Chọn model bằng cùng bộ tình huống và ngân sách thử nghiệm; ghi model ID, prompt version, guide version, schema version. gpt-4.1-mini là default của code cũ, không phải quyết định model sản xuất.

Dùng fake provider cho test tự động; đợt đánh giá API thật riêng có người phụ trách/ngân sách. Không dùng benchmark tổng quát làm bằng chứng đạt nghiệp vụ phòng học.

## 8. Điều kiện kích hoạt agent

Đường bàn giao không cần AI đã hoạt động; hướng dẫn đã được duyệt; backend safety và version guard đã có; quota/deadline và fallback được kiểm thử; không có lỗi quyền nghiêm trọng. M3 có thể tích hợp với fake nhưng không mở cho giảng viên thực tế trước khi M4 và nghiệm thu liên quan đạt.

## 9. Thiết kế chi tiết liên quan

Đối chiếu [bảng quyết định nghiệp vụ](11_QUY_TAC_NGHIEP_VU.md), [quyền duyệt và context](12_MA_TRAN_PHAN_QUYEN.md), [nguồn dữ liệu](14_TU_DIEN_DU_LIEU.md) và [tình huống/eval](15_TINH_HUONG_VA_UAT.md). Các tình huống SC còn DRAFT không phải cẩm nang được phép phát cho người dùng.

## KB-01 · Truy xuất hướng dẫn

Kiểm tra lại KB-03 trong phòng có nhiều thiết bị. Chat ưu tiên tên máy cụ thể, đối chiếu cả ranh giới mã máy và hỗ trợ tiếng Việt không dấu. Nếu chưa có tên máy, chỉ liên kết hướng dẫn khi triệu chứng nêu một danh mục xác định và phòng có đúng một máy đang hoạt động thuộc danh mục đó. Tên trùng với tên danh mục chưa đủ để phân biệt hai máy. Số lượng bài đã duyệt không quyết định việc chọn máy. Không thay đổi thiết bị đã gắn trên phiếu.

Tra cứu chuẩn hóa tiếng Việt, so khớp từ trong tiêu đề và điều kiện sau khi lọc phạm vi. Bằng chứng thành công tại đúng thiết bị và phòng được ưu tiên. Chỉ dùng bài cùng danh mục và cơ sở cho thiết bị tương tự khi quản trị đã duyệt khả năng áp dụng chung.

Khi người dùng chọn Tìm bằng AI, máy chủ gửi triệu chứng đã lọc và tối đa 20 ứng viên có tiêu đề, điều kiện, mã và số lần thành công tại thiết bị. Bỏ qua cách đã thất bại hoặc không làm được trong hai giờ gần đây. Provider chỉ chọn ID trong tập này hoặc 0. Máy chủ kiểm tra lại trước khi hiển thị, bắt đầu và ghi kết quả. Không phát bước mới từ văn bản mô hình. Khi phòng đã được xác nhận và xác định được thiết bị, chat có thể dùng tiêu đề, điều kiện và phạm vi để dẫn đến bài đã duyệt. Nội dung bước trong Kho lấy nguyên văn từ phiên bản được duyệt.

KB-GEMINI-SEARCH-01 (24/12/2026): riêng Tìm bằng AI dùng Gemini với key và model cấu hình của chat theo yêu cầu người dùng; chỉ gửi triệu chứng và metadata ứng viên như trên. Gemini trả JSON ID, backend vẫn kiểm tra kiểu, tập ứng viên và trạng thái hiện hành; lỗi provider hoặc JSON không hợp lệ không được xem là kết quả. Kiểm thử fake và một lượt Gemini thật với dữ liệu mẫu; chưa nghiệm thu toàn bộ luồng web hay độ chính xác nhiều tình huống.

Khi biên tập, quản trị chủ động yêu cầu AI viết lại các bước, không tự gọi khi đóng phiếu. KB-GEMINI-REWRITE-01 (24/12/2026) dùng Gemini theo cấu hình tìm kiếm. Chỉ gửi các bước đã lưu. Không ghi đè các bước nếu phản hồi lỗi hoặc khác số lượng bước. Bộ lọc mẫu chỉ hỗ trợ phát hiện một số thông tin cá nhân và rủi ro. Cần kiểm tra thủ công trước khi gửi cho provider và trước khi xuất bản. Chưa đánh giá an toàn với model thật.

## KB-04 · So sánh hướng dẫn

Tính độ trùng từ của các bước bằng hai lần số từ chung chia cho tổng số từ phân biệt của hai bên. Cảnh báo từ 65% hoặc từ 35% nếu tiêu đề trùng từ ít nhất 60%. Các ngưỡng này phục vụ sàng lọc ban đầu, chưa được hiệu chỉnh trên tập dữ liệu thực. Không hiển thị chúng như xác suất đúng.

Chỉ khi thực hiện so sánh Gemini, backend gửi tiêu đề, điều kiện, bước, cách xác nhận của biểu mẫu và tối đa 8 bài đã duyệt có ID. Lọc theo cơ sở, danh mục và máy hoặc tương thích, bỏ các phiên bản cùng nguồn. Chặn mẫu riêng tư và rủi ro, không gửi ghi chú gốc hay hồ sơ người dùng. Quản trị cần kiểm tra dữ liệu trước khi gửi. Thực hiện bên ngoài transaction.

Chỉ nhận mảng matches gồm các ID số nguyên phân biệt có trong tập đã gửi. Không dùng văn bản do model sinh làm hướng dẫn. Gợi ý gắn với người duyệt và nội dung so sánh trong phiên tối đa 15 phút. Màn hình hiển thị tối đa 5 bài. Khi lỗi API hoặc dữ liệu sai, giữ nội dung biểu mẫu và cho đối chiếu thủ công. Tìm bằng AI có thể nhận thêm matched_title từ tiêu đề đã duyệt khớp truy vấn.

## KB-05 · Xét ngữ cảnh thao tác với cáp ngoài

Bộ lọc dùng chung cho Kho tri thức xét từng dòng. Chỉ bỏ qua từ “tháo” khi có mẫu cắm lại cáp mạng, LAN, Ethernet hoặc HDMI bên ngoài. Phân biệt “đầu dây” và “đấu dây” trước khi chuyển sang chữ không dấu. Không bỏ qua các rủi ro khác trong cùng câu. Trường hợp có dấu hiệu bên trong máy, tủ điện, nguồn hoặc linh kiện vẫn cần kiểm tra.

Riêng khi gửi yêu cầu viết lại, ghi chú liệt kê dây mạng, switch (kể cả “swith”) rồi “tháo ra cắm lại” được phép đi qua bộ lọc đầu vào. Thao tác trực tiếp tháo switch vẫn bị chặn. Không yêu cầu model đoán bộ phận được tháo. Phản hồi AI, đối chiếu và xuất bản vẫn cần xác định rõ thao tác. Kết quả vi phạm giữ nguyên bước cũ. Thông báo nêu cụm từ rủi ro theo danh sách nhận diện, không trích toàn bộ nội dung. Bộ lọc theo mẫu có thể bỏ sót hoặc hiểu nhầm ngữ cảnh. Người duyệt vẫn cần xác minh với KTV trước khi chia sẻ.

## KB-AI-06 · Điều kiện gợi ý và kết quả mô hình

Chat cần xác định cả thiết bị và triệu chứng, kể cả ở phòng chỉ đăng ký một máy. Khi nhận diện câu phủ nhận hoặc chưa rõ máy, không gắn hướng dẫn. Chat và Tìm bằng AI cùng loại các cách vừa failed hoặc skip trong hai giờ trên đúng máy của người dùng, kể cả phiên bản tương đương. Kiểm tra lại máy, quyền sử dụng bài và lượt thử khi nhận phản hồi. Tra cứu thủ công vẫn cho xem các bài được phép.

Chat bỏ phản hồi nếu nhà cung cấp báo từ chối, bị chặn hoặc chưa hoàn tất. Các thao tác Gemini trong Kho cũng loại kết quả bị chặn hoặc chưa hoàn tất. Backend giữ phân biệt mảng JSON với đối tượng chứa khóa số. Khi viết lại, người duyệt vẫn phải kiểm tra ý nghĩa và thứ tự bước. Bộ lọc phân biệt một số mô tả tín hiệu, mạng hoặc hình ảnh “chập chờn” với dấu hiệu chập điện và vẫn xét các cảnh báo khác trong câu.

Khi viết lại, backend đối chiếu các con số và nhãn phổ biến như Source, Power, HDMI và VGA theo từng dòng, không phân biệt chữ hoa và chữ thường. Danh sách nhãn trong GuideReview có giới hạn. Trợ lý chỉ soạn nháp, bộ lọc câu trả lời xử lý thêm một số cách nói nhận gửi phiếu thay người dùng.

## KB-AI-08 · Giữ ngữ cảnh và kiểm tra nội dung

Khi người dùng xác nhận phòng, Chat chỉ lấy triệu chứng từ lời báo ngay trước đó nếu cùng mã phòng đang chờ xác nhận. Loại phần nhắc chung của nút Hỏi trợ lý AI khi xếp hạng. Tin nhắn đã lưu giữ nguyên. Một yêu cầu Tìm bằng AI mới xóa dấu đề xuất trước đó, kể cả khi nhà cung cấp không trả được kết quả.

Không gợi ý một số câu chuyển sang phiếu, mở biểu mẫu hoặc xác nhận gửi làm bước khắc phục. Khi viết lại, kiểm tra thứ tự bật và tắt cùng một số từ phủ định trước thao tác trên từng dòng. Các mẫu không bảo đảm phát hiện mọi thay đổi ý nghĩa. Người duyệt vẫn phải đối chiếu bản gốc, đặc biệt khi câu dài hoặc nhiều hành động.

## KB-AI-07 · Xác nhận bước từ Chat và Voice

Phụ đề Voice do trình duyệt gửi lên chỉ là dữ liệu chờ xác minh. Chủ phiên chọn một dòng trợ lý từ các lượt đã lưu. Khi ghi nguồn, backend đọc lại nội dung theo mã tin và vị trí dòng, lọc câu hỏi, một số câu xã giao, mẫu riêng tư và rủi ro. Đổi phòng, sửa ngữ cảnh hoặc bắt đầu sự cố mới loại các bước trước đó. Tạo nguồn không gọi AI, không sao chép toàn bộ hội thoại và không xuất bản. Bộ lọc theo mẫu có thể bỏ sót thông tin riêng hoặc thao tác không phù hợp. Chủ phiên và người duyệt cần kiểm tra lại dòng đã chọn.
