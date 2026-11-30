(() => {
    let dialog, photo, viewport, counter, status, previous, next, thumbs;
    let sources = [], index = 0, zoom = 1, generation = 0;
    const button = (label, text, action) => {
        const element = document.createElement('button');
        element.type = 'button'; element.setAttribute('aria-label', label); element.title = label;
        element.textContent = text; element.addEventListener('click', action);
        return element;
    };
    const sizePhoto = () => {
        if (!photo.naturalWidth) return;
        const fit = Math.min((viewport.clientWidth - 16) / photo.naturalWidth,
            (viewport.clientHeight - 16) / photo.naturalHeight, 1);
        photo.style.width = `${Math.max(1, photo.naturalWidth * fit * zoom)}px`;
        photo.style.height = `${Math.max(1, photo.naturalHeight * fit * zoom)}px`;
    };
    const setZoom = (value, point) => {
        const before = photo.getBoundingClientRect();
        const anchor = point && before.width && before.height
            ? { x: (point.x - before.left) / before.width, y: (point.y - before.top) / before.height }
            : null;
        zoom = Math.max(1, Math.min(5, value));
        viewport.classList.toggle('zoomed', zoom > 1);
        sizePhoto();
        if (zoom === 1) { viewport.scrollTop = 0; viewport.scrollLeft = 0; }
        else if (anchor) {
            const after = photo.getBoundingClientRect();
            viewport.scrollLeft += after.left + anchor.x * after.width - point.x;
            viewport.scrollTop += after.top + anchor.y * after.height - point.y;
        }
    };
    const show = position => {
        index = Math.max(0, Math.min(sources.length - 1, position));
        const version = ++generation;
        counter.textContent = `Ảnh ${index + 1} / ${sources.length}`;
        previous.disabled = index === 0; next.disabled = index === sources.length - 1;
        thumbs.querySelectorAll('button').forEach((item, i) => item.setAttribute('aria-current', String(i === index)));
        status.textContent = 'Đang tải ảnh…'; photo.hidden = true;
        photo.onload = () => { if (version !== generation) return; photo.hidden = false; status.textContent = ''; setZoom(1); };
        photo.onerror = () => { if (version !== generation) return; status.textContent = 'Không tải được ảnh. Đóng và mở lại để thử lại.'; };
        photo.src = sources[index];
        setZoom(1);
    };
    const create = () => {
        dialog = document.createElement('dialog'); dialog.className = 'chat-image-viewer';
        dialog.setAttribute('aria-label', 'Xem ảnh đính kèm');
        const header = document.createElement('header');
        counter = document.createElement('h1'); counter.setAttribute('aria-live', 'polite');
        const closeForm = document.createElement('form'); closeForm.method = 'dialog';
        const close = document.createElement('button'); close.textContent = '×'; close.autofocus = true;
        close.setAttribute('aria-label', 'Đóng ảnh'); closeForm.append(close);
        header.append(counter, closeForm);
        const stage = document.createElement('div'); stage.className = 'chat-image-viewer-stage';
        viewport = document.createElement('div'); viewport.className = 'chat-image-viewer-viewport';
        viewport.tabIndex = 0;
        viewport.setAttribute('aria-label', 'Ảnh chi tiết. Lăn chuột hoặc nhấn cộng, trừ để zoom. Nhấn 0 để vừa màn hình.');
        const canvas = document.createElement('div'); canvas.className = 'chat-image-viewer-canvas';
        photo = document.createElement('img'); photo.className = 'chat-image-viewer-photo'; photo.alt = 'Ảnh đính kèm phóng lớn'; photo.draggable = false;
        canvas.append(photo); viewport.append(canvas);
        status = document.createElement('p'); status.className = 'chat-image-viewer-status'; status.setAttribute('role', 'status');
        previous = button('Ảnh trước', '‹', () => show(index - 1)); previous.className = 'chat-image-viewer-prev';
        next = button('Ảnh tiếp theo', '›', () => show(index + 1)); next.className = 'chat-image-viewer-next';
        stage.append(viewport, status, previous, next);
        thumbs = document.createElement('nav'); thumbs.className = 'chat-image-viewer-thumbs'; thumbs.setAttribute('aria-label', 'Các ảnh trong cuộc trò chuyện');
        dialog.append(header, stage, thumbs); document.body.append(dialog);
        dialog.addEventListener('keydown', event => {
            // Let the native dialog handle Escape; keep the chat underneath open.
            event.stopPropagation();
            if (event.key === 'ArrowLeft' && index > 0) { event.preventDefault(); show(index - 1); }
            if (event.key === 'ArrowRight' && index < sources.length - 1) { event.preventDefault(); show(index + 1); }
            if (['+', '=', '-', '0'].includes(event.key)) {
                event.preventDefault();
                setZoom(event.key === '0' ? 1 : zoom + (event.key === '-' ? -.5 : .5));
            }
        });
        dialog.addEventListener('close', () => { ++generation; photo.removeAttribute('src'); thumbs.replaceChildren(); sources = []; });
        viewport.addEventListener('dblclick', event => setZoom(zoom === 1 ? 2 : 1, { x: event.clientX, y: event.clientY }));
        viewport.addEventListener('wheel', event => {
            if (photo.hidden || !photo.naturalWidth) return;
            event.preventDefault();
            const unit = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? viewport.clientHeight : 1;
            setZoom(zoom * Math.exp(-event.deltaY * unit * .0015), { x: event.clientX, y: event.clientY });
        }, { passive: false });
        let drag = null;
        viewport.addEventListener('pointerdown', event => {
            if (zoom === 1 || event.pointerType !== 'mouse' || event.button !== 0) return;
            drag = { x: event.clientX, y: event.clientY, left: viewport.scrollLeft, top: viewport.scrollTop };
            viewport.classList.add('dragging');
            viewport.setPointerCapture(event.pointerId); event.preventDefault();
        });
        viewport.addEventListener('pointermove', event => {
            if (!drag) return;
            viewport.scrollLeft = drag.left + drag.x - event.clientX;
            viewport.scrollTop = drag.top + drag.y - event.clientY;
        });
        const stopDrag = () => { drag = null; viewport.classList.remove('dragging'); };
        viewport.addEventListener('lostpointercapture', stopDrag);
        viewport.addEventListener('pointerup', stopDrag);
        viewport.addEventListener('pointercancel', stopDrag);
        window.addEventListener('resize', () => { if (dialog.open) sizePhoto(); });
    };
    document.addEventListener('click', event => {
        const trigger = event.target.closest('.chat-image-button');
        if (!trigger) return;
        const image = trigger.querySelector('.chat-message-image');
        const thread = trigger.closest('#chat-messages');
        if (!image || !thread) return;
        if (!dialog) create();
        const images = [...thread.querySelectorAll('.chat-message-image')];
        sources = images.map(item => item.src);
        thumbs.replaceChildren();
        sources.forEach((source, i) => {
            const thumb = button(`Xem ảnh ${i + 1}`, '', () => show(i));
            const small = document.createElement('img'); small.alt = ''; small.src = source; small.loading = 'lazy';
            thumb.append(small); thumbs.append(thumb);
        });
        dialog.showModal(); show(images.indexOf(image));
    });
})();
