import {policyCopy210,policyLabel210} from './policy210';
import {rules210} from './rules210';
import {AfterViewInit, Component, ElementRef, Input, OnChanges, OnDestroy,
  QueryList, SimpleChanges, ViewChild, ViewChildren, signal} from '@angular/core';
import content from './legal-content.json';
import {Icon} from './icon';
type LegalLanguage='de'|'en'|'es'|'fr'|'it';
@Component({selector:'fg-legal-page',standalone:true,imports:[Icon],templateUrl:'./legal-page.html',styleUrl:'./legal-page.css'})
export class LegalPage implements AfterViewInit, OnChanges, OnDestroy {
 @Input() lang:LegalLanguage='de';
 @Input() compact=false;
 @Input() kind:'terms'|'privacy'='terms';
 @Input() service?:string;
 get copy(){return content[this.lang]||content.de;}
 termText(t:string){return policyCopy210(t,this.lang,this.service);}
 get scope(){return policyLabel210(this.lang,'scope');}
 get sections(){
  if(this.kind==='privacy')return this.copy.privacy;
  return this.copy.terms.map(([title,body],i)=>{
   if(i===3||i===8)body=policyCopy210(body,this.lang,this.service,i===3);
   if(i===4)body=body.replace(/\b24\b/g,String(rules210('booking',this.service).confirm_hours??24));
   return [title,body];
  });
 }
 sectionId(index:number){return 'legal-'+this.kind+'-'+index;}
 get contactLabel(){return this.kind==='privacy'?this.copy.contact:this.copy.bookingContact;}
 get contactEmail(){return this.kind==='privacy'?'datenschutz@favorago.ch':'support@favorago.ch';}
 readonly expanded=signal(false);
 readonly active=signal(0);
 readonly headerHeight=signal(76);
 @ViewChild('indexPanel') private panel?:ElementRef<HTMLElement>;
 @ViewChild('indexToggle') private toggle?:ElementRef<HTMLButtonElement>;
 @ViewChild('indexList') private list?:ElementRef<HTMLElement>;
 @ViewChildren('sectionHeading') private headings!:QueryList<ElementRef<HTMLHeadingElement>>;
 private frame=0;
 private resize?:ResizeObserver;
 private header?:HTMLElement;

 ngOnChanges(changes:SimpleChanges){
  if(changes['kind']){
   this.expanded.set(false);
   this.active.set(0);
   if(this.list)this.list.nativeElement.scrollTop=0;
  }
  if(this.headings&&!this.compact)this.schedule();
 }
 ngAfterViewInit(){
  if(this.compact)return;
  this.header=document.querySelector<HTMLElement>('fg-app > header')||undefined;
  if(this.header&&typeof ResizeObserver!=='undefined'){
   this.resize=new ResizeObserver(this.schedule);
   this.resize.observe(this.header);
  }
  this.headings.changes.subscribe(this.schedule);
  window.addEventListener('scroll',this.schedule,{passive:true});
  window.addEventListener('resize',this.schedule);
  document.addEventListener('pointerdown',this.outside);
  document.addEventListener('focusin',this.outside);
  this.schedule();
 }
 ngOnDestroy(){
  window.removeEventListener('scroll',this.schedule);
  window.removeEventListener('resize',this.schedule);
  document.removeEventListener('pointerdown',this.outside);
  document.removeEventListener('focusin',this.outside);
  this.resize?.disconnect();
  cancelAnimationFrame(this.frame);
 }
 private offset(){
  const height=this.header?.offsetHeight||0;
  this.headerHeight.set(height);
  return height+(this.toggle?.nativeElement.offsetHeight||0)+30;
 }
 private schedule=()=>{
  if(this.frame)return;
  this.frame=requestAnimationFrame(()=>{
   this.frame=0;
   const limit=this.offset()+6;
   let index=0;
   this.headings.forEach(({nativeElement},i)=>{
    if(nativeElement.getBoundingClientRect().top<=limit)index=i;
   });
   // The footer can be shorter than the viewport. Keep the last headings reachable.
   if(window.innerHeight+window.scrollY>=document.documentElement.scrollHeight-2){
    const focused=this.headings.toArray().findIndex(h=>h.nativeElement===document.activeElement);
    index=focused>=index?focused:Math.max(0,this.headings.length-1);
   }
   if(index===this.active())return;
   this.active.set(index);
   const list=this.list?.nativeElement;
   const item=list?.children[index] as HTMLElement|undefined;
   if(!list||!item||this.toggle?.nativeElement.offsetHeight||list.contains(document.activeElement))return;
   if(item.offsetTop<list.scrollTop)list.scrollTop=item.offsetTop;
   else if(item.offsetTop+item.offsetHeight>list.scrollTop+list.clientHeight)
    list.scrollTop=item.offsetTop+item.offsetHeight-list.clientHeight;
  });
 };
 private outside=(event:Event)=>{
  if(this.expanded()&&!this.panel?.nativeElement.contains(event.target as Node))this.expanded.set(false);
 };
 toggleMenu(){
  this.expanded.update(open=>!open);
  const panel=this.panel?.nativeElement;
  if(!panel||!this.expanded())return;
  const distance=panel.getBoundingClientRect().top-this.headerHeight()-7;
  if(distance>1)window.scrollBy({top:distance,behavior:'instant'});
 }
 escapeMenu(event:Event){
  if(!this.expanded())return;
  event.preventDefault();
  this.expanded.set(false);
  this.toggle?.nativeElement.focus({preventScroll:true});
 }
 jump(index:number){
  const title=this.headings.get(index)?.nativeElement;
  if(!title)return;
  this.expanded.set(false);
  title.focus({preventScroll:true});
  this.active.set(index);
  window.scrollTo({
   top:window.scrollY+title.getBoundingClientRect().top-this.offset(),
   behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'
  });
 }
}
