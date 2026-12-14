import propertySizePresets from './property-size-presets.json';
import {Component,Input,Output,EventEmitter} from '@angular/core';
import labels from './task-i18n.localized';
import assets from './visual-assets.json';
import sizeLabels from './task-size-labels.json';
// Keep the four-column grid in sync between the size options and the task thumbnails.
const extraSheets:Record<string,{image:string;row:number;rows:number}>={
 furniture:{image:'wardrobes-3d.png',row:0,rows:1},
 bed:{image:'windows-beds-3d.png',row:1,rows:2},
 window:{image:'windows-beds-3d.png',row:0,rows:2},
 bathroom:{image:'bathroom-kitchen-3d.png',row:0,rows:2},
 kitchen:{image:'bathroom-kitchen-3d.png',row:1,rows:2},
 room:{image:'service-sizes-3d.png',row:0,rows:3}
};
const compressed:Record<string,string>={
 'appliances-options-3d.png':'/images/appliances-options-3d.webp',
 'wardrobes-3d.png':'/images/wardrobes-3d.webp',
 'windows-beds-3d.png':'/images/windows-beds-3d.webp',
 'bathroom-kitchen-3d.png':'/images/bathroom-kitchen-3d.webp',
 'service-sizes-3d.png':'/images/service-sizes-3d.webp',
 'assembly-actions-3d.png':'/images/assembly-actions-3d.webp',
 'furniture-options-3d.png':'/images/furniture-options-3d.webp',
 'furniture-extra-3d.png':'/images/furniture-extra-3d.webp',
 'garden-options-3d.png':'/images/garden-options-3d.webp',
 'carwash-packages-v34.png':'/images/carwash-packages-v34.webp',
 'property-cleaning-bathrooms-v8.png':'/images/property-cleaning-bathrooms-v8.webp'
};
const sheets={...extraSheets,...assets} as typeof extraSheets;
const sizeScenes=new Map(Object.entries(sheets).map(([name,sheet])=>[name,{
 image:'url('+(compressed[sheet.image]||'/images/'+sheet.image)+')',
 grid:'400% '+sheet.rows*100+'%',
 row:(sheet.rows>1?sheet.row*100/(sheet.rows-1):0)+'%'
}]));
export function sizeScene(kind:string){
 return sizeScenes.get(kind)??sizeScenes.get('room')!;
}
@Component({selector:'fg-size-picker',template:`
<fieldset class="size-picker"><legend>{{question||t('sizeTitle')}}</legend><p>{{t('sizeIntro')}}</p>@if(roomTypes){<div class="room-scene-tabs" role="group" [attr.aria-label]="t('sceneExamples')">@for(scene of ['room','bathroom','kitchen'];track scene){<button type="button" [class.active]="sceneKind()===scene" [attr.aria-pressed]="sceneKind()===scene" (click)="roomScene=scene">{{t(scene==='room'?'sceneRoom':scene==='bathroom'?'sceneBathroom':'sceneKitchen')}}</button>}</div>}<div class="size-grid">@for(option of availableOptions();track option.id;let i=$index){<button type="button" class="size-card" [class.chosen]="value===option.id" [attr.aria-pressed]="value===option.id" (click)="choose.emit(option.id)">
<span class="size-render" aria-hidden="true" [style.background-image]="sceneImage()" [style.background-size]="sceneGrid()" [style.background-position-x]="(i*100/3)+'%'" [style.background-position-y]="sceneRow()"></span><strong>{{optionLabel(option)}}</strong>@if(['room','garden','terrace'].includes(kind)){<span class="size-range">{{range(i)}}</span>}<small>{{description(option)}}</small><span class="size-check" aria-hidden="true">{{value===option.id?'✓':'+'}}</span></button>}</div>
<div class="size-alternatives">@if(['room','garden','terrace'].includes(kind)){<button type="button" [class.chosen]="value==='exact'" [attr.aria-pressed]="value==='exact'" (click)="choose.emit('exact')">{{t('sizeExact')}}</button>}<button type="button" class="size-unsure" [class.chosen]="value==='unknown'" [attr.aria-pressed]="value==='unknown'" (click)="choose.emit('unknown')"><span class="unsure-selector" aria-hidden="true">{{value==='unknown'?'✓':''}}</span><span>{{t('sizeUnsure')}}</span></button></div></fieldset>`,styles:[`
:host{display:block}.size-alternatives .size-unsure{display:inline-flex;align-items:center;gap:8px;white-space:nowrap}.unsure-selector{display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;flex:0 0 18px;border:1px solid #6a899d;border-radius:4px;box-sizing:border-box}.chosen .unsure-selector{background:#0666aa;color:white;border-color:#0666aa}.room-scene-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 12px}.room-scene-tabs button{font:inherit;font-size:12px;padding:8px 10px;min-height:40px;border:1px solid #cbdde9;background:#fff;border-radius:9px;color:#365c76;cursor:pointer}.room-scene-tabs button.active{background:#e7f3ff;color:#0666aa;border-color:#147bbb}.room-scene-tabs button:focus-visible{outline:3px solid #0876bd;outline-offset:2px}.size-picker{margin:0;padding:0;border:0;min-width:0}.size-picker legend{font-weight:700;font-size:14px;margin-bottom:4px}.size-picker>p{font-size:12px;line-height:1.5;color:#567186;margin:0 0 10px}.size-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.size-card{position:relative;text-align:left;border:1px solid #cedeea;background:#fff;padding:9px;border-radius:12px;cursor:pointer;display:flex;flex-direction:column;gap:4px;min-width:0;color:#23465c;font:inherit}.size-card.chosen{border:2px solid #0876bd;padding:8px;background:#f2f8ff;box-shadow:0 3px 12px #0876bd12}.size-card:hover{background:#f3f8fc}.size-render{display:block;width:100%;aspect-ratio:1;background-repeat:no-repeat;background-color:#f3f8fb;border-radius:8px;flex-shrink:0}.size-card strong{font-size:13px}.size-range{font-size:11px;font-weight:700;color:#0965a4}.size-card small{font-size:11px;line-height:1.4;padding-right:14px}.size-check{position:absolute;right:9px;bottom:8px;color:#0573ba;font-weight:700}.size-alternatives{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}.size-alternatives button{white-space:nowrap;width:auto;flex:0 0 auto;font:inherit;font-size:12px;border:1px solid #cbdde9;border-radius:9px;background:white;color:#15669d;padding:8px 10px;min-height:44px;cursor:pointer}.size-alternatives button.chosen{background:#e7f3ff;border-color:#0876bd}.size-picker button:focus-visible{outline:3px solid #0b78bf;outline-offset:2px}
`]})
export class SizePicker{
 @Input() question='';
 @Input() roomTypes=false;roomScene='';sceneKind(){return this.roomScene||this.kind;}asset(){return (assets as any)[this.kind];}availableOptions(){return this.options.filter(o=>!this.asset()?.choices||this.asset().choices.includes(o.id));}description(option:any){const preset=(propertySizePresets as any)[this.kind]?.[option.id];if(preset)return [this.t(this.kind==='office'?'propertyWorkspaces':'propertyBedrooms')+': '+preset.rooms,this.t('propertyBathrooms')+': '+preset.bathrooms,this.t('propertyKitchens')+': '+preset.kitchens].join(' · ');return this.t('size'+(this.kind==='smallplant'?'Plant':(this.kind==='furniture'?'Furniture':this.sceneKind().charAt(0).toUpperCase()+this.sceneKind().slice(1)))+option.suffix);}
 sceneImage(){return sizeScene(this.sceneKind()).image;}
 sceneGrid(){return sizeScene(this.sceneKind()).grid;}
 sceneRow(){return sizeScene(this.sceneKind()).row;}
 optionLabel(option:any){return (sizeLabels as any)[this.kind]?.[this.lang]?.[option.id]||this.t(option.label);}@Input() lang='es';@Input() kind='room';@Input() value='';@Output() choose=new EventEmitter<string>();options=[{id:'small',label:'sizeSmall',suffix:'Small'},{id:'medium',label:'sizeMedium',suffix:'Medium'},{id:'large',label:'sizeLarge',suffix:'Large'},{id:'xl',label:'sizeXL',suffix:'XL'}];t(k:string){return (labels as any)[this.lang]?.[k]||(labels as any).en[k]||k;}range(i:number){if(this.kind==='terrace')return ['≤ 10 m²','> 10–30 m²','> 30–60 m²','> 60 m²'][i];if(this.kind==='garden')return ['≤ 25 m²','> 25–75 m²','> 75–150 m²','> 150 m²'][i];return this.t(['sizeRangeSmall','sizeRangeMedium','sizeRangeLarge','sizeRangeXL'][i]);}}
