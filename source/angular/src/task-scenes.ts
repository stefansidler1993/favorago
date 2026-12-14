import photoMap from './task-photo-map.json';
import defaults from './task-defaults.json';

export type TaskScene = {image:string; size:string; position:string};
const languages = ['de','en','es','fr','it'];
export function originalTask(service:string, task:any):boolean {
    const original = (defaults as any)[service]?.tasks?.find((candidate:any) => candidate.id === task?.id);
    return !!original && languages.every(language => task.names?.[language] === original.names[language]);
}

// Assets and cell numbers are local catalogue data, never arbitrary URLs from a task name.
const sheets:Record<string,[file:string,rows:number,columns?:number]> = {
    services:['services-backgrounds-v156',3],
    reference:['task-references-3d',4],
    appliances:['appliances-options-3d',2],
    assembly:['assembly-actions-3d',2],
    packages:['carwash-packages-v34',2],
    extra:['tasks-extra-v223',4],
    details:['tasks-details-v223',2,2],
    moving:['tasks-moving-v32',4],
    carwash:['tasks-carwash-v32',4],
    clean:['tasks-clean-v22',4],
    outdoor:['tasks-outdoor-v22',4],
    organisation:['tasks-organisation-v22',4],
    digital:['tasks-digital-v22',4],
    pets:['tasks-pets-v22',4],
    companionship:['tasks-companionship-v22',4]
};

function crop(sheet:string, index:number):TaskScene {
    const [file,rows,columns=4]=sheets[sheet];
    // The service photos are 384 × 341. Centre a square inside each photo.
    const width=sheet==='services'?4.5:columns;
    const x=((index%columns+0.5)*width/columns-0.5)/(width-1);
    return {
        image:'url(/images/'+file+'.webp)',
        size:width*100+'% '+rows*100+'%',
        position:x*100+'% '+Math.floor(index/columns)*100/(rows-1)+'%'
    };
}

export function taskScene(service:string, task:any):TaskScene|null {
    if (!originalTask(service,task)) return null;
    const photo=(photoMap as any)[service]?.[task.id];
    return photo ? crop(photo[0],photo[1]) : null;
}

export function serviceScene(service:string):TaskScene {
    // A task with no reliable match gets a general impression of the service.
    // Moving and car washing do not have a catch-all card in the default plan.
    const generic=(photoMap as any)[service]?.other;
    if(generic) return crop(generic[0],generic[1]);
    return crop('services',service==='moving'?8:service==='carwash'?9:11);
}
