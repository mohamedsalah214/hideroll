/**
 * Reading photos and videos in the browser: dates, places and camera from
 * EXIF, a small thumbnail, video length. Nothing here leaves the device
 * unencrypted.
 */
import exifr from 'exifr';

export const THUMB_SIZE = 512;

export const isVideo = (type) => /^video\//.test(type || '');
export const isImage = (type) => /^image\//.test(type || '');

/** Metadata stored (encrypted) with each item. */
export async function readMetadata(file) {
    const meta = {
        name: file.name,
        type: file.type || guessType(file.name),
        size: file.size,
        modifiedAt: file.lastModified || Date.now(),
        takenAt: null,
        lat: null,
        lng: null,
        camera: null,
        width: null,
        height: null,
        duration: null,
    };

    if (isImage(meta.type)) {
        try {
            const exif = await exifr.parse(file, { gps: true, pick: ['DateTimeOriginal', 'CreateDate', 'Make', 'Model', 'ExifImageWidth', 'ExifImageHeight', 'GPSLatitude', 'GPSLatitudeRef', 'GPSLongitude', 'GPSLongitudeRef'] });
            if (exif) {
                const taken = exif.DateTimeOriginal || exif.CreateDate;
                if (taken instanceof Date && !Number.isNaN(taken.getTime())) meta.takenAt = taken.getTime();
                if (Number.isFinite(exif.latitude) && Number.isFinite(exif.longitude)) {
                    meta.lat = Math.round(exif.latitude * 1e6) / 1e6;
                    meta.lng = Math.round(exif.longitude * 1e6) / 1e6;
                }
                const camera = [exif.Make, exif.Model].filter(Boolean).join(' ').trim();
                if (camera) meta.camera = camera;
                meta.width = exif.ExifImageWidth || null;
                meta.height = exif.ExifImageHeight || null;
            }
        } catch (e) { /* no EXIF */ }
    }

    meta.takenAt ??= meta.modifiedAt;
    return meta;
}

export function guessType(name) {
    const ext = (name.split('.').pop() || '').toLowerCase();
    return {
        jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp', avif: 'image/avif',
        heic: 'image/heic', heif: 'image/heif', mp4: 'video/mp4', mov: 'video/quicktime', webm: 'video/webm', m4v: 'video/mp4', mkv: 'video/x-matroska',
    }[ext] || 'application/octet-stream';
}

function canvasToBlob(canvas) {
    return new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.82));
}

function drawScaled(source, width, height) {
    const scale = Math.min(1, THUMB_SIZE / Math.max(width, height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    canvas.getContext('2d').drawImage(source, 0, 0, canvas.width, canvas.height);
    return canvas;
}

/**
 * A WebP thumbnail (at most 512 px) and the real dimensions, or null when
 * the browser cannot decode the format (HEIC on most desktops, for example).
 */
export async function makeThumbnail(file, type) {
    try {
        if (isVideo(type)) return await videoThumbnail(file);
        if (!isImage(type)) return null;

        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const canvas = drawScaled(bitmap, bitmap.width, bitmap.height);
        const result = { blob: await canvasToBlob(canvas), width: bitmap.width, height: bitmap.height };
        bitmap.close?.();
        return result;
    } catch (e) {
        return null;
    }
}

function videoThumbnail(file) {
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file);
        const video = document.createElement('video');
        let done = false;
        const finish = (value) => {
            if (done) return;
            done = true;
            URL.revokeObjectURL(url);
            resolve(value);
        };

        video.muted = true;
        video.playsInline = true;
        video.preload = 'metadata';
        video.src = url;
        video.onloadedmetadata = () => {
            video.currentTime = Math.min(1, (video.duration || 0) / 3);
        };
        video.onseeked = async () => {
            const canvas = drawScaled(video, video.videoWidth, video.videoHeight);
            finish({ blob: await canvasToBlob(canvas), width: video.videoWidth, height: video.videoHeight, duration: Math.round(video.duration) });
        };
        video.onerror = () => finish(null);
        setTimeout(() => finish(null), 15000);
    });
}

export function formatDuration(seconds) {
    if (!seconds && seconds !== 0) return '';
    const m = Math.floor(seconds / 60);
    const s = Math.floor(seconds % 60);
    return `${m}:${String(s).padStart(2, '0')}`;
}
