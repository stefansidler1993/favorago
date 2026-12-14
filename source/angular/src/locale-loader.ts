export const supportedLanguages=['de','en','es','fr','it'] as const;
export type Language=typeof supportedLanguages[number];
const names=['translations','features-i18n','task-i18n','feedback-i18n','embedded-i18n','help-i18n','cleaning-copy'];
export const dictionaries:Record<string,Record<string,Record<string,string>>>=Object.fromEntries(names.map(name=>[name,{}]));
const loaders={de:()=>import('./locales/de.json'),en:()=>import('./locales/en.json'),es:()=>import('./locales/es.json'),fr:()=>import('./locales/fr.json'),it:()=>import('./locales/it.json')};
const pending=new Map<Language,Promise<void>>();
const ready=new Set<Language>();
export function languageReady(lang:Language){return ready.has(lang)&&ready.has('en');}
function load(lang:Language):Promise<void>{
 if(ready.has(lang))return Promise.resolve();
 const existing=pending.get(lang);if(existing)return existing;
 const request=loaders[lang]().then(module=>{for(const name of names)dictionaries[name][lang]=(module.default as any)[name];ready.add(lang);}).catch(error=>{pending.delete(lang);throw error;});
 pending.set(lang,request);return request;
}
export async function ensureLanguage(lang:Language){await Promise.all([load('en'),load(lang)]);}
export function preferredLanguage():Language{
 try{const saved=localStorage.getItem('favorago-language');if(supportedLanguages.includes(saved as Language))return saved as Language;
 for(const value of navigator.languages||[navigator.language]){const lang=value.split('-')[0].toLowerCase() as Language;if(supportedLanguages.includes(lang))return lang;}
 }catch{}
 return 'de';
}
