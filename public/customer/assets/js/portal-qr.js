(() => {
    const fragment = new URLSearchParams(window.location.hash.slice(1));
    const voice = fragment.has("voice_session");
    const params = voice ? fragment : new URLSearchParams(window.location.search);
    const appUrl = (window.HELPDESK_CONFIG?.appUrl || "/").replace(/\/+$/, "");
    const locationCard = document.querySelector(".report-location");
    if (!locationCard) return;

    const campusSelect = locationCard.querySelector("#report-campus");
    const buildingSelect = locationCard.querySelector("#building");
    const floorSelect = locationCard.querySelector("#report-floor");
    const roomSelect = locationCard.querySelector("#room");
    const buildingCode = locationCard.querySelector("#building-code");
    const campusId = locationCard.querySelector("#campus-id");
    const roomId = locationCard.querySelector("#room-id");
    const roomCode = locationCard.querySelector("#room-code");
    const roomContext = locationCard.querySelector("#room-context");
    const roomInstruction = locationCard.querySelector("#room-instruction");

    const unknownFloor = "unknown";
    const campusKey = (building) => String(building.campus_id ?? "unassigned");
    const floorKey = (room) => String(room.floor ?? unknownFloor);
    const floorLabel = (floor) => {
        if (floor === unknownFloor) return "Chưa khai báo tầng";
        if (floor === "0") return "Tầng trệt";
        return `Tầng ${floor}`;
    };

    const fillSelect = (select, placeholder, options, selected = "") => {
        select.replaceChildren(
            new Option(placeholder, ""),
            ...options.map(([value, label]) => new Option(label, value)),
        );
        select.value = options.some(([value]) => value === selected) ? selected : "";
        select.disabled = options.length === 0;
    };

    const showRoomMessage = (message, isError = false) => {
        roomContext.textContent = message;
        roomContext.hidden = !message;
        roomContext.classList.toggle("is-error", isError);
    };

    const campuses = new Map();
    const buildings = new Map();
    let rooms = [];

    const syncSelectedRoom = () => {
        const room = rooms.find((item) => String(item.id) === roomSelect.value);
        roomId.value = room ? String(room.id) : "";
        roomCode.value = room ? room.qr_code || room.code : "";
        showRoomMessage(room ? `${floorLabel(floorKey(room))} · Mã phòng ${room.code}` : "");
    };

    const fillRooms = (selectedRoomId = "") => {
        const building = buildings.get(buildingSelect.value);
        const floor = floorSelect.value;
        const options = (building?.rooms ?? [])
            .filter((room) => !floor || floorKey(room) === floor)
            .map((room) => [String(room.id), `${room.code} · ${room.name || room.code}`]);

        fillSelect(roomSelect, building ? "Chọn phòng học" : "Chọn tòa nhà trước", options, selectedRoomId);
        syncSelectedRoom();
    };

    const fillFloors = (selectedFloor = "", selectedRoomId = "") => {
        const building = buildings.get(buildingSelect.value);
        buildingCode.value = building?.code ?? "";
        const floors = [...new Set((building?.rooms ?? []).map(floorKey))];
        floors.sort((a, b) => {
            if (a === unknownFloor) return 1;
            if (b === unknownFloor) return -1;
            return Number(a) - Number(b);
        });
        fillSelect(
            floorSelect,
            building ? "Tất cả tầng" : "Chọn tòa nhà trước",
            floors.map((floor) => [floor, floorLabel(floor)]),
            selectedFloor,
        );
        fillRooms(selectedRoomId);
    };

    const fillBuildings = (selectedBuildingId = "", selectedFloor = "", selectedRoomId = "") => {
        const campus = campusSelect.value;
        campusId.value = campus === "unassigned" ? "" : campus;
        const options = [...buildings]
            .filter(([, building]) => campusKey(building) === campus)
            .sort(([, a], [, b]) => a.code.localeCompare(b.code, "vi", { numeric: true }))
            .map(([id, building]) => [id, building.name || building.code]);
        fillSelect(buildingSelect, campus ? "Chọn tòa nhà" : "Chọn cơ sở trước", options, selectedBuildingId);
        fillFloors(selectedFloor, selectedRoomId);
    };

    campusSelect.addEventListener("change", () => fillBuildings());
    buildingSelect.addEventListener("change", () => fillFloors());
    floorSelect.addEventListener("change", () => fillRooms(roomSelect.value));
    roomSelect.addEventListener("change", syncSelectedRoom);

    const lockQrLocation = (room) => {
        const { building } = room;
        const campus = campusKey(building);
        const floor = floorKey(room);
        campusSelect.value = campus;
        fillBuildings(String(building.id), floor, String(room.id));

        for (const select of [campusSelect, buildingSelect, floorSelect, roomSelect]) {
            select.disabled = true;
            select.classList.add("qr-prefilled");
        }

        locationCard.querySelector("#qr-location-name").textContent =
            [campuses.get(campus), building.name, floorLabel(floor), room.name || room.code].join(" · ");
        locationCard.querySelector("#qr-detected").hidden = false;
        locationCard.classList.add("is-qr");
        locationCard.querySelector("h3").textContent = "Vị trí nhận diện từ mã QR";
        locationCard.querySelector(".report-location-heading p").textContent =
            "Cơ sở, tòa nhà, tầng và phòng đã được điền tự động.";
        roomInstruction.hidden = true;
    };

    const applyAiDraft = () => {
        if (voice) {
            const session = document.createElement("input");
            session.type = "hidden";
            session.name = "voice_session";
            session.value = params.get("voice_session");
            locationCard.closest("form").append(session);
            window.history.replaceState(null, "", window.location.pathname + window.location.search);
        }
        const title = params.get("ai_title");
        const description = params.get("ai_description");
        const category = params.get("ai_category_id");
        const titleInput = document.querySelector("#title");
        const descriptionInput = document.querySelector("#description");
        const categorySelect = document.querySelector("#category_id");
        if (title && titleInput) titleInput.value = title.slice(0, 180);
        if (description && descriptionInput) descriptionInput.value = description.slice(0, 5000);
        if (category && categorySelect && [...categorySelect.options].some((option) => option.value === category)) {
            categorySelect.value = category;
        }
    };

    const findQrRoom = (id, code) => {
        const exactMatch =
            (id && rooms.find((room) => String(room.id) === id)) ||
            (code && rooms.find((room) => room.qr_code === code));
        if (exactMatch || !code) return exactMatch;

        const campus = params.get("campus_id");
        const building = params.get("building_code");
        const matches = rooms.filter((room) =>
            room.code === code &&
            (!campus || campusKey(room.building) === campus) &&
            (!building || room.building.code === building),
        );
        return matches.length === 1 ? matches[0] : null;
    };

    applyAiDraft();
    fetch(new URL(`${appUrl}/api/rooms`, window.location.origin), {
        headers: { Accept: "application/json" },
        credentials: "same-origin",
    })
        .then((response) => {
            if (!response.ok) throw new Error("Không tải được danh sách phòng.");
            return response.json();
        })
        .then((payload) => {
            rooms = Array.isArray(payload.data) ? payload.data.filter((room) => room.building?.id != null) : [];
            for (const room of rooms) {
                const { building } = room;
                const id = String(building.id);
                if (!buildings.has(id)) {
                    buildings.set(id, { ...building, rooms: [] });
                    campuses.set(campusKey(building), building.campus?.name || "Chưa gán cơ sở");
                }
                buildings.get(id).rooms.push(room);
            }

            const campusOptions = [...campuses].sort(([idA, a], [idB, b]) => {
                if (idA === "unassigned") return 1;
                if (idB === "unassigned") return -1;
                return a.localeCompare(b, "vi", { numeric: true });
            });
            fillSelect(campusSelect, campuses.size ? "Chọn cơ sở" : "Chưa có phòng học", campusOptions);

            const requestedId = params.get("room_id");
            const requestedCode = params.get("room_code") || params.get("room");
            if (voice) {
                const normalize = value => String(value || "").toLowerCase().replace(/^(cơ sở|tòa nhà|tòa|phòng)\s*/, "").replace(/\s+/g, "");
                const candidates = rooms.filter(room => requestedCode && normalize(room.code) === normalize(requestedCode));
                const matches = candidates.length < 2 ? candidates : candidates.filter(({ building }) =>
                    (!params.get("voice_building") || [building.code, building.name].some(value => normalize(value) === normalize(params.get("voice_building")))) &&
                    (!params.get("voice_campus") || normalize(building.campus?.name) === normalize(params.get("voice_campus")))
                );
                if (matches.length === 1) {
                    const room = matches[0];
                    campusSelect.value = campusKey(room.building);
                    fillBuildings(String(room.building.id), floorKey(room), String(room.id));
                } else {
                    roomInstruction.textContent = "Vui lòng chọn vị trí và kiểm tra bản nháp trước khi gửi.";
                }
                return;
            }
            const qrRoom = findQrRoom(requestedId, requestedCode);
            if (qrRoom) {
                lockQrLocation(qrRoom);
            } else if (requestedId || requestedCode) {
                roomInstruction.textContent =
                    "Không tìm thấy phòng từ mã QR. Vui lòng chọn vị trí trong danh sách.";
            }
        })
        .catch(() => {
            fillSelect(campusSelect, "Không tải được danh sách cơ sở", []);
            showRoomMessage("Không tải được danh sách phòng. Vui lòng tải lại trang.", true);
        });
})();
