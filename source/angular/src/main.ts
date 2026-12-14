import {ensureLanguage,preferredLanguage} from './locale-loader';
import {bootstrapApplication} from '@angular/platform-browser';
import {provideZonelessChangeDetection} from '@angular/core';
import {App} from './app';
async function start(){await ensureLanguage(preferredLanguage());await bootstrapApplication(App,{providers:[provideZonelessChangeDetection()]});}
start().catch(error=>{
 console.error(error);
 document.getElementById('fg-startup')?.dispatchEvent(new Event('fg:failed'));
});
