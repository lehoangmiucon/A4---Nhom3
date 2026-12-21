import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _DueRoomsApi extends ApiClient {
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/admin/maintenance/options') {
      return {
        'data': {
          'rooms': [
            for (var number = 1; number <= 295; number++)
              {
                'label': 'Cơ sở 1 · Phòng A.${number.toString().padLeft(3, '0')}',
                'maintenance_due': true,
                'days_since_maintenance': number == 2 ? null : 365,
                'days_overdue': number == 1 ? 5 : 0,
                'maintenance_interval_days': 365,
              },
          ],
        },
      };
    }
    return {'data': []};
  }
}

void main() {
  testWidgets('large due-room alert stays compact and opens a searchable list', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final state = AppState(_DueRoomsApi())
      ..user = {'role': 'admin'}
      ..managementPermissions = ['maintenance.create'];
    AppScope.current = state;
    addTearDown(() {
      AppScope.current = null;
      state.dispose();
    });

    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(body: SchedulePage(isAdmin: true)),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('295 phòng đến hạn hoặc cần bảo trì'), findsOneWidget);
    expect(find.text('Cơ sở 1 · Phòng A.001'), findsNothing);

    await tester.tap(find.text('295 phòng đến hạn hoặc cần bảo trì'));
    await tester.pumpAndSettle();
    expect(find.text('Phòng cần bảo trì'), findsOneWidget);
    expect(find.text('Cơ sở 1 · Phòng A.001'), findsOneWidget);

    await tester.enterText(find.byType(TextField).first, 'A.295');
    await tester.pumpAndSettle();
    expect(find.text('1 / 295 phòng'), findsOneWidget);
    expect(find.text('Cơ sở 1 · Phòng A.295'), findsOneWidget);

    await tester.tap(find.widgetWithText(ChoiceChip, 'Quá hạn'));
    await tester.pumpAndSettle();
    expect(find.text('Không tìm thấy phòng phù hợp.'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
