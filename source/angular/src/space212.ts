import {Component,Input} from '@angular/core';
import copy from './space212-i18n.json';
export function spaceText(lang:string,key:string):string{
 const strings=copy as Record<string,Record<string,string>>;
 return strings[lang]?.[key]||strings['en'][key]||key;
}
const vector:Record<string,string>={
 plus:'M5 12h14M12 5v14',
 right:'m9 6 6 6-6 6', arrow:'M3 12h17m-6-6 6 6-6 6',
 list:'M8 6h13M8 12h13M8 18h13M3 6h.2M3 12h.2M3 18h.2',
 grid:'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
 gift:'M4 12v9h16v-9M2 8h20v4H2zM12 8v13M12 8c0-3-1.8-6-4-6a3 3 0 0 0 0 6zm0 0c0-3 1.8-6 4-6a3 3 0 0 1 0 6z',
 repeat:'M4 10a8 8 0 0 1 14-3l2 2m0-5v5h-5M20 14a8 8 0 0 1-14 3l-2-2m0 5v-5h5',
 settings:'M3 6h4m5 0h9M3 18h9m5 0h4M12 6a2.5 2.5 0 1 1-5 0 2.5 2.5 0 1 1 5 0M17 18a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0',
 alert:'M12 3 1.8 20h20.4L12 3ZM12 9v4m0 3v.2',
 story:'M3 12a9 9 0 1 0 1.8-5.4L3 9m0-5v5h5m4-2v5l3 2',
 rate:'m12 2 3 6.6 7 .9-5.2 5 1.4 7-6.2-3.3-6.2 3.3 1.4-7L2 9.5l7-.9z',
 inbox:'M3 13l3-9h12l3 9v7H3zM3 13h5l2 3h4l2-3h5',
 refresh:'M3 11a9 9 0 1 1 1.8 6.4M3 5v6h6',
 down:'m6 9 6 6 6-6',
 up:'m6 15 6-6 6 6',
 order:'M4 5h16M4 12h11M4 19h5',
 double:'m7 10 5-5 5 5m-10 4 5 5 5-5'
};
@Component({selector:'fg-line212',template:'<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path [attr.d]="paths[name]"/></svg>',styles:':host{display:inline-flex;width:1.25em;height:1.25em;flex:none}svg{height:100%;width:100%;display:block}'})
export class Line212 {
 @Input() name='';
 readonly paths=vector;
}
