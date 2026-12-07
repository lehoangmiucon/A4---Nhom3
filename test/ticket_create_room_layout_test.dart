import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeApi extends ApiClient {
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/buildings') return {'data': [
      {'code': 'A', 'name': 'Khu giảng đường có tên rất dài để kiểm tra trên màn hình nhỏ',
       'campus': {'name': 'Cơ sở 1'}, 'rooms': [
         {'id': 1, 'code': 'A001', 'name': 'Phòng mô phỏng điều khiển và khai thác đường sắt tốc độ cao'},
         {'id': 2, 'code': 'A002', 'name': 'Phòng A002'},
       ]},
    ]};
    return {'data': [{'id': 1, 'name': 'Danh mục sự cố có tên rất dài để kiểm tra hiển thị'}]};
  }
}

void main() {
  testWidgets('long room names fit a narrow report form and remain selectable', (tester) async {
    tester.view.physicalSize = const Size(320, 700);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(MaterialApp(home: TicketCreatePage(api: _FakeApi())));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    final dropdowns = find.byType(DropdownButtonFormField<String>);
    await tester.tap(dropdowns.at(1));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    await tester.tap(find.text('Phòng mô phỏng điều khiển và khai thác đường sắt tốc độ cao').last);
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(find.text('Phòng mô phỏng điều khiển và khai thác đường sắt tốc độ cao'), findsOneWidget);
  });

  testWidgets('location dropdown menus align with their fields', (tester) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(MaterialApp(home: TicketCreatePage(api: _FakeApi())));
    await tester.pumpAndSettle();
    final labels = [
      'Cơ sở 1 · Khu giảng đường có tên rất dài để kiểm tra trên màn hình nhỏ',
      'Phòng A002',
      'Danh mục sự cố có tên rất dài để kiểm tra hiển thị',
    ];
    for (var i = 0; i < labels.length; i++) {
      final field = find.byType(DropdownButtonFormField<String>).at(i);
      await tester.ensureVisible(field);
      final fieldRect = tester.getRect(field);
      await tester.tap(field);
      await tester.pumpAndSettle();
      final menu = find.ancestor(of: find.text(labels[i]).last, matching: find.byType(Material)).first;
      final menuRect = tester.getRect(menu);
      expect(menuRect.left, closeTo(fieldRect.left, 1));
      expect(menuRect.right, closeTo(fieldRect.right, 1));
      await tester.tap(find.text(labels[i]).last);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    }
  });
}
