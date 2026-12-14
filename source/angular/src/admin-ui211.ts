import {Component,Input} from '@angular/core';
import messages from './admin211-i18n.json';

export function copy211(lang:string, key:string) {
 const words=messages as Record<string, Record<string,string>>;
 return words[lang]?.[key]||words['en'][key]||key;
}
export type Destination211={tab:string,filter?:string,area?:string,field?:string,q?:string};
export type Item211=Destination211 & {name:string,icon:string,subtitle?:string};
export type Alert211=Item211 & {key:string,count:number};
export const alerts211=[
 {key:'pending',tab:'bookings',filter:'pending',icon:'clock',name:'unassigned'},
 {key:'approval',tab:'providers',filter:'unapproved',icon:'approve',name:'approvals'},
 {key:'openTickets',tab:'tickets',filter:'open',icon:'tickets',name:'supportOpen'},
 {key:'pendingWithdrawals',tab:'finance',icon:'wallet',name:'withdrawals'},
 {key:'reviews',tab:'reviews',filter:'pending',icon:'reviews',name:'pendingReviews'},
 {key:'damage',tab:'damage',icon:'damage',name:'claims'}
];
const icons:Record<string,string>={
 overview:'M3 4Q3 3 4 3H9Q10 3 10 4V10H3ZM14 3H20Q21 3 21 4V10H14ZM3 14H10V21H4Q3 21 3 20ZM14 14H21V20Q21 21 20 21H14Z',
 bookings:'M6 5H18Q21 5 21 8V18Q21 21 18 21H6Q3 21 3 18V8Q3 5 6 5ZM8 2V7M16 2V7M3 10H21M8 14H10M14 14H16M8 17H10',
 users:'M2 20V18Q2 14 8.5 14T15 18V20M12.5 7.5A4 4 0 1 1 4.5 7.5A4 4 0 1 1 12.5 7.5M16 4Q22 7 16 11M18 14Q22 15 22 19V20',
 providers:'M5 7H19Q21 7 21 9V18Q21 20 19 20H5Q3 20 3 18V9Q3 7 5 7ZM8 7V5Q8 3 10 3H14Q16 3 16 5V7M3 11Q12 16 21 11M12 12V15',
 payments:'M5 5H19Q22 5 22 8V16Q22 19 19 19H5Q2 19 2 16V8Q2 5 5 5ZM2 10H22M6 15H10',
 tickets:'M4 13V11A8 8 0 1 1 20 11V15Q20 21 14 21H12M4 11H6Q8 11 8 13V16Q8 18 6 18H5Q3 18 3 16V13Q3 11 4 11ZM20 11H18Q16 11 16 13V16Q16 18 18 18H19Q21 18 21 16V13Q21 11 20 11Z',
 damage:'M12 3L21 6V11Q21 17 12 22Q3 17 3 11V6ZM12 8V12M12 16V16.2',
 settings:'M9 4L10 2H14L15 4L18 5L20 5L22 9L20 11V13L22 15L20 19L17 18L15 20L14 22H10L9 20L6 18L4 19L2 15L4 13V11L2 9L4 5H7ZM15.5 12A3.5 3.5 0 1 1 8.5 12A3.5 3.5 0 1 1 15.5 12',
 audit:'M3 11A9 9 0 1 1 5 18M3 5V11H9M12 7V12L15 14',
 services:'M12 2L21 7L12 12L3 7ZM3 12L12 17L21 12M3 17L12 22L21 17',
 roles:'M14 8A4 4 0 1 1 6 8A4 4 0 1 1 14 8M3 20V18Q3 15 10 15Q12 15 13 15.4M15 17L17 19L22 13',
 finance:'M3 21H21M5 17V10H8V17ZM11 17V4H14V17ZM17 17V8H20V17Z',
 packages:'M20 8A9 9 0 0 0 4 8M20 3V9H14M4 16A9 9 0 0 0 20 16M4 21V15H10',
 coupons:'M3 5H21V9A3 3 0 0 0 21 15V19H3V15A3 3 0 0 0 3 9ZM14 5V7M14 11V13M14 17V19',
 discounts:'M3 4H12L21 13L13 21L3 11ZM8 8H8.1M12 11L15 14',
 gifts:'M3 8H21V12H3ZM5 12V21H19V12M12 8V21M12 8Q10 1 6 3C3 5 6 8 12 8Q14 1 18 3C21 5 18 8 12 8Z',
 reviews:'M12 2L15.1 8.5L22 9.5L17 14.4L18.1 21.5L12 18.1L5.9 21.5L7 14.4L2 9.5L8.9 8.5Z',
 rules:'M3 7H7M12 7H21M3 17H12M17 17H21M12 7A2.5 2.5 0 1 1 7 7A2.5 2.5 0 1 1 12 7M17 17A2.5 2.5 0 1 1 12 17A2.5 2.5 0 1 1 17 17',
 paid:'M3 7L18 3V7M5 7H19Q21 7 21 9V19Q21 21 19 21H5Q3 21 3 19V7ZM21 12H16Q14 12 14 14Q14 16 16 16H21',
 completed:'M21 12A9 9 0 1 1 12 3Q15 3 17 4M8 11L12 15L21 5',
 user:'M16 8A4 4 0 1 1 8 8A4 4 0 1 1 16 8M4 21V19Q4 14 12 14Q20 14 20 19V21',
 bell:'M5 10Q5 4 12 4Q19 4 19 10V13L21 17H3L5 13ZM10 20Q12 23 14 20M12 2V4',
 search:'M17.5 10A7.5 7.5 0 1 1 2.5 10A7.5 7.5 0 1 1 17.5 10M16 16L21 21',
 arrow:'M9 6L15 12L9 18',down:'M6 9L12 15L18 9',back:'M20 12H4M10 6L4 12L10 18',
 external:'M10 5H5Q3 5 3 7V19Q3 21 5 21H17Q19 21 19 19V14M14 3H21V10M21 3L11 13',
 panel:'M5 4H19Q21 4 21 6V18Q21 20 19 20H5Q3 20 3 18V6Q3 4 5 4ZM10 4V20',
 menu:'M3 6H21M3 12H21M3 18H21',close:'M6 6L18 18M18 6L6 18',check:'M4 12L10 18L20 6',
 bolt:'M14 2L4 14H11L10 22L20 10H13Z',
 logout:'M10 3H5Q3 3 3 5V19Q3 21 5 21H10M10 12H21M16 7L21 12L16 17',
 refresh:'M20 11A8 8 0 0 0 6 6L3 9M3 4V9H8M4 13A8 8 0 0 0 18 18L21 15M21 20V15H16',
 clock:'M21 12A9 9 0 1 1 3 12A9 9 0 1 1 21 12M12 7V12L15 14',
 globe:'M21 12A9 9 0 1 1 3 12A9 9 0 1 1 21 12M3 12H21M12 3C6 8 6 16 12 21C18 16 18 8 12 3Z',
 table:'M3 4H21V20H3ZM3 9H21M3 14H21M10 9V20',
 trend:'M3 17L9 11L13 15L21 6M15 6H21V12',up:'M5 19L18 6M7 6H18V17',fall:'M5 5L18 18M7 18H18V7',
 info:'M21 12A9 9 0 1 1 3 12A9 9 0 1 1 21 12M12 11V16M12 8V8.1'
};
icons['approve']=icons['roles'];icons['wallet']=icons['paid'];
@Component({selector:'af-icon',template:'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path [attr.d]="shape"/></svg>',styles:[':host{display:inline-flex;vertical-align:middle;flex:none;width:var(--ico,18px);height:var(--ico,18px)}svg{display:block;width:100%;height:100%}']})
export class AdminIcon211 {
 @Input() name='';
 get shape(){return icons[this.name]||icons['arrow'];}
}

