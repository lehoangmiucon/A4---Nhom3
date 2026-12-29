import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image_picker/image_picker.dart';

class _Api extends ApiClient {
  Map<String, String>? sent;
  List<XFile> uploadedPhotos = [];
  final searches = <String>[];

  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    switch (path) {
      case '/buildings':
        return {
          'data': [
            {
              'id': 1,
              'code': 'H',
              'name': 'Dãy H',
              'campus_id': 1,
              'campus': {'id': 1, 'name': 'Cơ sở 3'},
              'rooms': [
                {'id': 7, 'code': 'H101', 'name': 'Phòng H101', 'floor': 1},
              ],
            },
          ],
        };
      case '/categories':
        return {
          'data': [
            {'id': 3, 'name': 'Máy chiếu'},
          ],
        };
      case '/chat/assistant':
        final q = (query?['q'] ?? '').toString();
        searches.add(q);
        return {
          'data': [
            if (q.isEmpty || q == 'HD-123')
              {
                'id': 3,
                'title': 'Máy chiếu mất nguồn',
                'channel': 'voice',
                'status': 'ESCALATED',
                'ticket': {'id': 8, 'ticket_number': 'HD-123'},
              },
          ],
          'retention_days': 30,
        };
      case '/tickets/8':
        return {
          'data': {
            'id': 8,
            'ticket_number': 'HD-123',
            'evidence_purged_at': '2026-12-25T00:00:00Z',
            'status': 'new',
            'title': 'Máy chiếu mất nguồn',
            'description': 'Đã cắm lại dây nhưng đèn vẫn tắt.',
            'incident_brief': {
              'summary': 'Máy chiếu mất nguồn sau khi cắm lại dây.',
              'ai': true,
              'tools': ['Đồng hồ đo điện', 'Dây nguồn tương thích'],
            },
          },
        };
      default:
        return {'data': []};
    }
  }

  @override
  Future<dynamic> upload(
    String path, {
    required Map<String, String> fields,
    Map<String, List<XFile>> files = const {},
    String method = 'POST',
  }) async {
    sent = fields;
    uploadedPhotos = List.of(files['attachments[]'] ?? <XFile>[]);
    return {
      'data': {'ticket_number': 'HD-123'},
    };
  }
}

