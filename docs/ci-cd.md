# CI/CD Laravel qua cPanel Cron

Phạm vi: website và API Laravel ở nhánh main. Flutter build/phát hành riêng. LANIT xác nhận ngày 26/12/2026 **không hỗ trợ SSH từ bên ngoài**, chỉ có Terminal trong cPanel; phương án hiện tại dùng HTTPS và Cron trên hosting.

## Hiện trạng

- CURRENT_CODE: PR/main kiểm thử PHP 8.2/8.3, JavaScript và đóng gói runtime. Push main có thể xuất GitHub prerelease sau CI; Cron cPanel chủ động tải và kích hoạt bản đó. GitHub job chỉ báo deploy đạt khi PHP tại `/up/deployment` và `/up` xác nhận đúng commit/run.
- GitHub: [PR #1](https://github.com/lehoangmiucon/A4---Nhom3/pull/1) đã merge main tại `52592dff32a7e4f6dc372ad2a59ccd9a1646821c`. [CI main 51916257531](https://github.com/lehoangmiucon/A4---Nhom3/actions/runs/51916257531) đạt PHP 8.2/8.3 và build; publish skipped. Repository variable `DEPLOY_ENABLED=false` giữ CD tắt. Bằng chứng cũ SSH ở [CICD-01](../tasks/verification-cicd01.md); thay đổi theo hosting ở [CICD-02](../tasks/verification-cicd02.md), trạng thái ở [todo](../tasks/todo.md).
- HOSTING: doctor xác nhận PHP CLI 8.3.38 tại `/opt/alt/php83/usr/bin/php`, proc_open, extensions cần dùng và GitHub HTTPS 200. Document Root `/home/mnqemhxm/public_html`, root rewrite đã kiểm tra: canonical HTTPS, chặn dotfile, giữ ACME và chuyển vào public/index.php; public/storage nối storage/app/public. Receiver đã chuẩn bị PAUSED; UI xác nhận thêm Cron, chưa có bằng chứng Cron tự chạy. Probe thật xác nhận 8 bảng/12 cột mới chưa có; đã nhận SQL backup nhưng chưa diễn tập restore. Chưa đổi layout hoặc migrate production.
- Secret DEPLOY_SSH_KEY đã lưu sau khi người dùng đồng ý ở task cũ. Workflow mới **không đọc hoặc dùng** secret đó; không cần thêm FTP password/SSH key để triển khai theo cách này. Chưa xóa hoặc thu hồi khóa cũ trong task mới.

Cập nhật hosting: bộ prepare đã cài receiver PAUSED, sau đó người dùng thêm Cron qua UI. Candidate lấy đúng từ `C:/edit/public_html/.env`, chỉ đổi HTTPS và thêm cấu hình ảnh 180 ngày/hold rỗng; checksum, APP_KEY và DB settings đều kiểm tra đạt trên hosting. Đã backup env private rồi apply, config:clear thành công, APP_URL=https://helpdesk.io.vn; HTTP / và /up trả 200. Receiver vẫn liên kết env/storage sẵn có, chưa unpause hoặc migrate production. Không in key/password hoặc đưa env vào Git/artifact. Main ở mốc CI đầu có 61 migration; ứng viên `codex/helpdesk-production-sync` đưa đủ code nghiệp vụ và hai migration 25/12 vào cùng gói 63 migration, đang chờ CI/build/merge; xem [bằng chứng](../tasks/verification-production-sync01.md).

## Luồng tự động

1. PR/main: cài theo composer.lock, test với SQLite :memory:/HTTP giả, JavaScript và test deploy. PR còn thử build production nhưng không xuất bản hoặc deploy.
2. Build tạo helpdesk.tar.gz theo allowlist, vendor không dev. Không chứa .env, storage, SQL/SQLite, ảnh upload, Git hoặc cache trên máy. public/deployment.json có revision và release = SHA-run_id-run_attempt.
3. Khi main đã qua test và DEPLOY_ENABLED=true: job có contents:write dùng GITHUB_TOKEN tạm của job tạo draft prerelease, upload archive + manifest SHA-256, chỉ publish khi hai asset hoàn chỉnh. Tag có dạng `helpdesk-deploy-<SHA>-<run_id>-<attempt>`. Đây là build sẵn sàng triển khai, chưa phải xác nhận server đã deploy.
4. Cron trong cPanel chạy worker PHP private. Worker chọn release đúng prefix và số run mới nhất, bỏ qua draft/tag khác, khóa chống chạy trùng, tải qua HTTPS xác thực TLS, kiểm tra manifest/checksum/nội dung archive/commit/run rồi gọi activation script đã cài sẵn bên ngoài public.
5. Activation giữ shared env/storage, kiểm tra production/PDO, cache config/view, maintenance, backup MySQL private trước migrate --force, đổi current, queue restart, mở web và smoke HTTP. Không route:cache vì có closure routes.
6. GitHub chờ tối đa 900 giây (cấu hình được) để PHP tại `/up/deployment` trả đúng revision **và release** rồi /up đạt. Endpoint chỉ đọc identity trong public_path của app thực chạy, trả 503 khi chưa đóng gói, không cache và không công khai trường khác. File static deployment.json không đủ để xác nhận PHP-FPM hết dùng bản cũ. Activation chờ identity tối đa khoảng 150 giây cộng thời gian HTTP để PHP realpath cache hết hạn. Upload/publish đơn thuần không được xem là CD thành công. Timeout không hủy một Cron đang chạy; cần xem log hosting trước khi thao tác lại.

Không có endpoint HTTP chạy Artisan/exec, không gọi AI thật để kiểm tra deploy. Hosting không cần lưu token GitHub khi repo/build công khai. Nếu repo chuyển private, worker này chưa hỗ trợ: phải thiết kế credential đọc riêng trước, không tự đưa PAT có quyền ghi lên server.

## Điều kiện hosting

PHP CLI >=8.2 với curl/json/Phar/zlib/pdo_mysql/gd/mbstring/fileinfo/openssl, proc_open, Bash, tar, sha256sum, flock, curl và mysqldump/mariadb-dump. Cần quyền tạo symlink, ghi private storage/cache và backup/migrate database. GitHub HTTPS outbound phải truy cập được.

Cron Jobs phải được hosting cho phép. Dùng khoảng **5 phút** nếu gói cho phép; worker gọi public GitHub API một lần mỗi lượt. Rate limit API không đăng nhập tính theo IP chung hosting; khi bị chặn tải/API, worker dừng trước thay đổi website và thử kiểm tra ở lịch tiếp theo. Không tự dùng token ghi để né giới hạn. Có thể cần nhà cung cấp hỗ trợ outbound/rate limit nếu IP dùng chung đã hết hạn mức.

## Kiểm tra chỉ đọc đầu tiên

Tải `scripts/deploy/inspect-cpanel.php` đúng commit PR đã review vào HOME (ngoài public_html), kiểm tra SHA-256, chạy bằng PHP CLI trong Terminal. Script chỉ in version, extensions, callable proc_open, các đường dẫn, document root qua uapi và HTTP status kết nối GitHub; không đọc nội dung .env, không sửa cron/database/website. Người dùng gửi kết quả ngắn dạng key=value để xác định layout thật.

Không đặt DEPLOY_ROOT thành public_html đang chạy. Với Laravel đầy đủ nằm trong public_html, phải kiểm tra cơ chế index/rewrite và document root trước khi chuyển sang current/public. Primary domain cPanel có thể cần nhà cung cấp đổi document root hoặc một phương án nối public đã được review; không tự đổi từ một ảnh Terminal.

## Cài một lần sau khi xác nhận layout

`prepare-cpanel.php <reviewed-commit>` tải đúng hai component có SHA-256 ghim sẵn, chỉ chuẩn bị thư mục riêng ở HOME/helpdesk-deploy, config, shared links tới dữ liệu cũ và PAUSED. Không chép vendor 92M, không rename public, không đọc nội dung env, không truy cập database và không tự thêm Cron. CLI tự chạy worker một lần trong trạng thái paused, in worker_command/cron_command để kiểm tra/cài trong cPanel. Thư mục đã có dữ liệu lạ hoặc trạng thái hoạt động bị từ chối thay vì ghi đè. Dùng đúng commit và checksum bộ cài đã kiểm tra; component mismatch dừng trước tạo thư mục.

Sau khi prepare trả prepared_paused và worker_status=paused, thêm Cron 5 phút bằng cron_command in ra. Chạy lại worker_command bằng tay vẫn phải paused, website chưa đổi. Chỉ bỏ PAUSED/bật DEPLOY_ENABLED và merge khi đã review bootstrap/backup/quota. Biến GitHub false và PAUSED là hai chốt riêng; bộ cài không thay chốt GitHub.

Ví dụ cấu trúc, thay ACCOUNT bằng tài khoản hosting thật:

```text
/home/ACCOUNT/helpdesk-deploy/
  .helpdesk-deploy-root
  PAUSED
  deploy.json
  bin/
    cpanel-pull.php          # bản standalone đã kiểm tra hash
    activate.sh             # scripts/deploy/remote.sh đã review, không tải lại từ manifest
  shared/
    .env                    # cấu hình production cũ, giữ APP_KEY
    storage/                # toàn bộ upload/private evidence/session/key hiện có
  incoming/
  releases/
  backups/
  logs/
  state.json
  current -> releases/<id>
```

Bộ cài tạo marker và PAUSED có định dạng riêng. File deploy.json tương ứng [mẫu không có secret](../scripts/deploy/cpanel-config.example.json); root là đường dẫn thật private, public_root là thư mục website thật. Worker từ chối root nằm trong public_root, tránh backup/log bị tải qua web. Config và bin không lấy từ release manifest. Giới hạn quyền SSH/cPanel owner; .env/backup chỉ owner đọc, private dirs không cho public; không chmod 777.

Code runtime dùng quyền thư mục 755/file 644 để Apache phục vụ static khi khác user PHP-FPM; không áp dụng quyền đó cho .env/SQL/config/log private. Các thư mục cha đi tới public cần quyền traverse phù hợp (ví dụ deployment root/releases/shared 711 với từng nhánh private 700), phải chốt theo layout trước lúc nối public. Không chmod đệ quy storage hoặc nới quyền private evidence. Test Linux kiểm tra code public đọc được và .env vẫn 600.

Hosting hiện có root .htaccess chuyển request vào public/index.php, canonical HTTPS, chặn dotfile và giữ ACME; quy tắc này cùng Document Root public_html được giữ nguyên. shared/.env và shared/storage có thể nối tới .env/storage hiện tại trong public_html, không di chuyển dữ liệu/APP_KEY hoặc đổi đường dẫn private credential. Không xóa public_html/.env hoặc storage vì đây vẫn là dữ liệu dùng chung.

Khi activation nhận tham số public path thứ 8 từ config, sau backup/migration và đổi current, lần đầu nó chuyển riêng thư mục public cũ vào backups/public-before-<release>, rồi nối public_html/public -> current/public. Những lần sau chỉ đổi current. Chỉ chấp nhận public directory ban đầu hoặc symlink đúng đích được cấu hình; không đụng .htaccess/.env/storage ở root. Nếu tạo link thất bại sẽ thử phục hồi public cũ; từ lúc migration đã bắt đầu vẫn giữ maintenance khi lỗi. Không tự rollback schema. Bản public cũ chỉ dùng lại sau khi trả về đường dẫn gốc và xác nhận code/schema tương thích; index.php cũ không chạy trực tiếp từ thư mục backup. Không có lần chuyển thực nào ở hosting trong task này.

Trong cPanel → Cron Jobs, chọn mỗi 5 phút nếu gói cho phép. Command ví dụ, chỉ dùng sau khi root/config/bin đúng:

```bash
/opt/alt/php83/usr/bin/php /home/ACCOUNT/helpdesk-deploy/bin/cpanel-pull.php /home/ACCOUNT/helpdesk-deploy/deploy.json >> /home/ACCOUNT/helpdesk-deploy/logs/cron.log 2>&1
```

PAUSED làm worker thoát trước truy cập mạng/triển khai, để giữ lịch Cron trong lúc hoàn tất setup. Cần thử từ Terminal trước khi bỏ PAUSED. Đây là Cron deploy, không thay Cron `artisan schedule:run` của nghiệp vụ (gồm dọn ảnh 180 ngày); thiết lập scheduler và process manager queue riêng.

## Bật trên GitHub

Chỉ cần repository variables DEPLOY_URL=https://helpdesk.io.vn, DEPLOY_WAIT_SECONDS=900 (tùy chọn) và DEPLOY_ENABLED=true **sau** khi hosting đã sẵn sàng. Biến bật phải ở cấp repository vì điều kiện job được xét trước môi trường. Workflow dùng environment production, có thể tạo tự động khi chạy nếu chưa có; chủ repo cần quản lý quy tắc bảo vệ environment/nhánh nếu nhóm muốn áp dụng.

Job mặc định chỉ có contents:read; chỉ job publish có contents:write để tạo release. Không cấp PAT hoặc private SSH key. Repo hiện công khai, nên **production archive + vendor cũng công khai** trong prerelease. Bộ đóng gói loại dữ liệu/credential; nhóm cần giữ repo/build công khai hoặc thay thiết kế trước khi dùng với nội dung riêng tư.

Chủ repo có thể yêu cầu status checks `PHP 8.2 and JavaScript tests`, `PHP 8.3 and JavaScript tests`, `Build production release` và review trước merge main. Muốn tự động sau merge thì không thêm bước reviewer thủ công cho environment; nhóm quyết định chính sách merge.

DEPLOY_ENABLED=false ngăn xuất release mới, không ngăn server xử lý một release đã publish trước đó. Để dừng server, tạo PAUSED và kiểm tra có activation đang chạy không; không xóa file lock để ép chạy song song. Chưa bật true trong task này.

## Lỗi, phục hồi và dung lượng

- Không có release mới, đang PAUSED/busy: worker không thay website. API/manifest/checksum/archive sai dừng trước activation. Chỉ tải đúng repo/prefix/HTTPS, không nhận đường dẫn/lệnh từ manifest.
- Có state running/failed/succeeded với run/attempt bằng hoặc mới hơn: không tự chạy lại cùng build hoặc lùi về build cũ. State ghi trước kích hoạt; nếu bị ngắt, phải kiểm tra migration/maintenance/log trước khi reset state hoặc phát hành lần thử mới.
- Backup thất bại trước migration: mở lại bản cũ nếu job đã bật maintenance. Từ lúc migration bắt đầu: giữ maintenance nếu lỗi, giữ code và backup; không tự rollback database, không migrate:fresh. MySQL DDL có thể đã chạy một phần.
- Logs ở root/logs và state.json chỉ private. Xem chúng qua Terminal/File Manager; không tạo route công khai đọc log hoặc kích hoạt deploy.
- Restore SQL là quy trình riêng; đổi lại previous-release chỉ khi code cũ tương thích schema mới. Chưa có diễn tập restore production.
- Chưa tự xóa release/backup trên hosting hoặc prerelease GitHub: người vận hành cần chính sách retention/dung lượng riêng trước khi dùng lâu dài. Đây không phải cam kết xóa ảnh khỏi mọi backup sau 180 ngày.
- Queue restart chỉ gửi tín hiệu cho worker do process manager quản lý. Kiểm tra reload tiến trình/opcache trên hosting ở lần chuyển đầu. Không cam kết zero downtime.

Xem [bằng chứng CICD-02](../tasks/verification-cicd02.md). CI xanh hoặc publish thành công không đồng nghĩa đã cài Cron/đã triển khai production; chỉ đánh dấu RELEASED khi có bằng chứng môi trường thật.
