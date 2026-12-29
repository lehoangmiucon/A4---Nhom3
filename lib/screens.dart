import 'dart:async';
import 'dart:io';
import 'dart:math' as math;
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';

import 'services/api_client.dart';
import 'services/assistant_send_id.dart';
import 'services/app_state.dart';
import 'services/ticket_notice_text.dart';
import 'widgets/chat_image_viewer.dart';
import 'widgets/helpdesk_select_field.dart';
import 'widgets/knowledge_page.dart';
import 'widgets/ticket_progress_dialog.dart';
import 'widgets/assistant_resolution_dialog.dart';

Map<String, String> _orderedCampusOptions(Map<String, String> options) {
  final ordered = options.entries.toList()
    ..sort((first, second) => compareCampusNames(first.value, second.value));
  return Map.fromEntries(ordered);
}

String roleLabel(dynamic role) => switch (role?.toString()) {
  'student' => 'Sinh viên',
  'teacher' => 'Giảng viên',
  'staff' => 'Kỹ thuật viên',
  'admin' => 'Quản trị viên',
  _ => '',
};

String scheduleStatusLabel(dynamic status) => switch (status?.toString()) {
  'scheduled' => 'Đã lên lịch',
  'acknowledged' => 'Đã tiếp nhận',
  'cancelled' => 'Đã hủy',
  null || '' => '',
  _ => 'Trạng thái không xác định',
};

String maintenanceStatusLabel(dynamic status) => switch (status?.toString()) {
  'scheduled' => 'Đã lên lịch',
  'in_progress' => 'Đang thực hiện',
  'pending_review' => 'Chờ quản lý xác nhận',
  'completed' => 'Đã xác nhận hoàn thành',
  'cancelled' => 'Đã hủy',
  null || '' => '',
  _ => 'Trạng thái không xác định',
};

String _priorityLabel(dynamic priority) => switch (priority?.toString()) {
  'low' => 'Th\u{1ea5}p',
  'normal' => 'B\u{00ec}nh th\u{01b0}\u{1edd}ng',
  'high' => 'Cao',
  'urgent' => 'Kh\u{1ea9}n c\u{1ea5}p',
  'Thấp' || 'Bình thường' || 'Cao' || 'Khẩn cấp' => priority.toString(),
  null || '' => '',
  _ => 'Không xác định',
};

class UserAvatar extends StatelessWidget {
  const UserAvatar({
    super.key,
    required this.user,
    required this.api,
    this.radius = 20,
    this.preview,
  });

  final Map<String, dynamic> user;
  final ApiClient api;
  final double radius;
  final XFile? preview;

  @override
  Widget build(BuildContext context) {
    final name = user['name']?.toString().trim() ?? '';
    final initial = name.isEmpty ? '?' : name.characters.first.toUpperCase();
    final raw = (user['avatar_url'] ?? user['avatar_path'])?.toString() ?? '';
    final fallback = Center(child: Text(initial));
    final Widget image;
    if (preview != null) {
      image = Image.file(
        File(preview!.path),
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => fallback,
      );
    } else if (raw.isNotEmpty) {
      image = Image.network(
        api.resolveAssetUrl(raw),
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => fallback,
      );
    } else {
      image = fallback;
    }
    return CircleAvatar(
      radius: radius,
      child: ClipOval(
        child: SizedBox(width: radius * 2, height: radius * 2, child: image),
      ),
    );
  }
}

Map<String, dynamic> asMap(dynamic value) =>
    value is Map ? Map<String, dynamic>.from(value) : <String, dynamic>{};

List<Map<String, dynamic>> asRows(dynamic value) {
  if (value is Map && value['data'] is List) {
    return (value['data'] as List).map(asMap).toList();
  }
  if (value is List) return value.map(asMap).toList();
  return [];
}

int sumCounts(dynamic value) => asMap(value).values.fold<int>(
  0,
  (total, item) => total + (int.tryParse(item.toString()) ?? 0),
);

String readableError(Object error) {
  if (error is ApiException) return error.message;

  final detail = error.toString().toLowerCase();
  if (detail.contains('camera_access_denied') ||
      detail.contains('camera permission')) {
    return 'Ứng dụng chưa được cấp quyền sử dụng máy ảnh.';
  }
  if (detail.contains('photo_access_denied') ||
      detail.contains('photos permission') ||
      detail.contains('gallery permission')) {
    return 'Ứng dụng chưa được cấp quyền truy cập thư viện ảnh.';
  }
  if (detail.contains('timeout')) {
    return 'Thao tác quá thời gian chờ. Vui lòng thử lại.';
  }
  if (detail.contains('socketexception') ||
      detail.contains('connection refused') ||
      detail.contains('network is unreachable')) {
    return 'Không kết nối được máy chủ. Vui lòng kiểm tra mạng và thử lại.';
  }

  return 'Đã xảy ra lỗi. Vui lòng thử lại.';
}

// UTC calendar fields represent the date and clock time in Vietnam.
const _vietnamOffset = Duration(hours: 7);
DateTime _vietnamNow() => DateTime.now().toUtc().add(_vietnamOffset);

DateTime? _vietnamDateTime(dynamic value) {
  final date = DateTime.tryParse(value?.toString() ?? '');
  if (date == null) return null;
  if (date.isUtc) return date.add(_vietnamOffset);
  return DateTime.utc(date.year, date.month, date.day, date.hour, date.minute,
      date.second, date.millisecond, date.microsecond);
}

String _scheduleTime(DateTime value) =>
    '${value.toIso8601String().replaceFirst(RegExp(r'Z$'), '')}+07:00';

String displayDateTime(dynamic value) {
  final raw = value?.toString() ?? '';
  final date = _vietnamDateTime(raw);
  if (date == null) return raw;
  String twoDigits(int part) => part.toString().padLeft(2, '0');
  return '${twoDigits(date.day)}/${twoDigits(date.month)}/${date.year} '
      '${twoDigits(date.hour)}:${twoDigits(date.minute)}';
}

void toast(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));
}

class AppScope {
  static AppState? current;
  static AppState stateOf(BuildContext context) => current!;
}

class AuthPage extends StatefulWidget {
  const AuthPage({super.key, required this.state});
  final AppState state;
  @override
  State<AuthPage> createState() => _AuthPageState();
}

class _AuthPageState extends State<AuthPage> {
  final email = TextEditingController();
  final password = TextEditingController();
  bool busy = false;
  bool showPassword = false;
  bool rememberMe = true;

