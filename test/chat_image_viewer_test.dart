import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:apphelpdesk/widgets/chat_image_viewer.dart';

void main() {
  testWidgets('viewer follows light and dark app themes', (tester) async {
    for (final brightness in Brightness.values) {
      final theme = ThemeData(
        brightness: brightness,
        scaffoldBackgroundColor: brightness == Brightness.light
            ? const Color(0xFFF4F8FB)
            : const Color(0xFF10233F),
      );
      await tester.pumpWidget(
        MaterialApp(
          theme: theme,
          home: const ChatImageViewer(
            urls: ['http://localhost/one.jpg'],
            headers: {},
            initialIndex: 0,
          ),
        ),
      );
      await tester.pumpAndSettle();
      final scaffold = tester.widget<Scaffold>(find.byType(Scaffold));
      final context = tester.element(find.byType(Scaffold));
      expect(
        scaffold.backgroundColor ?? Theme.of(context).scaffoldBackgroundColor,
        theme.scaffoldBackgroundColor,
      );
      final title = tester.widget<Text>(find.text('Ảnh 1 / 1'));
      expect(title.style?.color, Theme.of(context).colorScheme.onSurface);
      expect(find.byTooltip('Phóng to'), findsNothing);
    }
  });

  testWidgets(
    'opens the selected photo with authentication, switches and closes',
    (tester) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Builder(
            builder: (context) => Scaffold(
              body: TextButton(
                onPressed: () => Navigator.push<void>(
                  context,
                  MaterialPageRoute(
                    builder: (_) => const ChatImageViewer(
                      urls: [
                        'http://localhost/one.jpg',
                        'http://localhost/two.jpg',
                      ],
                      headers: {'Authorization': 'Bearer test-only'},
                      initialIndex: 1,
                    ),
                  ),
                ),
                child: const Text('Mở ảnh'),
              ),
            ),
          ),
        ),
      );
      await tester.tap(find.text('Mở ảnh'));
      await tester.pumpAndSettle();
      expect(find.text('Ảnh 2 / 2'), findsOneWidget);
      final image = tester.widgetList<Image>(find.byType(Image)).first;
      expect(
        (image.image as NetworkImage).headers?['Authorization'],
        'Bearer test-only',
      );
      await tester.tap(find.byTooltip('Ảnh trước'));
      await tester.pumpAndSettle();
      expect(find.text('Ảnh 1 / 2'), findsOneWidget);
      await tester.tap(find.byTooltip('Đóng ảnh'));
      await tester.pumpAndSettle();
      expect(find.text('Mở ảnh'), findsOneWidget);
    },
  );

  testWidgets(
    'zoom resets on next image and failed images keep navigation available',
    (tester) async {
      await tester.pumpWidget(
        const MaterialApp(
          home: ChatImageViewer(
            urls: ['http://localhost/one.jpg', 'http://localhost/two.jpg'],
            headers: {},
            initialIndex: 0,
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.byTooltip('Phóng to'), findsNothing);
      expect(find.byTooltip('Thu nhỏ'), findsNothing);
      expect(find.byTooltip('Vừa màn hình'), findsNothing);
      await tester.tap(find.byType(InteractiveViewer).first);
      await tester.pump(const Duration(milliseconds: 80));
      await tester.tap(find.byType(InteractiveViewer).first);
      await tester.pump();
      var viewer = tester
          .widgetList<InteractiveViewer>(find.byType(InteractiveViewer))
          .first;
      expect(viewer.transformationController!.value.getMaxScaleOnAxis(), 2);
      await tester.tap(find.byTooltip('Ảnh tiếp theo'));
      await tester.pumpAndSettle();
      expect(find.text('Ảnh 2 / 2'), findsOneWidget);
      viewer = tester
          .widgetList<InteractiveViewer>(find.byType(InteractiveViewer))
          .last;
      expect(viewer.transformationController!.value.getMaxScaleOnAxis(), 1);
      expect(find.textContaining('Không tải được ảnh'), findsWidgets);
    },
  );
}
