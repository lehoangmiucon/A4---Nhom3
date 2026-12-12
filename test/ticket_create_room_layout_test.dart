import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/widgets/helpdesk_select_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const longBuilding =
    'Khu giảng đường có tên rất dài để kiểm tra trên màn hình nhỏ';
const longRoom = 'Phòng mô phỏng điều khiển và khai thác đường sắt tốc độ cao';
const category = 'Danh mục sự cố có tên rất dài để kiểm tra hiển thị';

class _FakeApi extends ApiClient {
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/buildings') {
      return {
        'data': [
          {
            'id': 10,
            'campus_id': 1,
            'code': 'A',
            'name': longBuilding,
            'campus': {'id': 1, 'name': 'Cơ sở 1'},
            'rooms': [
              {'id': 1, 'code': 'A001', 'name': longRoom, 'floor': 0},
              {'id': 2, 'code': 'A002', 'name': 'Phòng A002', 'floor': 2},
              {'id': 3, 'code': 'A302', 'name': 'Phòng chưa khai báo tầng'},
            ],
          },
          {
            'id': 20,
            'campus_id': 2,
            'code': 'B',
            'name': 'Tòa nhà B',
            'campus': {'id': 2, 'name': 'Cơ sở 2'},
            'rooms': [
              {
                'id': 4,
                'code': 'A001',
                'qr_code': 'CS2-B-A001',
                'name': 'Phòng đa năng',
                'floor': 2,
              },
            ],
          },
        ],
      };
    }
    return {
      'data': [
        {'id': 1, 'name': category},
      ],
    };
  }
}

Finder field(int index) =>
    find.byType(HelpdeskSelectField<String>).at(index);

Future<void> choose(WidgetTester tester, int index, String label) async {
  await tester.ensureVisible(field(index));
  await tester.tap(field(index));
  await tester.pumpAndSettle();
  await tester.tap(find.text(label).last);
  await tester.pumpAndSettle();
}

Future<void> openForm(
  WidgetTester tester,
  Size size, {
  Map<String, dynamic> draft = const {},
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(
    MaterialApp(
      home: TicketCreatePage(api: _FakeApi(), draft: draft),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'long room names fit a narrow report form and remain selectable',
    (tester) async {
      await openForm(tester, const Size(320, 700));
      await choose(tester, 0, 'Cơ sở 1');
      await choose(tester, 1, longBuilding);
      await choose(tester, 3, longRoom);
      expect(tester.takeException(), isNull);
      expect(find.text(longRoom), findsOneWidget);
    },
  );

  testWidgets('location dropdown menus align with their fields', (
    tester,
  ) async {
    await openForm(tester, const Size(360, 800));
    final labels = ['Cơ sở 1', longBuilding, 'Tầng 2', 'Phòng A002', category];
    for (var i = 0; i < labels.length; i++) {
      await tester.ensureVisible(field(i));
      final fieldRect = tester.getRect(field(i));
      await tester.tap(field(i));
      await tester.pumpAndSettle();
      final menu = find
          .ancestor(
            of: find.text(labels[i]).last,
            matching: find.byType(Material),
          )
          .first;
      final menuRect = tester.getRect(menu);
      expect(menuRect.left, closeTo(fieldRect.left, 1));
      expect(menuRect.right, closeTo(fieldRect.right, 1));
      await tester.tap(find.text(labels[i]).last);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    }
  });

  testWidgets('campus and floor changes clear rooms outside the new location', (
    tester,
  ) async {
    await openForm(tester, const Size(360, 800));
    await choose(tester, 0, 'Cơ sở 1');
    await choose(tester, 1, longBuilding);
    await choose(tester, 2, 'Tầng trệt');
    await choose(tester, 3, longRoom);
    await choose(tester, 2, 'Chưa khai báo tầng');
    expect(find.text(longRoom), findsNothing);
    await choose(tester, 3, 'Phòng chưa khai báo tầng');
    await choose(tester, 0, 'Cơ sở 2');
    expect(find.text('Phòng chưa khai báo tầng'), findsNothing);
    await choose(tester, 1, 'Tòa nhà B');
    await choose(tester, 2, 'Tầng 2');
    await choose(tester, 3, 'Phòng đa năng');
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'a QR code in a draft fills the matching campus, building and floor',
    (tester) async {
      await openForm(
        tester,
        const Size(360, 800),
        draft: {'room_code': 'CS2-B-A001'},
      );
      expect(find.text('Cơ sở 2'), findsOneWidget);
      expect(find.text('Tòa nhà B'), findsOneWidget);
      expect(find.text('Tầng 2'), findsOneWidget);
      expect(find.text('Phòng đa năng'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
