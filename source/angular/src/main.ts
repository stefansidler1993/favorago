import {ensureLanguage,preferredLanguage} from './locale-loader';
import {bootstrapApplication} from '@angular/platform-browser';
import {provideZonelessChangeDetection} from '@angular/core';
import {App} from './app';
async function start(){await ensureLanguage(preferredLanguage());await bootstrapApplication(App,{providers:[provideZonelessChangeDetection()]});}
start().catch(error=>{console.error(error);const host=document.querySelector('fg-app');if(host){host.textContent='FavoraGo · Please reload / Bitte neu laden / Vuelve a cargar la página';const button=document.createElement('button');button.textContent='↻';button.setAttribute('aria-label','Reload');button.onclick=()=>location.reload();host.appendChild(button);}});
