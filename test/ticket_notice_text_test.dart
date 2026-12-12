import 'package:apphelpdesk/services/ticket_notice_text.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('removes a repeated campus prefix in older report notifications', () {
    expect(
      ticketNoticeTitle('Cơ sở Cơ sở 3 · Có báo cáo mới'),
      'Cơ sở 3 · Có báo cáo mới',
    );
    expect(
      ticketNoticeBody('Báo cáo mới tại cơ sở Cơ sở 3 cần tiếp nhận'),
      'Báo cáo mới tại Cơ sở 3 cần tiếp nhận',
    );
    expect(
      ticketNoticeBody('Báo cáo ưu tiên cao tại cơ sở Cơ sở 1 cần tiếp nhận'),
      'Báo cáo ưu tiên cao tại Cơ sở 1 cần tiếp nhận',
    );
  });

  test('keeps clean report text and other ticket updates as received', () {
    const title = 'Cơ sở 3 · Có báo cáo mới';
    const body = 'Báo cáo mới tại Quận 7 cần tiếp nhận';
    const update = 'Nhân viên đã bắt đầu xử lý';
    expect(ticketNoticeTitle(title), title);
    expect(ticketNoticeBody(body), body);
    expect(ticketNoticeBody(update), update);
  });
}
