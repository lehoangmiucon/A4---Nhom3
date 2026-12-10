@if($quickSelection ?? false)
    <span id="{{ $floorControlId }}-label" class="maintenance-field-label">Tầng</span>
    <div class="maintenance-floor-options" data-maintenance-floor-options role="group" aria-labelledby="{{ $floorControlId }}-label"></div>
@else
    <label for="{{ $floorControlId }}">Tầng</label>
@endif
<select id="{{ $floorControlId }}" data-maintenance-floor @if($quickSelection ?? false) hidden @endif>
    <option value="">Tất cả tầng</option>
</select>
<span id="{{ $floorControlId }}-rooms" @class(['maintenance-field-label' => $quickSelection ?? false])>Phòng cần bảo trì *</span>
@if($quickSelection ?? false)
    <div class="maintenance-picker-actions" aria-label="Chọn phòng" role="group">
        <button type="button" data-maintenance-select-visible disabled>Chọn phòng đang hiện</button>
        <button type="button" data-maintenance-clear-rooms disabled>Bỏ chọn tất cả</button>
    </div>
@endif
<div class="maintenance-room-list" data-maintenance-rooms role="group" aria-labelledby="{{ $floorControlId }}-rooms">
    @foreach($maintenanceRooms as $room)
        <label class="maintenance-room-option" data-building="{{ $room->building_id }}" data-campus="{{ $room->building->campus_id }}" data-floor="{{ $room->floor ?? 'unknown' }}" data-floor-label="{{ $room->floorLabel() }}" hidden>
            <input type="checkbox" name="room_ids[]" value="{{ $room->id }}" data-interval="{{ $room->maintenance_interval_days }}">
            <span><span data-maintenance-room-name>{{ $room->name ?: $room->code }}</span><small class="maintenance-room-floor" data-maintenance-room-location>{{ ($quickSelection ?? false) ? $room->building->name.' · '.$room->floorLabel() : $room->locationLabel() }}</small></span>
        </label>
    @endforeach
    <span class="maintenance-room-floor" data-maintenance-room-empty>Chọn tòa nhà để xem phòng.</span>
</div>
<small class="maintenance-room-floor" data-maintenance-room-count role="status" hidden></small>
