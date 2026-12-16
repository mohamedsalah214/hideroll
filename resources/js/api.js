/** JSON calls to the server, with the session's CSRF token. */
const token = () => document.querySelector('meta[name="csrf-token"]')?.content;

export class ApiError extends Error {
    constructor(message, status, errors = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
    }

    /** The first validation message, or the general one. */
    first() {
        const first = Object.values(this.errors)[0];
        return Array.isArray(first) ? first[0] : this.message;
    }
}

export async function api(method, url, body = undefined, options = {}) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' };
    let payload = body;

    if (body !== undefined && !(body instanceof Blob) && !(body instanceof ArrayBuffer) && !ArrayBuffer.isView(body)) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    } else if (body !== undefined) {
        headers['Content-Type'] = 'application/octet-stream';
    }

    const response = await fetch(url, { method, headers, body: payload, credentials: 'same-origin', signal: options.signal });

    if (response.status === 401 || response.status === 419) {
        if (!options.allowGuest) {
            window.location.href = window.Hideroll?.routes?.login || '/login';
        }
        throw new ApiError('Your session has ended. Please sign in again.', response.status);
    }

    if (!response.ok) {
        let data = {};
        try { data = await response.json(); } catch (e) { /* not JSON */ }
        throw new ApiError(data.message || `Request failed (${response.status})`, response.status, data.errors || {});
    }

    if (options.raw) return response;

    const type = response.headers.get('Content-Type') || '';
    return type.includes('application/json') ? response.json() : response.arrayBuffer();
}

export const get = (url, options) => api('GET', url, undefined, options);
export const post = (url, body = {}, options) => api('POST', url, body, options);
export const put = (url, body, options) => api('PUT', url, body, options);
export const patch = (url, body, options) => api('PATCH', url, body, options);
export const del = (url, body = undefined, options) => api('DELETE', url, body, options);

/** Encrypted bytes (content or thumbnail) as a Uint8Array. */
export async function bytes(url, options = {}) {
    const response = await api('GET', url, undefined, { ...options, raw: true });
    return new Uint8Array(await response.arrayBuffer());
}
