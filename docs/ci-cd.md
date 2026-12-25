# CI/CD Helpdesk

Phạm vi CICD-01: Laravel web và API trên nhánh `main`. Flutter vẫn build/phát hành riêng; cập nhật backend không tự cài APK lên điện thoại.

## Trạng thái

CURRENT_CODE: `.github/workflows/helpdesk.yml` có ba job `test` → `build` → `deploy`. PR vào main kiểm thử và thử đóng gói production, không upload artifact hoặc deploy. Push/merge main kiểm thử rồi lưu artifact production. Job deploy chỉ chạy khi repository variable `DEPLOY_ENABLED` bằng chuỗi `true` và có cấu hình hosting SSH trong environment `production`.

GitHub: đã push nhánh `codex/helpdesk-ci-cd` và tạo [draft PR #1](https://github.com/lehoangmiucon/A4---Nhom3/pull/1); kiểm thử và đóng gói trên Ubuntu đạt, chưa merge main. DEPLOYED: chưa triển khai server. Chưa biết hosting có SSH/Terminal, đường dẫn Laravel/document root hay tài khoản triển khai. Thông tin FTP trong ảnh không chứng minh có SSH. Nếu hosting chỉ có FTP/FTPS, cần chọn phương án khác sau khi xác nhận khả năng chạy Artisan/cron; workflow SSH hiện tại không thể dùng tài khoản FTP thay thế.

## Công việc tự động

1. Ubuntu 24.04, ma trận PHP 8.2/8.3 và Node 22; Composer cài đúng lock file. Chạy `php artisan test --compact --display-warnings --fail-on-warning`, `node --test tests/js/*.test.mjs`, kiểm thử đóng gói và cấu hình triển khai. TestCase hiện có khóa SQLite `:memory:` và ngăn HTTP ngoài fake; CI không nhận credential production. Artifact build trên PHP 8.2 để giữ mức yêu cầu tối thiểu của dự án.
2. Job build cài dependency `--no-dev --no-scripts --optimize-autoloader` rồi tạo `helpdesk.tar.gz`. Không chạy key:generate hoặc migrate trên database thật trong job build.
3. Chỉ đóng gói runtime theo danh sách cho phép: app/config/lang/public/resources/routes/vendor, migration/factory/seeder PHP, artisan/composer/bootstrap và helper PHP triển khai. Không đóng gói `.env*`, storage, database dump/SQLite, tài liệu, test, Git, cache máy hoặc thư mục upload phổ biến. Upload phải nằm trong `storage/app` theo cấu hình dự án, không lưu lẫn vào mã giao diện public. File symlink không thuộc thư mục dữ liệu bị từ chối.
4. SSH kiểm tra host key đã xác minh, tải artifact và script vào thư mục private, xác thực SHA-256, tạo release riêng, nối `.env`/storage dùng chung, kiểm tra production/PDO, tạo package/config/view cache.
5. Bật maintenance, sao lưu MySQL/MariaDB vào thư mục private, chạy `migrate --force`, đổi symlink `current`, báo queue restart, mở website. `/up` phải thành công và `/deployment.json` phải trả đúng SHA commit. Không gọi provider AI/mic/gửi tin thật để smoke.

Tự deploy dùng credential phía server để chạy migration và tạo backup production: chỉ bật sau khi nhóm đã review quyền SSH và migration. Các action ngoài đã khóa bằng SHA; Dependabot đề xuất cập nhật hàng tuần.

## Chuẩn bị hosting SSH một lần

Cần Linux hosting có Bash, PHP CLI >= 8.2 cùng extensions Laravel (gồm pdo_mysql và gd), tar, sha256sum, curl, flock, ln/mv hỗ trợ đổi symlink. Cần mysqldump hoặc mariadb-dump, proc_open của PHP, quyền tạo file/symlink và quyền backup/migrate database. Tài khoản FTP dạng email không nhất thiết là tài khoản SSH. Không cần Composer/Git trên server vì vendor được build ở CI.

Tạo thư mục ứng dụng riêng **ngoài document root**, ví dụ (đây là đường dẫn minh họa, không dùng nguyên tên ACCOUNT):

```text
/home/ACCOUNT/helpdesk-deploy/
  .helpdesk-deploy-root
  shared/
    .env                    # .env production hiện có, quyền 600
    storage/                # toàn bộ ảnh, private evidence, logs, sessions, keys hiện có
  releases/
  incoming/
  backups/                  # SQL private, quyền 700; file 600
  current -> releases/<release-id>
```

Tên miền phải trỏ vào `/home/ACCOUNT/helpdesk-deploy/current/public`. PHP/web user và SSH user phải có quyền đọc runtime và ghi đúng shared/storage, bootstrap/cache; không chmod 777. Bảo đảm cron và process manager dùng đường dẫn current, không ghim đường dẫn release cũ.

Với website đang chạy ở public_html: backup cả database và storage, lên kế hoạch chuyển document root/nhập storage vào shared trong cửa sổ bảo trì. Không lấy thư mục FTP `/` trong ảnh làm DEPLOY_ROOT; đó có thể là đường dẫn ảo. Chưa có script tự di chuyển/xóa hosting hiện tại vì chưa xác định layout. Cần xác nhận với quản trị hosting trước lần chuyển đầu để không bỏ sót ảnh mới tải lên hoặc cấu hình index.php tùy biến.

Giữ APP_KEY và credential production hiện có; đặt APP_ENV=production, APP_DEBUG=false, APP_URL bằng URL HTTPS thật. Dùng storage private cho chứng chỉ/service-account, không đặt trong một release hoặc public. SQL backup thuộc toàn bộ database ứng dụng, bảng hiện tại và trigger mặc định của dump client; stored routines/events hay dữ liệu ngoài database cần cơ chế backup riêng nếu nhóm có sử dụng.

Thêm public key deploy vào authorized_keys của user chuyên triển khai. Private key chỉ lưu GitHub Secrets. Lấy SSH host key/fingerprint từ bảng điều khiển hoặc nhà cung cấp để xác minh trước khi tạo known_hosts. Không tắt StrictHostKeyChecking, không tự tin host key chỉ từ ssh-keyscan chưa đối chiếu.

## Cấu hình trên GitHub

Trong repository → Settings → Environments → tạo `production`. Thêm environment secrets:

Credential GitHub hiện dùng trong task có quyền push nhưng không có quyền admin/maintain của repository; phần tạo/quản lý environment cần chủ repo hoặc người quản trị thực hiện. Không coi việc push nhánh thành công là đã có quyền cấu hình production.

| Secret | Giá trị |
| --- | --- |
| DEPLOY_HOST | Host/IP SSH do hosting cấp |
| DEPLOY_USER | Username SSH, không tự lấy username FTP |
| DEPLOY_SSH_KEY | Private key deploy (không passphrase cho job không tương tác) |
| DEPLOY_KNOWN_HOSTS | Dòng known_hosts với host key đã xác minh; port khác 22 dùng `[host]:port` |

Thêm environment variables trong `production`:

| Variable | Giá trị |
| --- | --- |
| DEPLOY_ROOT | Đường dẫn tuyệt đối đến thư mục có marker/shared/releases ở trên |
| DEPLOY_URL | URL gốc ứng dụng HTTPS, ví dụ `https://helpdesk.io.vn` |
| DEPLOY_PORT | Port SSH, mặc định 22 |
| DEPLOY_PHP | `php` hoặc đường dẫn PHP 8.2+ đúng của hosting |
| DEPLOY_MYSQLDUMP | `mysqldump`, `mariadb-dump` hoặc đường dẫn tuyệt đối |

Sau khi hoàn tất chuẩn bị/staging, tại Settings → Secrets and variables → Actions → **Variables cấp repository**, thêm `DEPLOY_ENABLED=true`. Biến này cần ở cấp repository vì điều kiện job được đánh giá trước khi lấy environment variables. Để trống/false thì CI và artifact vẫn chạy, production không thay đổi.

Environment có thể giới hạn deployment branch chỉ main. Nếu muốn hoàn toàn tự động sau merge, không bật required reviewer cho environment; thay vào đó bảo vệ main bằng PR/review và require status checks `PHP 8.2 and JavaScript tests`, `PHP 8.3 and JavaScript tests` và `Build production release` trước khi merge. Nhóm tự quyết định người được duyệt main.

### Kết quả kiểm tra cPanel do người dùng cung cấp

Terminal đã mở được; PHP CLI 8.3.38 tại `/usr/local/bin/php`. Có `/bin/mysqldump`, `/bin/mariadb-dump`, `/bin/flock`, `/bin/tar`, `/bin/curl` và Git của cPanel. Tìm thấy `artisan` trực tiếp trong `$HOME/public_html`; `public_html` hiện là thư mục thật. Chưa xác nhận document root tên miền, đường dẫn web index/storage, quyền SSH từ GitHub, fingerprint/port SSH, extensions PHP hoặc quyền proc_open.

Không đặt DEPLOY_ROOT thành public_html: đây đang là website thật và không phải layout releases/shared/current mà script yêu cầu. Cần xác nhận document root trước khi chọn cách nối website vào release; không tự đổi document root/di chuyển storage từ một ảnh Terminal. Thông tin Terminal không chứng minh kết nối SSH ngoài hosting đã được cho phép.

## Lần chạy đầu và những lần sau

Đưa các file CI/CD vào GitHub cùng các thay đổi nghiệp vụ mà nhóm muốn phát hành, giữ nguyên các thay đổi local khác. Chỉ file đã commit/push mới chạy trên GitHub; artifact không lấy từ máy XAMPP. Hiện có nhiều thay đổi local chưa commit từ các task trước, nên không tự add tất cả hoặc push main để thử.

Khi workflow có trên main, có thể chạy Actions → Helpdesk CI/CD → Run workflow trên main. Xem ba job và SHA trong `/deployment.json`; kiểm tra đăng nhập, phân quyền, đọc ảnh, tạo phiếu trên staging theo kế hoạch. Lần đầu cần người vận hành kiểm tra log server/migration và đường dẫn ảnh, không chỉ xem test xanh.

Sau khi đã bật: merge/push main sẽ tự chạy test → artifact → deploy. Hai deploy không chạy đồng thời; script còn khóa flock trên server. Nếu có build cũ, workflow kiểm tra SHA main trước bước upload; không nên rerun workflow commit cũ để rollback.

## Lỗi và phục hồi

- Thiếu cấu hình/host key/marker hoặc preflight không đạt: dừng, chưa migration hoặc đổi current.
- Backup thất bại: dừng trước migration, mở lại bản cũ nếu chính job vừa bật maintenance. Không nhận backup rỗng/không hoàn chỉnh; credential dump chỉ ở file tạm private và được dọn.
- Từ lúc migration bắt đầu: nếu lỗi, giữ maintenance, bản code cũ và backup; người vận hành kiểm tra schema trước khi phục hồi. MySQL DDL có thể đã chạy một phần. Không tự rollback database, không migrate:fresh.
- `/up` hoặc SHA không đúng: job thất bại và đưa website về maintenance để kiểm tra. Đây không phải cơ chế bảo đảm không downtime.
- `previous-release` ghi đường dẫn bản trước sau khi đổi current. Chỉ đổi lại symlink khi đã xác nhận code cũ tương thích schema mới; SQL restore là tác vụ riêng có kế hoạch, không tự làm từ GitHub.

Các release, archive và backup được giữ lại trên hosting để phục hồi, chưa có job tự xóa; người vận hành cần chính sách dung lượng/retention cho backup riêng. Artifact trên GitHub giữ 7 ngày. Không xem backup deploy là chính sách lưu ảnh 180 ngày hoặc cam kết đã diễn tập restore.

Queue restart chỉ phát tín hiệu cho worker đã được process manager quản lý; workflow không cài Supervisor. Cron scheduler cần cấu hình riêng theo môi trường. Các tiến trình thường trú/opcache của hosting cần cơ chế reload phù hợp, phải kiểm tra ở lần triển khai đầu.

## Kiểm chứng local

Xem [bằng chứng CICD-01](../tasks/verification-cicd01.md). [Runner GitHub](https://github.com/lehoangmiucon/A4---Nhom3/actions/runs/51727333199) đã đạt 381 PHP tests / 4678 assertions, 69 JS tests, 12 deploy safety tests và build production. Chưa có kết quả SSH/backup/restore production hoặc UAT hosting thật. Không đánh dấu RELEASED từ test hoặc build.
