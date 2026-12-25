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

Git Credential Manager hiện có xác thực; dry-run thành công. Đã tạo worktree riêng từ main `2e968ea` tại storage/app/private/cicd-worktree, commit riêng 16 file CI/CD và push nhánh `codex/helpdesk-ci-cd`. [Draft PR #1](https://github.com/lehoangmiucon/A4---Nhom3/pull/1), không merge main. Workspace chính vẫn ở main `2e968ea`, các thay đổi nghiệp vụ trước đó giữ nguyên.

GitHub API xác nhận credential có push=true nhưng admin=false, maintain=false. Không cấu hình environment/secret/variable production. Truy vấn environment production và DEPLOY_ENABLED trả 404; không coi 404 là bằng chứng chắc chắn chúng không tồn tại khi quyền hạn chế. Đọc log Actions qua kết nối xác thực, loại bỏ Authorization khi chuyển hướng tải log; không in credential.

## GREEN trên GitHub Ubuntu

[Run 51727333199](https://github.com/lehoangmiucon/A4---Nhom3/actions/runs/51727333199), commit `71a2640aaedd907f11a27212a1f9b7bde466f46b`:

- Job PHP and JavaScript tests: success. **381 PHP tests / 4678 assertions**, **69 JS tests**, **12 deploy safety tests đạt**, không skip. Job test ID 159907962967.
- Job Build production release: success, job ID 159908224218. Cài vendor production và tạo helpdesk.tar.gz thật từ checkout sạch của PR; PR không upload artifact hoặc deploy.
- Job Deploy production over SSH: skipped đúng điều kiện (PR và chưa bật production).
- Run đầu compact PHP báo 381 warnings dù exit 0; thêm `.env` từ `.env.example` vào runner và bật `--display-warnings --fail-on-warning`. Lần trên đạt 381 passed sạch warning PHP, không sửa expectation hoặc nghiệp vụ. Action setup-node vẫn có cảnh báo deprecation của dependency nội bộ, không phải test PHP.
- Các ca Linux trước đó skip local đã thực sự chạy: giữ shared env/ảnh, backup trước migrate, preflight lỗi chưa maintenance, backup lỗi không migrate và mở lại bản cũ, migration/HTTP lỗi giữ maintenance + backup. PHP/MySQL/HTTP trong các ca này là fake; không gọi server thật.
- Số PHP test trên PR là baseline main + CI, khác workspace 403 vì các thay đổi tài khoản/kho tri thức/retention chưa commit từ task trước không đưa vào nhánh CI/CD. Không suy rằng các thay đổi đó đã được push.
- Hai helper PHP còn được gọi ở môi trường local để xác minh từ chối production task trước thao tác database; không tạo SQL mới.

## DEPLOYED / giới hạn

Cập nhật sau ảnh Terminal cPanel: người dùng xác nhận PHP CLI 8.3.38, đường dẫn php/dump/flock/tar/curl/git và `artisan` trong `$HOME/public_html`. Bổ sung matrix PHP 8.2/8.3; concurrency group có phiên bản PHP để hai job không hủy nhau. Cần runner mới xác minh PHP 8.3. Đã có shell web cPanel nhưng chưa xác nhận SSH ngoài, document root hay triển khai layout releases/shared; không dùng public_html làm DEPLOY_ROOT.

Chưa cấu hình SSH/secret/marker/layout production, chưa upload code lên hosting, chưa backup/migrate/restore database production, chưa chạy provider thật. DEPLOY_ENABLED chưa được bật bởi task này. CI và build đã có bằng chứng GitHub; chưa khẳng định tự deploy server hoạt động và chưa RELEASED cho đến khi cấu hình/kiểm chứng hosting thực tế.
