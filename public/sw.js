// Minimal service worker so the app can be installed on a phone.
// It deliberately caches nothing: the POS needs live data (stock, prices,
// sales), so every request goes straight to the network.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', () => {});
