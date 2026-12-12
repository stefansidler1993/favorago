export function subscriptionSaving(amount:number,offer:any):number {
 if(offer?.mode==='window'){const now=Date.now(),start=Date.parse(offer.starts_at),end=Date.parse(offer.ends_at);if(!Number.isFinite(start)||!Number.isFinite(end)||now<start||now>=end)return 0;}
 const gross=Math.round(Number(amount)),percent=Number(offer?.percent);
 if(!offer?.enabled||!Number.isFinite(gross)||!Number.isFinite(percent)||gross<100||percent<1||percent>99)return 0;
 const discount=Math.round(gross*percent/100);
 return gross-discount>=100?discount:0;
}
