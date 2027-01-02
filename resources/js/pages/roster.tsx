import { Head, Link, router } from '@inertiajs/react';
export default function Roster({
    name,
    students,
    violationLinks,
    date,
    start,
    end,
    historical,
    manageUrl,
}: {
    manageUrl: string | null;
    name: string;
    students: string[];
    violationLinks: (string | null)[];
    date: string;
    start: string;
    end: string;
    historical: boolean;
}) {
    return (
        <main className="space-y-5 p-6">
            <Head title={name} />
            <h1 className="text-2xl font-semibold">
                {historical ? 'Riwayat siswa' : 'Siswa aktif'} · {name}
            </h1>
            <label className="flex flex-wrap items-center gap-3">
                Tanggal penempatan
                <input
                    className="rounded-md border px-3 py-2"
                    type="date"
                    min={start}
                    max={end}
                    defaultValue={date}
                    key={date}
                    onChange={(e) => {
                        if (e.target.value && e.target.validity.valid)
                            router.get(window.location.pathname, {
                                date: e.target.value,
                            });
                    }}
                />
            </label>
            {students.length ? (
                <ol className="list-inside list-decimal divide-y">
                    {students.map((student, i) => (
                        <li className="py-3" key={i}>
                            {student}{' '}
                            {violationLinks[i] && (
                                <Link
                                    className="ml-3 text-sm underline"
                                    href={violationLinks[i]}
                                >
                                    Catat pelanggaran
                                </Link>
                            )}
                        </li>
                    ))}
                </ol>
            ) : (
                <div>
                    <p>Tidak ada siswa pada tanggal ini.</p>
                    {manageUrl && (
                        <Link className="underline" href={manageUrl}>
                            Tambah siswa ke kelas
                        </Link>
                    )}
                </div>
            )}
        </main>
    );
}
