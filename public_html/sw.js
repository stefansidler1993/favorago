// Push actions only navigate to known FavoraGo routes, even with an old or malformed payload.
const notificationRoute210 = value => ['/#account','/#bookings','/#wallet?tab=payments','/#notifications'].includes(value) ? value : '/#notifications';
self.addEventListener('push', event => {
 let message={title:'FavoraGo',body:'You have an update in FavoraGo.'};
 try {message={...message,...event.data.json()};} catch {}
 const url=notificationRoute210(message.url);
 event.waitUntil(self.registration.showNotification(message.title,{body:message.body,tag:'favorago-'+url,data:{url}}));
});
self.addEventListener('notificationclick', event=>{
 const url=notificationRoute210(event.notification.data?.url);
 event.notification.close();
 event.waitUntil(clients.openWindow(url));
});
