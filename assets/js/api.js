(() => {
  // API lives at ./api relative to the current page directory
  function apiBase() {
    const path = window.location.pathname;
    const idx = path.lastIndexOf('/');
    const dir = path.slice(0, idx + 1);
    return dir + 'api';
  }

  async function request(path, options = {}) {
    const opts = {
      credentials: 'same-origin',
      headers: { ...(options.headers || {}) },
      ...options,
    };

    if (opts.body && !(opts.body instanceof FormData) && typeof opts.body === 'object') {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }

    const res = await fetch(`${apiBase()}/${path.replace(/^\//, '')}`, opts);
    const text = await res.text();
    let data = null;
    try { data = text ? JSON.parse(text) : null; } catch { data = { error: text }; }

    if (!res.ok) {
      throw new Error((data && data.error) || `Request failed (${res.status})`);
    }
    return data;
  }

  window.TeleOpsAPI = {
    get: (path) => request(path),
    post: (path, body) => request(path, { method: 'POST', body }),
    patch: (path, body) => request(path, { method: 'PATCH', body }),
    del: (path) => request(path, { method: 'DELETE' }),
    upload: async (file) => {
      const fd = new FormData();
      fd.append('file', file);
      return request('upload', { method: 'POST', body: fd });
    },
  };
})();
