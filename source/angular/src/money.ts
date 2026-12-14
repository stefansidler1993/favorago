// Keep the currency and units unchanged. Only notation follows the selected language.
// Explicit separators also make four-digit groups and the Swiss apostrophe consistent
// in older browsers, the PDF renderer and browser engines with different ICU data.
const notation = {
  de:{group:'’',decimal:'.',prefix:true},
  en:{group:',',decimal:'.',prefix:true},
  es:{group:'.',decimal:',',prefix:false},
  it:{group:'.',decimal:',',prefix:false},
  fr:{group:'\u202f',decimal:',',prefix:false}
};
function style(lang:string){
  const key=lang.toLowerCase().split(/[-_]/)[0] as keyof typeof notation;
  return notation[key]??notation.de;
}
const francs = new Intl.NumberFormat('en-US', {
  useGrouping: true, minimumFractionDigits: 2, maximumFractionDigits: 2
});

export function chfPrefix(lang:string):boolean {
  return style(lang).prefix;
}

export function chfNumber(value:number, lang='de', grouped=true):string {
  const n=Number(value);
  if (!Number.isFinite(n)) return '—';
  const {decimal,group}=style(lang);
  const [whole,fraction]=francs.format(Math.abs(n)).split('.');
  const sign=n<0 && (whole!=='0'||fraction!=='00')?'−':'';
  return sign+whole.replaceAll(',',grouped?group:'')+decimal+fraction;
}

export function chf(value:number, lang='de'):string {
  const amount=chfNumber(value,lang);
  if (amount==='—') return amount;
  if (!chfPrefix(lang)) return amount+'\u00a0CHF';
  return amount.startsWith('−')?'−CHF\u00a0'+amount.slice(1):'CHF\u00a0'+amount;
}

export function chfCents(cents:number, lang='de'):string {
  return chf(Number(cents)/100,lang);
}

// Blank means a quote, zero means included, undefined is invalid. A single
// comma or dot can only start a decimal part. Thus 1.234 is never silently
// reinterpreted as 1234. Pasted thousands with punctuation need explicit decimals.
export function parseChf(text:string, lang='de'):number|null|undefined {
  const raw=text.trim();
  if (!raw) return null;
  let value=/^CHF/i.test(raw)?raw.replace(/^CHF\s*/i,''):raw.replace(/\s*CHF$/i,'');
  const {group}=style(lang);
  if (group==='.' && /^\d{1,3}(?:\.\d{3})+,\d{1,2}$/.test(value)) {
    value=value.replaceAll('.','');
  } else if (group===',' && /^\d{1,3}(?:,\d{3})+\.\d{1,2}$/.test(value)) {
    value=value.replaceAll(',','');
  }
  if (!/^(?:(?:\d+|\d{1,3}(?:['’ \u00a0\u202f]\d{3})+)(?:[.,]\d{1,2})?|[.,]\d{1,2})$/.test(value)) return undefined;
  const [whole,fraction='']=value.replace(/['’ \u00a0\u202f]/g,'').split(/[.,]/);
  const cents=Number(whole)*100+Number(fraction.padEnd(2,'0'));
  if (!Number.isSafeInteger(cents)||Math.round(cents/100*100)!==cents) return undefined;
  return cents/100;
}
