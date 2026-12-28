import 'dart:math';

class AssistantSendId {
  String? _id;
  String? _body;
  String? _attachmentPath;
  String? _confirmLabel;

  String forPayload(
    String body,
    String? attachmentPath, {
    String? confirmLabel,
  }) {
    if (_id != null &&
        _body == body &&
        _attachmentPath == attachmentPath &&
        _confirmLabel == confirmLabel) {
      return _id!;
    }
    _body = body;
    _attachmentPath = attachmentPath;
    _confirmLabel = confirmLabel;
    _id = _newUuid();
    return _id!;
  }

  void clear() {
    _id = null;
    _body = null;
    _attachmentPath = null;
    _confirmLabel = null;
  }

  static String _newUuid() {
    final random = Random.secure();
    final bytes = List<int>.generate(16, (_) => random.nextInt(256));
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    final hex = bytes
        .map((value) => value.toRadixString(16).padLeft(2, '0'))
        .join();
    return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-${hex.substring(16, 20)}-${hex.substring(20)}';
  }
}
