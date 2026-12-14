// Display metadata only: availability, exact scope and prices come from the live task plan.
export interface PickerCatalog {
  title: string;
  placeholder: string;
  empty: string;
  groups: {id: string; label: string; ids: string[]}[];
  featured: string[];
  short: Record<string, string>;
}

type Text = [es: string, de: string, en: string, fr: string, it: string];
interface CatalogEntry {
  title: Text;
  placeholder: Text;
  empty: Text;
  groups: [id: string, label: Text, ids: string[]][];
  featured: string[];
  short: Record<string, Text>;
}

const languages = ['es', 'de', 'en', 'fr', 'it'];
export function pickerCatalog(service: string, lang: string): PickerCatalog {
  const index = Math.max(0, languages.indexOf(lang));
  const entry = Object.hasOwn(catalog, service) ? catalog[service] : catalog['custom'];
  return {
    title: entry.title[index],
    placeholder: entry.placeholder[index],
    empty: entry.empty[index],
    groups: entry.groups.map(([id, label, ids]) => ({id, label: label[index], ids})),
    featured: entry.featured,
    short: Object.fromEntries(Object.entries(entry.short).map(([id, text]) => [id, text[index]]))
  };
}

const catalog: Record<string, CatalogEntry> = {
  assembly: {
    title: ['¿Con qué mueble te ayudamos?', 'Welches Möbelstück?', 'Which furniture needs work?', 'Quel type de meuble ?', 'Per quale mobile serve aiuto?'],
    placeholder: ['Busca cama, armario, mesa…', 'Bett, Schrank, Tisch …', 'Search beds, wardrobes, tables…', 'Lit, armoire, table…', 'Letto, armadio, tavolo…'],
    empty: ['Elige el mueble e indica cuántos hay.', 'Wähle das Möbelstück und gib die Anzahl an.', 'Choose the furniture and how many pieces you have.', 'Choisissez le meuble et indiquez la quantité.', 'Scegli il mobile e indica la quantità.'],
    groups: [
      ['bedroom', ['Dormitorio', 'Schlafzimmer', 'Bedroom', 'Chambre', 'Camera'], ['task_01', 'assemble_bed', 'assemble_nightstand', 'assemble_chest']],
      ['living', ['Salón y entrada', 'Wohnen & Flur', 'Living & hall', 'Salon et entrée', 'Sala e ingresso'], ['task_06', 'assemble_shelf', 'assemble_sideboard', 'assemble_shoe', 'assemble_bench']],
      ['tables', ['Mesas y sillas', 'Tische & Stühle', 'Tables & chairs', 'Tables et chaises', 'Tavoli e sedie'], ['assemble_table', 'assemble_chair', 'task_04', 'assemble_cart']],
      ['outdoor', ['Exterior', 'Draussen', 'Outdoor', 'Extérieur', 'Esterno'], ['task_07']],
      ['adjust', ['Ajustes y desmontaje', 'Anpassen & abbauen', 'Adjust & dismantle', 'Réglage et démontage', 'Regolazioni e smontaggio'], ['task_08', 'task_09', 'task_10']]
    ],
    featured: ['task_01', 'assemble_bed', 'assemble_table', 'assemble_shelf', 'assemble_chair', 'task_04'],
    short: {
      task_01: ['Montar o desmontar armarios', 'Schrank auf- oder abbauen', 'Build or dismantle a wardrobe', 'Monter ou démonter une armoire', 'Montare o smontare armadi'],
      task_04: ['Escritorios y muebles de oficina', 'Schreibtische und Büromöbel', 'Desks and office furniture', 'Bureaux et mobilier de bureau', 'Scrivanie e mobili da ufficio'],
      task_07: ['Muebles de balcón y jardín', 'Balkon- und Gartenmöbel', 'Balcony and garden furniture', 'Meubles de balcon et de jardin', 'Mobili da balcone e giardino'],
      task_08: ['Ajustar puertas y cajones', 'Möbeltüren und Schubladen justieren', 'Adjust doors and drawers', 'Régler portes et tiroirs', 'Regolare ante e cassetti'],
      task_09: ['Desmontaje para mudanza', 'Möbelabbau für den Umzug', 'Dismantle furniture for a move', 'Démontage pour déménagement', 'Smontaggio per trasloco'],
      task_10: ['Ordenar piezas y embalajes', 'Teile und Verpackung ordnen', 'Sort parts and packaging', 'Trier pièces et emballages', 'Riordinare pezzi e imballaggi']
    }
  },
  garden: {
    title: ['¿Qué necesita tu jardín?', 'Was braucht dein Garten?', 'What does your garden need?', 'Que faut-il faire au jardin ?', 'Cosa serve in giardino?'],
    placeholder: ['Busca césped, setos, plantas…', 'Rasen, Hecken, Pflanzen …', 'Search lawns, hedges, plants…', 'Gazon, haies, plantes…', 'Prato, siepi, piante…'],
    empty: ['Elige una tarea. Para el césped puedes indicar el tamaño con una foto de referencia.', 'Wähle eine Aufgabe. Die Rasengrösse kannst du anhand der Bilder schätzen.', 'Choose a task. Use the pictures to estimate your lawn size.', 'Choisissez une tâche. Les photos aident à estimer la taille de la pelouse.', 'Scegli un’attività. Le foto aiutano a stimare la superficie del prato.'],
    groups: [
      ['lawn', ['Césped y setos', 'Rasen & Hecken', 'Lawn & hedges', 'Gazon et haies', 'Prato e siepi'], ['task_01', 'garden_hedge', 'task_03']],
      ['plants', ['Plantas', 'Pflanzen', 'Plants', 'Plantes', 'Piante'], ['task_02', 'task_05', 'task_06', 'task_09', 'garden_mulch', 'garden_support']],
      ['balcony', ['Balcón y terraza', 'Balkon & Terrasse', 'Balcony & patio', 'Balcon et terrasse', 'Balcone e terrazza'], ['task_04', 'task_07', 'garden_pots']],
      ['tidy', ['Orden y limpieza', 'Aufräumen', 'Tidying', 'Rangement', 'Riordino'], ['task_08', 'garden_tools']]
    ],
    featured: ['task_01', 'task_02', 'garden_hedge', 'task_03', 'task_06', 'task_07'],
    short: {
      task_01: ['Cortar césped y recoger hojas', 'Rasen mähen und Laub sammeln', 'Mow lawn and collect leaves', 'Tondre et ramasser les feuilles', 'Tagliare l’erba e raccogliere foglie'],
      task_02: ['Riego y cuidado de macetas', 'Giessen und Topfpflege', 'Water plants and tend pots', 'Arrosage et soin des pots', 'Irrigazione e cura dei vasi'],
      task_03: ['Deshierbe y orden del jardín', 'Jäten und Garten aufräumen', 'Weed and tidy the garden', 'Désherber et ranger le jardin', 'Diserbo e riordino del giardino'],
      task_06: ['Plantar flores y aromáticas', 'Blumen und Kräuter pflanzen', 'Plant flowers and herbs', 'Planter fleurs et aromates', 'Piantare fiori ed erbe aromatiche'],
      task_08: ['Recoger ramas y restos verdes', 'Äste und Grüngut sammeln', 'Collect branches and cuttings', 'Ramasser branches et végétaux', 'Raccogliere rami e sfalci'],
      task_09: ['Preparar plantas para vacaciones', 'Pflanzen für Ferien vorbereiten', 'Prepare plants for holidays', 'Préparer les plantes avant le départ', 'Preparare le piante per le vacanze'],
      garden_hedge: ['Setos accesibles · presupuesto', 'Erreichbare Hecken · Offerte', 'Accessible hedges · quote', 'Haies accessibles · devis', 'Siepi accessibili · preventivo'],
      garden_pots: ['Limpiar macetas vacías y bandejas', 'Leere Töpfe und Schalen reinigen', 'Clean empty pots and trays', 'Laver pots vides et plateaux', 'Pulire vasi vuoti e sottovasi'],
      garden_tools: ['Cuidado de herramientas manuales', 'Handgeräte reinigen und ordnen', 'Clean and sort hand tools', 'Nettoyer et ranger les outils à main', 'Pulire e riordinare attrezzi manuali'],
      garden_mulch: ['Poner mantillo en un parterre', 'Ein Beet mulchen', 'Mulch a garden bed', 'Pailler un massif', 'Pacciamare un’aiuola'],
      garden_support: ['Colocar tutores de plantas', 'Pflanzstützen anbringen', 'Fit plant supports', 'Installer des tuteurs', 'Mettere tutori alle piante']
    }
  },
  carwash: {
    title: ['¿Qué quieres lavar?', 'Was soll sauber werden?', 'What needs cleaning?', 'Que voulez-vous laver ?', 'Cosa vuoi lavare?'],
    placeholder: ['Busca asientos, llantas…', 'Sitze, Felgen …', 'Search seats, wheels…', 'Sièges, jantes…', 'Sedili, cerchi…'],
    empty: ['Elige un paquete o combina tareas sueltas para tu vehículo.', 'Wähle ein Paket oder einzelne Aufgaben für dein Auto.', 'Choose a package or combine individual tasks for your car.', 'Choisissez un forfait ou combinez plusieurs tâches pour votre voiture.', 'Scegli un pacchetto o combina più attività per la tua auto.'],
    groups: [
      ['exterior', ['Exterior', 'Aussen', 'Exterior', 'Extérieur', 'Esterno'], ['carwash_exterior','carwash_wheels','carwash_dry','carwash_glass_out','carwash_wax']],
      ['interior', ['Interior', 'Innen', 'Interior', 'Intérieur', 'Interno'], ['carwash_vacuum_floor','carwash_mats','carwash_dashboard','carwash_glass_in','carwash_door_jambs','carwash_vents','carwash_boot']],
      ['seats', ['Asientos', 'Sitze', 'Seats', 'Sièges', 'Sedili'], ['carwash_vacuum_seat','carwash_textile_seat','carwash_leather_seat','carwash_pet_hair']]
    ],
    featured: ['carwash_exterior','carwash_wheels','carwash_vacuum_floor','carwash_dashboard','carwash_mats','carwash_textile_seat'],
    short: {
      carwash_package_exterior: ['Exterior completo','Komplett aussen','Full exterior','Extérieur complet','Esterno completo'],
      carwash_package_interior: ['Interior completo','Komplett innen','Full interior','Intérieur complet','Interno completo'],
      carwash_package_complete: ['Interior y exterior','Innen und aussen','Inside and out','Intérieur et extérieur','Interno ed esterno'],
      carwash_package_deep: ['Interior a fondo · tela','Innen intensiv · Stoff','Deep interior · fabric','Intérieur intensif · tissu','Interni a fondo · tessuto'],
      carwash_dry: ['Secado con microfibra','Mit Mikrofasertuch trocknen','Dry with microfibre','Séchage à la microfibre','Asciugatura con microfibra'],
      carwash_vacuum_floor: ['Aspirar el suelo interior','Boden im Auto saugen','Vacuum cabin floors','Aspirer les sols intérieurs','Aspirare i pavimenti interni'],
      carwash_mats: ['Una alfombrilla extraíble','Eine lose Fussmatte reinigen','Clean one removable mat','Nettoyer un tapis amovible','Pulire un tappetino rimovibile'],
      carwash_dashboard: ['Salpicadero y consola','Armaturenbrett und Konsole','Dashboard and console','Tableau de bord et console','Cruscotto e console'],
      carwash_textile_seat: ['Un asiento de tela a fondo','Einen Stoffsitz tiefenreinigen','Deep-clean one fabric seat','Un siège en tissu en profondeur','Un sedile in tessuto a fondo'],
      carwash_leather_seat: ['Cuidado de un asiento de cuero','Einen Ledersitz pflegen','Care for one leather seat','Entretien d’un siège en cuir','Cura di un sedile in pelle'],
      carwash_door_jambs: ['Marcos interiores de puertas','Türfalze reinigen','Clean door jambs','Encadrements de portes','Battute delle portiere'],
      carwash_pet_hair: ['Pelo de animales en asientos','Tierhaare im Sitzbereich','Pet hair in seating area','Poils d’animaux sur les sièges','Peli di animali sui sedili'],
      carwash_vents: ['Rejillas de aire accesibles','Erreichbare Lüftungsdüsen','Accessible air vents','Aérateurs accessibles','Bocchette d’aria accessibili'],
      carwash_wax: ['Encerado a mano','Von Hand wachsen','Hand waxing','Cirage à la main','Ceratura a mano']
    }
  },
  moving: {
    title: ['¿Qué necesitas trasladar?', 'Was möchtest du zügeln?', 'What are you moving?', 'Que faut-il déménager ?', 'Cosa devi traslocare?'],
    placeholder: ['Busca cajas, sofá, carga…','Kartons, Sofa, Beladen …','Search boxes, sofa, loading…','Cartons, canapé, chargement…','Scatole, divano, carico…'],
    empty: ['Elige las tareas y revisa si se cuentan por objeto, lote u hora.', 'Wähle die Aufgaben und prüfe, ob pro Stück, Gruppe oder Stunde gezählt wird.', 'Choose tasks and check the unit for each one. It can be an item, a batch or an hour.', 'Choisissez les tâches et vérifiez si elles se comptent par objet, par lot ou par heure.', 'Scegli le attività e verifica se si contano per oggetto, lotto o ora.'],
    groups: [
      ['boxes',['Embalaje','Einpacken','Packing','Emballage','Imballaggio'],['moving_pack_boxes','moving_pack_fragile','moving_seal_boxes','moving_protect']],
      ['carrying',['Traslados','Tragen','Carrying','Transport','Trasporto'],['moving_carry_boxes','moving_sofa','moving_table','moving_appliance','moving_clothes']],
      ['loading',['Carga y descarga','Be- und Entladen','Loading & unloading','Chargement','Carico e scarico'],['moving_load','moving_unload']],
      ['furniture',['Montaje','Montage','Assembly','Montage','Montaggio'],['moving_disassemble','moving_assemble']],
      ['unpacking',['Desembalaje','Auspacken','Unpacking','Déballage','Disimballaggio'],['moving_unpack','moving_sort','moving_cardboard']]
    ],
    featured: ['moving_pack_boxes','moving_carry_boxes','moving_load','moving_unload','moving_sofa','moving_unpack'],
    short: {
      moving_pack_boxes: ['Embalar libros y objetos','Bücher und Dinge einpacken','Pack books and items','Emballer livres et objets','Imballare libri e oggetti'],
      moving_pack_fragile: ['Embalar objetos frágiles','Zerbrechliches einpacken','Pack fragile items','Emballer les objets fragiles','Imballare oggetti fragili'],
      moving_unpack: ['Desembalar y colocar','Auspacken und einräumen','Unpack and put away','Déballer et ranger','Disimballare e sistemare'],
      moving_carry_boxes: ['Mover cajas en el inmueble','Kartons im Haus tragen','Carry boxes within the building','Porter les cartons dans le bâtiment','Spostare scatole nell’edificio'],
      moving_load: ['Cargar un vehículo · 1 h','Fahrzeug beladen · 1 Std.','Load a vehicle · 1 h','Charger un véhicule · 1 h','Caricare un veicolo · 1 ora'],
      moving_unload: ['Descargar un vehículo · 1 h','Fahrzeug entladen · 1 Std.','Unload a vehicle · 1 h','Décharger un véhicule · 1 h','Scaricare un veicolo · 1 ora'],
      moving_disassemble: ['Desmontar cama o mueble sencillo','Bett oder einfaches Möbel abbauen','Dismantle bed or simple furniture','Démonter lit ou meuble simple','Smontare letto o mobile semplice'],
      moving_assemble: ['Montar cama o mueble sencillo','Bett oder einfaches Möbel aufbauen','Assemble bed or simple furniture','Monter un lit ou meuble simple','Montare letto o mobile semplice'],
      moving_protect: ['Cubrir un mueble para protegerlo','Möbel mit Decke schützen','Protect furniture with covers','Protéger un meuble avec une housse','Coprire un mobile per proteggerlo'],
      moving_appliance: ['Mover aparato desconectado','Ausgestecktes Gerät tragen','Move a disconnected appliance','Déplacer un appareil débranché','Spostare un apparecchio scollegato'],
      moving_sort: ['Repartir 10 cajas por estancias','10 Kartons auf Räume verteilen','Sort 10 boxes by room','Répartir 10 cartons par pièce','Distribuire 10 scatole per stanza'],
      moving_cardboard: ['Plegar 10 cartones vacíos','10 leere Kartons falten','Fold 10 empty boxes','Plier 10 cartons vides','Piegare 10 scatole vuote'],
      moving_clothes: ['Mover ropa protegida en el edificio','Verpackte Kleidung im Haus tragen','Move packed clothes indoors','Déplacer du linge emballé sur place','Spostare vestiti protetti in casa']
    }
  },
  shopping: {
    title: ['¿Qué recado necesitas?', 'Welche Besorgung steht an?', 'What errands do you need?', 'Quelles courses prévoir ?', 'Di quali commissioni hai bisogno?'],
    placeholder: ['Busca compras, paquetes…','Einkäufe, Pakete …','Search shopping, parcels…','Courses, colis…','Spesa, pacchi…'],
    empty: ['Elige qué comprar, recoger o entregar.', 'Wähle, was wir einkaufen, abholen oder abgeben sollen.', 'Choose what to buy, pick up or drop off.', 'Choisissez quoi acheter, récupérer ou déposer.', 'Scegli cosa comprare, ritirare o consegnare.'],
    groups: [
      ['groceries',['Compras','Einkaufen','Shopping','Achats','Acquisti'],['task_01','task_04','task_08','task_09']],
      ['pickup',['Recogidas','Abholen','Pickups','Retraits','Ritiri'],['task_02','task_05','task_07','errand_flowers']],
      ['parcels',['Envíos y devoluciones','Post & Retouren','Post & returns','Envois et retours','Spedizioni e resi'],['task_06','errand_return','errand_post']],
      ['errands',['Recados','Besorgungen','Errands','Services','Commissioni'],['task_03','errand_recycling']]
    ],
    featured: ['task_01','task_02','task_03','task_05','task_06','task_04'],
    short: {
      task_01: ['Compra de supermercado','Lebensmitteleinkauf','Grocery shopping','Courses au supermarché','Spesa al supermercato'],
      task_04: ['Productos de higiene y limpieza','Hygiene- und Putzmittel kaufen','Buy toiletries and cleaning supplies','Produits d’hygiène et d’entretien','Acquisti per igiene e pulizia'],
      task_06: ['Entrega o recogida de paquetes','Pakete abgeben oder abholen','Parcel point drop-off or pickup','Dépôt ou retrait en point relais','Ritiro o consegna al punto pacchi'],
      task_07: ['Recoger ropa en lavandería','Wäsche abholen','Collect laundry','Récupérer le linge au pressing','Ritirare capi in lavanderia'],
      task_09: ['Preparar la lista de compras','Einkaufsliste erstellen','Prepare a shopping list','Préparer la liste de courses','Preparare la lista della spesa'],
      errand_return: ['Devolución con tu autorización','Retoure mit deiner Vollmacht','Return with your authorisation','Retour avec votre autorisation','Reso con tua autorizzazione'],
      errand_flowers: ['Recoger flores o regalo preparado','Blumen oder Geschenk abholen','Collect flowers or a ready gift','Retirer fleurs ou cadeau préparé','Ritirare fiori o regalo pronto'],
      errand_recycling: ['Entrega en punto de reciclaje','Recycling zur Sammelstelle','Drop off recycling','Dépôt au point de recyclage','Consegna al centro di riciclaggio'],
      errand_post: ['Llevar cartas o documentos a Correos','Briefe oder Dokumente zur Post','Post letters or documents','Déposer le courrier à la poste','Lettere o documenti alla posta']
    }
  },
  custom: {
    title: ['¿Qué ayuda necesitas?', 'Welche Hilfe brauchst du?', 'What help do you need?', 'Quel est votre besoin ?', 'Di cosa hai bisogno?'],
    placeholder: ['Busca cajas, armarios, invitados…','Kartons, Schränke, Gäste …','Search boxes, cupboards, guests…','Cartons, placards, invités…','Scatole, armadi, ospiti…'],
    empty: ['Elige una tarea o describe tu solicitud con tus propias palabras.', 'Wähle eine Aufgabe oder beschreibe dein Anliegen in eigenen Worten.', 'Choose a task or describe what you need in your own words.', 'Choisissez une tâche ou expliquez votre besoin avec vos propres mots.', 'Scegli un’attività o descrivi a parole tue ciò che ti serve.'],
    groups: [
      ['request',['A medida','Individuell','Custom help','Sur mesure','Su misura'],['task_01','task_02','task_03','task_08','task_09']],
      ['home',['Hogar','Zuhause','Home','Maison','Casa'],['task_05','custom_light_move','custom_sort']],
      ['boxes',['Cajas','Kartons','Boxes','Cartons','Scatole'],['task_04','custom_labels']],
      ['guests',['Preparativos','Vorbereitung','Preparations','Préparatifs','Preparativi'],['task_06','task_07','custom_seasonal']]
    ],
    featured: ['task_02','task_08','task_04','task_05','task_06','task_03'],
    short: {
      task_02: ['Describir mi tarea','Aufgabe beschreiben','Describe my task','Décrire ma tâche','Descrivere la mia attività'],
      task_03: ['Pedir presupuesto a medida','Individuelle Offerte anfragen','Request a custom quote','Demander un devis sur mesure','Chiedere un preventivo su misura'],
      task_04: ['Embalar y desembalar cajas','Kartons ein- und auspacken','Pack and unpack boxes','Faire et défaire des cartons','Imballare e disimballare scatole'],
      task_05: ['Organizar armarios y espacios','Schränke und Stauräume ordnen','Organise cupboards and storage','Organiser les placards et réserves','Riordinare armadi e ripostigli'],
      task_06: ['Preparar cuarto de invitados','Gästezimmer vorbereiten','Prepare a guest room','Préparer une chambre d’amis','Preparare la camera degli ospiti'],
      task_07: ['Preparar una reunión','Treffen vorbereiten','Prepare for a gathering','Préparer une rencontre','Preparare un incontro'],
      task_08: ['Combinar varias tareas','Mehrere Aufgaben kombinieren','Combine several tasks','Combiner plusieurs tâches','Combinare più attività'],
      task_09: ['Consultar una tarea sin categoría','Nicht aufgeführte Aufgabe anfragen','Ask about an unlisted task','Demander une tâche non listée','Chiedere un’attività non in elenco'],
      custom_light_move: ['Mover un mueble ligero en casa','Leichtes Möbel zu Hause umstellen','Move light furniture at home','Déplacer un meuble léger chez soi','Spostare un mobile leggero in casa'],
      custom_seasonal: ['Decoración de temporada','Saisonale Dekoration','Seasonal decorations','Décorations de saison','Decorazioni stagionali'],
      custom_labels: ['Etiquetar cajas y espacios','Kisten und Ablagen beschriften','Label boxes and storage','Étiqueter cartons et rangements','Etichettare scatole e ripostigli']
    }
  },
  admin: {
    title: ['¿Qué trámite necesitas hacer?', 'Was möchtest du erledigen?', 'What paperwork needs doing?', 'Quelle démarche préparer ?', 'Quale pratica devi sbrigare?'],
    placeholder: ['Busca formularios, cartas…','Formulare, Briefe …','Search forms, letters…','Formulaires, lettres…','Moduli, lettere…'],
    empty: ['Elige el trámite o el tipo de documento con el que necesitas ayuda.', 'Wähle den Vorgang oder das Dokument, bei dem du Hilfe brauchst.', 'Choose the task or document you need help with.', 'Choisissez la démarche ou le document qui vous pose problème.', 'Scegli la pratica o il documento per cui ti serve aiuto.'],
    groups: [
      ['forms',['Trámites','Formalitäten','Paperwork','Démarches','Pratiche'],['task_01','task_03','task_06','task_10']],
      ['paper',['Documentos','Dokumente','Documents','Documents','Documenti'],['task_02','task_04','task_05']],
      ['mail',['Correo','Post','Mail','Courrier','Posta'],['task_07','admin_labels']],
      ['planning',['Agenda','Agenda','Planning','Agenda','Agenda'],['task_09','admin_contacts']],
      ['data',['Datos y gastos','Daten & Kosten','Data & expenses','Données et frais','Dati e spese'],['task_08','admin_inventory','admin_expenses']]
    ],
    featured: ['task_01','task_02','task_03','task_04','task_07','task_10'],
    short: {
      task_01: ['Ayuda con formularios','Hilfe bei Formularen','Help filling in forms','Aide avec les formulaires','Aiuto con i moduli'],
      task_02: ['Ordenar documentos y correo','Dokumente und Post ordnen','Sort documents and mail','Trier documents et courrier','Riordinare documenti e posta'],
      task_03: ['Citas y trámites cotidianos','Termine und Formalitäten','Appointments and paperwork','Rendez-vous et démarches','Appuntamenti e pratiche'],
      task_04: ['Escanear, imprimir y copiar','Scannen, drucken und kopieren','Scan, print and copy','Scanner, imprimer et copier','Scansioni, stampe e copie'],
      task_05: ['Escanear y archivar recibos','Belege scannen und ablegen','Scan and file receipts','Scanner et classer les reçus','Scansione e archivio ricevute'],
      task_06: ['Documentos para una cita','Unterlagen für einen Termin','Documents for an appointment','Documents pour un rendez-vous','Documenti per un appuntamento'],
      task_07: ['Cartas y correos sencillos','Einfache Briefe und E-Mails','Simple letters and emails','Lettres et e-mails simples','Lettere ed e-mail semplici'],
      task_08: ['Datos en hojas de cálculo','Daten in Tabellen eingeben','Enter data in spreadsheets','Saisie dans un tableur','Dati in fogli di calcolo'],
      task_09: ['Calendario y recordatorios','Kalender und Erinnerungen','Calendar and reminders','Calendrier et rappels','Calendario e promemoria'],
      task_10: ['Portales y formularios en línea','Onlineportale und Formulare','Online portals and forms','Portails et formulaires en ligne','Portali e moduli online'],
      admin_labels: ['Etiquetas y sobres de envío','Versandetiketten und Couverts','Shipping labels and envelopes','Étiquettes et enveloppes','Etichette e buste per invii'],
      admin_inventory: ['Inventario del hogar con fotos','Hausinventar mit Fotos','Home inventory with photos','Inventaire du foyer avec photos','Inventario di casa con foto'],
      admin_expenses: ['Lista de gastos del hogar','Haushaltsausgaben auflisten','List household expenses','Lister les dépenses du foyer','Elenco delle spese di casa'],
      admin_contacts: ['Organizar contactos','Kontaktverzeichnis ordnen','Organise a contact list','Classer les contacts','Organizzare la rubrica']
    }
  },
  digital: {
    title: ['¿Qué necesitas configurar?', 'Was möchtest du einrichten?', 'What needs setting up?', 'Que faut-il configurer ?', 'Cosa vuoi configurare?'],
    placeholder: ['Busca móvil, wifi, correo…','Handy, WLAN, E-Mail …','Search phone, Wi-Fi, email…','Téléphone, Wi-Fi, e-mail…','Telefono, Wi-Fi, e-mail…'],
    empty: ['Elige el dispositivo o la aplicación con la que necesitas ayuda.', 'Wähle das Gerät oder die App, bei der du Hilfe brauchst.', 'Choose the device or app you need help with.', 'Choisissez l’appareil ou l’application qui vous pose problème.', 'Scegli il dispositivo o l’app per cui ti serve aiuto.'],
    groups: [
      ['devices',['Dispositivos','Geräte','Devices','Appareils','Dispositivi'],['task_01','task_04','digital_accessibility']],
      ['connections',['Conexiones','Anschlüsse','Connections','Connexions','Connessioni'],['task_02','task_08','digital_peripherals','digital_scanner']],
      ['apps',['Aplicaciones','Apps','Apps','Applis','App'],['task_03','task_09','task_10','task_11']],
      ['files',['Archivos y datos','Dateien & Daten','Files & data','Fichiers et données','File e dati'],['task_05','task_06','task_07','digital_passwords']]
    ],
    featured: ['task_01','task_02','task_03','task_04','task_05','task_08'],
    short: {
      task_01: ['Configurar móvil y ordenador','Handy und Computer einrichten','Set up phones and computers','Configurer mobiles et PC','Configurare cellulari e PC'],
      task_02: ['Instalar impresora y wifi','Drucker und WLAN einrichten','Set up printers and Wi-Fi','Installer imprimante et Wi-Fi','Installare stampante e Wi-Fi'],
      task_03: ['Apps, correo y videollamadas','Apps, E-Mail und Videoanrufe','Apps, email and video calls','Applis, e-mails et appels vidéo','App, e-mail e videochiamate'],
      task_05: ['Transferir fotos y contactos','Fotos und Kontakte übertragen','Transfer photos and contacts','Transférer photos et contacts','Trasferire foto e contatti'],
      task_08: ['Conectar una Smart TV','Smart-TV verbinden','Connect a smart TV','Connecter une Smart TV','Collegare una smart TV'],
      task_09: ['Aprender WhatsApp y videollamadas','WhatsApp und Videoanrufe üben','Learn WhatsApp and video calls','Apprendre WhatsApp et la visio','Imparare WhatsApp e videochiamate'],
      task_10: ['Configurar correo y calendario','E-Mail und Kalender einrichten','Set up email and calendars','Configurer e-mail et agenda','Configurare e-mail e agenda'],
      task_11: ['Ayuda para actualizar apps','Hilfe bei App-Updates','Help with app updates','Aide à la mise à jour des applis','Aiuto per aggiornare le app'],
      digital_accessibility: ['Letra y accesibilidad','Schrift und Bedienungshilfen','Text size and accessibility','Taille du texte et accessibilité','Testo e accessibilità'],
      digital_peripherals: ['Teclado, ratón y monitor','Tastatur, Maus und Monitor','Keyboard, mouse and monitor','Clavier, souris et écran','Tastiera, mouse e monitor'],
      digital_passwords: ['Configurar gestor de contraseñas','Passwortmanager einrichten','Set up a password manager','Gestionnaire de mots de passe','Impostare un gestore di password']
    }
  },
  pets: {
    title: ['¿Qué necesita tu mascota?', 'Was braucht dein Haustier?', 'What does your pet need?', 'Que faire pour votre animal ?', 'Cosa serve al tuo animale?'],
    placeholder: ['Busca paseos, comida, visitas…','Spaziergänge, Futter, Besuche …','Search walks, feeding, visits…','Balades, repas, visites…','Passeggiate, cibo, visite…'],
    empty: ['Elige una o varias tareas para el cuidado de tu mascota.', 'Wähle eine oder mehrere Aufgaben für dein Haustier.', 'Choose one or more tasks for your pet.', 'Choisissez une ou plusieurs tâches pour votre animal.', 'Scegli una o più attività per il tuo animale.'],
    groups: [
      ['walks',['Paseos','Spaziergänge','Walks','Balades','Passeggiate'],['task_01','task_08']],
      ['visits',['Visitas y juegos','Besuche & Spiel','Visits & play','Visites et jeux','Visite e giochi'],['task_03','task_06','task_09']],
      ['care',['Comida y cuidados','Futter & Pflege','Food & care','Repas et soins','Cibo e cura'],['task_02','task_04','task_07']],
      ['clean',['Espacio y limpieza','Platz & Reinigung','Space & cleaning','Espace et entretien','Spazio e pulizia'],['task_05','pet_cage','pet_space','pet_bedding','pet_toys']]
    ],
    featured: ['task_01','task_02','task_03','task_06','task_05','task_07'],
    short: {
      task_02: ['Dar comida y agua a mascotas','Tiere füttern und tränken','Give pets food and water','Nourrir et abreuver les animaux','Cibo e acqua per animali'],
      task_03: ['Visitas para cuidar mascotas','Haustierbesuche','Pet care visits','Visites pour soins aux animaux','Visite per accudire animali'],
      task_04: ['Agua fresca y cuencos limpios','Wasser wechseln, Näpfe putzen','Fresh water and clean bowls','Eau fraîche et gamelles propres','Acqua fresca e ciotole pulite'],
      task_06: ['Juegos y compañía','Spielen und Gesellschaft leisten','Playtime and companionship','Jeux et compagnie','Gioco e compagnia'],
      task_08: ['Paseos puntuales o regulares','Gassi gehen · einmalig oder regelmässig','One-off or regular walks','Balades ponctuelles ou régulières','Passeggiate singole o regolari'],
      task_09: ['Enviar un resumen de la visita','Besuchsbericht senden','Send a visit update','Envoyer un bilan de visite','Inviare un resoconto della visita'],
      pet_cage: ['Limpiar jaula de animal pequeño','Kleintierkäfig reinigen','Clean a small pet’s cage','Nettoyer la cage d’un petit animal','Pulire gabbia per piccoli animali'],
      pet_space: ['Espacio para la nueva mascota','Platz fürs neue Haustier','Prepare a space for a new pet','Espace pour un nouvel animal','Spazio per il nuovo animale'],
      pet_bedding: ['Lavar mantas y camas','Tierdecken und Betten waschen','Wash pet blankets and beds','Laver couvertures et couchages','Lavare coperte e cucce'],
      pet_toys: ['Limpiar juguetes y accesorios','Spielzeug und Zubehör reinigen','Clean pet toys and accessories','Nettoyer jouets et accessoires','Pulire giochi e accessori']
    }
  },
  companionship: {
    title: ['¿Para qué buscas compañía?', 'Wobei wünschst du Begleitung?', 'When would you like company?', 'Quelle activité partager ?', 'Quando vuoi compagnia?'],
    placeholder: ['Busca citas, paseos, lectura…','Termine, Spaziergänge, Lesen …','Search visits, walks, reading…','Rendez-vous, balades, lecture…','Appuntamenti, passeggiate…'],
    empty: ['Elige los planes o las actividades que te gustaría compartir.', 'Wähle, was du gemeinsam unternehmen möchtest.', 'Choose what you would like to do together.', 'Choisissez les activités que vous souhaitez partager.', 'Scegli le attività che vorresti condividere.'],
    groups: [
      ['appointments',['Citas y trámites','Termine','Appointments','Rendez-vous','Appuntamenti'],['task_01','task_04','task_05']],
      ['outings',['Paseos y compras','Unterwegs','Walks & shopping','Promenades','Passeggiate'],['task_02','task_06','task_10']],
      ['activities',['En casa','Zuhause','At home','À la maison','A casa'],['task_03','task_07','task_08','companion_crafts','companion_cooking','companion_photos']],
      ['social',['Salidas y familia','Kultur & Familie','Culture & family','Culture et famille','Cultura e famiglia'],['task_09','companion_family']]
    ],
    featured: ['task_01','task_02','task_03','task_04','task_06','task_07'],
    short: {
      task_02: ['Compañía en paseos y compras','Spaziergänge und Einkäufe','Company on walks and errands','Promenades et courses ensemble','Passeggiate e spesa insieme'],
      task_03: ['Conversación y compañía','Gespräche und Gesellschaft','Conversation and company','Conversation et compagnie','Conversazione e compagnia'],
      task_04: ['Acompañar al médico sin dar cuidados','Arztbegleitung ohne med. Betreuung','Medical visits · non-clinical escort','Visites médicales sans soins','Visite mediche senza cure sanitarie'],
      task_05: ['Compañía en oficinas y trámites','Begleitung zu Behörden und Büros','Company at public offices','Accompagnement aux démarches','Accompagnamento negli uffici'],
      task_06: ['Paseos por el barrio o parque','Spaziergänge im Quartier oder Park','Local walks or park strolls','Balades de quartier ou au parc','Passeggiate in zona o al parco'],
      task_08: ['Juegos de mesa y ocio tranquilo','Brettspiele und ruhige Hobbys','Board games and quiet pastimes','Jeux de société et loisirs calmes','Giochi da tavolo e svago tranquillo'],
      task_09: ['Salidas culturales en compañía','Begleitung zu Kulturanlässen','Company on cultural outings','Sorties culturelles ensemble','Uscite culturali insieme'],
      task_10: ['Orientación en rutas diarias','Orientierung auf Alltagswegen','Help navigating daily routes','Aide aux trajets quotidiens','Orientarsi nei tragitti abituali'],
      companion_crafts: ['Manualidades sencillas juntos','Gemeinsam einfach basteln','Do simple crafts together','Petits bricolages ensemble','Lavoretti semplici insieme'],
      companion_family: ['Compañía en reunión familiar','Begleitung zum Familientreffen','Company at a family gathering','Réunion de famille en compagnie','Incontro familiare in compagnia'],
      companion_cooking: ['Cocinar juntos una receta fácil','Gemeinsam einfach kochen','Cook a simple recipe together','Recette simple à deux','Una ricetta semplice insieme'],
      companion_photos: ['Ordenar recuerdos y álbumes','Erinnerungen und Alben ordnen','Sort keepsakes and albums','Trier souvenirs et albums','Riordinare ricordi e album']
    }
  }
};
