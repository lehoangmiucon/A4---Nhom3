<form class="kb-panel kb-filters" method="get" action="{{ url()->current() }}">
    @if($ticket)<input type="hidden" name="ticket" value="{{ $ticket->id }}">@endif
    @isset($state)<input type="hidden" name="state" value="{{ $state }}">@endisset
    <label>Cơ sở
        <select name="campus_id" data-kb-campus aria-label="Cơ sở">
            <option value="">{{ isset($state) ? 'Tất cả cơ sở' : 'Chọn cơ sở' }}</option>
            @foreach($sites as $campus)
                <option value="{{ $campus->id }}" @selected($site == $campus->id)>{{ $campus->name }}</option>
            @endforeach
        </select>
    </label>
    <label>Phòng
        <select name="room_id" @disabled(!$site) data-kb-room aria-label="Phòng">
            <option value="">{{ isset($state) ? 'Tất cả phòng' : 'Chọn phòng' }}</option>
            @foreach($rooms as $item)
                <option value="{{ $item->id }}" @selected($room?->id === $item->id)>{{ $item->code }} · {{ $item->building->name }} · {{ $item->name }}</option>
            @endforeach
        </select>
    </label>
    @if(isset($device))<input type="hidden" name="equipment_id" value="{{ $device->id }}">@endif
    <label>{{ isset($state) ? 'Tìm theo tiêu đề' : 'Tìm trong phòng' }}
        <input name="q" type="search" value="{{ $q }}" maxlength="160" placeholder="Ví dụ, máy chiếu không lên hình">
    </label>
    <button class="kb-btn primary"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Tìm</button>
</form>
@if($errors->any())
    <div class="kb-note warn" role="alert">{{ $errors->first() }}</div>
@endif
@if(session('notice'))
    <div class="kb-note" role="status">{{ session('notice') }}
        @if(session('handoff')) <a href="{{ url('/customer/portal').'?knowledge_attempt='.session('handoff') }}">Mở phiếu kèm các bước đã thử →</a> @endif
    </div>
@endif
