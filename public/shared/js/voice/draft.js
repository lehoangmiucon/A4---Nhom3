export function openDraft(root, call) {
    const data = call.draft;
    const fields = {
        campus:'Cơ sở', building:'Tòa nhà', room_code:'Phòng', device:'Thiết bị',
        issue:'Loại sự cố', symptoms:'Triệu chứng', impact:'Ảnh hưởng', steps_and_results:'Đã thử và kết quả',
    };
    const value = key => typeof data[key] === 'string' ? data[key].trim() : '';
    const notes = Object.entries(fields).filter(([key]) => value(key))
        .map(([key, label]) => label + ': ' + value(key));
    if (!value('symptoms') || !value('steps_and_results')) {
        const statements = call.history.slice(call.firstTurn).filter(row => row.role === 'user').slice(-6).map(row => row.text);
        if (statements.length) notes.push('Người dùng mô tả:\n' + statements.join('\n'));
    }
    const params = new URLSearchParams({
        voice_session:call.session,
        ai_title:(value('title') || value('issue') || 'Yêu cầu hỗ trợ kỹ thuật UTH').slice(0,180),
        ai_description:notes.join('\n').slice(0,5000),
        ai_category_id:Number.isInteger(data.category_id) ? data.category_id : '',
        room_code:value('room_code').toUpperCase(),
        voice_building:value('building'),
        voice_campus:value('campus'),
    });
    // Fragments stay out of HTTP request logs. The portal clears this after reading it.
    window.open(root + '/customer/portal#' + params, '_blank', 'noopener');
}
