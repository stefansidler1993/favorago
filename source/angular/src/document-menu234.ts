import {Component,EventEmitter,ElementRef,HostListener,Input,OnChanges,OnDestroy,Output,ViewChild} from '@angular/core';

export type DocKey234='permit'|'record'|'ahv'|'cert'|'license';
export interface MenuItem234 {id:DocKey234;label:string;state:string;detail:string;}
const paths:Record<DocKey234,string>={
 permit:'M3 5h18v14H3z M9 12a2 2 0 1 0 0-4 2 2 0 1 0 0 4M5.8 16a3.4 3.4 0 0 1 6.4 0M15 9h3m-3 4h3',
 ahv:'M5 3h10l4 4v14H5z M14 3v5h5 M8 12h8 M8 16h5',
 cert:'M12 15a6.5 6.5 0 1 1 0-13 6.5 6.5 0 1 1 0 13ZM8.2 14l-1.5 8 5.3-3 5.3 3-1.5-8M9.5 8.4l1.7 1.7 3.4-3.3',
 record:'M12 2l8 3v6c0 5-5 9-8 11-3-2-8-6-8-11V5z M8.5 11.2l2.3 2.3 4.8-5',
 license:'M3 11l2.2-6h13.6l2.2 6M2 12l1-1h18l1 1v6H2v-6ZM5 14.5h2m10 0h2M5 18v2m14-2v2'
};
const copy:Record<string,string[]>={
 es:['Mis documentos','Tus archivos no son visibles para los clientes.','Ver todos','Ver menos'],
 de:['Meine Dokumente','Deine Dateien sind für Kunden nicht sichtbar.','Alle anzeigen','Weniger'],
 en:['My documents','Customers cannot see your files.','View all','Show less'],
 fr:['Mes documents','Les clients ne voient pas tes fichiers.','Tout afficher','Réduire'],
 it:['I miei documenti','I clienti non possono vedere i tuoi file.','Mostra tutti','Riduci']
};
@Component({selector:'fg-document-menu234',standalone:true,templateUrl:'./document-menu234.html',styleUrl:'./document-menu234.css'})
export class DocumentMenu234 implements OnChanges,OnDestroy {
 @Input({required:true}) items:MenuItem234[]=[];
 @Input({required:true}) selection!:DocKey234;
 @Input() lang='de';
 @Input() active=false;
 @Output() selectItem=new EventEmitter<DocKey234>();
 @ViewChild('menu') menu?:ElementRef<HTMLElement>;
 readonly paths=paths;
 expanded=false;
 private frame=0;
 private last='';
 get text(){return copy[this.lang]||copy['en'];}
 ngOnChanges(){
   const key=[this.active,this.selection,this.lang,...this.items.map(i=>i.id)].join('.');
   if(key===this.last)return;
   this.last=key;this.expanded=false;
   if(this.active)this.reveal();
 }
 ngOnDestroy(){cancelAnimationFrame(this.frame);}
 toggle(){
   this.expanded=!this.expanded;
   if(!this.expanded)this.reveal();
 }
 choose(id:DocKey234){
   this.expanded=false;
   this.selectItem.emit(id);
   this.reveal(true);
 }
 @HostListener('window:resize')
 reveal(resetTop=false){
   cancelAnimationFrame(this.frame);
   this.frame=requestAnimationFrame(()=>{
     const el=this.menu?.nativeElement;
     if(!el?.isConnected||!el.clientWidth||this.expanded)return;
     const selected=el.querySelector<HTMLElement>('[aria-pressed="true"]');
     if(!selected)return;
     if(el.scrollWidth>el.clientWidth){
       el.scrollLeft=selected.offsetLeft-(el.clientWidth-selected.offsetWidth)/2;
       if(resetTop&&el.getBoundingClientRect().top<65)
         el.scrollIntoView({block:'start',behavior:'instant'});
     }
   });
 }
}
