import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:apphelpdesk/widgets/helpdesk_select_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image_picker/image_picker.dart';

class ProgressApi extends ApiClient {
  String status = 'in_progress';
  bool unavailable = false;
  Map<String, String>? sent;
  List<XFile> photos = [];
  Map<String, dynamic>? catalogQuery;
  Map<String, dynamic> get ticket => {
    'id': 12,
    'ticket_number': 'HD-12',
    'title': 'Máy in không in được',
    'status': status,
    'assigned_to_id': 8,
    'reporter_id': 9,
    'room_id': 7,
    'category_id': 3,
    'priority': 'normal',
    'category': {'name': 'Máy in'},
    'room': {'name': 'A101'},
    'attachments': [],
    'logs': [],
    'schedules': [],
  };

  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/knowledge') {
      catalogQuery = query;
      if (unavailable) {
        throw ApiException('Không tải được thiết bị', statusCode: 503);
      }
      return {
        'data': {
          'devices': [
            {'id': 4, 'name': 'Máy in 01', 'category_id': 3},
            {'id': 5, 'name': 'Máy in 02', 'category_id': 3},
            {'id': 6, 'name': 'Máy chiếu', 'category_id': 4},
          ],
        },
      };
    }
    if (path == '/tickets/12') return {'data': ticket};
    throw StateError('Unexpected GET $path');
  }

  @override
  Future<dynamic> upload(
    String path, {
    required Map<String, String> fields,
    Map<String, List<XFile>> files = const {},
    String method = 'POST',
  }) async {
    expect(path, '/staff/tickets/12/status');
    sent = Map.of(fields);
    photos = files['attachments[]'] ?? [];
    status = fields['status']!;
    return {'message': 'Đã gửi kết quả', 'data': ticket};
  }
}

const _picker = MethodChannel('plugins.flutter.io/image_picker');
const _pigeon =
    'dev.flutter.pigeon.image_picker_android.ImagePickerApi.pickImages';

