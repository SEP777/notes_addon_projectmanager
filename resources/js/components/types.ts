// Gemeinsame Typen und Helfer der Projektmanagement-Seiten.

export type Blocker = {
    id: number;
    title: string;
    done: boolean;
    dependency_id: number;
};

export type Task = {
    id: number;
    title: string;
    status: string;
    priority: string | null;
    due: string | null;
    project_id: number | null;
    project_title: string | null;
    column: string;
    position: number;
    milestone_id: number | null;
    milestone_title: string | null;
    done: boolean;
    overdue: boolean;
    blocked: boolean;
    blockers: Blocker[];
};

export type Project = {
    id: number;
    title: string;
    status: string | null;
    start: string | null;
    due: string | null;
    pinned: boolean;
    total: number;
    done: number;
    overdue: number;
    blocked: number;
    progress: number | null;
    next_milestone: { title: string; due: string | null } | null;
};

export type Milestone = {
    id: number;
    project_id: number;
    project_title: string | null;
    title: string;
    description: string | null;
    due: string | null;
    status: string;
    overdue: boolean;
    total: number;
    done: number;
    progress: number | null;
};

export type ActivityEntry = {
    id: number;
    label: string;
    event: string;
    subject: string | null;
    subject_id: number | null;
    project_id: number | null;
    project_title: string | null;
    meta: Record<string, string> | null;
    at: string;
};

export const MILESTONE_STATUSES = ['Geplant', 'In Bearbeitung', 'Erreicht'];
export const PRIORITIES = ['Hoch', 'Mittel', 'Niedrig'];

/** Einheitliche Auswahlfelder: 44 px hoch, 16 px Schrift (kein Zoom auf iOS). */
export const selectClass =
    'h-11 rounded-md border border-input bg-background px-2 text-base';

export function formatDate(value: string | null): string {
    if (!value) {
        return '';
    }

    return new Date(`${value.slice(0, 10)}T00:00:00`).toLocaleDateString(
        'de-DE',
        { day: '2-digit', month: '2-digit', year: 'numeric' },
    );
}

export function formatDateTime(value: string): string {
    return new Date(value).toLocaleString('de-DE', {
        dateStyle: 'short',
        timeStyle: 'short',
    });
}

export function priorityClass(priority: string | null): string {
    return (
        {
            Hoch: 'bg-red-500/15 text-red-700 dark:text-red-400',
            Mittel: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
            Niedrig: 'bg-muted text-green-700 dark:text-green-400',
        }[priority ?? ''] ?? 'bg-muted text-muted-foreground'
    );
}

export function statusClass(status: string | null): string {
    return (
        {
            Aktiv: 'bg-muted text-green-700 dark:text-green-400',
            Erreicht: 'bg-muted text-green-700 dark:text-green-400',
            Geplant: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
            Pausiert: 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
            'In Bearbeitung':
                'bg-amber-500/15 text-amber-800 dark:text-amber-300',
        }[status ?? ''] ?? 'bg-muted text-muted-foreground'
    );
}
