// Units describe what one item of the original catalogue means.
// Custom or renamed tasks keep their unit from the administrator.
type Words = readonly [es:string, de:string, fr:string, it:string, en:string];
const languages:Record<string,number>={es:0,de:1,fr:2,it:3,en:4};
function translate(row:Words,lang:string){return row[languages[lang]??4];}

const units={
 furniture:['Muebles','Möbelstücke','Meubles','Mobili','Pieces of furniture'],
 cabinets:['Armarios','Schränke','Armoires','Armadi','Wardrobes'],
 beds:['Camas','Betten','Lits','Letti','Beds'],
 tables:['Mesas','Tische','Tables','Tavoli','Tables'],
 chairs:['Sillas','Stühle','Chaises','Sedie','Chairs'],
 shelves:['Estanterías','Regale','Étagères','Scaffali','Shelving units'],
 chests:['Cómodas','Kommoden','Commodes','Cassettiere','Chests of drawers'],
 parts:['Piezas que ajustar','Teile zum Einstellen','Éléments à régler','Parti da regolare','Parts to adjust'],
 bedside:['Mesitas de noche','Nachttische','Tables de chevet','Comodini','Bedside tables'],
 shoe:['Zapateros','Schuhschränke','Meubles à chaussures','Scarpiere','Shoe cabinets'],
 benches:['Bancos','Bänke','Bancs','Panche','Benches'],
 carts:['Carritos','Rollwagen','Dessertes','Carrelli','Carts'],
 shopping:['Compras','Einkäufe','Courses','Spese','Shopping trips'],
 pickups:['Recogidas','Abholungen','Retraits','Ritiri','Pickups'],
 errands:['Recados','Besorgungen','Courses','Commissioni','Errands'],
 returns:['Devoluciones','Rückgaben','Retours','Resi','Returns'],
 trips:['Trayectos','Fahrten','Trajets','Tragitti','Trips'],
 lists:['Listas','Listen','Listes','Elenchi','Lists'],
 areas:['Zonas','Bereiche','Zones','Zone','Areas'],
 plants:['Plantas','Pflanzen','Plantes','Piante','Plants'],
 pots:['Macetas o bandejas','Töpfe oder Schalen','Pots ou bacs','Vasi o vassoi','Pots or trays'],
 hedges:['Setos','Hecken','Haies','Siepi','Hedges'],
 flowerbeds:['Parterres','Beete','Massifs','Aiuole','Garden beds'],
 walks:['Paseos','Spaziergänge','Promenades','Passeggiate','Walks'],
 pets:['Mascotas','Haustiere','Animaux','Animali','Pets'],
 visits:['Visitas','Besuche','Visites','Visite','Visits'],
 litter:['Areneros','Katzenklos','Bacs à litière','Lettiere','Litter trays'],
 cages:['Jaulas','Käfige','Cages','Gabbie','Cages'],
 devices:['Dispositivos','Geräte','Appareils','Dispositivi','Devices'],
 phones:['Teléfonos','Telefone','Téléphones','Telefoni','Phones'],
 tv:['Televisores','Fernseher','Téléviseurs','Televisori','TVs'],
 accounts:['Cuentas','Konten','Comptes','Account','Accounts'],
 scanners:['Escáneres','Scanner','Scanners','Scanner','Scanners'],
 transfers:['Transferencias de datos','Datenübertragungen','Transferts de données','Trasferimenti di dati','Data transfers'],
 forms:['Formularios','Formulare','Formulaires','Moduli','Forms'],
 appointments:['Citas','Termine','Rendez-vous','Appuntamenti','Appointments'],
 letters:['Cartas o correos','Briefe oder E-Mails','Lettres ou e-mails','Lettere o e-mail','Letters or emails'],
 inventories:['Inventarios','Inventare','Inventaires','Inventari','Inventories'],
 groups:['Lotes','Gruppen','Lots','Gruppi','Batches'],
 sessions:['Sesiones','Einheiten','Séances','Sessioni','Sessions'],
 outings:['Salidas','Ausflüge','Sorties','Uscite','Outings'],
 events:['Reuniones','Treffen','Rencontres','Incontri','Gatherings'],
 rooms:['Habitaciones','Zimmer','Pièces','Stanze','Rooms'],
 boxes:['Cajas','Kartons','Cartons','Scatole','Boxes'],
 sofas:['Sofás','Sofas','Canapés','Divani','Sofas'],
 hourBlocks:['Bloques de 1 hora','Stundenblöcke à 1 Std.','Blocs d’une heure','Blocchi da 1 ora','1-hour blocks'],
 appliances:['Electrodomésticos','Haushaltsgeräte','Appareils électroménagers','Elettrodomestici','Appliances'],
 setsOfTen:['Lotes de 10 cajas','Gruppen à 10 Kartons','Lots de 10 cartons','Gruppi di 10 scatole','Sets of 10 boxes'],
 vehicles:['Vehículos','Fahrzeuge','Véhicules','Veicoli','Vehicles'],
 wheels:['Llantas','Felgen','Jantes','Cerchioni','Wheel rims'],
 mats:['Alfombrillas','Fussmatten','Tapis de sol','Tappetini','Floor mats'],
 seats:['Asientos','Sitze','Sièges','Sedili','Seats'],
 area:['Superficie (m²)','Fläche (m²)','Surface (m²)','Superficie (m²)','Area (m²)'],
 areaPerRoom:['Superficie por habitación (m²)','Fläche pro Zimmer (m²)','Surface par pièce (m²)','Superficie per stanza (m²)','Area per room (m²)'],
 areaPerZone:['Superficie de cada zona (m²)','Fläche pro Bereich (m²)','Surface par zone (m²)','Superficie per zona (m²)','Area per zone (m²)'],
 zoneHint:['Usamos los m² para elegir el tamaño. El precio se calcula por zona.','Die Fläche bestimmt die Grösse. Der Preis gilt pro Bereich.','La surface détermine la taille. Le tarif s’applique par zone.','La superficie determina le dimensioni. Il prezzo è per zona.','We use the area to select the size. Pricing is per zone.'],
 duration:['¿Cuánto tiempo necesitas?','Wie viel Zeit brauchst du?','De combien de temps avez-vous besoin ?','Quanto tempo ti serve?','How much time do you need?'],
 car:['¿Qué tipo de vehículo tienes?','Was für ein Fahrzeug hast du?','Quel type de véhicule avez-vous ?','Che tipo di veicolo hai?','What type of vehicle do you have?'],
 furnitureSize:['¿Qué mueble se parece al tuyo?','Welches Möbelstück passt am besten?','Quel meuble ressemble au vôtre ?','Quale mobile somiglia al tuo?','Which item looks most like yours?'],
 bed:['¿Qué tipo de cama es?','Was für ein Bett ist es?','Quel est le type de lit ?','Che tipo di letto è?','What type of bed is it?'],
 zoneSize:['¿Cuánto mide la zona?','Wie gross ist der Bereich?','Quelle est la surface de la zone ?','Quanto è grande la zona?','How large is the area?'],
 plantSize:['¿De qué tamaño son las plantas?','Wie gross sind die Pflanzen?','Quelle est la taille des plantes ?','Quanto sono grandi le piante?','How big are the plants?'],
 hedgeSize:['¿De qué tamaño es el seto?','Wie gross ist die Hecke?','Quelle est la taille de la haie ?','Quanto è grande la siepe?','How big is the hedge?']
} satisfies Record<string,Words>;
type Unit=keyof typeof units;
export function controlLabel(key:Unit,lang:string){return translate(units[key],lang);}

