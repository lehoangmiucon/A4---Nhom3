# CICD-01 · GitHub Actions cho Helpdesk

Ngày 25/12/2026, người dùng yêu cầu thiết lập CI/CD: cập nhật main tự triển khai web/API lên hosting. [Runbook và cấu hình](../docs/ci-cd.md).

## CURRENT_CODE

Workflow PR/push main có test PHP/JS/deploy safety, artifact production và deploy SSH được khóa bằng DEPLOY_ENABLED. Transport xác thực host key và tham số, không in private key, không dùng mật khẩu FTP trong ảnh. Build theo allowlist loại env, dữ liệu, SQL và cache; metadata SHA giúp kiểm tra đúng release.

Deploy yêu cầu layout releases/current/shared bên ngoài document root. Script kiểm tra production/PDO, maintenance, backup private trước migration, đổi release và kiểm tra HTTP/revision. Lỗi trước migration mở lại bản cũ; lỗi từ migration trở đi giữ maintenance cho người vận hành kiểm tra schema. Không rollback database hoặc xóa release/backup tự động.

Không đổi nghiệp vụ AI/phiếu/quyền, không migrate local/live, không dùng SQL thật để test triển khai. Hosting SSH và layout hiện tại chưa được người dùng xác nhận; FTP trong ảnh không đủ để suy ra đường dẫn SSH hoặc quyền chạy Artisan.

## RED / GREEN local

- RED đóng gói: test runtime không có build-release.py, thất bại do chưa có công cụ đóng gói. Các ca âm ban đầu có thể pass vì script chưa tồn tại nên không tính riêng là bằng chứng hành vi; đã chạy lại sau triển khai.
- `python -m unittest discover -s tests/deploy -p 'test_*.py' -v`: 12 ca, **6 đạt / 6 skip** trên Windows. Đạt các ca artifact an toàn, thiếu vendor, vendor dev, thiếu/cấu hình SSH không hợp lệ. Skip 1 ca symlink và 5 tình huống remote Linux (thành công, preflight, backup, migration, HTTP lỗi), đã đưa vào job CI Ubuntu. Fake PHP/MySQL/HTTP, không kết nối production.
- `php artisan test --compact`: **403 passed / 4857 assertions**, 28.15s; SQLite :memory: và fake provider theo TestCase.
- `node --test tests/js/*.test.mjs`: **69 passed**, 0 failed.
- `php -l` hai helper PHP, `bash -n scripts/deploy/remote.sh` qua Git Bash: đạt.
- `composer validate --no-check-publish`: valid. Môi trường Composer local hiện cảnh báo TLS disabled và Git dubious ownership; không thay cấu hình Composer/Git global và không cài package từ mạng qua cấu hình này. GitHub dùng runner sạch và Composer mặc định.
- actionlint **1.7.12** từ release chính thức, kiểm tra SHA-256 theo checksum trước khi chạy: workflow đạt (`-shellcheck='' -pyflakes=''`, chưa chạy ShellCheck/Pyflakes local).
- `git diff --check`: đạt; cảnh báo README CRLF sẽ đổi LF theo .gitattributes, không có lỗi whitespace.

## Truy cập GitHub

Git Credential Manager hiện có xác thực; `git push --dry-run origin HEAD:refs/heads/codex/helpdesk-ci-cd` thành công (không tạo branch trong dry-run). Có thể chuẩn bị branch CI/CD riêng từ main, không add/reset các thay đổi nghiệp vụ chưa commit của người dùng.

## DEPLOYED / giới hạn

Chưa cấu hình SSH/secret/marker/layout production, chưa upload code lên hosting, chưa backup/migrate/restore database production, chưa chạy provider thật. DEPLOY_ENABLED chưa được bật bởi task này. Không đánh dấu RELEASED hoặc khẳng định tự deploy đã hoạt động trước khi có bằng chứng runner và hosting thực tế.
