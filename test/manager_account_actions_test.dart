import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class ManagerApi extends ApiClient {
  String? deletedPath;
  Map<String, dynamic>? granted;
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path.startsWith('/admin/access-roles')) {
      return {
        'data': [
          {'id': 7, 'name': 'Quản lý', 'permissions': []},
          {
            'id': 8,
            'name': 'Quản trị hệ thống',
            'permissions': [
              {'slug': 'access.manage'},
            ],
          },
        ],
      };
    }
    if (path == '/admin/team') {
      return {
        'data': [
          {
            'id': 1,
            'name': 'Protected owner',
            'role': 'admin',
            'is_system_admin': true,
            'can_assign_roles': false,
            'can_delete_manager': false,
          },
          if (deletedPath == null)
            {
              'id': 2,
              'name': 'Peer admin',
              'role': 'admin',
              'is_system_admin': true,
              'can_assign_roles': true,
              'can_delete_manager': true,
              'access_roles': [
                {'id': 7},
              ],
            },
        ],
      };
    }
    return {'data': []};
  }

  @override
  Future<dynamic> delete(String path) async {
    deletedPath = path;
    return {};
  }

  @override
  Future<dynamic> patch(String path, {Map<String, dynamic>? body}) async {
    granted = body;
    return {};
  }
}

void main() {
  Future<ManagerApi> open(WidgetTester tester) async {
    final api = ManagerApi();
    AppScope.current = AppState(api)
      ..user = {'id': 1, 'role': 'admin', 'is_system_admin': true}
      ..managementPermissions = [
        'team.view',
        'manager.status',
        'manager.delete',
        'access.assign',
      ];
    addTearDown(() => AppScope.current = null);
    await tester.pumpWidget(
      const MaterialApp(home: Scaffold(body: AdminManagePage())),
    );
    await tester.pumpAndSettle();
    return api;
  }

  testWidgets(
    'peer admin has delete action with confirmation while owner has no action menu',
    (tester) async {
      final api = await open(tester);
      expect(find.byType(PopupMenuButton<String>), findsOneWidget);
      await tester.tap(find.byType(PopupMenuButton<String>));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Xóa quản lý'));
      await tester.pumpAndSettle();
      expect(api.deletedPath, isNull);
      await tester.tap(find.widgetWithText(FilledButton, 'Xóa tài khoản'));
      await tester.pumpAndSettle();
      expect(api.deletedPath, '/admin/team/2');
      expect(find.text('Peer admin'), findsNothing);
      expect(find.text('Protected owner'), findsOneWidget);
    },
  );

  testWidgets('system role can be selected from the grant dialog', (
    tester,
  ) async {
    final api = await open(tester);
    await tester.tap(find.byType(PopupMenuButton<String>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Gán vai trò'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Quản trị hệ thống'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Lưu vai trò'));
    await tester.pumpAndSettle();
    expect(api.granted?['role_ids'], contains(8));
  });
}
