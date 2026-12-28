import 'package:apphelpdesk/services/assistant_send_id.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('AI retry reuses one valid client id for the same payload', () {
    final pending = AssistantSendId();
    final first = pending.forPayload('Projector has no picture', 'image.jpg');

    expect(
      first,
      matches(
        RegExp(
          r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
        ),
      ),
    );
    expect(pending.forPayload('Projector has no picture', 'image.jpg'), first);
    expect(
      pending.forPayload('Projector has no picture', 'other.jpg'),
      isNot(first),
    );

    final edited = pending.forPayload('Projector will not start', 'other.jpg');
    expect(edited, isNot(first));
    pending.clear();
    expect(
      pending.forPayload('Projector will not start', 'other.jpg'),
      isNot(edited),
    );
  });
}
