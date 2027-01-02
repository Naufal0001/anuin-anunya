export const field =
    'mt-1 block w-full rounded-md border bg-background p-2 text-sm';
export const groups = {
    uniform: 'Atribut',
    discipline: 'Kedisiplinan',
    other: 'Lainnya',
};
export const levels = { minor: 'Ringan', moderate: 'Sedang', major: 'Berat' };
export const statuses = {
    recorded: 'Tercatat',
    under_guidance: 'Dalam pembinaan',
    resolved: 'Selesai',
};
export type Category = {
    id: number;
    code: string;
    name: string;
    severity_level: keyof typeof levels;
    category_group: keyof typeof groups;
    notify_parent: boolean;
    default_sanction: string | null;
    is_active: boolean;
    revision: number;
    violation_records_exists: boolean;
};
export type Student = { id: number; full_name: string; student_number: string };
export type Case = {
    id: number;
    student: Student;
    incident_datetime: string;
    status: keyof typeof statuses;
    violation_category: Category;
};
export function stamp(value: string) {
    return (
        new Date(
            value.includes('T') ? value : value.replace(' ', 'T') + 'Z',
        ).toLocaleString('id-ID', {
            timeZone: 'Asia/Jakarta',
            dateStyle: 'medium',
            timeStyle: 'short',
        }) + ' WIB'
    );
}
export function Feedback({ errors }: { errors: Record<string, string> }) {
    return (
        <div role="alert" className="text-sm text-destructive">
            {Object.entries(errors).map(([key, error]) => (
                <p key={key}>{error}</p>
            ))}
        </div>
    );
}
