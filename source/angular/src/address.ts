import {Component,Input,Output,EventEmitter,OnDestroy,OnChanges,SimpleChanges,signal} from '@angular/core';
import {FormsModule} from '@angular/forms';
import labels from './features-i18n.localized';
type Place={label:string,address:string,postcode:string,city:string};
let counter=0;
@Component({selector:'fg-address',imports:[FormsModule],templateUrl:'./address.html',styleUrl:'./address.css'})
export class Address implements OnDestroy,OnChanges {
 @Input() address='';@Input() postcode='';@Input() city='';@Input() lang='de';@Input() required=false;@Input() addressRequired=true;@Input() mode='full';
 @Output() changeAddress=new EventEmitter<{address:string,postcode:string,city:string}>();
 id='address-'+(++counter);rows=signal<Place[]>([]);state=signal('');active=-1;field='';query='';timer?:ReturnType<typeof setTimeout>;controller?:AbortController;sequence=0;blocked=false;
 ngOnChanges(changes:SimpleChanges){
  if(changes['postcode']){
   // Typing a new town clears the previous postcode in the parent. Its echo must
   // not clear the text or cancel the lookup that the user just started.
   if(this.mode==='place'&&this.field==='place'&&!this.postcode&&this.query)return;
   this.cancel();this.query='';
   if(!this.city.trim()&&/^\d{4}$/.test(this.postcode)){this.field=this.mode==='full'?'postcode':'place';this.schedule(this.postcode,'zipcode');}
  }
 }
 t(k:string){return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}
 focusField(field:string){if(this.field!==field){this.cancel();this.state.set('');this.field=field;}}
 emit(){this.changeAddress.emit({address:this.address,postcode:this.postcode,city:this.city});}
 edit(value:string,field:string){this.field=field;this.active=-1;if(field==='address')this.address=value;else if(field==='postcode'){this.postcode=value;this.city='';}else{this.query=value;this.postcode=/^\d{4}$/.test(value.trim())?value.trim():'';this.city='';}this.emit();this.schedule(value,field==='address'?'address':'zipcode');}
 schedule(value:string,kind:string){clearTimeout(this.timer);this.controller?.abort();const seq=++this.sequence;this.rows.set([]);this.state.set('');if(this.blocked){this.state.set('addressUnavailable');return;}if(value.trim().length<3)return;
 const q=kind==='address'&&/^\d{4}$/.test(this.postcode)&&!value.includes(this.postcode)?value+' '+this.postcode:value;
 this.timer=setTimeout(()=>this.search(q,kind,seq),400);
 }
 async search(q:string,kind:string,seq:number){this.controller=new AbortController();const controller=this.controller;const timer=setTimeout(()=>controller.abort(),14000);this.state.set('addressLoading');try{const response=await fetch('/api/locations?'+new URLSearchParams({q,kind}),{signal:this.controller.signal});if([403,429].includes(response.status))this.blocked=true;if(!response.ok)throw Error();const data=await response.json();if(seq!==this.sequence)return;const results:Place[]=Array.isArray(data.results)?data.results:[];
 const exact=results.filter(r=>r.postcode===q&&typeof r.city==='string'&&r.city.trim());
 const cities=new Set(exact.map(r=>r.city.trim().toLocaleLowerCase()));
 if(kind==='zipcode'&&/^\d{4}$/.test(q)&&this.postcode===q&&!this.city.trim()&&cities.size===1){this.city=exact[0].city.trim();this.query=this.postcode+' '+this.city;this.rows.set([]);this.emit();this.state.set('addressSelected');}
 else{this.rows.set(results);this.state.set(this.rows().length?'addressChoose':'addressNoResults');}}catch{if(seq===this.sequence)this.state.set('addressUnavailable');}finally{clearTimeout(timer);}}
 choose(row:Place){this.cancel();if(this.field==='address')this.address=row.address;this.postcode=row.postcode;this.city=row.city;this.query=row.postcode+' '+row.city;this.emit();this.state.set('addressSelected');}
 cancel(){clearTimeout(this.timer);this.controller?.abort();this.sequence++;this.rows.set([]);this.active=-1;}
 key(event:KeyboardEvent){if(event.key==='Escape'){event.preventDefault();this.cancel();this.state.set('');return;}if(!this.rows().length)return;if(event.key==='ArrowDown'||event.key==='ArrowUp'){event.preventDefault();this.active=(this.active+(event.key==='ArrowDown'?1:-1)+this.rows().length)%this.rows().length;}else if(event.key==='Enter'&&this.active>=0){event.preventDefault();this.choose(this.rows()[this.active]);}}
 leave(event:FocusEvent){if(!(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node)){if(this.mode==='place')this.field='';this.cancel();if(this.state()==='addressLoading'||this.state()==='addressChoose')this.state.set('');}}
 ngOnDestroy(){this.cancel();}
}
