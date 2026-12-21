import 'package:apphelpdesk/screens.dart';
import 'package:apphelpdesk/services/api_client.dart';
import 'package:apphelpdesk/services/app_state.dart';
import 'package:apphelpdesk/widgets/helpdesk_select_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const firstRoom = 'Cơ sở 1 · Tòa A · Tầng 1 · Phòng A.101';
const secondRoom = 'Cơ sở 2 · Tòa B · Tầng 2 · Phòng B.201';
const middleFloorRoom = 'Cơ sở 1 · Tòa A · Tầng 2 · Phòng A.201';
const upperFloorRoom = 'Cơ sở 1 · Tòa A · Tầng 3 · Phòng A.301';

class _MaintenanceApi extends ApiClient {
  _MaintenanceApi({this.scope});

  final String? scope;
  Map<String, dynamic>? saved;

  @override
  String? get campusId => scope;

  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/campuses') {
      return {
        'data': [
          {'id': 4, 'name': 'Cơ sở 10'},
          {'id': 7, 'name': 'Cơ sở 3'},
          {'id': 3, 'name': 'Cơ sở 2'},
          {'id': 9, 'name': 'Cơ sở 1'},
        ],
      };
    }
    if (path != '/admin/maintenance/options') return {'data': []};
    return {
      'data': {
        'rooms': [
          for (final campus in [10, 3])
            {
              'id': campus * 100 + 5,
              'campus_id': campus,
              'campus_name': 'Cơ sở $campus',
              'building_id': campus * 10,
              'building_name': 'Tòa $campus',
              'floor': 1,
              'floor_label': 'Tầng 1',
              'location_label': 'Phòng cơ sở $campus',
            },
          {
            'id': 101,
            'campus_id': 1,
            'campus_name': 'Cơ sở 1',
            'building_id': 10,
            'building_name': 'Tòa A',
            'floor': 1,
            'floor_label': 'Tầng 1',
            'location_label': firstRoom,
          },
          for (final (id, floor, label) in [
            (102, 2, middleFloorRoom),
            (103, 3, upperFloorRoom),
          ])
            {
              'id': id,
              'campus_id': 1,
              'campus_name': 'Cơ sở 1',
              'building_id': 10,
              'building_name': 'Tòa A',
              'floor': floor,
              'floor_label': 'Tầng $floor',
              'location_label': label,
            },
          {
            'id': 201,
            'campus_id': 2,
            'campus_name': 'Cơ sở 2',
            'building_id': 20,
            'building_name': 'Tòa B',
            'floor': 2,
            'floor_label': 'Tầng 2',
            'location_label': secondRoom,
          },
        ],
        'staff': [
          {
            'id': 11,
            'name': 'Nhân viên An',
            'campus_ids': [1],
          },
          {
            'id': 22,
            'name': 'Nhân viên Bình',
            'campus_ids': [2],
          },
          {
            'id': 33,
            'name': 'Nhân viên Chung',
            'campus_ids': [1, 2],
          },
        ],
      },
    };
  }

  @override
  Future<dynamic> post(
    String path, {
    Map<String, dynamic>? body,
    Duration? timeout,
  }) async {
    expect(path, '/admin/maintenance');
    saved = body;
    return {'data': {}};
  }
}

Future<void> openMaintenance(WidgetTester tester, _MaintenanceApi api) async {
  tester.view.physicalSize = const Size(390, 800);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final app = AppState(api)
    ..user = {'role': 'admin'}
    ..managementPermissions = ['ticket.assign', 'maintenance.create'];
  AppScope.current = app;
  addTearDown(() {
    AppScope.current = null;
    app.dispose();
  });
  await tester.pumpWidget(
    const MaterialApp(home: Scaffold(body: SchedulePage(isAdmin: true))),
  );
  await tester.pumpAndSettle();
  await tester.tap(find.text('Bảo trì phòng'));
  await tester.pumpAndSettle();
  await tester.tap(find.text('Lập lịch bảo trì'));
  await tester.pumpAndSettle();
}

Finder staffAt(String campus) =>
    find.byKey(ValueKey('maintenance-staff-$campus'));

Future<void> openMenu(WidgetTester tester, Finder field) async {
  await tester.ensureVisible(field);
  await tester.tap(field);
  await tester.pumpAndSettle();
}

Future<void> pick(WidgetTester tester, String label) async {
  await tester.tap(find.text(label).last);
  await tester.pumpAndSettle();
}

