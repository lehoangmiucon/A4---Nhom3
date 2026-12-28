import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import 'helpdesk_select_field.dart';

class TicketProgressInput {
  const TicketProgressInput({required this.fields, required this.photos});
  final Map<String, String> fields;
  final List<XFile> photos;
}

class TicketProgressDialog extends StatefulWidget {
  const TicketProgressDialog({
    super.key,
    required this.resolved,
    this.devices = const [],
    this.equipmentId,
    this.deviceNotice,
  });

  final bool resolved;
  final List<Map<String, dynamic>> devices;
  final String? equipmentId;
  final String? deviceNotice;

  @override
  State<TicketProgressDialog> createState() => _TicketProgressDialogState();
}

class _TicketProgressDialogState extends State<TicketProgressDialog> {
  final form = GlobalKey<FormState>();
  final note = TextEditingController();
  final steps = TextEditingController();
  final check = TextEditingController();
  List<XFile> photos = [];
  String? equipmentId;
  bool picking = false;
  String? photoError;

  @override
  void initState() {
    super.initState();
    if (widget.devices.any(
      (device) => device['id'].toString() == widget.equipmentId,
    )) {
      equipmentId = widget.equipmentId;
    }
  }

  @override
  void dispose() {
    note.dispose();
    steps.dispose();
    check.dispose();
    super.dispose();
  }

  Future<void> pick(FormFieldState<List<XFile>> field) async {
    if (picking) return;
    setState(() => picking = true);
    try {
      final selected = await ImagePicker().pickMultiImage(
        imageQuality: 85,
        limit: 5,
      );
      if (!mounted || selected.isEmpty) return;
      setState(() {
        photos = selected.take(5).toList();
        photoError = null;
      });
      field.didChange(photos);
      field.validate();
    } catch (_) {
      if (mounted) {
        setState(() => photoError = 'Không mở được thư viện ảnh. Hãy thử lại.');
      }
    } finally {
      if (mounted) setState(() => picking = false);
    }
  }

  void submit() {
    if (picking || !form.currentState!.validate()) return;
    Navigator.pop(
      context,
      TicketProgressInput(
        fields: {
          'status': widget.resolved ? 'resolved' : 'in_progress',
          if (note.text.trim().isNotEmpty) 'note': note.text.trim(),
          if (widget.resolved) ...{
            'knowledge_steps': steps.text.trim(),
            'knowledge_check': check.text.trim(),
            'equipment_id': ?equipmentId,
          },
        },
        photos: List.unmodifiable(photos),
      ),
    );
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: Text(widget.resolved ? 'Gửi kết quả sửa chữa' : 'Bắt đầu xử lý'),
    content: SizedBox(
      width: 420,
      child: SingleChildScrollView(
        child: Form(
          key: form,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              if (widget.resolved) ...[
                const Text(
                  'Ghi thao tác cụ thể và dấu hiệu xác nhận lỗi đã hết. Nội dung được gửi cùng ảnh cho quản lý kiểm tra.',
                ),
                if (widget.devices.isNotEmpty)
                  HelpdeskSelectField<String>(
                    initialValue: equipmentId,
                    decoration: const InputDecoration(
                      labelText: 'Thiết bị đã sửa (tùy chọn)',
                    ),
                    hint: const Text('Chưa xác định thiết bị'),
                    items: [
                      const DropdownMenuItem(
                        value: '',
                        child: Text('Chưa xác định thiết bị'),
                      ),
                      ...widget.devices.map(
                        (device) => DropdownMenuItem(
                          value: device['id'].toString(),
                          child: Text(
                            device['name']?.toString() ?? '',
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                      ),
                    ],
                    onChanged: (value) => setState(
                      () => equipmentId = value == '' ? null : value,
                    ),
                  ),
                if (widget.deviceNotice != null) Text(widget.deviceNotice!),
                TextFormField(
                  controller: steps,
                  minLines: 2,
                  maxLines: 4,
                  maxLength: 2000,
                  decoration: const InputDecoration(
                    labelText: 'Cách khắc phục',
                    hintText: 'Ví dụ: Chọn lại mạng Wi-Fi cho máy in.',
                  ),
                  validator: (value) => (value?.trim().length ?? 0) < 6
                      ? 'Mô tả cách khắc phục bằng ít nhất 6 ký tự.'
                      : null,
                ),
                TextFormField(
                  controller: check,
                  minLines: 2,
                  maxLines: 3,
                  maxLength: 240,
                  decoration: const InputDecoration(
                    labelText: 'Kết quả kiểm tra',
                    hintText: 'Ví dụ: In được trang thử, chữ rõ nét.',
                  ),
                  validator: (value) => (value?.trim().length ?? 0) < 5
                      ? 'Ghi kết quả kiểm tra bằng ít nhất 5 ký tự.'
                      : null,
                ),
              ],
              TextFormField(
                controller: note,
                minLines: 2,
                maxLines: 3,
                maxLength: 3000,
                decoration: InputDecoration(
                  labelText: widget.resolved
                      ? 'Ghi chú thêm (tùy chọn)'
                      : 'Ghi chú xử lý',
                ),
                validator: (value) =>
                    !widget.resolved && (value?.trim().isEmpty ?? true)
                    ? 'Nhập ghi chú tiến độ trước khi lưu.'
                    : null,
              ),
              if (widget.resolved)
                FormField<List<XFile>>(
                  initialValue: photos,
                  validator: (_) => photos.isEmpty
                      ? 'Thêm ít nhất một ảnh sau sửa chữa.'
                      : null,
                  builder: (field) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      OutlinedButton.icon(
                        onPressed: picking ? null : () => pick(field),
                        icon: const Icon(Icons.add_a_photo),
                        label: Text(
                          picking
                              ? 'Đang chọn ảnh…'
                              : 'Ảnh minh chứng (${photos.length}/5)',
                        ),
                      ),
                      const Text('Tối đa 5 ảnh, mỗi ảnh không quá 5 MB.'),
                      if (field.errorText != null || photoError != null)
                        Text(
                          photoError ?? field.errorText!,
                          style: TextStyle(
                            color: Theme.of(context).colorScheme.error,
                          ),
                        ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    ),
    actions: [
      TextButton(
        onPressed: () => Navigator.pop(context),
        child: const Text('Hủy'),
      ),
      FilledButton(
        onPressed: picking ? null : submit,
        child: const Text('Gửi'),
      ),
    ],
  );
}