  Future<void> login() async {
    setState(() => busy = true);
    try {
      await widget.state.login(
        email.text,
        password.text,
        'apphelpdesk-mobile',
        remember: rememberMe,
      );
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> register() async {
    final name = TextEditingController();
    final newEmail = TextEditingController(text: email.text);
    final newPassword = TextEditingController();
    final confirmation = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Đăng ký tài khoản sinh viên'),
        content: SingleChildScrollView(
          padding: const EdgeInsets.only(top: 8),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            spacing: 12,
            children: [
              TextField(
                controller: name,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Họ và tên'),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: newEmail,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Email trường'),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: newPassword,
                obscureText: true,
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(labelText: 'Mật khẩu'),
              ),
              const SizedBox(height: 14),
              TextField(
                controller: confirmation,
                obscureText: true,
                textInputAction: TextInputAction.done,
                decoration: const InputDecoration(
                  labelText: 'Nhập lại mật khẩu',
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Gửi OTP'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    setState(() => busy = true);
    try {
      await widget.state.register({
        'name': name.text.trim(),
        'email': newEmail.text.trim(),
        'password': newPassword.text,
        'password_confirmation': confirmation.text,
      });
      if (mounted) await verifyEmail(newEmail.text.trim());
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> verifyEmail(String address) async {
    final otp = TextEditingController();
    await showDialog<void>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xác thực email'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text('Nhập mã 6 số gửi tới ' + address),
            const SizedBox(height: 14),
            TextField(
              controller: otp,
              maxLength: 6,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Mã OTP'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () async {
              try {
                await widget.state.resendOtp(address);
                if (dialog.mounted) toast(dialog, 'Đã yêu cầu gửi lại mã.');
              } catch (error) {
                if (dialog.mounted) toast(dialog, readableError(error));
              }
            },
            child: const Text('Gửi lại'),
          ),
          FilledButton(
            onPressed: () async {
              try {
                await widget.state.verifyOtp(address, otp.text.trim());
                if (dialog.mounted) Navigator.pop(dialog);
                if (mounted)
                  toast(context, 'Email đã xác thực. Bạn có thể đăng nhập.');
              } catch (error) {
                if (dialog.mounted) toast(dialog, readableError(error));
              }
            },
            child: const Text('Xác thực'),
          ),
        ],
      ),
    );
  }

  Future<void> resetPassword() async {
    final address = TextEditingController(text: email.text);
    final otp = TextEditingController();
    final next = TextEditingController();
    final confirm = TextEditingController();
    var sent = false;
    await showDialog<void>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: const Text('Quên mật khẩu'),
          content: SingleChildScrollView(
            padding: const EdgeInsets.only(top: 8),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: address,
                  keyboardType: TextInputType.emailAddress,
                  textInputAction: sent ? TextInputAction.next : TextInputAction.done,
                  decoration: const InputDecoration(labelText: 'Email'),
                ),
                if (sent) ...[
                  const SizedBox(height: 14),
                  TextField(
                    controller: otp,
                    maxLength: 6,
                    keyboardType: TextInputType.number,
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(labelText: 'Mã OTP'),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: next,
                    obscureText: true,
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(
                      labelText: 'Mật khẩu mới',
                    ),
                  ),
                  const SizedBox(height: 14),
                  TextField(
                    controller: confirm,
                    obscureText: true,
                    textInputAction: TextInputAction.done,
                    decoration: const InputDecoration(
                      labelText: 'Nhập lại mật khẩu',
                    ),
                  ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog),
              child: const Text('Đóng'),
            ),
            FilledButton(
              onPressed: () async {
                try {
                  if (!sent) {
                    await widget.state.forgotPassword(address.text);
                    update(() => sent = true);
                    if (dialog.mounted)
                      toast(dialog, 'Nếu email hợp lệ, OTP sẽ được gửi.');
                  } else {
                    await widget.state.resetPassword(
                      address.text,
                      otp.text,
                      next.text,
                      confirm.text,
                    );
                    if (dialog.mounted) Navigator.pop(dialog);
                    if (mounted)
                      toast(
                        this.context,
                        'Đã đổi mật khẩu. Hãy đăng nhập lại.',
                      );
                  }
                } catch (error) {
                  if (dialog.mounted) toast(dialog, readableError(error));
                }
              },
              child: Text(sent ? 'Đặt lại mật khẩu' : 'Gửi OTP'),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final isLight = Theme.of(context).brightness == Brightness.light;
    return Scaffold(
      body: DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: isLight
                ? [
                    const Color(0xFFE7F4FC),
                    const Color(0xFFF4F8FB),
                    const Color(0xFFEDF7F4),
                  ]
                : [
                    const Color(0xFF10243C),
                    const Color(0xFF174D72),
                    const Color(0xFF116982),
                  ],
          ),
        ),
        child: SafeArea(
          child: LayoutBuilder(
            builder: (context, constraints) => SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(24, 28, 24, 24),
              child: ConstrainedBox(
                constraints: BoxConstraints(
                  minHeight: math.max(0.0, constraints.maxHeight - 52),
                ),
                child: Center(
                  child: ConstrainedBox(
                    constraints: const BoxConstraints(maxWidth: 430),
                    child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Container(
                        width: 68,
                        height: 68,
                        alignment: Alignment.center,
                        decoration: BoxDecoration(
                          gradient: const LinearGradient(
                            colors: [Color(0xFF21A1E4), Color(0xFF126EB0)],
                          ),
                          borderRadius: BorderRadius.circular(22),
                          boxShadow: [
                            BoxShadow(
                              color: colors.primary.withValues(alpha: .24),
                              blurRadius: 28,
                              offset: Offset(0, 10),
                            ),
                          ],
                        ),
                        child: const Icon(
                          Icons.support_agent_rounded,
                          size: 36,
                          color: Colors.white,
                        ),
                      ),
                      const SizedBox(height: 24),
                      Text(
                        'HELPDESK \u{00b7} CAMPUS SUPPORT',
                        style: TextStyle(
                          color: colors.primary,
                          fontSize: 11,
                          letterSpacing: 1.7,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 9),
                      Text(
                        '\u{0110}\u{0103}ng nh\u{1ead}p',
                        style: Theme.of(context).textTheme.headlineMedium
                            ?.copyWith(
                              color: colors.onSurface,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.5,
                            ),
                      ),
                      const SizedBox(height: 25),
                      Container(
                        padding: const EdgeInsets.all(20),
                        decoration: BoxDecoration(
                          color: colors.surface.withValues(alpha: .94),
                          borderRadius: BorderRadius.circular(24),
                          border: Border.all(color: colors.outlineVariant),
                          boxShadow: const [
                            BoxShadow(
                              color: Color(0x33000000),
                              blurRadius: 30,
                              offset: Offset(0, 14),
                            ),
                          ],
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            TextField(
                              controller: email,
                              keyboardType: TextInputType.emailAddress,
                              textInputAction: TextInputAction.next,
                              decoration: const InputDecoration(
                                labelText: 'Email',
                                  prefixIcon: Icon(
                                    Icons.alternate_email_rounded,
                                  ),
                              ),
                            ),
                            const SizedBox(height: 13),
                            TextField(
                              controller: password,
                              obscureText: !showPassword,
                              onSubmitted: (_) => login(),
                              decoration: InputDecoration(
                                labelText: 'M\u{1ead}t kh\u{1ea9}u',
                                prefixIcon: const Icon(
                                  Icons.lock_outline_rounded,
                                ),
                                suffixIcon: IconButton(
                                  onPressed: () => setState(
                                    () => showPassword = !showPassword,
                                  ),
                                  icon: Icon(
                                    showPassword
                                        ? Icons.visibility_off_rounded
                                        : Icons.visibility_rounded,
                                  ),
                                ),
                              ),
                            ),
                            Material(
                              type: MaterialType.transparency,
                              child: CheckboxListTile(
                                contentPadding: EdgeInsets.zero,
                                visualDensity: VisualDensity.compact,
                                controlAffinity:
                                    ListTileControlAffinity.leading,
                                value: rememberMe,
                                onChanged: busy
                                    ? null
                                    : (value) => setState(
                                        () => rememberMe = value ?? false,
                                      ),
                                title: const Text('Ghi nhớ đăng nhập'),
                              ),
                            ),
                            Align(
                              alignment: Alignment.centerRight,
                              child: TextButton(
                                onPressed: resetPassword,
                                child: const Text(
                                  'Qu\u{00ea}n m\u{1ead}t kh\u{1ea9}u?',
                                ),
                              ),
                            ),
                            const SizedBox(height: 4),
                            FilledButton.icon(
                              onPressed: busy ? null : login,
                              icon: busy
                                  ? const SizedBox(
                                      width: 18,
                                      height: 18,
                                      child: CircularProgressIndicator(
                                        strokeWidth: 2,
                                      ),
                                    )
                                  : const Icon(
                                      Icons.arrow_forward_rounded,
                                      size: 19,
                                    ),
                              label: Text(
                                busy
                                    ? '\u{0110}ang \u{0111}\u{0103}ng nh\u{1ead}p...'
                                    : '\u{0110}\u{0103}ng nh\u{1ead}p',
                              ),
                            ),
                            const SizedBox(height: 14),
                            OutlinedButton.icon(
                              onPressed: busy ? null : register,
                              icon: const Icon(
                                Icons.person_add_alt_1_rounded,
                                size: 19,
                              ),
                              label: const Text(
                                '\u{0110}\u{0103}ng k\u{00fd} sinh vi\u{00ea}n',
                              ),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 15),
                      const SizedBox(height: 10),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Icon(
                            Icons.verified_user_outlined,
                            size: 14,
                            color: colors.onSurfaceVariant,
                          ),
                          SizedBox(width: 7),
                          Flexible(
                            child: Text(
                              'H\u{1ed7} tr\u{1ee3} k\u{1ef9} thu\u{1ead}t trong khu\u{00f4}n vi\u{00ea}n tr\u{01b0}\u{1edd}ng',
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                color: colors.onSurfaceVariant,
                                fontSize: 11,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}

Future<void> openKnowledgePage(BuildContext context, {String? roomId}) async {
  final api = AppScope.stateOf(context).api;
  await Navigator.of(context).push<void>(MaterialPageRoute(
    builder: (pageContext) => KnowledgePage(
      api: api,
      initialRoomId: roomId,
      onScan: () => Navigator.of(pageContext).push<String>(
        MaterialPageRoute(builder: (_) => const QrScanPage()),
      ),
      onReport: (draft) async {
        await Navigator.of(pageContext).push(MaterialPageRoute(
          builder: (_) => TicketCreatePage(api: api, draft: draft),
        ));
      },
      onAsk: (prompt) async {
        final result = asMap(await api.post('/chat/assistant'));
        final conversation = asMap(result['data']);
        if (!pageContext.mounted || conversation['id'] == null) return;
        await Navigator.of(pageContext).push(MaterialPageRoute(
          builder: (_) => ChatConversationPage(
            conversation: conversation, initialMessage: prompt,
          ),
        ));
      },
    ),
  ));
}

class AppShell extends StatefulWidget {
  const AppShell({super.key, required this.state});
  final AppState state;
  @override
  State<AppShell> createState() => _AppShellState();
}

class _VoiceButton extends StatefulWidget {
  const _VoiceButton({required this.api, this.conversationId});

  final ApiClient api;
  final String? conversationId;

  @override
  State<_VoiceButton> createState() => _VoiceButtonState();
}

class _VoiceButtonState extends State<_VoiceButton> {
  bool opening = false;

  Future<void> _openVoice() async {
    setState(() => opening = true);
    final base = Uri.parse(widget.api.baseUrl);
    final conversationId = widget.conversationId;
    final url = base.replace(
      pathSegments: [
        ...base.pathSegments.take(base.pathSegments.length - 1),
        'mobile',
        'voice',
      ],
      queryParameters: {
        'start_call': '1',
        'theme': Theme.of(context).brightness.name,
        if (conversationId != null) 'conversation_id': conversationId,
      },
    );
    try {
      final cookies = await widget.api.openVoiceSession();
      if (!mounted) return;
      final fragment = await const MethodChannel('com.apphelpdesk/voice')
          .invokeMethod<String>('open', {'url': url.toString(), 'cookies': cookies});
      if (!mounted || fragment == null) return;

      final params = Uri.splitQueryString(fragment);
      final sourceKey = params.containsKey('voice_session')
          ? 'voice_session'
          : 'ai_conversation_id';
      final source = params[sourceKey];
      if (source == null || source.isEmpty) return;
      final saved = asMap(
        await widget.api.get('/chat/assistant/draft', query: {sourceKey: source}),
      );
      if (!mounted) return;

      final confirmedRoom = saved['voice_room_id']?.toString();
      final expectedRoom = params['expected_room_id'];
      final roomChanged =
          expectedRoom != null && expectedRoom != (confirmedRoom ?? '');
      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => TicketCreatePage(
            api: widget.api,
            draft: {
              ...saved,
              sourceKey: source,
              'title': params['ai_title'] ?? saved['ai_title'],
              'description': params['ai_description'] ?? saved['ai_description'],
              'category_id': params['ai_category_id'] ?? saved['ai_category_id'],
              if (!roomChanged && confirmedRoom != null) 'room_id': confirmedRoom,
              if (roomChanged) 'room_code': null,
            },
          ),
        ),
      );
    } on PlatformException catch (error) {
      if (mounted) toast(context, error.message ?? 'Không mở được trợ lý AI.');
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => opening = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsetsDirectional.only(start: 4, end: 8),
      child: FilledButton.icon(
        onPressed: opening ? null : _openVoice,
        style: FilledButton.styleFrom(
          minimumSize: const Size(44, 44),
          padding: const EdgeInsets.symmetric(horizontal: 14),
        ),
        icon: opening
            ? const SizedBox.square(
                dimension: 17,
                child: CircularProgressIndicator(strokeWidth: 2),
              )
            : const Icon(Icons.mic_rounded, size: 20),
        label: Text(opening ? 'Đang mở…' : 'Gọi AI'),
      ),
    );
  }
}

class ChatPage extends StatefulWidget {
  const ChatPage({super.key, this.active = true, this.initialConversationId});

  final bool active;
  final String? initialConversationId;

  @override
  State<ChatPage> createState() => _ChatPageState();
}

class _ChatPageState extends State<ChatPage> {
  final search = TextEditingController();
  final assistantDraft = TextEditingController();
  List<Map<String, dynamic>> conversations = [];
  List<Map<String, dynamic>> contacts = [];
  bool loading = true;
  bool searching = false;
  bool sendingDraft = false;
  String? error;
  Timer? searchTimer;
  Timer? conversationPollTimer;
  bool refreshingConversations = false;
  String? pendingConversationId;
  String? hoveredConversationId;
  final Set<String> deletingConversationIds = {};

  ApiClient get api => AppScope.stateOf(context).api;

  @override
  void initState() {
    super.initState();
    pendingConversationId = widget.initialConversationId;
    loadConversations();
    _startConversationPolling();
    search.addListener(onSearchChanged);
  }

  @override
  void didUpdateWidget(covariant ChatPage oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.active != widget.active) {
      if (widget.active) {
        _startConversationPolling();
      } else {
        conversationPollTimer?.cancel();
        conversationPollTimer = null;
      }
    }
  }

  void _startConversationPolling() {
    if (!widget.active || conversationPollTimer != null) return;
    conversationPollTimer = Timer.periodic(const Duration(seconds: 20), (_) {
      final routeIsCurrent = ModalRoute.of(context)?.isCurrent ?? true;
      final appIsResumed =
          WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed;
      if (!loading && routeIsCurrent && appIsResumed) loadConversations();
    });
  }

  @override
  void dispose() {
    searchTimer?.cancel();
    conversationPollTimer?.cancel();
    search.removeListener(onSearchChanged);
    search.dispose();
    assistantDraft.dispose();
    super.dispose();
  }

  Future<void> loadConversations() async {
    if (refreshingConversations) return;
    refreshingConversations = true;
    try {
      final result = await api.get('/chat/conversations');
      if (!mounted) return;
      setState(() {
        conversations = asRows(result);
        loading = false;
        error = null;
      });
      AppScope.stateOf(context).setUnreadChatCount(
        conversations.fold<int>(
          0,
          (total, conversation) =>
              total +
              (int.tryParse(conversation['unread_count']?.toString() ?? '') ??
                  0),
        ),
      );
      final targetId = pendingConversationId;
      if (targetId != null) {
        for (final conversation in conversations) {
          if (conversation['id']?.toString() == targetId) {
            pendingConversationId = null;
            WidgetsBinding.instance.addPostFrameCallback((_) {
              if (mounted) openConversation(conversation);
            });
            break;
          }
        }
      }
    } catch (exception) {
      if (!mounted) return;
      setState(() {
        loading = false;
        error = readableError(exception);
      });
    } finally {
      refreshingConversations = false;
    }
  }

  void onSearchChanged() {
    searchTimer?.cancel();
    final value = search.text.trim();
    final canSearchContacts = [
      'admin',
      'staff',
    ].contains(AppScope.stateOf(context).user?['role']?.toString());
    if (!canSearchContacts) {
      setState(() => contacts = []);
      return;
    }
    if (value.length < 2) {
      setState(() => contacts = []);
      return;
    }
    searchTimer = Timer(const Duration(milliseconds: 350), () async {
      setState(() => searching = true);
      try {
        final result = await api.get('/chat/contacts', query: {'q': value});
        if (mounted && search.text.trim() == value) {
          setState(() => contacts = asRows(result));
        }
      } catch (exception) {
        if (mounted) toast(context, readableError(exception));
      } finally {
        if (mounted) setState(() => searching = false);
      }
    });
  }

  Future<void> openAssistantHistory() async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(builder: (_) => AssistantHistoryPage(api: api)),
    );
    if (mounted) loadConversations();
  }

  Future<void> startSupport() async {
    try {
      final result = asMap(await api.post('/chat/support'));
      final conversation = asMap(result['data']);
      if (conversation.isNotEmpty && mounted) {
        setState(() {
          conversations.removeWhere((item) => item['id'] == conversation['id']);
          conversations.insert(0, conversation);
        });
        await openConversation(conversation);
      }
    } catch (exception) {
      if (mounted) toast(context, readableError(exception));
    }
  }

  Future<void> sendAssistantPrompt() async {
    final message = assistantDraft.text.trim();
    if (message.isEmpty || sendingDraft) return;
    setState(() => sendingDraft = true);
    try {
      final result = asMap(await api.post('/chat/assistant'));
      final conversation = asMap(result['data']);
      if (conversation.isEmpty || !mounted) return;
      assistantDraft.clear();
      await openConversation(conversation, initialMessage: message);
    } catch (exception) {
      if (mounted) toast(context, readableError(exception));
    } finally {
      if (mounted) setState(() => sendingDraft = false);
    }
  }

  Future<void> startDirect(Map<String, dynamic> contact) async {
    try {
      final result = asMap(
        await api.post('/chat/conversations', body: {'user_id': contact['id']}),
      );
      search.clear();
      final conversation = asMap(result['data']);
      if (conversation.isNotEmpty && mounted)
        await openConversation(conversation);
    } catch (exception) {
      if (mounted) toast(context, readableError(exception));
    }
  }

  Future<void> openConversation(
    Map<String, dynamic> conversation, {
    String? initialMessage,
  }) async {
    await Navigator.push<void>(
      context,
      MaterialPageRoute<void>(
        builder: (_) => ChatConversationPage(
          conversation: conversation,
          initialMessage: initialMessage,
        ),
      ),
    );
    if (mounted) loadConversations();
  }

  Future<void> deleteConversation(Map<String, dynamic> conversation) async {
    final id = conversation['id']?.toString();
    if (id == null || deletingConversationIds.contains(id)) return;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xóa cuộc trò chuyện?'),
        content: Text(
          conversation['type'] == 'assistant'
              ? 'Lịch sử và ảnh của cuộc trò chuyện AI sẽ bị xóa. Phiếu đã gửi vẫn được giữ.'
              : 'Cuộc trò chuyện sẽ bị ẩn khỏi danh sách của bạn. Tin nhắn mới có thể làm nó xuất hiện lại.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Xóa'),
          ),
        ],
      ),
    );
    if (!mounted || confirmed != true) return;
    setState(() => deletingConversationIds.add(id));
    try {
      await api.delete('/chat/conversations/$id');
      if (!mounted) return;
      setState(
        () => conversations.removeWhere((item) => item['id']?.toString() == id),
      );
      await loadConversations();
    } catch (exception) {
      if (mounted) toast(context, readableError(exception));
    } finally {
      if (mounted) setState(() => deletingConversationIds.remove(id));
    }
  }

  String subtitle(Map<String, dynamic> conversation) {
    final ticket = asMap(conversation['ticket']);
    if (ticket.isNotEmpty) return 'Phiếu ${ticket['ticket_number'] ?? ''}';
    return switch (conversation['type']) {
      'assistant' => 'Trợ lý AI',
      'support' => 'Hỗ trợ Helpdesk',
      _ => 'Trò chuyện riêng',
    };
  }

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final canSearch = [
      'admin',
      'staff',
    ].contains(AppScope.stateOf(context).user?['role']?.toString());
    final searchQuery = search.text.trim().toLowerCase();
    final searchingForContact = canSearch && searchQuery.length >= 2;
    final visibleConversations = canSearch || searchQuery.isEmpty
        ? conversations
        : conversations.where((conversation) {
            final ticket = asMap(conversation['ticket']);
            final last = asMap(conversation['last_message']);
            final text = [
              conversation['title'],
              last['body'],
              ticket['title'],
              ticket['ticket_number'],
            ].whereType<Object>().join(' ').toLowerCase();
            return text.contains(searchQuery);
          }).toList();
    return Scaffold(
      appBar: AppBar(
        title: const Text('Tin nhắn'),
        actions: [
          if (Platform.isAndroid) _VoiceButton(api: api),
          IconButton(
            tooltip: 'Tải lại',
            onPressed: loading ? null : loadConversations,
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
            child: Column(
              children: [
                InkWell(
                  borderRadius: BorderRadius.circular(14),
                  onTap: openAssistantHistory,
                  child: Ink(
                    height: 50,
                    padding: const EdgeInsets.symmetric(horizontal: 14),
                    decoration: BoxDecoration(
                      color: colors.primaryContainer,
                      borderRadius: BorderRadius.circular(14),
                    ),
                    child: Row(
                      children: [
                        Icon(Icons.auto_awesome_rounded, color: colors.primary),
                        const SizedBox(width: 10),
                        const Expanded(child: Text('Trợ lý AI')),
                        Icon(
                          Icons.chevron_right_rounded,
                          color: colors.primary,
                        ),
                      ],
                    ),
                  ),
                ),
                if (!canSearch) ...[
                  const SizedBox(height: 8),
                  InkWell(
                    borderRadius: BorderRadius.circular(14),
                    onTap: startSupport,
                    child: Ink(
                      height: 50,
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      decoration: BoxDecoration(
                        color: colors.secondaryContainer,
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: Row(
                        children: [
                          Icon(
                            Icons.support_agent_rounded,
                            color: colors.primary,
                          ),
                          const SizedBox(width: 10),
                          const Expanded(
                            child: Text('Nhắn nhân viên xử lý'),
                          ),
                          Icon(
                            Icons.chevron_right_rounded,
                            color: colors.primary,
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
                if (true) ...[
                  const SizedBox(height: 10),
                  TextField(
                    controller: search,
                    keyboardType: TextInputType.emailAddress,
                    decoration: InputDecoration(
                      hintText: (canSearch
                          ? 'Tìm email hoặc số điện thoại'
                          : 'Tìm cuộc trò chuyện'),
                      prefixIcon: const Icon(Icons.search_rounded),
                      suffixIcon: searching
                          ? const Padding(
                              padding: EdgeInsets.all(14),
                              child: SizedBox(
                                width: 18,
                                height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                ),
                              ),
                            )
                          : null,
                      isDense: true,
                      filled: true,
                      contentPadding: const EdgeInsets.symmetric(vertical: 11),
                      border: OutlineInputBorder(
                        borderRadius: BorderRadius.circular(14),
                      ),
                    ),
                  ),
                ],
              ],
            ),
          ),
          if (searchingForContact && contacts.isNotEmpty)
            const Padding(
              padding: EdgeInsets.fromLTRB(20, 2, 20, 4),
              child: Align(
                alignment: Alignment.centerLeft,
                child: Text('Kết quả'),
              ),
            ),
          if (searchingForContact)
            Expanded(
              child: contacts.isEmpty && !searching
                  ? const Center(child: Text('Không tìm thấy người dùng'))
                  : ListView.separated(
                      padding: const EdgeInsets.fromLTRB(12, 2, 12, 12),
                      itemCount: contacts.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 2),
                      itemBuilder: (context, index) {
                        final contact = contacts[index];
                        final name =
                            contact['name']?.toString() ?? 'Người dùng';
                        return Card(
                          margin: EdgeInsets.zero,
                          child: ListTile(
                            dense: true,
                            visualDensity: VisualDensity.compact,
                            leading: UserAvatar(
                              user: contact,
                              api: api,
                              radius: 19,
                            ),
                            title: Text(
                              name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                            subtitle: Text(
                              contact['email']?.toString() ??
                                  contact['phone']?.toString() ??
                                  '',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                            ),
                            trailing: Text(
                              roleLabel(contact['role']),
                              style: TextStyle(
                                color: colors.primary,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            onTap: () => startDirect(contact),
                          ),
                        );
                      },
                    ),
            )
          else
            Expanded(
              child: RefreshIndicator(
                onRefresh: loadConversations,
                child: loading
                    ? ListView(
                        children: const [
                          SizedBox(height: 210),
                          Center(child: CircularProgressIndicator()),
                        ],
                      )
                    : error != null
                    ? ListView(
                        children: [
                          const SizedBox(height: 90),
                          Center(
                            child: Text(error!, textAlign: TextAlign.center),
                          ),
                          Center(
                            child: TextButton.icon(
                              onPressed: loadConversations,
                              icon: const Icon(Icons.refresh_rounded),
                              label: const Text('Thử lại'),
                            ),
                          ),
                        ],
                      )
                    : conversations.isEmpty
                    ? ListView(
                        children: const [
                          SizedBox(height: 120),
                          Center(child: Icon(Icons.forum_outlined, size: 36)),
                          SizedBox(height: 8),
                          Center(child: Text('Chưa có tin nhắn')),
                        ],
                      )
                    : ListView.separated(
                        padding: const EdgeInsets.fromLTRB(12, 4, 12, 18),
                        itemCount: visibleConversations.length,
                        separatorBuilder: (_, _) => const SizedBox(height: 3),
                        itemBuilder: (context, index) {
                          final conversation = visibleConversations[index];
                          final last = asMap(conversation['last_message']);
                          final unreadCount =
                              int.tryParse(
                                conversation['unread_count']?.toString() ?? '',
                              ) ??
                              0;
                          final title =
                              conversation['title']?.toString() ?? 'Tin nhắn';
                          final id = conversation['id']?.toString();
                          final showMenu =
                              Platform.isAndroid ||
                              Platform.isIOS ||
                              hoveredConversationId == id;
                          return MouseRegion(
                            onEnter: (_) =>
                                setState(() => hoveredConversationId = id),
                            onExit: (_) {
                              if (hoveredConversationId == id) {
                                setState(() => hoveredConversationId = null);
                              }
                            },
                            child: Card(
                              margin: EdgeInsets.zero,
                              clipBehavior: Clip.antiAlias,
                              color: unreadCount > 0
                                  ? colors.errorContainer.withValues(alpha: .18)
                                  : colors.surface,
                              child: ListTile(
                                dense: true,
                                visualDensity: VisualDensity.compact,
                                leading: conversation['type'] == 'direct'
                                    ? UserAvatar(
                                        user:
                                            asRows(conversation['participants'])
                                                .firstOrNull ??
                                            {'name': title},
                                        api: api,
                                      )
                                    : CircleAvatar(
                                        radius: 20,
                                        backgroundColor:
                                            colors.secondaryContainer,
                                        child: Icon(
                                          conversation['type'] == 'assistant'
                                              ? Icons.auto_awesome_rounded
                                              : conversation['type'] == 'ticket'
                                              ? Icons
                                                    .confirmation_number_outlined
                                              : Icons.person_outline_rounded,
                                          size: 20,
                                        ),
                                      ),
                                title: Text(
                                  title,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontWeight: unreadCount > 0
                                        ? FontWeight.w800
                                        : FontWeight.w500,
                                  ),
                                ),
                                subtitle: Text(
                                  last['body']?.toString() ??
                                      subtitle(conversation),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: TextStyle(
                                    fontWeight: unreadCount > 0
                                        ? FontWeight.w600
                                        : FontWeight.w400,
                                    color: unreadCount > 0
                                        ? colors.onSurface
                                        : colors.onSurfaceVariant,
                                  ),
                                ),
                                trailing: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    if (unreadCount > 0)
                                      SizedBox.square(
                                        dimension: 24,
                                        child: DecoratedBox(
                                          decoration: BoxDecoration(
                                            color: colors.error,
                                            shape: BoxShape.circle,
                                            boxShadow: [
                                              BoxShadow(
                                                color: colors.error.withValues(
                                                  alpha: .22,
                                                ),
                                                blurRadius: 8,
                                                offset: const Offset(0, 3),
                                              ),
                                            ],
                                          ),
                                          child: Center(
                                            child: Text(
                                              unreadCount > 9
                                                  ? '9+'
                                                  : '$unreadCount',
                                              style: const TextStyle(
                                                color: Colors.white,
                                                fontSize: 10,
                                                fontWeight: FontWeight.w800,
                                              ),
                                            ),
                                          ),
                                        ),
                                      ),
                                    AnimatedOpacity(
                                      opacity: showMenu ? 1 : 0,
                                      duration: const Duration(
                                        milliseconds: 140,
                                      ),
                                      child: IgnorePointer(
                                        ignoring: !showMenu,
                                        child: PopupMenuButton<String>(
                                          tooltip: 'Tùy chọn cuộc trò chuyện',
                                          enabled:
                                              id != null &&
                                              !deletingConversationIds.contains(
                                                id,
                                              ),
                                          icon: const Icon(
                                            Icons.more_horiz_rounded,
                                          ),
                                          onSelected: (action) {
                                            if (action == 'open') {
                                              openConversation(conversation);
                                            } else if (action == 'delete') {
                                              deleteConversation(conversation);
                                            }
                                          },
                                          itemBuilder: (_) => const [
                                            PopupMenuItem(
                                              value: 'open',
                                              child: Text('Mở cuộc trò chuyện'),
                                            ),
                                            PopupMenuItem(
                                              value: 'delete',
                                              child: Text('Xóa khỏi danh sách'),
                                            ),
                                          ],
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                                onTap: () => openConversation(conversation),
                              ),
                            ),
                          );
                        },
                      ),
              ),
            ),
          if (!searchingForContact)
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
                child: Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: assistantDraft,
                        style: const TextStyle(fontSize: 17),
                        minLines: 1,
                        maxLines: 3,
                        textInputAction: TextInputAction.send,
                        onSubmitted: (_) => sendAssistantPrompt(),
                        decoration: InputDecoration(
                          hintText: 'Nhắn Trợ lý Helpdesk...',
                          prefixIcon: const Icon(Icons.auto_awesome_rounded),
                          filled: true,
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(22),
                          ),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    IconButton.filled(
                      tooltip: 'Gửi tin nhắn',
                      onPressed: sendingDraft ? null : sendAssistantPrompt,
                      icon: sendingDraft
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            )
                          : const Icon(Icons.send_rounded),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class AssistantHistoryPage extends StatefulWidget {
  const AssistantHistoryPage({super.key, required this.api});
  final ApiClient api;

  @override
  State<AssistantHistoryPage> createState() => _AssistantHistoryPageState();
}

class _AssistantHistoryPageState extends State<AssistantHistoryPage> {
  final search = TextEditingController();
  final chats = <Map<String, dynamic>>[];
  final deleting = <Object>{};
  Timer? debounce;
  int version = 0;
  int page = 0;
  int? retentionDays;
  bool loading = true;
  bool starting = false;
  bool more = false;
  String? error;

  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void dispose() {
    debounce?.cancel();
    search.dispose();
    super.dispose();
  }

  Future<void> load({bool next = false}) async {
    if (next && loading) return;
    final request = ++version;
    final nextPage = next ? page + 1 : 1;
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final result = asMap(await widget.api.get('/chat/assistant', query: {
        'q': search.text.trim(),
        'page': nextPage,
      }));
      if (!mounted || version != request) return;
      setState(() {
        if (!next) chats.clear();
        final ids = chats.map((chat) => chat['id']).toSet();
        chats.addAll(asRows(result).where((chat) => ids.add(chat['id'])));
        page = nextPage;
        more = result['more'] == true;
        retentionDays = int.tryParse(result['retention_days']?.toString() ?? '');
      });
    } catch (failure) {
      if (mounted && version == request) setState(() => error = readableError(failure));
    } finally {
      if (mounted && version == request) setState(() => loading = false);
    }
  }

  void searchChanged(String _) {
    debounce?.cancel();
    version++;
    setState(() {
      chats.clear();
      page = 0;
      more = false;
      loading = true;
      error = null;
    });
    debounce = Timer(const Duration(milliseconds: 280), () => load());
  }

  Future<void> openChat(Map<String, dynamic> chat) async {
    await Navigator.of(context).push<void>(MaterialPageRoute(
      builder: (_) => ChatConversationPage(conversation: chat),
    ));
    if (mounted) await load();
  }

  Future<void> newChat() async {
    setState(() => starting = true);
    try {
      final result = asMap(await widget.api.post('/chat/assistant'));
      final chat = asMap(result['data']);
      if (mounted && chat['id'] != null) await openChat(chat);
    } catch (failure) {
      if (mounted) toast(context, readableError(failure));
    } finally {
      if (mounted) setState(() => starting = false);
    }
  }

  Future<void> removeChat(Object id) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xóa cuộc trò chuyện?'),
        content: const Text('Lịch sử và ảnh của cuộc trò chuyện sẽ bị xóa. Phiếu đã gửi vẫn được giữ.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Hủy')),
          FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Xóa')),
        ],
      ),
    );
    if (!mounted || confirmed != true) return;
    setState(() => deleting.add(id));
    try {
      await widget.api.delete('/chat/conversations/$id');
      if (mounted) await load();
    } catch (failure) {
      if (mounted) toast(context, readableError(failure));
    } finally {
      if (mounted) setState(() => deleting.remove(id));
    }
  }

  String groupFor(Map<String, dynamic> chat) {
    final day = _vietnamDateTime(chat['last_activity_at']);
    if (day == null) return 'Trước đó';
    final days = DateUtils.dateOnly(_vietnamNow()).difference(DateUtils.dateOnly(day)).inDays;
    return switch (days) {
      <= 0 => 'Hôm nay',
      1 => 'Hôm qua',
      <= 7 => '7 ngày qua',
      <= 30 => '30 ngày qua',
      _ => 'Trước đó',
    };
  }

  Widget chatCard(Map<String, dynamic> chat) {
    final ticket = asMap(chat['ticket']);
    final id = chat['id'];
    final voice = chat['channel'] == 'voice';
    final status = switch (chat['status']) {
      'ACTIVE' => 'Tiếp tục',
      'ESCALATED' => 'Đã gửi phiếu',
      'RESOLVED' => 'Đã giải quyết',
      'CANCELLED' => 'Đã hủy',
      'EXPIRED' => 'Hết hạn',
      _ => 'Xem lại',
    };
    final time = displayDateTime(chat['last_activity_at']);
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          ListTile(
            leading: CircleAvatar(
              child: Icon(voice ? Icons.graphic_eq : Icons.chat_bubble_outline),
            ),
            title: Text(chat['title']?.toString() ?? 'Trợ lý Helpdesk',
                maxLines: 2, overflow: TextOverflow.ellipsis),
            subtitle: Text([status, voice ? 'Có thoại' : 'Chat', if (time.isNotEmpty) time].join(' · ')),
            onTap: () => openChat(chat),
            trailing: IconButton(
              onPressed: id == null || deleting.contains(id) ? null : () => removeChat(id),
              tooltip: 'Xóa cuộc trò chuyện',
              icon: const Icon(Icons.close_rounded),
            ),
          ),
          if (ticket['id'] != null)
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 12, end: 8),
              child: TextButton.icon(
                onPressed: () => Navigator.of(context).push<void>(MaterialPageRoute(
                  builder: (_) => TicketDetailPage(ticket: ticket),
                )),
                icon: const Icon(Icons.receipt_long_outlined, size: 18),
                label: Text('Xem phiếu ' + (ticket['ticket_number']?.toString() ?? '')),
              ),
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Lịch sử hỗ trợ AI')),
      body: SafeArea(
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  FilledButton.icon(
                    onPressed: starting ? null : newChat,
                    icon: const Icon(Icons.add_rounded),
                    label: const Text('Cuộc trò chuyện mới'),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: search,
                    onChanged: searchChanged,
                    maxLength: 120,
                    decoration: const InputDecoration(
                      hintText: 'Tìm sự cố hoặc mã phiếu',
                      prefixIcon: Icon(Icons.search_rounded),
                      counterText: '',
                    ),
                  ),
                ],
              ),
            ),
            Expanded(
              child: RefreshIndicator(
                onRefresh: load,
                child: ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  children: [
                    for (var index = 0; index < chats.length; index++) ...[
                      if (index == 0 || groupFor(chats[index]) != groupFor(chats[index - 1]))
                        Padding(
                          padding: const EdgeInsets.fromLTRB(2, 8, 2, 6),
                          child: Text(groupFor(chats[index]), style: theme.textTheme.titleSmall),
                        ),
                      chatCard(chats[index]),
                    ],
                    if (loading)
                      const Center(child: Padding(
                        padding: EdgeInsets.all(24),
                        child: CircularProgressIndicator(),
                      ))
                    else if (error != null) ...[
                      Text(error!, textAlign: TextAlign.center),
                      TextButton(onPressed: () => load(next: chats.isNotEmpty), child: const Text('Thử lại')),
                    ] else if (chats.isEmpty)
                      Padding(
                        padding: const EdgeInsets.all(28),
                        child: Text(search.text.trim().isEmpty
                            ? 'Chưa có lịch sử hỗ trợ.'
                            : 'Không tìm thấy cuộc trò chuyện.',
                            textAlign: TextAlign.center),
                      )
                    else if (more)
                      TextButton(onPressed: () => load(next: true), child: const Text('Tải thêm')),
                  ],
                ),
              ),
            ),
            if (retentionDays != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 6, 16, 10),
                child: Text(
                  'Lịch sử được xóa sau $retentionDays ngày kể từ khi đóng phiên.',
                  textAlign: TextAlign.center,
                  style: theme.textTheme.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }
}

class ChatConversationPage extends StatefulWidget {
  const ChatConversationPage({
    super.key,
    required this.conversation,
    this.initialMessage,
  });
  final Map<String, dynamic> conversation;
  final String? initialMessage;

  @override
  State<ChatConversationPage> createState() => _ChatConversationPageState();
}

class _ChatConversationPageState extends State<ChatConversationPage> {
  final input = TextEditingController();
  final assistantSendId = AssistantSendId();
  final scroll = ScrollController();
  final List<Map<String, dynamic>> messages = [];
  Timer? pollTimer;
  bool loading = true;
  bool sending = false;
  XFile? selectedImage;
  String? assistantStatus;
  String? locationLabel;
  Map<String, dynamic> confirmRoom = {};

  void applyAssistantSnapshot(Map<String, dynamic> result) {
    final status = asMap(result['session'])['status']?.toString();
    if (status != null) assistantStatus = status;
    if (result.containsKey('location_label')) locationLabel = result['location_label']?.toString();
    if (result.containsKey('confirm_room')) confirmRoom = asMap(result['confirm_room']);
  }

  bool get closedAssistant =>
      widget.conversation['type'] == 'assistant' &&
      assistantStatus != null &&
      assistantStatus != 'ACTIVE';

  ApiClient get api => AppScope.stateOf(context).api;
  int get lastId => messages.isEmpty
      ? 0
      : (int.tryParse(messages.last['id']?.toString() ?? '') ?? 0);

  bool get _canPollMessages {
    final routeIsCurrent = ModalRoute.of(context)?.isCurrent ?? true;
    final appIsResumed =
        WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed;
    return routeIsCurrent && appIsResumed;
  }

  @override
  void initState() {
    super.initState();
    assistantStatus = widget.conversation['status']?.toString();
    fetchMessages().then((_) {
      if (!mounted || widget.initialMessage == null) return;
      input.text = widget.initialMessage!;
      send();
    });
    pollTimer = Timer.periodic(const Duration(seconds: 5), (_) {
      if (_canPollMessages) fetchMessages();
    });
  }

  @override
  void dispose() {
    pollTimer?.cancel();
    input.dispose();
    scroll.dispose();
    super.dispose();
  }

  Future<void> fetchMessages() async {
    try {
      final id = widget.conversation['id'];
      final result = await api.get(
        '/chat/conversations/$id/messages',
        query: {
          if (lastId > 0) 'after_id': lastId,
          if (widget.conversation['type'] == 'assistant') 'include_location': 1,
        },
      );
      final rows = asRows(result);
      if (!mounted) return;
      setState(() => applyAssistantSnapshot(asMap(result)));
      if (rows.isNotEmpty) {
        setState(() => messages.addAll(rows));
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (scroll.hasClients) {
            scroll.animateTo(
              scroll.position.maxScrollExtent,
              duration: const Duration(milliseconds: 180),
              curve: Curves.easeOut,
            );
          }
        });
      }
    } catch (exception) {
      if (mounted && loading) toast(context, readableError(exception));
    } finally {
      if (mounted && loading) setState(() => loading = false);
    }
  }

  Future<void> send({String? roomCode, String? confirmLabel, String? prompt}) async {
    final automatic = roomCode != null || prompt != null;
    final body = roomCode != null ? 'Xác nhận phòng $roomCode.' : prompt ?? input.text.trim();
    final image = automatic ? null : selectedImage;
    if ((body.isEmpty && image == null) || sending || closedAssistant) return;
    final clientId = widget.conversation['type'] == 'assistant'
        ? assistantSendId.forPayload(body, image?.path, confirmLabel: confirmLabel)
        : null;
    setState(() => sending = true);
    if (!automatic) input.clear();
    try {
      final result = asMap(
        image == null
            ? await api.post(
          '/chat/conversations/${widget.conversation['id']}/messages',
          body: {'body': body, if (clientId != null) 'client_id': clientId, if (confirmLabel != null) 'confirm_label': confirmLabel},
              )
            : await api.upload(
                '/chat/conversations/${widget.conversation['id']}/messages',
                fields: {'body': body, if (clientId != null) 'client_id': clientId},
                files: {
                  'image': [image],
                },
        ),
      );
      final sent = asMap(result['data']);
      final assistant = asMap(result['assistant']);
      assistantSendId.clear();
      if (mounted) {
        setState(() {
          if (!automatic) selectedImage = null;
          applyAssistantSnapshot(result);
          final existingIds = messages.map((row) => row['id']?.toString()).toSet();
          for (final row in [sent, assistant]) {
            if (row.isNotEmpty && existingIds.add(row['id']?.toString())) {
              messages.add(row);
            }
          }
          messages.sort((first, second) {
            final firstId = int.tryParse(first['id']?.toString() ?? '') ?? 0;
            final secondId = int.tryParse(second['id']?.toString() ?? '') ?? 0;
            return firstId.compareTo(secondId);
          });
        });
        WidgetsBinding.instance.addPostFrameCallback((_) {
          if (scroll.hasClients) {
            scroll.animateTo(
              scroll.position.maxScrollExtent,
              duration: const Duration(milliseconds: 180),
              curve: Curves.easeOut,
            );
          }
        });
      }
    } catch (exception) {
      if (!mounted) return;
      if (!automatic && input.text.isEmpty) input.text = body;
      if (mounted) toast(context, readableError(exception));
      if (confirmLabel != null && exception is ApiException && exception.statusCode == 409) {
        await fetchMessages();
      }
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  Future<void> closeAssistant(String status) async {
    if (sending || closedAssistant) return;
    Map<String, dynamic>? extra;
    if (status == 'RESOLVED') {
      final last = messages.lastOrNull;
      final knowledge = asMap(asMap(last?['metadata'])['knowledge']);
      extra = await showDialog<Map<String, dynamic>>(
        context: context,
        builder: (_) => AssistantResolutionDialog(
          message: last?['sender_type'] == 'assistant' && knowledge['lines'] is List
              && (knowledge['lines'] as List).isNotEmpty ? last : null,
        ),
      );
    } else {
      final confirmed = await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          title: const Text('Hủy phiên hỗ trợ?'),
          content: const Text('Lịch sử vẫn được giữ để bạn xem lại.'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Quay lại')),
            FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Xác nhận hủy')),
          ],
        ),
      );
      if (confirmed == true) extra = {};
    }
    if (extra == null || !mounted || sending || closedAssistant) return;
    setState(() => sending = true);
    try {
      final result = asMap(await api.post('/chat/conversations/${widget.conversation['id']}/close', body: {'status': status, ...extra}));
      if (mounted) setState(() {
        assistantStatus = result['status']?.toString() ?? status;
        confirmRoom = {};
        selectedImage = null;
      });
    } catch (error) {
      if (mounted) toast(context, readableError(error));
      await fetchMessages();
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  Future<void> reportAssistant() async {
    if (sending || closedAssistant) return;
    if (lastId == 0) {
      toast(context, 'Hãy mô tả sự cố trước khi tạo phiếu.');
      return;
    }
    setState(() => sending = true);
    try {
      final saved = asMap(await api.get('/chat/assistant/draft', query: {'ai_conversation_id': widget.conversation['id']}));
      if (!mounted) return;
      await Navigator.push<void>(context, MaterialPageRoute<void>(builder: (_) => TicketCreatePage(
        api: api,
        draft: {
          ...saved, 'ai_conversation_id': widget.conversation['id'].toString(),
          'title': saved['ai_title'], 'description': saved['ai_description'],
          'category_id': saved['ai_category_id'],
          if (saved['voice_room_id'] != null) 'room_id': saved['voice_room_id'],
        },
      )));
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => sending = false);
    }
  }

  Future<void> selectChatImage() async {
    try {
      final image = await ImagePicker().pickImage(
        source: ImageSource.gallery,
        imageQuality: 82,
        maxWidth: 1800,
      );
      if (image != null && await File(image.path).length() > 5 * 1024 * 1024) {
        if (mounted) toast(context, 'Ảnh phải nhỏ hơn 5 MB.');
        return;
      }
      if (image != null && mounted) setState(() => selectedImage = image);
    } catch (exception) {
      if (mounted)
        toast(context, 'Không chọn được ảnh: ${readableError(exception)}');
    }
  }

  String get title => widget.conversation['title']?.toString() ?? 'Tin nhắn';

  @override
  Widget build(BuildContext context) {
    final myId = AppScope.stateOf(context).user?['id']?.toString();
    final myRole = AppScope.stateOf(context).user?['role']?.toString();
    final colors = Theme.of(context).colorScheme;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final ticket = asMap(widget.conversation['ticket']);
    final compactAssistant = MediaQuery.viewInsetsOf(context).bottom > 0
        || MediaQuery.sizeOf(context).height < 500;
    String messageTime(dynamic value) {
      final date = _vietnamDateTime(value);
      if (date == null) return '';
      return '${date.hour.toString().padLeft(2, '0')}:${date.minute.toString().padLeft(2, '0')}';
    }

    String messageDateLabel(DateTime date) {
      final day = DateUtils.dateOnly(date);
      final today = DateUtils.dateOnly(_vietnamNow());
      final dayOffset = today.difference(day).inDays;
      final time =
          date.hour.toString().padLeft(2, '0') +
          ':' +
          date.minute.toString().padLeft(2, '0');
      const weekdays = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
      final weekday = weekdays[date.weekday - 1];
      if (dayOffset == 0) return time;
      if (dayOffset == 1) return time + ' Hôm qua';
      if (dayOffset < 7) return time + ' ' + weekday;
      return time +
          ' ' +
          weekday +
          ' ' +
          date.day.toString().padLeft(2, '0') +
          '/' +
          date.month.toString().padLeft(2, '0') +
          '/' +
          date.year.toString();
    }

    return Scaffold(
      appBar: AppBar(
        actions: [
          if (compactAssistant && !closedAssistant && (widget.conversation['type'] == 'assistant' || selectedImage != null))
            PopupMenuButton<String>(
              tooltip: widget.conversation['type'] == 'assistant' ? 'Thao tác trợ lý' : 'Tùy chọn tin nhắn',
              enabled: !sending,
              onSelected: (action) {
                switch (action) {
                  case 'remove-image':
                    setState(() => selectedImage = null);
                    break;
                  case 'confirm':
                    if (confirmRoom['code'] != null && confirmRoom['label'] != null) {
                      send(roomCode: confirmRoom['code'].toString(), confirmLabel: confirmRoom['label'].toString());
                    }
                    break;
                  case 'next':
                    send(prompt: 'Vẫn gặp sự cố. Hãy hướng dẫn bước tiếp theo.');
                    break;
                  case 'report':
                    reportAssistant();
                    break;
                  default:
                    closeAssistant(action);
                }
              },
              itemBuilder: (_) => [
                if (selectedImage != null)
                  const PopupMenuItem(value: 'remove-image', child: Text('Bỏ ảnh đã chọn')),
                if (widget.conversation['type'] == 'assistant') ...[
                  if (confirmRoom['code'] != null && confirmRoom['label'] != null)
                    PopupMenuItem(value: 'confirm', child: Text('Xác nhận · ${confirmRoom['label']}')),
                  const PopupMenuItem(value: 'next', child: Text('Bước tiếp theo')),
                  const PopupMenuItem(value: 'RESOLVED', child: Text('Đã giải quyết')),
                  if (['student', 'teacher', 'staff'].contains(myRole))
                    const PopupMenuItem(value: 'report', child: Text('Báo sự cố')),
                  const PopupMenuItem(value: 'CANCELLED', child: Text('Hủy phiên')),
                ],
              ],
            ),
          if (Platform.isAndroid &&
              widget.conversation['type'] == 'assistant' &&
              !closedAssistant)
            _VoiceButton(
              api: api,
              conversationId: widget.conversation['id'].toString(),
            ),
        ],
        title: Row(
          children: [
            if (widget.conversation['type'] == 'direct') ...[
              UserAvatar(
                user:
                    asRows(widget.conversation['participants']).firstOrNull ??
                    {'name': title},
                api: api,
                radius: 18,
              ),
              const SizedBox(width: 10),
            ],
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, maxLines: 1, overflow: TextOverflow.ellipsis),
                  if (ticket.isNotEmpty)
                    Text(
                      ticket['ticket_number']?.toString() ?? 'Phiếu hỗ trợ',
                      style: Theme.of(context).textTheme.labelSmall,
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
      body: Column(
        children: [
          Expanded(
            child: loading
                ? const Center(child: CircularProgressIndicator())
                : messages.isEmpty
                ? const Center(child: Text('Gửi tin nhắn đầu tiên'))
                : ListView.builder(
                    controller: scroll,
                    padding: const EdgeInsets.all(16),
                    itemCount: messages.length,
                    itemBuilder: (context, index) {
                      final message = messages[index];
                      final createdAt = _vietnamDateTime(message['created_at']);
                      final previousCreatedAt = index > 0
                          ? _vietnamDateTime(messages[index - 1]['created_at'])
                          : null;
                      final showDateDivider =
                          createdAt != null &&
                          (index == 0 ||
                              previousCreatedAt == null ||
                              !DateUtils.isSameDay(
                                createdAt,
                                previousCreatedAt,
                              ) ||
                              createdAt
                                      .difference(previousCreatedAt)
                                      .inMinutes >=
                                  5);
                      final type = message['sender_type']?.toString();
                      final own = message['user_id']?.toString() == myId;
                      final system = type == 'system';
                      final assistant = type == 'assistant';
                      final sender = asMap(message['sender']);
                      final senderRole = sender['role']?.toString() ?? '';
                      final senderRoleLabel = switch (senderRole) {
                        'student' => 'Sinh viên',
                        'teacher' => 'Giảng viên',
                        'staff' => 'Nhân viên kỹ thuật',
                        'admin' => 'Quản lý',
                        _ => 'Người dùng',
                      };
                      final senderLabel = system
                          ? ''
                          : assistant
                          ? 'Trợ lý Helpdesk'
                          : own
                          ? 'Bạn'
                          : '${sender['name'] ?? 'Người gửi'} · $senderRoleLabel';
                      final metadata = asMap(message['metadata']);
                      final alignment = system
                          ? Alignment.center
                          : own
                          ? Alignment.centerRight
                          : Alignment.centerLeft;
                      final background = system
                          ? colors.primaryContainer.withValues(alpha: .62)
                          : assistant
                          ? colors.tertiaryContainer
                          : colors.surfaceContainerHighest;
                      final foreground = system
                          ? colors.onSurfaceVariant
                          : own
                          ? colors.onPrimary
                          : assistant
                          ? colors.onTertiaryContainer
                          : colors.onSurface;
                      return Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (showDateDivider && createdAt != null)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 8),
                              child: Text(
                                messageDateLabel(createdAt!),
                                style: TextStyle(
                                  color: colors.onSurfaceVariant,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                            ),
                          Align(
                            alignment: alignment,
                            child: IntrinsicWidth(
                              child: Container(
                                width: metadata['image_url'] != null
                                    ? math.min(
                                        252.0,
                                        MediaQuery.sizeOf(context).width * .82,
                                      )
                                    : null,
                                constraints: BoxConstraints(
                                  maxWidth:
                                      MediaQuery.sizeOf(context).width * .82,
                                ),
                                margin: const EdgeInsets.symmetric(vertical: 6),
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 15,
                                  vertical: 12,
                                ),
                                decoration: BoxDecoration(
                                  color: own ? null : background,
                                  gradient: own
                                      ? LinearGradient(
                                          begin: Alignment.topLeft,
                                          end: Alignment.bottomRight,
                                          colors: [
                                            colors.primary,
                                            Color.lerp(
                                                  colors.primary,
                                                  const Color(0xFF087DBB),
                                                  .28,
                                                ) ??
                                                colors.primary,
                                          ],
                                        )
                                      : null,
                                  borderRadius: BorderRadius.only(
                                    topLeft: const Radius.circular(19),
                                    topRight: const Radius.circular(19),
                                    bottomLeft: Radius.circular(own ? 19 : 6),
                                    bottomRight: Radius.circular(own ? 6 : 19),
                                  ),
                                  border: Border.all(
                                    color: system
                                        ? colors.primary.withValues(alpha: .12)
                                        : own
                                        ? Colors.white.withValues(alpha: .12)
                                        : colors.outlineVariant.withValues(
                                            alpha: isDark ? .42 : .55,
                                          ),
                                  ),
                                  boxShadow: [
                                    BoxShadow(
                                      color:
                                          (own ? colors.primary : Colors.black)
                                              .withValues(
                                                alpha: isDark ? .12 : .055,
                                              ),
                                      blurRadius: 12,
                                      offset: const Offset(0, 4),
                                    ),
                                  ],
                                ),
                                child: Column(
                                  crossAxisAlignment: system
                                      ? CrossAxisAlignment.center
                                      : CrossAxisAlignment.start,
                                  children: [
                                    if (assistant)
                                      Icon(
                                        Icons.auto_awesome_rounded,
                                        size: 14,
                                        color: foreground,
                                      ),
                                    if (!system)
                                      Padding(
                                        padding: const EdgeInsets.only(
                                          bottom: 5,
                                        ),
                                        child: Text(
                                          senderLabel,
                                          style: TextStyle(
                                            color: foreground.withValues(
                                              alpha: .78,
                                            ),
                                            fontSize: 12,
                                            fontWeight: FontWeight.w700,
                                          ),
                                        ),
                                      ),
                                    Text(
                                      message['body']?.toString() ?? '',
                                      style: TextStyle(
                                        color: foreground,
                                        fontSize: 16,
                                        height: 1.38,
                                        fontWeight: system
                                            ? FontWeight.w500
                                            : FontWeight.w400,
                                      ),
                                    ),
                                    if (metadata['image_url'] != null)
                                      Padding(
                                        padding: const EdgeInsets.only(top: 8),
                                        child: ClipRRect(
                                          borderRadius: BorderRadius.circular(
                                            12,
                                          ),
                                          child: InkWell(
                                            onTap: () {
                                              final photos = messages
                                                  .where(
                                                    (item) =>
                                                        asMap(
                                                          item['metadata'],
                                                        )['image_url'] !=
                                                        null,
                                                  )
                                                  .toList();
                                              final position = photos
                                                  .indexWhere(
                                                    (item) =>
                                                        item['id'] ==
                                                        message['id'],
                                                  );
                                              if (position < 0) return;
                                              Navigator.push<void>(
                                                context,
                                                MaterialPageRoute(
                                                  builder: (_) => ChatImageViewer(
                                                    urls: photos
                                                        .map(
                                                          (
                                                            item,
                                                          ) => api.resolveServerUrl(
                                                            asMap(
                                                                  item['metadata'],
                                                                )['image_url']
                                                                .toString(),
                                                          ),
                                                        )
                                                        .toList(),
                                                    headers: api
                                                        .authenticatedHeaders,
                                                    initialIndex: position,
                                                  ),
                                                ),
                                              );
                                            },
                                            child: Semantics(
                                              button: true,
                                              label: 'Mở ảnh đính kèm',
                                              child: Image.network(
                                                api.resolveServerUrl(
                                                  metadata['image_url']
                                                      .toString(),
                                                ),
                                                headers:
                                                    api.authenticatedHeaders,
                                                width: math.min(
                                                  220.0,
                                                  MediaQuery.sizeOf(context)
                                                              .width *
                                                          .82 -
                                                      32,
                                                ),
                                                fit: BoxFit.cover,
                                                errorBuilder: (_, __, ___) =>
                                                    const Text(
                                                      'Không tải được ảnh đính kèm.',
                                                    ),
                                              ),
                                            ),
                                          ),
                                        ),
                                      ),
                                    if (metadata['ticket_draft'] is Map &&
                                        [
                                          'student',
                                          'teacher',
                                          'staff',
                                        ].contains(myRole))
                                      TextButton.icon(
                                        onPressed: () => Navigator.push<void>(
                                          context,
                                          MaterialPageRoute<void>(
                                            builder: (_) => TicketCreatePage(
                                              api: api,
                                              draft: asMap(
                                                metadata['ticket_draft'],
                                              ),
                                            ),
                                          ),
                                        ),
                                        icon: const Icon(
                                          Icons.add_task_rounded,
                                          size: 17,
                                        ),
                                        label: const Text(
                                          'Tạo phiếu nhanh · điền sẵn nội dung',
                                        ),
                                        style: TextButton.styleFrom(
                                          foregroundColor: colors.primary,
                                          visualDensity: VisualDensity.compact,
                                          padding: const EdgeInsets.symmetric(
                                            horizontal: 8,
                                          ),
                                        ),
                                      ),
                                    if (metadata['ticket_id'] != null)
                                      OutlinedButton.icon(
                                        onPressed: () => Navigator.push<void>(
                                          context,
                                          MaterialPageRoute<void>(
                                            builder: (_) => TicketDetailPage(
                                              ticket: {
                                                'id': metadata['ticket_id'],
                                                'ticket_number':
                                                    metadata['ticket_number'],
                                                'title':
                                                    metadata['ticket_title'],
                                              },
                                            ),
                                          ),
                                        ),
                                        icon: const Icon(
                                          Icons.open_in_new_rounded,
                                          size: 15,
                                        ),
                                        label: Text(
                                          'Mở phiếu ${metadata['ticket_number'] ?? metadata['ticket_id']}',
                                        ),
                                        style: OutlinedButton.styleFrom(
                                          foregroundColor: colors.primary,
                                          backgroundColor: colors.surface,
                                          side: BorderSide(
                                            color: colors.primary.withValues(
                                              alpha: .45,
                                            ),
                                          ),
                                          textStyle: const TextStyle(
                                            fontSize: 13,
                                            fontWeight: FontWeight.w700,
                                          ),
                                          shape: RoundedRectangleBorder(
                                            borderRadius: BorderRadius.circular(
                                              10,
                                            ),
                                          ),
                                          minimumSize: const Size(0, 44),
                                          padding: const EdgeInsets.symmetric(
                                            horizontal: 12,
                                            vertical: 8,
                                          ),
                                        ),
                                      ),
                                    const SizedBox(height: 4),
                                    Align(
                                      alignment: system
                                          ? Alignment.center
                                          : own
                                          ? Alignment.centerRight
                                          : Alignment.centerLeft,
                                      child: Text(
                                        messageTime(message['created_at']),
                                        style: TextStyle(
                                          color: foreground.withValues(
                                            alpha: .72,
                                          ),
                                          fontSize: 12,
                                          fontWeight: FontWeight.w500,
                                        ),
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        ],
                      );
                    },
                  ),
          ),
          if (widget.conversation['type'] == 'assistant' && !closedAssistant && !compactAssistant)
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 6, 12, 0),
              child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                if (confirmRoom['code'] != null && confirmRoom['label'] != null)
                  OutlinedButton(
                    onPressed: sending ? null : () => send(roomCode: confirmRoom['code'].toString(), confirmLabel: confirmRoom['label'].toString()),
                    child: Text('Xác nhận · ${confirmRoom['label']}', maxLines: 2, overflow: TextOverflow.ellipsis),
                  )
                else if (locationLabel?.isNotEmpty == true)
                  Text(locationLabel!, maxLines: 2, overflow: TextOverflow.ellipsis),
                Wrap(spacing: 8, runSpacing: 0, children: [
                  TextButton(onPressed: sending ? null : () => closeAssistant('RESOLVED'), child: const Text('Đã giải quyết')),
                  TextButton(onPressed: sending ? null : () => send(prompt: 'Vẫn gặp sự cố. Hãy hướng dẫn bước tiếp theo.'), child: const Text('Bước tiếp theo')),
                  if (['student', 'teacher', 'staff'].contains(myRole))
                    TextButton(onPressed: sending ? null : reportAssistant, child: const Text('Báo sự cố')),
                  TextButton(onPressed: sending ? null : () => closeAssistant('CANCELLED'), child: const Text('Hủy phiên')),
                ]),
              ]),
            ),
          if (closedAssistant)
            const SafeArea(
              top: false,
              child: Padding(
                padding: EdgeInsets.all(16),
                child: Text('Phiên đã đóng · Chỉ xem lại'),
              ),
            )
          else
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 10),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (selectedImage != null && !compactAssistant)
                    Align(
                      alignment: Alignment.centerLeft,
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: 8, left: 4),
                        child: Stack(
                          clipBehavior: Clip.none,
                          children: [
                            Container(
                              width: 72,
                              height: 64,
                              clipBehavior: Clip.antiAlias,
                              decoration: BoxDecoration(
                                color: colors.surfaceContainerHighest,
                                borderRadius: BorderRadius.circular(12),
                                border: Border.all(
                                  color: colors.outlineVariant,
                                ),
                              ),
                              child: Image.file(
                                File(selectedImage!.path),
                                fit: BoxFit.cover,
                                errorBuilder: (_, _, _) =>
                                    const Icon(Icons.broken_image_outlined),
                              ),
                            ),
                            Positioned(
                              top: -7,
                              right: -7,
                              child: Material(
                                color: colors.surface,
                                shape: const CircleBorder(),
                                elevation: 2,
                                child: IconButton(
                                  tooltip: 'Bỏ ảnh đã chọn',
                                  visualDensity: VisualDensity.compact,
                                  constraints: const BoxConstraints.tightFor(
                                    width: 26,
                                    height: 26,
                                  ),
                                  padding: EdgeInsets.zero,
                                  onPressed: sending
                                      ? null
                                      : () => setState(
                                          () => selectedImage = null,
                                        ),
                                  icon: Icon(
                                    Icons.close_rounded,
                                    size: 16,
                                    color: colors.onSurfaceVariant,
                                  ),
                                ),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                      IconButton(
                        tooltip: selectedImage != null && compactAssistant ? 'Đính kèm ảnh (1 ảnh đã chọn)' : 'Đính kèm ảnh',
                        onPressed: sending ? null : selectChatImage,
                        color: colors.onSurfaceVariant,
                        icon: selectedImage != null && compactAssistant
                            ? const Badge(label: Text('1'), child: Icon(Icons.image_outlined))
                            : const Icon(Icons.image_outlined),
                      ),
                  Expanded(
                    child: TextField(
                      controller: input,
                      style: TextStyle(
                        color: colors.onSurface,
                        fontSize: 17,
                      ),
                      minLines: 1,
                      maxLines: compactAssistant ? 2 : 5,
                      maxLength: 5000,
                      onSubmitted: (_) => send(),
                      decoration: InputDecoration(
                        hintText: 'Nhập tin nhắn...',
                        counterText: '',
                        filled: true,
                        fillColor: colors.surfaceContainerHighest,
                        hintStyle: TextStyle(
                        color: colors.onSurfaceVariant,
                        fontSize: 17,
                      ),
                        border: OutlineInputBorder(
                          borderRadius: BorderRadius.circular(22),
                          borderSide: BorderSide.none,
                        ),
                        contentPadding: const EdgeInsets.symmetric(
                          horizontal: 16,
                          vertical: 12,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.filled(
                    onPressed: sending ? null : send,
                    icon: sending
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                                child: CircularProgressIndicator(
                                  strokeWidth: 2,
                                ),
                          )
                        : const Icon(Icons.send_rounded),
                  ),
                ],
              ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _AppShellState extends State<AppShell> {
  int index = 0;
  List<Widget?> pageCache = [];
  List<_NavItem> get items {
    if (widget.state.role == 'admin')
      return [
        if (widget.state.canAccessPermission('dashboard.view'))
          _NavItem('Tổng quan', Icons.dashboard_outlined, const DashboardPage()),
        if (widget.state.canAccessPermission('ticket.view')) _NavItem(
          'Phiếu',
          Icons.confirmation_number_outlined,
          const TicketListPage(mode: TicketMode.admin),
        ),
        if (widget.state.canAccessPermission('schedule.view')) _NavItem(
          'Lịch',
          Icons.calendar_month_outlined,
          const SchedulePage(isAdmin: true),
        ),
        if ([
          'category.view', 'user.view', 'team.view', 'location.view',
          'campus.view', 'report.view', 'activity.view',
        ].any(widget.state.canAccessPermission)) _NavItem(
          'Quản lý',
          Icons.manage_accounts_outlined,
          const AdminManagePage(),
        ),
        _NavItem(
          'Cài đặt',
          Icons.settings_outlined,
          ProfilePage(state: widget.state),
        ),
      ];
    if (widget.state.role == 'staff')
      return [
        if (widget.state.canAccessPermission('work.dashboard.view'))
          _NavItem('Tổng quan', Icons.dashboard_outlined, const DashboardPage()),
        if (widget.state.canAccessPermission('work.ticket.view')) _NavItem(
          'Công việc',
          Icons.build_outlined,
          const TicketListPage(mode: TicketMode.assigned),
        ),
        if (widget.state.canAccessPermission('work.schedule.view')) _NavItem(
          'Lịch',
          Icons.calendar_month_outlined,
          const SchedulePage(isAdmin: false),
        ),
        _NavItem(
          'Phiếu đã báo',
          Icons.assignment_outlined,
          const TicketListPage(mode: TicketMode.reported),
        ),
        _NavItem(
          'Cài đặt',
          Icons.settings_outlined,
          ProfilePage(state: widget.state),
        ),
      ];
    return [
      _NavItem('Tổng quan', Icons.dashboard_outlined, const DashboardPage()),
      _NavItem(
        'Phiếu của tôi',
        Icons.confirmation_number_outlined,
        const TicketListPage(mode: TicketMode.customer),
      ),
      _NavItem(
        'Báo sự cố',
        Icons.add_circle_outline,
        TicketCreatePage(api: widget.state.api, embedded: true),
      ),
      _NavItem(
        'Tin nhắn',
        Icons.chat_bubble_outline_rounded,
        ChatPage(active: index == 3),
      ),
      _NavItem(
        'Cài đặt',
        Icons.settings_outlined,
        ProfilePage(state: widget.state),
      ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final pages = items;
    final selectedIndex = index.clamp(0, pages.length - 1);
    if (pageCache.length != pages.length) {
      pageCache = List<Widget?>.filled(pages.length, null);
    }
    for (var i = 0; i < pages.length; i++) {
      if (i == selectedIndex || pageCache[i] != null) {
        // Keep visited pages alive, but don't construct or load hidden pages
        // until the user opens them for the first time.
        pageCache[i] = pages[i].page;
      }
    }
    final selected = pages[selectedIndex];
    return Scaffold(
      appBar: AppBar(
        title: Text(
          selected.label,
          style: const TextStyle(fontWeight: FontWeight.bold),
        ),
        actions: [
          if ((widget.state.role == 'admin' || widget.state.role == 'staff') &&
              widget.state.campuses.isNotEmpty)
            PopupMenuButton<String>(
              tooltip: 'Chuyển cơ sở',
              color: Colors.white,
              surfaceTintColor: Colors.transparent,
              elevation: 18,
              constraints: const BoxConstraints(minWidth: 256, maxWidth: 300),
              menuPadding: const EdgeInsets.all(8),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(16),
                side: const BorderSide(color: Color(0xFFE3EAF3)),
              ),
              onSelected: (value) => widget.state.selectCampus(
                value == '__all__' ? null : value,
              ),
              itemBuilder: (context) {
                final options = <Map<String, String>>[
                  {'id': '__all__', 'name': 'Tất cả cơ sở'},
                  ...widget.state.campuses.map(
                    (campus) => {
                      'id': campus['id'].toString(),
                      'name': campus['name']?.toString() ?? 'Cơ sở',
                    },
                  ),
                ];
                final selectedId =
                    widget.state.selectedCampusId ?? '__all__';
                return [
                  const PopupMenuItem<String>(
                    enabled: false,
                    height: 38,
                    child: Padding(
                      padding: EdgeInsets.symmetric(horizontal: 10),
                      child: Align(
                        alignment: Alignment.centerLeft,
                        child: Text(
                          'CHỌN CƠ SỞ',
                          style: TextStyle(
                            color: Color(0xFF8291A5),
                            fontSize: 11,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.7,
                          ),
                        ),
                      ),
                    ),
                  ),
                  ...options.map((option) {
                    final selected = option['id'] == selectedId;
                    return PopupMenuItem<String>(
                      value: option['id'],
                      height: 50,
                      padding: EdgeInsets.zero,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10),
                        decoration: BoxDecoration(
                          color: selected
                              ? const Color(0xFFEAF4FF)
                              : Colors.transparent,
                          borderRadius: BorderRadius.circular(11),
                        ),
                        child: Row(
                          children: [
                            Container(
                              width: 32,
                              height: 32,
                              decoration: BoxDecoration(
                                color: selected
                                    ? const Color(0xFFD5EAFE)
                                    : const Color(0xFFF1F4F8),
                                borderRadius: BorderRadius.circular(10),
                              ),
                              child: Icon(
                                option['id'] == '__all__'
                                    ? Icons.apartment_rounded
                                    : Icons.apartment_rounded,
                                size: 17,
                                color: selected
                                    ? const Color(0xFF1478C8)
                                    : const Color(0xFF74849A),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                option['name']!,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  color: selected
                                      ? const Color(0xFF126CB2)
                                      : const Color(0xFF26384E),
                                  fontSize: 14,
                                  fontWeight: selected
                                      ? FontWeight.w700
                                      : FontWeight.w500,
                                ),
                              ),
                            ),
                            if (selected)
                              const Icon(
                                Icons.check_circle_rounded,
                                size: 18,
                                color: Color(0xFF1682D4),
                              ),
                          ],
                        ),
                      ),
                    );
                  }),
                ];
              },
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: 8),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.apartment_rounded),
                    const SizedBox(width: 5),
                    if (MediaQuery.sizeOf(context).width >= 500)
                      ConstrainedBox(
                        constraints: const BoxConstraints(maxWidth: 120),
                        child: Text(
                          widget.state.selectedCampus?['name']?.toString() ??
                              'Tất cả cơ sở',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    const Icon(Icons.arrow_drop_down_rounded),
                  ],
                ),
              ),
            ),
          IconButton(
            tooltip: 'Kho tri th\u1ee9c',
            onPressed: () => openKnowledgePage(context),
            icon: const Icon(Icons.menu_book_outlined),
          ),
          IconButton.filledTonal(
            tooltip: 'Tin nhắn',
            onPressed: () => Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => const ChatPage()),
            ),
            icon: _NavigationBadgeIcon(
              icon: Icons.chat_bubble_outline_rounded,
              count: widget.state.unreadChatCount,
            ),
          ),
          IconButton(
            tooltip: 'Thông báo',
            onPressed: () => Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => const NotificationsPage()),
            ),
            icon: _NotificationBell(
              count: widget.state.unreadNotificationCount,
            ),
          ),
        ],
      ),
      body: KeyedSubtree(
        key: ValueKey(widget.state.selectedCampusId ?? 'all-campuses'),
        child: IndexedStack(
          index: selectedIndex,
          children: pageCache
              .map((page) => page ?? const SizedBox.shrink())
              .toList(),
        ),
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: selectedIndex,
        onDestinationSelected: (value) => setState(() => index = value),
        destinations: pages.map((e) {
                final count = e.icon == Icons.chat_bubble_outline_rounded
                    ? widget.state.unreadChatCount
                    : 0;
                final icon = _NavigationBadgeIcon(icon: e.icon, count: count);
                return NavigationDestination(
                  icon: icon,
                  selectedIcon: icon,
                  label: e.label,
                );
        }).toList(),
      ),
    );
  }
}

class _NotificationBell extends StatelessWidget {
  const _NotificationBell({required this.count});
  final int count;

  @override
  Widget build(BuildContext context) => Stack(
    clipBehavior: Clip.none,
    children: [
      const Icon(Icons.notifications_none),
      if (count > 0)
        Positioned(
          right: -9,
          top: -7,
          child: SizedBox.square(
            dimension: 22,
            child: DecoratedBox(
              decoration: BoxDecoration(
                color: Theme.of(context).colorScheme.error,
                shape: BoxShape.circle,
                border: Border.all(
                  color: Theme.of(context).colorScheme.surface,
                  width: 1.5,
                ),
              ),
              child: Center(
                child: Text(
                  count > 9 ? '9+' : '$count',
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 9,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ),
          ),
        ),
    ],
  );
}

class _NavigationBadgeIcon extends StatelessWidget {
  const _NavigationBadgeIcon({required this.icon, required this.count});

  final IconData icon;
  final int count;

  @override
  Widget build(BuildContext context) => Stack(
    clipBehavior: Clip.none,
    children: [
      Icon(icon),
      if (count > 0)
        Positioned(
          right: -9,
          top: -7,
          child: Container(
            width: 18,
            height: 18,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: Theme.of(context).colorScheme.error,
              shape: BoxShape.circle,
              border: Border.all(
                color: Theme.of(context).colorScheme.surface,
                width: 1.5,
              ),
            ),
            child: Text(
              count > 9 ? '9+' : '$count',
              style: const TextStyle(
                color: Colors.white,
                fontSize: 8,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        ),
    ],
  );
}

class _NavItem {
  const _NavItem(this.label, this.icon, this.page);
  final String label;
  final IconData icon;
  final Widget page;
}

class DashboardPage extends StatefulWidget {
  const DashboardPage({super.key});
  @override
  State<DashboardPage> createState() => _DashboardPageState();
}

class _DashboardPageState extends State<DashboardPage> {
  bool loading = true;
  bool showDetails = false;
  String? error;
  Map<String, dynamic> data = {};
  String period = 'month';

  String get endpoint {
    final role = AppScope.stateOf(context).role;
    if (role == 'admin') return '/admin/dashboard';
    if (role == 'staff') return '/staff/dashboard';
    return '/customer/dashboard';
  }

  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final result = asMap(
        await AppScope.stateOf(context).api
            .get(endpoint, query: {'period': period}),
      );
      data = asMap(result['data']);
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) {
    final counts = asMap(data['counts']);
    final labels = asMap(data['status_labels']);
    final appState = AppScope.stateOf(context);
    final user = appState.user ?? {};
    final role = appState.role;
    final campusNames = <String, String>{
      if (role == 'admin' && appState.selectedCampusId == null)
        for (final campus in appState.campuses)
          campus['id'].toString(): campus['name'].toString(),
    };
    final now = _vietnamNow();
    final periodTitle = switch (period) {
      'day' => 'H\u{00f4}m nay',
      'week' => 'Tu\u{1ea7}n n\u{00e0}y',
      'month' => 'Th\u{00e1}ng ${now.month}/${now.year}',
      'year' => 'N\u{0103}m ${now.year}',
      _ => 'T\u{1ed5}ng quan',
    };
    final periodShort = switch (period) {
      'day' => 'h\u{00f4}m nay',
      'week' => 'tu\u{1ea7}n n\u{00e0}y',
      'month' => 'th\u{00e1}ng n\u{00e0}y',
      'year' => 'n\u{0103}m nay',
      _ => 'trong k\u{1ef3}',
    };
    final extraMetric = role == 'admin'
        ? MapEntry<String, dynamic>(
            'Báo cáo giáo viên',
            data['teacher_reports'] ?? 0,
          )
        : role == 'staff'
        ? MapEntry<String, dynamic>(
            'Lịch chờ xác nhận',
            data['pending_acknowledgements'] ?? 0,
          )
        : null;
    final colors = Theme.of(context).colorScheme;
    final isLight = Theme.of(context).brightness == Brightness.light;
    return RefreshIndicator(
      onRefresh: load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 22),
        children: [
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: isLight
                    ? [
                        const Color(0xFFE7F4FC),
                        const Color(0xFFF4F8FB),
                        const Color(0xFFEDF7F4),
                      ]
                    : [
                        const Color(0xFF10243C),
                        const Color(0xFF174D72),
                        const Color(0xFF116982),
                      ],
              ),
              borderRadius: BorderRadius.circular(20),
              border: Border.all(color: colors.outlineVariant),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        role == 'admin'
                            ? 'B\u{1ea2}NG \u{0110}I\u{1ec0}U H\u{00c0}NH'
                            : role == 'staff'
                            ? 'KH\u{00d4}NG GIAN C\u{00d4}NG VI\u{1ec6}C'
                            : 'TRUNG T\u{00c2}M H\u{1ed6} TR\u{1ee2}',
                        style: TextStyle(
                          color: colors.primary,
                          fontSize: 10,
                          letterSpacing: 1.35,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 9),
                      Text(
                        'Xin ch\u{00e0}o, ${user['name']?.toString() ?? ''}',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          color: colors.onSurface,
                          fontSize: 19,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 5),
                      Text(
                        periodTitle,
                        style: TextStyle(
                          color: colors.onSurfaceVariant,
                          fontSize: 13,
                        ),
                      ),
                    ],
                  ),
                ),
                const SizedBox(width: 12),
                Container(
                  width: 46,
                  height: 46,
                  decoration: BoxDecoration(
                    color: colors.primary.withValues(alpha: .13),
                    borderRadius: BorderRadius.circular(15),
                  ),
                  child: Icon(
                    Icons.space_dashboard_rounded,
                    color: colors.primary,
                    size: 24,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 17),
          HelpdeskSelectField<String>(
            initialValue: period,
            decoration: const InputDecoration(
              labelText: 'Kỳ thống kê',
              prefixIcon: Icon(Icons.date_range_rounded),
            ),
            items: const [
              DropdownMenuItem(
                value: 'day',
                child: Text('H\u{00f4}m nay'),
              ),
              DropdownMenuItem(
                value: 'week',
                child: Text('Tu\u{1ea7}n n\u{00e0}y'),
              ),
              DropdownMenuItem(
                value: 'month',
                child: Text('Th\u{00e1}ng n\u{00e0}y'),
              ),
              DropdownMenuItem(
                value: 'year',
                child: Text('N\u{0103}m nay'),
              ),
            ],
            onChanged: (value) {
              if (value != null) {
                setState(() => period = value);
                load();
              }
            },
          ),
          if (loading)
            const Padding(
              padding: EdgeInsets.only(top: 14),
              child: LinearProgressIndicator(minHeight: 3),
            ),
          if (error != null) ...[
            const SizedBox(height: 12),
            _ErrorCard(message: error!, retry: load),
          ],
          if (data.isNotEmpty) ...[
            const SizedBox(height: 14),
            const _SectionHeading(
              title: 'Ch\u{1ec9} s\u{1ed1} ho\u{1ea1}t \u{0111}\u{1ed9}ng',
              icon: Icons.insights_rounded,
            ),
            const SizedBox(height: 6),
            _MetricGrid(
              total: double.tryParse((data['total'] ?? 0).toString()) ?? 0,
              values: {
                'Phi\u{1ebf}u $periodShort': data['total'] ?? 0,
                'Ch\u{1edd} ph\u{00e2}n c\u{00f4}ng': data['unassigned'] ?? 0,
                'Ch\u{1edd} x\u{00e1}c nh\u{1ead}n':
                    data['awaiting_confirmation'] ?? counts['resolved'] ?? 0,
                '\u{0110}ang x\u{1eed} l\u{00fd}':
                    data['in_progress'] ?? counts['in_progress'] ?? 0,
                if (role == 'admin')
                  'B\u{00e1}o c\u{00e1}o gi\u{00e1}o vi\u{00ea}n':
                      data['teacher_reports'] ?? 0,
                if (role == 'staff')
                  'L\u{1ecb}ch ch\u{1edd} x\u{00e1}c nh\u{1ead}n':
                      data['pending_acknowledgements'] ?? 0,
              },
            ),
            if (counts.isNotEmpty ||
                (data['today_schedules'] is List &&
                    asRows(data['today_schedules']).isNotEmpty) ||
                (data['categories'] is List &&
                    asRows(data['categories']).isNotEmpty) ||
                (data['buildings'] is List &&
                    asRows(data['buildings']).isNotEmpty) ||
                extraMetric != null) ...[
              const SizedBox(height: 4),
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton.icon(
                  onPressed: () => setState(() => showDetails = !showDetails),
                  icon: Icon(
                    showDetails
                        ? Icons.expand_less_rounded
                        : Icons.expand_more_rounded,
                  ),
                  label: Text(
                    showDetails
                        ? 'Ẩn thống kê chi tiết'
                        : 'Xem thống kê chi tiết',
                  ),
                ),
              ),
            ],
            if (showDetails && counts.isNotEmpty) ...[
              const SizedBox(height: 14),
              const _SectionHeading(
                title: 'T\u{00ec}nh tr\u{1ea1}ng phi\u{1ebf}u',
                icon: Icons.donut_small_rounded,
              ),
              const SizedBox(height: 4),
              ...counts.entries.map(
                (entry) => Card(
                  child: ListTile(
                    leading: Container(
                      width: 38,
                      height: 38,
                      decoration: BoxDecoration(
                        color: colors.primaryContainer,
                        borderRadius: BorderRadius.circular(13),
                      ),
                      child: Icon(
                        _statusIcon(entry.key),
                        color: colors.onPrimaryContainer,
                        size: 19,
                      ),
                    ),
                    title: Text(
                      labels[entry.key]?.toString() ?? entry.key,
                      style: const TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    trailing: Text(
                      entry.value.toString(),
                      style: TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                        color: colors.onSurface,
                      ),
                    ),
                    dense: true,
                  ),
                ),
              ),
            ],
            if (showDetails &&
                data['today_schedules'] is List &&
                asRows(data['today_schedules']).isNotEmpty) ...[
              const SizedBox(height: 14),
              const _SectionHeading(
                title: 'L\u{1ecb}ch h\u{00f4}m nay',
                icon: Icons.event_available_rounded,
              ),
              ...asRows(data['today_schedules'])
                  .map((row) => _ScheduleCard(schedule: row)),
            ],
            if (showDetails &&
                data['categories'] is List &&
                asRows(data['categories']).isNotEmpty) ...[
              const SizedBox(height: 14),
              const _SectionHeading(
                title: 'Theo danh m\u{1ee5}c',
                icon: Icons.category_outlined,
              ),
              ...asRows(data['categories']).map(
                (row) => Card(
                  child: ListTile(
                    title: Text(row['name']?.toString() ?? ''),
                    trailing: Text(
                      row['tickets_count']?.toString() ?? '0',
                      style: TextStyle(
                        fontWeight: FontWeight.bold,
                        color: colors.primary,
                      ),
                    ),
                  ),
                ),
              ),
            ],
            if (showDetails &&
                data['buildings'] is List &&
                asRows(data['buildings']).isNotEmpty) ...[
              const SizedBox(height: 14),
              const _SectionHeading(
                title: 'Phi\u{1ebf}u theo t\u{00f2}a nh\u{00e0}',
                icon: Icons.apartment_rounded,
              ),
              ...asRows(data['buildings']).map(
                (building) => Card(
                  child: ListTile(
                    title: Text(building['name']?.toString() ?? ''),
                    subtitle: switch (
                      campusNames[building['campus_id']?.toString()]
                    ) {
                      final name? => Text(name),
                      null => null,
                    },
                    trailing: Text(
                      building['open_tickets_count']?.toString() ?? '0',
                    ),
                  ),
                ),
              ),
            ],
            if (data['recent_tickets'] is List &&
                asRows(data['recent_tickets']).isNotEmpty) ...[
              const SizedBox(height: 14),
              const _SectionHeading(
                title: 'Phi\u{1ebf}u g\u{1ea7}n \u{0111}\u{00e2}y',
                icon: Icons.history_rounded,
              ),
              ...asRows(data['recent_tickets'])
                  .take(3)
                  .map(
                    (ticket) => _TicketTile(
                      ticket: ticket,
                      campusName: campusNames[ticket['campus_id']?.toString()],
                    ),
                  ),
            ],
          ],
        ],
      ),
    );
  }
}

class _MetricGrid extends StatelessWidget {
  const _MetricGrid({required this.values, this.total = 0});
  final Map<String, dynamic> values;
  final double total;

  @override
  Widget build(BuildContext context) {
    final entries = values.entries.toList();
    final effectiveTotal = total > 0
        ? total
        : entries.fold<double>(
            0,
            (sum, entry) =>
                sum + (double.tryParse(entry.value.toString()) ?? 0),
          );
    return LayoutBuilder(
      builder: (context, constraints) {
        final itemWidth = (constraints.maxWidth - 10) / 2;
        return Wrap(
          spacing: 10,
          runSpacing: 10,
          children: [
            for (var index = 0; index < entries.length; index++)
              SizedBox(
                width: entries.length.isOdd && index == entries.length - 1
                    ? constraints.maxWidth
                    : itemWidth,
                height: 138,
                child: _WebMetricCard(
                  entry: entries[index],
                  total: effectiveTotal,
                ),
              ),
          ],
        );
      },
    );
  }
}

class _WebMetricCard extends StatelessWidget {
  const _WebMetricCard({required this.entry, required this.total});
  final MapEntry<String, dynamic> entry;
  final double total;

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final isDark = colors.brightness == Brightness.dark;
    final label = entry.key.toLowerCase();
    final isTeacher = label.contains('giáo viên');
    final isWaitingAssign = label.contains('phân công');
    final isWaitingConfirm = label.contains('xác nhận');
    final isInProgress = label.contains('đang xử lý');
    final isPeriodTotal = label.startsWith('phiếu');
    final accent = isTeacher
        ? (isDark ? const Color(0xFFFFB46E) : const Color(0xFFC46B1A))
        : isWaitingConfirm
        ? (isDark ? const Color(0xFF55C5C4) : const Color(0xFF087F85))
        : isInProgress
        ? (isDark ? const Color(0xFFB29AFF) : const Color(0xFF7049C6))
        : isWaitingAssign
        ? (isDark ? const Color(0xFFF0B44D) : const Color(0xFF9A6100))
        : isPeriodTotal
        ? (isDark ? const Color(0xFFF0B44D) : const Color(0xFFD89732))
        : colors.primary;
    final icon = isTeacher
        ? Icons.school_outlined
        : isWaitingAssign
        ? Icons.person_add_alt_1_rounded
        : isWaitingConfirm
        ? Icons.assignment_turned_in_outlined
        : isInProgress
        ? Icons.handyman_outlined
        : isPeriodTotal
        ? Icons.calendar_month_outlined
        : Icons.confirmation_number_outlined;
    final note = isTeacher
        ? 'Phiếu ưu tiên cao từ giáo viên trong kỳ'
        : isWaitingAssign
        ? 'Cần quản lý tiếp nhận và giao việc'
        : isWaitingConfirm
        ? 'Nhân viên đã hoàn thành, chờ quản lý duyệt'
        : isInProgress
        ? 'Nhân viên đang khắc phục sự cố'
        : isPeriodTotal
        ? 'Báo cáo sự cố trong khoảng thời gian đã chọn'
        : 'Tổng số phiếu đang được theo dõi';
    final value = double.tryParse(entry.value.toString()) ?? 0;
    final progress = total <= 0
        ? 0.0
        : (value / total).clamp(0.0, 1.0).toDouble();

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: colors.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: colors.outlineVariant),
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: isDark ? .08 : .035),
            blurRadius: 10,
            offset: const Offset(0, 3),
          ),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  entry.key,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    color: colors.onSurfaceVariant,
                    fontSize: 12,
                    fontWeight: FontWeight.w500,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              Container(
                width: 31,
                height: 31,
                decoration: BoxDecoration(
                  color: accent.withValues(alpha: isDark ? .2 : .12),
                  borderRadius: BorderRadius.circular(9),
                ),
                child: Icon(icon, size: 17, color: accent),
              ),
            ],
          ),
          const SizedBox(height: 7),
          Text(
            entry.value.toString(),
            style: TextStyle(
              color: colors.onSurface,
              fontSize: 27,
              height: 1.05,
              fontWeight: FontWeight.w700,
              letterSpacing: -.5,
            ),
          ),
          const SizedBox(height: 4),
          Expanded(
            child: Align(
              alignment: Alignment.topLeft,
              child: Text(
                note,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  color: colors.onSurfaceVariant,
                  fontSize: 10,
                  height: 1.3,
                ),
              ),
            ),
          ),
          ClipRRect(
            borderRadius: BorderRadius.circular(4),
            child: LinearProgressIndicator(
              value: progress,
              minHeight: 4,
              backgroundColor: isDark
                  ? const Color(0xFF263849)
                  : const Color(0xFFF0F3F7),
              valueColor: AlwaysStoppedAnimation<Color>(accent),
            ),
          ),
        ],
      ),
    );
  }
}

