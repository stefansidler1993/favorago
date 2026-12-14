// Search labels only. No configuration values, account data or server credentials.
import {existsSync,readFileSync,writeFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {join} from 'node:path';
const source=fileURLToPath(new URL('../../../public_html/api/rules210/',import.meta.url));
const dest=fileURLToPath(new URL('../src/admin-fields211.json',import.meta.url));
const areas=['booking','pricing','coverage','partners','documents','policy','marketing','reviews','catalog','communications','general'];
function index(){
 const read=file=>JSON.parse(readFileSync(join(source,file),'utf8'));
 const map={};
 for(const area of areas){
   const schema=read(area+'.json');
   const messages=read(area+'.i18n.json');
   map[area]=Object.entries(schema).map(([field,spec])=>{
     const item={field};
     for(const lang of ['de','en','es','fr','it'])item[lang]=messages[lang]?.[spec.label]||spec.label;
     return item;
   });
 }
 writeFileSync(dest,JSON.stringify(map,null,2)+'\n');
}
if(existsSync(source)||!existsSync(dest))index();
