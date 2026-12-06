export async function downloadPaymentDocument(kind:'receipt'|'invoice',lang:string,csrf:string,booking='',cycle=''):Promise<void>{
 const response=await fetch('/api/features',{method:'POST',credentials:'same-origin',headers:{Accept:'application/pdf','Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({op:'document',kind,lang,booking,cycle})});
 if(!response.ok||!response.headers.get('content-type')?.includes('application/pdf')){let key='documentUnavailable';try{key=(await response.json()).error||key;}catch{}throw new Error(key);}
 const blob=await response.blob();if(blob.size<5||await blob.slice(0,5).text()!=='%PDF-')throw new Error('documentUnavailable');
 const name=response.headers.get('content-disposition')?.match(/filename="([A-Za-z0-9_.-]+)"/)?.[1]||'FavoraGo_'+kind+'.pdf';
 const url=URL.createObjectURL(blob);const anchor=document.createElement('a');anchor.href=url;anchor.download=name;document.body.appendChild(anchor);anchor.click();anchor.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
}