class _MetricCard extends StatelessWidget {
  const _MetricCard({required this.entry, required this.colors});
  final MapEntry<String, dynamic> entry;
  final ColorScheme colors;

  @override
  Widget build(BuildContext context) {
    final warning = entry.key.toLowerCase().contains('ch\u{1edd}');
    final accent = warning
        ? (colors.brightness == Brightness.light
              ? const Color(0xFFA96C12)
              : const Color(0xFFF0AD47))
        : colors.primary;
    final icon = warning
        ? Icons.hourglass_top_rounded
        : Icons.confirmation_number_rounded;
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: colors.surface,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: colors.outlineVariant),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Container(
            width: 30,
            height: 30,
            decoration: BoxDecoration(
              color: accent.withValues(alpha: .13),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Icon(icon, size: 18, color: accent),
          ),
          const Spacer(),
          Text(
            entry.value.toString(),
            style: TextStyle(
              color: accent,
              fontSize: 23,
              height: 1,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            entry.key,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: colors.onSurfaceVariant,
              fontSize: 12,
              fontWeight: FontWeight.w600,
            ),
          ),
        ],
      ),
    );
  }
}

class _SectionHeading extends StatelessWidget {
  const _SectionHeading({required this.title, required this.icon});
  final String title;
  final IconData icon;
  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        children: [
          Icon(icon, size: 18, color: colors.primary),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              title,
              style: TextStyle(
                fontSize: 15,
                fontWeight: FontWeight.w700,
                color: colors.onSurface,
                letterSpacing: -.15,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _ErrorCard extends StatelessWidget {
  const _ErrorCard({required this.message, required this.retry});
  final String message;
  final VoidCallback retry;
  @override
  Widget build(BuildContext context) => Card(
    child: ListTile(
      leading: Icon(
        Icons.cloud_off_outlined,
        color: Theme.of(context).colorScheme.error,
      ),
      title: Text(message),
      trailing: IconButton(onPressed: retry, icon: const Icon(Icons.refresh)),
    ),
  );
}

enum TicketMode { admin, assigned, customer, reported }

class TicketListPage extends StatefulWidget {
  const TicketListPage({super.key, required this.mode, this.standalone = false});
  final TicketMode mode;
  final bool standalone;
  @override
  State<TicketListPage> createState() => _TicketListPageState();
}

class _TicketListPageState extends State<TicketListPage> {
  bool loading = true;
  bool loadingMore = false;
  bool hasMore = false;
  String? error;
  String search = '';
  String? status;
  String? categoryId;
  String? buildingCode;
  String? priority;
  String? period;
  String? reporterRole;
  List<Map<String, dynamic>> categories = [];
  List<Map<String, dynamic>> buildings = [];
  int page = 1;
  List<Map<String, dynamic>> tickets = [];

  String get endpoint => switch (widget.mode) {
    TicketMode.admin => '/admin/tickets',
    TicketMode.assigned => '/staff/tickets',
    TicketMode.customer => '/tickets',
    TicketMode.reported => '/customer/tickets',
  };

  Future<void> loadFilters() async {
    final api = AppScope.stateOf(context).api;
    try {
      final results = await Future.wait([
        api.get('/categories'),
        api.get('/buildings'),
      ]);
      categories = asRows(results[0]);
      buildings = asRows(results[1]);
    } catch (_) {}
  }

  Map<String, dynamic> get filterQuery => {
    if (search.trim().isNotEmpty) 'search': search.trim(),
    if (status != null) 'status': status!,
    if (categoryId != null) 'category_id': categoryId!,
    if (buildingCode != null) 'building': buildingCode!,
    if (priority != null) 'priority': priority!,
    if (period != null) 'period': period!,
    if (reporterRole != null) 'reporter_role': reporterRole!,
  };

  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
      page = 1;
    });
    try {
      final payload = asMap(
        await AppScope.stateOf(context).api.get(
          endpoint,
          query: {'per_page': 50, 'page': page, ...filterQuery},
        ),
      );
      tickets = asRows(payload);
      hasMore = payload['next_page_url'] != null;
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> loadMore() async {
    if (!hasMore || loadingMore) return;
    setState(() => loadingMore = true);
    try {
      page += 1;
      final payload = asMap(
        await AppScope.stateOf(context).api.get(
          endpoint,
          query: {'per_page': 50, 'page': page, ...filterQuery},
        ),
      );
      tickets.addAll(asRows(payload));
      hasMore = payload['next_page_url'] != null;
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    } finally {
      if (mounted) setState(() => loadingMore = false);
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      await loadFilters();
      if (mounted) load();
    });
  }

  @override
  Widget build(BuildContext context) {
    final canCreate = widget.mode == TicketMode.reported;
    const statuses = <String, String>{
      'new': 'Chờ tiếp nhận',
      'assigned': 'Đã phân công',
      'in_progress': 'Đang xử lý',
      'resolved': 'Chờ xác nhận',
      'closed': 'Đã đóng',
      'reopened': 'Mở lại',
    };
    final categoryFilter = HelpdeskSelectField<String>(
      initialValue: categoryId,
      decoration: const InputDecoration(labelText: 'Danh mục'),
      items: [
        const DropdownMenuItem<String>(
          value: null,
          child: Text('Tất cả danh mục'),
        ),
        ...categories.map(
          (item) => DropdownMenuItem(
            value: item['id'].toString(),
            child: Text(item['name']?.toString() ?? ''),
          ),
        ),
      ],
      onChanged: (value) {
        setState(() => categoryId = value);
        load();
      },
    );
    final statusFilter = HelpdeskSelectField<String>(
      initialValue: status,
      decoration: const InputDecoration(labelText: 'Lọc trạng thái'),
      items: [
        const DropdownMenuItem<String>(
          value: null,
          child: Text('Tất cả trạng thái'),
        ),
        ...statuses.entries.map(
          (e) => DropdownMenuItem(value: e.key, child: Text(e.value)),
        ),
      ],
      onChanged: (value) {
        setState(() => status = value);
        load();
      },
    );
    return Scaffold(
      backgroundColor: widget.standalone
          ? Theme.of(context).scaffoldBackgroundColor
          : Colors.transparent,
      appBar: widget.standalone
          ? AppBar(title: const Text('Chọn phiếu để phân công'))
          : null,
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 6),
            child: TextField(
              decoration: InputDecoration(
                prefixIcon: const Icon(Icons.search),
                hintText: 'Tìm mã phiếu, tiêu đề, phòng...',
                suffixIcon: IconButton(
                  onPressed: load,
                  icon: const Icon(Icons.refresh),
                ),
              ),
              onChanged: (value) => search = value,
              onSubmitted: (_) => load(),
            ),
          ),
          if (widget.mode == TicketMode.admin)
            SizedBox(
              height: 78,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 6),
                children: [
                  SizedBox(width: 180, child: categoryFilter),
                  const SizedBox(width: 8),
                  SizedBox(
                    width: 210,
                    child: HelpdeskSelectField<String>(
                      initialValue: buildingCode,
                      decoration: const InputDecoration(labelText: 'Khu nhà'),
                      items: [
                        const DropdownMenuItem<String>(
                          value: null,
                          child: Text('Tất cả khu nhà'),
                        ),
                        ...buildings.map(
                          (item) => DropdownMenuItem(
                            value: item['code']?.toString(),
                            child: Text(item['name']?.toString() ?? ''),
                          ),
                        ),
                      ],
                      onChanged: (value) {
                        setState(() => buildingCode = value);
                        load();
                      },
                    ),
                  ),
                  const SizedBox(width: 8),
                  SizedBox(
                    width: 160,
                    child: HelpdeskSelectField<String>(
                      initialValue: priority,
                      decoration: const InputDecoration(labelText: 'Ưu tiên'),
                      items: const [
                        DropdownMenuItem<String>(
                          value: null,
                          child: Text('Mọi mức'),
                        ),
                        DropdownMenuItem(value: 'low', child: Text('Thấp')),
                        DropdownMenuItem(
                          value: 'normal',
                          child: Text('Bình thường'),
                        ),
                        DropdownMenuItem(value: 'high', child: Text('Cao')),
                        DropdownMenuItem(
                          value: 'urgent',
                          child: Text('Khẩn cấp'),
                        ),
                      ],
                      onChanged: (value) {
                        setState(() => priority = value);
                        load();
                      },
                    ),
                  ),
                  const SizedBox(width: 8),
                  SizedBox(
                    width: 160,
                    child: HelpdeskSelectField<String>(
                      initialValue: period,
                      decoration: const InputDecoration(labelText: 'Thời gian'),
                      items: const [
                        DropdownMenuItem<String>(
                          value: null,
                          child: Text('Mọi thời gian'),
                        ),
                        DropdownMenuItem(value: 'day', child: Text('Hôm nay')),
                        DropdownMenuItem(
                          value: 'week',
                          child: Text('Tuần này'),
                        ),
                        DropdownMenuItem(
                          value: 'month',
                          child: Text('Tháng này'),
                        ),
                        DropdownMenuItem(value: 'year', child: Text('Năm nay')),
                      ],
                      onChanged: (value) {
                        setState(() => period = value);
                        load();
                      },
                    ),
                  ),
                  const SizedBox(width: 8),
                  SizedBox(
                    width: 180,
                    child: HelpdeskSelectField<String>(
                      initialValue: reporterRole,
                      decoration: const InputDecoration(labelText: 'Người báo'),
                      items: const [
                        DropdownMenuItem<String>(
                          value: null,
                          child: Text('Mọi vai trò'),
                        ),
                        DropdownMenuItem(
                          value: 'student',
                          child: Text('Sinh viên'),
                        ),
                        DropdownMenuItem(
                          value: 'teacher',
                          child: Text('Giáo viên'),
                        ),
                        DropdownMenuItem(
                          value: 'staff',
                          child: Text('Nhân viên'),
                        ),
                        DropdownMenuItem(
                          value: 'admin',
                          child: Text('Quản lý'),
                        ),
                      ],
                      onChanged: (value) {
                        setState(() => reporterRole = value);
                        load();
                      },
                    ),
                  ),
                ],
              ),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 6, 16, 10),
            child: widget.mode == TicketMode.admin
                ? statusFilter
                : LayoutBuilder(
                    builder: (context, constraints) {
                      if (constraints.maxWidth < 300 ||
                          MediaQuery.textScalerOf(context).scale(14) > 18) {
                        return Column(
                          children: [
                            categoryFilter,
                            const SizedBox(height: 10),
                            statusFilter,
                          ],
                        );
                      }
                      return Row(
                        children: [
                          Expanded(child: categoryFilter),
                          const SizedBox(width: 10),
                          Expanded(child: statusFilter),
                        ],
                      );
                    },
                  ),
          ),
          if (loading) const LinearProgressIndicator(),
          if (error != null) _ErrorCard(message: error!, retry: load),
          Expanded(
            child: RefreshIndicator(
              onRefresh: load,
              child: tickets.isEmpty && !loading
                  ? ListView(
                      children: const [
                        SizedBox(height: 120),
                        Center(child: Text('Chưa có phiếu phù hợp.')),
                      ],
                    )
                  : ListView.builder(
                      padding: const EdgeInsets.all(12),
                      itemCount: tickets.length + (hasMore ? 1 : 0),
                      itemBuilder: (_, i) {
                        if (i == tickets.length) {
                          return Center(
                            child: TextButton(
                              onPressed: loadingMore ? null : loadMore,
                              child: Text(
                                loadingMore ? 'Đang tải...' : 'Tải thêm phiếu',
                              ),
                            ),
                          );
                        }
                        return _TicketTile(ticket: tickets[i], onReturn: load);
                      },
                    ),
            ),
          ),
        ],
      ),
      floatingActionButton: canCreate
          ? FloatingActionButton.extended(
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) =>
                      TicketCreatePage(api: AppScope.stateOf(context).api),
                ),
              ).then((_) => load()),
              icon: const Icon(Icons.add),
              label: const Text('Báo sự cố'),
            )
          : null,
    );
  }
}