Future<void> _addEvidence(WidgetTester tester) async {
  final messenger =
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
  const legacy = MethodChannel('plugins.flutter.io/image_picker');
  const pigeon =
      'dev.flutter.pigeon.image_picker_android.ImagePickerApi.pickImages';
  messenger.setMockMethodCallHandler(
    legacy,
    (_) async => ['/fake/evidence.png'],
  );
  messenger.setMockMessageHandler(
    pigeon,
    (_) async => const StandardMessageCodec().encodeMessage([
      ['/fake/evidence.png'],
    ]),
  );
  addTearDown(() {
    messenger.setMockMethodCallHandler(legacy, null);
    messenger.setMockMessageHandler(pigeon, null);
  });
  final add = find.widgetWithText(OutlinedButton, 'Thêm ảnh');
  await tester.ensureVisible(add);
  await tester.tap(add);
  await tester.pumpAndSettle();
  await tester.tap(find.text('Chọn từ thư viện'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'student cannot submit a complete draft without report evidence',
    (tester) async {
      final api = _Api();
      AppScope.current = AppState(api)..user = {'id': 7, 'role': 'student'};
      addTearDown(() => AppScope.current = null);
      tester.view.physicalSize = const Size(440, 960);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        MaterialApp(
          home: TicketCreatePage(
            api: api,
            draft: {
              'room_id': 7,
              'category_id': 3,
              'title': 'Máy chiếu mất hình',
              'description': 'Đã bật nguồn nhưng chưa có hình.',
            },
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('Tiếp tục'));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Gửi phiếu'));
      await tester.pumpAndSettle();
      expect(api.sent, isNull);
      expect(
        find.text(
          'Vui lòng thêm ít nhất 1 ảnh minh chứng trước khi gửi sự cố.',
        ),
        findsOneWidget,
      );
      await tester.pump(const Duration(seconds: 4));
      await tester.pumpAndSettle();
      await _addEvidence(tester);
      final send = find.widgetWithText(FilledButton, 'Gửi phiếu');
      await tester.ensureVisible(send);
      await tester.tap(send);
      await tester.pumpAndSettle();
      expect(api.sent?['title'], 'Máy chiếu mất hình');
      expect(api.uploadedPhotos, hasLength(1));
    },
  );
  testWidgets(
    'knowledge draft submits its device with the matching room and category',
    (tester) async {
      final api = _Api();
      tester.view.physicalSize = const Size(440, 960);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        MaterialApp(
          home: TicketCreatePage(
            api: api,
            draft: {
              'room_id': 7,
              'category_id': 3,
              'equipment_id': 5,
              'title': 'No picture',
              'description': 'Select Source was tried',
            },
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('Tiếp tục'));
      await tester.pumpAndSettle();
      await _addEvidence(tester);
      await tester.ensureVisible(
        find.widgetWithText(FilledButton, 'Gửi phiếu'),
      );
      await tester.tap(find.widgetWithText(FilledButton, 'Gửi phiếu'));
      await tester.pumpAndSettle();
      expect(api.sent?['room_id'], '7');
      expect(api.sent?['equipment_id'], '5');
      expect(api.sent?['category_id'], '3');
      expect(api.sent?['description'], contains('Select Source'));
    },
  );

  testWidgets(
    'voice draft keeps the confirmed room and sends the approved summary',
    (tester) async {
      final api = _Api();
      tester.view.physicalSize = const Size(440, 960);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        MaterialApp(
          home: TicketCreatePage(
            api: api,
            draft: {
              'voice_session': 'session-test',
              'room_id': '7',
              'voice_room_id': 7,
              'room_code': 'H101',
              'category_id': 3,
              'ai_category_id': 3,
              'title': 'Máy chiếu mất nguồn',
              'ai_title': 'Máy chiếu mất nguồn',
              'description': 'Đã cắm lại dây nhưng đèn vẫn tắt.',
              'ai_description': 'Đã cắm lại dây nhưng đèn vẫn tắt.',
              'ai_summary': 'Máy chiếu phòng H101 mất nguồn.',
            },
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('Gửi kèm cho kỹ thuật viên'), findsOneWidget);
      await tester.tap(find.text('Tiếp tục'));
      await tester.pumpAndSettle();
      await _addEvidence(tester);
      await tester.ensureVisible(
        find.widgetWithText(FilledButton, 'Gửi phiếu'),
      );
      await tester.tap(find.widgetWithText(FilledButton, 'Gửi phiếu'));
      await tester.pumpAndSettle();
      expect(api.sent?['voice_session'], 'session-test');
      expect(api.sent?['room_id'], '7');
      expect(api.sent?['incident_summary'], 'Máy chiếu phòng H101 mất nguồn.');
    },
  );

  testWidgets(
    'history searches by ticket and opens its native summary and original report',
    (tester) async {
      final api = _Api();
      AppScope.current = AppState(api);
      addTearDown(() => AppScope.current = null);
      await tester.pumpWidget(
        MaterialApp(home: AssistantHistoryPage(api: api)),
      );
      await tester.pumpAndSettle();
      expect(find.textContaining('Có thoại'), findsOneWidget);
      await tester.enterText(find.byType(TextField), 'HD-123');
      await tester.pump(const Duration(milliseconds: 300));
      await tester.pumpAndSettle();
      expect(api.searches.last, 'HD-123');
      await tester.tap(find.text('Xem phiếu HD-123'));
      await tester.pumpAndSettle();
      expect(find.text('AI tổng hợp'), findsOneWidget);
      await tester.scrollUntilVisible(
        find.text(
          "Một số ảnh minh chứng đã hết thời hạn lưu trữ và được xóa. Phiếu và lịch sử xử lý vẫn được giữ.",
        ),
        250,
      );
      expect(
        find.text(
          "Một số ảnh minh chứng đã hết thời hạn lưu trữ và được xóa. Phiếu và lịch sử xử lý vẫn được giữ.",
        ),
        findsOneWidget,
      );
      expect(find.text('Đồng hồ đo điện'), findsOneWidget);
      await tester.tap(find.text('Xem báo cáo gốc'));
      await tester.pumpAndSettle();
      expect(find.text('Đã cắm lại dây nhưng đèn vẫn tắt.'), findsOneWidget);
    },
  );
}
