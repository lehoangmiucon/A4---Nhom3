import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeApi extends ApiClient {
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async =>
      {'data': []};
}

void main() {
  testWidgets('standalone ticket list has a themed background and back button',
      (tester) async {
    AppScope.current = AppState(_FakeApi());
    for (final brightness in Brightness.values) {
      final background = brightness == Brightness.light
          ? const Color(0xFFF4F8FB)
          : const Color(0xFF10233F);
      await tester.pumpWidget(MaterialApp(
        theme: ThemeData(brightness: brightness, scaffoldBackgroundColor: background),
        home: Builder(builder: (context) => Scaffold(
          body: TextButton(
            onPressed: () => Navigator.push(context, MaterialPageRoute<void>(
              builder: (_) => const TicketListPage(mode: TicketMode.admin, standalone: true),
            )),
            child: const Text('Mở'),
          ),
        )),
      ));
      await tester.tap(find.text('Mở'));
      await tester.pumpAndSettle();
      expect(find.text('Chọn phiếu để phân công'), findsOneWidget);
      final scaffold = tester.widget<Scaffold>(find.descendant(
        of: find.byType(TicketListPage), matching: find.byType(Scaffold),
      ).first);
      expect(scaffold.backgroundColor, background);
      expect(find.byType(BackButton), findsOneWidget);
      await tester.tap(find.byType(BackButton));
      await tester.pumpAndSettle();
      expect(find.text('Mở'), findsOneWidget);
    }
  });
}
