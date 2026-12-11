import packages from './carwash-packages.json';
import copy from './cleaning-copy.json';
// Package coverage is defined by the stable ID used by overlap/pricing rules,
// independent of edited display names or missing legacy translations.
export function packageScope(task:any,service:string,language:string):any{
 if(service!=='carwash'||!(packages as any)[task?.id])return null;
 return (copy as any)[task.id]?.[language]||(copy as any)[task.id]?.en||null;
}
