import {Component,computed,Input,OnDestroy,signal,ViewEncapsulation} from '@angular/core';
import {FormsModule} from '@angular/forms';
import type {App} from './app';
import {generalCopy} from './general210';
import {Icon} from './icon';
import {Address} from './address';
import {HeroSlider} from './hero-slider';
import {HomeTrust213} from './home-trust213';
import {HomeStory213} from './home-story213';
import labels from './home213-i18n.json';

type TextKey=keyof typeof labels.de;
const gallery=['cleaning','assembly','garden','carwash','companionship'];
const examples=['assembly','cleaning','garden','shopping','digital'];

@Component({
 selector:'fg-home213', standalone:true,
 imports:[Icon,FormsModule,Address,HeroSlider,HomeTrust213,HomeStory213],
 templateUrl:'./home213.html',styleUrl:'./home213.css',
 encapsulation:ViewEncapsulation.None
})
export class Home213 implements OnDestroy {
 @Input({required:true}) app!:App;
 t(key:string){return this.app.t(key);}
 copy(key:TextKey){return labels[this.app.lang()][key];}
 hero(key:'heroTag'|'newHeroLead'|'newHeroAccent'|'heroSub'){
  return generalCopy(key,this.app.lang())||this.copy(key);
 }
 get customText(){return !!generalCopy('heroSub',this.app.lang());}
 readonly cards=computed(()=>{
  this.app.lang();
  this.app.data();
  const popular=new Set(this.app.popularServices().map(s=>s.id));
  return this.app.homeServices().map(({id})=>({
   id,name:this.t(id),rate:this.price(id),popular:popular.has(id),
   pitch:this.app.categoryPitch(id),
   tasks:this.app.taskExamples(id).filter(task=>task.name?.trim())
  }));
 });
 readonly popular=computed(()=>this.cards().filter(c=>c.popular));
 readonly expanded=signal('');
 readonly panel=computed(()=>this.cards().find(c=>c.id===this.expanded()&&c.tasks.length));
 // Place the open list below the selected row, on both the 4- and 2-column layouts.
 panelRow(columns:number){
  return Math.floor(this.cards().findIndex(c=>c.id===this.expanded())/columns)+2;
 }
 toggleTasks(id:string){
  this.expanded.update(current=>current===id?'':id);
  if(!this.expanded())return;
  void this.app.loadTaskPictures();
  requestAnimationFrame(()=>{
   const panel=document.getElementById('hp-tasks-'+id);
   if(!panel)return;
   const bounds=panel.getBoundingClientRect();
   if(bounds.top<0 || bounds.top+Math.min(bounds.height,265)>window.innerHeight-72)
    panel.scrollIntoView({block:'start'});
  });
 }
 closeTasks(id:string){
  this.expanded.set('');
  document.getElementById('hp-toggle-'+id)?.focus();
 }
 readonly slides=computed(()=>gallery.filter(id=>this.cards().some(c=>c.id===id)),
  {equal:(a,b)=>a.length===b.length&&a.every((id,i)=>id===b[i])});
 readonly dynamicExamples=computed(()=>examples.every(id=>this.cards().some(c=>c.id===id)));
 readonly staticExample=computed(()=>{
  const i=examples.findIndex(id=>this.cards().some(c=>c.id===id));
  return i<0?this.cards()[0]?.name||this.t('services'):this.t('searchExample'+i);
 });
 readonly score=computed(()=>{
  const r=this.app.data().publicReviews;
  const n=Number(r?.total),v=Number(r?.average);
  return r?.available===true && Number.isInteger(n)&&n>0&&v>=1&&v<=5&&r.items?.length
    ?this.app.reviewAverage(v)+' / 5 ('+n+')':'';
 });
 price(id:string){
  const rate=Number(this.app.rate(id));
  if(!(rate>0&&Number.isFinite(rate)))return '';
  return this.app.money(rate);
 }
 readonly selected=signal(-1);
 private readonly typed=signal('');
 readonly choices=computed(()=>{
  const q=this.typed();
  if(!q||q!==this.app.search.trim())return [];
  const cards=this.cards();
  return this.app.filteredServices().slice(0,4).flatMap(s=>cards.filter(c=>c.id===s.id));
 });
 change(value:string){
  this.app.search=value;
  this.selected.set(-1);
  this.typed.set(value.trim());
 }
 hide(){
  this.selected.set(-1);
  this.typed.set('');
 }
 key(event:KeyboardEvent){
  if(event.isComposing)return;
  const size=this.choices().length;
  if(event.key==='Escape'&&size){
   event.preventDefault();event.stopPropagation();this.hide();
  }else if(event.key==='ArrowDown'||event.key==='ArrowUp'){
   if(!size){this.change(this.app.search);if(!this.choices().length)return;}
   event.preventDefault();
   const n=this.choices().length,dir=event.key==='ArrowDown'?1:-1;
   this.selected.update(i=>i===-1?(dir===1?0:n-1):(i+dir+n)%n);
  }
 }
 open(id:string){
  this.hide();
  if(this.cards().some(c=>c.id===id))this.app.open({type:'service',service:id});
 }
 scrollReviews(fallback:HTMLElement){
  (document.getElementById('home-reviews')||fallback).scrollIntoView({block:'start'});
 }
 submit(){
  const current=this.choices()[this.selected()];
  if(current){this.open(current.id);return;}
  this.hide();
  this.app.filter='all';
  this.app.go('services');
 }
 reset(){this.change('');this.app.filter='all';}
 ngOnDestroy(){this.app.searchFocused=false;}
}
