import 'dart:convert';
import 'dart:io';

import 'package:apphelpdesk/services/api_client.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

class LoopbackOverrides extends HttpOverrides {
  @override
  HttpClient createHttpClient(SecurityContext? context) =>
      super.createHttpClient(context)..findProxy = (_) => 'DIRECT';
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  Future<dynamic> handshake(
    int status, {
    List<String> cookies = const [],
  }) async {
    FlutterSecureStorage.setMockInitialValues({});
    final server = await HttpServer.bind(InternetAddress.loopbackIPv4, 0);
    server.listen((request) async {
      expect(request.method, 'POST');
      expect(request.uri.path, '/mobile/voice-session');
      request.response.statusCode = status;
      request.response.headers.contentType = ContentType.json;
      for (final cookie in cookies) {
        request.response.headers.add(HttpHeaders.setCookieHeader, cookie);
      }
      if (status != 204) {
        request.response.write(
          jsonEncode({
            'message': status == 401 ? 'Unauthenticated.' : 'Server error',
          }),
        );
      }
      await request.response.close();
    });
    try {
      final api = ApiClient();
      await api.setBaseUrl('http://localhost:${server.port}');
      return await HttpOverrides.runWithHttpOverrides(
        api.openVoiceSession,
        LoopbackOverrides(),
      );
    } finally {
      await server.close(force: true);
    }
  }

  test(
    'expired login during voice handshake propagates one localized 401 error',
    () async {
      await expectLater(
        handshake(401),
        throwsA(
          isA<ApiException>()
              .having((error) => error.statusCode, 'status', 401)
              .having(
                (error) => error.message,
                'message',
                contains('đăng nhập lại'),
              ),
        ),
      );
    },
  );

  test('voice permission and server errors keep their status', () async {
    for (final status in [403, 404, 500]) {
      await expectLater(
        handshake(status),
        throwsA(
          isA<ApiException>().having(
            (error) => error.statusCode,
            'status',
            status,
          ),
        ),
      );
    }
  });

  test(
    'voice handshake preserves separate cookies and the comma inside Expires',
    () async {
      const cookies = [
        'XSRF-TOKEN=qa_only_xsrf; Expires=Wed, 01 Jan 2031 00:00:00 GMT; Path=/; SameSite=Lax',
        'helpdesk_session=qa_only_session; Expires=Wed, 01 Jan 2031 00:00:00 GMT; Path=/; HttpOnly; SameSite=Lax',
      ];
      final result = await handshake(204, cookies: cookies);
      expect(result, cookies);
    },
  );

  test('voice handshake without a cookie is rejected', () async {
    await expectLater(
      handshake(204),
      throwsA(
        isA<ApiException>().having(
          (error) => error.message,
          'message',
          contains('chưa cấp phiên'),
        ),
      ),
    );
  });
}
