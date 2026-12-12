import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:apphelpdesk/widgets/helpdesk_select_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ReportedTicketsApi extends ApiClient {
  Map<String, dynamic>? lastFilters;

  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/categories') {
      return {
        'data': [
          {'id': 1, 'name': 'Bàn ghế'},
          {'id': 2, 'name': 'Máy chiếu'},
        ],
      };
    }
    if (path == '/customer/tickets') lastFilters = query;
    return {'data': []};
  }
}

void main() {
  for (final width in [320.0, 412.0]) {
    testWidgets('my ticket filters reflow and keep their values at $width', (
      tester,
    ) async {
      tester.view.physicalSize = Size(width, 720);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      final api = _ReportedTicketsApi();
      final state = AppState(api)..user = {'role': 'student'};
      AppScope.current = state;
      addTearDown(() {
        AppScope.current = null;
        state.dispose();
      });
      await tester.pumpWidget(
        const MaterialApp(home: TicketListPage(mode: TicketMode.reported)),
      );
      await tester.pumpAndSettle();

      final fields = find.byType(HelpdeskSelectField<String>);
      final category = fields.at(0);
      final status = fields.at(1);
      final categoryRect = tester.getRect(category);
      final statusRect = tester.getRect(status);
      expect(categoryRect.left, 16);
      expect(statusRect.right, width - 16);
      if (width == 320) {
        expect(statusRect.top, greaterThan(categoryRect.bottom));
      } else {
        expect(statusRect.top, categoryRect.top);
        expect(statusRect.left - categoryRect.right, 10);
      }

      await tester.tap(category);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Máy chiếu'));
      await tester.pumpAndSettle();
      await tester.tap(status);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Đang xử lý'));
      await tester.pumpAndSettle();
      expect(api.lastFilters, containsPair('category_id', '2'));
      expect(api.lastFilters, containsPair('status', 'in_progress'));
      expect(tester.takeException(), isNull);
    });
  }
}
