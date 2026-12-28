import 'package:flutter/material.dart';

import '../services/api_client.dart';
import 'helpdesk_select_field.dart';

typedef KnowledgeAction = Future<void> Function(Map<String, dynamic> draft);

class KnowledgePage extends StatefulWidget {
  const KnowledgePage({
    super.key,
    required this.api,
    required this.onReport,
    this.onScan,
    this.onAsk,
    this.initialRoomId,
  });
  final ApiClient api;
  final KnowledgeAction onReport;
  final Future<String?> Function()? onScan;
  final Future<void> Function(String prompt)? onAsk;
  final String? initialRoomId;
  @override
  State<KnowledgePage> createState() => _KnowledgePageState();
}

class _KnowledgePageState extends State<KnowledgePage> {
  final search = TextEditingController();
  Map<String, dynamic> data = {};
  Map<String, dynamic>? guide;
  Map<String, dynamic>? attempt;
  String? campusId, roomId, deviceId, error;
  bool loading = true, busy = false, confirmed = false;
  int generation = 0;
  Map<String, dynamic> map(dynamic value) =>
      value is Map ? Map<String, dynamic>.from(value) : {};
  List<Map<String, dynamic>> rows(dynamic value) =>
      value is List ? value.map(map).toList() : [];

  @override
  void initState() {
    super.initState();
    roomId = widget.initialRoomId;
    load();
  }

  @override
  void dispose() {
    generation++;
    search.dispose();
    super.dispose();
  }

  Future<void> load({Object? guideId}) async {
    final request = ++generation;
    setState(() {
      loading = true;
      error = null;
      guide = null;
      attempt = null;
      confirmed = false;
    });
    try {
      final response = map(
        await widget.api.get(
          '/knowledge',
          query: {
            'campus_id': ?campusId,
            'room_id': ?roomId,
            'equipment_id': ?deviceId,
            'guide': ?guideId,
            'q': search.text.trim(),
          },
        ),
      );
      if (!mounted || request != generation) return;
      setState(() {
        data = map(response['data']);
        campusId = data['campus_id']?.toString();
        roomId = data['room_id']?.toString();
        deviceId = data['equipment_id']?.toString();
        guide = data['guide'] is Map ? map(data['guide']) : null;
        attempt = data['attempt'] is Map ? map(data['attempt']) : null;
      });
    } catch (exception) {
      if (mounted && request == generation) {
        setState(() => error = exception.toString());
      }
    } finally {
      if (mounted && request == generation) setState(() => loading = false);
    }
  }

