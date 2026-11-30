import 'package:flutter/material.dart';

class ChatImageViewer extends StatefulWidget {
  const ChatImageViewer({
    super.key,
    required this.urls,
    required this.headers,
    required this.initialIndex,
  });

  final List<String> urls;
  final Map<String, String> headers;
  final int initialIndex;

  @override
  State<ChatImageViewer> createState() => _ChatImageViewerState();
}

class _ChatImageViewerState extends State<ChatImageViewer> {
  late final PageController pages;
  late final List<TransformationController> transforms;
  late int index;
  bool zoomed = false;

  @override
  void initState() {
    super.initState();
    index = widget.initialIndex;
    pages = PageController(initialPage: index);
    transforms = List.generate(
      widget.urls.length,
      (_) => TransformationController(),
    );
  }

  @override
  void dispose() {
    pages.dispose();
    for (final controller in transforms) {
      controller.dispose();
    }
    super.dispose();
  }

  void zoom(double amount) {
    final scale = (transforms[index].value.getMaxScaleOnAxis() + amount).clamp(
      1.0,
      5.0,
    );
    final size = MediaQuery.sizeOf(context);
    transforms[index].value = Matrix4.identity()
      ..translateByDouble(
        -size.width * (scale - 1) / 2,
        -size.height * (scale - 1) / 2,
        0,
        1,
      )
      ..scaleByDouble(scale, scale, 1, 1);
    setState(() => zoomed = scale > 1.01);
  }

  void reset() {
    transforms[index].value = Matrix4.identity();
    setState(() => zoomed = false);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      leading: IconButton(
        tooltip: 'Đóng ảnh',
        icon: const Icon(Icons.close),
        onPressed: () => Navigator.pop(context),
      ),
      title: Text(
        'Ảnh ${index + 1} / ${widget.urls.length}',
        style: TextStyle(color: Theme.of(context).colorScheme.onSurface),
      ),
    ),
    body: SafeArea(
      child: Column(
        children: [
          Expanded(
            child: PageView.builder(
              controller: pages,
              physics: zoomed ? const NeverScrollableScrollPhysics() : null,
              itemCount: widget.urls.length,
              onPageChanged: (value) {
                transforms[index].value = Matrix4.identity();
                setState(() {
                  index = value;
                  zoomed = false;
                });
              },
              itemBuilder: (context, page) => LayoutBuilder(
                builder: (context, constraints) => GestureDetector(
                  onDoubleTap: () => zoomed ? reset() : zoom(1),
                  child: InteractiveViewer(
                    transformationController: transforms[page],
                    minScale: 1,
                    maxScale: 5,
                    onInteractionEnd: (_) => setState(
                      () => zoomed =
                          transforms[index].value.getMaxScaleOnAxis() > 1.01,
                    ),
                    child: SizedBox(
                      width: constraints.maxWidth,
                      height: constraints.maxHeight,
                      child: Image.network(
                        widget.urls[page],
                        headers: widget.headers,
                        fit: BoxFit.contain,
                        loadingBuilder: (context, child, progress) =>
                            progress == null
                            ? child
                            : const Center(child: CircularProgressIndicator()),
                        errorBuilder: (_, _, _) => Center(
                          child: Text(
                            'Không tải được ảnh. Vui lòng mở lại để thử lại.',
                            textAlign: TextAlign.center,
                            style: TextStyle(
                              color: Theme.of(context).colorScheme.onSurface,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              IconButton(
                tooltip: 'Ảnh trước',
                color: Theme.of(context).colorScheme.onSurface,
                disabledColor: Theme.of(context).disabledColor,
                onPressed: index > 0 ? () => pages.jumpToPage(index - 1) : null,
                icon: const Icon(Icons.chevron_left),
              ),
              Text(
                'Chụm để zoom · Vuốt để đổi ảnh',
                style: TextStyle(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                  fontSize: 12,
                ),
              ),
              IconButton(
                tooltip: 'Ảnh tiếp theo',
                color: Theme.of(context).colorScheme.onSurface,
                disabledColor: Theme.of(context).disabledColor,
                onPressed: index < widget.urls.length - 1
                    ? () => pages.jumpToPage(index + 1)
                    : null,
                icon: const Icon(Icons.chevron_right),
              ),
            ],
          ),
        ],
      ),
    ),
  );
}
