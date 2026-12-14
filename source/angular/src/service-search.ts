import defaults from './task-defaults.json';

// Reuse the booking catalogue. The generic "other" entry is not a service example.
const languages=['es','en','de','fr','it'] as const;
const tasks:Record<string,Record<string,string[]>>=Object.fromEntries(
 Object.entries(defaults).map(([id,plan])=>{
  const examples=plan.tasks.filter(task=>task.id!=='other');
  return [id,Object.fromEntries(languages.map(lang=>[lang,examples.map(task=>task.names[lang])]))];
 })
);
const aliases:Record<string,string>={moving:'umzug umzughelper umzugshelfer mudanza mudanzas déménagement trasloco moving boxes cajas transporte tragehilfe',carwash:'lavar coche lavar carro lavado de coches limpieza de coches auto waschen autowaschen autoreinigung coche auto carro lavar lavado car wash cleaning voiture lavage auto lavaggio',assembly:'armario ropero closet wardrobe schrank kleiderschrank schraenke armadio armoire montage montaje montar desmontar ensamblar mueble muebles furniture regal estanteria cama bett bed letto lit sofa escritorio desk schreibtisch',cleaning:'limpiar limpieza clean cleaning putzen reinigen fenster ventana vidrio cristales wc toilette nettoy er nettoyage pulire',shopping:'compras recados mandados supermercado shopping groceries errands einkaufen besorgungen courses spesa',garden:'jardin jardinero jardineria cesped garten rasen gardening garden giardino jardinage',pets:'perro gato mascotas dog cat pets hund katze haustier chien chat cane gatto',digital:'movil ordenador computadora laptop portatil wifi wlan router internet impresora drucker printer smartphone handy computer telefono',admin:'formulario documentos papeleo cita formular dokumente termin forms paperwork rendez vous moduli documenti',companionship:'acompanar acompañamiento compania paseo begleiten begleitung gesellschaft companionship accompany promenade accompagnement compagnia accompagnamento',custom:'personalizado especial custom individual individuell personnalise personalizzato'};
export function normalizeSearch(value:unknown):string{return String(value??'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/ß/g,'ss').replace(/[^a-z0-9]+/g,' ').trim();}
export function serviceTasks(id:string,lang:string):string[]{return tasks[id]?.[lang]||[];}
// Ignore conversational words in all supported languages; keep service/object words.
const ignored=new Set(normalizeSearch('a al algo alguien alguien que ayuda ayudar necesito necesitamos quiero quisiera busco buscar para por favor mi mis un una unos unas el la los las de del en con y o se me tengo tiene hacer puedes puede es esta este how help need please want looking someone my a an the to for with and or of in is I you we can could mein meine ich suche brauche bitte hilfe jemand einen eine ein der die das den dem im am beim zum zur mit und oder von de du des le la les un une je cherche besoin aide quelqu un pour avec et ou mon ma mes il lo gli uno una ho vorrei cerco bisogno aiuto per con e o mio mia che').split(' '));
const related:Record<string,string>={
 cleaning:'microondas microondas sucio suciedad grasa polvo manchas desinfectar aseo hogar apartamento casa oficina platos vajilla planchar ropa lavar secar horno nevera campana persianas alfombras colchones microwave dirty dust stains kitchen bathroom apartment office oven fridge laundry ironing staub schmutz küche badezimmer wohnung büro backofen kühlschrank wäsche bügeln sale poussiere cuisine salle bain menage repassage four frigo linge sporco polvere cucina bagno appartamento ufficio forno bucato stirare',
 assembly:'ikea pax billy kommode cómoda cajonera cómoda cajones mesita mesa sillas atornillar tornillos armar ensamblaje desmontaje bauen zusammenbauen aufbauen abbauen table chair dresser assemble disassemble monter démonter meuble étagère chaise montare smontare mobili scaffale sedia',
 moving:'mudar traslado trasladar cajas cargar descargar mover muebles transportar mudarme umzugs umziehen kisten tragen transport transportieren déménager cartons déplacer traslocare scatole spostare relocate relocation moving lift carry packing',
 carwash:'vehiculo vehículo vehiculos vehículos llantas neumáticos carrocería tapicería alfombrillas aspirar coche auto automóvil automovil felgen reifen autositze innenreinigung wheels tires tyres upholstery vacuum seats carrosserie pneus jantes sièges cerchi pneumatici sedili lucidare polish pulir',
 garden:'cortar césped hierba podar poda setos arbustos plantas plantar regar hojas desmalezar maleza rasenmähen hecke schneiden unkraut giessen mähen mow lawn mowing prune hedge weeds water plants tondre pelouse tailler haie arroser erba prato potare siepe annaffiare',
 pets:'pasear cuidar alimentar perro gato mascota animales paseador paseos walk walking feed feeding pet sitting sitter gassi betreuen füttern hundesitter promener nourrir garder animaux passeggiare accudire nutrire animali',
 shopping:'comprar recoger llevar paquete paquetes farmacia medicamento medicamentos entrega recoger pedido einkauf abholen apotheke paket buy pickup collect delivery pharmacy acheter récupérer colis pharmacie acheter ritirare pacco farmacia acquisti',
 digital:'configurar instalar conectar reparar actualizar soporte informático informatica tecnología tecnologico pantalla correo email ordenador pc windows mac apple android iphone móvil movil teléfono computadora ayuda técnica einrichten installieren verbinden technik drucker ordinateur imprimante configurer installer connecter assistenza configurare installare stampante wifi',
 admin:'traducir traducción redactar carta cartas solicitudes solicitud inscripción inscripcion currículo curriculum cv trámites tramite formularios formulario taxes brief briefe bewerbung lebenslauf formulare antrag schreiben documents letters application forms traduction lettre rédaction démarches traduzione lettera pratiche modulo',
 companionship:'acompañar acompañar compañía conversar hablar mayores ancianos hospital médico cita paseo acompañamiento senior elderly company conversation appointment hospital arzt ältere senioren unterhalten spazieren accompagner compagnie discuter personnes âgées anziani compagnia accompagnare conversazione'
};
function closeWord(a:string,b:string):boolean{
 if(a.length<5||b.length<5)return false;
 const limit=a.length>=8?2:1;if(Math.abs(a.length-b.length)>limit)return false;
 let row=Array.from({length:b.length+1},(_,i)=>i);
 for(let i=1;i<=a.length;i++){const next=[i];for(let j=1;j<=b.length;j++)next[j]=Math.min(next[j-1]+1,row[j]+1,row[j-1]+(a[i-1]===b[j-1]?0:1));row=next;}
 return row[b.length]<=limit;
}
export function serviceSearchScore(query:string,id:string,text:unknown[],displayName=''):number{
 const needle=normalizeSearch(query);if(!needle)return 1;
 const fields=[id,...text,...Object.values(tasks[id]||{}).flat(),aliases[id]||'',related[id]||''].map(normalizeSearch);
 const tokens=[...new Set(needle.split(' ').filter(w=>!ignored.has(w)&&w.length<=80).slice(0,20))];if(!tokens.length)return 0;
 // Retain partial-word search. Natural sentences can match words in different fields.
 const words=[...new Set(fields.flatMap(f=>f.split(' ')).filter(Boolean))];
 let exact=0,partial=0,fuzzy=0;
 for(const token of tokens){if(words.includes(token))exact++;else if(words.some(w=>w.includes(token)))partial++;else if(words.some(w=>closeWord(token,w)))fuzzy++;}
 const matched=exact+partial+fuzzy;if(!matched)return 0;
 const coverage=matched/tokens.length;
 // A visible category name should outrank an incidental match in a task in any language.
 const name=normalizeSearch(displayName);
 const titleMatch=name===needle?65:name.split(' ').some(word=>word.startsWith(needle))?45:0;
 return titleMatch+Math.round(coverage*80)+exact*30+partial*15+fuzzy*5+(fields.some(f=>f.includes(needle))?25:0)+(fields.some(f=>f===needle)?20:0);
}
