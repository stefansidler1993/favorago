self.addEventListener('push', event => {
 let message={title:'FavoraGo',body:'You have an update in FavoraGo.'};
 try{message={...message,...event.data.json()};}catch{}
 event.waitUntil(self.registration.showNotification(message.title,{body:message.body,tag:'favorago-update',data:{url:'/#notifications'}}));
});
self.addEventListener('notificationclick',event=>{
 event.notification.close();event.waitUntil(clients.openWindow('/#notifications'));
});
