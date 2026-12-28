import 'dart:async';
import 'dart:io';

import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'assistant_session_actions_test.dart' as fixture;

class PendingApi extends fixture.SessionApi {
  final pending = Completer<dynamic>();
  @override
  Future<dynamic> post(
    String path, {
    Map<String, dynamic>? body,
    Duration? timeout,
  }) => pending.future;
}

Future<void> showChat(
  WidgetTester tester,
  ApiClient api, {
  Size size = const Size(390, 844),
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.view.resetViewInsets);
  AppScope.current = AppState(api)..user = {'id': 8, 'role': 'student'};
  addTearDown(() => AppScope.current = null);
  await tester.pumpWidget(
    const MaterialApp(
      home: ChatConversationPage(
        conversation: {
          'id': 3,
          'type': 'assistant',
          'status': 'ACTIVE',
          'title': 'Trợ lý Helpdesk',
        },
      ),
    ),
  );
  await tester.pumpAndSettle();
  addTearDown(() async {
    await tester.pumpWidget(const SizedBox.shrink());
    await tester.pump();
  });
}

void main() {
  testWidgets(
    'a failed request after leaving chat does not touch a disposed controller',
    (tester) async {
      final api = PendingApi();
      await showChat(tester, api);
      await tester.enterText(find.byType(TextField), 'Máy in không hoạt động');
      await tester.tap(find.byIcon(Icons.send_rounded));
      await tester.pump();
      await tester.pumpWidget(const SizedBox.shrink());
      api.pending.completeError(ApiException('Mất mạng', statusCode: 503));
      await tester.pump();
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'assistant actions stay usable on a landscape phone with keyboard open',
    (tester) async {
      final api = fixture.SessionApi();
      await showChat(tester, api, size: const Size(640, 360));
      tester.view.viewInsets = const FakeViewPadding(bottom: 180);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tester.tap(find.byTooltip('Thao tác trợ lý'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Bước tiếp theo').last);
      await tester.pumpAndSettle();
      expect(
        api.writes.single['body'],
        'Vẫn gặp sự cố. Hãy hướng dẫn bước tiếp theo.',
      );
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'landscape image and multiline draft fit above keyboard and remain removable',
    (tester) async {
      final api = fixture.SessionApi();
      await showChat(tester, api);
      final path = File('android/app/src/main/res/mipmap-mdpi/ic_launcher.png')
          .absolute
          .path;
      final messenger =
          TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger;
      const legacy = MethodChannel('plugins.flutter.io/image_picker');
      const pigeon =
          'dev.flutter.pigeon.image_picker_android.ImagePickerApi.pickImages';
      messenger.setMockMethodCallHandler(legacy, (_) async => path);
      messenger.setMockMessageHandler(
        pigeon,
        (_) async => const StandardMessageCodec().encodeMessage([
          [path],
        ]),
      );
      addTearDown(() {
        messenger.setMockMethodCallHandler(legacy, null);
        messenger.setMockMessageHandler(pigeon, null);
      });
      await tester.runAsync(() async {
        await tester.tap(find.byTooltip('Đính kèm ảnh'));
        await Future<void>.delayed(const Duration(milliseconds: 80));
      });
      await tester.pumpAndSettle();
      expect(find.byTooltip('Bỏ ảnh đã chọn'), findsOneWidget);
      await tester.enterText(
        find.byType(TextField),
        'Dòng một\nDòng hai\nDòng ba\nDòng bốn\nDòng năm',
      );
      tester.view.physicalSize = const Size(640, 360);
      tester.view.viewInsets = const FakeViewPadding(bottom: 180);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.byTooltip('Đính kèm ảnh (1 ảnh đã chọn)'), findsOneWidget);
      await tester.tap(find.byTooltip('Thao tác trợ lý'));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Bỏ ảnh đã chọn').last);
      await tester.pumpAndSettle();
      expect(find.byTooltip('Đính kèm ảnh (1 ảnh đã chọn)'), findsNothing);
      expect(
        tester.widget<TextField>(find.byType(TextField)).controller!.text,
        'Dòng một\nDòng hai\nDòng ba\nDòng bốn\nDòng năm',
      );
      expect(api.writes, isEmpty);
      expect(tester.takeException(), isNull);
    },
  );
}
