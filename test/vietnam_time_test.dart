import 'package:apphelpdesk/screens.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('display converts UTC and offset timestamps to Vietnam calendar time', () {
    expect(displayDateTime('2026-12-10T17:30:00Z'), '11/12/2026 00:30');
    expect(displayDateTime('2026-12-11T08:30:00+07:00'), '11/12/2026 08:30');
    expect(displayDateTime('2026-12-11 08:30:00'), '11/12/2026 08:30');
  });
}
