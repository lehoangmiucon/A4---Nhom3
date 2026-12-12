import 'dart:math' as math;

import 'package:flutter/material.dart';

class HelpdeskSelectField<T> extends FormField<T> {
  HelpdeskSelectField({
    super.key,
    super.initialValue,
    required this.items,
    required this.onChanged,
    this.decoration = const InputDecoration(),
    this.hint,
    this.disabledHint,
  }) : super(
         enabled: onChanged != null && items.isNotEmpty,
         builder: (field) =>
             (field as _HelpdeskSelectFieldState<T>).buildField(),
       );

  final List<DropdownMenuItem<T>> items;
  final ValueChanged<T?>? onChanged;
  final InputDecoration decoration;
  final Widget? hint;
  final Widget? disabledHint;

  @override
  FormFieldState<T> createState() => _HelpdeskSelectFieldState<T>();
}

class _HelpdeskSelectFieldState<T> extends FormFieldState<T> {
  static const _screenInset = 12.0;

  @override
  HelpdeskSelectField<T> get widget => super.widget as HelpdeskSelectField<T>;

  bool _open = false;
  bool _focused = false;

  @override
  void didUpdateWidget(covariant HelpdeskSelectField<T> oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.initialValue != widget.initialValue) {
      setValue(widget.initialValue);
    }
  }

  Future<void> _showOptions(BuildContext anchorContext) async {
    if (_open) return;

    final box = anchorContext.findRenderObject() as RenderBox;
    final overlay =
        Navigator.of(context).overlay!.context.findRenderObject() as RenderBox;
    final anchor = box.localToGlobal(Offset.zero, ancestor: overlay) & box.size;
    final safeArea = MediaQuery.paddingOf(context);
    final leftEdge = safeArea.left + _screenInset;
    final rightEdge = overlay.size.width - safeArea.right - _screenInset;
    final availableWidth = rightEdge - leftEdge;
    if (availableWidth <= 0) return;

    final width = math.min(anchor.width, availableWidth);
    final left = anchor.left.clamp(leftEdge, rightEdge - width).toDouble();
    final colors = Theme.of(context).colorScheme;
    final shape = RoundedRectangleBorder(
      borderRadius: BorderRadius.circular(16),
      side: BorderSide(color: colors.outlineVariant),
    );

    setState(() => _open = true);
    DropdownMenuItem<T>? picked;
    try {
      picked = await showMenu<DropdownMenuItem<T>>(
        context: context,
        position: RelativeRect.fromSize(
          Rect.fromLTWH(left, anchor.bottom + 6, width, 0),
          overlay.size,
        ),
        constraints: BoxConstraints(
          minWidth: width,
          maxWidth: width,
          maxHeight: 350,
        ),
        color: colors.surface,
        surfaceTintColor: Colors.transparent,
        shape: shape,
        clipBehavior: Clip.antiAlias,
        elevation: 8,
        menuPadding: const EdgeInsets.all(6),
        items: [
          for (final item in widget.items)
            PopupMenuItem(
              value: item,
              enabled: item.enabled,
              padding: EdgeInsets.zero,
              child: _option(item.child, item.value == value, colors),
            ),
        ],
      );
    } finally {
      if (mounted) setState(() => _open = false);
    }

    if (!mounted || picked == null) return;
    picked.onTap?.call();
    if (!mounted) return;
    didChange(picked.value);
    widget.onChanged?.call(picked.value);
  }

  Widget _option(Widget child, bool selected, ColorScheme colors) {
    final textColor = selected ? colors.primary : colors.onSurface;
    return Semantics(
      selected: selected,
      child: Ink(
        decoration: BoxDecoration(
          color: selected ? colors.primary.withValues(alpha: .12) : null,
          borderRadius: BorderRadius.circular(10),
        ),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
            child: Row(
              children: [
                Expanded(
                  child: DefaultTextStyle.merge(
                    overflow: TextOverflow.ellipsis,
                    maxLines: 2,
                    style: TextStyle(
                      color: textColor,
                      fontSize: 14,
                      fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                    ),
                    child: child,
                  ),
                ),
                if (selected) ...[
                  const SizedBox(width: 6),
                  Icon(Icons.check_rounded, size: 18, color: textColor),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget buildField() {
    final colors = Theme.of(context).colorScheme;
    final selected = widget.items
        .where((item) => item.value == value)
        .firstOrNull;
    final enabled = widget.enabled;
    final content =
        selected?.child ??
        (enabled ? widget.hint : widget.disabledHint ?? widget.hint);
    return Builder(
      builder: (anchorContext) => Semantics(
        button: true,
        expanded: _open,
        enabled: enabled,
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: enabled ? () => _showOptions(anchorContext) : null,
          onFocusChange: (focused) => setState(() => _focused = focused),
          child: InputDecorator(
            decoration: widget.decoration.copyWith(
              enabled: enabled,
              errorText: errorText,
            ),
            isEmpty: content == null,
            isFocused: _open || _focused,
            child: Row(
              children: [
                Expanded(
                  child: DefaultTextStyle.merge(
                    overflow: TextOverflow.ellipsis,
                    maxLines: 1,
                    style: TextStyle(
                      color: selected == null || !enabled
                          ? colors.onSurfaceVariant
                          : colors.onSurface,
                      fontSize: 14,
                      fontWeight: selected == null
                          ? FontWeight.w400
                          : FontWeight.w600,
                    ),
                    child: content ?? const SizedBox.shrink(),
                  ),
                ),
                const SizedBox(width: 6),
                Icon(
                  _open ? Icons.expand_less_rounded : Icons.expand_more_rounded,
                  size: 21,
                  color: _open ? colors.primary : colors.onSurfaceVariant,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
