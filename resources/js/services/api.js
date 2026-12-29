import axios from 'axios';

const api = axios.create({
  baseURL: '/api',
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
});

api.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('token');
    if (token && !config.skipAuth) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => {
    return Promise.reject(error);
  }
);

api.interceptors.response.use(
  (response) => {
    const method = response.config?.method?.toLowerCase();
    if (['post', 'put', 'patch', 'delete'].includes(method)) {
      const url = response.config?.url || '';
      if (/(\/sales|\/expenses|\/products|\/inventory|\/purchases|\/stock-transfers|\/customers|\/suppliers|\/cash)/i.test(url)) {
        window.dispatchEvent(new CustomEvent('stats-updated', { detail: { url, method } }));
        try {
          localStorage.setItem('pos_stats_updated_at', String(Date.now()));
        } catch (_) {}
      }
    }
    return response;
  },
  (error) => {
    // Public calls (e.g. branding on the login page) must not sign the user
    // out, so they opt out of the redirect with `skipAuth`.
    if (error.response?.status === 401 && !error.config?.skipAuth) {
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      window.location.href = '/login';
    }
    return Promise.reject(error);
  }
);

export function get(url, config = {}) {
  return api.get(url, config);
}

export function post(url, data = {}, config = {}) {
  return api.post(url, data, config);
}

export function put(url, data = {}, config = {}) {
  return api.put(url, data, config);
}

export function del(url, config = {}) {
  return api.delete(url, config);
}

/**
 * Send a multipart form as a PUT request.
 *
 * The business settings endpoint is a PUT route, and PHP only exposes uploaded
 * files on POST-style bodies, so the multipart payload has to travel as PUT
 * rather than being spoofed with a `_method` field.
 */
export function upload(url, formData, config = {}) {
  return api.put(url, formData, {
    headers: {
      'Content-Type': 'multipart/form-data',
    },
    ...config,
  });
}

/**
 * Download an export (CSV or PDF) from the given endpoint as a real file.
 *
 * The auth token rides along through the request interceptor, so the download
 * is guarded by the same permission as the list page it mirrors. The filename
 * comes from the server's Content-Disposition when present, so the browser
 * saves it with a timestamped name rather than a generic "download".
 */
export async function downloadExport(url, params = {}) {
  const res = await api.get(url, { params, responseType: 'blob' });

  let filename = '';
  const disposition = res.headers['content-disposition'] || '';
  const match = disposition.match(/filename="?([^"]+)"?/);
  if (match) {
    filename = match[1];
  }

  const href = URL.createObjectURL(res.data);
  const anchor = document.createElement('a');
  anchor.href = href;
  anchor.download = filename || url.replace(/[^a-z0-9]+/gi, '-').replace(/^-+|-+$/g, '');
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  URL.revokeObjectURL(href);
}

export default api;
