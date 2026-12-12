import 'package:apphelpdesk/widgets/helpdesk_select_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final brightness in Brightness.values) {
    testWidgets('select menu stays away from the screen edge in $brightness', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final changes = <String?>[];
      await tester.pumpWidget(
        MaterialApp(
          theme: ThemeData(brightness: brightness),
          home: Scaffold(
            body: Align(
              alignment: Alignment.topCenter,
              child: HelpdeskSelectField<String>(
                onChanged: changes.add,
                decoration: const InputDecoration(labelText: 'Danh mục'),
                items: const [
                  DropdownMenuItem(child: Text('Tất cả danh mục')),
                  DropdownMenuItem(value: '1', child: Text('Máy chiếu')),
                  DropdownMenuItem(value: '2', child: Text('Máy lạnh')),
                ],
              ),
            ),
          ),
        ),
      );

      final field = find.byType(HelpdeskSelectField<String>);
      await tester.tap(field);
      await tester.pumpAndSettle();
      final option = find.text('Máy chiếu');
      final popup = find
          .ancestor(of: option, matching: find.byType(Material))
          .first;
      final bounds = tester.getRect(popup);
      expect(bounds.left, greaterThanOrEqualTo(12));
      expect(bounds.right, lessThanOrEqualTo(308));
      expect(bounds.top, greaterThan(tester.getRect(field).bottom));
      expect(find.byIcon(Icons.check_rounded), findsOneWidget);

      await tester.tap(option);
      await tester.pumpAndSettle();
      expect(changes, ['1']);
      expect(find.text('Máy chiếu'), findsOneWidget);

      await tester.tap(field);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Tất cả danh mục'));
      await tester.pumpAndSettle();
      expect(changes, ['1', null]);

      await tester.tap(field);
      await tester.pumpAndSettle();
      await tester.tapAt(const Offset(160, 580));
      await tester.pumpAndSettle();
      expect(changes, ['1', null]);
    });
  }
}
