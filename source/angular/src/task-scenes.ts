import photoMap from './task-photo-map.json';
import defaults from './task-defaults.json';
interface TaskScene {
    image: string;
    size: string;
    position: string;
}
export function originalTask(service: string, task: any): boolean {
    const original = (defaults as any)[service]?.tasks.find((candidate: any) => candidate.id === task.id);
    return !!original && ['de', 'en', 'es', 'fr', 'it'].every(language => task.names?.[language] === original.names[language]);
}
const cells: Record<string, Record<string, number>> = { cleaning: { clean_rooms: 2, clean_windows: 3, clean_ovens: 0, clean_fridges: 1, clean_beds: 4, task_02: 2, task_03: 3, task_04: 0, task_05: 1, task_07: 4 }, assembly: { task_01: 7, task_02: 6, task_03: 5, task_09: 7 }, shopping: { task_01: 14, task_02: 15, task_06: 15 }, garden: { task_01: 11, task_02: 10, task_04: 10, task_05: 10, task_06: 10, task_09: 10 }, pets: { task_01: 8, task_02: 9, task_04: 9, task_08: 8 }, digital: { task_01: 12, task_02: 13, task_04: 12 }, admin: { task_04: 13 }, custom: { task_04: 15 } };
export function taskScene(service: string, task: any): TaskScene | null {
    if (!originalTask(service, task))
        return null;
    if (service === 'carwash' && task.id.startsWith('carwash_package_')) {
        const index = ['exterior', 'interior', 'complete', 'deep'].indexOf(task.id.replace('carwash_package_', ''));
        if (index >= 0) {
            return {
                image: 'url(/images/carwash-packages-v34.png)',
                size: '400% 200%',
                position: `${index * 100 / 3}% 100%`
            };
        }
    }
    const photo = (photoMap as any)[service]?.[task.id];
    if (photo) {
        const sheet = photo[0];
        const index = photo[1];
        const version = ['moving', 'carwash'].includes(sheet) ? 'v32' : 'v22';
        const imagePath = `/images/tasks-${sheet}-${version}.png`;
        return {
            image: `url(${imagePath})`,
            size: '400% 400%',
            position: `${(index % 4) * 100 / 3}% ${Math.floor(index / 4) * 100 / 3}%`
        };
    }
    if (service === 'cleaning' && ['clean_bathrooms', 'clean_kitchens'].includes(task.id)) {
        return {
            image: 'url(/images/bathroom-kitchen-3d.png)',
            size: '400% 200%',
            position: task.id === 'clean_bathrooms' ? '33.333% 0%' : '33.333% 100%'
        };
    }
    if (service === 'assembly') {
        const assemblyCells: Record<string, number> = {
            task_08: 0,
            task_09: 1,
            task_10: 2,
            assemble_bench: 3
        };
        const cell = assemblyCells[task.id];
        if (cell !== undefined) {
            return {
                image: 'url(/images/assembly-actions-3d.png)',
                size: '400% 200%',
                position: `${cell * 100 / 3}% 100%`
            };
        }
    }
    const index = cells[service]?.[task.id];
    if (index === undefined)
        return null;
    return {
        image: 'url(/images/task-references-3d.png)',
        size: '400% 400%',
        position: `${(index % 4) * 100 / 3}% ${Math.floor(index / 4) * 100 / 3}%`
    };
}
