import 'package:flutter/material.dart';

import 'helpdesk_select_field.dart';

class AssistantResolutionDialog extends StatefulWidget {
  const AssistantResolutionDialog({super.key, this.message});
  final Map<String, dynamic>? message;

  @override
  State<AssistantResolutionDialog> createState() =>
      _AssistantResolutionDialogState();
}

class _AssistantResolutionDialogState extends State<AssistantResolutionDialog> {
  String? selected;
  int? line;
  bool invalid = false;

  Map<String, dynamic> map(dynamic value) =>
      value is Map ? Map<String, dynamic>.from(value) : {};
  List<Map<String, dynamic>> rows(dynamic value) =>
      value is List ? value.map(map).toList() : [];

  @override
  Widget build(BuildContext context) {
    final message = widget.message;
    final knowledge = map(map(message?['metadata'])['knowledge']);
    final devices = rows(knowledge['devices']);
    final categories = rows(knowledge['categories']);
    final categoryOnly = devices.isEmpty && categories.isNotEmpty;
    final choices = categoryOnly ? categories : devices;
    final bodyLines = (message?['body']?.toString() ?? '')
        .split(RegExp(r'\r?\n'))
        .map((value) => value.trim())
        .where((value) => value.isNotEmpty)
        .toList();
    final indexes =
        (knowledge['lines'] is List ? knowledge['lines'] as List : [])
            .map((value) => int.tryParse(value.toString()))
            .whereType<int>()
            .where((value) => value >= 0 && value < bodyLines.length)
            .toList();
    final canCapture = choices.isNotEmpty && indexes.isNotEmpty;
    return AlertDialog(
      title: Text(
        canCapture
            ? 'Bước nào đã giúp bạn khắc phục?'
            : 'Đóng phiên đã giải quyết?',
      ),
      content: SizedBox(
        width: 420,
        child: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              const Text('Bạn vẫn có thể xem lại lịch sử sau khi đóng phiên.'),
              if (canCapture) ...[
                const Text(
                  'Chỉ bước và thiết bị bạn chọn được gửi cho người kiểm duyệt. Nếu chưa rõ, chọn Chỉ đóng phiên.',
                ),
                HelpdeskSelectField<String>(
                  initialValue: selected,
                  decoration: InputDecoration(
                    labelText: categoryOnly
                        ? 'Loại thiết bị'
                        : 'Thiết bị đã khắc phục',
                  ),
                  hint: const Text('Chọn thiết bị'),
                  items: choices
                      .map(
                        (device) => DropdownMenuItem(
                          value: device['id'].toString(),
                          child: Text(
                            '${device['name']}${categoryOnly ? '' : ' · #${device['id']}'}',
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                      )
                      .toList(),
                  onChanged: (value) => setState(() => selected = value),
                ),
                RadioGroup<int>(
                  groupValue: line,
                  onChanged: (value) => setState(() => line = value),
                  child: Column(
                    children: indexes
                        .map(
                          (index) => RadioListTile<int>(
                            contentPadding: EdgeInsets.zero,
                            value: index,
                            title: Text(bodyLines[index]),
                          ),
                        )
                        .toList(),
                  ),
                ),
                if (invalid)
                  Text(
                    'Chọn thiết bị và bước đã giúp bạn.',
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
              ],
            ],
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Quay lại'),
        ),
        TextButton(
          onPressed: () => Navigator.pop(context, <String, dynamic>{}),
          child: const Text('Chỉ đóng phiên'),
        ),
        if (canCapture)
          FilledButton(
            onPressed: () {
              if (selected == null || line == null) {
                setState(() => invalid = true);
                return;
              }
              Navigator.pop(context, <String, dynamic>{
                'knowledge_message': message!['id'],
                'knowledge_line': line,
                categoryOnly ? 'knowledge_category' : 'knowledge_device':
                    selected,
              });
            },
            child: const Text('Xác nhận bước đã giúp tôi'),
          ),
      ],
    );
  }
}
