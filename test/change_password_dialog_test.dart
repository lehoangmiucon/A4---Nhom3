import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _PasswordApi extends ApiClient {
  Map<String, dynamic>? submitted;

  @override
  Future<dynamic> post(
    String path, {
    Map<String, dynamic>? body,
    Duration? timeout,
  }) async {
    expect(path, '/account/password');
    submitted = body;
    return {};
  }
}

void main() {
  testWidgets(
    'password fields have spacing and remain usable with the keyboard',
    (tester) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetViewInsets);

      final api = _PasswordApi();
      final state = AppState(api)
        ..user = {'role': 'student', 'name': 'Sinh viên'};
      addTearDown(state.dispose);
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(body: ProfilePage(state: state)),
        ),
      );
      final open = find.widgetWithText(ListTile, 'Đổi mật khẩu');
      await tester.ensureVisible(open);
      await tester.tap(open);
      await tester.pumpAndSettle();

      final dialog = find.byType(AlertDialog);
      final fields = find.descendant(
        of: dialog,
        matching: find.byType(TextField),
      );
      final submit = find.descendant(
        of: dialog,
        matching: find.byType(FilledButton),
      );
      expect(fields, findsNWidgets(3));
      for (var i = 0; i < 2; i++) {
        final gap =
            tester.getTopLeft(fields.at(i + 1)).dy -
            tester.getBottomLeft(fields.at(i)).dy;
        expect(gap, greaterThanOrEqualTo(12));
      }
      expect(
        tester.getTopLeft(submit).dy - tester.getBottomLeft(fields.last).dy,
        greaterThanOrEqualTo(16),
      );

      tester.view.viewInsets = const FakeViewPadding(bottom: 290);
      await tester.pumpAndSettle();
      for (final (i, value) in [
        'current-test',
        'next-test',
        'next-test',
      ].indexed) {
        await tester.ensureVisible(fields.at(i));
        await tester.enterText(fields.at(i), value);
      }
      expect(submit.hitTestable(), findsOneWidget);
      await tester.tap(submit);
      await tester.pumpAndSettle();
      expect(api.submitted, {
        'current_password': 'current-test',
        'password': 'next-test',
        'password_confirmation': 'next-test',
      });
      expect(tester.takeException(), isNull);
    },
  );
}
