# CICD-02 · cPanel Cron kéo build qua HTTPS

Ngày 26/12/2026, LANIT phản hồi không có SSH từ bên ngoài, chỉ dùng Terminal cPanel. Bản SSH của CICD-01 không phù hợp hosting này. Repository đang công khai; chọn GitHub prerelease + Cron HTTPS, không cần SSH ngoài hoặc chuyển thêm FTP credential.

## CURRENT_CODE

- Workflow test PHP 8.2/8.3, JS và production artifact. Build thêm commit/run/attempt vào public/deployment.json. Chỉ main + DEPLOY_ENABLED=true mới tạo build prerelease bằng GITHUB_TOKEN với contents:write riêng job.
- Publisher tạo draft, upload đủ archive + manifest rồi mới publish. GitHub chờ đúng revision/release trên website và /up, không coi publish là deploy thành công. Không thực sự gọi publish GitHub API trong local test.
- Worker cPanel PHP standalone, CLI-only, root private + marker và PAUSED, HTTPS TLS, giới hạn kích thước, checksum/archive/revision/run validation, khóa Cron, state journal và chống chạy lại bản cũ/thất bại. Không nhận lệnh/đường dẫn từ manifest, không tạo HTTP endpoint exec.
- Tái sử dụng activation Bash chạy trong hosting, backup MySQL trước migrate, giữ env/storage/APP_KEY và fail closed sau khi migration bắt đầu. Doctor chỉ đọc tình trạng PHP/path/documentroot/outbound HTTPS để chốt layout, chưa cài đặt hosting.
- Đã bỏ transport SSH/test transport cũ khỏi phương án hiện tại. Secret SSH tạo ở task trước không dùng trong workflow mới, chưa xóa/revoke secret hoặc khóa server. Không dùng lại password FTP lộ trong ảnh.
- [Runbook](../docs/ci-cd.md), source trạng thái duy nhất [todo](todo.md).

## RED và kiểm chứng local

- RED worker: 7 ca fail do chưa có cpanel-pull.php. GREEN đầu 7 ca / 16 assertions; bổ sung chống build cũ và metadata sai: 9 ca / 19 assertions.
- RED publisher: module chưa tồn tại, test import thất bại. GREEN 5 Python cases: asset đầy đủ trước publish, upload lỗi không publish, sai identity không gọi GitHub, SHA giống nhưng run khác không được xác nhận, đúng run + health thì đạt. API/HTTP đều giả.
- `php artisan test --compact`: **412 passed / 4876 assertions**, 46.30s. Bao gồm 403 test baseline workspace và 9 test worker mới; không sử dụng MySQL production.
- `python -m unittest discover -s tests/deploy -p 'test_*.py' -v`: 14 test, **8 passed / 6 skip** trên Windows (symlink và activation Linux). GitHub Ubuntu sẽ chạy đủ; chưa dùng các skip này làm bằng chứng đã chạy.
- Actionlint 1.7.12, PHP lint doctor, Bash syntax: đạt. Không sửa expectation nghiệp vụ. Full suite chạy sau khi worker đã sửa tương thích PHP 8.2 standalone (không dựa array_any từ polyfill của Laravel).

## GitHub / hosting

Nhánh main remote vẫn 2e968ea khi fetch đầu task. Workspace chính giữ các thay đổi nghiệp vụ chưa commit. Cập nhật CI/CD được đưa riêng vào worktree/PR #1; không tự merge main hoặc bật DEPLOY_ENABLED. Biến này đã là false ở task trước.

Chưa có kết quả GitHub runner cho revision CICD-02 ở mốc ghi local này. Chưa publish build thật, chưa cài script/config/cron hosting, chưa có doctor output, chưa chuyển documentroot/current/shared, chưa backup/migrate/restore database production. Không đánh dấu DEPLOYED/RELEASED. Cần kiểm tra hosting qua Terminal trước khi cung cấp lệnh cài đặt/activate đúng layout.

## Giới hạn đã ghi rõ

Build + vendor sẽ là public prerelease trong repository công khai; allowlist loại env/uploads/DB/cache. Nếu chuyển repo private phải thiết kế quyền đọc khác trước. Public GitHub API tính giới hạn theo IP chung hosting; Cron gợi ý 5 phút nếu gói cho phép. Nếu rate limited/HTTPS lỗi, dừng trước activation, không dùng PAT ghi trên server làm đường tắt.

Không tự retry cùng migration lỗi, không rollback database tự động; giữ maintenance từ khi migration bắt đầu nếu lỗi. Chưa tự dọn release/SQL backup, chưa có cam kết dung lượng/zero downtime hoặc restore drill. Scheduler nghiệp vụ và queue process manager là cấu hình riêng.
