// Presentation and inline checks for the document settings area. The rules schema
// supplies defaults, limits and translated field names. PHP validates publication.
import {slots233} from './document-options233';

const words:Record<string,string[]>={
 unlimited:['Sin borrado automático','Keine automatische Löschung','No automatic deletion','Sans suppression automatique','Senza eliminazione automatica'],
 change:['1 cambio sin publicar','1 unveröffentlichte Änderung','1 unpublished change','1 modification non publiée','1 modifica non pubblicata'],
 keepPolicy:['Cada tipo de documento tiene una casilla para desactivar el borrado automático en nuevas subidas y sustituciones. Las fechas ya asignadas se mantienen. Al desmarcarla y publicar, empieza el plazo elegido para los archivos sin fecha. El colaborador puede retirar sus documentos o cerrar su cuenta.','Für jeden Dokumenttyp kannst du die automatische Löschung neuer oder ersetzter Dateien per Häkchen ausschalten. Bestehende Löschdaten bleiben gültig. Entfernst du das Häkchen, läuft für Dateien ohne Löschdatum ab der Veröffentlichung die gewählte Frist. Partner können Dokumente entfernen oder ihr Konto schliessen.','Each document type has a checkbox to stop automatic deletion of new and replacement uploads. Files with an existing deletion date keep it. When you untick the box and publish, the selected period starts for files without a date. Partners can withdraw documents or close their account.','Pour chaque type de document, coche la case pour éviter la suppression automatique des nouveaux envois et des remplacements. Les dates existantes restent valables. Si tu décoches la case, le délai choisi commence à la publication pour les fichiers sans date. Les prestataires peuvent retirer leurs documents ou fermer leur compte.','Per ogni tipo di documento, spunta la casella per disattivare l’eliminazione automatica di nuovi invii e sostituzioni. Le date già assegnate restano valide. Se togli la spunta, il periodo scelto per i file senza data inizia alla pubblicazione. I collaboratori possono ritirare i documenti o chiudere l’account.'],
 retention:['Conservación de archivos','Dateiaufbewahrung','File retention','Conservation des fichiers','Conservazione dei file'],
 manageRetention:['Editar la conservación general','Allgemeine Aufbewahrung ändern','Edit general retention settings','Modifier la conservation globale','Modifica la conservazione generale'],
 section:['Ir al documento','Zum Dokument','Jump to a document','Accéder à un document','Vai a un documento'],
 permit:['Permiso de trabajo','Arbeitsbewilligung','Work permit','Permis de travail','Permesso di lavoro'],
 record:['Antecedentes','Strafregister','Criminal record','Casier judiciaire','Casellario giudiziale'],
 ahv:['Autónomo · AHV','Selbständig · AHV','Self-employed · AHV','Indépendant · AVS','Indipendente · AVS'],
 cert:['Certificaciones','Zertifikate','Certifications','Certificats','Certificazioni'],
 live:['Activo','Aktiv','Active','Actif','Attivo'],
 paused:['En pausa','Pausiert','Paused','En pause','In pausa'],
 policy:['¿Qué pasa con los archivos ya enviados?','Was passiert mit bisherigen Dateien?','What happens to existing files?','Que deviennent les fichiers déjà transmis ?','Cosa succede ai file già inviati?'],
 general:['Elige un servicio para personalizar sus certificaciones. Los demás documentos se configuran para todos.','Wähle einen Service, um seine Zertifikate anzupassen. Die übrigen Dokumente gelten für alle.','Choose a service to customise its certificates. Other document settings apply to everyone.','Choisis un service pour personnaliser ses certificats. Les autres documents se règlent pour tous.','Scegli un servizio per personalizzare le certificazioni. Gli altri documenti si configurano per tutti.'],
 specific:['Pulsa «Personalizar» para cambiar un ajuste solo en este servicio. Los demás siguen usando el valor general.','Mit «Anpassen» änderst du nur diesen Service. Die übrigen Einstellungen übernehmen den allgemeinen Wert.','Choose “Customise” to change a setting for this service only. Other settings keep the general value.','Choisis « Personnaliser » pour changer un réglage pour ce service uniquement. Les autres gardent la valeur globale.','Scegli «Personalizza» per modificare un’impostazione solo per questo servizio. Le altre mantengono il valore generale.'],
 pausedHelp:['No se aceptan nuevos archivos. Puedes preparar los ajustes antes de reactivar las subidas.','Neue Uploads sind pausiert. Du kannst die Einstellungen vor der erneuten Freigabe anpassen.','New uploads are paused. You can prepare settings before turning uploads back on.','Les nouveaux envois sont suspendus. Tu peux préparer les réglages avant de les réactiver.','I nuovi invii sono sospesi. Puoi preparare le impostazioni prima di riattivarli.'],
 slots:['Tipos de certificación','Zertifikatstypen','Certificate types','Types de certificats','Tipi di certificazione'],
 slotHelp:['Activa las opciones que quieras ofrecer y edita sus nombres en el idioma seleccionado. Deja el nombre vacío para usar el habitual.','Aktiviere die gewünschten Optionen und passe die Namen in der gewählten Sprache an. Leere Felder verwenden den Standardnamen.','Enable the options you want and edit their names in the selected language. Leave a name blank to use the standard label.','Active les options voulues et adapte leur nom dans la langue choisie. Un champ vide conserve le nom habituel.','Attiva le opzioni desiderate e modifica i nomi nella lingua scelta. Lascia il campo vuoto per usare il nome predefinito.'],
 hidden:['Esta opción no se mostrará al subir nuevos archivos.','Diese Option wird bei neuen Uploads nicht angezeigt.','This option will not appear for new uploads.','Cette option sera masquée pour les nouveaux envois.','Questa opzione sarà nascosta per i nuovi invii.'],
 restore:['Volver arriba','Nach oben','Back to top','Retour en haut','Torna in alto'],
 custom:['Para este servicio','Für diesen Service','For this service','Pour ce service','Per questo servizio'],
 defaults:['Nombre predeterminado','Standardname','Default name','Nom par défaut','Nome predefinito'],
 example:['Indica qué debe aparecer en el certificado.','Was muss auf dem Zertifikat stehen?','Explain what the certificate should show.','Précise ce qui doit figurer sur le certificat.','Indica quali dati devono comparire sul certificato.'],
 duplicate:['Elige nombres distintos para los tres tipos de certificación.','Verwende für jeden Zertifikatstyp einen eigenen Namen.','Use a different name for each certificate type.','Choisis un nom différent pour chaque type de certificat.','Usa un nome diverso per ogni tipo di certificazione.'],
 range:['Usa un número entero en el intervalo','Gib eine ganze Zahl in diesem Bereich ein','Enter a whole number in the range','Saisis un nombre entier dans la plage','Inserisci un numero intero nell’intervallo'],
 allOff:['Activa al menos un tipo para que se puedan subir certificaciones.','Aktiviere mindestens einen Typ, um das Hochladen von Zertifikaten zu ermöglichen.','Enable at least one type to allow certificate uploads.','Active au moins un type pour autoriser le dépôt de certificats.','Attiva almeno un tipo per consentire il caricamento dei certificati.']
};
export function docText234(key:string,lang:string){
 const value=words[key];
 return value?.[['es','de','en','fr','it'].indexOf(lang)]||value?.[0]||key;
}
export const docIcons234:Record<string,string>={
 file:'M5 4H19A2 2 0 0 1 21 6V18A2 2 0 0 1 19 20H5A2 2 0 0 1 3 18V6A2 2 0 0 1 5 4ZM12 16V8M8 12L12 8L16 12',
 permit:'M5 5H19Q22 5 22 8V16Q22 19 19 19H5Q2 19 2 16V8Q2 5 5 5ZM10 10A2 2 0 1 0 6 10A2 2 0 1 0 10 10ZM5 16Q8 12 11 16M14 10H18M14 14H17',
 record:'M12 2L20 5V11C20 16 16 20 12 22C8 20 4 16 4 11V5ZM8 12L11 15L16 9',
 ahv:'M3 9L12 3L21 9ZM5 12V17M10 12V17M14 12V17M19 12V17M3 21H21',
 cert:'M19 9A7 7 0 1 0 5 9A7 7 0 1 0 19 9ZM8 15L6 22L12 19L18 22L16 15M9 9L11 11L15 7'
};
export function docGroups234(fields:string[]){
 const groups:Record<string,string[]>={};
 for(const key of fields)(groups[key.split('_')[0]]??=[]).push(key);
 return Object.entries(groups).map(([id,keys])=>{
  const keep=id+'_keep';
  if(keys.includes(keep)&&keys.includes(id+'_months')){
   keys.splice(keys.indexOf(keep),1);
   keys.splice(keys.indexOf(id+'_months'),0,keep);
  }
  return {id,keys,primary:keys[0]};
 });
}
export function docRangeError234(spec:any,value:unknown){
 return spec.type==='number'&&(typeof value!=='number'||!Number.isInteger(value)||value<spec.min||value>spec.max);
}
export function repeatedLabel234(values:any,lang:string){
 const used=new Set<string>();
 for(const slot of slots233){
  const key='cert_'+slot+'_name';
  const value=values[key]?.[lang]?.trim().toLowerCase();
  if(!value)continue;
  if(used.has(value))return key;
  used.add(value);
 }
 return '';
}
