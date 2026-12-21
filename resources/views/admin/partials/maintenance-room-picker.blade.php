<span id="{{ $floorControlId }}-label" class="maintenance-field-label">Tầng</span>
<div class="maintenance-floor-options" data-maintenance-floor-options role="group" aria-labelledby="{{ $floorControlId }}-label"></div>
<span id="{{ $floorControlId }}-rooms" class="maintenance-field-label">Phòng cần bảo trì *</span>
<div class="maintenance-picker-actions" aria-label="Chọn phòng" role="group">
    <button type="button" data-maintenance-select-visible disabled title="Chọn các phòng thuộc tòa nhà và tầng đang hiển thị">Chọn tất cả</button>
    <button type="button" data-maintenance-clear-rooms disabled>Bỏ chọn tất cả</button>
</div>
<div class="maintenance-room-list" data-maintenance-rooms role="group" aria-labelledby="{{ $floorControlId }}-rooms">
    @foreach($maintenanceRooms as $room)
        <label class="maintenance-room-option" data-building="{{ $room->building_id }}" data-campus="{{ $room->building->campus_id }}" data-floor="{{ $room->floor ?? 'unknown' }}" data-floor-label="{{ $room->floorLabel() }}" hidden>
            <input type="checkbox" name="room_ids[]" value="{{ $room->id }}" data-interval="{{ $room->maintenance_interval_days }}">
            <span><span data-maintenance-room-name>{{ $room->name ?: $room->code }}</span><small class="maintenance-room-floor" data-maintenance-room-location>{{ ($showCampus ?? false) ? $room->locationLabel() : $room->building->name.' · '.$room->floorLabel() }}</small></span>
        </label>
    @endforeach
    <span class="maintenance-room-floor" data-maintenance-room-empty>Chọn tòa nhà để xem phòng.</span>
</div>
<small class="maintenance-room-floor" data-maintenance-room-count role="status" hidden></small>
