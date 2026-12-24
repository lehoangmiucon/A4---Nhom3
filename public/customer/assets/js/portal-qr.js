(async () => {
    const fragment = new URLSearchParams(window.location.hash.slice(1));
    const aiDraft = fragment.has("voice_session") || fragment.has("ai_conversation_id");
    const params = aiDraft ? fragment : new URLSearchParams(window.location.search);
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
    const reportForm = locationCard.closest("form");
    const fromKnowledge = locationCard.dataset.knowledgeLocation === "1";
    const knowledgeDevice = reportForm.elements?.namedItem("equipment_id");
    const knowledgeLink = document.querySelector('.role-nav a[href$="/knowledge"], .role-nav a[href*="/knowledge?"]');
    const syncKnowledgeDevice = () => {
        if (!knowledgeDevice) return;
        knowledgeDevice.disabled = roomId.value !== knowledgeDevice.dataset.knowledgeRoom
            || reportForm.elements.namedItem("category_id").value !== knowledgeDevice.dataset.knowledgeCategory;
    };
    if (knowledgeDevice) {
        reportForm.elements.namedItem("category_id").addEventListener("change", syncKnowledgeDevice);
        syncKnowledgeDevice();
    }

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
    let voiceRoomId;
    let draftRoomCode;
    let refreshPreview;

    const matchesCode = (room, code) => Boolean(code) &&
        (room.qr_code === code || room.code?.toUpperCase() === code.trim().toUpperCase());

    const syncSelectedRoom = () => {
        const room = rooms.find((item) => String(item.id) === roomSelect.value);
        roomId.value = room ? String(room.id) : "";
        roomCode.value = room ? room.qr_code || room.code : "";
        syncKnowledgeDevice();
        if (knowledgeLink?.href) {
            const target = new URL(knowledgeLink.href);
            if (room) target.searchParams.set("room_id", roomId.value);
            else target.searchParams.delete("room_id");
            knowledgeLink.href = target.href;
        }
        refreshPreview?.(room);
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

    locationCard.addEventListener("change", () => {
        if (voiceRoomId) {
            roomInstruction.textContent = "Vui lòng kiểm tra lại vị trí đã thay đổi trước khi gửi.";
            voiceRoomId = null;
        }
    });
    campusSelect.addEventListener("change", () => fillBuildings());
    buildingSelect.addEventListener("change", () => fillFloors());
    floorSelect.addEventListener("change", () => fillRooms(roomSelect.value));
    roomSelect.addEventListener("change", syncSelectedRoom);

    let requestedSessionRoom;
    const heading = locationCard.querySelector("h3");
    const help = locationCard.querySelector(".report-location-heading p");
    const manualTitle = heading.textContent;
    const manualHelp = help.textContent;
    const selectSessionRoom = () => {
        const room = rooms.find(item => String(item.id) === requestedSessionRoom);
        locationCard.classList.remove("is-qr");
        locationCard.querySelector("#qr-detected").hidden = true;
        heading.textContent = manualTitle;
        help.textContent = manualHelp;
        roomInstruction.hidden = false;
        for (const select of [campusSelect, buildingSelect, floorSelect, roomSelect]) {
            select.classList.remove("qr-prefilled");
        }
        campusSelect.disabled = !campuses.size;
        campusSelect.value = room ? campusKey(room.building) : "";
        if (room) fillBuildings(String(room.building.id), floorKey(room), String(room.id));
        else {
            fillBuildings();
            showRoomMessage("Phòng trong phiên không còn khả dụng. Vui lòng chọn lại vị trí.", true);
        }
    };
    document.addEventListener("helpdesk:select-room", event => {
        if (aiDraft || !event.detail?.roomId) return;
        requestedSessionRoom = String(event.detail.roomId);
        if (rooms.length) selectSessionRoom();
    });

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
        locationCard.querySelector("h3").textContent = fromKnowledge ? "Vị trí từ Kho tri thức" : "Vị trí nhận diện từ mã QR";
        locationCard.querySelector(".report-location-heading p").textContent =
            "Cơ sở, tòa nhà, tầng và phòng đã được điền tự động.";
        roomInstruction.hidden = true;
    };

    const normalizeText = text => (text || "").trim().replace(/\s+/gu, " ");
    const draftCategory = (select) => {
        const local = params.get("ai_category_id");
        if (!aiDraft) return local;
        // An interrupted call can carry a newer brief in the fragment. Never
        // mix that report with the saved category of a different issue.
        const saved = ["ai_title", "ai_description"].every(field =>
            normalizeText(params.get(field)) === normalizeText(savedDraft[field]));
        if (saved) return String(savedDraft.ai_category_id ?? "");
        const device = params.get("ai_description")?.match(/^Thiết bị:[ \t]*(.+)$/imu)?.[1];
        if (device) {
            const label = normalizeText(device).toLocaleLowerCase("vi");
            const matches = [...select.options].filter(option => option.value &&
                normalizeText(option.textContent).toLocaleLowerCase("vi") === label);
            if (matches.length === 1) return matches[0].value;
        }
        return local;
    };

    const applyAiDraft = () => {
        if (aiDraft) {
            const session = document.createElement("input");
            session.type = "hidden";
            session.name = params.has("voice_session") ? "voice_session" : "ai_conversation_id";
            session.value = params.get(session.name);
            reportForm.append(session);
            reportForm.dataset.successRedirect = "/customer/tickets?open_chat=history";
            document.querySelector(".report-card-heading p").textContent =
                "Kiểm tra vị trí và nội dung trợ lý đã điền. Bạn có thể chỉnh sửa trước khi gửi.";
            // The explicit submit button is the reporter's confirmation. Never
            // check a consent box or submit a draft on the reporter's behalf.
            reportForm.querySelector(".report-consent").remove();
            submit.querySelector("span").textContent = "Xác nhận và gửi báo cáo";
            window.history.replaceState(null, "", window.location.pathname + window.location.search);
        }
        const description = params.get("ai_description");
        let title = params.get("ai_title");
        if (!title && description && params.has("voice_session")) {
            // A local-only voice brief may have no title. Use its own first
            // facts rather than pulling in the title from an older server turn.
            const device = description.match(/^Thiết bị:[ \t]*(.+)$/imu)?.[1];
            const issue = description.match(/^Sự cố:[ \t]*(.+)$/imu)?.[1];
            title = [device, issue].filter(Boolean).join(" — ") || description.split("\n")[0];
        }
        const titleInput = document.querySelector("#title");
        const descriptionInput = document.querySelector("#description");
        const categorySelect = document.querySelector("#category_id");
        const category = draftCategory(categorySelect);
        if (title && titleInput && !titleInput.value) titleInput.value = title.slice(0, 180);
        if (description && descriptionInput && !descriptionInput.value) descriptionInput.value = description.slice(0, 5000);
        if (category && categorySelect && !categorySelect.value && [...categorySelect.options].some((option) => option.value === category)) {
            categorySelect.value = category;
            categorySelect.dispatchEvent(new Event("change", { bubbles: true }));
        }
        if (aiDraft && !categorySelect.value) {
            const hint = document.getElementById("category-hint");
            hint.hidden = false;
            categorySelect.addEventListener("change", () => { hint.hidden = !!categorySelect.value; });
        }
    };

    const findQrRoom = (id, code) => {
        if (!id && !code) return null;
        const campus = params.get("campus_id");
        const building = params.get("building_code");
        const matches = rooms.filter((room) =>
            (!id || String(room.id) === id) &&
            (!code || matchesCode(room, code)) &&
            (!campus || campusKey(room.building) === campus) &&
            (!building || room.building.code === building),
        );
        return matches.length === 1 ? matches[0] : null;
    };

    const retry = document.getElementById("report-retry");
    // Only retry reads, on demand. Keep the current form, file selection and session.
    const readJson = async (path, label) => {
        while (true) {
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 15000);
            try {
                const response = await fetch(path, {
                    headers: { Accept: "application/json" }, credentials: "same-origin",
                    cache: "no-store", signal: controller.signal,
                });
                if (response.redirected || [401, 403, 404, 409, 419, 422].includes(response.status)) {
                    throw Object.assign(new Error(), { permanent: true });
                }
                if (response.ok) return await response.json();
            } catch (error) {
                if (error.permanent) throw error;
            } finally {
                clearTimeout(timeout);
            }
            showRoomMessage("Không tải được " + label + ". Bạn có thể thử lại mà không mất nội dung đã nhập.", true);
            retry.hidden = false;
            await new Promise(resolve => retry.addEventListener("click", resolve, { once: true }));
            retry.hidden = true;
            showRoomMessage("Đang tải " + label + "…");
        }
    };
    let savedDraft;
    const submit = reportForm.querySelector('[type="submit"]');
    reportForm.dataset.locationLoading = "true";
    submit.disabled = true;
    if (aiDraft) {
        const key = params.has("voice_session") ? "voice_session" : "ai_conversation_id";
        const search = new URLSearchParams({ [key]: params.get(key) });
        try {
            const draft = await readJson(appUrl + "/api/chat/assistant/draft?" + search, "bản nháp");
            savedDraft = draft;
            voiceRoomId = draft.voice_room_id;
            draftRoomCode = draft.room_code;
            if (params.has("voice_session") && params.has("expected_room_id")) {
                const expected = params.get("expected_room_id");
                if (!expected || String(voiceRoomId) !== expected) voiceRoomId = null;
            }
            for (const [field, value] of Object.entries(draft)) {
                if (field === "ai_category_id") continue;
                if (value && (!params.has("voice_session") || !params.has(field))) params.set(field, value);
            }
        } catch {
            showRoomMessage("Không tải được phiên hỗ trợ. Hãy kiểm tra kết nối và mở lại bản nháp từ phiên đang hoạt động.", true);
            return;
        }
    }
    applyAiDraft();
    if (savedDraft?.ai_summary) {
        const preview = document.getElementById("incident-preview");
        const include = preview.querySelector("input");
        const title = reportForm.elements.namedItem("title");
        const description = reportForm.elements.namedItem("description");
        const category = reportForm.elements.namedItem("category_id");
        const mentionedRooms = [...savedDraft.ai_summary.matchAll(/\b(?:phòng|room)\s+([a-z]{1,3}\d{2,4}[a-z]?)\b/giu)];
        refreshPreview = (room) => {
            const matches = normalizeText(title.value) === normalizeText(savedDraft.ai_title)
                && normalizeText(description.value) === normalizeText(savedDraft.ai_description)
                && (!savedDraft.ai_category_id || category.value === String(savedDraft.ai_category_id))
                && (savedDraft.voice_room_id === undefined || (savedDraft.voice_room_id != null
                    && String(savedDraft.voice_room_id) === String(room?.id)))
                && (!draftRoomCode || (room && matchesCode(room, draftRoomCode)))
                && mentionedRooms.every(match => room?.code?.toUpperCase() === match[1].toUpperCase());
            preview.hidden = include.disabled = !matches;
        };
        include.value = savedDraft.ai_summary;
        include.checked = true;
        preview.querySelector(".incident-text").textContent = savedDraft.ai_summary;
        const update = () => refreshPreview(rooms.find(room => String(room.id) === roomId.value));
        for (const field of [title, description, category]) field.addEventListener("input", update);
        category.addEventListener("change", update);
        refreshPreview();
    }
    readJson(appUrl + "/api/rooms", "danh sách phòng")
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
            if (!rooms.length) {
                showRoomMessage("Chưa có phòng để chọn. Vui lòng liên hệ bộ phận hỗ trợ.", true);
                return;
            }
            const requestedId = knowledgeDevice?.dataset.knowledgeRoom || params.get("room_id");
            const requestedCode = knowledgeDevice ? null : (params.get("room_code") || params.get("room"));
            if (aiDraft) {
                if (voiceRoomId !== undefined) {
                    const room = rooms.find(item => String(item.id) === String(voiceRoomId) && item.code === draftRoomCode);
                    if (room) {
                        campusSelect.value = campusKey(room.building);
                        fillBuildings(String(room.building.id), floorKey(room), String(room.id));
                        roomInstruction.textContent = "Đã điền vị trí bạn xác nhận với trợ lý. Bạn có thể chỉnh lại trước khi gửi.";
                        locationCard.querySelector(".report-location-heading p").textContent =
                            "Kiểm tra cơ sở, tòa nhà, tầng và phòng trước khi gửi.";
                    } else {
                        roomInstruction.textContent = "Chưa xác nhận được vị trí. Vui lòng chọn phòng cần hỗ trợ.";
                    }
                    return;
                }
                const normalize = value => String(value || "").toLowerCase().replace(/^(cơ sở|tòa nhà|tòa|phòng)\s*/, "").replace(/\s+/g, "");
                const candidates = rooms.filter(room => matchesCode(room, draftRoomCode));
                const matches = candidates.filter(({ building }) =>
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
            if (requestedSessionRoom) return selectSessionRoom();
            const qrRoom = findQrRoom(requestedId, requestedCode);
            if (qrRoom) {
                lockQrLocation(qrRoom);
            } else if (requestedId || requestedCode) {
                roomInstruction.textContent = fromKnowledge
                    ? "Không tìm thấy phòng từ Kho tri thức. Vui lòng chọn lại vị trí trước khi gửi."
                    : "Không tìm thấy phòng từ mã QR. Vui lòng chọn vị trí trong danh sách.";
            }
        })
        .then(() => {
            if (rooms.length) {
                delete reportForm.dataset.locationLoading;
                submit.disabled = false;
            }
        })
        .catch(() => {
            fillSelect(campusSelect, "Không tải được danh sách cơ sở", []);
            showRoomMessage("Không tải được danh sách phòng. Vui lòng tải lại trang.", true);
        });
})();
