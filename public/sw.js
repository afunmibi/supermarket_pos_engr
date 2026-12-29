/*
 * Network-first Service Worker for T-O Glamour POS.
 *
 * Designed for online-first live usage: every navigation, asset, and API call
 * goes straight to the live server so updates are always reflected immediately
 * without stale cache issues. If the device loses internet while opening the
 * app, a friendly reconnect screen is shown.
 */

const OFFLINE_HTML = `<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <title>Offline — T-O Glamour POS</title>
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0;
      min-height: 100dvh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: linear-gradient(135deg, #0f172a, #1e3a8a);
      color: #ffffff;
    }
    .card {
      width: 100%;
      max-width: 360px;
      background: rgba(255, 255, 255, 0.1);
      border: 1px solid rgba(255, 255, 255, 0.18);
      border-radius: 20px;
      padding: 28px 24px;
      text-align: center;
      backdrop-filter: blur(12px);
    }
    h1 { margin: 0 0 10px; font-size: 20px; }
    p { margin: 0 0 20px; font-size: 14px; line-height: 1.5; color: rgba(255, 255, 255, 0.82); }
    button {
      width: 100%;
      border: 0;
      border-radius: 12px;
      padding: 12px 16px;
      font-size: 14px;
      font-weight: 700;
      background: #ffffff;
      color: #1e3a8a;
      cursor: pointer;
    }
  </style>
</head>
<body>
  <div class="card">
    <h1>No Internet Connection</h1>
    <p>T-O Glamour POS requires an active internet connection to load live sales and inventory. Reconnect and try again.</p>
    <button onclick="window.location.reload()">Try Again</button>
  </div>
</body>
</html>`;

self.addEventListener('install', () => {
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  if (event.request.mode !== 'navigate') {
    return;
  }

  event.respondWith(
    fetch(event.request).catch(() => (
      new Response(OFFLINE_HTML, {
        status: 503,
        headers: { 'Content-Type': 'text/html; charset=utf-8' },
      })
    ))
  );
});
