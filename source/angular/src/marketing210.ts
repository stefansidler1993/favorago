import {subscriptionSaving} from './subscription-discount-math';
export interface CustomerOffer210 {
 code:string;
 percent:number;
 trigger:string;
 points:number;
 postcodes:string[];
 ceiling:number;
}
export function bestCampaign210(offers:CustomerOffer210[]|undefined,postcode:string,gross:number,existing:any,spendPoints:boolean) {
 let current=subscriptionSaving(gross,existing);
 let winner:(CustomerOffer210 & {saving:number,enabled:true})|null=null;
 for(const offer of offers||[]){
  if((offer.points&&!spendPoints)||(offer.postcodes.length&&!offer.postcodes.includes(postcode)))continue;
  const saving=subscriptionSaving(gross,{percent:offer.percent,enabled:true});
  if(saving<=current||saving>offer.ceiling)continue;
  current=saving;
  winner={...offer,saving,enabled:true};
 }
 return winner;
}
