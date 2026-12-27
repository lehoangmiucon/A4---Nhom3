# VOICE-IMAGE-01 / MOBILE-PROD-API-01 — 27/12/2026

Baseline: main 409c14594c4142fc21581ff90269dd3c734bb375, live PHP identity matched that revision before changes. Normal chat already passed images to REST AI; voice had no image frame path and Android onStop ended the call when opening gallery. App debug still defaulted to local API. This task extends the existing Laravel/Gemini Live workflow; no DB migration, provider change or production env change.

RED before implementation:

- `php artisan test --filter VoiceImageTest`: four failures and one Mockery error (voice upload fell into REST assistant; missing owner/TTL/required fields/turn coverage), normal chat image regression already passed.
- `node --test tests/js/voice-image.test.mjs`: missing image methods; added picker case failed until begin/endImagePicker existed.
- `node tests/browser/mobile-voice-smoke.mjs`: new image control missing.
- `flutter test --no-pub test/api_environment_test.dart`: seven failures, old localhost default selected.

GREEN:

- `php artisan test --filter VoiceImageTest`: 6 passed / 48 assertions, SQLite :memory:, fake notifications/storage/HTTP. Includes foreign owner/conversation/expired sessions, private media access, retry no duplicate file, payload conflict, required UUID/image, MIME/size, ordinary REST image compatibility and Live token config.
- `php artisan test --compact --display-warnings --fail-on-warning`: 424 passed / 4971 assertions, 1 Windows symlink skip. Private log voice-image-full-php.log retained outside Git.
- `node --test tests/js/*.test.mjs`: 76 passed. The seven image tests check persistence ordering, one multimodal packet, closed/replaced socket, bounded backpressure, PCM pause during picker, failed upload and input limits.
- `node tests/browser/mobile-voice-smoke.mjs`, `node tests/browser/voice-image-smoke.mjs`, `node tests/browser/assistant-widget-smoke.mjs`, `node tests/browser/assistant-report-smoke.mjs`: passed on local Chrome with SQLite fixture and fake network. Voice image smoke uses a synthetic PNG, real canvas JPEG conversion/multipart, verifies uploaded bytes equal Live frame bytes, one upload/packet, private thumbnail, still-active call, unclipped preview, caption space and visible end control. Latest layout change reran voice-image smoke successfully.
- `flutter test --no-pub`: 45 passed. Production URL migration preserves appearance and same-production login, clears token/campus only across server identities.
- `flutter analyze --no-pub lib/services/api_client.dart test/api_environment_test.dart`: no issues.
- `flutter build apk --debug --no-pub --dart-define=HELPDESK_API_BASE_URL=https://helpdesk.io.vn`: succeeded; apphelpdesk/build/app/outputs/flutter-apk/app-debug.apk (216770945 bytes). Existing JDK/SDK version warnings did not block build.
- `adb devices -l`: no device connected. No emulator or LDPlayer started; APK not installed on a device during this task.

Scope and limits:

Existing auth/rate limits/business tools remain authoritative. User-selected photos are treated as untrusted input; no auto camera/screenshot capture, no keys in web/mobile/Git/logs, no paid AI call. Stored image belongs to chat retention, not ticket evidence retention. Android native picker code compiles, but physical-device picker/mic/real Gemini image-response quality remain unverified. GitHub CI and DEPLOYED identity evidence must be recorded separately after successful deployment; local tests alone do not establish RELEASED.
