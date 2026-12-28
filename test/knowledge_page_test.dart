import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/widgets/knowledge_page.dart';

class KnowledgeApi extends ApiClient {
  final writes = <Map<String, dynamic>>[];
  bool withdrawn = false;
  bool emptyRoom = false;
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/knowledge/draft') {
      return {
        'data': {
          'room_id': 7,
          'equipment_id': 5,
          'category_id': 3,
          'description': 'Select Source was tried',
          'title': 'No picture',
        },
      };
    }
    if (withdrawn) throw ApiException('Guide withdrawn', statusCode: 404);
    return {
      'data': {
        'campuses': [
          {'id': 1, 'name': 'Campus'},
        ],
        'campus_id': 1,
        'rooms': [
          {'id': 7, 'code': 'H101', 'building_name': 'H'},
        ],
        'room_id': 7,
        'devices': emptyRoom
            ? []
            : [
                {'id': 5, 'name': 'Projector'},
              ],
        'equipment_id': emptyRoom ? null : 5,
        'guides': emptyRoom
            ? []
            : [
                {
                  'id': 2,
                  'title': 'No picture',
                  'equipment_id': 5,
                  'equipment_name': 'Projector',
                },
              ],
        if (query?['guide'] != null)
          'guide': {
            'id': 2,
            'title': 'No picture',
            'conditions': 'Power on',
            'verification': 'Picture visible',
            'steps': ['Select Source', 'Select HDMI'],
          },
      },
    };
  }

  @override
  Future<dynamic> post(
    String path, {
    Map<String, dynamic>? body,
    Duration? timeout,
  }) async {
    writes.add(body!);
    return {
      'data': {
        'id': 9,
        'tried': body['step'] ?? 0,
        'result': body['result'] == 'next'
            ? 'ongoing'
            : body['result'] ?? 'ongoing',
        'snapshot': {
          'title': 'No picture',
          'steps': ['Select Source', 'Select HDMI'],
          'verification': 'Picture visible',
        },
      },
    };
  }
}

void main() {
  testWidgets('a room without equipment can still open a report draft', (
    tester,
  ) async {
    final api = KnowledgeApi()..emptyRoom = true;
    Map<String, dynamic>? draft;
    await tester.pumpWidget(
      MaterialApp(
        home: KnowledgePage(
          api: api,
          onReport: (value) async {
            draft = value;
          },
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Báo sự cố tại phòng'));
    await tester.tap(find.text('Báo sự cố tại phòng'));
    await tester.pumpAndSettle();
    expect(draft?['room_id'], '7');
    expect(draft?.containsKey('equipment_id'), isFalse);
  });

  testWidgets(
    'guide confirms conditions, records steps and hands off the server draft',
    (tester) async {
      final api = KnowledgeApi();
      Map<String, dynamic>? draft;
      await tester.pumpWidget(
        MaterialApp(
          home: KnowledgePage(
            api: api,
            onReport: (value) async {
              draft = value;
            },
          ),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('No picture'));
      await tester.pumpAndSettle();
      expect(find.text('Power on'), findsOneWidget);
      await tester.ensureVisible(find.byType(CheckboxListTile));
      await tester.tap(find.byType(CheckboxListTile));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.text('Bắt đầu hướng dẫn'));
      await tester.tap(find.text('Bắt đầu hướng dẫn'));
      await tester.pumpAndSettle();
      expect(find.text('Select Source'), findsOneWidget);
      expect(find.text('Select HDMI'), findsNothing);
      await tester.ensureVisible(find.text('Đã thử, bước tiếp'));
      await tester.tap(find.text('Đã thử, bước tiếp'));
      await tester.pumpAndSettle();
      expect(api.writes.last['step'], 1);
      expect(find.text('Select HDMI'), findsOneWidget);
      await tester.ensureVisible(find.text('Đã thử, vẫn còn lỗi'));
      await tester.tap(find.text('Đã thử, vẫn còn lỗi'));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.text('Tạo phiếu hỗ trợ'));
      await tester.tap(find.text('Tạo phiếu hỗ trợ'));
      await tester.pumpAndSettle();
      expect(draft?['equipment_id'], 5);
      expect(draft?['room_id'], 7);
      expect(draft?['description'], contains('was tried'));
    },
  );

  testWidgets('withdrawn guide shows failure and never shows a start action', (
    tester,
  ) async {
    final api = KnowledgeApi();
    await tester.pumpWidget(
      MaterialApp(
        home: KnowledgePage(api: api, onReport: (_) async {}),
      ),
    );
    await tester.pumpAndSettle();
    api.withdrawn = true;
    await tester.tap(find.text('No picture'));
    await tester.pumpAndSettle();
    expect(find.text('Guide withdrawn'), findsOneWidget);
    expect(find.text('Bắt đầu hướng dẫn'), findsNothing);
  });
}