class _TicketTile extends StatelessWidget {
  const _TicketTile({required this.ticket, this.onReturn, this.campusName});
  final Map<String, dynamic> ticket;
  final VoidCallback? onReturn;
  final String? campusName;

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final category = asMap(ticket['category']);
    final room = asMap(ticket['room']);
    final status = ticket['status']?.toString() ?? '';
    final place =
        room['name']?.toString() ??
        ticket['room_label']?.toString() ??
        'Ch\u{01b0}a r\u{00f5} ph\u{00f2}ng';
    final type =
        category['name']?.toString() ??
        ticket['equipment_label']?.toString() ??
        'Y\u{00ea}u c\u{1ea7}u h\u{1ed7} tr\u{1ee3}';
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: () => Navigator.push(
          context,
          MaterialPageRoute(builder: (_) => TicketDetailPage(ticket: ticket)),
        ).then((_) => onReturn?.call()),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 14),
          child: Row(
            children: [
              Container(
                width: 46,
                height: 46,
                decoration: BoxDecoration(
                  color: colors.primaryContainer,
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(
                  _statusIcon(status),
                  color: colors.onPrimaryContainer,
                  size: 22,
                ),
              ),
              const SizedBox(width: 13),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      ticket['title']?.toString() ??
                          'Phi\u{1ebf}u s\u{1ef1} c\u{1ed1}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                        color: colors.onSurface,
                      ),
                    ),
                    const SizedBox(height: 5),
                    Text(
                      '${ticket['ticket_number'] ?? ''}  ·  $type',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontSize: 11,
                        color: colors.onSurfaceVariant,
                      ),
                    ),
                    const SizedBox(height: 3),
                    Row(
                      children: [
                        Icon(
                          Icons.location_on_outlined,
                          size: 13,
                          color: colors.onSurfaceVariant,
                        ),
                        const SizedBox(width: 3),
                        Expanded(
                          child: Text(
                            place,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              fontSize: 11,
                              color: colors.onSurfaceVariant,
                            ),
                          ),
                        ),
                      ],
                    ),
                    if (campusName case final name?)
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Text(
                          name,
                          style: TextStyle(fontSize: 11, color: colors.primary),
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  _StatusChip(status: status),
                  const SizedBox(height: 5),
                  Icon(
                    Icons.chevron_right_rounded,
                    size: 18,
                    color: colors.onSurfaceVariant,
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

IconData _statusIcon(String? status) => switch (status) {
  'new' => Icons.fiber_new,
  'assigned' => Icons.assignment_ind_outlined,
  'in_progress' => Icons.build_circle_outlined,
  'resolved' => Icons.task_alt,
  'closed' => Icons.check_circle_outline,
  'reopened' => Icons.replay,
  _ => Icons.confirmation_number_outlined,
};

String _scheduleStatusLabel(dynamic status) => switch (status?.toString()) {
  'acknowledged' => 'Đã tiếp nhận',
  'scheduled' => 'Đã lên lịch',
  'in_progress' => 'Đang thực hiện',
  'pending_review' => 'Chờ quản lý xác nhận',
  'completed' => 'Đã xác nhận hoàn thành',
  'cancelled' => 'Đã hủy',
  'pending' => 'Đang chờ',
  null || '' => '',
  _ => 'Trạng thái không xác định',
};

class _StatusChip extends StatelessWidget {
  const _StatusChip({required this.status});
  final String status;
  @override
  Widget build(BuildContext context) {
    const labels = {
      'new': 'M\u{1edb}i',
      'assigned': '\u{0110}\u{00e3} giao',
      'in_progress': '\u{0110}ang x\u{1eed} l\u{00fd}',
      'resolved': 'Ch\u{1edd} duy\u{1ec7}t',
      'closed': '\u{0110}\u{00e3} \u{0111}\u{00f3}ng',
      'reopened': 'M\u{1edf} l\u{1ea1}i',
      'rejected': 'Đã từ chối',
      'pending_assignment': 'Chờ phân công',
    };
    final isLight = Theme.of(context).brightness == Brightness.light;
    final color = switch (status) {
      'new' => isLight ? const Color(0xFF1887D5) : const Color(0xFF49AEE5),
      'assigned' => isLight ? const Color(0xFF6957BF) : const Color(0xFFA99BEA),
      'in_progress' =>
        isLight ? const Color(0xFFA96C12) : const Color(0xFFF0AD47),
      'resolved' => isLight ? const Color(0xFF27835F) : const Color(0xFF49C69A),
      'closed' => isLight ? const Color(0xFF72859A) : const Color(0xFFA9C1D5),
      'reopened' => isLight ? const Color(0xFFB84D43) : const Color(0xFFFF8A7A),
      _ => isLight ? const Color(0xFF72859A) : const Color(0xFFA9C1D5),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: color.withValues(alpha: .13),
        borderRadius: BorderRadius.circular(30),
        border: Border.all(color: color.withValues(alpha: .24)),
      ),
      child: Text(
        labels[status] ?? 'Trạng thái không xác định',
        style: TextStyle(
          fontSize: 10,
          fontWeight: FontWeight.w700,
          color: color,
        ),
      ),
    );
  }
}

enum _PhotoSource { camera, gallery }

class TicketCreatePage extends StatefulWidget {
  const TicketCreatePage({
    super.key,
    required this.api,
    this.embedded = false,
    this.draft = const {},
  });
  final ApiClient api;
  final bool embedded;
  final Map<String, dynamic> draft;
  @override
  State<TicketCreatePage> createState() => _TicketCreatePageState();
}

class _TicketCreatePageState extends State<TicketCreatePage> {
  final title = TextEditingController();
  final description = TextEditingController();
  final phone = TextEditingController();
  List<Map<String, dynamic>> buildings = [];
  List<Map<String, dynamic>> categories = [];
  final List<XFile> photos = [];
  String? campusId;
  String? buildingId;
  String floor = '';
  String? roomId;
  String? categoryId;
  String priority = 'normal';
  bool loading = true;
  bool saving = false;
  bool includeAiSummary = true;
  int currentStep = 0;

  static const unknownFloor = 'unknown';

  bool get requiresEvidence => (AppScope.current?.role ?? 'student') == 'student';

  String get aiSummary => widget.draft['ai_summary']?.toString().trim() ?? '';

  bool get hasMatchingAiSummary {
    if (aiSummary.isEmpty || selectedRoom == null) return false;
    String normalized(Object? value) =>
        (value?.toString() ?? '').trim().replaceAll(RegExp(r'\s+'), ' ');
    final draft = widget.draft;
    final originalRoomId = draft['voice_room_id']?.toString();
    final originalRoomCode = draft['room_code']?.toString().toUpperCase();
    final category = draft['ai_category_id']?.toString();
    final roomCode = selectedRoom?['code']?.toString().toUpperCase();
    return normalized(title.text) == normalized(draft['ai_title']) &&
        normalized(description.text) == normalized(draft['ai_description']) &&
        (category == null || category == categoryId) &&
        (originalRoomId == null || originalRoomId == roomId) &&
        (originalRoomCode == null || originalRoomCode == roomCode) &&
        RegExp(r'\b(?:phòng|room)\s+([a-z]{1,3}\d{2,4}[a-z]?)\b',
          caseSensitive: false)
            .allMatches(aiSummary)
            .every((match) => match[1]?.toUpperCase() == roomCode);
  }

  String campusKey(Map<String, dynamic> building) =>
      building['campus_id']?.toString() ??
      asMap(building['campus'])['id']?.toString() ??
      'unassigned';

  String buildingKey(Map<String, dynamic> building) =>
      building['id']?.toString() ?? building['code'].toString();

  String campusName(Map<String, dynamic> building) =>
      asMap(building['campus'])['name']?.toString() ?? 'Chưa gán cơ sở';

  String floorKey(Map<String, dynamic> room) =>
      room['floor']?.toString() ?? unknownFloor;

  String floorLabel(String value) => switch (value) {
    unknownFloor => 'Chưa khai báo tầng',
    '0' => 'Tầng trệt',
    _ => 'Tầng $value',
  };

  Map<String, dynamic>? get selectedBuilding => buildings
      .where((building) => buildingKey(building) == buildingId)
      .firstOrNull;

  List<Map<String, dynamic>> get rooms => asRows(selectedBuilding?['rooms']);

  Map<String, dynamic>? get selectedRoom =>
      rooms.where((room) => room['id']?.toString() == roomId).firstOrNull;

  void selectLocation(
    Map<String, dynamic> building,
    Map<String, dynamic> room,
  ) {
    campusId = campusKey(building);
    buildingId = buildingKey(building);
    floor = floorKey(room);
    roomId = room['id']?.toString();
  }

  @override
  void dispose() {
    title.dispose();
    description.dispose();
    phone.dispose();
    super.dispose();
  }

  Future<void> loadOptions() async {
    try {
      final results = await Future.wait([
        widget.api.get('/buildings'),
        widget.api.get('/categories'),
      ]);
      buildings = asRows(asMap(results[0])['data']);
      categories = asRows(asMap(results[1])['data']);
      final requestedCategory = widget.draft['category_id']?.toString();
      if (categories.any(
        (item) => item['id']?.toString() == requestedCategory,
      )) {
        categoryId = requestedCategory;
      }
      final requestedId = widget.draft['room_id']?.toString();
      final requestedRoom = widget.draft['room_code']?.toString().toUpperCase();
      if (requestedId != null || (requestedRoom?.isNotEmpty ?? false)) {
        final matches = [
          for (final building in buildings)
            for (final room in asRows(building['rooms']))
              if (requestedId != null
                  ? room['id']?.toString() == requestedId
                  : room['qr_code']?.toString().toUpperCase() == requestedRoom ||
                    room['code']?.toString().toUpperCase() == requestedRoom)
                (building: building, room: room),
        ];
        final match =
            matches.where((item) =>
              item.room['qr_code']?.toString().toUpperCase() == requestedRoom,
            ).firstOrNull ??
            (matches.length == 1 ? matches.single : null);
        if (match != null) selectLocation(match.building, match.room);
      }
      if (roomId != null && categoryId != null) currentStep = 1;
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> scanRoom() async {
    final code = await Navigator.push<String>(
      context,
      MaterialPageRoute(builder: (_) => const QrScanPage()),
    );
    if (!mounted || code == null || code.trim().isEmpty) return;
    try {
      final result = asMap(
        await widget.api.get('/rooms/${Uri.encodeComponent(code)}'),
      );
      final room = asMap(result['data']);
      final building = asMap(room['building']);
      if (!mounted) return;
      if (room['id'] == null || building.isEmpty) {
        toast(context, 'Không tìm thấy phòng từ mã QR.');
        return;
      }
      setState(() {
        final index = buildings.indexWhere(
          (item) => buildingKey(item) == buildingKey(building),
        );
        final updatedBuilding = {
          ...building,
          'rooms': [
            if (index >= 0)
              ...asRows(buildings[index]['rooms'])
                  .where((item) => item['id'] != room['id']),
            room,
          ],
        };
        if (index >= 0) {
          buildings[index] = updatedBuilding;
        } else {
          buildings.add(updatedBuilding);
        }
        selectLocation(updatedBuilding, room);
      });
      toast(context, 'Đã nhận diện phòng từ mã QR.');
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    }
  }

  Future<void> addPhoto() async {
    if (photos.length >= 5) {
      toast(context, 'Tối đa 5 ảnh cho mỗi phiếu.');
      return;
    }
    final source = await showModalBottomSheet<_PhotoSource>(
      context: context,
      showDragHandle: true,
      builder: (sheet) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 18),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              ListTile(
                leading: const Icon(Icons.photo_camera_outlined),
                title: const Text('Chụp ảnh'),
                onTap: () => Navigator.pop(sheet, _PhotoSource.camera),
              ),
              ListTile(
                leading: const Icon(Icons.photo_library_outlined),
                title: const Text('Chọn từ thư viện'),
                onTap: () => Navigator.pop(sheet, _PhotoSource.gallery),
              ),
            ],
          ),
        ),
      ),
    );
    if (source == null || !mounted) return;
    try {
      final picker = ImagePicker();
      if (source == _PhotoSource.camera) {
        final photo = await picker.pickImage(
          source: ImageSource.camera,
          imageQuality: 85,
        );
        if (photo != null && mounted) setState(() => photos.add(photo));
      } else {
        final selected = await picker.pickMultiImage(
          imageQuality: 85,
          limit: 5 - photos.length,
        );
        if (selected.isNotEmpty && mounted) {
          setState(() => photos.addAll(selected.take(5 - photos.length)));
        }
      }
    } catch (error) {
      if (mounted)
        toast(
          context,
          'Không mở được camera/thư viện: ${readableError(error)}',
        );
    }
  }

  void removePhoto(XFile photo) => setState(() => photos.remove(photo));

  bool validateStep() {
    if (currentStep == 0 && (roomId == null || categoryId == null)) {
      toast(context, 'Chọn phòng và danh mục sự cố trước nhé.');
      return false;
    }
    if (currentStep == 1 &&
        (title.text.trim().isEmpty || description.text.trim().isEmpty)) {
      toast(context, 'Nhập tiêu đề và mô tả sự cố trước nhé.');
      return false;
    }
    return true;
  }

  void continueStep() {
    if (!validateStep()) return;
    FocusScope.of(context).unfocus();
    setState(() => currentStep = (currentStep + 1).clamp(0, 2));
  }

  Future<void> submit() async {
    final room = selectedRoom;
    if (room == null ||
        categoryId == null ||
        title.text.trim().isEmpty ||
        description.text.trim().isEmpty) {
      toast(context, 'Kiểm tra lại địa điểm và nội dung phiếu.');
      setState(
        () => currentStep = selectedRoom == null || categoryId == null ? 0 : 1,
      );
      return;
    }
    if (requiresEvidence && photos.isEmpty) {
      toast(context, 'Vui lòng thêm ít nhất 1 ảnh minh chứng trước khi gửi sự cố.');
      return;
    }
    FocusScope.of(context).unfocus();
    setState(() => saving = true);
    try {
      final result = asMap(
        await widget.api.upload(
          '/tickets',
          fields: {
            'room_code': (room['qr_code'] ?? room['code'] ?? '').toString(),
            'room_id': roomId!,
            'building_code': selectedBuilding?['code']?.toString() ?? '',
            if (campusId != null && campusId != 'unassigned')
              'campus_id': campusId!,
            'category_id': categoryId!,
            if (widget.draft['equipment_id'] != null &&
                widget.draft['room_id']?.toString() == roomId &&
                widget.draft['category_id']?.toString() == categoryId)
              'equipment_id': widget.draft['equipment_id'].toString(),
            'title': title.text.trim(),
            'description': description.text.trim(),
            'phone': phone.text.trim(),
            'priority': priority,
            if (widget.draft['voice_session'] case final String voice)
              'voice_session': voice
            else if (widget.draft['ai_conversation_id'] case final String chat)
              'ai_conversation_id': chat,
            if (includeAiSummary && hasMatchingAiSummary)
              'incident_summary': aiSummary,
          },
          files: {'attachments[]': photos},
        ),
      );
      if (!mounted) return;
      final data = asMap(result['data']);
      toast(
        context,
        (result['message']?.toString() ?? 'Đã gửi báo cáo.') +
            (data['ticket_number'] == null
                ? ''
                : ' Mã phiếu: ${data['ticket_number']}'),
      );
      if (Navigator.of(context).canPop()) {
        Navigator.pop(context, true);
      } else {
        setState(() {
          title.clear();
          description.clear();
          phone.clear();
          roomId = null;
          categoryId = null;
          priority = 'normal';
          photos.clear();
          currentStep = 0;
        });
      }
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => saving = false);
    }
  }

  Widget stepIndicator(ColorScheme colors) {
    const labels = ['Địa điểm', 'Chi tiết', 'Gửi phiếu'];
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 8),
      child: Row(
        children: List.generate(labels.length, (index) {
          final complete = index < currentStep;
          final active = index == currentStep;
          return Expanded(
            child: InkWell(
              onTap: index < currentStep
                  ? () => setState(() => currentStep = index)
                  : null,
              borderRadius: BorderRadius.circular(12),
              child: Column(
                children: [
                  Row(
                    children: [
                      if (index > 0)
                        Expanded(
                          child: Container(
                            height: 2,
                            color: complete || active
                                ? colors.primary
                                : colors.outlineVariant,
                          ),
                        ),
                      AnimatedContainer(
                        duration: const Duration(milliseconds: 180),
                        width: active ? 30 : 25,
                        height: active ? 30 : 25,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: complete || active
                              ? colors.primary
                              : colors.surfaceContainerHighest,
                        ),
                        child: Icon(
                          complete
                              ? Icons.check_rounded
                              : [
                                  Icons.place_outlined,
                                  Icons.edit_note_rounded,
                                  Icons.send_rounded,
                                ][index],
                          size: 15,
                          color: complete || active
                              ? colors.onPrimary
                              : colors.onSurfaceVariant,
                        ),
                      ),
                      if (index < labels.length - 1)
                        Expanded(
                          child: Container(
                            height: 2,
                            color: complete
                                ? colors.primary
                                : colors.outlineVariant,
                          ),
                        ),
                    ],
                  ),
                  const SizedBox(height: 5),
                  Text(
                    labels[index],
                    maxLines: 1,
                    style: TextStyle(
                      fontSize: 10,
                      fontWeight: active ? FontWeight.w700 : FontWeight.w500,
                      color: active ? colors.primary : colors.onSurfaceVariant,
                    ),
                  ),
                ],
              ),
            ),
          );
        }),
      ),
    );
  }

  Widget sectionCard({
    required IconData icon,
    required String title,
    required Widget child,
  }) {
    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Icon(
                  icon,
                  size: 18,
                  color: Theme.of(context).colorScheme.primary,
                ),
                const SizedBox(width: 8),
                Text(
                  title,
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
              ],
            ),
            const SizedBox(height: 12),
            child,
          ],
        ),
      ),
    );
  }

  Widget locationSelect({
    required String label,
    required String hint,
    required String? value,
    required Map<String, String> options,
    required ValueChanged<String?> onChanged,
  }) {
    return HelpdeskSelectField<String>(
      key: ValueKey((label, value)),
      initialValue: options.containsKey(value) ? value : null,
      decoration: InputDecoration(labelText: label),
      hint: Text(hint, maxLines: 1, overflow: TextOverflow.ellipsis),
      disabledHint: Text(hint, maxLines: 1, overflow: TextOverflow.ellipsis),
      items: [
        for (final option in options.entries)
          DropdownMenuItem(
            value: option.key,
            child: Text(
              option.value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
            ),
          ),
      ],
      onChanged: options.isEmpty ? null : onChanged,
    );
  }

  Widget locationStep() {
    final campusOptions = _orderedCampusOptions({
      for (final building in buildings)
        if (asRows(building['rooms']).isNotEmpty)
          campusKey(building): campusName(building),
    });
    final buildingOptions = {
      for (final building in buildings)
        if (campusKey(building) == campusId &&
            asRows(building['rooms']).isNotEmpty)
          buildingKey(building): (building['name'] ?? building['code'])
              .toString(),
    };
    final buildingRooms = rooms;
    final floors = buildingRooms.map(floorKey).toSet().toList()
      ..sort(
        (a, b) => (int.tryParse(a) ?? 100).compareTo(int.tryParse(b) ?? 100),
      );
    final roomOptions = {
      for (final room in buildingRooms)
        if (room['id'] != null && (floor.isEmpty || floorKey(room) == floor))
          room['id'].toString(): (room['name'] ?? room['code'] ?? '')
              .toString(),
    };
    return ButtonTheme(
      alignedDropdown: true,
      child: Column(
        children: [
          sectionCard(
            icon: Icons.location_on_outlined,
            title: 'Nơi xảy ra sự cố',
            child: Column(
              children: [
                locationSelect(
                  label: 'Cơ sở',
                  hint: campusOptions.isEmpty
                      ? 'Chưa có phòng học'
                      : 'Chọn cơ sở',
                  value: campusId,
                  options: campusOptions,
                  onChanged: (value) => setState(() {
                    campusId = value;
                    buildingId = null;
                    floor = '';
                    roomId = null;
                  }),
                ),
                const SizedBox(height: 10),
                locationSelect(
                  label: 'Tòa nhà',
                  hint: campusId == null ? 'Chọn cơ sở trước' : 'Chọn tòa nhà',
                  value: buildingId,
                  options: buildingOptions,
                  onChanged: (value) => setState(() {
                    buildingId = value;
                    floor = '';
                    roomId = null;
                  }),
                ),
                const SizedBox(height: 10),
                locationSelect(
                  label: 'Tầng',
                  hint: 'Chọn tòa nhà trước',
                  value: floor,
                  options: {
                    if (floors.isNotEmpty) '': 'Tất cả tầng',
                    for (final value in floors) value: floorLabel(value),
                  },
                  onChanged: (value) => setState(() {
                    floor = value ?? '';
                    final room = selectedRoom;
                    if (floor.isNotEmpty &&
                        room != null &&
                        floorKey(room) != floor) {
                      roomId = null;
                    }
                  }),
                ),
                const SizedBox(height: 10),
                locationSelect(
                  label: 'Phòng',
                  hint: buildingId == null
                      ? 'Chọn tòa nhà trước'
                      : 'Chọn phòng',
                  value: roomId,
                  options: roomOptions,
                  onChanged: (value) => setState(() => roomId = value),
                ),
                const SizedBox(height: 8),
                Align(
                  alignment: Alignment.centerRight,
                  child: TextButton.icon(
                    onPressed: scanRoom,
                    icon: const Icon(Icons.qr_code_scanner_rounded, size: 18),
                    label: const Text('Quét mã phòng'),
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 10),
          sectionCard(
            icon: Icons.category_outlined,
            title: 'Danh mục',
            child: HelpdeskSelectField<String>(
              initialValue:
                  categories.any((item) => item['id']?.toString() == categoryId)
                  ? categoryId
                  : null,
              decoration: const InputDecoration(labelText: 'Loại sự cố'),
              items: categories
                  .map(
                    (category) => DropdownMenuItem(
                      value: category['id']?.toString(),
                      child: Text(
                        category['name']?.toString() ?? '',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  )
                  .toList(),
              onChanged: (value) => setState(() => categoryId = value),
            ),
          ),
        ],
      ),
    );
  }

  Widget detailsStep() {
    return Column(
      children: [
        sectionCard(
          icon: Icons.edit_note_rounded,
          title: 'Mô tả sự cố',
          child: Column(
            children: [
              TextField(
                controller: title,
                maxLength: 180,
                onChanged: aiSummary.isEmpty ? null : (_) => setState(() {}),
                decoration: const InputDecoration(labelText: 'Tiêu đề'),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: description,
                minLines: 4,
                maxLines: 7,
                maxLength: 5000,
                onChanged: aiSummary.isEmpty ? null : (_) => setState(() {}),
                decoration: const InputDecoration(labelText: 'Mô tả chi tiết'),
              ),
            ],
          ),
        ),
        if (hasMatchingAiSummary) ...[
          const SizedBox(height: 10),
          sectionCard(
            icon: Icons.auto_awesome_outlined,
            title: 'Tóm tắt AI',
            child: CheckboxListTile(
              contentPadding: EdgeInsets.zero,
              controlAffinity: ListTileControlAffinity.leading,
              title: const Text('Gửi kèm cho kỹ thuật viên'),
              subtitle: Text(aiSummary),
              value: includeAiSummary,
              onChanged: (value) =>
                  setState(() => includeAiSummary = value ?? false),
            ),
          ),
        ],
        const SizedBox(height: 10),
        sectionCard(
          icon: Icons.tune_rounded,
          title: 'Thông tin thêm',
          child: Column(
            children: [
              TextField(
                controller: phone,
                keyboardType: TextInputType.phone,
                decoration: const InputDecoration(
                  labelText: 'Số điện thoại (tùy chọn)',
                  prefixIcon: Icon(Icons.phone_outlined),
                ),
              ),
              const SizedBox(height: 8),
              HelpdeskSelectField<String>(
                initialValue: priority,
                decoration: const InputDecoration(labelText: 'Mức ưu tiên'),
                items: const [
                  DropdownMenuItem(value: 'low', child: Text('Thấp')),
                  DropdownMenuItem(value: 'normal', child: Text('Bình thường')),
                  DropdownMenuItem(value: 'high', child: Text('Cao')),
                  DropdownMenuItem(value: 'urgent', child: Text('Khẩn cấp')),
                ],
                onChanged: (value) =>
                    setState(() => priority = value ?? 'normal'),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget reviewStep() {
    final colors = Theme.of(context).colorScheme;
    final building = selectedBuilding;
    final room = selectedRoom;
    final category = categories
        .where((item) => item['id']?.toString() == categoryId)
        .firstOrNull;
    return Column(
      children: [
        sectionCard(
          icon: Icons.fact_check_outlined,
          title: 'Kiểm tra phiếu',
          child: Column(
            children: [
              _ReviewRow(
                label: 'Địa điểm',
                value: [
                  if (building != null) ...[
                    campusName(building),
                    building['name'],
                  ],
                  if (room != null) ...[
                    floorLabel(floorKey(room)),
                    room['name'] ?? room['code'],
                  ],
                ].whereType<String>().join(' · '),
              ),
              _ReviewRow(
                label: 'Danh mục',
                value: category?['name']?.toString() ?? '',
              ),
              _ReviewRow(label: 'Tiêu đề', value: title.text.trim()),
              _ReviewRow(
                label: 'Ưu tiên',
                value: _priorityLabel(priority),
              ),
              if (phone.text.trim().isNotEmpty)
                _ReviewRow(label: 'Điện thoại', value: phone.text.trim()),
              const Divider(height: 18),
              Align(
                alignment: Alignment.centerLeft,
                child: Text(
                  description.text.trim(),
                  maxLines: 5,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 10),
        sectionCard(
          icon: Icons.photo_library_outlined,
          title: requiresEvidence ? 'Ảnh minh chứng *' : 'Ảnh minh chứng',
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      requiresEvidence
                          ? '${photos.length}/5 ảnh · Bắt buộc ít nhất 1 ảnh'
                          : '${photos.length}/5 ảnh',
                      style: TextStyle(
                        color: colors.onSurfaceVariant,
                        fontSize: 12,
                      ),
                    ),
                  ),
                  OutlinedButton.icon(
                    onPressed: addPhoto,
                    icon: const Icon(
                      Icons.add_photo_alternate_outlined,
                      size: 18,
                    ),
                    label: const Text('Thêm ảnh'),
                  ),
                ],
              ),
              if (photos.isNotEmpty) ...[
                const SizedBox(height: 8),
                GridView.builder(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                    crossAxisCount: 3,
                    crossAxisSpacing: 8,
                    mainAxisSpacing: 8,
                  ),
                  itemCount: photos.length,
                  itemBuilder: (context, index) {
                    final photo = photos[index];
                    return ClipRRect(
                      borderRadius: BorderRadius.circular(12),
                      child: Stack(
                        fit: StackFit.expand,
                        children: [
                          Image.file(
                            File(photo.path),
                            fit: BoxFit.cover,
                            errorBuilder: (_, _, _) => ColoredBox(
                              color: colors.surfaceContainerHighest,
                              child: const Icon(Icons.image_outlined),
                            ),
                          ),
                          Positioned(
                            top: 4,
                            right: 4,
                            child: Material(
                              color: Colors.black54,
                              shape: const CircleBorder(),
                              child: InkWell(
                                onTap: () => removePhoto(photo),
                                customBorder: const CircleBorder(),
                                child: const Padding(
                                  padding: EdgeInsets.all(5),
                                  child: Icon(
                                    Icons.close_rounded,
                                    color: Colors.white,
                                    size: 16,
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
              ],
            ],
          ),
        ),
      ],
    );
  }

  @override
  void initState() {
    super.initState();
    title.text = (widget.draft['title'] ?? '').toString();
    description.text = (widget.draft['description'] ?? '').toString();
    loadOptions();
  }

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;
    final steps = [locationStep(), detailsStep(), reviewStep()];
    return Scaffold(
      appBar: widget.embedded ? null : AppBar(title: const Text('Báo sự cố')),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : Column(
              children: [
                stepIndicator(colors),
                Expanded(
                  child: AnimatedSwitcher(
                    duration: const Duration(milliseconds: 200),
                    child: SingleChildScrollView(
                      key: ValueKey(currentStep),
                      padding: const EdgeInsets.fromLTRB(14, 4, 14, 14),
                      child: steps[currentStep],
                    ),
                  ),
                ),
                SafeArea(
                  top: false,
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(14, 8, 14, 10),
                    child: Row(
                      children: [
                        if (currentStep > 0) ...[
                          Expanded(
                            child: OutlinedButton.icon(
                              onPressed: saving
                                  ? null
                                  : () => setState(() => currentStep--),
                              icon: const Icon(
                                Icons.arrow_back_rounded,
                                size: 18,
                              ),
                              label: const Text('Quay lại'),
                            ),
                          ),
                          const SizedBox(width: 10),
                        ],
                        Expanded(
                          flex: currentStep == 0 ? 1 : 2,
                          child: FilledButton.icon(
                            onPressed: saving
                                ? null
                                : (currentStep == 2 ? submit : continueStep),
                            icon: saving
                                ? const SizedBox(
                                    width: 17,
                                    height: 17,
                                    child: CircularProgressIndicator(
                                      strokeWidth: 2,
                                    ),
                                  )
                                : Icon(
                                    currentStep == 2
                                        ? Icons.send_rounded
                                        : Icons.arrow_forward_rounded,
                                    size: 18,
                                  ),
                            label: Text(
                              saving
                                  ? 'Đang gửi...'
                                  : currentStep == 2
                                  ? 'Gửi phiếu'
                                  : 'Tiếp tục',
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
    );
  }
}

class _ReviewRow extends StatelessWidget {
  const _ReviewRow({required this.label, required this.value});
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 4),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 86,
          child: Text(
            label,
            style: TextStyle(
              color: Theme.of(context).colorScheme.onSurfaceVariant,
              fontSize: 12,
            ),
          ),
        ),
        Expanded(
          child: Text(
            value,
            style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
          ),
        ),
      ],
    ),
  );
}

class QrScanPage extends StatefulWidget {
  const QrScanPage({super.key});

  @override
  State<QrScanPage> createState() => _QrScanPageState();
}

class _QrScanPageState extends State<QrScanPage>
    with SingleTickerProviderStateMixin {
  final MobileScannerController scanner = MobileScannerController();
  late final AnimationController scanAnimation;
  bool handled = false;

  @override
  void initState() {
    super.initState();
    scanAnimation = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 1500),
    )..repeat(reverse: true);
  }

  @override
  void dispose() {
    scanAnimation.dispose();
    scanner.dispose();
    super.dispose();
  }

  void onDetect(BarcodeCapture capture) {
    if (handled || capture.barcodes.isEmpty) return;
    final value = capture.barcodes.first.rawValue;
    if (value == null || value.isEmpty) return;
    handled = true;
    final uri = Uri.tryParse(value);
    final code = uri != null && uri.pathSegments.isNotEmpty
        ? uri.pathSegments.last
        : value;
    Navigator.pop(context, code);
  }

  Future<void> toggleTorch() async {
    try {
      await scanner.toggleTorch();
    } catch (_) {
      if (mounted) toast(context, 'Không thể bật đèn pin của máy ảnh.');
    }
  }

  Future<void> switchCamera() async {
    try {
      await scanner.switchCamera();
    } catch (_) {
      if (mounted) toast(context, 'Không thể đổi camera.');
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: const Color(0xFF071522),
    body: LayoutBuilder(
      builder: (context, constraints) {
        final scanWindow = math.min(constraints.maxWidth * .76, 310.0);
        return Stack(
          fit: StackFit.expand,
          children: [
            MobileScanner(controller: scanner, onDetect: onDetect),
            AnimatedBuilder(
              animation: scanAnimation,
              builder: (context, _) => CustomPaint(
                painter: _QrScannerOverlayPainter(
                  windowSize: scanWindow,
                  progress: scanAnimation.value,
                ),
              ),
            ),
            SafeArea(
              child: Column(
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(14, 8, 18, 0),
                    child: Row(
                      children: [
                        IconButton.filledTonal(
                          onPressed: () => Navigator.pop(context),
                          style: IconButton.styleFrom(
                            backgroundColor: Colors.white.withValues(
                              alpha: .14,
                            ),
                            foregroundColor: Colors.white,
                          ),
                          icon: const Icon(Icons.arrow_back_rounded),
                        ),
                        const SizedBox(width: 8),
                        const Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Quét mã phòng',
                                style: TextStyle(
                                  color: Colors.white,
                                  fontSize: 18,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                              SizedBox(height: 3),
                              Text(
                                'Đưa mã QR vào trong khung',
                                style: TextStyle(
                                  color: Color(0xFFD4E5F3),
                                  fontSize: 12,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                  const Spacer(),
                  SizedBox(width: scanWindow, height: scanWindow),
                  const Spacer(),
                  Container(
                    width: double.infinity,
                    margin: const EdgeInsets.fromLTRB(18, 0, 18, 18),
                    padding: const EdgeInsets.fromLTRB(18, 16, 18, 12),
                    decoration: BoxDecoration(
                      color: const Color(0xE6102233),
                      border: Border.all(
                        color: Colors.white.withValues(alpha: .14),
                      ),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: Column(
                      children: [
                        const Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(
                              Icons.center_focus_strong_rounded,
                              color: Color(0xFF73C7FF),
                              size: 19,
                            ),
                            SizedBox(width: 8),
                            Text(
                              'Giữ mã QR trong khung để quét tự động',
                              textAlign: TextAlign.center,
                              style: TextStyle(
                                color: Colors.white,
                                fontSize: 12,
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 14),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            OutlinedButton.icon(
                              onPressed: toggleTorch,
                              style: OutlinedButton.styleFrom(
                                foregroundColor: Colors.white,
                                side: BorderSide(
                                  color: Colors.white.withValues(alpha: .28),
                                ),
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 14,
                                ),
                              ),
                              icon: const Icon(
                                Icons.flashlight_on_rounded,
                                size: 18,
                              ),
                              label: const Text('Đèn pin'),
                            ),
                            const SizedBox(width: 10),
                            OutlinedButton.icon(
                              onPressed: switchCamera,
                              style: OutlinedButton.styleFrom(
                                foregroundColor: Colors.white,
                                side: BorderSide(
                                  color: Colors.white.withValues(alpha: .28),
                                ),
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 14,
                                ),
                              ),
                              icon: const Icon(
                                Icons.cameraswitch_rounded,
                                size: 18,
                              ),
                              label: const Text('Đổi camera'),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ],
        );
      },
    ),
  );
}

class _QrScannerOverlayPainter extends CustomPainter {
  const _QrScannerOverlayPainter({
    required this.windowSize,
    required this.progress,
  });

  final double windowSize;
  final double progress;

  @override
  void paint(Canvas canvas, Size size) {
    final scanRect = Rect.fromCenter(
      center: Offset(size.width / 2, size.height / 2),
      width: windowSize,
      height: windowSize,
    );
    final roundedRect = RRect.fromRectAndRadius(
      scanRect,
      const Radius.circular(24),
    );
    final shade = Path()
      ..fillType = PathFillType.evenOdd
      ..addRect(Offset.zero & size)
      ..addRRect(roundedRect);
    canvas.drawPath(shade, Paint()..color = const Color(0x9907121E));

    canvas.drawRRect(
      roundedRect,
      Paint()
        ..color = Colors.white.withValues(alpha: .35)
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.2,
    );

    const corner = 27.0;
    final corners = <Path>[
      Path()
        ..moveTo(scanRect.left, scanRect.top + corner)
        ..lineTo(scanRect.left, scanRect.top + 24)
        ..quadraticBezierTo(
          scanRect.left,
          scanRect.top,
          scanRect.left + 24,
          scanRect.top,
        )
        ..lineTo(scanRect.left + corner, scanRect.top),
      Path()
        ..moveTo(scanRect.right - corner, scanRect.top)
        ..lineTo(scanRect.right - 24, scanRect.top)
        ..quadraticBezierTo(
          scanRect.right,
          scanRect.top,
          scanRect.right,
          scanRect.top + 24,
        )
        ..lineTo(scanRect.right, scanRect.top + corner),
      Path()
        ..moveTo(scanRect.left, scanRect.bottom - corner)
        ..lineTo(scanRect.left, scanRect.bottom - 24)
        ..quadraticBezierTo(
          scanRect.left,
          scanRect.bottom,
          scanRect.left + 24,
          scanRect.bottom,
        )
        ..lineTo(scanRect.left + corner, scanRect.bottom),
      Path()
        ..moveTo(scanRect.right - corner, scanRect.bottom)
        ..lineTo(scanRect.right - 24, scanRect.bottom)
        ..quadraticBezierTo(
          scanRect.right,
          scanRect.bottom,
          scanRect.right,
          scanRect.bottom - 24,
        )
        ..lineTo(scanRect.right, scanRect.bottom - corner),
    ];
    final cornerPaint = Paint()
      ..color = const Color(0xFF73C7FF)
      ..style = PaintingStyle.stroke
      ..strokeWidth = 4
      ..strokeCap = StrokeCap.round;
    for (final path in corners) {
      canvas.drawPath(path, cornerPaint);
    }

    canvas.save();
    canvas.clipRRect(roundedRect);
    final lineY = scanRect.top + 22 + (scanRect.height - 44) * progress;
    canvas.drawLine(
      Offset(scanRect.left + 18, lineY),
      Offset(scanRect.right - 18, lineY),
      Paint()
        ..color = const Color(0xFF73C7FF)
        ..strokeWidth = 2.2
        ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 4),
    );
    canvas.restore();
  }

  @override
  bool shouldRepaint(covariant _QrScannerOverlayPainter oldDelegate) =>
      oldDelegate.progress != progress || oldDelegate.windowSize != windowSize;
}

class _IncidentBrief extends StatelessWidget {
  const _IncidentBrief({required this.ticket});
  final Map<String, dynamic> ticket;

  @override
  Widget build(BuildContext context) {
    final brief = asMap(ticket['incident_brief']);
    final original = ticket['description']?.toString().trim() ?? '';
    final summary = brief['summary']?.toString().trim() ?? '';
    final tools = (brief['tools'] as List?)?.whereType<String>().toList() ?? [];
    final theme = Theme.of(context);
    if (original.isEmpty && summary.isEmpty && tools.isEmpty) {
      return const SizedBox.shrink();
    }

    return Padding(
      padding: const EdgeInsets.only(top: 14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (summary.isNotEmpty) ...[
            Text(brief['ai'] == true ? 'AI tổng hợp' : 'Tóm tắt báo cáo',
              style: theme.textTheme.labelLarge),
            const SizedBox(height: 6),
          ],
          if (summary.isNotEmpty || original.isNotEmpty)
            Text(summary.isNotEmpty ? summary : original,
              style: theme.textTheme.bodyLarge),
          if (tools.isNotEmpty) ...[
            const SizedBox(height: 14),
            Text('Dụng cụ gợi ý', style: theme.textTheme.titleSmall),
            const SizedBox(height: 4),
            Wrap(
              spacing: 8,
              runSpacing: 4,
              children: [for (final item in tools) Chip(label: Text(item))],
            ),
          ],
          if (summary.isNotEmpty && original.isNotEmpty)
            ExpansionTile(
              tilePadding: EdgeInsets.zero,
              expandedAlignment: Alignment.centerLeft,
              title: const Text('Xem báo cáo gốc'),
              children: [Text(original, style: theme.textTheme.bodyMedium)],
            ),
        ],
      ),
    );
  }
}

class TicketDetailPage extends StatefulWidget {
  const TicketDetailPage({super.key, required this.ticket});
  final Map<String, dynamic> ticket;
  @override
  State<TicketDetailPage> createState() => _TicketDetailPageState();
}

class _TicketDetailPageState extends State<TicketDetailPage> {
  bool loading = true;
  bool busy = false;
  Map<String, dynamic> ticket = {};
  List<Map<String, dynamic>> eligibleStaff = [];

  int get id =>
      int.tryParse((ticket['id'] ?? widget.ticket['id']).toString()) ?? 0;
  AppState get app => AppScope.stateOf(context);

  Future<void> load() async {
    setState(() => loading = true);
    try {
      final result = asMap(await app.api.get('/tickets/' + id.toString()));
      ticket = asMap(result['data']);
      eligibleStaff = asRows(ticket['eligible_staff']);
    } catch (e) {
      if (mounted) toast(context, readableError(e));
      ticket = widget.ticket;
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> act(Future<dynamic> Function() action) async {
    setState(() => busy = true);
    try {
      final result = asMap(await action());
      if (mounted)
        toast(context, result['message']?.toString() ?? 'Đã cập nhật.');
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> updateProgress(bool resolved) async {
    if (busy) return;
    setState(() => busy = true);
    final devices = <Map<String, dynamic>>[];
    String? deviceNotice;
    try {
      if (resolved && ticket['room_id'] != null) {
        try {
          final catalog = asMap(await app.api.get('/knowledge', query: {
            'room_id': ticket['room_id'],
          }));
          devices.addAll(asRows(asMap(catalog['data'])['devices']).where(
            (device) => device['category_id']?.toString() == ticket['category_id']?.toString(),
          ));
        } catch (_) {
          deviceNotice = 'Chưa tải được danh sách thiết bị. Bạn vẫn có thể gửi kết quả; thiết bị được bổ sung trên web.';
        }
      }
      if (!mounted) return;
      setState(() => busy = false);
      final input = await showDialog<TicketProgressInput>(
        context: context,
        builder: (_) => TicketProgressDialog(
          resolved: resolved,
          devices: devices,
          equipmentId: ticket['equipment_id']?.toString(),
          deviceNotice: deviceNotice,
        ),
      );
      if (input == null || !mounted) return;
      await act(() => app.api.upload(
        '/staff/tickets/$id/status',
        fields: input.fields,
        files: {'attachments[]': input.photos},
      ));
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> assign() async {
    final appState = AppScope.stateOf(context);
    if (eligibleStaff.isEmpty) {
      toast(context, 'Không có nhân viên phù hợp danh mục phiếu này.');
      return;
    }
    String? staffId = ticket['assigned_to_id']?.toString();
    final note = TextEditingController();
    DateTime selected = _vietnamNow().add(const Duration(hours: 1));
    int durationMinutes = 60;
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: const Text('Phân công xử lý'),
          content: SingleChildScrollView(
            child: Column(
            mainAxisSize: MainAxisSize.min,
            spacing: 12,
            children: [
              HelpdeskSelectField<String>(
                initialValue: eligibleStaff.any((s) => s['id']?.toString() == staffId)
                    ? staffId
                    : null,
                decoration: const InputDecoration(
                  labelText: 'Nhân viên phù hợp',
                ),
                items: eligibleStaff
                    .map(
                      (s) => DropdownMenuItem(
                        value: s['id']?.toString(),
                        child: Text(s['name']?.toString() ?? ''),
                      ),
                    )
                    .toList(),
                onChanged: (v) => update(() => staffId = v),
              ),
              ListTile(
                contentPadding: EdgeInsets.zero,
                title: const Text('Thời gian hẹn'),
                subtitle: Text(displayDateTime(_scheduleTime(selected))),
                trailing: const Icon(Icons.calendar_month),
                onTap: () async {
                  final date = await showDatePicker(
                    context: dialog,
                    initialDate: selected,
                    firstDate: _vietnamNow(),
                    lastDate: _vietnamNow().add(const Duration(days: 365)),
                  );
                  if (date == null || !dialog.mounted) return;
                  final time = await showTimePicker(
                    context: dialog,
                    initialTime: TimeOfDay.fromDateTime(selected),
                  );
                  if (time == null) return;
                  update(
                    () => selected = DateTime(
                      date.year,
                      date.month,
                      date.day,
                      time.hour,
                      time.minute,
                    ),
                  );
                },
              ),
              if (staffId != null)
                FutureBuilder<dynamic>(
                  future: appState.api.get(
                    '/admin/schedule-availability?date=${selected.toIso8601String().substring(0, 10)}&staff_id=$staffId',
                  ),
                  builder: (context, snapshot) {
                    if (!snapshot.hasData && !snapshot.hasError) {
                      return const Text('Đang tải lịch nhân viên...');
                    }
                    if (snapshot.hasError) return const Text('Không thể tải lịch nhân viên.');
                    final slots = asRows(asMap(snapshot.data)['data']);
                    final rows = slots.map((slot) {
                      String clock(dynamic value) {
                        final time = _vietnamDateTime(value);
                        if (time == null) return '--:--';
                        return '${time.hour.toString().padLeft(2, '0')}:${time.minute.toString().padLeft(2, '0')}';
                      }
                      return '${clock(slot['starts_at'])} - ${clock(slot['ends_at'])}';
                    }).toList();
                    final summary = rows.isEmpty ? 'Chưa có ca nào trong ngày này.' : rows.join(', ');
                    return Align(
                      alignment: Alignment.centerLeft,
                      child: Text('Ca đã có trong ngày: $summary'),
                    );
                  },
                ),
              HelpdeskSelectField<int>(
                initialValue: durationMinutes,
                decoration: InputDecoration(labelText: 'Thời lượng dự kiến'),
                items: [30, 60, 90, 120, 180, 240]
                    .map((minutes) => DropdownMenuItem(
                          value: minutes,
                          child: Text('$minutes phút'),
                        ))
                    .toList(),
                onChanged: (value) => update(() => durationMinutes = value ?? 60),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: note,
                maxLines: 2,
                decoration: const InputDecoration(
                  labelText: 'Ghi chú phân công',
                ),
              ),
            ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Phân công'),
            ),
          ],
        ),
      ),
    );
    if (ok != true || staffId == null) return;
    if (note.text.trim().isEmpty) {
      toast(context, 'Nhập ghi chú phân công.');
      return;
    }
    await act(
      () => app.api.post(
        '/admin/tickets/' + id.toString() + '/assign',
        body: {
          'staff_id': staffId,
          'scheduled_at': _scheduleTime(selected),
          'duration_minutes': durationMinutes,
          'note': note.text.trim(),
        },
      ),
    );
  }

  Future<void> closeOrReopen(bool reopen) async {
    final note = TextEditingController();
    if (reopen) {
      final accepted = await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          title: const Text('Yêu cầu xử lý lại'),
          content: TextField(
            controller: note,
            maxLines: 3,
            decoration: const InputDecoration(labelText: 'Lý do (bắt buộc)'),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Gửi yêu cầu'),
            ),
          ],
        ),
      );
      if (accepted != true) return;
    } else {
      final accepted = await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          title: const Text('Xác nhận hoàn thành?'),
          content: const Text(
            'Đóng phiếu sau khi đã kiểm tra kết quả và ảnh sửa chữa.',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Đóng phiếu'),
            ),
          ],
        ),
      );
      if (accepted != true) return;
    }
    if (reopen && note.text.trim().isEmpty) {
      toast(context, 'Nhập lý do yêu cầu xử lý lại.');
      return;
    }
    await act(
      () => app.api.post(
        '/admin/tickets/' + id.toString() + (reopen ? '/reopen' : '/close'),
        body: {'note': note.text.trim()},
      ),
    );
  }

  Future<void> acknowledge(int scheduleId) => act(
    () => app.api.post(
      '/staff/schedules/' + scheduleId.toString() + '/acknowledge',
    ),
  );

  Future<void> editReport() async {
    final room = asMap(ticket['room']);
    final building = asMap(room['building']);
    final category = asMap(ticket['category']);
    final title = TextEditingController(
      text: ticket['title']?.toString() ?? '',
    );
    final description = TextEditingController(
      text: ticket['description']?.toString() ?? '',
    );
    final phone = TextEditingController(
      text: ticket['reporter_phone']?.toString() ?? '',
    );
    var categoryId = (ticket['category_id'] ?? category['id'])?.toString();
    var priority = ticket['priority']?.toString() ?? 'normal';
    final photos = <XFile>[];
    var removePhotos = false;
    final categories = asRows(asMap(await app.api.get('/categories'))['data']);
    final buildings = asRows(asMap(await app.api.get('/buildings'))['data']);
    var buildingCode = building['code']?.toString() ?? '';
    var roomId = room['id']?.toString() ?? ticket['room_id']?.toString() ?? '';
    var roomCode =
        room['qr_code']?.toString() ?? room['code']?.toString() ?? '';
    List<Map<String, dynamic>> roomChoices() {
      for (final item in buildings) {
        if (item['code']?.toString() == buildingCode)
          return asRows(item['rooms']);
      }
      return [];
    }

    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: const Text('Sửa phiếu đang chờ'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: title,
                  decoration: const InputDecoration(labelText: 'Tiêu đề'),
                ),
                TextField(
                  controller: description,
                  maxLines: 4,
                  decoration: const InputDecoration(labelText: 'Mô tả'),
                ),
                TextField(
                  controller: phone,
                  decoration: const InputDecoration(labelText: 'Điện thoại'),
                ),
                HelpdeskSelectField<String>(
                  initialValue: buildingCode,
                  decoration: const InputDecoration(labelText: 'Tòa nhà'),
                  items: buildings
                      .map(
                        (item) => DropdownMenuItem(
                          value: item['code']?.toString(),
                          child: Text(item['name']?.toString() ?? ''),
                        ),
                      )
                      .toList(),
                  onChanged: (value) => update(() {
                    buildingCode = value ?? '';
                    roomId = '';
                    roomCode = '';
                  }),
                ),
                HelpdeskSelectField<String>(
                  key: ValueKey(buildingCode),
                  initialValue:
                      roomChoices().any(
                        (item) => item['id']?.toString() == roomId,
                      )
                      ? roomId
                      : null,
                  decoration: const InputDecoration(labelText: 'Phòng'),
                  items: roomChoices()
                      .map(
                        (item) => DropdownMenuItem(
                          value: item['id']?.toString(),
                          child: Text(item['name']?.toString() ?? ''),
                        ),
                      )
                      .toList(),
                  onChanged: (value) {
                    if (value == null) return;
                    final selected = roomChoices().firstWhere(
                      (item) => item['id']?.toString() == value,
                    );
                    update(() {
                      roomId = value;
                      roomCode =
                          selected['qr_code']?.toString() ??
                          selected['code']?.toString() ??
                          '';
                    });
                  },
                ),
                HelpdeskSelectField<String>(
                  initialValue:
                      categories.any((c) => c['id']?.toString() == categoryId)
                      ? categoryId
                      : null,
                  decoration: const InputDecoration(labelText: 'Danh mục'),
                  items: categories
                      .map(
                        (c) => DropdownMenuItem(
                          value: c['id']?.toString(),
                          child: Text(c['name']?.toString() ?? ''),
                        ),
                      )
                      .toList(),
                  onChanged: (v) => update(() => categoryId = v),
                ),
                HelpdeskSelectField<String>(
                  initialValue: priority,
                  decoration: const InputDecoration(labelText: 'Mức ưu tiên'),
                  items: const [
                    DropdownMenuItem(value: 'low', child: Text('Thấp')),
                    DropdownMenuItem(
                      value: 'normal',
                      child: Text('Bình thường'),
                    ),
                    DropdownMenuItem(value: 'high', child: Text('Cao')),
                    DropdownMenuItem(value: 'urgent', child: Text('Khẩn cấp')),
                  ],
                  onChanged: (value) =>
                      update(() => priority = value ?? 'normal'),
                ),
                OutlinedButton.icon(
                  onPressed: () async {
                    final picked = await ImagePicker().pickMultiImage(
                      imageQuality: 85,
                      limit: 5,
                    );
                    if (dialog.mounted)
                      update(() {
                        photos
                          ..clear()
                          ..addAll(picked.take(5));
                      });
                  },
                  icon: const Icon(Icons.add_a_photo_outlined),
                  label: Text(
                    'Thay ảnh báo cáo (' + photos.length.toString() + '/5)',
                  ),
                ),
                if (asRows(ticket['attachments']).isNotEmpty)
                  CheckboxListTile(
                    title: const Text('Xóa ảnh báo cáo hiện tại'),
                    value: removePhotos,
                    onChanged: (value) =>
                        update(() => removePhotos = value ?? false),
                  ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Lưu'),
            ),
          ],
        ),
      ),
    );
    if (ok != true || categoryId == null) return;
    if (roomId.isEmpty || buildingCode.isEmpty || roomCode.isEmpty) {
      toast(context, 'Chọn tòa nhà và phòng.');
      return;
    }
    await act(
      () => app.api.upload(
        '/tickets/' + id.toString(),
        fields: {
          'phone': phone.text.trim(),
          'room_code': roomCode,
          'room_id': roomId,
          'building_code': buildingCode,
          'title': title.text.trim(),
          'description': description.text.trim(),
          'category_id': categoryId ?? '',
          'priority': priority,
          if (removePhotos && photos.isEmpty) 'remove_attachments': '1',
        },
        files: {'attachments[]': photos},
      ),
    );
  }

  @override
  void initState() {
    super.initState();
    ticket = widget.ticket;
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) {
    final role = app.role;
    final schedules = asRows(ticket['schedules']);
    final logs = asRows(ticket['logs']);
    final attachments = asRows(ticket['attachments']);
    final aiReview = asMap(ticket['ai_review']);
    final autoReview = asMap(ticket['auto_review']);
    final colors = Theme.of(context).colorScheme;
    final status = ticket['status']?.toString() ?? '';
    final isReporter =
        ticket['reporter_id']?.toString() == app.user?['id']?.toString();
    return Scaffold(
      appBar: AppBar(
        title: Text(ticket['ticket_number']?.toString() ?? 'Chi tiết phiếu'),
      ),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Expanded(
                              child: Text(
                                ticket['title']?.toString() ?? '',
                                style: Theme.of(context).textTheme.titleLarge
                                    ?.copyWith(
                                      color: colors.onSurface,
                                      fontWeight: FontWeight.w800,
                                    ),
                              ),
                            ),
                            const SizedBox(width: 8),
                            _StatusChip(status: status),
                          ],
                        ),
                        _IncidentBrief(ticket: ticket),
                        const Divider(height: 24),
                        _detailRow(
                          'Phòng',
                          ticket['room_label']?.toString() ??
                              asMap(ticket['room'])['name']?.toString(),
                        ),
                        _detailRow(
                          'Tòa nhà',
                          ticket['building_label']?.toString(),
                        ),
                        _detailRow(
                          'Danh mục',
                          asMap(ticket['category'])['name']?.toString() ??
                              ticket['equipment_label']?.toString(),
                        ),
                        _detailRow(
                          'Ưu tiên',
                          _priorityLabel(
                            ticket['priority_label'] ?? ticket['priority'],
                          ),
                        ),
                        if (asMap(ticket['assignee'])['name'] != null)
                          _detailRow(
                            'Được phân công',
                            asMap(ticket['assignee'])['name'].toString(),
                          ),
                        _detailRow(
                          'Người báo',
                          asMap(ticket['reporter'])['name']?.toString() ??
                              ticket['reporter_name']?.toString(),
                        ),
                        if (ticket['resolution_note'] != null)
                          _detailRow(
                            'Kết quả sửa chữa',
                            ticket['resolution_note'].toString(),
                          ),
                      ],
                    ),
                  ),
                ),
                if (aiReview.isNotEmpty ||
                    (autoReview['enabled'] == true &&
                        status == 'new' &&
                        ticket['assigned_to_id'] == null))
                  Card(
                    color: colors.tertiaryContainer,
                    child: ListTile(
                      leading: const Icon(Icons.auto_awesome_outlined),
                      title: Text(switch (aiReview['outcome']) {
                        'auto_assigned' => 'AI đã hỗ trợ phân công',
                        'manager_review' => 'Cần quản lý kiểm tra',
                        _ => 'Đang chờ rà soát tự động',
                      }),
                      subtitle: Text(aiReview['outcome'] == 'auto_assigned'
                          ? 'Ảnh và nội dung đã được rà soát; nhân viên phù hợp đã được phân công.'
                          : aiReview['outcome'] == 'manager_review'
                              ? (role == 'admin' &&
                                      (aiReview['reason']?.toString() ?? '').isNotEmpty
                                  ? aiReview['reason'].toString()
                                  : 'Quản lý cần kiểm tra và phân công thủ công.')
                              : 'Sau 15 phút chưa được phân công, hệ thống sẽ đối chiếu ảnh và nội dung để chọn nhân viên phù hợp.'),
                    ),
                  ),
                if (isReporter && status == 'new')
                  OutlinedButton.icon(
                    onPressed: busy ? null : editReport,
                    icon: const Icon(Icons.edit_outlined),
                    label: const Text('Sửa phiếu'),
                  ),
                if ((ticket['evidence_purged_at']?.toString() ?? '').isNotEmpty)
                  const Card(
                    child: ListTile(
                      leading: Icon(Icons.auto_delete_outlined),
                      title: Text("Một số ảnh minh chứng đã hết thời hạn lưu trữ và được xóa. Phiếu và lịch sử xử lý vẫn được giữ."),
                    ),
                  ),
                if (attachments.isNotEmpty) ...[
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const _SectionHeading(
                            title: '\u{1ea2}nh \u{0111}\u{00ed}nh k\u{00e8}m',
                            icon: Icons.photo_library_outlined,
                          ),
                          Wrap(
                            spacing: 10,
                            runSpacing: 10,
                            children: attachments.map((attachment) {
                              final asset =
                                  (attachment['url'] ?? attachment['path'])
                                      ?.toString() ??
                                  '';
                              final imageUrl = asset.isEmpty
                                  ? ''
                                  : AppScope.stateOf(context).api
                                        .resolveAssetUrl(asset);
                              return InkWell(
                                borderRadius: BorderRadius.circular(14),
                                onTap: imageUrl.isEmpty
                                    ? null
                                    : () => showDialog<void>(
                                        context: context,
                                        builder: (_) => Dialog(
                                          backgroundColor: Colors.black,
                                          insetPadding: const EdgeInsets.all(
                                            18,
                                          ),
                                          child: InteractiveViewer(
                                            child: Image.network(
                                              imageUrl,
                                              fit: BoxFit.contain,
                                            ),
                                          ),
                                        ),
                                      ),
                                child: ClipRRect(
                                  borderRadius: BorderRadius.circular(14),
                                  child: Container(
                                    width: 116,
                                    height: 116,
                                    color: Theme.of(context)
                                        .colorScheme
                                        .surfaceContainerHighest,
                                    child: imageUrl.isEmpty
                                        ? const Icon(
                                            Icons.image_not_supported_outlined,
                                          )
                                        : Image.network(
                                            imageUrl,
                                            width: 116,
                                            height: 116,
                                            fit: BoxFit.cover,
                                            errorBuilder: (_, __, ___) =>
                                                const Icon(
                                                  Icons.broken_image_outlined,
                                                ),
                                          ),
                                  ),
                                ),
                              );
                            }).toList(),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
                if (schedules.isNotEmpty) ...[
                  const _SectionHeading(
                    title: 'L\u{1ecb}ch x\u{1eed} l\u{00fd}',
                    icon: Icons.event_available_outlined,
                  ),
                  ...schedules.map(
                    (s) => Card(
                      child: ListTile(
                        leading: const Icon(Icons.event_available_outlined),
                        title: Text(displayDateTime(s['starts_at'])),
                        subtitle: Text(
                          (asMap(s['staff'])['name']?.toString() ?? '') +
                              ' · ' +
                              _scheduleStatusLabel(s['status']),
                        ),
                        trailing: role == 'staff' &&
                                app.canAccessPermission('work.schedule.acknowledge') &&
                                s['status'] == 'scheduled'
                            ? IconButton(
                                onPressed: busy
                                    ? null
                                    : () => acknowledge(
                                        int.tryParse(s['id'].toString()) ?? 0,
                                      ),
                                icon: const Icon(Icons.check_circle_outline),
                              )
                            : null,
                      ),
                    ),
                  ),
                ],
                if (logs.isNotEmpty) ...[
                  const _SectionHeading(
                    title: 'L\u{1ecb}ch s\u{1eed}',
                    icon: Icons.history_rounded,
                  ),
                  Card(
                    child: Column(
                      children: [
                        for (var index = 0; index < logs.length; index++) ...[
                          if (index > 0) const Divider(height: 1, indent: 58),
                          ListTile(
                            leading: const Icon(Icons.history_rounded),
                            title: Text(logs[index]['note']?.toString() ?? ''),
                            subtitle: Text(
                              asMap(logs[index]['user'])['name']?.toString() ??
                                  '',
                            ),
                          ),
                        ],
                      ],
                    ),
                  ),
                ],
                if (role == 'admin') ...[
                  if (app.canAccessPermission('ticket.assign') &&
                      ['new', 'reopened', 'assigned'].contains(status))
                    FilledButton.icon(
                      onPressed: busy ? null : assign,
                      icon: const Icon(Icons.assignment_ind),
                      label: const Text('Phân công / đổi lịch'),
                    ),
                  if (app.canAccessPermission('ticket.close') &&
                      status == 'resolved')
                    FilledButton.icon(
                      onPressed: busy ? null : () => closeOrReopen(false),
                      icon: const Icon(Icons.check),
                      label: const Text('Xác nhận hoàn thành'),
                    ),
                  if (app.canAccessPermission('ticket.reopen') &&
                      ['resolved', 'closed'].contains(status))
                    OutlinedButton.icon(
                      onPressed: busy ? null : () => closeOrReopen(true),
                      icon: const Icon(Icons.replay),
                      label: const Text('Yêu cầu xử lý lại'),
                    ),
                ],
                if (role == 'staff' &&
                    app.canAccessPermission('work.ticket.update') &&
                    ticket['assigned_to_id']?.toString() ==
                        app.user?['id']?.toString()) ...[
                  if (['assigned', 'reopened'].contains(status))
                    FilledButton.icon(
                      onPressed: busy ? null : () => updateProgress(false),
                      icon: const Icon(Icons.play_arrow),
                      label: const Text('Bắt đầu xử lý'),
                    ),
                  if (status == 'in_progress')
                    OutlinedButton.icon(
                      onPressed: busy ? null : () => updateProgress(false),
                      icon: const Icon(Icons.note_add_outlined),
                      label: const Text('Lưu tiến độ'),
                    ),
                  if (status == 'in_progress')
                    FilledButton.icon(
                      onPressed: busy ? null : () => updateProgress(true),
                      icon: const Icon(Icons.task_alt),
                      label: const Text('Gửi kết quả và ảnh sửa chữa'),
                    ),
                ],
                if (busy) const Center(child: CircularProgressIndicator()),
              ],
            ),
    );
  }

  Widget _detailRow(String label, String? value) {
    final colors = Theme.of(context).colorScheme;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 125,
            child: Text(
              label,
              style: TextStyle(
                color: isDark
                    ? const Color(0xFFC6D8E8)
                    : const Color(0xFF607B94),
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          Expanded(
            child: Text(
              value ?? '\u2014',
              style: TextStyle(
                color: colors.onSurface,
                fontWeight: FontWeight.w500,
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class SchedulePage extends StatefulWidget {
  const SchedulePage({super.key, required this.isAdmin});
  final bool isAdmin;
  @override
  State<SchedulePage> createState() => _SchedulePageState();
}

class _SchedulePageState extends State<SchedulePage> {
  bool loading = true;
  String? error;
  List<Map<String, dynamic>> schedules = [];
  List<Map<String, dynamic>> maintenance = [];
  List<Map<String, dynamic>> maintenanceRoomStatus = [];
  List<Map<String, dynamic>> overdueSchedules = [];
  List<Map<String, dynamic>> overdueMaintenance = [];
  Timer? _overdueRefreshTimer;
  DateTime anchor = _vietnamNow();
  String range = 'month';
  String planningMode = 'ticket';
  DateTime get rangeStart {
    if (range == 'day') return DateTime(anchor.year, anchor.month, anchor.day);
    if (range == 'week') {
      final day = DateTime(anchor.year, anchor.month, anchor.day);
      return day.subtract(Duration(days: day.weekday - DateTime.monday));
    }
    return DateTime(anchor.year, anchor.month);
  }

  DateTime get rangeEnd {
    if (range == 'day') return rangeStart;
    if (range == 'week') return rangeStart.add(const Duration(days: 6));
    return DateTime(anchor.year, anchor.month + 1, 0);
  }

  String get rangeLabel {
    if (range == 'day') return dayString(anchor);
    if (range == 'week')
      return '${dayString(rangeStart)} - ${dayString(rangeEnd)}';
    return 'Tháng ${anchor.month}/${anchor.year}';
  }

  String dayString(DateTime date) =>
      '${date.year}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

  DateTime? _dateTime(dynamic value) =>
      _vietnamDateTime(value);

  DateTime? _ticketScheduleEnd(Map<String, dynamic> schedule) {
    final explicitEnd = _dateTime(schedule['ends_at']);
    final start = _dateTime(schedule['starts_at']);
    return explicitEnd ?? start?.add(const Duration(hours: 1));
  }

  bool _hasNextWorkAlreadyStarted(
    String? staffId,
    DateTime? currentEnd,
    DateTime now,
  ) {
    if (staffId == null || currentEnd == null) return false;
    final ticketWork = overdueSchedules.any((schedule) {
      final ticket = asMap(schedule['ticket']);
      final startsAt = _dateTime(schedule['starts_at']);
      return schedule['status'] != 'cancelled' &&
          schedule['staff_id']?.toString() == staffId &&
          !['closed', 'resolved', 'rejected'].contains(ticket['status']) &&
          startsAt != null &&
          !startsAt.isBefore(currentEnd) &&
          !startsAt.isAfter(now);
    });
    if (ticketWork) return true;
    return overdueMaintenance.any((visit) {
      final startsAt = _dateTime(visit['starts_at']);
      return visit['status'] != 'cancelled' &&
          visit['staff_id']?.toString() == staffId &&
          startsAt != null &&
          !startsAt.isBefore(currentEnd) &&
          !startsAt.isAfter(now);
    });
  }

  void changeRange(int offset) {
    setState(() {
      if (range == 'day')
        anchor = anchor.add(Duration(days: offset));
      else if (range == 'week')
        anchor = anchor.add(Duration(days: 7 * offset));
      else
        anchor = DateTime(anchor.year, anchor.month + offset, 1);
    });
    load();
  }

  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final path = widget.isAdmin ? '/admin/schedules' : '/staff/schedules';
      final api = AppScope.stateOf(context).api;
      final today = _vietnamNow();
      final requests = <Future<dynamic>>[
        api.get(
          path,
          query: {
            'per_page': 100,
            'include_cancelled': 1,
            'from': dayString(rangeStart),
            'to': dayString(rangeEnd),
          },
        ),
        api.get(
          widget.isAdmin ? '/admin/maintenance' : '/staff/maintenance',
          query: {
            'per_page': 100,
            'from': dayString(rangeStart),
            'to': dayString(rangeEnd),
          },
        ),
      ];
      if (widget.isAdmin) {
        final overdueFrom = dayString(today.subtract(const Duration(days: 7)));
        final todayString = dayString(today);
        requests.add(api.get(path, query: {
          'per_page': 100,
          'from': overdueFrom,
          'to': todayString,
        }));
        requests.add(api.get('/admin/maintenance', query: {
          'per_page': 100,
          'from': overdueFrom,
          'to': todayString,
        }));
        if (AppScope.stateOf(context).canAccessPermission('maintenance.create')) {
          requests.add(api.get('/admin/maintenance/options'));
        }
      }
      final results = await Future.wait(requests);
      schedules = asRows(results[0]);
      maintenance = asRows(results[1]);
      overdueSchedules = widget.isAdmin && results.length > 2
          ? asRows(results[2])
          : [];
      overdueMaintenance = widget.isAdmin && results.length > 3
          ? asRows(results[3])
          : [];
      maintenanceRoomStatus = widget.isAdmin && results.length > 4
          ? asRows(asMap(results[4])['data'] is Map
              ? asMap(asMap(results[4])['data'])['rooms']
              : null)
          : [];
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> cancel(Map<String, dynamic> schedule) async {
    final id = schedule['id'].toString();
    final note = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Hủy lịch'),
        content: TextField(
          controller: note,
          maxLines: 3,
          decoration: const InputDecoration(labelText: 'Lý do (tùy chọn)'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Đóng'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Hủy lịch'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await AppScope.stateOf(context).api.post(
        '/admin/schedules/' + id + '/cancel',
        body: {'note': note.text},
      );
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> createMaintenance() async {
    final state = AppScope.stateOf(context);
    try {
      final options = asMap(
        asMap(await state.api.get('/admin/maintenance/options'))['data'],
      );
      if (!mounted) return;
      final rooms = asRows(options['rooms']);
      final staff = asRows(options['staff']);
      if (rooms.isEmpty || staff.isEmpty) {
        toast(context, 'Cần có phòng và nhân viên trước khi lên lịch bảo trì.');
        return;
      }
      final campusLabels = _orderedCampusOptions({
        for (final room in rooms)
          if (room['campus_name'] case final String name)
            room['campus_id'].toString(): name,
      });
      final scopedCampus = state.selectedCampusId;
      var campusId = scopedCampus ?? '';
      var buildingId = '';
      final selectedFloors = <String>{};
      final selectedRoomIds = <String>{};
      String? staffId;
      DateTime selected = _vietnamNow().add(const Duration(hours: 1));
      int durationMinutes = 60;
      var title = '';
      var instructions = '';
      Future<dynamic>? staffAvailability;

      void refreshStaffAvailability() {
        final memberId = staffId;
        staffAvailability = memberId == null
            ? null
            : state.api.get(
                '/admin/schedule-availability',
                query: {'date': dayString(selected), 'staff_id': memberId},
              );
      }

      final save = await showDialog<bool>(
        context: context,
        builder: (dialog) => StatefulBuilder(
          builder: (context, update) {
            Map<String, dynamic>? selectedRoom;
            if (selectedRoomIds.length == 1) {
              for (final row in rooms) {
                if (row['id']?.toString() == selectedRoomIds.single) {
                  selectedRoom = row;
                  break;
                }
              }
            }
            final campusRooms = rooms.where(
              (room) => room['campus_id'].toString() == campusId,
            );
            final buildingLabels = <String, String>{
              for (final room in campusRooms)
                if (room['building_name'] case final String name)
                  room['building_id'].toString(): name,
            };
            final buildingRooms = campusRooms.where(
              (room) =>
                  buildingId.isEmpty ||
                  room['building_id'].toString() == buildingId,
            );
            final floorLabels = <String, String>{
              for (final room in buildingRooms)
                if (room['floor_label'] case final String label)
                  room['floor']?.toString() ?? 'unknown': label,
            };
            final floorKeys = floorLabels.keys.toList()
              ..sort(
                (a, b) =>
                    (int.tryParse(a) ?? 100).compareTo(int.tryParse(b) ?? 100),
              );
            final visibleRooms = buildingRooms.where(
              (room) => selectedFloors.isEmpty ||
                  selectedFloors.contains(room['floor']?.toString() ?? 'unknown'),
            ).toList();
            final floorFilterKey = floorKeys.where(selectedFloors.contains).join(',');
            final allVisibleSelected = visibleRooms.isEmpty ||
                visibleRooms.every((room) =>
                    selectedRoomIds.contains(room['id'].toString()));
            final lastMaintenanceDays = int.tryParse(
              selectedRoom?['days_since_maintenance']?.toString() ?? '',
            );
            final overdueDays =
                int.tryParse(selectedRoom?['days_overdue']?.toString() ?? '') ??
                0;
            final maintenanceInterval =
                int.tryParse(
                  selectedRoom?['maintenance_interval_days']?.toString() ?? '',
                ) ??
                365;
            final availableStaff = staff.where((member) {
              final ids = member['campus_ids'];
              return campusId.isNotEmpty &&
                  ids is List &&
                  ids.any((id) => id.toString() == campusId);
            }).toList();
            final canSave =
                campusId.isNotEmpty &&
                selectedRoomIds.isNotEmpty &&
                staffId != null &&
                title.isNotEmpty;
            return AlertDialog(
              title: const Text('Phân công bảo trì phòng'),
              content: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  spacing: 12,
                  children: [
                    if (scopedCampus == null)
                      HelpdeskSelectField<String>(
                        initialValue: campusId.isEmpty ? null : campusId,
                        decoration: const InputDecoration(labelText: 'Cơ sở'),
                        hint: const Text('Chọn cơ sở'),
                        items: [
                          for (final entry in campusLabels.entries)
                            DropdownMenuItem(
                              value: entry.key,
                              child: Text(entry.value),
                            ),
                        ],
                        onChanged: (value) => update(() {
                          campusId = value ?? '';
                          buildingId = '';
                          selectedFloors.clear();
                          selectedRoomIds.clear();
                          staffId = null;
                          refreshStaffAvailability();
                        }),
                      ),
                    if (buildingLabels.isNotEmpty)
                      HelpdeskSelectField<String>(
                        key: ValueKey('maintenance-building-$campusId'),
                        initialValue: buildingId,
                        decoration: const InputDecoration(labelText: 'Tòa nhà'),
                        items: [
                          const DropdownMenuItem(
                            value: '',
                            child: Text('Tất cả tòa nhà'),
                          ),
                          for (final entry in buildingLabels.entries)
                            DropdownMenuItem(
                              value: entry.key,
                              child: Text(
                                entry.value,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                        ],
                        onChanged: (value) => update(() {
                          buildingId = value ?? '';
                          selectedFloors.clear();
                          selectedRoomIds.clear();
                        }),
                      ),
                    if (floorKeys.isNotEmpty)
                      Align(
                        alignment: Alignment.centerLeft,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Tầng', style: Theme.of(context).textTheme.labelLarge),
                            Wrap(
                              spacing: 6,
                              children: [
                                ChoiceChip(
                                  label: const Text('Tất cả tầng'),
                                  selected: selectedFloors.isEmpty,
                                  onSelected: (_) => update(selectedFloors.clear),
                                ),
                                for (final key in floorKeys)
                                  FilterChip(
                                    label: Text(floorLabels[key]!),
                                    selected: selectedFloors.contains(key),
                                    onSelected: (selected) => update(() {
                                      if (selected) {
                                        selectedFloors.add(key);
                                      } else {
                                        selectedFloors.remove(key);
                                      }
                                    }),
                                  ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    Align(
                      alignment: Alignment.centerLeft,
                      child: Text(
                        'Phòng cần bảo trì · ${selectedRoomIds.length} đã chọn',
                        style: Theme.of(context).textTheme.labelLarge,
                      ),
                    ),
                    Wrap(
                      spacing: 8,
                      children: [
                        TextButton(
                          onPressed: allVisibleSelected
                              ? null
                              : () => update(() {
                                  selectedRoomIds.addAll(visibleRooms.map(
                                    (room) => room['id'].toString(),
                                  ));
                                }),
                          child: Text('Chọn tất cả (${visibleRooms.length})'),
                        ),
                        TextButton(
                          onPressed: selectedRoomIds.isEmpty
                              ? null
                              : () => update(selectedRoomIds.clear),
                          child: const Text('Bỏ chọn tất cả'),
                        ),
                      ],
                    ),
                    if (visibleRooms.isEmpty)
                      Text(campusId.isEmpty
                          ? 'Chọn cơ sở trước'
                          : 'Không có phòng phù hợp')
                    else
                      SizedBox(
                        key: ValueKey(
                          'maintenance-room-$campusId-$buildingId-$floorFilterKey',
                        ),
                        width: (MediaQuery.sizeOf(context).width * 0.65)
                            .clamp(180.0, 320.0)
                            .toDouble(),
                        height: 190,
                        child: ListView.builder(
                          itemCount: visibleRooms.length,
                          itemBuilder: (context, index) {
                            final room = visibleRooms[index];
                            final id = room['id'].toString();
                            final label = room['location_label']?.toString() ??
                                room['label']?.toString() ?? '';
                            return CheckboxListTile(
                              key: ValueKey('maintenance-room-option-$id'),
                              dense: true,
                              contentPadding: EdgeInsets.zero,
                              controlAffinity: ListTileControlAffinity.leading,
                              title: Text(label, maxLines: 2),
                              value: selectedRoomIds.contains(id),
                              onChanged: (checked) => update(() {
                                if (checked == true) {
                                  selectedRoomIds.add(id);
                                } else {
                                  selectedRoomIds.remove(id);
                                }
                              }),
                            );
                          },
                        ),
                      ),
                    if (selectedRoomIds.length > 1)
                      const Text(
                        'Các phòng đã chọn sẽ dùng cùng thời gian và nhân viên bảo trì.',
                      ),
                    if (selectedRoom != null) ...[
                      if (selectedRoom['location_label']
                          case final String location)
                        Align(
                          alignment: Alignment.centerLeft,
                          child: Text(location),
                        ),
                      Card(
                        color: selectedRoom?['maintenance_due'] == true
                            ? Theme.of(context).colorScheme.errorContainer
                            : Theme.of(context).colorScheme.surfaceContainerLow,
                        child: ListTile(
                          dense: true,
                          leading: Icon(
                            selectedRoom?['maintenance_due'] == true
                                ? Icons.warning_amber_rounded
                                : Icons.build_circle_outlined,
                          ),
                          title: Text(
                            lastMaintenanceDays == null
                                ? 'Chưa có lần bảo trì hoàn tất'
                                : overdueDays > 0
                                ? 'Đã quá hạn $overdueDays ngày'
                                : selectedRoom?['maintenance_due'] == true
                                ? 'Đến hạn bảo trì hôm nay'
                                : '$lastMaintenanceDays ngày từ lần bảo trì gần nhất',
                          ),
                          subtitle: Text(
                            'Chu kỳ bảo trì: $maintenanceInterval ngày' +
                                (selectedRoom?['last_maintenance_at'] == null
                                    ? ''
                                    : '\nBảo trì gần nhất · ' +
                                          displayDateTime(
                                            selectedRoom?['last_maintenance_at'],
                                          )),
                          ),
                        ),
                      ),
                    ],
                    HelpdeskSelectField<String>(
                      key: ValueKey('maintenance-staff-$campusId'),
                      initialValue: staffId,
                      decoration: const InputDecoration(labelText: 'Nhân viên'),
                      disabledHint: Text(
                        campusId.isEmpty
                            ? 'Chọn cơ sở để xem nhân viên'
                            : 'Cơ sở chưa có nhân viên phụ trách',
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      items: availableStaff
                          .map(
                            (row) => DropdownMenuItem(
                              value: row['id'].toString(),
                              child: Text(
                                row['name']?.toString() ?? '',
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                          )
                          .toList(),
                      onChanged: availableStaff.isEmpty
                          ? null
                          : (value) => update(() {
                              staffId = value;
                              refreshStaffAvailability();
                            }),
                    ),
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text('Thời gian bắt đầu'),
                      subtitle: Text(
                        displayDateTime(_scheduleTime(selected)),
                      ),
                      trailing: const Icon(Icons.calendar_month_outlined),
                      onTap: () async {
                        final date = await showDatePicker(
                          context: dialog,
                          initialDate: selected,
                          firstDate: _vietnamNow(),
                          lastDate: _vietnamNow().add(
                            const Duration(days: 365),
                          ),
                        );
                        if (date == null || !dialog.mounted) return;
                        final time = await showTimePicker(
                          context: dialog,
                          initialTime: TimeOfDay.fromDateTime(selected),
                        );
                        if (time == null || !dialog.mounted) return;
                        update(() {
                          selected = DateTime(
                            date.year,
                            date.month,
                            date.day,
                            time.hour,
                            time.minute,
                          );
                          refreshStaffAvailability();
                        });
                      },
                    ),
                    HelpdeskSelectField<int>(
                      initialValue: durationMinutes,
                      decoration: const InputDecoration(
                        labelText: 'Thời lượng dự kiến',
                      ),
                      items: [30, 60, 90, 120, 180, 240]
                          .map(
                            (minutes) => DropdownMenuItem(
                              value: minutes,
                              child: Text(minutes.toString() + ' phút'),
                            ),
                          )
                          .toList(),
                      onChanged: (value) =>
                          update(() => durationMinutes = value ?? 60),
                    ),
                    const SizedBox(height: 12),
                    if (staffAvailability != null)
                      FutureBuilder<dynamic>(
                        future: staffAvailability,
                        builder: (context, snapshot) {
                          if (snapshot.hasError) {
                            return const Text(
                              'Không thể tải lịch của nhân viên.',
                            );
                          }
                          if (!snapshot.hasData)
                            return const Text('Đang tải ca của nhân viên...');
                          final slots = asRows(asMap(snapshot.data)['data']);
                          final periods = slots
                              .map(
                                (slot) =>
                                    displayDateTime(slot['starts_at']) +
                                    ' - ' +
                                    displayDateTime(slot['ends_at']) +
                                    (slot['kind'] == 'maintenance'
                                        ? ' · Bảo trì'
                                        : ''),
                              )
                              .toList();
                          return Align(
                            alignment: Alignment.centerLeft,
                            child: Text(
                              periods.isEmpty
                                  ? 'Nhân viên chưa có ca trong ngày này.'
                                  : 'Các ca đã có: ' + periods.join('; '),
                            ),
                          );
                        },
                      ),
                    if (staffId != null) const SizedBox(height: 12),
                    TextField(
                      onChanged: (value) => update(() => title = value.trim()),
                      maxLength: 160,
                      decoration: const InputDecoration(
                        labelText: 'Nội dung bảo trì',
                      ),
                    ),
                    const SizedBox(height: 12),
                    TextField(
                      onChanged: (value) => instructions = value.trim(),
                      maxLines: 2,
                      decoration: const InputDecoration(
                        labelText: 'Hướng dẫn kiểm tra',
                      ),
                    ),
                  ],
                ),
              ),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(dialog, false),
                  child: const Text('Hủy'),
                ),
                FilledButton(
                  onPressed: canSave ? () => Navigator.pop(dialog, true) : null,
                  child: Text('Tạo ${selectedRoomIds.length} ca'),
                ),
              ],
            );
          },
        ),
      );
      if (save != true || !mounted) return;
      await state.api.post(
        '/admin/maintenance',
        timeout: const Duration(seconds: 90),
        body: {
          'campus_id': campusId,
          'room_ids': selectedRoomIds.map(int.parse).toList(),
          'staff_id': staffId,
          'starts_at': _scheduleTime(selected),
          'duration_minutes': durationMinutes,
          'title': title,
          'instructions': instructions,
        },
      );
      if (!mounted) return;
      await load();
      if (mounted) toast(context, 'Đã tạo lịch bảo trì.');
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> updateMaintenance(Map<String, dynamic> visit) async {
    final status = visit['status']?.toString() ?? '';
    if (status != 'scheduled' && status != 'in_progress') return;
    final result = TextEditingController();
    final evidence = <XFile>[];
    if (status == 'in_progress') {
      final ok = await showDialog<bool>(
        context: context,
        builder: (dialog) => StatefulBuilder(
          builder: (context, update) => AlertDialog(
            title: const Text('Gửi kết quả bảo trì'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  TextField(
                    controller: result,
                    maxLines: 4,
                    decoration: const InputDecoration(
                      labelText: 'Kết quả kiểm tra và công việc đã làm',
                    ),
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          'Ảnh minh chứng · ' +
                              evidence.length.toString() +
                              '/5',
                        ),
                      ),
                      OutlinedButton.icon(
                        onPressed: evidence.length >= 5
                            ? null
                            : () async {
                                try {
                                  final selected =
                                      await ImagePicker().pickMultiImage(
                                    imageQuality: 85,
                                    limit: 5 - evidence.length,
                                  );
                                  if (selected.isNotEmpty) {
                                    update(() => evidence.addAll(
                                          selected.take(5 - evidence.length),
                                        ));
                                  }
                                } catch (e) {
                                  if (mounted) {
                                    toast(context, readableError(e));
                                  }
                                }
                              },
                        icon: const Icon(Icons.add_a_photo_outlined),
                        label: const Text('Thêm ảnh'),
                      ),
                    ],
                  ),
                  if (evidence.isNotEmpty) ...[
                    const SizedBox(height: 8),
                    GridView.builder(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      gridDelegate:
                          const SliverGridDelegateWithFixedCrossAxisCount(
                        crossAxisCount: 3,
                        crossAxisSpacing: 8,
                        mainAxisSpacing: 8,
                      ),
                      itemCount: evidence.length,
                      itemBuilder: (context, index) {
                        final photo = evidence[index];
                        return ClipRRect(
                          borderRadius: BorderRadius.circular(10),
                          child: Stack(
                            fit: StackFit.expand,
                            children: [
                              Image.file(
                                File(photo.path),
                                fit: BoxFit.cover,
                                errorBuilder: (_, _, _) => const ColoredBox(
                                  color: Colors.black12,
                                  child: Icon(Icons.image_outlined),
                                ),
                              ),
                              Positioned(
                                top: 4,
                                right: 4,
                                child: Material(
                                  color: Colors.black54,
                                  shape: const CircleBorder(),
                                  child: IconButton(
                                    tooltip: 'Xóa ảnh',
                                    constraints: const BoxConstraints.tightFor(
                                      width: 32,
                                      height: 32,
                                    ),
                                    padding: EdgeInsets.zero,
                                    onPressed: () => update(
                                      () => evidence.removeAt(index),
                                    ),
                                    icon: const Icon(
                                      Icons.close_rounded,
                                      color: Colors.white,
                                      size: 18,
                                    ),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        );
                      },
                    ),
                  ],
                  const SizedBox(height: 4),
                  Text(
                    'Chọn ít nhất 1 và tối đa 5 ảnh. Có thể thêm ảnh nhiều lần hoặc xóa từng ảnh trước khi gửi.',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(dialog, false),
                child: const Text('Quay lại'),
              ),
              FilledButton(
                onPressed: () => Navigator.pop(dialog, true),
                child: const Text('Gửi quản lý xác nhận'),
              ),
            ],
          ),
        ),
      );
      if (ok != true) return;
      if (result.text.trim().isEmpty) {
        toast(context, 'Nhập kết quả bảo trì.');
        return;
      }
      if (evidence.isEmpty) {
        toast(context, 'Chọn ít nhất một ảnh minh chứng.');
        return;
      }
    }
    try {
      final api = AppScope.stateOf(context).api;
      if (status == 'scheduled') {
        await api.patch(
          '/staff/maintenance/' + visit['id'].toString() + '/status',
          body: {'status': 'in_progress'},
        );
      } else {
        await api.upload(
          '/staff/maintenance/' + visit['id'].toString() + '/status',
          method: 'POST',
          fields: {'status': 'pending_review', 'result': result.text.trim()},
          files: {'attachments[]': evidence},
        );
      }
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    } finally {
      result.dispose();
    }
  }

  Future<void> reviewMaintenance(Map<String, dynamic> visit) async {
    final note = TextEditingController();
    final attachments = visit['attachments'] is List
        ? (visit['attachments'] as List).map(asMap).toList()
        : <Map<String, dynamic>>[];
    final decision = await showDialog<String>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xác nhận kết quả bảo trì'),
        content: SingleChildScrollView(child: Column(mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(visit['result']?.toString() ?? 'Chưa có kết quả'),
            if (attachments.isNotEmpty) ...[
              const SizedBox(height: 12),
              Wrap(spacing: 8, runSpacing: 8, children: attachments.map((file) {
                final url = file['url']?.toString() ?? '';
                if (url.isEmpty) return const SizedBox.shrink();
                return InkWell(onTap: () => showDialog<void>(context: dialog,
                  builder: (_) => Dialog(child: InteractiveViewer(child: Image.network(
                    AppScope.stateOf(context).api.resolveServerUrl(url), fit: BoxFit.contain)))),
                  child: Image.network(AppScope.stateOf(context).api.resolveServerUrl(url),
                    width: 82, height: 82, fit: BoxFit.cover));
              }).toList()),
            ],
            const SizedBox(height: 12),
            TextField(controller: note, maxLines: 3,
              decoration: const InputDecoration(labelText: 'Ghi chú nếu yêu cầu làm lại')),
          ])),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialog), child: const Text('Để sau')),
          TextButton(onPressed: () => Navigator.pop(dialog, 'in_progress'), child: const Text('Yêu cầu làm lại')),
          FilledButton(onPressed: () => Navigator.pop(dialog, 'completed'), child: const Text('Xác nhận hoàn thành')),
        ],
      ),
    );
    if (decision == null) return;
    if (decision == 'in_progress' && note.text.trim().isEmpty) {
      toast(context, 'Ghi nội dung cần nhân viên kiểm tra lại.');
      return;
    }
    try {
      await AppScope.stateOf(context).api.patch(
        '/admin/maintenance/' + visit['id'].toString() + '/status',
        body: {'status': decision, if (note.text.trim().isNotEmpty) 'review_note': note.text.trim()},
      );
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> cancelMaintenance(Map<String, dynamic> visit) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Hủy ca bảo trì?'),
        content: Text('Ca tại ' + (visit['room_name']?.toString() ?? 'phòng này') +
            ' sẽ được hủy và nhân viên được thông báo.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Quay lại')),
          FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Hủy ca')),
        ],
      ),
    );
    if (confirmed != true) return;
    try {
      await AppScope.stateOf(context).api.post(
        '/admin/maintenance/' + visit['id'].toString() + '/cancel', body: {},
      );
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
    if (widget.isAdmin) {
      _overdueRefreshTimer = Timer.periodic(const Duration(minutes: 1), (_) {
        if (mounted && !loading) load();
      });
    }
  }

  @override
  void dispose() {
    _overdueRefreshTimer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final now = _vietnamNow();
    final lateTickets = widget.isAdmin
        ? overdueSchedules.where((schedule) {
            final ticket = asMap(schedule['ticket']);
            final end = _ticketScheduleEnd(schedule);
            return ticket['status'] == 'in_progress' &&
                schedule['status'] != 'cancelled' &&
                end != null &&
                end.isBefore(now);
          }).toList()
        : <Map<String, dynamic>>[];
    final lateMaintenance = widget.isAdmin
        ? overdueMaintenance.where((visit) {
            final end = _dateTime(visit['ends_at']);
            return visit['status'] == 'in_progress' &&
                end != null &&
                end.isBefore(now);
          }).toList()
        : <Map<String, dynamic>>[];
    final lateCount = lateTickets.length + lateMaintenance.length;
    final isLightTheme = Theme.of(context).brightness == Brightness.light;
    final lateBackground = isLightTheme
        ? const Color(0xFFFFF7E6)
        : const Color(0xFF3B321F);
    final lateBorder = isLightTheme
        ? const Color(0xFFE8BE70)
        : const Color(0xFF80652F);
    final lateForeground = isLightTheme
        ? const Color(0xFF75510B)
        : const Color(0xFFFFD987);
    final lateAccent = isLightTheme
        ? const Color(0xFFB7791F)
        : const Color(0xFFFFC45D);
    final dueRooms = maintenanceRoomStatus
        .where((room) => room['maintenance_due'] == true)
        .toList();

    return RefreshIndicator(
    onRefresh: load,
    child: ListView(
      padding: const EdgeInsets.all(12),
      children: [
        HelpdeskSelectField<String>(
          initialValue: range,
          decoration: const InputDecoration(labelText: 'Khoảng thời gian'),
          items: const [
            DropdownMenuItem(value: 'day', child: Text('Ngày')),
            DropdownMenuItem(value: 'week', child: Text('Tuần')),
            DropdownMenuItem(value: 'month', child: Text('Tháng')),
          ],
          onChanged: (value) {
            if (value != null) {
              setState(() => range = value);
              load();
            }
          },
        ),
        const SizedBox(height: 8),
        Row(
          children: [
            IconButton(
              onPressed: () => changeRange(-1),
              icon: const Icon(Icons.chevron_left),
            ),
            Expanded(
              child: Text(
                rangeLabel,
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.titleMedium,
              ),
            ),
            IconButton(
              onPressed: () => changeRange(1),
              icon: const Icon(Icons.chevron_right),
            ),
          ],
        ),
        if (lateCount > 0)
          Container(
            margin: const EdgeInsets.only(bottom: 12),
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(
              color: lateBackground,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(
                color: lateBorder,
              ),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Icon(Icons.warning_amber_rounded,
                        color: lateAccent),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        '$lateCount công việc đã quá hạn',
                        style: Theme.of(context).textTheme.titleSmall?.copyWith(
                              color: lateForeground,
                              fontWeight: FontWeight.w800,
                            ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 4),
                Text(
                  'Thời gian kết thúc dự kiến đã qua; hãy kiểm tra tiến độ từng ca.',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        color: lateForeground,
                      ),
                ),
                ...lateTickets.map((schedule) {
                  final ticket = asMap(schedule['ticket']);
                  final end = _ticketScheduleEnd(schedule)!;
                  final staffId = schedule['staff_id']?.toString();
                  final nextDue = _hasNextWorkAlreadyStarted(staffId, end, now);
                  return ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.assignment_late_outlined),
                    title: Text(
                      '${ticket['ticket_number'] ?? 'Phiếu sự cố'} · ${ticket['title'] ?? ''}',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    subtitle: Text(
                      '${asMap(schedule['staff'])['name'] ?? 'Chưa rõ nhân viên'} · dự kiến xong ${displayDateTime(_scheduleTime(end))}'
                      '${nextDue ? '\nLịch tiếp theo của nhân viên đã đến giờ.' : ''}',
                    ),
                    isThreeLine: nextDue,
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(
                        builder: (_) => TicketDetailPage(ticket: ticket),
                      ),
                    ).then((_) => load()),
                  );
                }),
                ...lateMaintenance.map((visit) {
                  final end = _dateTime(visit['ends_at'])!;
                  final nextDue = _hasNextWorkAlreadyStarted(
                    visit['staff_id']?.toString(),
                    end,
                    now,
                  );
                  return ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.handyman_outlined),
                    title: Text(
                      'Bảo trì · ${visit['room_name'] ?? 'Chưa rõ phòng'}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    subtitle: Text(
                      '${asMap(visit['staff'])['name'] ?? 'Chưa rõ nhân viên'} · dự kiến xong ${displayDateTime(_scheduleTime(end))}'
                      '${nextDue ? '\nLịch tiếp theo của nhân viên đã đến giờ.' : ''}',
                    ),
                    isThreeLine: nextDue,
                  );
                }),
              ],
            ),
          ),
        if (dueRooms.isNotEmpty)
          Card(
            color: Theme.of(context).colorScheme.tertiaryContainer,
            child: InkWell(
              borderRadius: BorderRadius.circular(12),
              onTap: () => Navigator.push(
                context,
                MaterialPageRoute<void>(
                  builder: (_) => _DueMaintenanceRoomsPage(rooms: dueRooms),
                ),
              ),
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Row(
                  children: [
                    const Icon(Icons.warning_amber_rounded),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            '${dueRooms.length} phòng đến hạn hoặc cần bảo trì',
                            style: Theme.of(context).textTheme.titleSmall,
                          ),
                          const SizedBox(height: 4),
                          const Text('Chạm để xem và tìm phòng cần xử lý'),
                        ],
                      ),
                    ),
                    const Icon(Icons.chevron_right),
                  ],
                ),
              ),
            ),
          ),
        if (widget.isAdmin &&
            AppScope.stateOf(context).canAccessPermission('ticket.assign')) ...[
          SegmentedButton<String>(
            segments: const [
              ButtonSegment<String>(
                value: 'ticket',
                icon: Icon(Icons.assignment_outlined),
                label: Text('Phiếu sự cố'),
              ),
              ButtonSegment<String>(
                value: 'maintenance',
                icon: Icon(Icons.handyman_outlined),
                label: Text('Bảo trì phòng'),
              ),
            ],
            selected: {planningMode},
            onSelectionChanged: (selection) =>
                setState(() => planningMode = selection.first),
          ),
          const SizedBox(height: 8),
          FilledButton.icon(
            onPressed: () {
              if (planningMode == 'maintenance') {
                createMaintenance();
                return;
              }
              Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => const TicketListPage(
                    mode: TicketMode.admin,
                    standalone: true,
                  ),
                ),
              ).then((_) => load());
            },
            icon: Icon(planningMode == 'maintenance'
                ? Icons.handyman_outlined
                : Icons.assignment_add),
            label: Text(planningMode == 'maintenance'
                ? 'Lập lịch bảo trì'
                : 'Phân công phiếu'),
          ),
        ],

        if (loading) const LinearProgressIndicator(),
        if (error != null) _ErrorCard(message: error!, retry: load),
        if (schedules.isEmpty && maintenance.isEmpty && !loading)
          const Padding(
            padding: EdgeInsets.all(32),
            child: Center(child: Text('Chưa có lịch làm việc.')),
          ),
        if (schedules.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 16, 4, 6),
            child: Text('Lịch xử lý phiếu',
              style: Theme.of(context).textTheme.titleMedium),
          ),
        ...schedules.map(
          (s) => Card(
            child: ListTile(
              leading: const Icon(Icons.event_note),
              title: Text(
                asMap(s['ticket'])['ticket_number']?.toString() ?? 'Lịch xử lý',
              ),
              subtitle: Text(
                displayDateTime(s['starts_at']) +
                    '\n' +
                    (asMap(s['staff'])['name']?.toString() ?? '') +
                    ' · ' +
                    _scheduleStatusLabel(s['status']),
              ),
              isThreeLine: true,
              onTap: () => Navigator.push(
                context,
                MaterialPageRoute(
                  builder: (_) => TicketDetailPage(ticket: asMap(s['ticket'])),
                ),
              ).then((_) => load()),
              trailing: widget.isAdmin && s['status'] != 'cancelled'
                  ? IconButton(
                      onPressed: () => cancel(s),
                      icon: const Icon(Icons.event_busy_outlined),
                    )
                  : null,
            ),
          ),
        ),
        if (maintenance.isNotEmpty)
          Padding(
            padding: const EdgeInsets.fromLTRB(4, 16, 4, 6),
            child: Text('Bảo trì phòng',
              style: Theme.of(context).textTheme.titleMedium),
          ),
        ...maintenance.map((visit) => Card(
          child: ListTile(
            leading: const Icon(Icons.handyman_outlined),
            title: Text('Bảo trì · ' + (visit['room_name']?.toString() ?? '')),
            subtitle: Text(
              displayDateTime(visit['starts_at']) + '\n' +
              (visit['location_label']?.toString() ??
                [
                  asMap(visit['campus'])['name'],
                  visit['building_name'],
                  visit['room_name'],
                ].whereType<String>().join(' \u00b7 ')) + '\n' +
              (asMap(visit['staff'])['name']?.toString() ?? '') + '\n' +
              (visit['title']?.toString() ?? '') + ' · ' +
              maintenanceStatusLabel(visit['status']) +
              (visit['result'] == null ? '' : '\nKết quả: ' + visit['result'].toString()),
            ),
            isThreeLine: true,
            trailing: widget.isAdmin
              ? (visit['status'] == 'pending_review' &&
                    AppScope.stateOf(context).canAccessPermission('maintenance.update')
                  ? TextButton(onPressed: () => reviewMaintenance(visit), child: const Text('Xem và duyệt'))
                  : visit['status'] == 'scheduled' && AppScope.stateOf(context).canAccessPermission('schedule.cancel')
                    ? TextButton(onPressed: () => cancelMaintenance(visit), child: const Text('Hủy ca'))
                    : null)
              : ((visit['status'] == 'scheduled' || visit['status'] == 'in_progress') &&
                    AppScope.stateOf(context).canAccessPermission('work.schedule.acknowledge'))
                  ? TextButton(
                      onPressed: () => updateMaintenance(visit),
                      child: Text(visit['status'] == 'scheduled' ? 'Bắt đầu' : 'Gửi kết quả'),
                    )
                  : null,
          ),
        )),
      ],
    ),
  );
  }
}

class _DueMaintenanceRoomsPage extends StatefulWidget {
  const _DueMaintenanceRoomsPage({required this.rooms});

  final List<Map<String, dynamic>> rooms;

  @override
  State<_DueMaintenanceRoomsPage> createState() =>
      _DueMaintenanceRoomsPageState();
}

class _DueMaintenanceRoomsPageState extends State<_DueMaintenanceRoomsPage> {
  final search = TextEditingController();
  String filter = 'all';

  @override
  void dispose() {
    search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final query = search.text.trim().toLowerCase();
    final rooms = widget.rooms.where((room) {
      final days = int.tryParse(
        room['days_since_maintenance']?.toString() ?? '',
      );
      final overdue = int.tryParse(room['days_overdue']?.toString() ?? '') ?? 0;
      if (filter == 'overdue' && overdue <= 0) return false;
      if (filter == 'never' && days != null) return false;
      return (room['label']?.toString() ?? '').toLowerCase().contains(query);
    }).toList()
      ..sort((first, second) {
        final firstOverdue =
            int.tryParse(first['days_overdue']?.toString() ?? '') ?? 0;
        final secondOverdue =
            int.tryParse(second['days_overdue']?.toString() ?? '') ?? 0;
        final priority = secondOverdue.compareTo(firstOverdue);
        if (priority != 0) return priority;
        return (first['label']?.toString() ?? '').compareTo(
          second['label']?.toString() ?? '',
        );
      });

    return Scaffold(
      appBar: AppBar(title: const Text('Phòng cần bảo trì')),
      body: SafeArea(
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: TextField(
                controller: search,
                onChanged: (_) => setState(() {}),
                decoration: const InputDecoration(
                  labelText: 'Tìm phòng hoặc cơ sở',
                  prefixIcon: Icon(Icons.search),
                ),
              ),
            ),
            SizedBox(
              height: 52,
              child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 16),
                children: [
                  for (final option in const [
                    ('all', 'Tất cả'),
                    ('overdue', 'Quá hạn'),
                    ('never', 'Chưa bảo trì'),
                  ]) ...[
                    ChoiceChip(
                      label: Text(option.$2),
                      selected: filter == option.$1,
                      onSelected: (_) => setState(() => filter = option.$1),
                    ),
                    const SizedBox(width: 8),
                  ],
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 8),
              child: Align(
                alignment: Alignment.centerLeft,
                child: Text('${rooms.length} / ${widget.rooms.length} phòng'),
              ),
            ),
            Expanded(
              child: rooms.isEmpty
                  ? const Center(child: Text('Không tìm thấy phòng phù hợp.'))
                  : ListView.builder(
                      itemCount: rooms.length,
                      itemBuilder: (context, index) {
                        final room = rooms[index];
                        final days = int.tryParse(
                          room['days_since_maintenance']?.toString() ?? '',
                        );
                        final overdue = int.tryParse(
                              room['days_overdue']?.toString() ?? '',
                            ) ??
                            0;
                        final interval = int.tryParse(
                              room['maintenance_interval_days']?.toString() ?? '',
                            ) ??
                            365;
                        final detail = days == null
                            ? 'Chưa có lần bảo trì hoàn tất · chu kỳ $interval ngày'
                            : overdue > 0
                                ? '$days ngày từ lần gần nhất · quá hạn $overdue ngày · chu kỳ $interval ngày'
                                : 'Đến hạn hôm nay · $days ngày từ lần gần nhất · chu kỳ $interval ngày';
                        return ListTile(
                          leading: Icon(
                            Icons.warning_amber_rounded,
                            color: Theme.of(context).colorScheme.tertiary,
                          ),
                          title: Text(room['label']?.toString() ?? 'Phòng'),
                          subtitle: Text(detail),
                        );
                      },
                    ),
            ),
          ],
        ),
      ),
    );
  }
}

class NotificationsPage extends StatefulWidget {
  const NotificationsPage({super.key});
  @override
  State<NotificationsPage> createState() => _NotificationsPageState();
}

class _NotificationsPageState extends State<NotificationsPage> {
  bool loading = true;
  String? error;
  List<Map<String, dynamic>> notifications = [];

  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final state = AppScope.stateOf(context);
      final response = asMap(
        await state.api.get('/notifications', query: {'per_page': 50}),
      );
      notifications = asRows(response['data'])
          .where((notice) => asMap(notice['payload'])['type'] != 'chat')
          .toList();
      final unread =
          int.tryParse(response['unread_count']?.toString() ?? '') ?? 0;
      if (state.unreadNotificationCount != unread) {
        state.unreadNotificationCount = unread;
        state.notifyListeners();
      }
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> markRead(String id) async {
    try {
      await AppScope.stateOf(context).api
          .patch('/notifications/' + id + '/read');
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> openNotification(Map<String, dynamic> notification) async {
    try {
      if (notification['read_at'] == null) {
        await AppScope.stateOf(context).api
            .patch('/notifications/' + notification['id'].toString() + '/read');
      }
      if (!mounted) return;
      final payload = asMap(notification['payload']);
      if (payload['type'] == 'maintenance' &&
          payload['maintenance_visit_id'] != null) {
        await Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => SchedulePage(
              isAdmin: AppScope.stateOf(context).role == 'admin',
            ),
          ),
        );
        if (mounted) await load();
        return;
      }
      final ticketId = notification['ticket_id'];
      if (ticketId != null) {
        await Navigator.push(
          context,
          MaterialPageRoute(
            builder: (_) => TicketDetailPage(ticket: {'id': ticketId}),
          ),
        );
      }
      if (mounted) await load();
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    }
  }

  Future<void> markAll() async {
    try {
      await AppScope.stateOf(context).api.patch('/notifications/read-all');
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Thông báo'),
      actions: [TextButton(onPressed: markAll, child: const Text('Đọc hết'))],
    ),
    body: RefreshIndicator(
      onRefresh: load,
      child: ListView(
        padding: const EdgeInsets.all(12),
        children: [
          if (loading) const LinearProgressIndicator(),
          if (error != null) _ErrorCard(message: error!, retry: load),
          if (notifications.isEmpty && !loading)
            const Padding(
              padding: EdgeInsets.all(30),
              child: Center(child: Text('Chưa có thông báo.')),
            ),
          ...notifications.map((n) {
            final unread = n['read_at'] == null;
            final colors = Theme.of(context).colorScheme;
            final payload = asMap(n['payload']);
            final isTicket =
                payload['type'] == 'ticket' || n['ticket_id'] != null;
            final rawTitle = n['title']?.toString() ?? 'Cập nhật Helpdesk';
            final rawBody = n['body']?.toString() ?? '';
            final isNewReport =
                isTicket && (n['status'] ?? payload['status']) == 'new';
            final noticeTitle = isNewReport
                ? ticketNoticeTitle(rawTitle)
                : rawTitle;
            final noticeBody = isNewReport ? ticketNoticeBody(rawBody) : rawBody;
            final isDark = Theme.of(context).brightness == Brightness.dark;
            final accent = isTicket
                ? const Color(0xFFB9751B)
                : colors.primary;
            final background = isTicket
                ? (isDark ? const Color(0xFF43331F) : const Color(0xFFFFF3DF))
                : colors.surface;
            return Card(
              color: background,
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(16),
                side: BorderSide(
                  color: unread
                      ? accent.withValues(alpha: .6)
                      : colors.outlineVariant,
                  width: unread ? 1.2 : .7,
                ),
              ),
              margin: const EdgeInsets.symmetric(vertical: 6),
              child: ListTile(
                leading: CircleAvatar(
                  backgroundColor: accent.withValues(alpha: .14),
                  child: Icon(
                    isTicket
                        ? Icons.assignment_late_rounded
                        : unread
                        ? Icons.mark_email_unread_rounded
                        : Icons.notifications_rounded,
                    color: accent,
                    size: 20,
                  ),
                ),
                title: Row(
                  children: [
                    Expanded(
                      child: Text(
                        noticeTitle,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontWeight: unread
                              ? FontWeight.w800
                              : FontWeight.w600,
                        ),
                      ),
                    ),
                    const SizedBox(width: 6),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 4,
                      ),
                      decoration: BoxDecoration(
                        color: accent.withValues(alpha: .13),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: Text(
                        isTicket ? 'PHIẾU SỰ CỐ' : 'CẬP NHẬT',
                        style: TextStyle(
                          color: accent,
                          fontSize: 9,
                          fontWeight: FontWeight.w800,
                          letterSpacing: .3,
                        ),
                      ),
                    ),
                  ],
                ),
                subtitle: Text(
                  noticeBody +
                      '\n' +
                      displayDateTime(n['created_at']),
                  style: TextStyle(
                    fontWeight: unread ? FontWeight.w600 : FontWeight.w400,
                    color: unread ? colors.onSurface : colors.onSurfaceVariant,
                  ),
                ),
                trailing: Icon(Icons.chevron_right_rounded, color: accent),
                isThreeLine: true,
                onTap: () => openNotification(n),
              ),
            );
          }),
        ],
      ),
    ),
  );
}

class ProfilePage extends StatefulWidget {
  const ProfilePage({super.key, required this.state});
  final AppState state;
  @override
  State<ProfilePage> createState() => _ProfilePageState();
}

class _ProfilePageState extends State<ProfilePage> {
  final name = TextEditingController();
  final currentPassword = TextEditingController();
  final newPassword = TextEditingController();
  final confirmPassword = TextEditingController();
  XFile? avatar;
  bool saving = false;

  Future<void> saveProfile() async {
    setState(() => saving = true);
    try {
      if (avatar != null) {
        await widget.state.api.upload(
          '/account/profile',
          fields: {'name': name.text.trim()},
          files: {
            'avatar': [avatar!],
          },
        );
      } else {
        await widget.state.api.patch(
          '/account/profile',
          body: {'name': name.text.trim()},
        );
      }
      await widget.state.refreshProfile();
      if (mounted) {
        setState(() => avatar = null);
        toast(context, 'Đã cập nhật hồ sơ.');
      }
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    } finally {
      if (mounted) setState(() => saving = false);
    }
  }

  Future<void> changePassword() async {
    currentPassword.clear();
    newPassword.clear();
    confirmPassword.clear();
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Đổi mật khẩu'),
        scrollable: true,
        contentPadding: const EdgeInsets.fromLTRB(24, 16, 24, 8),
        actionsPadding: const EdgeInsets.fromLTRB(24, 10, 24, 20),
        actionsOverflowButtonSpacing: 8,
        content: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: 12,
          children: [
            TextField(
              controller: currentPassword,
              obscureText: true,
              textInputAction: TextInputAction.next,
              decoration: const InputDecoration(labelText: 'Mật khẩu hiện tại'),
            ),
            TextField(
              controller: newPassword,
              obscureText: true,
              textInputAction: TextInputAction.next,
              decoration: const InputDecoration(labelText: 'Mật khẩu mới'),
            ),
            TextField(
              controller: confirmPassword,
              obscureText: true,
              textInputAction: TextInputAction.done,
              decoration: const InputDecoration(labelText: 'Nhập lại mật khẩu'),
            ),
          ],
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Đổi mật khẩu'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      await widget.state.changePassword(
        currentPassword.text,
        newPassword.text,
        confirmPassword.text,
      );
      if (mounted)
        toast(context, 'Đã đổi mật khẩu. Các token khác đã bị thu hồi.');
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    name.text = widget.state.user?['name']?.toString() ?? '';
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.state.user ?? {};
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.all(18),
            child: Column(
              children: [
                UserAvatar(
                  user: user,
                  api: widget.state.api,
                  radius: 36,
                  preview: avatar,
                ),
                const SizedBox(height: 12),
                Text(
                  user['email']?.toString() ?? '',
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                Text('Vai trò: ${roleLabel(user['role'])}'),
                const SizedBox(height: 16),
                TextField(
                  controller: name,
                  decoration: const InputDecoration(labelText: 'Tên hiển thị'),
                ),
                const SizedBox(height: 10),
                OutlinedButton.icon(
                  onPressed: saving
                      ? null
                      : () async {
                          final selected = await ImagePicker().pickImage(
                            source: ImageSource.gallery,
                            imageQuality: 85,
                          );
                          if (mounted && selected != null)
                            setState(() => avatar = selected);
                        },
                  icon: const Icon(Icons.account_circle_outlined),
                  label: Text(avatar?.name ?? 'Chọn ảnh đại diện'),
                ),
                const SizedBox(height: 10),
                FilledButton(
                  onPressed: saving ? null : saveProfile,
                  child: Text(saving ? 'Đang lưu...' : 'Lưu hồ sơ'),
                ),
              ],
            ),
          ),
        ),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Giao diện',
                  style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 5),
                Text(
                  'Chọn giao diện phù hợp với bạn',
                  style: TextStyle(
                    color: Theme.of(context).colorScheme.onSurfaceVariant,
                    fontSize: 13,
                  ),
                ),
                const SizedBox(height: 14),
                SegmentedButton<ThemeMode>(
                  segments: const [
                    ButtonSegment(
                      value: ThemeMode.light,
                      label: Text('Sáng'),
                      icon: Icon(Icons.light_mode_outlined),
                    ),
                    ButtonSegment(
                      value: ThemeMode.dark,
                      label: Text('Tối'),
                      icon: Icon(Icons.dark_mode_outlined),
                    ),
                  ],
                  selected: {widget.state.themeMode},
                  onSelectionChanged: (selection) =>
                      widget.state.setThemeMode(selection.first),
                ),
              ],
            ),
          ),
        ),
        Card(
          child: Column(
            children: [
              ListTile(
                leading: const Icon(Icons.lock_outline),
                title: const Text('Đổi mật khẩu'),
                trailing: const Icon(Icons.chevron_right),
                onTap: changePassword,
              ),
              ListTile(
                leading: Icon(
                  Icons.logout,
                  color: Theme.of(context).colorScheme.error,
                ),
                title: const Text('Đăng xuất'),
                onTap: () async {
                  try {
                    await widget.state.logout();
                  } catch (_) {}
                },
              ),
            ],
          ),
        ),
      ],
    );
  }
}

