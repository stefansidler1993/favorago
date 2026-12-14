import {Component,Input,ViewEncapsulation,HostListener} from '@angular/core';
import {FormsModule} from '@angular/forms';
import {Logo,Icon} from './icon';
import {Line212,spaceText} from './space212';
import type {App} from './app';

@Component({selector:'fg-space-nav212',imports:[FormsModule,Logo,Icon,Line212],templateUrl:'./space-nav212.html',
 styleUrl:'./space-nav212.css',encapsulation:ViewEncapsulation.None})
export class SpaceNav212 {
 @Input({required:true}) app!:App;
 t(k:string){return this.app.t(k);}
 tx(k:string){return spaceText(this.app.lang(),k);}
 get pro(){return this.app.role()==='provider';}
 get member(){return String(this.app.data().profile?.name||this.app.data().user?.name||'').trim();}
 get avatar(){const photo=this.app.data().profile?.avatar;return photo?'/api/platform?file='+encodeURIComponent(photo):'';}
 failed='';
 initials(){return this.member.split(/\s+/).slice(0,2).map(s=>Array.from(s)[0]).join('').toUpperCase()||'F';}
 active(route:string){return this.app.route()===route;}
 @HostListener('window:resize') resize(){if(this.app.menu()&&innerWidth>960)this.app.dismissMenu();}
}
