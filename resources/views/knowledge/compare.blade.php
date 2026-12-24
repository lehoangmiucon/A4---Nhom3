<fieldset class="kb-matches" id="kb-compare">
    <legend>Đối chiếu hướng dẫn</legend>
    <p>So sánh các bước và điều kiện trên máy này. Gemini chỉ gợi ý, không tự gộp bài.</p>
    <div class="kb-actions">
        <button type="submit" class="kb-btn" formnovalidate formaction="{{ $action.'/compare' }}" name="mode" value="local">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Kiểm tra lại
        </button>
        <button type="submit" class="kb-btn" formnovalidate formaction="{{ $action.'/compare' }}" name="mode" value="gemini">
            <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i> So sánh bằng Gemini
        </button>
    </div>
    <small>Kiểm tra thông tin riêng tư trước khi gửi nội dung biểu mẫu cho Gemini. Hai nút trên không lưu thay đổi.</small>
    @if($suggestions->isEmpty())
        <input type="hidden" name="decision" value="check">
        <p>Chưa phát hiện hướng dẫn tương tự trong phạm vi thiết bị này.</p>
    @else
        <p class="kb-match-warning"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            Có {{ $suggestions->count() }} bài cần đối chiếu. Mở từng bài để xem chi tiết.</p>
        @foreach($suggestions as $option)
            @php($candidate = $option['guide'])
            <div class="kb-match">
                <details @if($loop->first) open @endif>
                    <summary>
                        #{{ $candidate->id }} · {{ $candidate->title }}
                        <small>{{ $option['exact'] ? 'Trùng cách sửa và phạm vi' : ($option['same'] ? 'Cùng cách sửa, khác phạm vi' : 'Có thể cùng cách sửa') }}</small>
                        @if($option['ai'])<span class="kb-tag">Gemini đề xuất</span>@endif
                    </summary>
                    <p>{{ $candidate->room?->code }} · {{ $candidate->device?->name }} · Bản {{ $candidate->version }}</p>
                    <p>{{ $candidate->compatible ? 'Dùng chung cho thiết bị cùng loại trong cơ sở' : 'Chỉ áp dụng cho máy này' }}</p>
                    <h3>Điều kiện</h3><p>{{ $candidate->conditions }}</p>
                    <ol>@foreach($candidate->steps as $step)<li>{{ $step }}</li>@endforeach</ol>
                    <h3>Kiểm tra kết quả</h3><p>{{ $candidate->verification }}</p>
                    <a href="{{ $related($candidate->id) }}&amp;state=published" target="_blank" rel="noopener">Mở bài để cập nhật phiên bản ↗</a>
                </details>
                @if($review->status === 'in_review')
                    <label class="kb-choice"><input type="radio" name="decision" required value="{{ $candidate->id }}"> Gộp vào bài #{{ $candidate->id }}</label>
                @endif
            </div>
        @endforeach
        @if($review->status === 'in_review')
            <label class="kb-choice"><input type="radio" name="decision" required value="separate"> Xuất bản riêng vì cách sửa hoặc phạm vi khác</label>
            <small>Khi gộp, bài đích giữ nguyên nội dung và phạm vi. Ca này được ghi nhận thêm vào lịch sử, có thể tìm theo triệu chứng vừa duyệt.</small>
        @endif
    @endif
</fieldset>
