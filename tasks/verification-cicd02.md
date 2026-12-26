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

Chuẩn bị cPanel private: RED 3 ca thiếu prepare-cpanel.php; GREEN local 2 ca từ chối checksum sai/không ghi đè thư mục có sẵn, 1 ca Linux symlink skip Windows. Bộ cài ghim checksum worker/activation của ff3fe06, chỉ tạo paused/config/bin/shared refs, tự kiểm tra worker paused ở CLI, không đọc env hay chạy DB/cron. Chờ Ubuntu chạy ca chuẩn bị thành công và kiểm tra file rights.

- RED worker: 7 ca fail do chưa có cpanel-pull.php. GREEN đầu 7 ca / 16 assertions; bổ sung chống build cũ và metadata sai: 9 ca / 19 assertions.
- RED publisher: module chưa tồn tại, test import thất bại. GREEN 5 Python cases: asset đầy đủ trước publish, upload lỗi không publish, sai identity không gọi GitHub, SHA giống nhưng run khác không được xác nhận, đúng run + health thì đạt. API/HTTP đều giả.
- `php artisan test --compact`: **412 passed / 4876 assertions**, 46.30s. Bao gồm 403 test baseline workspace và 9 test worker mới; không sử dụng MySQL production.
- `python -m unittest discover -s tests/deploy -p 'test_*.py' -v`: 14 test, **8 passed / 6 skip** trên Windows (symlink và activation Linux). GitHub Ubuntu sẽ chạy đủ; chưa dùng các skip này làm bằng chứng đã chạy.
- Actionlint 1.7.12, PHP lint doctor, Bash syntax: đạt. Không sửa expectation nghiệp vụ. Full suite chạy sau khi worker đã sửa tương thích PHP 8.2 standalone (không dựa array_any từ polyfill của Laravel).

## GitHub / hosting

Người dùng gửi root rewrite thật: canonical helpdesk.io.vn HTTPS, deny dotfile/ACME exceptions, static map public và fallback public/index.php; PHP handler ea-php83. public/vendor/swagger-ui có trong Git nên được build đầy đủ. vendor 92M, public 3.4M; chưa coi đây là bằng chứng quota đủ cho release/backup. public/error_log có trên host, không đọc nội dung; thêm guard đóng gói bỏ error_log/*.log (RED local do file lọt vào archive, GREEN sau khi sửa).

Lỗi quyền runtime đã GREEN trên run [51906446431](https://github.com/lehoangmiucon/A4---Nhom3/actions/runs/51906446431) cho fda1f5d sau RED run 51906097050. Bổ sung runtime health /up/deployment: RED 3 test 404; GREEN 3 test/7 assertions, app chưa đóng gói phải 503, chỉ trả revision/release của public_path thực chạy và no-store. Publisher/activation đổi sang PHP health thay static JSON, chờ realpath cache và kiểm tra run. Bổ sung giả lập PHP cũ dù static mới phải thất bại.

Chuẩn bị first activation phù hợp root cPanel: tham số public path trusted từ config, giữ root rewrite/env/storage, chỉ sau backup/migration mới giữ public cũ trong private backups và nối public sang current/public. Thêm test Linux giữ legacy.css và evidence, không thay expectation cũ. Chưa thực hiện rename/link nào trên hosting.

Ảnh cPanel Domains sau doctor xác nhận `helpdesk.io.vn` là Main Domain, Document Root `/public_html` (tức /home/mnqemhxm/public_html). Doctor unknown không có nghĩa website chưa cấu hình; giữ nguyên đường dẫn tên miền, chưa đổi symlink hoặc thư mục nào. Cần xem rewrite public trước khi nối release.

Rà soát quyền static: bổ sung test Linux cho public/index.php/parent dirs và .env. RED thật trên [run 51906097050](https://github.com/lehoangmiucon/A4---Nhom3/actions/runs/51906097050), cả PHP 8.2/8.3 fail đúng assertion `288 != 292` (file có read owner/group nhưng thiếu read other) do umask 027 khi giải nén code. Triển khai tối thiểu: chỉ runtime code mới tạo dùng 755/umask022 trong subshell; giữ umask027 cho phần private và không chmod env/storage. Không đổi assertion, dữ liệu hoặc private permissions. Chờ GREEN runner cho bản sửa.

Doctor do người dùng chạy trong Terminal đã đạt checksum và gửi kết quả thật: PHP 8.3.38, PHP_BINARY=/opt/alt/php83/usr/bin/php, HOME=/home/mnqemhxm, proc_open=yes, curl/json/Phar/pdo_mysql/gd/mbstring/fileinfo/openssl=true, GitHub HTTPS=200. artisan/.env/storage trong public_html, không có index.php ở root, có public/index.php và public/storage -> storage/app/public. document_root=unknown, nên chưa chốt cách nối website vào release. free_disk_bytes là dung lượng filesystem, không coi đó là quota còn trống của tài khoản hosting. Chưa sửa website/database/cron theo xác nhận doctor.

GitHub run [51905030091](https://github.com/lehoangmiucon/A4---Nhom3/actions/runs/51905030091), commit `3db72e68572c190c4005e3426d40a2fa42d18216`: success. PHP 8.2 job 160477048496, PHP 8.3 job 160477048783 và production build 160477257852 đều success; Publish build and confirm cPanel deployment skipped đúng điều kiện PR. Đây là test/build thật trên runner, không phải publication hoặc deploy hosting.

Doctor đã đối chiếu nội dung public qua GitHub Contents API với blob Git của commit trên. SHA-256 `1b227b4d73bb3cf79cee14da06382a9c47048b5d0d179e1b3eea8a1f64b5fc5b`. raw.githubusercontent.com bị reset kết nối trên máy local, nên lệnh hướng dẫn dùng API Contents với Accept raw+json, vẫn xác thực TLS và SHA-256, không tắt kiểm tra chứng chỉ. Script chưa được chạy trên hosting ở mốc này.

Nhánh main remote vẫn 2e968ea khi fetch đầu task. Workspace chính giữ các thay đổi nghiệp vụ chưa commit. Cập nhật CI/CD được đưa riêng vào worktree/PR #1; không tự merge main hoặc bật DEPLOY_ENABLED. Biến này đã là false ở task trước.

Chưa có kết quả GitHub runner cho revision CICD-02 ở mốc ghi local này. Chưa publish build thật, chưa cài script/config/cron hosting, chưa có doctor output, chưa chuyển documentroot/current/shared, chưa backup/migrate/restore database production. Không đánh dấu DEPLOYED/RELEASED. Cần kiểm tra hosting qua Terminal trước khi cung cấp lệnh cài đặt/activate đúng layout.

## Giới hạn đã ghi rõ

Build + vendor sẽ là public prerelease trong repository công khai; allowlist loại env/uploads/DB/cache. Nếu chuyển repo private phải thiết kế quyền đọc khác trước. Public GitHub API tính giới hạn theo IP chung hosting; Cron gợi ý 5 phút nếu gói cho phép. Nếu rate limited/HTTPS lỗi, dừng trước activation, không dùng PAT ghi trên server làm đường tắt.

Không tự retry cùng migration lỗi, không rollback database tự động; giữ maintenance từ khi migration bắt đầu nếu lỗi. Chưa tự dọn release/SQL backup, chưa có cam kết dung lượng/zero downtime hoặc restore drill. Scheduler nghiệp vụ và queue process manager là cấu hình riêng.