  Future<void> action(Future<void> Function() callback) async {
    if (busy) return;
    setState(() => busy = true);
    try {
      await callback();
    } catch (exception) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(exception.toString())));
        if (exception is ApiException &&
            [403, 404, 409].contains(exception.statusCode)) {
          setState(() {
            guide = null;
            attempt = null;
            error = exception.toString();
          });
        }
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> start() => action(() async {
    final response = map(
      await widget.api.post(
        '/knowledge/attempts',
        body: {
          'equipment_id': deviceId,
          'guide_id': guide!['id'],
          'confirmed': true,
        },
      ),
    );
    if (mounted) setState(() => attempt = map(response['data']));
  });

  Future<void> result(String result) => action(() async {
    final response = map(
      await widget.api.post(
        '/knowledge/attempts/${attempt!['id']}',
        body: {
          'step': (int.tryParse(attempt!['tried'].toString()) ?? 0) + 1,
          'result': result,
        },
      ),
    );
    if (mounted) setState(() => attempt = map(response['data']));
  });

  Future<void> report() => action(() async {
    if (deviceId == null) {
      await widget.onReport({
        'room_id': roomId,
        'title': search.text.trim(),
        'description': search.text.trim(),
      });
      return;
    }
    final response = map(
      await widget.api.get(
        '/knowledge/draft',
        query: {
          if (attempt != null)
            'knowledge_attempt': attempt!['id']
          else
            'knowledge_device': deviceId!,
          'symptom': search.text.trim(),
        },
      ),
    );
    if (mounted) await widget.onReport(map(response['data']));
  });

  Future<void> ask() => action(() async {
    final device = rows(data['devices'])
        .where((row) => row['id'].toString() == deviceId)
        .firstOrNull;
    final room = rows(data['rooms'])
        .where((row) => row['id'].toString() == roomId)
        .firstOrNull;
    await widget.onAsk?.call(
      'Phòng ${room?['code'] ?? ''}, thiết bị ${device?['name'] ?? ''}. '
      'Triệu chứng: ${search.text.trim()}',
    );
  });

  Future<void> scan() => action(() async {
    final code = await widget.onScan?.call();
    if (code == null || code.trim().isEmpty || !mounted) return;
    final response = map(
      await widget.api.get('/rooms/${Uri.encodeComponent(code)}'),
    );
    final room = map(response['data']);
    if (!mounted) return;
    campusId = null;
    roomId = room['id']?.toString();
    deviceId = null;
    if (roomId == null) throw ApiException('Không tìm thấy phòng từ QR.');
    await load();
  });

  Widget picker(
    String label,
    String? value,
    List<Map<String, dynamic>> choices,
    void Function(String?) changed,
    String Function(Map<String, dynamic>) title,
  ) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: HelpdeskSelectField<String>(
        initialValue: choices.any((row) => row['id'].toString() == value)
            ? value
            : null,
        decoration: InputDecoration(
          labelText: label,
          border: const OutlineInputBorder(),
        ),
        hint: Text('Chọn ${label.toLowerCase()}'),
        items: choices
            .map(
              (row) => DropdownMenuItem(
                value: row['id'].toString(),
                child: Text(
                  title(row),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
            )
            .toList(),
        onChanged: loading || busy ? null : changed,
      ),
    );
  }

  Widget detail() {
    final snapshot = attempt == null ? guide! : map(attempt!['snapshot']);
    final steps = (snapshot['steps'] as List? ?? [])
        .map((step) => step.toString())
        .toList();
    final tried = int.tryParse(attempt?['tried']?.toString() ?? '') ?? 0;
    final state = attempt?['result']?.toString();
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextButton.icon(
          onPressed: busy ? null : load,
          icon: const Icon(Icons.arrow_back),
          label: const Text('Danh sách hướng dẫn'),
        ),
        Text(
          snapshot['title']?.toString() ?? '',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        if ((snapshot['conditions']?.toString() ?? '').isNotEmpty) ...[
          const SizedBox(height: 12),
          Text(snapshot['conditions'].toString()),
        ],
        const SizedBox(height: 16),
        if (attempt == null) ...[
          const Text(
            'Đối chiếu đúng thiết bị và điều kiện trước khi thực hiện. Dừng lại nếu có dấu hiệu mất an toàn.',
          ),
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Thiết bị và điều kiện phù hợp'),
            value: confirmed,
            onChanged: busy
                ? null
                : (value) => setState(() => confirmed = value ?? false),
          ),
          FilledButton(
            onPressed: busy || !confirmed ? null : start,
            child: const Text('Bắt đầu hướng dẫn'),
          ),
        ] else if (state == 'ongoing' && tried < steps.length) ...[
          Text(
            'Bước ${tried + 1}/${steps.length}',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          const SizedBox(height: 12),
          SelectableText(
            steps[tried],
            style: const TextStyle(fontSize: 17, height: 1.5),
          ),
          const SizedBox(height: 16),
          Text('Kiểm tra: ${snapshot['verification'] ?? ''}'),
          const SizedBox(height: 16),
          FilledButton(
            onPressed: busy ? null : () => result('success'),
            child: const Text('Đã khắc phục'),
          ),
          if (tried + 1 < steps.length)
            OutlinedButton(
              onPressed: busy ? null : () => result('next'),
              child: const Text('Đã thử, bước tiếp'),
            ),
          OutlinedButton(
            onPressed: busy ? null : () => result('failed'),
            child: const Text('Đã thử, vẫn còn lỗi'),
          ),
          TextButton(
            onPressed: busy ? null : () => result('skip'),
            child: const Text('Bỏ qua, cần hỗ trợ'),
          ),
        ] else ...[
          Icon(
            state == 'success'
                ? Icons.check_circle_outline
                : Icons.support_agent,
            size: 44,
          ),
          const SizedBox(height: 12),
          Text(
            state == 'success'
                ? 'Đã ghi nhận khắc phục thành công.'
                : 'Bạn có thể gửi phiếu kèm các bước đã thử.',
          ),
          if (state != 'success')
            FilledButton(
              onPressed: busy ? null : report,
              child: const Text('Tạo phiếu hỗ trợ'),
            ),
        ],
        if (widget.onAsk != null) ...[
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: busy
                ? null
                : () => action(() async {
                    final device = rows(data['devices'])
                        .where((row) => row['id'].toString() == deviceId)
                        .firstOrNull;
                    final room = rows(data['rooms'])
                        .where((row) => row['id'].toString() == roomId)
                        .firstOrNull;
                    await widget.onAsk!(
                      'Tôi cần hỗ trợ ${device?['name'] ?? ''}, phòng ${room?['code'] ?? ''}. '
                      'Triệu chứng: ${snapshot['title'] ?? search.text}. '
                      'Đã thử: ${steps.take(tried).join('; ')}',
                    );
                  }),
            icon: const Icon(Icons.auto_awesome),
            label: const Text('Hỏi trợ lý AI'),
          ),
        ],
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Kho tri thức'),
        actions: [
          if (widget.onScan != null)
            IconButton(
              tooltip: 'Quét QR phòng',
              onPressed: loading || busy ? null : scan,
              icon: const Icon(Icons.qr_code_scanner),
            ),
          IconButton(
            tooltip: 'Tải lại',
            onPressed: loading || busy
                ? null
                : () => load(guideId: guide?['id']),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: () async {
            if (!busy) await load(guideId: guide?['id']);
          },
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (loading || busy) const LinearProgressIndicator(),
              if (error != null) ...[
                Text(
                  error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
                TextButton(
                  onPressed: loading ? null : load,
                  child: const Text('Thử lại'),
                ),
              ] else if (!loading && guide != null)
                detail()
              else if (!loading) ...[
                Text(
                  'Tìm cách khắc phục theo phòng và thiết bị',
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 8),
                const Text(
                  'Nội dung đã được duyệt. Kiểm tra điều kiện trước khi thử.',
                ),
                const SizedBox(height: 20),
                picker('Cơ sở', campusId, rows(data['campuses']), (value) {
                  campusId = value;
                  roomId = deviceId = null;
                  load();
                }, (row) => row['name'].toString()),
                picker(
                  'Phòng',
                  roomId,
                  rows(data['rooms']),
                  (value) {
                    roomId = value;
                    deviceId = null;
                    load();
                  },
                  (row) =>
                      '${row['code']} · ${row['building_name'] ?? row['name'] ?? ''}',
                ),
                picker('Thiết bị', deviceId, rows(data['devices']), (value) {
                  deviceId = value;
                  load();
                }, (row) => row['name'].toString()),
                TextField(
                  controller: search,
                  maxLength: 160,
                  onSubmitted: (_) => load(),
                  decoration: InputDecoration(
                    labelText: 'Triệu chứng',
                    hintText: 'Ví dụ: máy chiếu không lên hình',
                    border: const OutlineInputBorder(),
                    suffixIcon: IconButton(
                      tooltip: 'Tìm hướng dẫn',
                      icon: const Icon(Icons.search),
                      onPressed: load,
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                if (data['danger'] == true)
                  const Card(
                    child: Padding(
                      padding: EdgeInsets.all(16),
                      child: Text(
                        'Có dấu hiệu mất an toàn. Dừng sử dụng và báo kỹ thuật viên; không tự sửa.',
                      ),
                    ),
                  )
                else if (roomId == null)
                  const Text('Chọn phòng hoặc quét mã QR để xem hướng dẫn.')
                else if (rows(data['guides']).isEmpty)
                  const Text(
                    'Chưa có hướng dẫn đã duyệt phù hợp. Bạn vẫn có thể báo sự cố.',
                  )
                else
                  ...rows(data['guides']).map(
                    (row) => Card(
                      child: ListTile(
                        leading: const Icon(Icons.menu_book_outlined),
                        title: Text(row['title']?.toString() ?? ''),
                        subtitle: Text(row['equipment_name']?.toString() ?? ''),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: busy
                            ? null
                            : () {
                                deviceId = row['equipment_id'].toString();
                                load(guideId: row['id']);
                              },
                      ),
                    ),
                  ),
                if (roomId != null && widget.onAsk != null)
                  OutlinedButton.icon(
                    onPressed: busy ? null : ask,
                    icon: const Icon(Icons.auto_awesome),
                    label: const Text('H\u1ecfi tr\u1ee3 l\u00fd AI'),
                  ),
                if (roomId != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 16),
                    child: OutlinedButton.icon(
                      onPressed: busy ? null : report,
                      icon: const Icon(Icons.add_task),
                      label: Text(
                        deviceId == null
                            ? 'Báo sự cố tại phòng'
                            : 'Báo sự cố thiết bị này',
                      ),
                    ),
                  ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