Future<ProgressApi> openTicket(
  WidgetTester tester, {
  String status = 'in_progress',
  bool unavailable = false,
  int userId = 8,
  List<String> permissions = const ['work.ticket.update'],
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final api = ProgressApi()
    ..status = status
    ..unavailable = unavailable;
  AppScope.current = AppState(api)
    ..user = {'id': userId, 'role': 'staff'}
    ..managementPermissions = permissions;
  addTearDown(() => AppScope.current = null);
  final messenger =
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
  messenger.setMockMethodCallHandler(
    _picker,
    (_) async => ['/fake/repair.png'],
  );
  messenger.setMockMessageHandler(
    _pigeon,
    (_) async => const StandardMessageCodec().encodeMessage([
      ['/fake/repair.png'],
    ]),
  );
  addTearDown(() {
    messenger.setMockMethodCallHandler(_picker, null);
    messenger.setMockMessageHandler(_pigeon, null);
  });
  await tester.pumpWidget(
    MaterialApp(home: TicketDetailPage(ticket: api.ticket)),
  );
  await tester.pumpAndSettle();
  return api;
}

Future<void> openCompletion(WidgetTester tester) async {
  final button = find.text('Gửi kết quả và ảnh sửa chữa');
  await tester.ensureVisible(button);
  await tester.tap(button);
  await tester.pumpAndSettle();
}

Future<void> enterRepair(WidgetTester tester) async {
  await tester.enterText(
    find.widgetWithText(TextFormField, 'Cách khắc phục'),
    'Chọn lại mạng Wi-Fi cho máy in.',
  );
  await tester.enterText(
    find.widgetWithText(TextFormField, 'Kết quả kiểm tra'),
    'In được trang thử, chữ rõ nét.',
  );
}

Future<void> pickPhoto(WidgetTester tester) async {
  final button = find.widgetWithIcon(OutlinedButton, Icons.add_a_photo);
  await tester.ensureVisible(button);
  await tester.tap(button);
  await tester.pumpAndSettle();
}

Future<void> send(WidgetTester tester) async {
  await tester.tap(find.widgetWithText(FilledButton, 'Gửi'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'completion requires repair steps, verification and evidence without closing the form',
    (tester) async {
      final api = await openTicket(tester);
      await openCompletion(tester);
      expect(
        find.widgetWithText(TextFormField, 'Cách khắc phục'),
        findsOneWidget,
      );
      expect(
        find.widgetWithText(TextFormField, 'Kết quả kiểm tra'),
        findsOneWidget,
      );
      await send(tester);
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(api.sent, isNull);
      expect(
        find.text('Mô tả cách khắc phục bằng ít nhất 6 ký tự.'),
        findsOneWidget,
      );
      expect(
        find.text('Ghi kết quả kiểm tra bằng ít nhất 5 ký tự.'),
        findsOneWidget,
      );
      await enterRepair(tester);
      await send(tester);
      expect(api.sent, isNull);
      expect(find.text('Thêm ít nhất một ảnh sau sửa chữa.'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'completion sends separate knowledge fields, an explicit matching device and photo, with note optional',
    (tester) async {
      final api = await openTicket(tester);
      await openCompletion(tester);
      expect(api.catalogQuery?['room_id'].toString(), '7');
      await enterRepair(tester);
      final picker = find.byType(HelpdeskSelectField<String>);
      await tester.ensureVisible(picker);
      await tester.tap(picker);
      await tester.pumpAndSettle();
      expect(find.text('Máy chiếu'), findsNothing);
      await tester.tap(find.text('Máy in 02').last);
      await tester.pumpAndSettle();
      await pickPhoto(tester);
      await send(tester);
      expect(api.sent?['status'], 'resolved');
      expect(api.sent?['knowledge_steps'], 'Chọn lại mạng Wi-Fi cho máy in.');
      expect(api.sent?['knowledge_check'], 'In được trang thử, chữ rõ nét.');
      expect(api.sent?['equipment_id'], '5');
      expect(api.sent?['note'], isNull);
      expect(api.photos.single.path, '/fake/repair.png');
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('completion never guesses one of several devices', (
    tester,
  ) async {
    final api = await openTicket(tester);
    await openCompletion(tester);
    await enterRepair(tester);
    await pickPhoto(tester);
    await send(tester);
    expect(api.sent?['status'], 'resolved');
    expect(api.sent?.containsKey('equipment_id'), isFalse);
  });

  testWidgets(
    'catalog outage still allows a repair report without a device guess',
    (tester) async {
      final api = await openTicket(tester, unavailable: true);
      await openCompletion(tester);
      await enterRepair(tester);
      await pickPhoto(tester);
      await send(tester);
      expect(api.sent?['status'], 'resolved');
      expect(api.sent?.containsKey('equipment_id'), isFalse);
    },
  );

  testWidgets('ordinary progress still sends only its required note', (
    tester,
  ) async {
    final api = await openTicket(tester, status: 'assigned');
    final button = find.text('Bắt đầu xử lý');
    await tester.ensureVisible(button);
    await tester.tap(button);
    await tester.pumpAndSettle();
    await send(tester);
    expect(api.sent, isNull);
    expect(find.byType(AlertDialog), findsOneWidget);
    await tester.enterText(
      find.widgetWithText(TextFormField, 'Ghi chú xử lý'),
      'Đang kiểm tra kết nối máy in.',
    );
    await send(tester);
    expect(api.sent, {
      'status': 'in_progress',
      'note': 'Đang kiểm tra kết nối máy in.',
    });
    expect(api.catalogQuery, isNull);
    expect(api.photos, isEmpty);
  });

  testWidgets('staff cannot submit repairs for another assignee', (
    tester,
  ) async {
    await openTicket(tester, userId: 99);
    expect(find.text('Gửi kết quả và ảnh sửa chữa'), findsNothing);
  });

  testWidgets('staff without update permission has no repair action', (
    tester,
  ) async {
    await openTicket(tester, permissions: []);
    expect(find.text('Gửi kết quả và ảnh sửa chữa'), findsNothing);
  });
}