const catalogue:Record<string,Record<string,Unit>>={
 assembly:{
  task_01:'cabinets',assemble_bed:'beds',assemble_table:'tables',assemble_chair:'chairs',assemble_shelf:'shelves',
  assemble_chest:'chests',task_04:'furniture',task_06:'furniture',task_07:'furniture',task_08:'parts',task_09:'furniture',
  task_10:'furniture',assemble_nightstand:'bedside',assemble_shoe:'shoe',assemble_bench:'benches',
  assemble_sideboard:'furniture',assemble_cart:'carts'
 },
 shopping:{
  task_01:'shopping',task_02:'pickups',task_03:'errands',task_04:'shopping',task_05:'pickups',task_06:'trips',
  task_07:'pickups',task_08:'shopping',task_09:'lists',errand_return:'returns',errand_flowers:'pickups',
  errand_recycling:'trips',errand_post:'trips'
 },
 garden:{
  task_01:'areas',task_02:'plants',task_03:'areas',task_04:'plants',task_05:'plants',task_06:'plants',
  task_07:'areas',task_08:'areas',task_09:'plants',garden_hedge:'hedges',garden_pots:'pots',
  garden_tools:'groups',garden_mulch:'flowerbeds',garden_support:'plants'
 },
 pets:{
  task_01:'walks',task_02:'pets',task_03:'visits',task_04:'pets',task_05:'litter',task_06:'sessions',
  task_07:'pets',task_08:'walks',task_09:'visits',pet_cage:'cages',pet_space:'areas',pet_bedding:'groups',pet_toys:'groups'
 },
 digital:{
  task_01:'devices',task_02:'devices',task_03:'sessions',task_04:'phones',task_05:'transfers',task_06:'sessions',
  task_07:'devices',task_08:'tv',task_09:'sessions',task_10:'accounts',task_11:'devices',digital_accessibility:'devices',
  digital_peripherals:'devices',digital_scanner:'scanners',digital_passwords:'devices'
 },
 admin:{
  task_01:'forms',task_02:'groups',task_03:'appointments',task_04:'groups',task_05:'groups',task_06:'appointments',
  task_07:'letters',task_08:'sessions',task_09:'sessions',task_10:'sessions',admin_labels:'groups',
  admin_inventory:'inventories',admin_expenses:'lists',admin_contacts:'lists'
 },
 companionship:{
  task_01:'appointments',task_02:'outings',task_03:'visits',task_04:'appointments',task_05:'outings',
  task_06:'walks',task_07:'sessions',task_08:'sessions',task_09:'outings',task_10:'trips',companion_crafts:'sessions',
  companion_family:'events',companion_cooking:'sessions',companion_photos:'sessions'
 },
 custom:{
  task_04:'sessions',task_05:'areas',task_06:'rooms',task_07:'events',custom_light_move:'furniture',
  custom_seasonal:'areas',custom_labels:'groups',custom_sort:'groups'
 },
 moving:{
  moving_pack_boxes:'boxes',moving_pack_fragile:'boxes',moving_seal_boxes:'boxes',moving_unpack:'boxes',
  moving_carry_boxes:'boxes',moving_sofa:'sofas',moving_load:'hourBlocks',moving_unload:'hourBlocks',
  moving_disassemble:'furniture',moving_assemble:'furniture',moving_protect:'furniture',moving_appliance:'appliances',
  moving_sort:'setsOfTen',moving_cardboard:'setsOfTen',moving_clothes:'groups',moving_table:'tables'
 },
 carwash:{
  carwash_wheels:'wheels',carwash_mats:'mats',carwash_vacuum_seat:'seats',carwash_textile_seat:'seats',carwash_leather_seat:'seats'
 }
};

export function taskUnitLabel(service:string,taskId:string,lang:string){
 const key=catalogue[service]?.[taskId]??(service==='carwash'?'vehicles':undefined);
 return key?controlLabel(key,lang):'';
}
