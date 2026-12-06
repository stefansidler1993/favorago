// Normalize supported photos locally before any network request.
// Canvas encoding removes source metadata (including GPS) and uses browser EXIF orientation.
export async function preparePhoto(file:File,kind:'avatar'|'service'):Promise<File> {
 if(!['image/jpeg','image/png','image/webp'].includes(file.type))throw Error('imageFormatError');
 if(!file.size||file.size>25*1024*1024)throw Error('imageTooLarge');
 const url=URL.createObjectURL(file);const picture=new Image();let canvas:HTMLCanvasElement|undefined;
 try {
  await new Promise<void>((resolve,reject)=>{const timer=setTimeout(()=>{picture.src='';reject(Error('imageProcessingError'));},30000);picture.onload=()=>{clearTimeout(timer);resolve();};picture.onerror=()=>{clearTimeout(timer);reject(Error('imageProcessingError'));};picture.src=url;});
  const width=picture.naturalWidth,height=picture.naturalHeight;
  if(!width||!height||width*height>50_000_000)throw Error('imageTooLarge');
  const avatar=kind==='avatar';const side=Math.min(width,height);const scale=Math.min(1,1600/Math.max(width,height));
  let targetWidth=avatar?400:Math.max(1,Math.round(width*scale));let targetHeight=avatar?400:Math.max(1,Math.round(height*scale));
  const limit=avatar?180*1024:768*1024;
  for(let pass=0;pass<8;pass++){
   if(canvas){canvas.width=1;canvas.height=1;}canvas=document.createElement('canvas');canvas.width=targetWidth;canvas.height=targetHeight;
   const context=canvas.getContext('2d');if(!context)throw Error('imageProcessingError');
   context.fillStyle='#ffffff';context.fillRect(0,0,targetWidth,targetHeight);context.imageSmoothingEnabled=true;context.imageSmoothingQuality='high';
   if(avatar)context.drawImage(picture,(width-side)/2,(height-side)/2,side,side,0,0,targetWidth,targetHeight);
   else context.drawImage(picture,0,0,targetWidth,targetHeight);
   for(const quality of [0.86,0.76,0.66]){
    const blob=await new Promise<Blob>((resolve,reject)=>canvas!.toBlob(value=>value?resolve(value):reject(Error('imageProcessingError')),'image/jpeg',quality));
    if(blob.size<=limit&&blob.type==='image/jpeg')return new File([blob],avatar?'profile.jpg':'service-photo.jpg',{type:'image/jpeg',lastModified:Date.now()});
   }
   // Keep avatar framing at 400px; service photos may shrink further to meet the upload cap.
   if(avatar)break;targetWidth=Math.max(1,Math.floor(targetWidth*.8));targetHeight=Math.max(1,Math.floor(targetHeight*.8));
  }
  throw Error('imageProcessingError');
 } catch(error) {
  const message=error instanceof Error?error.message:'';
  throw Error(['imageTooLarge','imageFormatError','imageProcessingError'].includes(message)?message:'imageProcessingError');
 } finally {picture.onload=null;picture.onerror=null;picture.src='';URL.revokeObjectURL(url);if(canvas){canvas.width=1;canvas.height=1;}}
}
