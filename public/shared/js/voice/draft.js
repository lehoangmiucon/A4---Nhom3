export function makeBrief(args) {
    const fields = {
        device: 'Thiết bị',
        issue: 'Sự cố', symptoms: 'Triệu chứng', impact: 'Ảnh hưởng', steps_and_results: 'Đã thử và kết quả',
    };
    const value = (key, limit) => typeof args[key] === 'string' ? args[key].trim().slice(0, limit) : '';
    const notes = [];
    for (const [key, label] of Object.entries(fields)) {
        const text = value(key, key === 'steps_and_results' ? 600 : 130);
        if (text) notes.push(label + ': ' + text);
    }
    return {
        title: value('title', 180) || value('issue', 180),
        summary: typeof args.summary === 'string' && args.summary.length <= 360 ? args.summary.trim() : '',
        description: notes.join('\n').slice(0, 1600),
        category_id: Number.isSafeInteger(args.category_id) && args.category_id > 0 ? args.category_id : null,
    };
}

export function openDraft(root, call, navigate = url => window.open(url, '_blank', 'noopener')) {
    const params = new URLSearchParams({ voice_session: call.session });
    // Never substitute a previous room if the final update did not sync.
    params.set('expected_room_id', call.roomId ?? '');
    // Prefer the saved report. Never append unrelated turns to the description.
    // Carry any local-only information in the fragment if synchronization failed.
    if (call.unsaved || call.brief !== call.savedBrief) {
        const brief = call.brief || {};
        const description = brief.description || call.statements.find(text => text.trim()) || '';
        params.set('ai_title', brief.title || '');
        params.set('ai_description', description.slice(0, 5000));
        params.set('ai_category_id', brief.category_id || '');
    }
    navigate(root + '/customer/portal#' + params);
}