Widget _campusScopeMenuOption(String name, IconData icon, bool selected) {
  return Container(
    padding: const EdgeInsets.symmetric(horizontal: 10),
    decoration: BoxDecoration(
      color: selected ? const Color(0xFFEAF4FF) : Colors.transparent,
      borderRadius: BorderRadius.circular(11),
    ),
    child: Row(
      children: [
        Container(
          width: 32,
          height: 32,
          decoration: BoxDecoration(
            color: selected
                ? const Color(0xFFD5EAFE)
                : const Color(0xFFF1F4F8),
            borderRadius: BorderRadius.circular(10),
          ),
          child: Icon(
            icon,
            size: 17,
            color: selected
                ? const Color(0xFF1478C8)
                : const Color(0xFF74849A),
          ),
        ),
        const SizedBox(width: 10),
        Expanded(
          child: Text(
            name,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: selected
                  ? const Color(0xFF126CB2)
                  : const Color(0xFF26384E),
              fontSize: 14,
              fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            ),
          ),
        ),
        if (selected)
          const Icon(
            Icons.check_circle_rounded,
            size: 18,
            color: Color(0xFF1682D4),
          ),
      ],
    ),
  );
}

class AdminManagePage extends StatelessWidget {
  const AdminManagePage({super.key});
  @override
  Widget build(BuildContext context) {
    final state = AppScope.stateOf(context);
    final sections = <(String, Widget)>[
      if (state.canAccessPermission('category.view'))
        ('Danh mục', const _AdminList(kind: 'categories')),
      if (state.canAccessPermission('user.view'))
        ('Người dùng', const _AdminList(kind: 'users')),
      if (state.canAccessPermission('team.view'))
        ('Đội ngũ', const _AdminList(kind: 'team')),
      if (state.canAccessPermission('location.view'))
        ('Địa điểm', const _AdminList(kind: 'buildings')),
      if (state.canAccessPermission('campus.view'))
        ('Cơ sở', const _CampusManagementPage()),
      if (state.canAccessPermission('report.view'))
        ('Báo cáo', const AdminReportsPage()),
      if (state.canAccessPermission('activity.view'))
        ('Nhật ký', const AdminActivityLogPage()),
    ];
    if (sections.isEmpty) return const Center(child: Text('Chưa có quyền quản lý.'));
    return DefaultTabController(
      length: sections.length,
      child: Column(
        children: [
          TabBar(
            isScrollable: true,
            tabs: [for (final section in sections) Tab(text: section.$1)],
          ),
          Expanded(
            child: TabBarView(
              children: [for (final section in sections) section.$2],
            ),
          ),
        ],
      ),
    );
  }
}

