// A locked legacy booking must never offer a second checkout.
export function bookingPaymentState(b:any):string {
 const state=b?.paymentState||b?.details?.payment;
 if(state&&!['unpaid','unconfigured'].includes(state))return state;
 return b?.paymentLocked?'pending':(state||'unpaid');
}
export function customerPaymentView(b:any,userId:string|undefined,route:string,role:string,adminContext:boolean):boolean {
 return !!userId&&b?.customer===userId&&route!=='admin'&&role==='customer'&&!adminContext;
}

export function canStartBookingPayment(b:any):boolean {return b?.details?.payment_policy!=='cash'&&!b?.paymentLocked&&['unpaid','unconfigured'].includes(bookingPaymentState(b));}
