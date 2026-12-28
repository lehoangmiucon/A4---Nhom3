import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:apphelpdesk/widgets/helpdesk_select_field.dart';
import 'package:apphelpdesk/widgets/assistant_resolution_dialog.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class SessionApi extends ApiClient {
  final writes = <Map<String, dynamic>>[];
  Map<String, dynamic>? lastQuery;
  String label = 'Cơ sở 1 · Dãy A · Phòng A101';
  bool candidate = true, stale = false, denyClose = false;
  String status = 'ACTIVE';
  int confirms = 0;
  Map<String, dynamic> get answer => {
    'id': 10,
    'sender_type': 'assistant',
    'body': 'Chọn lại mạng Wi-Fi cho máy in.\nIn trang thử để kiểm tra.',
    'metadata': {
      'knowledge': {
        'room_id': 7,
        'lines': [0, 1],
        'devices': [
          {'id': 4, 'name': 'Máy in 01'},
        ],
      },
    },
  };
  Map<String, dynamic> get location => {
    'location_label': candidate ? null : label,
    'confirm_room': candidate ? {'code': 'A101', 'label': label} : null,
  };

  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/chat/assistant/draft') {
      return {
        'ai_title': 'Máy in không in được',
        'ai_description': 'Đã thử chọn lại Wi-Fi nhưng máy in vẫn không in.',
        'voice_room_id': 7,
        'room_code': 'A101',
        'ai_category_id': 3,
      };
    }
    if (path == '/buildings') {
      return {
        'data': [
          {
            'id': 1,
            'campus_id': 1,
            'campus': {'id': 1, 'name': 'Cơ sở 1'},
            'code': 'A',
            'name': 'Dãy A',
            'rooms': [
              {'id': 7, 'code': 'A101', 'name': 'A101', 'floor': 1},
            ],
          },
        ],
      };
    }
    if (path == '/categories') {
      return {
        'data': [
          {'id': 3, 'name': 'Máy in'},
        ],
      };
    }
    if (path.endsWith('/messages')) {
      lastQuery = query;
      return {
        'data': query?['after_id'] != null ? [] : [answer],
        'session': {'status': status},
        ...location,
      };
    }
    throw StateError('Unexpected GET $path');
  }

  @override
  Future<dynamic> post(
    String path, {
    Map<String, dynamic>? body,
    Duration? timeout,
  }) async {
    writes.add({'path': path, ...?body});
    if (path.endsWith('/close')) {
      if (denyClose) {
        throw ApiException('Không được đóng phiên', statusCode: 403);
      }
      status = body!['status'] as String;
      return {'status': status};
    }
    if (body?['confirm_label'] != null) {
      confirms++;
      if (stale && confirms == 1) {
        label = 'Cơ sở 2 · Dãy B · Phòng A101';
        throw ApiException('Vị trí đã thay đổi', statusCode: 409);
      }
      candidate = false;
    }
    return {
      'data': {
        'id': 11 + writes.length,
        'sender_type': 'user',
        'body': body?['body'],
      },
      ...location,
    };
  }
}

Future<SessionApi> open(
  WidgetTester tester, {
  bool stale = false,
  bool denyClose = false,
  String type = 'assistant',
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final api = SessionApi()
    ..stale = stale
    ..denyClose = denyClose;
  AppScope.current = AppState(api)..user = {'id': 8, 'role': 'student'};
  addTearDown(() => AppScope.current = null);
  await tester.pumpWidget(
    MaterialApp(
      home: ChatConversationPage(
        conversation: {
          'id': 3,
          'type': type,
          'title': 'Trợ lý Helpdesk',
          'status': 'ACTIVE',
        },
      ),
    ),
  );
  await tester.pumpAndSettle();
  addTearDown(() async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump();
  });
  return api;
}

