import homeLabels from './home-service-i18n.json';
export function readableBookingDescription(details:any):string {
 const text=String(details?.text||'');
 if(!['yes','no'].includes(details?.home_context?.pets))return text;
 const prefixes=Object.values(homeLabels).flatMap((l:any)=>[l.homePetsShort+': '+l.homeYes,l.homePetsShort+': '+l.homeNo]);
 return text.split('\n').filter(line=>!prefixes.some(prefix=>line.trim()===prefix||line.trim().startsWith(prefix+' · '))).join('\n').trim();
}
