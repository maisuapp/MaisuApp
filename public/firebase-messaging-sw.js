/* Firebase web configuration is served by the backend from deployment environment variables. */
importScripts('https://www.gstatic.com/firebasejs/8.7.1/firebase-app.js');
importScripts('https://www.gstatic.com/firebasejs/8.7.1/firebase-messaging.js');

self.addEventListener('install', event => self.skipWaiting());
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));

const firebaseReady = fetch('/api/firebase-web-config', { cache: 'no-store' })
  .then(response => {
    if (!response.ok) throw new Error('Firebase web messaging is not configured.');
    return response.json();
  })
  .then(config => {
    if (!config || !config.apiKey || !config.projectId) {
      throw new Error('Firebase web configuration is incomplete.');
    }
    firebase.initializeApp(config);
    const messaging = firebase.messaging();
    messaging.onBackgroundMessage(payload => {
      const notification = payload && payload.notification ? payload.notification : {};
      const data = payload && payload.data ? payload.data : {};
      const title = notification.title || data.title || 'MaisuApp';
      const options = {
        body: notification.body || data.body || '',
        icon: '/favicon.ico',
        data: { url: data.url || '/' }
      };
      return self.registration.showNotification(title, options);
    });
    return true;
  })
  .catch(() => false);

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const target = event.notification.data && event.notification.data.url
    ? event.notification.data.url
    : '/';
  event.waitUntil(clients.openWindow(target));
});
