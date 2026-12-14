export async function downloadTipReceipt(booking:string,lang:string,csrf:string):Promise<void>{
 const response=await fetch('/api/tips',{method:'POST',credentials:'same-origin',headers:{Accept:'application/pdf','Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({op:'receipt',booking,lang})});
 if(!response.ok||!response.headers.get('content-type')?.includes('application/pdf'))throw new Error('tipReceiptDownloadError');
 const blob=await response.blob();if(blob.size<5||await blob.slice(0,5).text()!=='%PDF-')throw new Error('tipReceiptDownloadError');
 const name=response.headers.get('content-disposition')?.match(/filename="([A-Za-z0-9_-]+\.pdf)"/)?.[1]||'FavoraGo_TipReceipt.pdf';
 const url=URL.createObjectURL(blob);const anchor=document.createElement('a');anchor.href=url;anchor.download=name;document.body.appendChild(anchor);anchor.click();anchor.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
}
