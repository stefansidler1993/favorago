import {Component,EventEmitter,Input,Output,signal} from '@angular/core';

const messages={
 es:{drop:'Arrastra aquí tu archivo',release:'Suelta el archivo aquí',change:'Cambiar',sending:'Enviando…',one:'Elige un solo archivo. Si tienes varias páginas, reúne todas en un PDF.'},
 de:{drop:'Datei hierher ziehen',release:'Datei hier ablegen',change:'Ändern',sending:'Wird gesendet…',one:'Wähle eine Datei aus. Fasse mehrere Seiten in einer PDF-Datei zusammen.'},
 fr:{drop:'Glisse ton fichier ici',release:'Dépose le fichier ici',change:'Changer',sending:'Envoi en cours…',one:'Choisis un seul fichier. Regroupe les pages dans un seul PDF.'},
 it:{drop:'Trascina qui il file',release:'Rilascia qui il file',change:'Cambia',sending:'Invio in corso…',one:'Scegli un solo file. Se hai più pagine, riuniscile in un unico PDF.'},
 en:{drop:'Drag your file here',release:'Drop your file here',change:'Change',sending:'Sending…',one:'Choose one file. If you have several pages, combine them in a single PDF.'}
};

// Choosing or dropping a file stages it locally. The parent resets consent,
// validates the file and starts a transfer only on explicit confirmation.
@Component({
  selector:'fg-document-upload234',
  standalone:true,
  templateUrl:'./document-upload234.html',
  styleUrl:'./document-upload234.css'
})
export class DocumentUpload234 {
 @Input() lang='de';
 @Input() file:File|null=null;
 @Input() disabled=false;
 @Input() sending=false;
 @Input() compact=false;
 @Input() set scope(_id:string){
   this.dragging.set(false);
   this.multiple.set(false);
 }
 @Input({required:true}) label='';
 @Input({required:true}) maximum='';
 @Output() picked=new EventEmitter<File>();
 @Output() discarded=new EventEmitter<void>();
 readonly dragging=signal(false);
 readonly multiple=signal(false);
 get tx(){return messages[this.lang as keyof typeof messages]||messages.en;}
 get info(){
   if(!this.file)return '';
   const type=this.file.name.split('.').pop()?.toUpperCase()||'';
   const n=this.file.size, divisor=n>=1048576?1048576:n>=1024?1024:1;
   const unit=divisor===1?'B':divisor===1024?'KB':'MB';
   const size=new Intl.NumberFormat(this.lang,{maximumFractionDigits:divisor===1?0:2}).format(n/divisor);
   return type+' · '+size+' '+(this.lang==='fr'?unit.replace('B','o'):unit);
 }
 over(event:DragEvent){
   event.preventDefault();
   if(!event.dataTransfer)return;
   const valid=!this.disabled&&event.dataTransfer.types.includes('Files');
   event.dataTransfer.dropEffect=valid?'copy':'none';
   this.dragging.set(valid);
 }
 drop(event:DragEvent){
   event.preventDefault();
   this.dragging.set(false);
   if(this.disabled)return;
   this.choose(event.dataTransfer?.files);
 }
 pick(input:HTMLInputElement){
   if(!this.disabled)this.choose(input.files);
   input.value='';
 }
 private choose(files?:FileList|null){
   if(!files?.length)return;
   const invalidCount=files.length!==1;
   this.multiple.set(invalidCount);
   if(invalidCount){this.discarded.emit();return;}
   this.picked.emit(files[0]);
 }
}
