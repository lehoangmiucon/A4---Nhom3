const types = new Set(['image/jpeg', 'image/png', 'image/webp']);
const maxBytes = 5 * 1024 * 1024;

export function validateVoiceImage(file) {
    if (!file || !types.has(file.type)) throw new Error('Chọn ảnh JPG, PNG hoặc WebP.');
    if (!file.size || file.size > maxBytes) throw new Error('Ảnh phải nhỏ hơn hoặc bằng 5 MB.');
}

export async function prepareVoiceImage(file) {
    validateVoiceImage(file);
    let bitmap, objectUrl;
    try {
        if (typeof createImageBitmap === 'function') bitmap = await createImageBitmap(file);
        else {
            objectUrl = URL.createObjectURL(file);
            bitmap = await new Promise((resolve, reject) => {
                const image = new Image();
                image.onload = () => resolve(image);
                image.onerror = () => reject(new Error('Không đọc được ảnh. Hãy chọn lại.'));
                image.src = objectUrl;
            });
        }
        if (!(bitmap.width > 0 && bitmap.height > 0)) throw new Error('Không đọc được kích thước ảnh.');
        const scale = Math.min(1, 1920 / Math.max(bitmap.width, bitmap.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(bitmap.width * scale));
        canvas.height = Math.max(1, Math.round(bitmap.height * scale));
        const ctx = canvas.getContext('2d');
        if (!ctx) throw new Error('Trình duyệt chưa xử lý được ảnh.');
        ctx.fillStyle = 'white';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        let blob;
        for (const quality of [0.88, 0.75, 0.6, 0.45]) {
            blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality));
            if (blob && blob.size <= 512 * 1024) break;
        }
        if (!blob || blob.size > 512 * 1024) throw new Error('Ảnh quá nhiều chi tiết. Hãy cắt gần vùng báo lỗi rồi gửi lại.');
        const data = await new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result).split(',')[1]);
            reader.onerror = () => reject(new Error('Không đọc được ảnh đã xử lý.'));
            reader.readAsDataURL(blob);
        });
        return {
            file: new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', {type: 'image/jpeg', lastModified: file.lastModified}),
            data, mimeType: 'image/jpeg',
        };
    } catch (error) {
        if (error instanceof Error && /ảnh|Trình duyệt/.test(error.message)) throw error;
        throw new Error('Không đọc được ảnh. Hãy chọn ảnh JPG, PNG hoặc WebP hợp lệ.');
    } finally {
        bitmap?.close?.();
        if (objectUrl) URL.revokeObjectURL(objectUrl);
    }
}