class _CampusManagementPage extends StatefulWidget {
  const _CampusManagementPage();

  @override
  State<_CampusManagementPage> createState() => _CampusManagementPageState();
}

class _CampusManagementPageState extends State<_CampusManagementPage> {
  bool saving = false;

  Future<void> deleteCampus(Map<String, dynamic> campus) async {
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xóa cơ sở?'),
        content: Text('Chỉ có thể xóa ${campus['name']} khi cơ sở chưa có tòa nhà, phiếu báo cáo hoặc thành viên khác.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Hủy')),
          FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Xóa cơ sở')),
        ],
      ),
    );
    if (accepted != true) return;
    try {
      final state = AppScope.stateOf(context);
      await state.api.delete('/admin/campuses/${campus['id']}');
      await state.refreshCampuses();
      if (mounted) toast(context, 'Đã xóa cơ sở trống.');
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    }
  }

  Future<void> createCampus() async {
    final code = TextEditingController();
    final name = TextEditingController();
    final description = TextEditingController();
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Tạo cơ sở mới'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            spacing: 12,
            children: [
              TextField(
                controller: code,
                textCapitalization: TextCapitalization.characters,
                decoration: const InputDecoration(labelText: 'Mã cơ sở'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: name,
                decoration: const InputDecoration(labelText: 'Tên cơ sở'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: description,
                decoration: const InputDecoration(
                  labelText: 'Địa chỉ hoặc mô tả (tùy chọn)',
                ),
                maxLines: 2,
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Tạo cơ sở'),
          ),
        ],
      ),
    );
    if (accepted != true) return;
    setState(() => saving = true);
    try {
      final state = AppScope.stateOf(context);
      final result = asMap(
        await state.api.post(
          '/admin/campuses',
          body: {
            'code': code.text.trim().toUpperCase(),
            'name': name.text.trim(),
            'description': description.text.trim(),
          },
        ),
      );
      await state.refreshCampuses();
      final createdCampusId = asMap(result['data'])['id']?.toString();
      if (createdCampusId != null) await state.selectCampus(createdCampusId);
      if (mounted) {
        setState(() {});
        toast(context, 'Đã tạo cơ sở mới.');
      }
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final state = AppScope.stateOf(context);
    return ListView(
      padding: const EdgeInsets.all(12),
      children: [
        Card(
          child: ListTile(
            leading: const Icon(Icons.apartment_rounded),
            title: const Text('Phạm vi đang xem'),
            subtitle: Text(
              state.selectedCampus?['name']?.toString() ?? 'Tất cả cơ sở',
            ),
            trailing: const Icon(Icons.swap_horiz_rounded),
            onTap: () => showMenu<String>(
              context: context,
              position: const RelativeRect.fromLTRB(24, 120, 24, 0),
              color: Colors.white,
              elevation: 18,
              menuPadding: const EdgeInsets.all(8),
              constraints: const BoxConstraints(minWidth: 256, maxWidth: 300),
              shape: RoundedRectangleBorder(
                borderRadius: BorderRadius.circular(16),
                side: const BorderSide(color: Color(0xFFE3EAF3)),
              ),
              items: [
                const PopupMenuItem<String>(
                  enabled: false,
                  height: 38,
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: 10),
                    child: Align(
                      alignment: Alignment.centerLeft,
                      child: Text(
                        'CHỌN PHẠM VI',
                        style: TextStyle(
                          color: Color(0xFF8291A5),
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 0.7,
                        ),
                      ),
                    ),
                  ),
                ),
                PopupMenuItem<String>(
                  value: '__all__',
                  height: 50,
                  padding: EdgeInsets.zero,
                  child: _campusScopeMenuOption(
                    'Tất cả cơ sở',
                    Icons.apartment_rounded,
                    state.selectedCampusId == null,
                  ),
                ),
                ...state.campuses.map(
                  (campus) => PopupMenuItem<String>(
                    value: campus['id'].toString(),
                    height: 50,
                    padding: EdgeInsets.zero,
                    child: _campusScopeMenuOption(
                      campus['name']?.toString() ?? 'Cơ sở',
                      Icons.location_city_rounded,
                      campus['id']?.toString() == state.selectedCampusId,
                    ),
                  ),
                ),
              ],
            ).then((value) {
              if (value != null) {
                state.selectCampus(value == '__all__' ? null : value);
              }
            }),
          ),
        ),
        const SizedBox(height: 8),
        if (state.canAccessPermission('campus.add'))
          FilledButton.icon(
            onPressed: saving ? null : createCampus,
            icon: const Icon(Icons.add_business_rounded),
            label: const Text('Tạo cơ sở mới'),
          ),
        if (saving) const LinearProgressIndicator(),
        const SizedBox(height: 8),
        ...state.campuses.map((campus) {
          final selected = campus['id']?.toString() == state.selectedCampusId;
          return Card(
            child: ListTile(
              leading: Icon(
                Icons.location_city_rounded,
                color: selected ? Theme.of(context).colorScheme.primary : null,
              ),
              title: Text(campus['name']?.toString() ?? 'Cơ sở'),
              subtitle: Text(
                [campus['code'], campus['description']]
                    .where(
                      (value) => value != null && value.toString().isNotEmpty,
                    )
                    .join(' · '),
              ),
              trailing: state.canAccessPermission('campus.delete')
                  ? PopupMenuButton<String>(
                      onSelected: (value) {
                        if (value == 'delete') deleteCampus(campus);
                      },
                      itemBuilder: (_) => const [
                        PopupMenuItem(value: 'delete', child: Text('Xóa cơ sở trống')),
                      ],
                    )
                  : selected ? const Icon(Icons.check_circle_rounded) : null,
              onTap: () => state.selectCampus(campus['id'].toString()),
            ),
          );
        }),
      ],
    );
  }
}

