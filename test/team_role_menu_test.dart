import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:apphelpdesk/widgets/helpdesk_select_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeApi extends ApiClient {
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async =>
      {'data': []};
}

void main() {
  testWidgets('team role menu aligns with the form fields on a phone', (tester) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    AppScope.current = AppState(_FakeApi())
      ..user = {'role': 'admin'}
      ..managementPermissions = ['team.view', 'staff.add', 'manager.edit'];
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: AdminManagePage())));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(FloatingActionButton));
    await tester.pumpAndSettle();

    final field = find.byType(HelpdeskSelectField<String>);
    final textField = find.byType(TextField).last;
    final inputRect = tester.getRect(textField);
    final fieldRect = tester.getRect(field);
    expect(fieldRect.left, closeTo(inputRect.left, 1));
    expect(fieldRect.right, closeTo(inputRect.right, 1));
    await tester.ensureVisible(field);
    await tester.tap(field);
    await tester.pumpAndSettle();
    final menu = find.ancestor(
      of: find.text('Quản trị viên').last,
      matching: find.byType(Material),
    ).first;
    final menuRect = tester.getRect(menu);
    expect(menuRect.left, closeTo(fieldRect.left, 1));
    expect(menuRect.right, closeTo(fieldRect.right, 1));
    await tester.tap(find.text('Quản trị viên').last);
    await tester.pumpAndSettle();
    expect(find.text('Quản trị viên'), findsOneWidget);
  });
}
