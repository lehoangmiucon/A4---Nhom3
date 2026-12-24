<section class="kb-panel">
    <h2>Thiết bị {{ $room ? 'phòng '.$room->code : 'trong phòng' }}</h2>
    @if($room)
        <form method="post" class="kb-actions" action="{{ url('/knowledge/devices') }}">@csrf
            <input type="hidden" name="campus_id" value="{{ $room->building->campus_id }}">
            <input type="hidden" name="room_id" value="{{ $room->id }}">
            <label>Danh mục<select name="category_id" required data-native-select><option value="">Chọn danh mục</option>
                @foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
            </select></label>
            <label>Tên phân biệt thiết bị<input name="name" maxlength="100" required placeholder="Ví dụ, máy chiếu phía cửa"></label>
            <button class="kb-btn primary">Thêm thiết bị</button>
        </form>
        @foreach($devices as $item)
            <form class="kb-line" method="post" action="{{ url('/knowledge/devices/'.$item->id.'/retire') }}" data-kb-retire>
                @csrf
                <input type="hidden" name="campus_id" value="{{ $room->building->campus_id }}">
                <span>{{ $item->name }} · #{{ $item->id }}</span>
                <button class="kb-btn danger">Ngừng sử dụng</button>
            </form>
        @endforeach
    @else
        <p>Chọn cơ sở và phòng ở trên để thêm thiết bị hoặc ghi nhận thay mới.</p>
    @endif
</section>