void main() {
  test(
    'the shared campus list follows the number in the campus name',
    () async {
      final state = AppState(_MaintenanceApi())..user = {'role': 'admin'};
      addTearDown(state.dispose);
      await state.loadCampuses();
      expect(state.campuses.map((campus) => campus['id']), [9, 3, 7, 4]);
    },
  );

  testWidgets('maintenance can filter rooms by more than one floor', (
    tester,
  ) async {
    await openMaintenance(tester, _MaintenanceApi(scope: '1'));
    final firstFloor = find.widgetWithText(FilterChip, 'Tầng 1');
    final thirdFloor = find.widgetWithText(FilterChip, 'Tầng 3');
    await tester.tap(firstFloor);
    await tester.pumpAndSettle();
    await tester.tap(thirdFloor);
    await tester.pumpAndSettle();
    expect(tester.widget<FilterChip>(firstFloor).selected, isTrue);
    expect(tester.widget<FilterChip>(thirdFloor).selected, isTrue);

    expect(find.text(firstRoom), findsWidgets);
    expect(find.text(upperFloorRoom), findsWidgets);
    expect(find.text(middleFloorRoom), findsNothing);
    await tester.ensureVisible(find.text(firstRoom));
    await tester.tap(find.text(firstRoom));
    await tester.pumpAndSettle();
    await openMenu(tester, find.widgetWithText(ChoiceChip, 'Tất cả tầng'));
    await tester.pumpAndSettle();
    expect(find.text('Chọn tất cả (3)'), findsOneWidget);
  });

  testWidgets('select all uses only rooms in the current floor filter', (
    tester,
  ) async {
    final api = _MaintenanceApi(scope: '1');
    await openMaintenance(tester, api);
    await tester.tap(find.widgetWithText(FilterChip, 'Tầng 1'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilterChip, 'Tầng 3'));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Chọn tất cả (2)'));
    await tester.pumpAndSettle();
    expect(find.text('Phòng cần bảo trì · 2 đã chọn'), findsOneWidget);
    expect(find.text(middleFloorRoom), findsNothing);

    await openMenu(tester, staffAt('1'));
    await pick(tester, 'Nhân viên An');
    final title = find.widgetWithText(TextField, 'Nội dung bảo trì');
    await tester.ensureVisible(title);
    await tester.enterText(title, 'Kiểm tra định kỳ');
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(FilledButton, 'Tạo 2 ca'));
    await tester.pumpAndSettle();

    expect(api.saved, containsPair('room_ids', [101, 103]));
    expect(api.saved, containsPair('campus_id', '1'));
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'maintenance staff follows the chosen campus and shared membership',
    (tester) async {
      final api = _MaintenanceApi();
      await openMaintenance(tester, api);
      final campus = find.widgetWithText(
        HelpdeskSelectField<String>,
        'Cơ sở',
      );
      expect(find.text('Chọn cơ sở để xem nhân viên'), findsOneWidget);
      expect(
        tester
            .widget<FilledButton>(find.widgetWithText(FilledButton, 'Tạo 0 ca'))
            .onPressed,
        isNull,
      );

      await openMenu(tester, campus);
      final first = tester.getCenter(find.text('Cơ sở 1').last).dy;
      final second = tester.getCenter(find.text('Cơ sở 2').last).dy;
      final third = tester.getCenter(find.text('Cơ sở 3').last).dy;
      final tenth = tester.getCenter(find.text('Cơ sở 10').last).dy;
      expect(first, lessThan(second));
      expect(second, lessThan(third));
      expect(third, lessThan(tenth));
      await pick(tester, 'Cơ sở 1');
      await openMenu(tester, staffAt('1'));
      expect(find.text('Nhân viên An'), findsWidgets);
      expect(find.text('Nhân viên Chung'), findsWidgets);
      expect(find.text('Nhân viên Bình'), findsNothing);
      await pick(tester, 'Nhân viên Chung');

      await openMenu(tester, campus);
      await pick(tester, 'Cơ sở 2');
      expect(tester.state<FormFieldState<String>>(staffAt('2')).value, isNull);
      await openMenu(tester, staffAt('2'));
      expect(find.text('Nhân viên An'), findsNothing);
      expect(find.text('Nhân viên Bình'), findsWidgets);
      expect(find.text('Nhân viên Chung'), findsWidgets);
      await pick(tester, 'Nhân viên Chung');

      await tester.ensureVisible(find.text(secondRoom));
      await tester.tap(find.text(secondRoom));
      await tester.pumpAndSettle();
      expect(tester.state<FormFieldState<String>>(staffAt('2')).value, '33');
      final title = find.widgetWithText(TextField, 'Nội dung bảo trì');
      await tester.ensureVisible(title);
      await tester.enterText(title, 'Kiểm tra phòng học');
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, 'Tạo 1 ca'));
      await tester.pumpAndSettle();
      expect(api.saved, containsPair('campus_id', '2'));
      expect(api.saved, containsPair('room_ids', [201]));
      expect(api.saved, containsPair('staff_id', '33'));
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'a campus selected in the app is applied when opening maintenance',
    (tester) async {
      await openMaintenance(tester, _MaintenanceApi(scope: '2'));
      expect(
        find.widgetWithText(HelpdeskSelectField<String>, 'Cơ sở'),
        findsNothing,
      );
      await openMenu(tester, staffAt('2'));
      expect(find.text('Nhân viên An'), findsNothing);
      expect(find.text('Nhân viên Bình'), findsWidgets);
      expect(find.text('Nhân viên Chung'), findsWidgets);
    },
  );
}
