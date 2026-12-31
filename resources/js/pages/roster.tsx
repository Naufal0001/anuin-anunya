import { Head } from '@inertiajs/react';
export default function Roster({
    name,
    students,
}: {
    name: string;
    students: string[];
}) {
    return (
        <main className="space-y-5 p-6">
            <Head title={name} />
            <h1 className="text-2xl font-semibold">Siswa aktif · {name}</h1>
            {students.length ? (
                <ol className="list-inside list-decimal divide-y">
                    {students.map((student, i) => (
                        <li className="py-3" key={i}>
                            {student}
                        </li>
                    ))}
                </ol>
            ) : (
                <p>Belum ada siswa aktif.</p>
            )}
        </main>
    );
}
