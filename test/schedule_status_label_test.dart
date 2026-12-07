import 'package:apphelpdesk/screens.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('schedule statuses have Vietnamese labels', () {
    expect(scheduleStatusLabel('scheduled'), 'Đã lên lịch');
    expect(scheduleStatusLabel('acknowledged'), 'Đã tiếp nhận');
    expect(scheduleStatusLabel('cancelled'), 'Đã hủy');
    expect(scheduleStatusLabel('other'), 'Trạng thái không xác định');
  });

  test('maintenance statuses have Vietnamese labels', () {
    expect(maintenanceStatusLabel('scheduled'), 'Đã lên lịch');
    expect(maintenanceStatusLabel('in_progress'), 'Đang thực hiện');
    expect(maintenanceStatusLabel('pending_review'), 'Chờ quản lý xác nhận');
    expect(maintenanceStatusLabel('completed'), 'Đã xác nhận hoàn thành');
    expect(maintenanceStatusLabel('cancelled'), 'Đã hủy');
    expect(maintenanceStatusLabel('other'), 'Trạng thái không xác định');
  });
}
