import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ActivityApi extends ApiClient {
  final requests = <Map<String, dynamic>>[];

  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    expect(path, '/admin/activity-logs');
    final filters = query ?? {};
    requests.add({...filters});
    final page = filters['page'];
    return {
      'data': [
        {
          'description': page == 2 ? 'Bản ghi trang hai' : 'Bản ghi trang đầu',
          'local_time': '10/12/2026 08:00:00',
          'action': 'ticket.assigned',
          'action_label': 'Phân công phiếu sự cố',
        },
      ],
      'next_page_url': page == 1 ? '/admin/activity-logs?page=2' : null,
      if (filters['include_filters'] == 1)
        'filter_options': {
          'actors': [
            {'id': 7, 'name': 'Nhân viên An', 'email': 'an@example.test'},
          ],
          'actions': [
            {'code': 'ticket.assigned', 'label': 'Phân công phiếu sự cố'},
          ],
        },
    };
  }
}

void main() {
  testWidgets(
    'activity log keeps selected filters across pages and clears them',
    (tester) async {
      tester.view.physicalSize = const Size(360, 820);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      final api = _ActivityApi();
      final app = AppState(api);
      AppScope.current = app;
      addTearDown(() {
        AppScope.current = null;
        app.dispose();
      });
      await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: AdminActivityLogPage())),
      );
      await tester.pumpAndSettle();
      expect(find.textContaining('10/12/2026 08:00:00'), findsOneWidget);
      expect(find.textContaining('Phân công phiếu sự cố'), findsOneWidget);
      expect(find.textContaining('ticket.assigned'), findsNothing);

      await tester.tap(find.text('Tất cả người thực hiện'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Nhân viên An · an@example.test').last);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Tất cả thao tác'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Phân công phiếu sự cố').last);
      await tester.pumpAndSettle();

      await tester.tap(find.text('Lọc nhật ký'));
      await tester.pumpAndSettle();
      expect(api.requests.last, containsPair('user_id', '7'));
      expect(api.requests.last, containsPair('action_code', 'ticket.assigned'));

      await tester.ensureVisible(find.text('Xem thêm thao tác'));
      await tester.tap(find.text('Xem thêm thao tác'));
      await tester.pumpAndSettle();
      expect(api.requests.last, {
        'page': 2,
        'user_id': '7',
        'action_code': 'ticket.assigned',
      });
      expect(find.text('Bản ghi trang hai'), findsOneWidget);

      await tester.ensureVisible(find.text('Xóa lọc'));
      await tester.tap(find.text('Xóa lọc'));
      await tester.pumpAndSettle();
      expect(api.requests.last, {'page': 1, 'include_filters': 1});
      expect(find.text('Tất cả người thực hiện'), findsOneWidget);
      expect(find.text('Tất cả thao tác'), findsOneWidget);
    },
  );
}
