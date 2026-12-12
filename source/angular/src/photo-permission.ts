import {Component,Input} from '@angular/core';
import {Icon} from './icon';
import labels from './photo-permission-i18n.json';
@Component({selector:'fg-photo-permission',standalone:true,imports:[Icon],templateUrl:'./photo-permission.html',styleUrl:'./photo-permission.css'})
export class PhotoPermission {
 @Input() booking:any;
 @Input() lang='de';
 @Input() compact=false;
 get copy():any{return (labels as any)[this.lang]||labels.de;}
 get state():'allowed'|'denied'|'unknown'{const value=this.booking?.details?.completion_photo_consent?.accepted;return value===true?'allowed':value===false?'denied':'unknown';}
 get count():number{return Array.isArray(this.booking?.details?.completion_photos)?this.booking.details.completion_photos.length:0;}
 get recorded():string{const value=Number(this.booking?.details?.completion_photo_consent?.recorded_at);if(!Number.isFinite(value)||value<=0)return '';const date=new Date(value);if(!Number.isFinite(date.getTime()))return '';return new Intl.DateTimeFormat(this.lang,{dateStyle:'medium',timeStyle:'short',timeZone:'Europe/Zurich'}).format(date);}
 get needsPhoto():boolean{return false;}
}
