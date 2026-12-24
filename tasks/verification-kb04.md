# KB-04 · Kiểm chứng tích lũy kinh nghiệm sửa chữa

Ngày 24/12/2026. DONE_CODE trên workspace tri-nguyen, nền e91af34 với thay đổi chuyển viết lại sang Gemini đã có trong workspace. Chưa xác nhận triển khai.

## Kiểm thử hành vi

- RED với `php -d extension=gd vendor/bin/phpunit --filter KnowledgeTest --do-not-cache-result`. Ban đầu 6/25 test lỗi đúng các điểm cần sửa gồm liên kết còn trỏ bản cũ, ca không được trả về, thêm dấu chấm thành bài mới, thiếu đối chiếu, chấp nhận ID sai và chưa có route Gemini. Các lượt bổ sung tái hiện thiếu lịch sử, gộp sai nội dung, sai thống kê khi đổi phiên bản và thiếu yêu cầu xác nhận khi biểu mẫu vừa thay đổi.
- GREEN cùng lệnh trên với 32 test, 512 assertions. Bao gồm 13 bài kiểm tra bổ sung trong `tests/Feature/KnowledgeAccumulation.php`. SQLite :memory:, không gửi thông báo thật. Các phản hồi Gemini dùng HTTP fake, gồm trường hợp sai ID và HTTP 503.
- `php -d extension=gd vendor/bin/phpunit --do-not-cache-result` đạt 394 test, 4.844 assertions. Đã sửa lỗi tăng từ 3 lên 4 truy vấn liên quan knowledge_guides ở trang phòng bằng cách tổng hợp nguồn gộp và lượt thử trong một truy vấn, giữ nguyên giới hạn kiểm thử.
- `node tests/browser/knowledge-smoke.mjs` đạt ở 1440 và 390 px với Blade từ các tài khoản và dữ liệu giả. Chrome headless dùng hồ sơ tạm ngoài sandbox do GPU bị chặn. Đã tái hiện và sửa lỗi thông báo validation của nhóm radio còn giữ sau khi đã chọn. Kiểm tra nội dung so sánh, chọn gộp, chọn riêng, nút gửi Gemini, không tràn ngang. POST xử lý server được kiểm tra bằng PHPUnit.
- `php -l` với các file PHP thay đổi trong app, routes, tests, `node --check` với hai file JS/MJS và `git diff --check` đạt.

## Giới hạn và nghiệm thu tiếp theo

Không đổi schema, không chạy migration lên database đang dùng, không sửa hàng loạt dữ liệu cũ. Kiểm soát liên kết áp dụng cho các thao tác kể từ khi chạy bản mới. Các liên kết hỏng có sẵn ở môi trường khác cần rà soát theo từng nguồn trước khi gộp lại. Gợi ý Gemini giới hạn ở tối đa 8 ứng viên. Các ngưỡng so trùng cần được đánh giá bằng tập ca thực tế. Chưa thử Gemini thật, MySQL đồng thời hoặc UAT trong đợt này. Không suy ra kết quả production từ SQLite.

Khi nghiệm thu, thử hai quản trị cùng duyệt ca giống nhau, thay phiên bản trong lúc trang duyệt cũ đang mở, đổi phạm vi từ chung sang riêng, rút bài và tách ca. Đối chiếu số liệu theo máy và từng phiên bản. Đo thời gian đối chiếu ở danh mục nhiều bài tương thích và đánh giá các trường hợp khác cổng, thông số hoặc điều kiện dù chung triệu chứng.
