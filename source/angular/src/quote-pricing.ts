export function quoteTotal(rate:unknown,hours:unknown):number|null {
 const r=Number(rate),h=Number(hours);
 if(!Number.isFinite(r)||r<=0||r>100000||!Number.isInteger(h)||h<1||h>8)return null;
 const cents=Math.round(r*100),total=cents*h;
 return cents>=1&&total<=10000000?total/100:null;
}