Future<void> tap(WidgetTester tester, String text) async {
  final target = find.text(text).last;
  await tester.ensureVisible(target);
  await tester.tap(target);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'room confirmation sends the server label and retry UUID while preserving an unsent draft',
    (tester) async {
      final api = await open(tester);
      expect(api.lastQuery?['include_location'], 1);
      await tester.enterText(find.byType(TextField), 'Thông tin tôi chưa gửi');
      await tap(tester, 'Xác nhận · ${api.label}');
      expect(api.writes.single['body'], 'Xác nhận phòng A101.');
      expect(api.writes.single['confirm_label'], api.label);
      expect(
        api.writes.single['client_id'],
        matches(RegExp(r'^[a-f0-9-]{36}$')),
      );
      expect(find.text('Thông tin tôi chưa gửi'), findsOneWidget);
      expect(find.text('Xác nhận · ${api.label}'), findsNothing);
    },
  );

  testWidgets(
    'stale confirmation refreshes candidate and uses a new UUID for a changed campus label',
    (tester) async {
      final api = await open(tester, stale: true);
      await tap(tester, 'Xác nhận · ${api.label}');
      expect(find.text('Xác nhận · ${api.label}'), findsOneWidget);
      final first = api.writes.first['client_id'];
      await tap(tester, 'Xác nhận · ${api.label}');
      expect(api.writes.last['confirm_label'], api.label);
      expect(api.writes.last['client_id'], isNot(first));
    },
  );

  testWidgets(
    'resolving records only an explicitly selected last answer step and device',
    (tester) async {
      final api = await open(tester);
      await tap(tester, 'Đã giải quyết');
      expect(find.text('Bước nào đã giúp bạn khắc phục?'), findsOneWidget);
      expect(api.writes, isEmpty);
      final picker = find.byType(HelpdeskSelectField<String>);
      await tester.tap(picker);
      await tester.pumpAndSettle();
      await tap(tester, 'Máy in 01 · #4');
      await tap(tester, 'Chọn lại mạng Wi-Fi cho máy in.');
      await tap(tester, 'Xác nhận bước đã giúp tôi');
      expect(api.writes.single, {
        'path': '/chat/conversations/3/close',
        'status': 'RESOLVED',
        'knowledge_message': 10,
        'knowledge_line': 0,
        'knowledge_device': '4',
      });
      expect(find.text('Phiên đã đóng · Chỉ xem lại'), findsOneWidget);
      expect(find.byType(TextField), findsNothing);
    },
  );

  testWidgets(
    'user can explicitly close without contributing a knowledge step',
    (tester) async {
      final api = await open(tester);
      await tap(tester, 'Đã giải quyết');
      await tap(tester, 'Chỉ đóng phiên');
      expect(api.writes.single, {
        'path': '/chat/conversations/3/close',
        'status': 'RESOLVED',
      });
    },
  );

  testWidgets(
    'cancel requires confirmation and a rejected close keeps chat usable',
    (tester) async {
      final api = await open(tester, denyClose: true);
      await tap(tester, 'Hủy phiên');
      await tap(tester, 'Quay lại');
      expect(api.writes, isEmpty);
      await tap(tester, 'Hủy phiên');
      await tap(tester, 'Xác nhận hủy');
      expect(api.writes.single['status'], 'CANCELLED');
      expect(find.byType(TextField), findsOneWidget);
      expect(find.text('Phiên đã đóng · Chỉ xem lại'), findsNothing);
    },
  );

  testWidgets('report action opens a server draft without creating a ticket', (
    tester,
  ) async {
    final api = await open(tester);
    await tap(tester, 'Báo sự cố');
    expect(find.byType(TicketCreatePage), findsOneWidget);
    expect(api.writes, isEmpty);
  });

  testWidgets('direct conversations have no AI session controls', (
    tester,
  ) async {
    await open(tester, type: 'direct');
    expect(find.text('Đã giải quyết'), findsNothing);
    expect(find.text('Hủy phiên'), findsNothing);
  });

  testWidgets(
    'successful cancellation closes the session and disables composition',
    (tester) async {
      final api = await open(tester);
      await tap(tester, 'Hủy phiên');
      await tap(tester, 'Xác nhận hủy');
      expect(api.writes.single, {
        'path': '/chat/conversations/3/close',
        'status': 'CANCELLED',
      });
      expect(find.text('Phiên đã đóng · Chỉ xem lại'), findsOneWidget);
      expect(find.byType(TextField), findsNothing);
    },
  );

  testWidgets(
    'next-step action preserves an unsent message and sends only its explicit follow-up',
    (tester) async {
      final api = await open(tester);
      await tester.enterText(find.byType(TextField), 'Thông tin đang soạn');
      await tap(tester, 'Bước tiếp theo');
      expect(
        api.writes.single['body'],
        'Vẫn gặp sự cố. Hãy hướng dẫn bước tiếp theo.',
      );
      expect(find.text('Thông tin đang soạn'), findsOneWidget);
    },
  );

  testWidgets(
    'a room without registered devices can contribute an explicitly chosen category',
    (tester) async {
      Map<String, dynamic>? result;
      await tester.pumpWidget(
        MaterialApp(
          home: Builder(
            builder: (context) => Scaffold(
              body: TextButton(
                onPressed: () async {
                  result = await showDialog<Map<String, dynamic>>(
                    context: context,
                    builder: (_) => const AssistantResolutionDialog(
                      message: {
                        'id': 10,
                        'body': 'Chọn lại mạng Wi-Fi cho máy in.',
                        'metadata': {
                          'knowledge': {
                            'lines': [0],
                            'devices': [],
                            'categories': [
                              {'id': 3, 'name': 'Máy in'},
                            ],
                          },
                        },
                      },
                    ),
                  );
                },
                child: const Text('Giải quyết'),
              ),
            ),
          ),
        ),
      );
      await tap(tester, 'Giải quyết');
      await tap(tester, 'Xác nhận bước đã giúp tôi');
      expect(result, isNull);
      expect(find.text('Chọn thiết bị và bước đã giúp bạn.'), findsOneWidget);
      await tester.tap(find.byType(HelpdeskSelectField<String>));
      await tester.pumpAndSettle();
      await tap(tester, 'Máy in');
      await tap(tester, 'Chọn lại mạng Wi-Fi cho máy in.');
      await tap(tester, 'Xác nhận bước đã giúp tôi');
      expect(result, {
        'knowledge_message': 10,
        'knowledge_line': 0,
        'knowledge_category': '3',
      });
    },
  );
}
