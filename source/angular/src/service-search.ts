import tasks from './service-tasks.json';
const aliases:Record<string,string>={assembly:'armario ropero closet wardrobe schrank kleiderschrank schraenke armadio armoire montage montaje montar desmontar ensamblar mueble muebles furniture regal estanteria cama bett bed letto lit sofa escritorio desk schreibtisch',cleaning:'limpiar limpieza clean cleaning putzen reinigen fenster ventana vidrio cristales wc toilette nettoy er nettoyage pulire',shopping:'compras recados mandados supermercado shopping groceries errands einkaufen besorgungen courses spesa',garden:'jardin jardinero jardineria cesped garten rasen gardening garden giardino jardinage',pets:'perro gato mascotas dog cat pets hund katze haustier chien chat cane gatto',digital:'movil ordenador computadora laptop portatil wifi wlan router internet impresora drucker printer smartphone handy computer telefono',admin:'formulario documentos papeleo cita formular dokumente termin forms paperwork rendez vous moduli documenti',companionship:'acompanar acompañamiento compania paseo begleiten begleitung gesellschaft companionship accompany promenade accompagnement compagnia accompagnamento',custom:'personalizado especial custom individual individuell personnalise personalizzato'};
export function normalizeSearch(value:unknown):string{return String(value??'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/ß/g,'ss').replace(/[^a-z0-9]+/g,' ').trim();}
export function serviceTasks(id:string,lang:string):string[]{return (tasks as any)[id]?.[lang]||[];}
export function serviceSearchScore(query:string,id:string,text:unknown[]):number{
 const needle=normalizeSearch(query);if(!needle)return 1;
 const primary=normalizeSearch(aliases[id]||'');
 const fields=[id,...text,...Object.values((tasks as any)[id]||{}).flat(),aliases[id]||''].map(normalizeSearch);
 if(!fields.some(field=>field.includes(needle)))return 0;
 return 100+(primary.includes(needle)?5:0)+(fields.some(field=>field===needle)?10:0);
}