class AdminReportsPage extends StatefulWidget {
  const AdminReportsPage({super.key});
  @override
  State<AdminReportsPage> createState() => _AdminReportsPageState();
}

class AdminActivityLogPage extends StatefulWidget {
  const AdminActivityLogPage({super.key});
  @override
  State<AdminActivityLogPage> createState() => _AdminActivityLogPageState();
}

class _AdminActivityLogPageState extends State<AdminActivityLogPage> {
  bool loading = false;
  bool hasMore = false;
  int page = 1;
  String? error;
  DateTime? fromDate;
  DateTime? toDate;
  String? actorId;
  String? actionCode;
  Map<String, dynamic> appliedFilters = {};
  Map<String, dynamic> filterOptions = {};
  List<Map<String, dynamic>> rows = [];

  Future<void> load({bool more = false}) async {
    if (!mounted || loading) return;
    final nextPage = more ? page + 1 : 1;
    setState(() {
      loading = true;
      error = null;
      if (!more) {
        rows = [];
        hasMore = false;
        page = 1;
      }
    });
    try {
      final result = asMap(
        await AppScope.stateOf(context).api.get(
          '/admin/activity-logs',
          query: {
            ...appliedFilters,
            'page': nextPage,
            if (!more) 'include_filters': 1,
          },
        ),
      );
      if (!mounted) return;
      final loadedRows = asRows(result['data']);
      setState(() {
        rows = more ? [...rows, ...loadedRows] : loadedRows;
        if (!more) filterOptions = asMap(result['filter_options']);
        page = nextPage;
        hasMore = result['next_page_url'] != null;
      });
    } catch (e) {
      if (mounted) setState(() => error = readableError(e));
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  void applyFilters() {
    final from = fromDate;
    final to = toDate;
    if (from != null && to != null && to.isBefore(from)) {
      toast(context, 'Ngày kết thúc phải từ ngày bắt đầu trở đi.');
      return;
    }
    appliedFilters = {
      if (from != null) 'from_date': from.toIso8601String().substring(0, 10),
      if (to != null) 'to_date': to.toIso8601String().substring(0, 10),
      if (actorId != null) 'user_id': actorId,
      if (actionCode != null) 'action_code': actionCode,
    };
    load();
  }

  void clearFilters() {
    setState(() {
      fromDate = null;
      toDate = null;
      actorId = null;
      actionCode = null;
    });
    applyFilters();
  }

  Future<void> pickDate({required bool isStart}) async {
    final previous = isStart ? fromDate : toDate;
    final selected = await showDatePicker(
      context: context,
      initialDate: previous ?? _vietnamNow(),
      firstDate: DateTime(2000),
      lastDate: DateTime(2100, 12, 31),
      helpText: isStart ? 'Chọn ngày bắt đầu' : 'Chọn ngày kết thúc',
    );
    if (selected == null || !mounted) return;
    setState(() {
      if (isStart) {
        fromDate = selected;
      } else {
        toDate = selected;
      }
    });
  }

  Widget dateField(String label, DateTime? date, VoidCallback onPressed) {
    final formatted = date == null
        ? label
        : '${date.day.toString().padLeft(2, '0')}/${date.month.toString().padLeft(2, '0')}/${date.year}';
    return OutlinedButton(
      onPressed: loading ? null : onPressed,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (date != null)
            Text(label, style: Theme.of(context).textTheme.labelSmall),
          Text(formatted),
        ],
      ),
    );
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) {
    final actors = asRows(filterOptions['actors']);
    final actions = asRows(filterOptions['actions']);
    return RefreshIndicator(
      onRefresh: load,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(12),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: dateField(
                          'Từ ngày',
                          fromDate,
                          () => pickDate(isStart: true),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: dateField(
                          'Đến ngày',
                          toDate,
                          () => pickDate(isStart: false),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'Giờ Việt Nam (UTC+7)',
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                  const SizedBox(height: 12),
                  HelpdeskSelectField<String>(
                    initialValue: actorId ?? '',
                    decoration: const InputDecoration(
                      labelText: 'Người thực hiện',
                    ),
                    items: [
                      const DropdownMenuItem(
                        value: '',
                        child: Text('Tất cả người thực hiện'),
                      ),
                      if (actorId != null &&
                          !actors.any(
                            (actor) => actor['id'].toString() == actorId,
                          ))
                        DropdownMenuItem(
                          value: actorId,
                          child: Text('Tài khoản #$actorId'),
                        ),
                      for (final actor in actors)
                        DropdownMenuItem(
                          value: actor['id'].toString(),
                          child: Text(
                            '${actor['name']} · ${actor['email']}',
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                    ],
                    onChanged: loading
                        ? null
                        : (value) => setState(
                            () => actorId = value == '' ? null : value,
                          ),
                  ),
                  const SizedBox(height: 10),
                  HelpdeskSelectField<String>(
                    initialValue: actionCode ?? '',
                    decoration: const InputDecoration(
                      labelText: 'Loại thao tác',
                    ),
                    items: [
                      const DropdownMenuItem(
                        value: '',
                        child: Text('Tất cả thao tác'),
                      ),
                      if (actionCode != null &&
                          !actions.any(
                            (action) => action['code'] == actionCode,
                          ))
                        DropdownMenuItem(
                          value: actionCode,
                          child: const Text('Thao tác khác'),
                        ),
                      for (final action in actions)
                        DropdownMenuItem(
                          value: action['code'].toString(),
                          child: Text(
                            action['label'].toString(),
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                    ],
                    onChanged: loading
                        ? null
                        : (value) => setState(
                            () => actionCode = value == '' ? null : value,
                          ),
                  ),
                  const SizedBox(height: 10),
                  Wrap(
                    alignment: WrapAlignment.end,
                    spacing: 8,
                    children: [
                      TextButton(
                        onPressed: loading ? null : clearFilters,
                        child: const Text('Xóa lọc'),
                      ),
                      FilledButton(
                        onPressed: loading ? null : applyFilters,
                        child: const Text('Lọc nhật ký'),
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
          if (loading) const LinearProgressIndicator(),
          if (error != null)
            _ErrorCard(
              message: error!,
              retry: () => load(more: hasMore),
            ),
          if (!loading && error == null && rows.isEmpty)
            Padding(
              padding: const EdgeInsets.all(24),
              child: Text(
                appliedFilters.isEmpty
                    ? 'Chưa có thao tác được ghi lại.'
                    : 'Không có thao tác phù hợp với bộ lọc.',
              ),
            ),
          ...rows.map((row) {
            final actor = asMap(row['user']);
            final properties = asMap(row['properties']);
            final action = row['action_label']?.toString() ?? 'Thao tác';
            final description = row['description']?.toString();
            final actorName = actor['name'] ?? 'Hệ thống / tài khoản đã xóa';
            final time = row['local_time'] ?? displayDateTime(row['created_at']);
            return Card(
              child: ListTile(
                leading: const Icon(Icons.history_rounded),
                title: Text(description ?? action),
                subtitle: Text(
                  '$actorName${description == null || description == action ? '' : ' · $action'}\n'
                  '$time${properties.isEmpty ? '' : '\n${properties.entries.map((e) => '${e.key}: ${e.value}').join(' · ')}'}',
                ),
                isThreeLine: true,
              ),
            );
          }),
          if (hasMore)
            TextButton(
              onPressed: loading ? null : () => load(more: true),
              child: const Text('Xem thêm thao tác'),
            ),
        ],
      ),
    );
  }
}

class _AdminReportsPageState extends State<AdminReportsPage> {
  String period = 'month';
  bool loading = true;
  String? error;
  Map<String, dynamic> data = {};

  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      data = asMap(
        await AppScope.stateOf(context).api
            .get('/admin/reports/summary', query: {'period': period}),
      );
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) => ListView(
    padding: const EdgeInsets.all(12),
    children: [
      HelpdeskSelectField<String>(
        initialValue: period,
        decoration: const InputDecoration(labelText: 'Kỳ báo cáo'),
        items: const [
          DropdownMenuItem(value: 'day', child: Text('Hôm nay')),
          DropdownMenuItem(value: 'week', child: Text('Tuần này')),
          DropdownMenuItem(value: 'month', child: Text('Tháng này')),
          DropdownMenuItem(value: 'year', child: Text('Năm nay')),
        ],
        onChanged: (value) {
          if (value != null) {
            period = value;
            load();
          }
        },
      ),
      if (loading) const LinearProgressIndicator(),
      if (error != null) _ErrorCard(message: error!, retry: load),
      if (data.isNotEmpty) ...[
        const SizedBox(height: 12),
        _MetricGrid(
          values: {
            'Tổng phiếu': data['total'] ?? 0,
            'Đã đóng': data['closed'] ?? 0,
            'Đã xử lý': data['resolved'] ?? 0,
            'Giờ xử lý TB': data['average_hours'] ?? 0,
            'Phiếu giáo viên': data['teacher_reports'] ?? 0,
          },
        ),
        const SizedBox(height: 14),
        Text(
          'Số phiếu theo danh mục',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        ...asRows(data['categories']).map(
          (row) => ListTile(
            title: Text(row['name']?.toString() ?? ''),
            trailing: Text(row['tickets_count']?.toString() ?? '0'),
          ),
        ),
      ],
    ],
  );
}

class _AdminList extends StatefulWidget {
  const _AdminList({required this.kind});
  final String kind;
  @override
  State<_AdminList> createState() => _AdminListState();
}

class _AdminListState extends State<_AdminList> {
  bool loading = true;
  String? error;
  List<Map<String, dynamic>> rows = [];
  final searchController = TextEditingController();
  String search = '';
  int page = 1;
  bool hasMore = false;
  bool loadingMore = false;

  String get endpoint => switch (widget.kind) {
    'categories' => '/admin/categories',
    'users' => '/admin/users',
    'team' => '/admin/team',
    _ => '/admin/buildings',
  };

  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      page = 1;
      final payload = asMap(
        await AppScope.stateOf(context).api.get(
          endpoint,
          query: {
            'per_page': 100,
            'page': page,
            if ((widget.kind == 'users' || widget.kind == 'team') &&
                search.isNotEmpty)
              'search': search,
          },
        ),
      );
      rows = asRows(payload);
      hasMore = payload['next_page_url'] != null;
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  Future<void> loadMore() async {
    if (!hasMore || loadingMore) return;
    setState(() => loadingMore = true);
    try {
      final nextPage = page + 1;
      final payload = asMap(
        await AppScope.stateOf(context).api.get(
          endpoint,
          query: {
            'per_page': 100,
            'page': nextPage,
            if ((widget.kind == 'users' || widget.kind == 'team') &&
                search.isNotEmpty)
              'search': search,
          },
        ),
      );
      rows.addAll(asRows(payload));
      page = nextPage;
      hasMore = payload['next_page_url'] != null;
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    } finally {
      if (mounted) setState(() => loadingMore = false);
    }
  }

  @override
  void dispose() {
    searchController.dispose();
    super.dispose();
  }

  Future<void> create() async {
    if (widget.kind == 'categories') return editCategory();
    if (widget.kind == 'buildings') return editBuilding();
    if (widget.kind == 'team') return createTeam();
    toast(context, 'Dùng chức năng đăng ký hoặc tạo tài khoản đội ngũ.');
  }

  Future<void> editCategory([Map<String, dynamic>? row]) async {
    final name = TextEditingController(text: row?['name']?.toString() ?? '');
    final color = TextEditingController(
      text: row?['color']?.toString() ?? '#1887D5',
    );
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(row == null ? 'Thêm danh mục' : 'Sửa danh mục'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            spacing: 12,
            children: [
              TextField(
                controller: name,
                decoration: const InputDecoration(labelText: 'Tên'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: color,
                decoration: const InputDecoration(
                  labelText: 'Màu HEX, ví dụ #1887D5',
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Lưu'),
          ),
        ],
      ),
    );
    if (ok != true) return;
    try {
      final body = {'name': name.text.trim(), 'color': color.text.trim()};
      if (row == null) {
        await AppScope.stateOf(context).api
            .post('/admin/categories', body: body);
      } else {
        await AppScope.stateOf(context).api
            .put('/admin/categories/' + row['id'].toString(), body: body);
      }
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> deleteCategory(Map<String, dynamic> row) async {
    try {
      await AppScope.stateOf(context).api
          .delete('/admin/categories/' + row['id'].toString());
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> createTeam() async {
    final appState = AppScope.stateOf(context);
    final name = TextEditingController();
    final email = TextEditingController();
    final phone = TextEditingController();
    final password = TextEditingController();
    String role = appState.canAccessPermission('staff.add') ? 'staff' : 'admin';
    final selectedCategories = <String>{};
    final selectedCampusIds = <String>{};
    final selectedCampusId = appState.selectedCampusId ??
        appState.campuses.firstOrNull?['id']?.toString();
    if (selectedCampusId != null) selectedCampusIds.add(selectedCampusId);
    final categories = appState.canAccessPermission('staff.add')
        ? asRows(asMap(await appState.api.get('/admin/categories'))['data'])
        : <Map<String, dynamic>>[];
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: const Text('Tạo tài khoản đội ngũ'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: 12,
              children: [
                TextField(
                  controller: name,
                  decoration: const InputDecoration(labelText: 'Họ tên'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: email,
                  keyboardType: TextInputType.emailAddress,
                  decoration: const InputDecoration(labelText: 'Email'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: phone,
                  keyboardType: TextInputType.phone,
                  decoration: const InputDecoration(labelText: 'Điện thoại'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: password,
                  obscureText: true,
                  decoration: const InputDecoration(labelText: 'Mật khẩu'),
                ),
                const SizedBox(height: 12),
                ButtonTheme(
                  alignedDropdown: true,
                  child: HelpdeskSelectField<String>(
                      initialValue: role,
                      decoration: const InputDecoration(labelText: 'Vai trò'),
                      items: [
                        if (appState.canAccessPermission('staff.add'))
                          const DropdownMenuItem(
                            value: 'staff',
                            child: Text('Kỹ thuật viên'),
                          ),
                        if (appState.canAccessPermission('manager.edit'))
                          const DropdownMenuItem(
                            value: 'admin',
                            child: Text('Quản trị viên'),
                          ),
                      ],
                      onChanged: (value) => update(() => role = value ?? 'staff'),
                  ),
                ),
                const Align(
                  alignment: Alignment.centerLeft,
                  child: Padding(
                    padding: EdgeInsets.only(top: 12, bottom: 4),
                    child: Text('Các cơ sở được phép hoạt động'),
                  ),
                ),
                Wrap(
                  spacing: 6,
                  children: appState.campuses.map((campus) {
                    final id = campus['id'].toString();
                    return FilterChip(
                      label: Text(campus['name']?.toString() ?? 'Cơ sở'),
                      selected: selectedCampusIds.contains(id),
                      onSelected: (selected) => update(() {
                        if (selected) {
                          selectedCampusIds.add(id);
                        } else {
                          selectedCampusIds.remove(id);
                        }
                      }),
                    );
                  }).toList(),
                ),
                if (role == 'staff') ...[
                  const SizedBox(height: 10),
                  const Align(
                    alignment: Alignment.centerLeft,
                    child: Text('Danh mục chuyên môn'),
                  ),
                  Wrap(
                    spacing: 6,
                    children: categories.map((item) {
                      final id = item['id'].toString();
                      return FilterChip(
                        label: Text(item['name']?.toString() ?? ''),
                        selected: selectedCategories.contains(id),
                        onSelected: (selected) => update(() {
                          if (selected) {
                            selectedCategories.add(id);
                          } else {
                            selectedCategories.remove(id);
                          }
                        }),
                      );
                    }).toList(),
                  ),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Tạo'),
            ),
          ],
        ),
      ),
    );
    if (ok != true) return;
    if (role == 'staff' && selectedCategories.isEmpty) {
      toast(context, 'Chọn ít nhất một danh mục chuyên môn.');
      return;
    }
    if (selectedCampusIds.isEmpty) {
      toast(context, 'Chọn ít nhất một cơ sở được cấp quyền.');
      return;
    }
    try {
      await AppScope.stateOf(context).api.post(
        '/admin/team',
        body: {
          'name': name.text.trim(),
          'email': email.text.trim(),
          'phone': phone.text.trim(),
          'password': password.text,
          'role': role,
          'campus_ids': selectedCampusIds.toList(),
          if (role == 'staff') 'category_ids': selectedCategories.toList(),
        },
      );
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> editBuilding([Map<String, dynamic>? row]) async {
    final appState = AppScope.stateOf(context);
    final code = TextEditingController(text: row?['code']?.toString() ?? '');
    final name = TextEditingController(text: row?['name']?.toString() ?? '');
    final description = TextEditingController(
      text: row?['description']?.toString() ?? '',
    );
    var campusId = row?['campus_id']?.toString() ??
        appState.selectedCampusId ??
        appState.campuses.firstOrNull?['id']?.toString();
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: Text(row == null ? 'Thêm tòa nhà' : 'Sửa tòa nhà'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: 12,
              children: [
                TextField(
                  controller: code,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(
                    labelText: 'Mã khu nhà',
                    helperText: 'Mã riêng trên toàn hệ thống, ví dụ: A-CS2',
                    helperMaxLines: 2,
                  ),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: name,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(labelText: 'Tên'),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: description,
                  textInputAction: TextInputAction.done,
                  decoration: const InputDecoration(labelText: 'Mô tả'),
                ),
                HelpdeskSelectField<String>(
                  initialValue: campusId,
                  decoration: const InputDecoration(labelText: 'Cơ sở'),
                  items: appState.campuses
                      .map(
                        (campus) => DropdownMenuItem(
                          value: campus['id'].toString(),
                          child: Text(campus['name']?.toString() ?? 'Cơ sở'),
                        ),
                      )
                      .toList(),
                  onChanged: (value) => update(() => campusId = value),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Lưu'),
            ),
          ],
        ),
      ),
    );
    if (ok != true) return;
    try {
      final body = {
        'code': code.text.trim(),
        'name': name.text.trim(),
        'description': description.text.trim(),
        if (campusId != null) 'campus_id': campusId,
      };
      if (row == null) {
        await AppScope.stateOf(context).api
            .post('/admin/buildings', body: body);
      } else {
        await AppScope.stateOf(context).api
            .put('/admin/buildings/' + row['id'].toString(), body: body);
      }
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> addRoom(Map<String, dynamic> building) {
    return saveRoom(
      '/admin/buildings/${building['id']}/rooms',
      buildingName: building['name']?.toString(),
    );
  }

  Future<void> saveRoom(
    String endpoint, {
    Map<String, dynamic>? room,
    String? buildingName,
  }) async {
    final formKey = GlobalKey<FormState>();
    final editing = room != null;
    final body = <String, dynamic>{};
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(editing ? 'Sửa phòng' : 'Thêm phòng · ${buildingName ?? ''}'),
        scrollable: true,
        content: Form(
          key: formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            spacing: 12,
            children: [
              TextFormField(
                initialValue: room?['code']?.toString(),
                decoration: const InputDecoration(labelText: 'Mã phòng'),
                onSaved: (value) => body['code'] = (value ?? '').trim(),
              ),
              TextFormField(
                initialValue: room?['name']?.toString(),
                decoration: const InputDecoration(labelText: 'Tên phòng'),
                onSaved: (value) => body['name'] = (value ?? '').trim(),
              ),
              TextFormField(
                initialValue: room?['floor']?.toString(),
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(
                  labelText: 'Tầng (tùy chọn)',
                  helperText: 'Nhập 0 cho tầng trệt.',
                ),
                validator: (value) {
                  final text = value?.trim() ?? '';
                  if (text.isEmpty) return null;
                  final floor = int.tryParse(text, radix: 10);
                  if (floor == null || floor < 0 || floor > 99) {
                    return 'Nhập số nguyên từ 0 đến 99.';
                  }
                  return null;
                },
                onSaved: (value) => body['floor'] = int.tryParse(
                  value?.trim() ?? '',
                  radix: 10,
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () {
              final form = formKey.currentState!;
              if (!form.validate()) return;
              form.save();
              Navigator.pop(dialog, true);
            },
            child: Text(editing ? 'Lưu' : 'Thêm phòng'),
          ),
        ],
      ),
    );
    if (accepted != true || !mounted) return;
    try {
      final api = AppScope.stateOf(context).api;
      if (editing) {
        await api.put(endpoint, body: body);
      } else {
        await api.post(endpoint, body: body);
      }
      if (mounted) await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> deleteBuilding(Map<String, dynamic> building) async {
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xóa tòa nhà?'),
        content: const Text(
          'Xóa tòa nhà sẽ xóa các phòng thuộc tòa nhà theo API.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Xóa'),
          ),
        ],
      ),
    );
    if (accepted != true) return;
    try {
      await AppScope.stateOf(context).api
          .delete('/admin/buildings/' + building['id'].toString());
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> editRoom(Map<String, dynamic> room) {
    return saveRoom('/admin/rooms/${room['id']}', room: room);
  }

  Future<void> deleteRoom(Map<String, dynamic> room) async {
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xóa phòng?'),
        content: Text('Xóa phòng ' + (room['name']?.toString() ?? '') + '?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: const Text('Hủy'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: const Text('Xóa'),
          ),
        ],
      ),
    );
    if (accepted != true) return;
    try {
      await AppScope.stateOf(context).api
          .delete('/admin/rooms/' + room['id'].toString());
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> editStaff(Map<String, dynamic> staff) async {
    final appState = AppScope.stateOf(context);
    final name = TextEditingController(text: staff['name']?.toString() ?? '');
    final phone = TextEditingController(text: staff['phone']?.toString() ?? '');
    final password = TextEditingController();
    final allCategories = asRows(
      asMap(
        await AppScope.stateOf(context).api.get('/admin/categories'),
      )['data'],
    );
    final selected = asRows(staff['categories'])
        .map((c) => c['id'].toString())
        .toSet();
    final selectedCampusIds = asRows(staff['campuses'])
        .map((campus) => campus['id'].toString())
        .toSet();
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: Text('Sửa nhân viên: ' + (staff['name']?.toString() ?? '')),
          content: SingleChildScrollView(
            padding: const EdgeInsets.only(top: 8),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                TextField(
                  controller: name,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(labelText: 'Họ tên'),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: phone,
                  keyboardType: TextInputType.phone,
                  textInputAction: TextInputAction.next,
                  decoration: const InputDecoration(labelText: 'Điện thoại'),
                ),
                const SizedBox(height: 14),
                TextField(
                  controller: password,
                  obscureText: true,
                  textInputAction: TextInputAction.done,
                  decoration: const InputDecoration(
                    labelText: 'Mật khẩu mới (để trống nếu giữ nguyên)',
                  ),
                ),
                const Align(
                  alignment: Alignment.centerLeft,
                  child: Padding(
                    padding: EdgeInsets.only(top: 12, bottom: 4),
                    child: Text('Các cơ sở được phép hoạt động'),
                  ),
                ),
                Wrap(
                  spacing: 6,
                  children: appState.campuses.map((campus) {
                    final id = campus['id'].toString();
                    return FilterChip(
                      label: Text(campus['name']?.toString() ?? 'Cơ sở'),
                      selected: selectedCampusIds.contains(id),
                      onSelected: (value) => update(() {
                        if (value) {
                          selectedCampusIds.add(id);
                        } else {
                          selectedCampusIds.remove(id);
                        }
                      }),
                    );
                  }).toList(),
                ),
                const SizedBox(height: 12),
                const Text('Danh mục chuyên môn'),
                Wrap(
                  spacing: 6,
                  children: allCategories.map((category) {
                    final id = category['id'].toString();
                    return FilterChip(
                      label: Text(category['name']?.toString() ?? ''),
                      selected: selected.contains(id),
                      onSelected: (value) => update(() {
                        if (value) {
                          selected.add(id);
                        } else {
                          selected.remove(id);
                        }
                      }),
                    );
                  }).toList(),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Lưu'),
            ),
          ],
        ),
      ),
    );
    if (accepted != true) return;
    if (selectedCampusIds.isEmpty) {
      toast(context, 'Chọn ít nhất một cơ sở được cấp quyền.');
      return;
    }
    try {
      await AppScope.stateOf(context).api.put(
        '/admin/team/' + staff['id'].toString(),
        body: {
          'name': name.text.trim(),
          'phone': phone.text.trim(),
          if (password.text.isNotEmpty) 'password': password.text,
          'category_ids': selected.toList(),
          'campus_ids': selectedCampusIds.toList(),
        },
      );
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> updateUserRole(Map<String, dynamic> row) async {
    String role = row['role']?.toString() ?? 'student';
    final ok = await showDialog<bool>(
      context: context,
      builder: (dialog) => StatefulBuilder(
        builder: (context, update) => AlertDialog(
          title: Text('Vai trò: ' + (row['name']?.toString() ?? '')),
          content: HelpdeskSelectField<String>(
            initialValue: role,
            items: const [
              DropdownMenuItem(value: 'student', child: Text('Sinh viên')),
              DropdownMenuItem(value: 'teacher', child: Text('Giảng viên')),
              DropdownMenuItem(value: 'staff', child: Text('Kỹ thuật viên')),
              DropdownMenuItem(value: 'admin', child: Text('Quản trị viên')),
            ],
            onChanged: (v) => update(() => role = v ?? role),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: const Text('Hủy'),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: const Text('Lưu'),
            ),
          ],
        ),
      ),
    );
    if (ok != true) return;
    try {
      await AppScope.stateOf(context).api.patch(
        '/admin/users/' + row['id'].toString() + '/role',
        body: {'role': role},
      );
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> toggleUser(Map<String, dynamic> row) async {
    try {
      await AppScope.stateOf(context).api.patch(
        '/admin/users/' + row['id'].toString() + '/status',
        body: {
          'is_deleted': !(row['is_deleted'] == true || row['is_deleted'] == 1),
        },
      );
      await load();
    } catch (e) {
      if (mounted) toast(context, readableError(e));
    }
  }

  Future<void> deleteManager(Map<String, dynamic> row) async {
    final state = AppScope.stateOf(context);
    if (row['can_delete_manager'] != true || row['id'].toString() == '1' ||
        row['id'].toString() == state.user?['id']?.toString()) return;
    final accepted = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: const Text('Xóa tài khoản quản lý?'),
        content: Text('Xóa tài khoản ' + (row['name']?.toString() ?? '') +
          '? Tài khoản sẽ mất quyền đăng nhập. Lịch sử phiếu vẫn được giữ.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Hủy')),
          FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Xóa tài khoản')),
        ],
      ),
    );
    if (accepted != true || !mounted) return;
    try {
      await state.api.delete('/admin/team/' + row['id'].toString());
      if (!mounted) return;
      await load();
      if (mounted) toast(context, 'Đã xóa tài khoản quản lý.');
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    }
  }

  Future<void> editManagerRoles(Map<String, dynamic> row) async {
    try {
      final state = AppScope.stateOf(context);
      final audience = row['role'] == 'staff' ? 'staff' : 'admin';
      final result = asMap(
        await state.api.get('/admin/access-roles?audience=$audience'),
      );
      final roles = asRows(result['data']);
      final selected = asRows(row['access_roles'])
          .map((role) => role['id']?.toString())
          .whereType<String>()
          .toSet();
      if (!mounted) return;
      final accepted = await showDialog<bool>(
        context: context,
        builder: (dialog) => StatefulBuilder(
          builder: (dialog, update) => AlertDialog(
            title: Text('Gán vai trò · ${row['name'] ?? ''}'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  for (final role in roles)
                    CheckboxListTile(
                      value: selected.contains(role['id'].toString()),
                      title: Text(role['name']?.toString() ?? ''),
                      subtitle: Text(asRows(role['permissions']).any((permission) => permission['slug'] == 'access.manage')
                          ? 'Toàn quyền mọi cơ sở, kể cả cơ sở mới'
                          : '${asRows(role['permissions']).length} quyền'),
                      controlAffinity: ListTileControlAffinity.leading,
                      onChanged: (checked) => update(() {
                        if (checked == true) {
                          selected.add(role['id'].toString());
                        } else {
                          selected.remove(role['id'].toString());
                        }
                      }),
                    ),
                ],
              ),
            ),
            actions: [
              TextButton(onPressed: () => Navigator.pop(dialog, false), child: const Text('Hủy')),
              FilledButton(onPressed: () => Navigator.pop(dialog, true), child: const Text('Lưu vai trò')),
            ],
          ),
        ),
      );
      if (accepted != true) return;
      if (selected.isEmpty) {
        if (mounted) toast(context, 'Chọn ít nhất một vai trò.');
        return;
      }
      await state.api.patch(
        '/admin/team/${row['id']}/access-roles',
        body: {'role_ids': selected.map(int.parse).toList()},
      );
      await load();
      if (mounted) toast(context, 'Đã gán vai trò.');
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: Colors.transparent,
    body: loading
        ? const Center(child: CircularProgressIndicator())
        : RefreshIndicator(
            onRefresh: load,
            child: ListView(
              padding: const EdgeInsets.all(10),
              children: [
                TextField(
                  controller: searchController,
                  decoration: const InputDecoration(
                    prefixIcon: Icon(Icons.search),
                    labelText: 'Tìm kiếm',
                  ),
                  onChanged: (value) {
                    if (widget.kind == 'categories' ||
                        widget.kind == 'buildings')
                      setState(() => search = value.trim().toLowerCase());
                  },
                  onSubmitted: (value) {
                    if (widget.kind == 'users' || widget.kind == 'team') {
                      search = value.trim();
                      load();
                    }
                  },
                ),
                const SizedBox(height: 8),

                if (error != null) _ErrorCard(message: error!, retry: load),
                ...rows
                    .where((row) {
                      if (widget.kind == 'users' ||
                          widget.kind == 'team' ||
                          search.isEmpty)
                        return true;
                      final text =
                          (row['name']?.toString() ?? '') +
                          ' ' +
                          (row['code']?.toString() ?? '');
                      return text.toLowerCase().contains(search);
                    })
                    .map((row) {
                      if (widget.kind == 'categories')
                        return Card(
                          child: ListTile(
                            title: Text(row['name']?.toString() ?? ''),
                            subtitle: Text(
                              'Phiếu: ' +
                                  (row['tickets_count']?.toString() ?? '0') +
                                  ' · Thiết bị: ' +
                                  (row['equipment_count']?.toString() ?? '0'),
                            ),
                            trailing: AppScope.stateOf(context).canAccessPermission('category.edit') ||
                                    AppScope.stateOf(context).canAccessPermission('category.delete')
                                ? PopupMenuButton<String>(
                              onSelected: (v) => v == 'edit'
                                  ? editCategory(row)
                                  : deleteCategory(row),
                              itemBuilder: (_) => [
                                if (AppScope.stateOf(context).canAccessPermission('category.edit'))
                                const PopupMenuItem(
                                  value: 'edit',
                                  child: Text('Sửa'),
                                ),
                                if (AppScope.stateOf(context).canAccessPermission('category.delete'))
                                const PopupMenuItem(
                                  value: 'delete',
                                  child: Text('Xóa'),
                                ),
                              ],
                            ) : null,
                          ),
                        );
                      if (widget.kind == 'users')
                        return Card(
                          child: ListTile(
                            title: Text(row['name']?.toString() ?? ''),
                            subtitle: Text(
                              (row['email']?.toString() ?? '') +
                                  ' · ' +
                                  roleLabel(row['role']) +
                                  ' · Phiếu báo ' +
                                  (row['reported_tickets_count']?.toString() ??
                                      '0'),
                            ),
                            onTap: () => Navigator.push(
                              context,
                              MaterialPageRoute(
                                builder: (_) => AdminPersonDetailPage(
                                  person: row,
                                  team: false,
                                ),
                              ),
                            ),
                            trailing: AppScope.stateOf(context).canAccessPermission('user.edit') ||
                                    AppScope.stateOf(context).canAccessPermission('user.status')
                                ? PopupMenuButton<String>(
                              onSelected: (v) => v == 'role'
                                  ? updateUserRole(row)
                                  : toggleUser(row),
                              itemBuilder: (_) => [
                                if (AppScope.stateOf(context).canAccessPermission('user.edit'))
                                const PopupMenuItem(
                                  value: 'role',
                                  child: Text('Đổi vai trò'),
                                ),
                                if (AppScope.stateOf(context).canAccessPermission('user.status'))
                                PopupMenuItem(
                                  value: 'status',
                                  child: Text(
                                    row['is_deleted'] == true
                                        ? 'Mở khóa'
                                        : 'Khóa',
                                  ),
                                ),
                              ],
                            ) : null,
                          ),
                        );
                      if (widget.kind == 'team')
                        return Card(
                          child: ListTile(
                            leading: const Icon(Icons.engineering_outlined),
                            title: Text(row['name']?.toString() ?? ''),
                            subtitle: Text(
                              (row['email']?.toString() ?? '') +
                                  ' · ' +
                                  roleLabel(row['role']) +
                                  ' · Lịch ' +
                                  (row['schedules_count']?.toString() ?? ''),
                            ),
                            onTap: () => Navigator.push(
                              context,
                              MaterialPageRoute(
                                builder: (_) => AdminPersonDetailPage(
                                  person: row,
                                  team: true,
                                ),
                              ),
                            ),
                            trailing: (row['role'] == 'admin' &&
                                    (row['id']?.toString() == '1' ||
                                        (row['is_system_admin'] == true && AppScope.stateOf(context).user?['is_system_admin'] != true) ||
                                        row['id']?.toString() == AppScope.stateOf(context).user?['id']?.toString() ||
                                        (!AppScope.stateOf(context).canAccessPermission('manager.status') &&
                                            row['can_assign_roles'] != true && row['can_delete_manager'] != true))) ||
                                    (row['role'] == 'staff' &&
                                        !AppScope.stateOf(context).canAccessPermission('staff.edit') &&
                                        !AppScope.stateOf(context).canAccessPermission('staff.status') &&
                                        row['can_assign_roles'] != true)
                                ? null
                                : PopupMenuButton<String>(
                              onSelected: (value) {
                                if (value == 'edit') editStaff(row);
                                if (value == 'roles') editManagerRoles(row);
                                if (value == 'status') toggleUser(row);
                                if (value == 'delete_manager') deleteManager(row);
                              },
                              itemBuilder: (_) => [
                                if (row['can_delete_manager'] == true && AppScope.stateOf(context).canAccessPermission('manager.delete'))
                                  const PopupMenuItem(value: 'delete_manager', child: Text('Xóa quản lý')),
                                if (row['role'] == 'staff' &&
                                    AppScope.stateOf(context).canAccessPermission('staff.edit'))
                                  const PopupMenuItem(
                                    value: 'edit',
                                    child: Text('Sửa nhân viên'),
                                  ),
                                if (row['can_assign_roles'] == true)
                                  const PopupMenuItem(
                                    value: 'roles',
                                    child: Text('Gán vai trò'),
                                  ),
                                if (((row['role'] == 'staff' && AppScope.stateOf(context).canAccessPermission('staff.status')) ||
                                     (row['role'] == 'admin' && AppScope.stateOf(context).canAccessPermission('manager.status'))) &&
                                    row['id']?.toString() != '1' &&
                                    (row['is_system_admin'] != true || AppScope.stateOf(context).user?['is_system_admin'] == true) &&
                                    row['id']?.toString() != AppScope.stateOf(context).user?['id']?.toString())
                                  PopupMenuItem(
                                  value: 'status',
                                  child: Text(
                                    (row['is_deleted'] == true ||
                                            row['is_deleted'] == 1)
                                        ? 'Mở khóa tài khoản'
                                        : 'Khóa tài khoản',
                                  ),
                                  ),
                              ],
                            ),
                          ),
                        );

                      return Card(
                        child: ExpansionTile(
                          title: Text(row['name']?.toString() ?? ''),
                          subtitle: Text(
                            (row['code']?.toString() ?? '') +
                                ' · ' +
                                (row['rooms_count']?.toString() ?? '0') +
                                ' phòng' +
                                (asMap(row['campus'])['name'] == null
                                    ? ''
                                    : ' · ${asMap(row['campus'])['name']}'),
                          ),
                          trailing: AppScope.stateOf(context).canAccessPermission('location.edit') ||
                                  AppScope.stateOf(context).canAccessPermission('location.delete')
                              ? PopupMenuButton<String>(
                            onSelected: (value) {
                              if (value == 'edit') editBuilding(row);
                              if (value == 'delete') deleteBuilding(row);
                            },
                            itemBuilder: (_) => [
                              if (AppScope.stateOf(context).canAccessPermission('location.edit'))
                              const PopupMenuItem(
                                value: 'edit',
                                child: Text('Sửa tòa nhà'),
                              ),
                              if (AppScope.stateOf(context).canAccessPermission('location.delete'))
                              const PopupMenuItem(
                                value: 'delete',
                                child: Text('Xóa tòa nhà'),
                              ),
                            ],
                          ) : null,
                          children: [
                            ListTile(
                              leading: const Icon(Icons.info_outline),
                              title: const Text('Chi tiết tòa nhà'),
                              onTap: () => Navigator.push(
                                context,
                                MaterialPageRoute(
                                  builder: (_) =>
                                      AdminBuildingDetailPage(building: row),
                                ),
                              ),
                            ),
                            ...asRows(row['rooms']).map(
                              (room) => ListTile(
                                leading: const Icon(
                                  Icons.meeting_room_outlined,
                                ),
                                title: Text(room['name']?.toString() ?? ''),
                                subtitle: Text(
                                  'Mã QR: ' +
                                      (room['qr_code']?.toString() ??
                                          room['code']?.toString() ??
                                          ''),
                                ),
                                onTap: () => Navigator.push(
                                  context,
                                  MaterialPageRoute(
                                    builder: (_) =>
                                        AdminRoomDetailPage(room: room),
                                  ),
                                ),
                                trailing: AppScope.stateOf(context).canAccessPermission('location.edit') ||
                                        AppScope.stateOf(context).canAccessPermission('location.delete')
                                    ? PopupMenuButton<String>(
                                  onSelected: (value) {
                                    if (value == 'edit') editRoom(room);
                                    if (value == 'delete') deleteRoom(room);
                                  },
                                  itemBuilder: (_) => [
                                    if (AppScope.stateOf(context).canAccessPermission('location.edit'))
                                    const PopupMenuItem(
                                      value: 'edit',
                                      child: Text('Sửa phòng'),
                                    ),
                                    if (AppScope.stateOf(context).canAccessPermission('location.delete'))
                                    const PopupMenuItem(
                                      value: 'delete',
                                      child: Text('Xóa phòng'),
                                    ),
                                  ],
                                ) : null,
                              ),
                            ),
                            if (AppScope.stateOf(context).canAccessPermission('location.add'))
                              TextButton.icon(
                                onPressed: () => addRoom(row),
                                icon: const Icon(Icons.add),
                                label: const Text('Thêm phòng'),
                              ),
                          ],
                        ),
                      );
                    }),
                if (hasMore)
                  Center(
                    child: TextButton(
                      onPressed: loadingMore ? null : loadMore,
                      child: Text(loadingMore ? 'Đang tải...' : 'Tải thêm'),
                    ),
                  ),
                if (rows.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(24),
                    child: Center(child: Text('Chưa có dữ liệu.')),
                  ),
              ],
            ),
          ),
    floatingActionButton: widget.kind == 'users' ||
            (widget.kind == 'buildings' &&
                !AppScope.stateOf(context).canAccessPermission('location.add')) ||
            (widget.kind == 'categories' &&
                !AppScope.stateOf(context).canAccessPermission('category.add')) ||
            (widget.kind == 'team' &&
                !AppScope.stateOf(context).canAccessPermission('staff.add') &&
                !AppScope.stateOf(context).canAccessPermission('manager.edit'))
        ? null
        : FloatingActionButton(onPressed: create, child: const Icon(Icons.add)),
  );
}

class _ScheduleCard extends StatelessWidget {
  const _ScheduleCard({required this.schedule});
  final Map<String, dynamic> schedule;
  @override
  Widget build(BuildContext context) {
    final ticket = asMap(schedule['ticket']);
    final room = asMap(ticket['room']);
    return Card(
      child: ListTile(
        leading: const Icon(Icons.event_available_outlined),
        title: Text(ticket['ticket_number']?.toString() ?? 'Lịch xử lý'),
        subtitle: Text(
          displayDateTime(schedule['starts_at']) +
              ' · ' +
              (room['name']?.toString() ??
                  ticket['room_label']?.toString() ??
                  ''),
        ),
        trailing: Chip(label: Text(scheduleStatusLabel(schedule['status']))),
      ),
    );
  }
}

class AdminPersonDetailPage extends StatefulWidget {
  const AdminPersonDetailPage({
    super.key,
    required this.person,
    required this.team,
  });
  final Map<String, dynamic> person;
  final bool team;
  @override
  State<AdminPersonDetailPage> createState() => _AdminPersonDetailPageState();
}

class _AdminPersonDetailPageState extends State<AdminPersonDetailPage> {
  bool loading = true;
  String? error;
  Map<String, dynamic> detail = {};
  List<Map<String, dynamic>> tickets = [];
  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    final id = widget.person['id'].toString();
    final root = widget.team ? '/admin/team/' : '/admin/users/';
    try {
      final responses = await Future.wait([
        AppScope.stateOf(context).api.get(root + id),
        AppScope.stateOf(context).api
            .get(root + id + '/tickets', query: {'per_page': 50}),
      ]);
      detail = asMap(asMap(responses[0])['data']);
      tickets = asRows(responses[1]);
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) {
    final user = asMap(detail['user']).isEmpty
        ? widget.person
        : asMap(detail['user']);
    final categories = asRows(user['categories']);
    return Scaffold(
      appBar: AppBar(
        title: Text(user['name']?.toString() ?? 'Chi tiết tài khoản'),
      ),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: load,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (error != null) _ErrorCard(message: error!, retry: load),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            user['email']?.toString() ?? '',
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          if (user['phone'] != null)
                            Text(user['phone'].toString()),
                          Text('Vai trò: ${roleLabel(user['role'])}'),
                          if (categories.isNotEmpty)
                            Wrap(
                              spacing: 6,
                              children: categories
                                  .map(
                                    (c) => Chip(
                                      label: Text(c['name']?.toString() ?? ''),
                                    ),
                                  )
                                  .toList(),
                            ),
                        ],
                      ),
                    ),
                  ),
                  _MetricGrid(
                    values: {
                      'Đã báo': sumCounts(detail['reported_counts']),
                      'Được giao': sumCounts(detail['assigned_counts']),
                      'Lịch xử lý':
                          detail['schedules_count'] ??
                          user['schedules_count'] ??
                          0,
                    },
                  ),
                  const SizedBox(height: 12),
                  Text(
                    widget.team ? 'Phiếu được giao' : 'Phiếu đã báo',
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  if (tickets.isEmpty)
                    const Padding(
                      padding: EdgeInsets.all(18),
                      child: Text('Chưa có phiếu.'),
                    ),
                  ...tickets.map((ticket) => _TicketTile(ticket: ticket)),
                ],
              ),
            ),
    );
  }
}

class AdminRoomDetailPage extends StatefulWidget {
  const AdminRoomDetailPage({super.key, required this.room});
  final Map<String, dynamic> room;
  @override
  State<AdminRoomDetailPage> createState() => _AdminRoomDetailPageState();
}

class _AdminRoomDetailPageState extends State<AdminRoomDetailPage> {
  bool loading = true;
  String? error;
  Map<String, dynamic> detail = {};
  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final response = asMap(
        await AppScope.stateOf(context).api
            .get('/admin/rooms/' + widget.room['id'].toString()),
      );
      detail = asMap(response['data']);
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  Future<Uint8List> qrPdf(String url, Map<String, dynamic> room) async {
    final document = pw.Document();
    document.addPage(
      pw.Page(
        build: (context) => pw.Center(
          child: pw.Column(
            children: [
              pw.Text(
                'HELPDESK · '
                '${asMap(asMap(room['building'])['campus'])['name'] ?? 'Cơ sở'} · '
                '${asMap(room['building'])['name'] ?? 'Tòa nhà'} · '
                '${room['code']?.toString() ?? ''}',
              ),
              pw.SizedBox(height: 24),
              pw.BarcodeWidget(
                barcode: pw.Barcode.qrCode(),
                data: url,
                width: 260,
                height: 260,
                drawText: false,
              ),
              pw.SizedBox(height: 16),
              pw.Text(url),
            ],
          ),
        ),
      ),
    );
    return document.save();
  }

  Future<void> printQr(String url, Map<String, dynamic> room) async {
    try {
      await Printing.layoutPdf(onLayout: (_) => qrPdf(url, room));
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    }
  }

  Future<void> shareQr(String url, Map<String, dynamic> room) async {
    try {
      final fileName =
          'helpdesk-room-' + (room['code']?.toString() ?? 'room') + '.pdf';
      await Printing.sharePdf(
        bytes: await qrPdf(url, room),
        filename: fileName,
      );
    } catch (error) {
      if (mounted) toast(context, readableError(error));
    }
  }

  @override
  Widget build(BuildContext context) {
    final room = asMap(detail['room']).isEmpty
        ? widget.room
        : asMap(detail['room']);
    final building = asMap(room['building']);
    final reportUrl = detail['report_url']?.toString() ?? '';
    final ticketRows = asRows(detail['tickets']);
    final equipment = asRows(room['equipment']);
    final url = reportUrl.isEmpty
        ? ''
        : AppScope.stateOf(context).api.resolveServerUrl(reportUrl);
    return Scaffold(
      appBar: AppBar(title: Text(room['name']?.toString() ?? 'Chi tiết phòng')),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: load,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (error != null) _ErrorCard(message: error!, retry: load),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            '${asMap(building['campus'])['name'] ?? 'Chưa gán cơ sở'} · '
                            '${building['name'] ?? ''} · '
                            '${room['code'] ?? ''}',
                          ),
                          if (room['floor'] != null)
                            Text(
                              room['floor'].toString() == '0'
                                  ? 'Tầng trệt'
                                  : 'Tầng ${room['floor']}',
                            ),
                          if (room['qr_code'] != null)
                            Text('Mã phòng: ' + room['qr_code'].toString()),
                        ],
                      ),
                    ),
                  ),
                  if (url.isNotEmpty)
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          children: [
                            const Text(
                              'Quét mã QR để mở trang báo sự cố của phòng này',
                            ),
                            const SizedBox(height: 10),
                            Center(
                              child: QrImageView(
                                data: url,
                                version: QrVersions.auto,
                                size: 210,
                              ),
                            ),
                            SelectableText(url, textAlign: TextAlign.center),
                            const SizedBox(height: 12),
                            Wrap(
                              spacing: 8,
                              children: [
                                OutlinedButton.icon(
                                  onPressed: () => printQr(url, room),
                                  icon: const Icon(Icons.print_outlined),
                                  label: const Text('In mã QR'),
                                ),
                                FilledButton.icon(
                                  onPressed: () => shareQr(url, room),
                                  icon: const Icon(Icons.download_outlined),
                                  label: const Text('Lưu PDF mã QR'),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                  if (equipment.isNotEmpty) ...[
                    Text(
                      'Thiết bị',
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                    ...equipment.map(
                      (item) => ListTile(
                        leading: const Icon(Icons.build_outlined),
                        title: Text(item['name']?.toString() ?? 'Thiết bị'),
                        subtitle: Text(item['code']?.toString() ?? ''),
                      ),
                    ),
                  ],
                  Text(
                    'Phiếu của phòng (${ticketRows.length})',
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  if (ticketRows.isEmpty)
                    const Padding(
                      padding: EdgeInsets.all(18),
                      child: Text('Chưa có phiếu.'),
                    ),
                  ...ticketRows.map((ticket) => _TicketTile(ticket: ticket)),
                ],
              ),
            ),
    );
  }
}

class AdminBuildingDetailPage extends StatefulWidget {
  const AdminBuildingDetailPage({super.key, required this.building});
  final Map<String, dynamic> building;
  @override
  State<AdminBuildingDetailPage> createState() =>
      _AdminBuildingDetailPageState();
}

class _AdminBuildingDetailPageState extends State<AdminBuildingDetailPage> {
  bool loading = true;
  String? error;
  Map<String, dynamic> building = {};
  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final response = asMap(
        await AppScope.stateOf(context).api
            .get('/admin/buildings/' + widget.building['id'].toString()),
      );
      building = asMap(response['data']);
    } catch (e) {
      error = readableError(e);
    } finally {
      if (mounted) setState(() => loading = false);
    }
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => load());
  }

  @override
  Widget build(BuildContext context) {
    final item = building.isEmpty ? widget.building : building;
    final rooms = asRows(item['rooms']);
    return Scaffold(
      appBar: AppBar(
        title: Text(item['name']?.toString() ?? 'Chi tiết tòa nhà'),
      ),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: load,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (error != null) _ErrorCard(message: error!, retry: load),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            item['name']?.toString() ?? '',
                            style: Theme.of(context).textTheme.titleLarge,
                          ),
                          Text('Mã khu nhà: ' + (item['code']?.toString() ?? '')),
                          if (item['description'] != null)
                            Text(item['description'].toString()),
                          Text(
                            'Số phòng: ' +
                                (item['rooms_count']?.toString() ??
                                    rooms.length.toString()),
                          ),
                        ],
                      ),
                    ),
                  ),
                  ...rooms.map(
                    (room) => Card(
                      child: ListTile(
                        leading: const Icon(Icons.meeting_room_outlined),
                        title: Text(room['name']?.toString() ?? ''),
                        subtitle: Text(
                          (room['code']?.toString() ?? '') +
                              ' · Phiếu: ' +
                              (room['tickets_count']?.toString() ?? '0'),
                        ),
                        onTap: () => Navigator.push(
                          context,
                          MaterialPageRoute(
                            builder: (_) => AdminRoomDetailPage(room: room),
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
    );
  }
}
