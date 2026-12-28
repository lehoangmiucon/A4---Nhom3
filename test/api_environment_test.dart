import 'package:apphelpdesk/services/api_client.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  const production = 'https://helpdesk.io.vn/api';

  test('all normal builds use production before initialization', () {
    expect(ApiClient().baseUrl, production);
  });

  test(
    'production login and campus survive a restart on the same server',
    () async {
      FlutterSecureStorage.setMockInitialValues({
        'api_base_url': production,
        'access_token': 'production-test-token',
        'selected_campus_id': '2',
      });
      final api = ApiClient();
      await api.initialize();
      expect(api.baseUrl, production);
      expect(api.token, 'production-test-token');
      expect(api.campusId, '2');
      expect(
        api.resolveServerUrl('/mobile/voice-session'),
        'https://helpdesk.io.vn/mobile/voice-session',
      );
      expect(
        api.resolveAssetUrl('/storage/avatars/example.jpg'),
        'https://helpdesk.io.vn/storage/avatars/example.jpg',
      );
    },
  );

  for (final oldServer in [
    'http://localhost:8888/Laravelpro/helpdesk/api',
    'http://127.0.0.1:8888/Laravelpro/helpdesk/api',
    'http://10.0.2.2:8888/Laravelpro/helpdesk/api',
    'http://192.168.1.10:8888/Laravelpro/helpdesk/api',
  ]) {
    test(
      'migrating from $oldServer clears only server-bound credentials',
      () async {
        FlutterSecureStorage.setMockInitialValues({
          'api_base_url': oldServer,
          'access_token': 'local-test-token',
          'selected_campus_id': '1',
          'appearance_mode': 'light',
        });
        final api = ApiClient();
        await api.initialize();
        expect(api.baseUrl, production);
        expect(api.token, isNull);
        expect(api.campusId, isNull);
        expect(await api.loadAppearance(), 'light');
        const storage = FlutterSecureStorage();
        expect(await storage.read(key: 'api_base_url'), production);
        expect(await storage.read(key: 'access_token'), isNull);
        expect(await storage.read(key: 'selected_campus_id'), isNull);
      },
    );
  }

  test('equivalent production root URLs preserve their login', () async {
    FlutterSecureStorage.setMockInitialValues({
      'api_base_url': 'https://helpdesk.io.vn/',
      'access_token': 'production-test-token',
    });
    final api = ApiClient();
    await api.initialize();
    expect(api.baseUrl, production);
    expect(api.token, 'production-test-token');
  });
}
